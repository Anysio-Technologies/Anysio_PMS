<?php

namespace Tests\Feature;

use Anysio\Chatbot\Contracts\ChatModel;
use Anysio\Chatbot\Models\Conversation;
use App\Chatbot\ChatbotRequests;
use App\Models\{ChatbotRequest, User};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Gate, Schema};
use Tests\TestCase;

/** Administration > Chatbot Requests: unanswered questions grouped by the AI, decided by the platform admin. */
class ChatbotRequestsPageTest extends TestCase
{
    private object $ai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('name')->nullable(); $table->string('email')->nullable();
            $table->string('role'); $table->timestamps();
        });
        Schema::create('chatbot_conversations', function (Blueprint $table) {
            $table->id(); $table->string('system')->default('pms'); $table->string('user_id')->nullable(); $table->text('question');
            $table->text('answer')->nullable(); $table->boolean('found_nothing')->default(false); $table->boolean('needs_data')->default(false); $table->timestamps();
        });
        // Stand-ins: the real layout and error page need the whole menu's tables.
        $views = sys_get_temp_dir().'/chatbot-requests-views';
        foreach (['layouts/app' => '{{ $slot }}', 'errors/403' => 'Forbidden'] as $view => $text) {
            @mkdir(dirname("{$views}/{$view}"), 0777, true);
            file_put_contents("{$views}/{$view}.blade.php", $text);
        }
        view()->getFinder()->prependLocation($views);
        (require database_path('migrations/2026_12_23_000001_create_chatbot_requests_tables.php'))->up();
        foreach (['admin' => 'admin', 'acme' => 'agentAdmin', 'beta' => 'ownerAdmin'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => ucfirst($id), 'role' => $role, 'created_at' => now()]);
        }
        $this->ai = new class implements ChatModel
        {
            public array $calls = [];

            public string $answer = '';

            public function reply(string $system, array $messages): string
            {
                $this->calls[] = json_decode($messages[0]['content'], true);

                return $this->answer;
            }
        };
        $this->app->instance(ChatModel::class, $this->ai);
    }

    private function asked(string $question, string $user = 'acme', array $more = ['needs_data' => true]): int
    {
        return Conversation::create(['system' => 'pms', 'user_id' => $user, 'question' => $question, 'answer' => '-', ...$more])->id;
    }

    private function sorted(array $groups): int
    {
        $this->ai->answer = "```json\n".json_encode(['groups' => $groups])."\n```";

        return $this->app->make(ChatbotRequests::class)->sort();
    }

    private function rows(): array
    {
        return $this->app->make(ChatbotRequests::class)->since(now()->subDays(30))
            ->map(fn ($row) => [$row['request']->title, $row['times'], $row['companies']])->all();
    }

    private function as(array $abilities): static
    {
        $user = User::findOrFail('admin');
        $this->actingAs($user);
        Gate::swap(new \Illuminate\Auth\Access\Gate($this->app, fn () => $user));
        Gate::before(fn ($user, string $ability) => in_array($ability, $abilities, true));

        return $this;
    }

    public function test_only_unanswered_questions_are_sorted_and_the_same_question_is_sent_once(): void
    {
        $this->asked('Which leases end soon?');
        $this->asked('which  leases end soon?', 'beta');
        $this->asked('How do I add a tenant?', 'acme', []);
        $this->asked('Rent collected in December?', 'admin', ['found_nothing' => true]);

        $this->assertSame(3, $this->sorted([
            ['id' => null, 'title' => 'Rent collected this month', 'kind' => 'lookup', 'questions' => [1]],
            ['id' => null, 'title' => 'List leases that end soon', 'kind' => 'lookup', 'questions' => [2]],
        ]));
        $this->assertSame(['Rent collected in December?', 'which  leases end soon?'], array_column($this->ai->calls[0]['questions'], 'text'));
        // The platform admin's own question counts, but is no company.
        $this->assertSame([['List leases that end soon', 2, 2], ['Rent collected this month', 1, 0]], $this->rows());
        $this->assertSame(0, $this->app->make(ChatbotRequests::class)->waiting());
        $this->assertSame(0, $this->app->make(ChatbotRequests::class)->sort());
        $this->assertCount(1, $this->ai->calls, 'nothing new: the AI is not asked again');
    }

    public function test_a_later_question_joins_a_group_that_exists_and_keeps_its_decision(): void
    {
        $group = ChatbotRequest::create(['title' => 'List leases that end soon', 'kind' => 'lookup', 'decision' => 'building']);
        $this->asked('Leases ending in March?');
        $this->sorted([['id' => $group->id, 'title' => 'Changed', 'kind' => 'form', 'questions' => [1]]]);

        $this->assertSame([['List leases that end soon', 1, 1]], $this->rows());
        $this->assertSame('building', $group->fresh()->decision);
    }

    public function test_what_the_ai_returns_is_checked(): void
    {
        foreach (['one', 'two', 'three', 'four'] as $question) $this->asked($question);
        $this->sorted([
            ['id' => 99, 'title' => '<b>Look up</b> four', 'kind' => 'lookup', 'questions' => [1, 1, 50, '2']],
            ['id' => null, 'title' => 'Bad kind', 'kind' => 'drop table', 'questions' => [2]],
            ['id' => null, 'title' => 'Taken', 'kind' => 'lookup', 'questions' => [1]],
            ['kind' => 'other', 'questions' => [3]],
        ]);

        $this->assertSame([['Look up four', 1, 1]], $this->rows());
        $this->assertSame(2, $this->app->make(ChatbotRequests::class)->waiting(), 'what was not sorted waits for the next time');
    }

    public function test_a_question_that_was_answered_after_all_is_not_listed(): void
    {
        $this->asked('How much does Ali owe?', more: ['needs_data' => true, 'answer' => 'Ali owes RM 10.00.']);

        $this->assertSame(1, $this->sorted([['id' => null, 'title' => 'Amount owed', 'kind' => 'answered', 'questions' => [1]]]));

        $this->assertStringContainsString('Ali owes RM 10.00.', $this->ai->calls[0]['questions'][0]['answer']);
        $this->assertSame([], $this->rows());
        $this->assertSame(0, app(ChatbotRequests::class)->waiting(), 'it is not asked about again');
    }

    public function test_an_answer_that_cannot_be_read_changes_nothing(): void
    {
        $this->asked('one');
        $this->ai->answer = 'Sorry, I cannot do that.';

        $this->as(['super-admin'])->from('/x')->post(route('admin.chatbot-requests.sort'))->assertRedirect('/x')->assertSessionHas('error');
        $this->assertSame(1, $this->app->make(ChatbotRequests::class)->waiting());
        $this->assertSame(0, ChatbotRequest::count());
    }

    public function test_the_admin_decides_and_other_users_are_refused(): void
    {
        $group = ChatbotRequest::create(['title' => 'List leases', 'kind' => 'lookup']);
        $url = route('admin.chatbot-requests.update', $group);

        $this->as([])->get(route('admin.chatbot-requests.index'))->assertForbidden();
        $this->from('/x')->patch($url, ['decision' => 'next'])->assertSessionHas('error');
        $this->from('/x')->post(route('admin.chatbot-requests.sort'))->assertSessionHas('error');
        $this->assertSame([], $this->ai->calls);
        $this->assertSame('undecided', $group->fresh()->decision);

        $this->as(['super-admin']);
        $this->from('/x')->patch($url, ['decision' => 'whatever'])->assertSessionHasErrors('decision');
        $this->from('/x')->patch($url, ['decision' => 'next'])->assertSessionHas('success');
        $this->assertSame('next', $group->fresh()->decision);
    }

    public function test_the_page_shows_the_groups_and_suggests_the_most_asked_one_to_build(): void
    {
        $this->asked('Void it please');
        $this->asked('void this now');
        $this->asked('Leases ending <soon>?');
        $this->sorted([
            ['id' => null, 'title' => 'List leases that end soon', 'kind' => 'lookup', 'questions' => [1]],
            ['id' => null, 'title' => 'Void an invoice', 'kind' => 'guide', 'questions' => [2, 3]],
        ]);
        $this->asked('A new one');

        $this->as(['super-admin'])->get(route('admin.chatbot-requests.index'))->assertOk()->assertSee('1 new question not grouped yet')->assertSeeInOrder(['Suggested next', 'List leases that end soon', 'Void an invoice'])
            ->assertSee('Leases ending &lt;soon&gt;?', false)->assertSee('guide only');
    }
}
