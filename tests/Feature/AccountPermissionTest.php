<?php

namespace Tests\Feature;

use App\Http\Controllers\{AccountPermissionController, SettingsController, TenantsController};
use App\Models\User;
use App\Services\{AccountPermissionService, SettingService};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Blade, DB, Gate, Schema};
use Illuminate\Support\{Str, ViewErrorBag};
use Tests\TestCase;

class AccountPermissionTest extends TestCase
{
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('email');
            $table->string('role');
            $table->string('password')->nullable();
            $table->string('status')->default('active');
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
        });
        foreach (['system' => 'admin', 'abc' => 'agentAdmin', 'def' => 'agentAdmin', 'ghi' => 'ownerAdmin', 'staff-a' => 'staff', 'staff-b' => 'staff'] as $name => $role) {
            $this->ids[$name] = (string) Str::ulid();
            DB::table('users')->insert(['id' => $this->ids[$name], 'name' => $name, 'email' => $name.'@example.com', 'role' => $role, 'email_verified_at' => now()]);
        }
        (require database_path('migrations/2026_11_07_000001_add_account_permissions_to_users_table.php'))->up();
        Schema::create('settings', function (Blueprint $table) {
            $table->id(); $table->string('user_id'); $table->string('key'); $table->text('value'); $table->boolean('is_active')->default(true); $table->timestamps();
        });

        Schema::create('user_management', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id'); $table->softDeletes();
        });
        Schema::create('staff', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id'); $table->string('user_mgnt_id');
        });
        (require database_path('migrations/2026_11_19_000001_add_phone_to_staff_table.php'))->up();
        Schema::create('roles', function (Blueprint $table) {
            $table->increments('id'); $table->string('team_id')->nullable(); $table->string('name'); $table->string('guard_name'); $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->increments('id'); $table->string('name'); $table->string('guard_name');
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->integer('role_id'); $table->integer('permission_id');
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->integer('role_id'); $table->string('model_type'); $table->string('model_id'); $table->string('team_id');
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id')->nullable();
            foreach (['event', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'ip_address', 'user_agent'] as $column) $table->text($column)->nullable();
            $table->timestamps();
        });
        DB::table('user_management')->insert(['id' => 'workspace', 'user_id' => $this->ids['abc']]);
        DB::table('roles')->insert(['id' => 1, 'team_id' => $this->ids['abc'], 'name' => 'Accountant', 'guard_name' => 'web']);
        DB::table('permissions')->insert(['id' => 1, 'name' => 'tenant.edit', 'guard_name' => 'web']);
        DB::table('role_has_permissions')->insert(['role_id' => 1, 'permission_id' => 1]);
        foreach (['staff-a', 'staff-b'] as $name) {
            DB::table('staff')->insert(['id' => $name, 'user_id' => $this->ids[$name], 'user_mgnt_id' => 'workspace']);
            DB::table('model_has_roles')->insert(['role_id' => 1, 'model_type' => User::class, 'model_id' => $this->ids[$name], 'team_id' => $this->ids['abc']]);
        }
    }

    public function test_permission_registration_preserves_existing_grants_and_skips_lookups_when_current(): void
    {
        Schema::table('permissions', fn (Blueprint $table) => $table->timestamps());
        config(['permissions.modules' => ['leases' => ['show', 'check out lease' => ['save draft', 'approve refund']]]]);
        $provider = new \App\Providers\AppServiceProvider(app());
        $provider->boot();
        foreach (['leases.show', 'leases.check out lease', 'leases.save draft', 'leases.approve refund'] as $name) {
            $this->assertTrue(DB::table('permissions')->where('name', $name)->exists());
        }
        $this->assertTrue(DB::table('role_has_permissions')->where('permission_id', 1)->exists());
        DB::enableQueryLog();
        DB::flushQueryLog();
        $provider->boot();
        $permissionReads = collect(DB::getQueryLog())->filter(fn ($entry) =>
            str_starts_with(strtolower($entry['query']), 'select') && str_contains($entry['query'], '"permissions"'));
        // The unchanged permission list is remembered, so page loads skip the sync.
        $this->assertCount(0, $permissionReads);
        DB::disableQueryLog();
        $this->assertSame(5, DB::table('permissions')->count());
    }

    private function user(string $name): User
    {
        return User::findOrFail($this->ids[$name]);
    }

    public function test_ongoing_maintenance_dashboard_permission_requires_both_the_account_and_staff_role_grants(): void
    {
        $ability = 'dashboard.ongoing maintenance list';
        $this->assertContains($ability, AccountPermissionService::names());
        $this->grant('abc', [$ability]);
        $this->assertTrue(Gate::forUser($this->user('abc'))->allows($ability));
        $this->assertFalse(Gate::forUser($this->user('staff-a'))->allows($ability));
        DB::table('permissions')->insert(['id' => 2, 'name' => $ability, 'guard_name' => 'web']);
        DB::table('role_has_permissions')->insert(['role_id' => 1, 'permission_id' => 2]);
        $this->assertTrue(Gate::forUser($this->user('staff-a'))->allows($ability));
        $this->grant('abc', []);
        $this->assertFalse(Gate::forUser($this->user('staff-a'))->allows($ability));
        $this->assertTrue(Gate::forUser($this->user('system'))->allows($ability));
    }

    public function test_staff_role_can_grant_utilities_only_without_invoice_property_or_lease_access(): void
    {
        DB::table('role_has_permissions')->delete();
        foreach (['utilities.tab', 'utilities.enter readings'] as $index => $ability) {
            DB::table('permissions')->insert(['id' => $index + 2, 'name' => $ability, 'guard_name' => 'web']);
            DB::table('role_has_permissions')->insert(['role_id' => 1, 'permission_id' => $index + 2]);
        }
        $gate = Gate::forUser($this->user('staff-a'));
        $this->assertTrue($gate->allows('utilities.tab'));
        $this->assertTrue($gate->allows('utilities.enter readings'));
        $this->assertSame('admin.utilities.index', app(\App\Services\LandingPageService::class)->routeFor($this->user('staff-a')));
        foreach (['invoice.tab', 'property.edit', 'leases.add manual invoice', 'utilities.generate invoices',
            'utilities.manage meters', 'utilities.edit tariffs'] as $ability) $this->assertFalse($gate->allows($ability));
        DB::table('roles')->where('id', 1)->update(['team_id' => $this->ids['def']]);
        // Role grants are read once per user instance (one page load); the next load sees the change.
        $this->assertFalse(Gate::forUser($this->user('staff-a'))->allows('utilities.tab'));
    }

    private function grant(string $name, array $permissions): void
    {
        DB::table('users')->where('id', $this->ids[$name])->update(['account_permissions' => json_encode($permissions)]);
    }

    public function test_passkey_management_requires_account_and_staff_permission(): void
    {
        $ability = 'settings.manage passkeys';
        $this->assertContains($ability, AccountPermissionService::names());
        $this->grant('abc', []);
        $this->assertFalse(Gate::forUser($this->user('abc'))->allows($ability));
        $this->grant('abc', [$ability]);
        $this->assertTrue(Gate::forUser($this->user('abc'))->allows($ability));
        $this->assertFalse(Gate::forUser($this->user('staff-a'))->allows($ability));
        DB::table('permissions')->insert(['id' => 2, 'name' => $ability, 'guard_name' => 'web']);
        DB::table('role_has_permissions')->insert(['role_id' => 1, 'permission_id' => 2]);
        $this->assertTrue(Gate::forUser($this->user('staff-a'))->allows($ability));
        $this->grant('abc', []);
        $this->assertFalse(Gate::forUser($this->user('staff-a'))->allows($ability));
        foreach ([User::ROLE_TENANT, User::ROLE_OWNER] as $role) {
            $portal = new User(['role' => $role]);
            $this->assertTrue(Gate::forUser($portal)->allows($ability));
        }
    }

    public function test_settings_never_exposes_selected_users_passkeys(): void
    {
        $this->prepareSharedSettings();
        (require database_path('migrations/2026_11_24_000001_create_passkey_credentials_table.php'))->up();
        $this->actingAs($this->user('system'));
        $this->get(route('admin.settings.index', ['tab' => 'system']))->assertOk()
            ->assertViewHas('canManagePasskeys', true)->assertSee('id="passkeys"', false);
        $this->get(route('admin.settings.index', ['tab' => 'system', 'account_id' => $this->ids['abc']]))->assertOk()
            ->assertViewHas('canManagePasskeys', false)->assertViewHas('passkeys', fn ($keys) => $keys->isEmpty())
            ->assertDontSee('id="passkeys"', false);
        $this->grant('abc', []);
        $this->actingAs($this->user('abc'));
        $this->get(route('admin.settings.index', ['tab' => 'system']))->assertOk()
            ->assertViewHas('canManagePasskeys', false)->assertDontSee('id="passkeys"', false);
        $this->grant('abc', ['settings.manage passkeys']);
        $this->actingAs($this->user('abc'));
        $this->get(route('admin.settings.index', ['tab' => 'system']))->assertOk()
            ->assertViewHas('canManagePasskeys', true)->assertSee('id="passkeys"', false);
    }

    public function test_authorized_staff_can_create_staff_in_their_own_management_account(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_agree')->default(false);
        });
        Schema::table('staff', function (Blueprint $table) {
            $table->string('role')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        DB::table('permissions')->insert(['id' => 2, 'name' => 'staff.create', 'guard_name' => 'web']);
        DB::table('role_has_permissions')->insert(['role_id' => 1, 'permission_id' => 2]);
        // Creating staff requires both the assigned role and the manager's grant.
        $this->grant('abc', ['staff.create']);
        DB::table('user_management')->insert(['id' => 'other-workspace', 'user_id' => $this->ids['def']]);

        $this->actingAs($this->user('staff-a'))->post(route('admin.staff.store'), [
            'name' => 'New colleague',
            'email' => 'new-colleague@example.com',
            'phone' => '01234567890123456789',
            'password' => 'test-password',
            'password_confirmation' => 'test-password',
            'role' => 'Accountant',
            'verify_email_now' => '1',
            'user_mgnt_id' => 'other-workspace',
        ])->assertRedirect(route('admin.staff.index'))
            ->assertSessionHas('success', 'Staff created successfully!');

        $created = User::where('email', 'new-colleague@example.com')->firstOrFail();
        $this->assertDatabaseHas('staff', [
            'user_id' => $created->id,
            'user_mgnt_id' => 'workspace',
            'role' => 'Accountant',
        ]);
        $this->assertDatabaseHas('staff', ['user_id' => $created->id, 'phone' => '01234567890123456789']);
        $this->assertDatabaseHas('model_has_roles', [
            'model_id' => $created->id,
            'role_id' => 1,
            'team_id' => $this->ids['abc'],
        ]);
        $this->assertTrue(Gate::forUser($created)->allows('staff.create'));

        $this->grant('abc', ['staff.create', 'staff.edit']);
        $this->actingAs($this->user('abc'));
        $update = ['name' => $created->name, 'email' => $created->email, 'role' => 'Accountant', 'is_active' => '1'];
        foreach ([str_repeat('1', 21), '+60123456789', '012 3456789', '012abc', '1e10', '123.45'] as $phone) {
            $this->postJson(route('admin.staff.store'), $update + ['phone' => $phone, 'password' => 'test-password', 'password_confirmation' => 'test-password'])
                ->assertUnprocessable()->assertJsonValidationErrors('phone');
            $this->putJson(route('admin.staff.update', $created->id), $update + ['phone' => $phone])
                ->assertUnprocessable()->assertJsonValidationErrors('phone');
        }
        $this->assertDatabaseHas('staff', ['user_id' => $created->id, 'phone' => '01234567890123456789']);
        $this->put(route('admin.staff.update', $created->id), $update + ['phone' => '0123456789'])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('staff', ['user_id' => $created->id, 'phone' => '0123456789']);
        $this->put(route('admin.staff.update', $created->id), $update)->assertRedirect();
        $this->assertDatabaseHas('staff', ['user_id' => $created->id, 'phone' => '0123456789']);
        $this->put(route('admin.staff.update', $created->id), $update + ['phone' => ''])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('staff', ['user_id' => $created->id, 'phone' => null]);
    }

    public function test_staff_without_create_permission_cannot_use_their_managers_grant(): void
    {
        $this->grant('abc', ['staff.create']);
        $this->actingAs($this->user('staff-a'))->post(route('admin.staff.store'), [
            'email' => 'blocked-colleague@example.com',
        ])->assertRedirect()->assertSessionHas('error', 'You have no permission.');
        $this->assertDatabaseMissing('users', ['email' => 'blocked-colleague@example.com']);
    }

    public function test_staff_create_page_redirects_to_the_reusable_modal_and_preserves_authorization(): void
    {
        $this->actingAs($this->user('abc'))->get(route('admin.staff.create'))
            ->assertRedirect(route('admin.staff.index', ['create' => 1]));
        $this->grant('abc', []);
        $this->actingAs($this->user('abc'));
        $this->assertSame('errors.403', app(\App\Http\Controllers\StaffController::class)->create(request())->name());
    }

    public function test_staff_list_reuses_creation_modal_with_scoped_management_roles(): void
    {
        view()->share('errors', new ViewErrorBag());
        Schema::table('staff', fn (Blueprint $table) => $table->timestamps());
        DB::table('user_management')->insert(['id' => 'other-workspace', 'user_id' => $this->ids['def']]);
        DB::table('roles')->insert(['id' => 2, 'team_id' => $this->ids['def'], 'name' => 'Other role', 'guard_name' => 'web']);
        $source = file_get_contents(resource_path('views/adminSide/userManagement/staff/index.blade.php'));
        $source = str_replace(['<x-app-layout>', '</x-app-layout>'], ['<div>', '</div>'], $source);

        foreach (['abc', 'system'] as $actor) {
            $this->actingAs($this->user($actor));
            $view = app(\App\Http\Controllers\StaffController::class)->index(request());
            $data = $view->getData();
            $modalData = $data['staffCreateData'];
            if ($actor === 'abc') {
                $this->assertSame('workspace', $modalData['managementId']);
                $this->assertSame([], $modalData['managementOptions']);
                $this->assertSame(['Accountant'], $modalData['roles']->pluck('name')->all());
            } else {
                $this->assertCount(2, $modalData['managementOptions']);
                $this->assertSame(['Accountant'], $modalData['managementOptions'][0]['roles']->pluck('name')->all());
                $this->assertSame(['Other role'], $modalData['managementOptions'][1]['roles']->pluck('name')->all());
            }
            $html = Blade::render($source, array_merge($data, ['errors' => new ViewErrorBag()]));
            $this->assertStringContainsString('quick-staff-name', $html);
            $this->assertStringContainsString('submitStaff($el)', $html);
            $this->assertStringNotContainsString(route('admin.staff.create'), $html);
        }
    }

    public function test_staff_fee_category_access_requires_both_manager_and_role_grants(): void
    {
        DB::table('permissions')->insert(['id' => 2, 'name' => 'fee types.deposit', 'guard_name' => 'web']);
        DB::table('role_has_permissions')->insert(['role_id' => 1, 'permission_id' => 2]);
        $this->grant('abc', ['fee types.deposit']);
        $this->actingAs($this->user('staff-a'));
        $this->assertSame(['deposit'], \App\Services\FeeTypeService::allowedCategories());
        $this->grant('abc', []);
        // The manager is looked up once per page load; the next page load sees the removed grant.
        $this->actingAs($this->user('staff-a'));
        $this->assertSame([], \App\Services\FeeTypeService::allowedCategories());
        $this->assertDatabaseHas('role_has_permissions', ['role_id' => 1, 'permission_id' => 2]);
    }

    public function test_migration_preserves_existing_accounts_and_new_accounts_start_without_grants(): void
    {
        foreach (['abc', 'def', 'ghi'] as $name) {
            $this->assertEquals(AccountPermissionService::names(), $this->user($name)->account_permissions);
        }
        $new = new User(['role' => 'agentAdmin']);
        $this->assertFalse(Gate::forUser($new)->allows('tenant.edit'));
        $this->assertNotContains('account_permissions', $new->getFillable());
    }

    public function test_accounts_with_the_same_type_have_independent_permissions_and_role_gates_remain(): void
    {
        $this->grant('abc', ['tenant.edit']);
        $this->grant('def', ['tenant.create']);
        $this->grant('ghi', []);
        $this->assertTrue(Gate::forUser($this->user('abc'))->allows('tenant.edit'));
        $this->assertFalse(Gate::forUser($this->user('def'))->allows('tenant.edit'));
        $this->assertTrue(Gate::forUser($this->user('def'))->allows('tenant.create'));
        $this->assertFalse(Gate::forUser($this->user('ghi'))->allows('tenant.edit'));
        $this->assertTrue(Gate::forUser($this->user('ghi'))->allows('owner-admin'));
        $this->assertTrue(Gate::forUser($this->user('abc'))->allows('agent-admin'));
        $this->assertFalse(Gate::forUser($this->user('ghi'))->allows('agent-admin'));
        $this->assertTrue(Gate::forUser($this->user('system'))->allows('tenant.edit'));
    }

    public function test_staff_access_requires_manager_grants_without_rewriting_shared_roles(): void
    {
        $this->actingAs($this->user('def'));
        // Gate::forUser must resolve the staff's own manager, not the signed-in account.
        foreach (['staff-a', 'staff-b'] as $staff) {
            $this->assertTrue(Gate::forUser($this->user($staff))->allows('tenant.edit'));
            $this->assertFalse(Gate::forUser($this->user($staff))->allows('tenant.create'));
        }
        $this->grant('abc', []);
        $this->assertFalse(Gate::forUser($this->user('abc'))->allows('tenant.edit'));
        foreach (['staff-a', 'staff-b'] as $staff) {
            $this->assertFalse(Gate::forUser($this->user($staff))->allows('tenant.edit'));
        }
        $this->assertSame(1, DB::table('role_has_permissions')->count());
        $this->assertSame(2, DB::table('model_has_roles')->count());
        $this->assertTrue(Gate::forUser($this->user('def'))->allows('tenant.edit'));
        $this->grant('abc', ['tenant.edit']);
        $this->assertTrue(Gate::forUser($this->user('staff-a'))->allows('tenant.edit'));
        DB::table('role_has_permissions')->delete();
        $this->assertFalse(Gate::forUser($this->user('staff-a'))->allows('tenant.edit'));
    }

    public function test_staff_cannot_inherit_a_role_from_another_workspace(): void
    {
        DB::table('roles')->where('id', 1)->update(['team_id' => $this->ids['def']]);
        $this->assertFalse(Gate::forUser($this->user('staff-a'))->allows('tenant.edit'));
    }

    public function test_processing_fee_controls_require_both_manager_and_staff_permissions(): void
    {
        $abilities = ['invoice.edit processing fee', 'invoice.remove processing fee'];
        foreach ($abilities as $index => $ability) {
            DB::table('permissions')->insert(['id' => $index + 2, 'name' => $ability, 'guard_name' => 'web']);
        }
        $source = file_get_contents(resource_path('views/components/modals/payment-modal.blade.php'));
        $section = substr($source, strpos($source, '{{-- Processing fee follows'));
        $section = substr($section, 0, strpos($section, '{{-- Cancelled Penalty State'));

        foreach ([false, true] as $managerAllowed) {
            $this->grant('abc', $managerAllowed ? $abilities : []);
            foreach ([false, true] as $staffAllowed) {
                DB::table('role_has_permissions')->whereIn('permission_id', [2, 3])->delete();
                if ($staffAllowed) {
                    DB::table('role_has_permissions')->insert([
                        ['role_id' => 1, 'permission_id' => 2],
                        ['role_id' => 1, 'permission_id' => 3],
                    ]);
                }
                foreach ($abilities as $ability) {
                    $this->assertSame($managerAllowed, Gate::forUser($this->user('abc'))->allows($ability));
                    foreach (['staff-a', 'staff-b'] as $staff) {
                        $this->assertSame($staffAllowed && $managerAllowed, Gate::forUser($this->user($staff))->allows($ability));
                    }
                }
                foreach (['abc' => $managerAllowed, 'staff-a' => $staffAllowed && $managerAllowed] as $actor => $allowed) {
                    $this->actingAs($this->user($actor));
                    $html = Blade::render($section);
                    $this->assertSame(!$allowed, str_contains($html, 'readonly'));
                    $this->assertSame($allowed, str_contains($html, 'Cancel/Remove Processing Fee'));
                }
            }
        }
    }

    public function test_manager_can_only_delegate_processing_fee_permissions_they_have(): void
    {
        $this->grant('abc', ['settings.edit user role']);
        DB::table('permissions')->insert([
            ['id' => 2, 'name' => 'invoice.edit processing fee', 'guard_name' => 'web'],
            ['id' => 3, 'name' => 'invoice.remove processing fee', 'guard_name' => 'web'],
        ]);
        $this->actingAs($this->user('abc'));
        $url = route('admin.settings.user-role-permissions.update');
        $payload = ['permissions' => [1 => [
            'invoice.edit processing fee' => '1',
            'invoice.remove processing fee' => '1',
        ]]];
        $this->put($url, $payload)->assertRedirect()->assertSessionHas('error', 'You have no permission.');
        $this->assertDatabaseHas('role_has_permissions', ['role_id' => 1, 'permission_id' => 1]);
        $this->assertFalse(Gate::forUser($this->user('staff-a'))->allows('invoice.edit processing fee'));

        $this->grant('abc', ['settings.edit user role', 'invoice.edit processing fee', 'invoice.remove processing fee']);
        $this->actingAs($this->user('abc'));
        $this->put($url, $payload)->assertRedirect()->assertSessionHas('success');
        $this->assertTrue(Gate::forUser($this->user('staff-a'))->allows('invoice.edit processing fee'));
        $this->grant('abc', []);
        $this->assertFalse(Gate::forUser($this->user('staff-a'))->allows('invoice.edit processing fee'));
        $this->assertDatabaseHas('role_has_permissions', ['role_id' => 1, 'permission_id' => 2]);
    }

    public function test_existing_staff_role_editor_still_changes_shared_permissions_only_in_its_workspace(): void
    {
        DB::table('roles')->insert(['id' => 2, 'team_id' => $this->ids['def'], 'name' => 'Accountant', 'guard_name' => 'web']);
        DB::table('role_has_permissions')->insert(['role_id' => 2, 'permission_id' => 1]);
        $originalAccountGrants = $this->user('abc')->account_permissions;
        $this->actingAs($this->user('abc'));
        $url = route('admin.settings.user-role-permissions.update');
        $this->put($url, ['permissions' => []])->assertRedirect()
            ->assertSessionHas('success', 'Staff role permissions updated successfully.');
        $this->assertFalse(Gate::forUser($this->user('staff-a'))->allows('tenant.edit'));
        $this->assertFalse(Gate::forUser($this->user('staff-b'))->allows('tenant.edit'));
        $this->assertTrue(DB::table('role_has_permissions')->where('role_id', 2)->exists());
        $this->assertSame($originalAccountGrants, $this->user('abc')->account_permissions);

        $this->put($url, ['permissions' => [1 => ['tenant.edit' => '1']]])->assertRedirect();
        $this->assertTrue(Gate::forUser($this->user('staff-a'))->allows('tenant.edit'));
        $this->assertTrue(Gate::forUser($this->user('staff-b'))->allows('tenant.edit'));
    }

    public function test_role_creation_cannot_assign_permissions_missing_from_the_manager(): void
    {
        $this->grant('abc', ['settings.create new role']);
        $this->actingAs($this->user('abc'));
        $payload = ['name' => 'New role', 'permissions' => ['tenant.edit']];
        $this->post(route('admin.roles.store'), $payload)->assertRedirect()->assertSessionHas('error', 'You have no permission.');
        $this->assertDatabaseMissing('roles', ['name' => 'New role']);

        $this->grant('abc', ['settings.create new role', 'tenant.edit']);
        $this->actingAs($this->user('abc'));
        $this->postJson(route('admin.roles.store'), $payload)->assertCreated();
        $this->assertDatabaseHas('roles', ['name' => 'New role', 'team_id' => $this->ids['abc']]);
    }

    public function test_rejected_role_batch_does_not_partially_clear_other_roles(): void
    {
        $this->grant('abc', ['settings.edit user role', 'tenant.edit']);
        DB::table('roles')->insert(['id' => 2, 'team_id' => $this->ids['abc'], 'name' => 'Second role', 'guard_name' => 'web']);
        $this->actingAs($this->user('abc'))->put(route('admin.settings.user-role-permissions.update'), [
            'permissions' => [1 => [], 2 => ['invoice.edit processing fee' => '1']],
        ])->assertRedirect()->assertSessionHas('error', 'You have no permission.');
        $this->assertDatabaseHas('role_has_permissions', ['role_id' => 1, 'permission_id' => 1]);
        $this->assertSame(1, DB::table('role_has_permissions')->count());
    }

    public function test_staff_editor_disables_permissions_not_granted_to_the_manager(): void
    {
        $this->grant('abc', ['settings.create new role', 'settings.edit user role', 'tenant.edit']);
        $this->actingAs($this->user('abc'));
        $html = view('adminSide.setting.partials.staff-role-permissions', [
            'roles' => \App\Models\Role::with('permissions')->where('team_id', $this->ids['abc'])->get(),
            'modules' => config('permissions.modules'), 'errors' => new ViewErrorBag(),
        ])->render();
        $this->assertStringContainsString('value="invoice.edit processing fee" x-model="selected" :disabled="!editingPermissions || true"', $html);
        $this->assertStringContainsString('value="tenant.edit" x-model="selected" :disabled="!editingPermissions || false"', $html);
        $this->assertMatchesRegularExpression('/value="invoice.edit processing fee"\s+disabled/', $html);
    }

    public function test_system_admin_can_save_only_the_selected_account_and_clear_all_grants(): void
    {
        $this->actingAs($this->user('system'));
        $url = route('admin.settings.account-permissions.update', $this->user('abc'));
        $settingsUrl = route('admin.settings.index', ['tab' => 'permissions', 'account_id' => $this->ids['abc']]);
        $this->put($url, ['permissions' => ['tenant.edit']])->assertRedirect($settingsUrl)
            ->assertSessionHas('success', 'Permissions updated for abc.');
        $this->assertSame(['tenant.edit'], $this->user('abc')->account_permissions);
        $this->assertContains('tenant.create', $this->user('def')->account_permissions);
        $this->assertSame(1, DB::table('role_has_permissions')->count());
        $this->assertSame(1, DB::table('audit_logs')->count());
        $this->put($url, ['permissions' => ['settings.system tab']])->assertRedirect($settingsUrl)
            ->assertSessionHasErrors('permissions.0', null, 'accountPermissions')->assertSessionHas('error');
        $this->assertSame(['tenant.edit'], $this->user('abc')->account_permissions);
        $this->put($url, [])->assertRedirect();
        $this->assertSame([], $this->user('abc')->account_permissions);
    }

    public function test_account_admins_and_staff_cannot_change_account_grants(): void
    {
        foreach (['abc', 'ghi', 'staff-a'] as $name) {
            $this->actingAs($this->user($name))->putJson(route('admin.settings.account-permissions.update', $this->user('def')), ['permissions' => []])->assertForbidden();
            // Account types are set on the Anysio Hub only, otherwise
            // an account could change itself to admin and bypass its grants.
            $this->putJson('/admin/userManagement/workspace', ['role_type' => 'admin'])->assertNotFound();
        }
        $this->assertNotEmpty($this->user('def')->account_permissions);
    }

    public function test_unknown_permissions_and_non_manager_targets_are_rejected(): void
    {
        $this->actingAs($this->user('system'));
        $this->putJson(route('admin.settings.account-permissions.update', $this->user('abc')), ['permissions' => ['super-admin']])->assertUnprocessable();
        $this->putJson(route('admin.settings.account-permissions.update', $this->user('staff-a')), ['permissions' => []])->assertNotFound();
        $this->assertNotEmpty($this->user('abc')->account_permissions);
    }

    public function test_admin_role_gate_cannot_bypass_a_denied_controller_action(): void
    {
        foreach (['abc', 'ghi', 'staff-a'] as $name) {
            $this->grant($name, []);
            $this->actingAs($this->user($name));
            $response = app(TenantsController::class)->create();
            $this->assertSame(302, $response->getStatusCode());
            $this->assertSame('You have no permission.', session('error'));
        }
    }

    public function test_settings_requests_cannot_bypass_section_permissions(): void
    {
        $this->grant('abc', []);
        $this->actingAs($this->user('abc'));
        foreach ([
            ['payment_config' => ['allow_unpaid_penalty' => true]],
            ['pending_renewal_config' => ['number' => 3]],
            ['fee_types_config' => []],
            ['settings' => ['late_penalty_config' => ['amount' => 10]]],
        ] as $payload) {
            $this->patch(route('admin.settings.update'), $payload)->assertRedirect()->assertSessionHas('error', 'You have no permission.');
        }
    }

    private function prepareSharedSettings(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id'); $table->string('created_by');
        });
        Schema::create('owners', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id'); $table->string('agent_id');
        });
        (require database_path('migrations/2026_01_03_144458_create_fee_type_table.php'))->up();
        (require database_path('migrations/2026_10_20_112823_add_prices_to_fee_types_table.php'))->up();
        foreach (\App\Services\FeeTypeService::REFERENCE_TABLES as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id(); $table->string('fee_type_id')->nullable();
            });
        }
        Schema::table('permissions', fn (Blueprint $table) => $table->timestamps());
        Schema::create('invoices', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id'); $table->string('context'); $table->string('status'); $table->softDeletes(); $table->timestamps();
        });
        Schema::create('utility_services', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('management_user_id'); $table->string('type'); $table->softDeletes();
        });
        // Settings -> Lease lists the account's unit floors and types for Use of Premises.
        Schema::create('properties', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('created_by')->nullable(); $table->string('owner_id')->nullable();
        });
        Schema::create('units', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('property_id'); $table->string('owner_id')->nullable();
            $table->string('floor')->nullable(); $table->string('type')->nullable(); $table->string('address')->nullable();
        });
        Schema::create('document_templates', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id')->nullable(); $table->string('parent_id')->nullable();
            $table->string('title')->nullable(); $table->integer('version')->default(1); $table->string('category'); $table->string('status');
        });
        $this->mock(\App\Services\UtilityTariffManagementService::class)->shouldReceive('catalog')->andReturn([]);
        $this->mock(\App\Services\UtilitySetupService::class)->shouldReceive('managedLocations')->andReturn(collect());
    }

    public function test_settings_uses_shared_page_and_super_admin_account_selector(): void
    {
        $this->prepareSharedSettings();
        $this->actingAs($this->user('system'));
        $response = $this->get(route('admin.settings.index', ['account_id' => $this->ids['abc']]));
        $response->assertOk()->assertViewIs('adminSide.setting.index')->assertViewHas('settingsAccountId', $this->ids['abc'])
            ->assertSee('Select User')->assertSee('Staff Role Permissions')->assertSee('Create New Role')
            ->assertSee('Accountant')->assertSee('Account Permissions')
            ->assertSee('action="'.route('admin.settings.account-permissions.update', $this->user('abc')).'"', false)
            ->assertSee('abc - abc@example.com - agentAdmin')
            ->assertSee('staff-a - staff-a@example.com - staff (abc)')
            ->assertSee('staff-b - staff-b@example.com - staff (abc)')
            ->assertSee('name="account_id" value="'.$this->ids['abc'].'"', false);
        $this->assertCount(6, $response->original->getData()['settingsAccounts']);
        $this->assertSame($this->ids['system'], get_effective_user()->id);
        foreach (['payment', 'lease', 'utility', 'fee-types', 'system', 'permissions'] as $tab) {
            $response->assertSee("activeTab = '$tab'", false);
        }
        $this->get(route('admin.settings.index', ['tab' => 'permissions', 'account_id' => $this->ids['ghi']]))
            ->assertOk()->assertSee('Staff Role Permissions')
            ->assertSee('action="'.route('admin.settings.account-permissions.update', $this->user('ghi')).'"', false)
            ->assertDontSee('Accountant');
    }

    public function test_settings_selector_hides_unverified_users_but_keeps_staff_boss_labels(): void
    {
        $this->prepareSharedSettings();
        DB::table('users')->whereIn('id', [$this->ids['abc'], $this->ids['def'], $this->ids['staff-b']])->update(['email_verified_at' => null]);
        $this->actingAs($this->user('system'));
        $response = $this->get(route('admin.settings.index'))->assertOk();
        $this->assertEqualsCanonicalizing([$this->ids['system'], $this->ids['ghi'], $this->ids['staff-a']],
            $response->original->getData()['settingsAccounts']->modelKeys());
        $response->assertSee('staff-a - staff-a@example.com - staff (abc)');
        $this->assertSame('abc', $response->original->getData()['staffBossNames'][$this->ids['staff-a']]);
    }

    public function test_super_admin_selection_changes_settings_fees_and_roles_without_changing_the_actor(): void
    {
        $this->prepareSharedSettings();
        $subscriptions = $this->mock(\App\Services\SubscriptionService::class);
        $subscriptions->shouldNotReceive('ensureRenewalInvoice');
        $subscriptions->shouldNotReceive('requiresPayment');
        foreach (['abc' => 9, 'def' => 19] as $name => $days) {
            DB::table('settings')->insert(['user_id' => $this->ids[$name], 'key' => 'due_date_config', 'value' => json_encode(['days' => $days])]);
            \Illuminate\Database\Eloquent\Model::withoutEvents(fn () => \App\Models\FeeType::create([
                'user_id' => $this->ids[$name], 'name' => $name.' private fee', 'category' => 'item', 'is_system' => false, 'is_active' => true,
            ]));
        }
        DB::table('roles')->insert(['id' => 2, 'team_id' => $this->ids['def'], 'name' => 'Other team role', 'guard_name' => 'web']);
        $this->actingAs($this->user('system'));
        foreach (['abc' => 9, 'def' => 19] as $name => $days) {
            $response = $this->get(route('admin.settings.index', ['account_id' => $this->ids[$name], 'tab' => 'permissions']));
            $response->assertOk()->assertViewHas('settingsAccountId', $this->ids[$name]);
            $data = $response->original->getData();
            $this->assertSame($days, data_get($data, 'settings.due_date_config.value.days'));
            $this->assertSame([$name.' private fee'], $data['feeTypes']->pluck('name')->all());
            $this->assertSame([$this->ids[$name]], $data['roles']->pluck('team_id')->unique()->all());
            $this->assertSame($this->ids['system'], get_effective_user()->id);
        }
        $this->get(route('admin.settings.index'))->assertOk()->assertViewHas('settingsAccountId', $this->ids['system']);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_normal_account_settings_still_run_subscription_checks_for_its_own_account(): void
    {
        $this->prepareSharedSettings();
        $this->grant('abc', ['profile menu.setting', 'settings.payment tab']);
        $this->actingAs($this->user('abc'));
        $subscriptions = $this->mock(\App\Services\SubscriptionService::class);
        $subscriptions->shouldReceive('ensureRenewalInvoice')->once()
            ->with(\Mockery::on(fn ($user) => $user->id === $this->ids['abc']))->andReturnNull();
        $subscriptions->shouldReceive('requiresPayment')->once()->andReturnFalse();
        $this->get(route('admin.settings.index'))->assertOk()->assertDontSee('id="settings-account"', false);
    }

    public function test_super_admin_saves_only_selected_account_payment_and_lease_settings(): void
    {
        $this->prepareSharedSettings();
        $this->actingAs($this->user('system'));
        $this->patch(route('admin.settings.update'), ['account_id' => $this->ids['def'], 'tab' => 'lease', 'due_date_config' => ['days' => 18]])
            ->assertRedirect(route('admin.settings.index', ['tab' => 'lease', 'account_id' => $this->ids['def']]));
        $this->patch(route('admin.settings.update'), ['account_id' => $this->ids['def'], 'tab' => 'payment', 'payment_config' => ['allow_unpaid_penalty' => true]])
            ->assertRedirect(route('admin.settings.index', ['tab' => 'payment', 'account_id' => $this->ids['def']]));
        $this->assertSame(18, data_get(app(SettingService::class)->getEffectiveSettings($this->ids['def']), 'due_date_config.value.days'));
        $this->assertTrue(data_get(app(SettingService::class)->getEffectiveSettings($this->ids['def']), 'payment_config.value.allow_unpaid_penalty'));
        $this->assertSame(0, DB::table('settings')->where('user_id', '!=', $this->ids['def'])->count());
        $this->patchJson(route('admin.settings.update'), ['due_date_config' => ['days' => 27]])->assertUnprocessable()->assertJsonValidationErrors('account_id');
    }

    public function test_super_admin_portal_notifications_use_the_selected_account(): void
    {
        $this->prepareSharedSettings();
        $this->actingAs($this->user('system'));
        foreach (['def', 'staff-a'] as $name) {
            $this->patch(route('admin.settings.update'), ['account_id' => $this->ids[$name], 'notification_preferences' => ['enabled' => false]])
                ->assertRedirect(route('admin.settings.index', ['tab' => 'system', 'account_id' => $this->ids[$name]]));
            $this->assertFalse(app(\App\Services\PortalNotificationSettings::class)->allows($this->ids[$name]));
            $this->patchJson(route('admin.settings.update'), ['account_id' => $this->ids[$name], 'notification_preferences' => ['enabled' => true]])
                ->assertOk()->assertJsonPath('success', true)->assertJsonPath('enabled', true)->assertJsonPath('session_status.type', 'success');
        }
        $this->assertSame(0, DB::table('settings')->whereNotIn('user_id', [$this->ids['def'], $this->ids['staff-a']])->count());
    }

    public function test_tenants_and_owners_see_only_their_own_single_notification_setting(): void
    {
        $this->prepareSharedSettings();
        foreach (['tenant', 'owner'] as $role) {
            $id = (string) Str::ulid();
            DB::table('users')->insert(['id' => $id, 'name' => $role.' user', 'email' => $role.'@example.test', 'role' => $role, 'email_verified_at' => now()]);
            $user = User::findOrFail($id);
            $this->actingAs($user);
            $response = $this->get(route('admin.settings.index'));
            $response->assertOk()->assertViewHas('personalSettingsOnly', true)->assertSee(ucfirst($role).' Settings')
                ->assertDontSee($role === 'tenant' ? 'Owner Settings' : 'Tenant Settings')
                ->assertDontSee('Early Payment Notification Settings')->assertDontSee('Select User');
            $this->assertSame(1, substr_count($response->getContent(), 'id="personal-notifications-enabled"'));
            foreach (['roles', 'feeTypes', 'settings'] as $key) $this->assertArrayNotHasKey($key, $response->original->getData());
            $this->patch(route('admin.settings.update'), ['notification_preferences' => ['enabled' => false]])->assertRedirect();
            $this->assertDatabaseHas('settings', ['user_id' => $id, 'key' => \App\Services\PortalNotificationSettings::PERSONAL_KEY]);
            $this->patchJson(route('admin.settings.update'), ['account_id' => $this->ids['abc'], 'notification_preferences' => ['enabled' => false]])->assertForbidden();
            $this->patch(route('admin.settings.update'), ['payment_config' => ['allow_unpaid_penalty' => true]])->assertRedirect()->assertSessionHas('error');
            $this->actingAs($this->user('system'));
            $adminView = $this->get(route('admin.settings.index', ['account_id' => $id, 'tab' => 'payment']));
            $adminView->assertOk()->assertViewHas('personalSettingsOnly', true)->assertSee(ucfirst($role).' Settings')->assertDontSee('Staff Role Permissions');
            $this->assertSame(1, substr_count($adminView->getContent(), 'id="personal-notifications-enabled"'));
            $this->postJson(route('admin.roles.store'), ['account_id' => $id, 'name' => 'Not a management role'])->assertNotFound();
        }
    }

    public function test_staff_personal_preferences_never_modify_their_managers_preferences(): void
    {
        $this->prepareSharedSettings();
        $this->actingAs($this->user('staff-a'));
        $this->get(route('admin.settings.index'))->assertOk()->assertViewHas('settingsUser', fn ($user) => $user->id === $this->ids['staff-a']);
        $this->patch(route('admin.settings.update'), ['notification_preferences' => ['enabled' => false]])->assertRedirect();
        $this->assertDatabaseHas('settings', ['user_id' => $this->ids['staff-a'], 'key' => \App\Services\PortalNotificationSettings::PERSONAL_KEY]);
        $this->assertDatabaseMissing('settings', ['user_id' => $this->ids['abc']]);
        $this->patchJson(route('admin.settings.update'), ['account_id' => $this->ids['abc'], 'notification_preferences' => ['enabled' => true]])->assertForbidden();
        $this->patchJson(route('admin.settings.update'), ['notification_preferences' => ['enabled' => true]])
            ->assertOk()->assertJsonPath('enabled', true);
    }

    public function test_selected_account_is_enforced_for_fee_creation_updates_and_deletion(): void
    {
        $this->prepareSharedSettings();
        $this->actingAs($this->user('system'));
        $response = $this->postJson(route('admin.fee-types.store'), ['account_id' => $this->ids['def'], 'name' => 'Selected fee', 'category' => 'item'])->assertOk();
        $feeId = $response->json('feeType.id');
        $this->assertDatabaseHas('fee_types', ['id' => $feeId, 'user_id' => $this->ids['def']]);
        $this->putJson(route('admin.fee-types.batch'), ['account_id' => $this->ids['abc'], 'fees' => [['id' => $feeId, 'name' => 'Forged']]])->assertNotFound();
        $this->deleteJson(route('admin.fee-types.destroy', $feeId), ['account_id' => $this->ids['abc']])->assertNotFound();
        $this->putJson(route('admin.fee-types.batch'), ['account_id' => $this->ids['def'], 'fees' => [['id' => $feeId, 'name' => 'Renamed']]])->assertOk()->assertJsonPath('success', true);
        $this->deleteJson(route('admin.fee-types.destroy', $feeId), ['account_id' => $this->ids['def']])->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseMissing('fee_types', ['id' => $feeId]);
    }

    public function test_super_admin_creates_edits_and_deletes_roles_only_in_selected_account(): void
    {
        $this->prepareSharedSettings();
        $this->grant('def', ['tenant.edit']);
        $this->actingAs($this->user('system'));
        $response = $this->postJson(route('admin.roles.store'), ['account_id' => $this->ids['def'], 'name' => 'Selected role', 'permissions' => ['tenant.edit']])->assertCreated();
        $roleId = $response->json('role.id');
        $this->assertDatabaseHas('roles', ['id' => $roleId, 'team_id' => $this->ids['def']]);
        $this->put(route('admin.settings.user-role-permissions.update'), ['account_id' => $this->ids['abc'], 'permissions' => [$roleId => ['tenant.edit' => '1']]])
            ->assertRedirect()->assertSessionHas('error', 'You have no permission.');
        $this->put(route('admin.settings.user-role-permissions.update'), ['account_id' => $this->ids['def'], 'permissions' => []])
            ->assertRedirect(route('admin.settings.index', ['tab' => 'permissions', 'account_id' => $this->ids['def']]));
        $this->assertDatabaseHas('role_has_permissions', ['role_id' => 1, 'permission_id' => 1]);
        $this->assertDatabaseMissing('role_has_permissions', ['role_id' => $roleId]);
        $this->delete(route('admin.roles.destroy', $roleId), ['account_id' => $this->ids['abc']])->assertRedirect()->assertSessionHas('error');
        $this->assertDatabaseHas('roles', ['id' => $roleId]);
        $this->delete(route('admin.roles.destroy', $roleId), ['account_id' => $this->ids['def'], 'active_tab' => 'permissions'])
            ->assertRedirect(route('admin.settings.index', ['tab' => 'permissions', 'account_id' => $this->ids['def']]));
        $this->assertDatabaseMissing('roles', ['id' => $roleId]);
    }

    public function test_other_users_cannot_select_accounts_and_normal_settings_have_no_selector(): void
    {
        $this->prepareSharedSettings();
        $this->grant('abc', ['profile menu.setting', 'settings.payment tab', 'settings.edit recurring invoice', 'settings.user role tab']);
        $this->actingAs($this->user('abc'));
        $this->get(route('admin.settings.index'))->assertOk()->assertDontSee('id="settings-account"', false)
            ->assertSee('Staff Role Permissions')->assertDontSee('Save Account Permissions');
        $this->getJson(route('admin.settings.index', ['account_id' => $this->ids['def']]))->assertForbidden();
        $this->patchJson(route('admin.settings.update'), ['account_id' => $this->ids['def'], 'due_date_config' => ['days' => 32]])->assertForbidden();
        $this->postJson(route('admin.roles.store'), ['account_id' => $this->ids['def'], 'name' => 'Forged'])->assertForbidden();
        $this->assertSame(0, DB::table('settings')->count());
        $this->actingAs($this->user('staff-a'));
        $this->getJson(route('admin.settings.index', ['account_id' => $this->ids['def']]))->assertForbidden();
    }

    public function test_all_user_selection_rejects_invalid_and_conflicting_ids_and_non_management_business_actions(): void
    {
        $this->prepareSharedSettings();
        $this->actingAs($this->user('system'));
        foreach ([$this->ids['staff-a']] as $id) {
            $this->get(route('admin.settings.index', ['account_id' => $id]))->assertOk()->assertViewHas('personalSettingsOnly', true);
            $this->patchJson(route('admin.settings.update'), ['account_id' => $id, 'due_date_config' => ['days' => 99]])->assertNotFound();
        }
        $this->getJson(route('admin.settings.index', ['account_id' => (string) Str::ulid()]))->assertNotFound();
        $this->patchJson(route('admin.settings.update'), ['account_id' => $this->ids['abc'], 'management_user_id' => $this->ids['def']])->assertForbidden();
        $this->postJson(route('admin.roles.store'), ['account_id' => $this->ids['abc'], 'user_id' => $this->ids['def'], 'name' => 'Conflicting target'])->assertForbidden();
    }

    public function test_system_admin_can_view_all_tabs_and_save_their_own_settings(): void
    {
        $this->prepareSharedSettings();
        $this->actingAs($this->user('system'));
        $response = $this->get(route('admin.settings.index'))->assertOk()->assertViewHas('personalSettingsOnly', false);
        foreach (['payment', 'lease', 'utility', 'fee-types', 'permissions', 'system'] as $tab) {
            $response->assertSee("activeTab = '$tab'", false);
        }
        $response->assertSee('Early Payment Notification Settings');
        $this->patch(route('admin.settings.update'), ['account_id' => $this->ids['system'], 'tab' => 'lease', 'due_date_config' => ['days' => 12]])
            ->assertRedirect(route('admin.settings.index', ['tab' => 'lease', 'account_id' => $this->ids['system']]));
        $this->assertSame(12, data_get(app(SettingService::class)->getEffectiveSettings($this->ids['system']), 'due_date_config.value.days'));
        $this->assertDatabaseMissing('settings', ['user_id' => $this->ids['abc']]);
    }

    public function test_selected_account_does_not_change_global_system_settings_scope(): void
    {
        $this->prepareSharedSettings();
        $this->actingAs($this->user('system'));
        $this->patch(route('admin.settings.update'), ['account_id' => $this->ids['def'], 'early_payment_config' => ['number' => 3, 'mode' => 'days', 'is_active' => '0']])
            ->assertRedirect()->assertSessionHas('error');
        $this->patch(route('admin.settings.update'), ['account_id' => $this->ids['system'], 'early_payment_config' => ['number' => 3, 'mode' => 'days', 'is_active' => '0']])
            ->assertRedirect(route('admin.settings.index', ['tab' => 'system', 'account_id' => $this->ids['system']]));
        $this->assertDatabaseHas('settings', ['user_id' => $this->ids['system'], 'key' => 'early_payment_config', 'is_active' => false]);
        $this->assertDatabaseMissing('settings', ['user_id' => $this->ids['def']]);
    }

    public function test_utility_settings_actions_use_selected_account_and_preserve_selection(): void
    {
        $this->prepareSharedSettings();
        $this->actingAs($this->user('system'));
        $this->mock(\App\Services\UtilityTariffManagementService::class)->shouldReceive('save')->once()
            ->with(\Mockery::on(fn ($user) => $user->id === $this->ids['def']), ['name' => 'Selected rates'], false)
            ->andReturn(new \App\Models\UtilityTariffVersion(['version' => 2]));
        $this->post(route('admin.utilities.tariffs.store'), ['account_id' => $this->ids['def'], 'tariff' => ['name' => 'Selected rates']])
            ->assertRedirect(route('admin.settings.index', ['tab' => 'utility', 'management_user_id' => $this->ids['def']]));
    }

    public function test_staff_role_editor_renders_shared_controls_and_preserves_its_submission_format(): void
    {
        $this->actingAs($this->user('abc'));
        $html = view('adminSide.setting.partials.staff-role-permissions', [
            'roles' => \App\Models\Role::with('permissions')->where('team_id', $this->ids['abc'])->get(),
            'modules' => config('permissions.modules'),
            'errors' => new ViewErrorBag(),
        ])->render();
        $this->assertStringContainsString('Staff Role Permissions', $html);
        $this->assertStringContainsString('Search roles...', $html);
        $this->assertStringContainsString('permissions[1][', $html);
        $this->assertStringContainsString('role="switch"', $html);
        $this->assertStringContainsString('Find module...', $html);
        $this->assertStringContainsString('reset-staff-permissions', $html);
        $this->assertStringContainsString('Delete Role', $html);
        $this->assertStringContainsString('Save Permissions', $html);
        $this->assertStringNotContainsString('name="permissions[]"', $html);
    }

    public function test_login_opens_first_allowed_page_for_each_account(): void
    {
        foreach ([
            ['abc', ['property.tab', 'tenant.tab'], 'admin.tenants.index'],
            ['ghi', ['invoice.tab'], 'admin.invoices.index'],
            ['ghi', ['utilities.tab', 'utilities.enter readings'], 'admin.utilities.index'],
            ['def', ['dashboard.tab', 'tenant.tab'], 'dashboard'],
        ] as [$name, $grants, $route]) {
            \Illuminate\Support\Facades\Auth::logout();
            $this->grant($name, $grants);
            DB::table('users')->where('id', $this->ids[$name])->update(['password' => \Illuminate\Support\Facades\Hash::make('test-password')]);
            $this->post(route('login'), ['email' => $name.'@example.com', 'password' => 'test-password'])->assertRedirect(route($route));
            $this->assertAuthenticatedAs($this->user($name));
        }
    }

    public function test_staff_login_uses_staff_permissions_instead_of_managers_landing_page(): void
    {
        DB::table('permissions')->where('id', 1)->update(['name' => 'tenant.tab']);
        $this->grant('abc', ['dashboard.tab', 'tenant.tab']);
        DB::table('users')->where('id', $this->ids['staff-a'])->update(['password' => \Illuminate\Support\Facades\Hash::make('test-password')]);
        $this->post(route('login'), ['email' => 'staff-a@example.com', 'password' => 'test-password'])->assertRedirect(route('admin.tenants.index'));

        $this->grant('abc', ['dashboard.tab']);
        $this->assertSame('profile.edit', app(\App\Services\LandingPageService::class)->routeFor($this->user('staff-a')));
    }

    public function test_denied_dashboard_redirects_to_an_allowed_page_without_a_loop(): void
    {
        $this->grant('ghi', ['property.tab']);
        $this->actingAs($this->user('ghi'))->get(route('dashboard'))->assertRedirect(route('admin.properties.index'));
        $this->grant('ghi', []);
        $this->actingAs($this->user('ghi'))->get(route('dashboard'))->assertRedirect(route('profile.edit'));
    }

    public function test_system_tab_permission_is_visible_but_cannot_be_delegated_or_used_by_other_accounts(): void
    {
        $this->grant('abc', ['settings.system tab', 'settings.create new role', 'settings.edit user role', 'tenant.edit']);
        DB::table('permissions')->insert(['id' => 2, 'name' => 'settings.system tab', 'guard_name' => 'web']);
        DB::table('role_has_permissions')->insert(['role_id' => 1, 'permission_id' => 2]);
        foreach (['abc', 'staff-a'] as $name) {
            $this->assertFalse(Gate::forUser($this->user($name))->allows('settings.system tab'));
        }
        $this->assertTrue(Gate::forUser($this->user('system'))->allows('settings.system tab'));
        foreach (['abc', 'system'] as $name) {
            $this->assertNotContains('settings.system tab', app(AccountPermissionService::class)->delegatablePermissions($this->user($name)));
        }
        $this->actingAs($this->user('abc'));
        $html = view('adminSide.setting.partials.staff-role-permissions', [
            'roles' => \App\Models\Role::with('permissions')->where('team_id', $this->ids['abc'])->get(),
            'modules' => config('permissions.modules'), 'errors' => new ViewErrorBag,
        ])->render();
        $this->assertStringContainsString('System tab', $html);
        $this->assertStringContainsString('value="settings.system tab" x-model="selected" :disabled="!editingPermissions || true"', $html);
        $this->post(route('admin.roles.store'), ['name' => 'Forbidden system role', 'permissions' => ['settings.system tab']])
            ->assertRedirect()->assertSessionHas('error', 'You have no permission.');
        $this->put(route('admin.settings.user-role-permissions.update'), ['permissions' => [1 => ['settings.system tab' => '1']]])
            ->assertRedirect()->assertSessionHas('error', 'You have no permission.');
        $this->assertDatabaseMissing('roles', ['name' => 'Forbidden system role']);
    }

    public function test_system_routes_stay_super_admin_only_even_with_a_forged_system_tab_grant(): void
    {
        $this->prepareSharedSettings();
        $this->grant('abc', ['settings.system tab', 'profile menu.setting']);
        $this->actingAs($this->user('abc'));
        $this->get(route('admin.settings.index', ['tab' => 'system']))->assertViewIs('adminSide.setting.index')->assertDontSee('Early Payment Notification Settings');
        $this->patch(route('admin.settings.update'), ['early_payment_config' => ['number' => 5, 'mode' => 'days', 'is_active' => '1']])
            ->assertRedirect()->assertSessionHas('error', 'You have no permission.');
        $this->assertDatabaseMissing('settings', ['key' => 'early_payment_config']);
    }

    public function test_landing_page_uses_settings_or_safe_profile_fallback_and_preserves_portals(): void
    {
        $landing = app(\App\Services\LandingPageService::class);
        $this->grant('abc', ['profile menu.setting']);
        $this->assertSame('admin.settings.index', $landing->routeFor($this->user('abc')));
        $this->grant('abc', []);
        $this->assertSame('profile.edit', $landing->routeFor($this->user('abc')));
        $this->assertSame('dashboard', $landing->routeFor($this->user('system')));
        $this->assertSame('owner-portal.dashboard', $landing->routeFor(new User(['role' => 'owner'])));
        $this->assertSame('tenants.dashboard', $landing->routeFor(new User(['role' => 'tenant'])));
        $this->assertSame('profile.edit', $landing->routeFor(new User(['role' => 'unknown'])));
    }

    public function test_guests_cannot_run_migrations_or_seeders(): void
    {
        \Illuminate\Support\Facades\Artisan::shouldReceive('call')->never();
        $this->post(route('run.migrations'))->assertRedirect(route('login'));
        $this->get(route('run.seeders'))->assertRedirect(route('login'));
    }

    public function test_owner_agent_and_staff_accounts_cannot_run_migrations_or_seeders(): void
    {
        \Illuminate\Support\Facades\Artisan::shouldReceive('call')->never();
        foreach (['abc', 'ghi', 'staff-a'] as $name) {
            $this->actingAs($this->user($name));
            $this->postJson(route('run.migrations'))->assertForbidden();
            $this->getJson(route('run.seeders', ['seeder' => 'PermissionRouteTestSeeder']))->assertForbidden();
        }
    }

    public function test_system_admin_can_run_migrations_and_seeders_without_changing_existing_responses(): void
    {
        // Mock Artisan: authorization tests must never execute actual migrations or seeds.
        \Illuminate\Support\Facades\Artisan::shouldReceive('call')->once()->with('migrate', ['--force' => true])->andReturn(0)->ordered();
        foreach ([\Database\Seeders\HandbookSeeder::class, \Database\Seeders\WhatsNewSeeder::class] as $seeder) {
            \Illuminate\Support\Facades\Artisan::shouldReceive('call')->once()->with('db:seed', ['--class' => $seeder, '--force' => true])->andReturn(0)->ordered();
        }
        \Illuminate\Support\Facades\Artisan::shouldReceive('call')->once()->with('db:seed', [
            '--class' => 'PermissionRouteTestSeeder', '--force' => true,
        ])->andReturn(0);
        $this->actingAs($this->user('system'));
        $this->get('/run-migrations-xyz')->assertNotFound();
        $this->post(route('run.migrations'))->assertRedirect(route('dashboard'))
            ->assertSessionHas('success', "Migrations ran, and the Handbook and What's New were reloaded.");
        $this->get(route('run.seeders', ['seeder' => 'PermissionRouteTestSeeder']))->assertRedirect(route('dashboard'))
            ->assertSessionHas('success', 'Seeder [PermissionRouteTestSeeder] executed successfully!');
    }
}
