<?php

namespace Tests\Feature;

use App\Models\DocumentTemplate;
use App\Models\User;
use App\Services\AccountPermissionService;
use App\Services\DocumentTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentEditorTest extends TestCase
{
    use RefreshDatabase;

    private const WORD = '<style data-editor="word">.agreement-doc{}</style><div class="agreement-doc"><p>Tenant: <span data-variable="tenant_name">{{ tenant_name }}</span></p></div>';

    private User $agent;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->agent = $this->account('agent');
        $this->other = $this->account('other');
    }

    /** RefreshDatabase empties the database, so stop unless it is the throwaway test one. */
    protected function beforeRefreshingDatabase(): void
    {
        $connection = config('database.connections.'.config('database.default'));
        if ($connection['driver'] !== 'sqlite' || $connection['database'] !== ':memory:') {
            $this->fail('Run this test with the in-memory SQLite database from phpunit.xml.');
        }
    }

    private function account(string $name): User
    {
        return User::withoutEvents(function () use ($name) {
            $user = (new User)->forceFill([
                'name' => $name, 'email' => $name.'@example.test', 'password' => 'secret', 'role' => User::ROLE_AGENT_ADMIN,
                'account_permissions' => AccountPermissionService::names(), 'email_verified_at' => now(),
            ]);
            $user->save();

            return $user;
        });
    }

    private function template(User $owner, string $html = self::WORD, string $category = 'agreement'): DocumentTemplate
    {
        return app(DocumentTemplateService::class)->create([
            'user_id' => $owner->id, 'category' => $category, 'title' => $owner->name.' '.$category,
            'version' => '1.0.0', 'html_template' => $html,
        ]);
    }

    public function test_every_document_opens_in_the_same_editor(): void
    {
        $this->actingAs($this->agent);
        $view = 'adminSide.setting.document_template.editor';

        foreach (['agreement', 'invoice', 'maintenance_invoice', 'receipt', 'refund'] as $category) {
            $this->get(route('admin.document-templates.create', ['category' => $category]))->assertOk()
                ->assertViewIs($view)->assertViewHas('category', $category)
                // Agreements have no wording from Anysio, only the documents with items have a standard layout.
                ->assertViewHas('standardLayout', fn (string $html) => $category === 'agreement'
                    ? $html === ''
                    : str_contains($html, "dynamic-{$category}-tbody"));

            $old = $this->template($this->agent, '<p>Made in the old editor</p>', $category);
            $this->get(route('admin.document-templates.edit', $old->id))->assertOk()
                ->assertViewIs($view)->assertViewHas('category', $category)->assertSee('Saves as version 1.1.0');
        }
    }

    public function test_replacing_an_active_invoice_template_is_announced(): void
    {
        $this->actingAs($this->agent);
        $this->template($this->agent);
        $owners = fn (string $category) => $this->get(route('admin.document-templates.create', ['category' => $category]))->viewData('activeOwners');
        $this->assertSame([], $owners('invoice'));

        $this->template($this->agent, '<p>Invoice</p>', 'invoice');
        $this->template($this->other, '<p>Receipt</p>', 'receipt');

        $this->assertSame([$this->agent->id], $owners('invoice'));
        $this->assertSame([], $owners('receipt'), 'Another account is not mentioned.');
        $this->assertSame([], $owners('agreement'), 'Agreements can all stay active.');
    }

    public function test_legal_pages_are_only_for_the_system_admin(): void
    {
        $this->actingAs($this->agent);
        foreach (['tos', 'privacy', 'unknown'] as $category) {
            $this->get(route('admin.document-templates.create', ['category' => $category]))->assertNotFound();
            $this->post(route('admin.document-templates.store'), ['category' => $category, 'title' => 'Terms', 'html_template' => 'x'])
                ->assertSessionHasErrors('category');
        }
        $this->assertSame(0, DocumentTemplate::count());
    }

    public function test_a_template_keeps_its_kind(): void
    {
        $this->actingAs($this->agent);
        $invoice = $this->template($this->agent, '<p>Invoice</p>', 'invoice');

        $this->put(route('admin.document-templates.update', $invoice->id), ['category' => 'receipt', 'title' => 'Mine', 'html_template' => '<p>New</p>'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['invoice'], DocumentTemplate::distinct()->pluck('category')->all());
    }

    public function test_refund_items_keep_the_text_style_of_the_template(): void
    {
        $html = '<table><tbody id="dynamic-refund-tbody" style="font-size: 13px"><tr><td>Items</td></tr></tbody></table>';
        $filled = app(DocumentTemplateService::class)->replaceRefundTable($html, [['description' => 'Cost $1', 'amount_cents' => 100]]);

        $this->assertStringContainsString('<tbody id="dynamic-refund-tbody" style="font-size: 13px"><tr>', $filled);
        $this->assertStringContainsString('Cost $1', $filled);
    }

    public function test_saving_numbers_the_version_and_keeps_the_old_one(): void
    {
        $this->actingAs($this->agent);
        $this->post(route('admin.document-templates.store'), ['category' => 'agreement', 'title' => 'Room', 'html_template' => self::WORD])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.document-templates.index'));
        $first = DocumentTemplate::where('title', 'Room')->firstOrFail();
        $this->assertSame(['1.0.0', $this->agent->id, 'active'], [$first->version, $first->user_id, $first->status]);

        foreach (['1.1.0', '1.2.0'] as $version) {
            // Saving from the first version again must not repeat a number.
            $this->put(route('admin.document-templates.update', $first->id), ['category' => 'agreement', 'title' => 'Room', 'html_template' => self::WORD.'<!-- '.$version.' -->'])
                ->assertSessionHasNoErrors()->assertRedirect();
            $this->assertDatabaseHas('document_templates', ['title' => 'Room', 'version' => $version, 'status' => 'active']);
        }
        $this->assertSame([self::WORD, 'inactive'], [$first->fresh()->html_template, $first->fresh()->status]);
    }

    public function test_another_accounts_template_cannot_be_read_copied_or_changed(): void
    {
        $theirs = $this->template($this->other);
        $this->actingAs($this->agent);

        foreach ([
            route('admin.document-templates.edit', $theirs->id),
            route('admin.document-templates.create', ['from_id' => $theirs->id]),
        ] as $url) {
            $this->get($url)->assertViewIs('errors.403');
        }
        $this->put(route('admin.document-templates.update', $theirs->id), ['category' => 'agreement', 'title' => 'Taken', 'html_template' => 'x'])
            ->assertSessionHas('error', 'You have no permission.');
        $this->post(route('admin.document-templates.store'), ['user_id' => $this->other->id, 'category' => 'agreement', 'title' => 'Planted', 'html_template' => 'x'])
            ->assertSessionHasErrors('user_id');

        $this->assertSame(1, DocumentTemplate::count());
        $this->get(route('admin.document-templates.create'))->assertViewHas('copyOptions', fn ($options) => $options->isEmpty());
    }

    public function test_a_saved_agreement_is_filled_with_lease_details(): void
    {
        $html = app(DocumentTemplateService::class)->replaceData(self::WORD, ['tenant_name' => 'Sample <Tenant>']);

        $this->assertStringContainsString('Sample &lt;Tenant&gt;', $html);
        $this->assertStringNotContainsString('{{', $html);
    }
}
