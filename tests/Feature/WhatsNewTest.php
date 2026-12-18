<?php

namespace Tests\Feature;

use App\Models\{Release, ReleaseChange, User};
use App\Services\{HandbookService, WhatsNewService};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Blade, DB, Schema, Storage, View};
use Tests\TestCase;

class WhatsNewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('name')->nullable(); $table->string('email')->nullable();
            $table->string('password')->nullable(); $table->string('role'); $table->text('account_permissions')->nullable();
            $table->timestamp('email_verified_at')->nullable(); $table->rememberToken(); $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id')->nullable(); $table->string('event');
            $table->string('auditable_type'); $table->string('auditable_id')->nullable(); $table->longText('old_values')->nullable();
            $table->longText('new_values')->nullable(); $table->string('ip_address')->nullable(); $table->text('user_agent')->nullable();
            $table->timestamps();
        });
        Schema::create('owners', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id')->nullable(); $table->timestamps();
        });
        (require database_path('migrations/2026_12_07_000001_create_releases_tables.php'))->up();
        (require database_path('migrations/2026_12_07_000002_make_release_version_optional.php'))->up();
        (require database_path('migrations/2026_12_07_000003_add_for_admins_to_release_changes.php'))->up();
        (require database_path('migrations/2026_12_11_000001_add_category_to_release_changes.php'))->up();

        $joined = now()->subYear();
        foreach (['admin' => 'admin', 'manager' => 'ownerAdmin', 'tenant' => 'tenant', 'owner' => 'owner'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => ucfirst($id), 'role' => $role, 'email_verified_at' => now(), 'created_at' => $joined]);
        }
        DB::table('owners')->insert(['id' => 'o1', 'user_id' => 'owner']);
        HandbookService::flush();
        Storage::fake(WhatsNewService::DISK);

        // Render pages inside a bare layout: the full app layout needs the whole schema.
        $layout = sys_get_temp_dir().'/whats-new-layout-'.getmypid();
        @mkdir($layout.'/layouts', 0777, true);
        file_put_contents($layout.'/layouts/app.blade.php', '{{ $header ?? \'\' }} {{ $slot }}');
        View::getFinder()->prependLocation($layout);
    }

    private function as(string $id): static
    {
        return $this->actingAs(User::findOrFail($id));
    }

    private function release(array $values = [], array $changes = []): Release
    {
        $release = Release::create($values + [
            'version' => '1', 'title' => 'First release', 'status' => 'published', 'published_at' => now()->subDay(),
        ]);
        foreach ($changes ?: [['title' => 'Staff change']] as $i => $change) {
            $release->changes()->create($change + ['type' => 'improved', 'sort_order' => $i]);
        }

        return $release;
    }

    private function payload(array $values = []): array
    {
        return $values + [
            'action' => 'publish', 'version' => '10', 'title' => 'Invoice list update', 'summary' => 'Small things.',
            'changes' => [
                '5' => ['type' => 'ui', 'category' => 'invoice', 'area' => 'Invoices', 'title' => 'New invoice list', 'description' => 'Cleaner **layout**.', 'audiences' => ['staff']],
                '9' => ['type' => 'fixed', 'category' => 'lease', 'title' => 'Rent shows the right month', 'audiences' => ['tenant', 'owner']],
            ],
        ];
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/whats-new')->assertRedirect(route('login'));
    }

    public function test_each_side_reads_only_the_published_changes_meant_for_it(): void
    {
        $this->release([], [
            ['title' => 'Staff only change'],
            ['title' => 'Tenant change', 'for_staff' => false, 'for_tenants' => true],
            ['title' => 'Owner change', 'for_staff' => false, 'for_owners' => true],
        ]);
        $this->release(['version' => '2', 'title' => 'Secret draft', 'status' => 'draft', 'published_at' => null], [['title' => 'Draft change']]);
        $this->release(['version' => '3', 'title' => 'Staff release'], [['title' => 'Only for staff']]);

        $this->as('manager')->get('/whats-new')->assertOk()
            ->assertSee('Staff only change')->assertSee('Staff release')
            ->assertDontSee('Tenant change')->assertDontSee('Owner change')->assertDontSee('Secret draft');
        $this->as('tenant')->get('/whats-new')->assertOk()
            ->assertSee('Tenant change')->assertDontSee('Staff only change')->assertDontSee('Staff release')->assertDontSee('Owner change');
        $this->as('owner')->get('/whats-new')->assertOk()
            ->assertSee('Owner change')->assertDontSee('Tenant change')->assertDontSee('Staff release');
    }

    public function test_unread_count_follows_publish_dates_and_clears_on_opening(): void
    {
        $service = app(WhatsNewService::class);
        $this->release();
        $this->release(['version' => '2', 'published_at' => now()->subYears(2)]); // before the account existed

        $manager = User::findOrFail('manager');
        $this->assertSame(1, $service->unreadCount($manager));
        $this->assertStringContainsString('unread: 1,', (string) $this->actingAs($manager)->blade('<x-whats-new.button />'));
        $this->assertStringContainsString('1 unread', (string) $this->as('admin')->blade('<x-whats-new.button />'));

        $this->actingAs($manager)->get('/whats-new')->assertOk()->assertSee('New for you');
        $manager->refresh();
        $this->assertNotNull($manager->whats_new_seen_at);
        $this->assertSame(0, app(WhatsNewService::class)->unreadCount($manager));

        // A second visit no longer marks it as new; tenants never count staff notes.
        $this->actingAs($manager)->get('/whats-new')->assertDontSee('New for you');
        $this->assertSame(0, $service->unreadCount(User::findOrFail('tenant')));
    }

    public function test_pop_up_pages_through_versions_one_at_a_time(): void
    {
        $this->release(['version' => '1', 'title' => 'Oldest', 'published_at' => now()->subDays(3)]);
        $this->release(['version' => '2', 'title' => 'Middle', 'published_at' => now()->subDays(2)]);
        $this->release(['version' => '3', 'title' => 'Newest', 'published_at' => now()->subDay()], [['title' => 'Tenant fix', 'for_staff' => false, 'for_tenants' => true]]);

        // Non-admins get the pop-up button; the super admin keeps the link to the full page.
        $button = (string) $this->as('manager')->blade('<x-whats-new.button />');
        $this->assertStringContainsString('whats-new\\/version', $button);
        // Unread updates open the pop-up by itself; opening it marks them read, so it then stays closed.
        $this->assertStringContainsString('unread: 2,', $button);
        $this->assertStringContainsString('if (unread > 0 && true) setTimeout', $button);
        $this->assertStringNotContainsString('whats-new\\/version', (string) $this->as('admin')->blade('<x-whats-new.button />'));

        $first = $this->as('manager')->getJson('/whats-new/version')->assertOk()
            ->assertJson(['total' => 2, 'page' => 1, 'version' => '2'])->json();
        $this->assertStringContainsString('Middle', $first['html']);
        $this->assertStringContainsString('New for you', $first['html']);
        $this->assertSame(0, app(WhatsNewService::class)->unreadCount(User::findOrFail('manager')->refresh()));

        // Paging back keeps showing versions as new, thanks to the first answer's `since`.
        $older = $this->as('manager')->getJson('/whats-new/version?'.http_build_query(['page' => 2, 'since' => $first['since']]))
            ->assertOk()->assertJson(['page' => 2, 'version' => '1'])->json();
        $this->assertStringContainsString('New for you', $older['html']);

        $this->as('tenant')->getJson('/whats-new/version')->assertOk()->assertJson(['total' => 1, 'version' => '3']);
        $this->as('tenant')->getJson('/whats-new/version?page=x')->assertStatus(422);
        DB::table('release_changes')->delete();
        $this->as('owner')->getJson('/whats-new/version')->assertOk()->assertJson(['total' => 0, 'html' => null]);
    }

    public function test_only_super_admin_can_manage_releases(): void
    {
        $release = $this->release();
        foreach (['manager', 'tenant', 'owner'] as $id) {
            $this->as($id)->get('/admin/releases')->assertForbidden();
            $this->as($id)->post('/admin/releases', $this->payload())->assertForbidden();
            $this->as($id)->delete("/admin/releases/{$release->id}")->assertForbidden();
        }
        $this->assertSame(1, Release::count());
        $this->as('admin')->get('/admin/releases')->assertOk()->assertSee('Update 1');
        $this->as('admin')->get('/admin/releases/create')->assertOk()->assertSee('2'); // suggested next version
    }

    public function test_publish_with_before_and_after_pictures_then_edit_and_delete(): void
    {
        $payload = $this->payload();
        $payload['changes']['5']['before_image'] = UploadedFile::fake()->image('old.png', 800, 500);
        $payload['changes']['5']['after_image'] = UploadedFile::fake()->image('new.jpg', 800, 500);

        $this->as('admin')->post('/admin/releases', $payload)->assertRedirect()->assertSessionHas('success');
        $release = Release::with('changes')->sole();
        $this->assertTrue($release->isPublished());
        $this->assertNotNull($release->published_at);
        $this->assertSame(['New invoice list', 'Rent shows the right month'], $release->changes->pluck('title')->all());
        [$ui, $fix] = $release->changes;
        $this->assertSame([true, false, false], [$ui->for_staff, $ui->for_tenants, $ui->for_owners]);
        $this->assertSame([false, true, true], [$fix->for_staff, $fix->for_tenants, $fix->for_owners]);
        Storage::disk('local')->assertExists([$ui->before_image, $ui->after_image]);

        $this->as('admin')->get("/admin/releases/{$release->id}/edit")->assertOk()->assertSee('Rent shows the right month')->assertSee("{$ui->id}\\\\\\/before", false);

        // Readers who may see the change get its pictures; others get nothing.
        $this->as('manager')->get(route('whats-new.image', [$ui, 'before']))->assertOk();
        $this->as('tenant')->get(route('whats-new.image', [$ui, 'after']))->assertNotFound();
        $this->as('manager')->get(route('whats-new.image', [$fix, 'after']))->assertNotFound();

        // Edit: new after picture replaces the old file, before picture removed, second change dropped, order kept.
        $published = $release->published_at;
        $oldAfter = $ui->after_image; $oldBefore = $ui->before_image;
        $this->travel(1)->hours();
        $this->as('admin')->put("/admin/releases/{$release->id}", [
            'action' => 'publish', 'version' => '10', 'title' => 'Invoice list update',
            'changes' => [
                '0' => ['type' => 'new', 'category' => 'lease', 'title' => 'Brand new thing', 'audiences' => ['owner']],
                '1' => ['id' => $ui->id, 'type' => 'ui', 'category' => 'invoice', 'title' => 'New invoice list', 'audiences' => ['staff'],
                    'after_image' => UploadedFile::fake()->image('newer.png'), 'remove_before_image' => '1'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $release->refresh()->load('changes');
        $this->assertTrue($published->equalTo($release->published_at), 'Editing keeps the publish date.');
        $this->assertSame(['Brand new thing', 'New invoice list'], $release->changes->pluck('title')->all());
        $ui->refresh();
        $this->assertNull($ui->before_image);
        $this->assertNotSame($oldAfter, $ui->after_image);
        Storage::disk('local')->assertMissing([$oldAfter, $oldBefore]);
        Storage::disk('local')->assertExists($ui->after_image);
        $this->assertNull(ReleaseChange::find($fix->id));

        // Unpublish hides it; delete removes the release, its changes and pictures.
        $this->as('admin')->put("/admin/releases/{$release->id}", ['action' => 'draft', 'version' => '10', 'title' => 'Invoice list update', 'changes' => [
            '1' => ['id' => $ui->id, 'type' => 'ui', 'category' => 'invoice', 'title' => 'New invoice list', 'audiences' => ['staff']],
        ]])->assertSessionHasNoErrors();
        $this->assertNull($release->refresh()->published_at);
        $this->as('manager')->get('/whats-new')->assertDontSee('New invoice list');
        $this->as('manager')->get(route('whats-new.image', [$ui, 'after']))->assertNotFound();
        $this->as('admin')->get(route('whats-new.image', [$ui, 'after']))->assertOk();
        $this->as('admin')->get("/admin/releases/{$release->id}")->assertOk()->assertSee('Draft preview')->assertSee('New invoice list');

        $this->as('admin')->delete("/admin/releases/{$release->id}")->assertRedirect(route('admin.releases.index'));
        $this->assertSame(0, Release::count() + ReleaseChange::count());
        Storage::disk('local')->assertMissing($ui->after_image);
    }

    public function test_invalid_releases_are_refused(): void
    {
        $this->release();
        $other = $this->release(['version' => '5'], [['title' => 'Elsewhere']]);

        $this->as('admin')->post('/admin/releases', $this->payload(['version' => '2.0']))->assertSessionHasErrors('version');
        $this->as('admin')->post('/admin/releases', $this->payload(['version' => '1']))->assertSessionHasErrors('version');
        $this->as('admin')->post('/admin/releases', $this->payload(['changes' => []]))->assertSessionHasErrors('changes');
        $this->as('admin')->post('/admin/releases', $this->payload(['changes' => [['type' => 'new', 'category' => 'lease', 'title' => 'No one', 'audiences' => []]]]))
            ->assertSessionHasErrors('changes.0.audiences');
        $this->as('admin')->post('/admin/releases', $this->payload(['changes' => [['type' => 'new', 'category' => 'lease', 'title' => 'Bad file', 'audiences' => ['staff'],
            'after_image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]]]))->assertSessionHasErrors('changes.0.after_image');
        // A change from another release cannot be pulled in.
        $this->as('admin')->post('/admin/releases', $this->payload(['changes' => [['id' => $other->changes()->value('id'), 'type' => 'new', 'category' => 'lease', 'title' => 'Steal', 'audiences' => ['staff']]]]))
            ->assertSessionHasErrors('changes.0.id');
        $this->assertSame(2, Release::count());

        // A draft may be saved before any change is written.
        $this->as('admin')->post('/admin/releases', $this->payload(['action' => 'draft', 'changes' => []]))->assertSessionHasNoErrors();
        $this->assertSame('draft', Release::where('version', '10')->value('status'));
    }

    public function test_seeder_loads_update_files_and_never_touches_published_or_edited_updates(): void
    {
        $dir = sys_get_temp_dir().'/whats-new-seed-'.getmypid();
        @mkdir($dir.'/images/update-2', 0777, true);
        file_put_contents($dir.'/images/update-2/tab-after.png', 'png-bytes');
        $note = fn (int $n, string $title, string $extra = '') => "# Update {$n}: {$title}\n\n**Title:** {$title}\n**Summary:** About {$title}\n\n---\n\n"
            ."### 1. First change\n- **Category:** Handbook\n- **Type:** New\n- **Page or module:** Handbook\n- **Show to:** Management User, Owner\n- **Details:** Open **Handbook**.\n- **Pictures:** none\n\n"
            ."### 2. Second change\n- **Category:** settings\n- **Type:** Design change\n- **Page or module:** Settings\n- **Show to:** Tenant\n- **Details:** Wider pages.{$extra}\n\n"
            ."### 3. Admin change\n- **Category:** Subscription\n- **Type:** New\n- **Page or module:** Packages\n- **Show to:** System Admin\n- **Details:** Only for the system admin.\n";
        file_put_contents($dir.'/update-1.md', $note(1, 'Start'));
        file_put_contents($dir.'/update-2.md', $note(2, 'Owners', "\n- **After picture:** images/update-2/tab-after.png"));
        file_put_contents($dir.'/update-3.md', $note(3, 'Later'));

        $seed = function () use ($dir) {
            $seeder = new \Database\Seeders\WhatsNewSeeder();
            $seeder->directory = $dir;
            $seeder->run();
        };
        $seed();

        $this->assertSame(['1', '2', '3'], Release::orderBy('version')->pluck('version')->all());
        $this->assertSame(['draft'], Release::distinct()->pluck('status')->all());
        $first = Release::where('version', '1')->sole()->changes;
        $this->assertSame(['First change', 'Second change', 'Admin change'], $first->pluck('title')->all());
        $this->assertSame([true, false, false, false], [$first[2]->for_admins, $first[2]->for_staff, $first[2]->for_tenants, $first[2]->for_owners]);
        $this->assertSame([true, false, true], [$first[0]->for_staff, $first[0]->for_tenants, $first[0]->for_owners]);
        $this->assertSame('ui', $first[1]->type->value);
        $this->assertSame(['handbook', 'settings', 'subscription'], $first->map(fn ($c) => $c->category->value)->all());
        $picture = Release::where('version', '2')->sole()->changes[1]->after_image;
        Storage::disk(WhatsNewService::DISK)->assertExists($picture);

        // Publish 1 and edit 2 in Release Notes; 3 stays untouched.
        Release::where('version', '1')->update(['status' => 'published', 'published_at' => now()]);
        Release::where('version', '2')->update(['updated_by' => 'admin']);
        foreach ([1 => 'Start', 2 => 'Owners', 3 => 'Later'] as $n => $title) file_put_contents($dir."/update-{$n}.md", $note($n, "{$title} reworded"));
        $seed();

        $this->assertSame('Start', Release::where('version', '1')->value('title'));
        $this->assertSame('Owners', Release::where('version', '2')->value('title'));
        $this->assertSame('Later reworded', Release::where('version', '3')->value('title'));
        $this->assertSame(3, Release::where('version', '3')->sole()->changes()->count());
        Storage::disk(WhatsNewService::DISK)->assertExists($picture);

        // A Page or module longer than the column stops the seeder with a clear message, not a database error.
        file_put_contents($dir.'/update-4.md', str_replace('Page or module:** Handbook', 'Page or module:** '.str_repeat('Long ', 20), $note(4, 'Long')));
        try {
            $seed();
            $this->fail('A long Page or module should stop the seeder.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('longer than 80 characters', $e->getMessage());
        }

        // A mistake in a file stops the seeder with the file name.
        file_put_contents($dir.'/update-4.md', str_replace('Type:** New', 'Type:** Brand new', $note(4, 'Bad')));
        try {
            $seed();
            $this->fail('A bad type should stop the seeder.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('update-4.md', $e->getMessage());
        }
        array_map('unlink', glob($dir.'/update-*.md'));
    }

    public function test_missing_pictures_are_restored_from_docs_without_editing_the_notes(): void
    {
        Storage::fake(WhatsNewService::DISK);
        (new \Database\Seeders\WhatsNewSeeder())->run();
        Release::query()->update(['status' => 'published', 'published_at' => now()]);
        $change = ReleaseChange::whereNotNull('after_image')->firstOrFail();
        $before = $change->only(['before_image', 'after_image', 'updated_at']);
        $disk = Storage::disk(WhatsNewService::DISK);
        $bytes = $disk->get($change->after_image);
        $disk->delete($change->after_image);

        $this->artisan('whats-new:restore-images', ['--dry-run' => true])->assertSuccessful();
        $disk->assertMissing($change->after_image);

        $this->artisan('whats-new:restore-images')->assertSuccessful();
        $this->assertSame($bytes, $disk->get($change->after_image));
        $this->assertEquals($before, $change->fresh()->only(['before_image', 'after_image', 'updated_at']));
    }

    public function test_system_admin_changes_are_for_the_super_admin_only(): void
    {
        $this->release(['version' => '1', 'title' => 'Platform'], [
            ['title' => 'New package screen', 'for_admins' => true, 'for_staff' => false],
            ['title' => 'Faster invoices'],
        ]);

        $this->as('admin')->get('/whats-new')->assertOk()->assertSee('New package screen')->assertSee('Faster invoices');
        $this->as('manager')->get('/whats-new')->assertOk()->assertDontSee('New package screen')->assertSee('Faster invoices');

        Release::query()->delete();
        $this->release(['version' => '2', 'title' => 'Admin only'], [['title' => 'Audit log', 'for_admins' => true, 'for_staff' => false]]);
        $this->as('manager')->get('/whats-new')->assertOk()->assertDontSee('Admin only');
        $this->as('admin')->get('/whats-new')->assertOk()->assertSee('Admin only');
        $this->assertSame(0, app(WhatsNewService::class)->unreadCount(User::find('manager')));
    }

    public function test_changes_are_grouped_by_category_in_category_order(): void
    {
        $this->release(['version' => '1', 'title' => 'Mixed'], [
            ['title' => 'Refund rounding', 'category' => 'refund'],
            ['title' => 'Faster leases', 'category' => 'lease'],
            ['title' => 'Old change without a category'],
            ['title' => 'Check-out preview', 'category' => 'check_out'],
        ]);

        $html = (string) $this->as('manager')->get('/whats-new')->assertOk()->getContent();
        $order = array_map(fn ($text) => strpos($html, $text), ['Lease Check Out', 'Check-out preview', 'Refund rounding', 'General', 'Old change without a category']);
        $this->assertSame($order, array_values(array_filter($order)));
        $this->assertTrue(strpos($html, '>Lease') < strpos($html, 'Faster leases') && strpos($html, 'Faster leases') < strpos($html, 'Lease Check Out'));
        $sorted = $order; sort($sorted);
        $this->assertSame($sorted, $order);

        $this->as('admin')->post('/admin/releases', $this->payload(['changes' => [['type' => 'new', 'category' => 'nope', 'title' => 'X', 'audiences' => ['staff']]]]))
            ->assertSessionHasErrors('changes.0.category');
    }

    public function test_release_note_files_in_docs_are_valid(): void
    {
        $updates = \Database\Seeders\WhatsNewFile::loadAll(base_path('docs/whats-new'));

        $this->assertNotEmpty($updates);
        $this->assertSame(range(1, count($updates)), array_map(fn ($u) => (int) $u['version'], $updates));
    }

    public function test_descriptions_render_markdown_without_raw_html(): void
    {
        $html = app(WhatsNewService::class)->renderDescription("**Bold** <script>alert(1)</script> [x](javascript:alert(1))");

        $this->assertStringContainsString('<strong>Bold</strong>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }
}
