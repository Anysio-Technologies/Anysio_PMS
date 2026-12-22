<?php

namespace Tests\Feature;

use Anysio\Chatbot\Contracts\ToolAllowance;
use Anysio\Chatbot\Events\QuestionAnswered;
use App\Chatbot\ChatbotAllowance;
use App\Http\Middleware\ApplyChatbotPlan;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Gate, Schema};
use Tests\TestCase;

/** The monthly lookups and form fills of a company: who shares them, what counts, and what happens at the end. */
class ChatbotAllowanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->travelTo('2026-12-21 10:00:00');
        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('name')->nullable(); $table->string('email')->nullable();
            $table->string('role'); $table->timestamps();
        });
        Schema::create('settings', function (Blueprint $table) {
            $table->id(); $table->string('user_id'); $table->string('key'); $table->json('value')->nullable();
            $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id')->nullable(); $table->string('event');
            $table->string('auditable_type'); $table->string('auditable_id')->nullable(); $table->longText('old_values')->nullable();
            $table->longText('new_values')->nullable(); $table->string('ip_address')->nullable(); $table->text('user_agent')->nullable();
            $table->timestamps();
        });
        Schema::create('user_management', fn (Blueprint $table) => [$table->string('id')->primary(), $table->string('user_id'), $table->softDeletes(), $table->timestamps()]);
        Schema::create('staff', fn (Blueprint $table) => [$table->string('id')->primary(), $table->string('user_id'), $table->string('user_mgnt_id'), $table->softDeletes(), $table->timestamps()]);
        Schema::create('tenants', fn (Blueprint $table) => [$table->string('id')->primary(), $table->string('user_id'), $table->string('created_by')->nullable(), $table->softDeletes(), $table->timestamps()]);
        Schema::create('owners', fn (Blueprint $table) => [$table->string('id')->primary(), $table->string('user_id'), $table->string('agent_id')->nullable(), $table->timestamps()]);
        (require database_path('migrations/2026_12_21_000001_create_chatbot_usages_table.php'))->up();

        foreach (['admin' => 'admin', 'desk' => 'staff', 'acme' => 'agentAdmin', 'ann' => 'staff', 'tom' => 'tenant', 'olga' => 'owner', 'beta' => 'ownerAdmin'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => ucfirst($id), 'email' => $id.'@example.test', 'role' => $role, 'created_at' => now()]);
        }
        DB::table('user_management')->insert([['id' => 'm-acme', 'user_id' => 'acme'], ['id' => 'm-admin', 'user_id' => 'admin']]);
        DB::table('staff')->insert([['id' => 's1', 'user_id' => 'ann', 'user_mgnt_id' => 'm-acme'], ['id' => 's2', 'user_id' => 'desk', 'user_mgnt_id' => 'm-admin']]);
        DB::table('tenants')->insert(['id' => 't1', 'user_id' => 'tom', 'created_by' => 'acme']);
        DB::table('owners')->insert(['id' => 'o1', 'user_id' => 'olga', 'agent_id' => 'acme']);
        app(ChatbotAllowance::class)->setPlan('acme', 'agent');
    }

    private function ask(string $user, array $tools = ['find_lease']): void
    {
        event(new QuestionAnswered('pms:staff', 'q', 'a', [], $user, null, $tools));
    }

    private function refusal(string $user): ?string
    {
        return $this->app->make(ToolAllowance::class)->refusal($user, 'pms:staff');
    }

    private function as(array $abilities): static
    {
        $user = User::findOrFail('admin');
        $this->actingAs($user);
        Gate::swap(new \Illuminate\Auth\Access\Gate($this->app, fn () => $user));
        Gate::before(fn ($user, string $ability) => in_array($ability, $abilities, true));

        return $this;
    }

    public function test_a_company_and_its_people_share_one_number(): void
    {
        $allowance = app(ChatbotAllowance::class);
        foreach (['acme', 'ann', 'tom', 'olga'] as $user) $this->ask($user);
        $this->ask('beta');

        $this->assertSame(4, $allowance->used('acme'));
        $this->assertSame(1, $allowance->used('beta'));
    }

    public function test_a_question_counts_once_and_only_when_a_tool_ran(): void
    {
        $this->ask('acme', ['find_lease', 'lease_balance']);
        $this->ask('acme', []);

        $this->assertSame(1, app(ChatbotAllowance::class)->used('acme'));

        event(new QuestionAnswered('pms:staff', '(Photo)', 'a', [], 'acme', null, ['find_lease'], readImage: true));
        event(new QuestionAnswered('pms:staff', '(Photo)', 'a', [], 'acme', null, [], readImage: true));
        $this->assertSame(3, app(ChatbotAllowance::class)->used('acme'));
    }

    public function test_the_platform_admin_and_their_staff_have_no_limit(): void
    {
        app(ChatbotAllowance::class)->setMonthly(0);
        $this->ask('admin');
        $this->ask('desk');

        $this->assertSame(0, DB::table('chatbot_usages')->count());
        $this->assertNull($this->refusal('admin'));
        $this->assertNull($this->refusal('desk'));
        $this->assertNotNull($this->refusal('acme'));
    }

    public function test_used_up_stops_only_that_company_until_next_month(): void
    {
        app(ChatbotAllowance::class)->setMonthly(2);
        app(ChatbotAllowance::class)->setPlan('beta', 'agent');
        $this->ask('ann');
        $this->assertNull($this->refusal('acme'));
        $this->ask('tom');

        $this->assertStringContainsString('1 January 2027', $this->refusal('ann'));
        $this->assertStringContainsString("company's 2 lookups", $this->refusal('ann'));
        $this->assertStringNotContainsString('company', $this->refusal('tom'), 'a tenant is not told about the plan');
        $this->assertNull($this->refusal('beta'));

        $this->travelTo('2027-01-01 00:00:01');
        $this->assertNull($this->refusal('ann'));
    }

    public function test_300_unless_set_and_a_company_can_have_its_own_number(): void
    {
        $allowance = app(ChatbotAllowance::class);
        $this->assertSame(300, $allowance->limitOf('acme'));

        $this->as(['super-admin'])->put(route('admin.chatbot-tools.allowance'), ['company' => 'acme', 'company_monthly' => 1000])->assertSessionHas('success');
        $this->put(route('admin.chatbot-tools.allowance'), ['monthly' => 200])->assertSessionHas('success');
        $this->assertSame([1000, 200], [$allowance->limitOf('acme'), $allowance->limitOf('beta')]);
        $this->assertSame(['id' => 'acme', 'name' => 'Acme', 'used' => 0, 'limit' => 1000, 'own' => true, 'plan' => 'agent'], $allowance->companies()->sole());

        $this->put(route('admin.chatbot-tools.allowance'), ['company' => 'acme', 'company_monthly' => '']);
        $this->assertSame(200, $allowance->limitOf('acme'));
        $this->assertSame(3, DB::table('audit_logs')->where('user_id', 'admin')->count(), 'every change is logged');
    }

    public function test_wrong_numbers_other_accounts_and_other_users_are_refused(): void
    {
        $url = route('admin.chatbot-tools.allowance');
        $before = DB::table('settings')->pluck('value')->all();
        $this->as(['super-admin']);
        foreach (['', -1, 1.5, 'many', 100001] as $wrong) $this->put($url, ['monthly' => $wrong])->assertSessionHasErrors('monthly');
        $this->put($url, ['company' => 'tom', 'company_monthly' => 5])->assertSessionHasErrors('company');
        $this->put($url, ['company' => '', 'company_monthly' => 5])->assertSessionHasErrors('company');

        $this->as(['invoice.tab'])->put($url, ['monthly' => 9999])->assertSessionHas('error');
        $this->assertSame($before, DB::table('settings')->pluck('value')->all());
    }

    public function test_a_company_nobody_set_has_basic_handbook_answers_only(): void
    {
        $allowance = app(ChatbotAllowance::class);
        $this->assertSame('basic', $allowance->planOf('beta'));
        $this->assertStringContainsString('Agent plan', $this->refusal('beta'));
        $this->assertNull($this->refusal('desk'), 'the platform admin keeps everything');

        $this->assertNull($this->refusal('ann'), 'acme has Agent');
        $allowance->setPlan('acme', 'basic');
        $this->assertStringContainsString('Agent plan', $this->refusal('ann'));
        $this->assertStringNotContainsString('plan', $this->refusal('tom'), 'a tenant is not told about the plan');

        $this->assertTrue($allowance->openFor(User::find('ann')));
        $this->assertFalse(config('chatbot.images.enabled'), 'no photos on Basic');
        $allowance->openFor(User::find('admin'));
        $this->assertTrue(config('chatbot.images.enabled'));
    }

    public function test_the_platform_admin_sets_the_plan_of_a_company(): void
    {
        $allowance = app(ChatbotAllowance::class);
        $url = route('admin.chatbot-tools.plan');
        $allowance->setPlan('acme', 'basic');
        $allowance->setCompany('acme', 50);

        $this->as(['super-admin'])->patch($url, ['company' => 'acme', 'plan' => 'agent'])->assertSessionHas('success');
        $allowance->setMonthly(200);
        $this->assertSame('agent', $allowance->planOf('acme'));
        $this->assertSame(50, $allowance->limitOf('acme'), 'numbers and plan do not undo each other');
        $this->assertSame(['acme' => 'agent', 'beta' => 'basic'], $allowance->companies(['acme', 'beta'])->pluck('plan', 'id')->all());

        $this->patch($url, ['company' => 'acme', 'plan' => 'off']);
        $this->assertSame([false, false, false, true, true], array_map(fn ($id) => $allowance->openFor(User::find($id)), ['acme', 'ann', 'tom', 'beta', 'desk']));

        $this->patch($url, ['company' => 'tom', 'plan' => 'agent'])->assertSessionHasErrors('company');
        $this->patch($url, ['company' => 'acme', 'plan' => 'gold'])->assertSessionHasErrors('plan');
        $this->as(['invoice.tab'])->patch($url, ['company' => 'acme', 'plan' => 'agent'])->assertSessionHas('error');
        $this->assertSame('off', $allowance->planOf('acme'));
    }

    public function test_a_page_still_open_follows_the_plan(): void
    {
        $allowance = app(ChatbotAllowance::class);
        $allowance->setPlan('acme', 'off');
        $allowance->setPlan('beta', 'basic');
        $through = fn (string $id) => $this->app->make(ApplyChatbotPlan::class)->handle(
            tap(Request::create('/chatbot/ask', 'POST'), fn ($request) => $request->setUserResolver(fn () => User::find($id))), fn () => response('answered'));

        $this->assertSame(403, $through('ann')->getStatusCode());
        $this->assertStringContainsString('not switched on', $through('ann')->getContent());
        $this->assertSame('answered', $through('beta')->getContent());
        $this->assertFalse(config('chatbot.images.enabled'));
        foreach (['chatbot.ask', 'chatbot.ask.stream', 'chatbot.feedback'] as $route) {
            $this->assertContains(ApplyChatbotPlan::class, app('router')->getRoutes()->getByName($route)->gatherMiddleware(), $route);
            $this->assertContains('auth', app('router')->getRoutes()->getByName($route)->gatherMiddleware(), $route);
        }
    }

    public function test_a_problem_with_the_plan_never_breaks_a_page(): void
    {
        Schema::drop('tenants');

        $this->assertTrue($this->app->make(ChatbotAllowance::class)->openFor(User::find('tom')));
        $this->assertFalse(config('chatbot.images.enabled'));
    }

    public function test_the_ring_shows_an_agent_company_and_its_staff_what_is_used(): void
    {
        $allowance = $this->app->make(ChatbotAllowance::class);
        $this->ask('tom');
        $this->ask('ann');

        $expected = ['used' => 2, 'limit' => 300, 'resets' => '2027-01-01'];
        $this->assertSame($expected, $allowance->usage('acme'));
        $this->assertSame($expected, $allowance->usage('ann'));
        foreach (['tom' => 'tenant', 'olga' => 'owner', 'admin' => 'no limit', 'desk' => 'no limit', 'beta' => 'Basic', null => 'nobody'] as $user => $why) {
            $this->assertNull($allowance->usage($user ?: null), $why);
        }
    }

    public function test_a_broken_count_never_stops_the_chatbot(): void
    {
        Schema::drop('chatbot_usages');
        $this->ask('acme');

        $this->assertNull($this->refusal('acme'));
    }
}
