<?php

namespace Tests\Feature;

use Anysio\Chatbot\Services\AnswerCache;
use Anysio\Chatbot\ToolRegistry;
use App\Chatbot\ChatbotTools;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Blade, DB, Gate, Schema};
use Tests\TestCase;

/** Administration > Chatbot Tools: lists every tool, only for the platform admin, and a switched-off tool is really gone. */
class ChatbotToolsPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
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
        DB::table('users')->insert(['id' => 'admin', 'name' => 'Admin', 'role' => 'admin', 'created_at' => now()]);
    }

    private function as(array $abilities): static
    {
        $user = User::findOrFail('admin');
        $this->actingAs($user);
        Gate::swap(new \Illuminate\Auth\Access\Gate($this->app, fn () => $user));
        Gate::before(fn ($user, string $ability) => in_array($ability, $abilities, true));

        return $this;
    }

    /** @return list<string> */
    private function registered(): array
    {
        $this->app->forgetInstance(ToolRegistry::class);

        return array_keys($this->app->make(ToolRegistry::class)->all());
    }

    public function test_every_tool_is_on_until_it_is_switched_off(): void
    {
        $this->assertSame(array_values(array_diff(array_keys(ChatbotTools::labels()), [ChatbotTools::PHOTOS, ChatbotTools::TODAY])), $this->registered());
    }

    public function test_every_tool_file_is_on_the_page(): void
    {
        $files = array_map(fn ($file) => 'App\\Chatbot\\Tools\\'.basename($file, '.php'), glob(app_path('Chatbot/Tools/*Tool.php')));

        $this->assertEqualsCanonicalizing($files, array_keys(ChatbotTools::ALL));
        foreach (app(ChatbotTools::class)->describe() as $tool) {
            // The list at the opening is not asked for, so it has no example.
            foreach (['label', 'does', 'who', ...($tool['group'] === 'today' ? [] : ['example'])] as $text) $this->assertNotEmpty($tool[$text]);
        }
    }

    public function test_a_switched_off_tool_is_not_given_to_the_chatbot_and_can_come_back(): void
    {
        config(['chatbot.system' => 'pms']); // Not from .env: the test must pass on any machine.
        app(AnswerCache::class)->put('pms:staff', 'Add tenant Ali', 'old answer', []);

        $this->as(['super-admin'])->patch(route('admin.chatbot-tools.update', 'prepare_new_tenant'), ['on' => 0])
            ->assertRedirect(route('admin.chatbot-tools.index'))->assertSessionHas('success');
        $this->assertNotContains('prepare_new_tenant', $this->registered());
        $this->assertContains('lease_balance', $this->registered());
        $this->assertNull(app(AnswerCache::class)->get('pms:staff', 'Add tenant Ali'));
        $this->assertSame(1, DB::table('audit_logs')->where('user_id', 'admin')->count(), 'who switched it is logged');

        $this->patch(route('admin.chatbot-tools.update', 'prepare_new_tenant'), ['on' => 1]);
        $this->assertContains('prepare_new_tenant', $this->registered());
    }

    public function test_photos_can_be_switched_off_and_on(): void
    {
        config(['chatbot.system' => 'pms']);
        $photo = ['question' => 'What is this?', 'image' => 'data:image/png;base64,bm8gcGljdHVyZQ=='];
        $open = fn () => app(ChatbotTools::class)->applyPhotoSwitch(); // done by the layout and the ApplyChatbotPlan middleware
        $refused = 'Sending photos is switched off now. Please type your question.';

        $this->as(['super-admin'])->patch(route('admin.chatbot-tools.update', ChatbotTools::PHOTOS), ['on' => 0])->assertSessionHas('success');
        $open();
        $this->postJson(route('chatbot.ask'), $photo)->assertJsonPath('errors.image.0', $refused);
        $this->postJson(route('chatbot.ask.stream'), $photo)->assertJsonPath('errors.image.0', $refused);
        $this->assertContains('find_lease', $this->registered(), 'the tools stay on');
        $this->assertStringNotContainsString('type="file"', Blade::render('<x-chatbot.widget />'));

        // On again: the photo is looked at (this one is refused only because it is no picture).
        $this->patch(route('admin.chatbot-tools.update', ChatbotTools::PHOTOS), ['on' => 1]);
        $open();
        $this->assertNotSame($refused, $this->postJson(route('chatbot.ask'), $photo)->assertUnprocessable()->json('errors.image.0'));
        $this->assertStringContainsString('type="file"', Blade::render('<x-chatbot.widget />'));

        // The server's own setting still wins over the switch.
        config(['chatbot.images.allowed' => false]);
        $open();
        $this->postJson(route('chatbot.ask'), $photo)->assertJsonPath('errors.image.0', $refused);
    }

    public function test_only_the_platform_admin_can_open_or_change_it(): void
    {
        $this->as(['tenant.create', 'invoice.tab']);

        // The error page is a stand-in: the real one needs the whole menu's tables.
        $views = sys_get_temp_dir().'/chatbot-tools-views';
        @mkdir($views.'/errors', 0777, true);
        file_put_contents($views.'/errors/403.blade.php', 'Forbidden');
        view()->getFinder()->prependLocation($views);
        $this->get(route('admin.chatbot-tools.index'))->assertForbidden();
        $this->patch(route('admin.chatbot-tools.update', 'find_lease'), ['on' => 0])->assertSessionHas('error');
        $this->assertContains('find_lease', $this->registered());
    }

    public function test_an_unknown_tool_is_not_found(): void
    {
        $this->as(['super-admin'])->patch(route('admin.chatbot-tools.update', 'drop_tables'), ['on' => 0])->assertNotFound();
        $this->assertSame(0, DB::table('settings')->count());
    }
}
