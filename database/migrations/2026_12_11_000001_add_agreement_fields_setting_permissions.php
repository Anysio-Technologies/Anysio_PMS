<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};
use Spatie\Permission\PermissionRegistrar;

/**
 * Settings > Lease > "Agreement Fields" (Use of Premises switch): every agent/owner account may
 * see and change it; staff roles may see it (owners give "edit agreement fields" in Staff Role Permissions).
 */
return new class extends Migration
{
    private const VIEW = 'settings.agreement fields setting';
    private const EDIT = 'settings.edit agreement fields';

    public function up(): void
    {
        DB::transaction(function () {
            DB::table('users')->whereIn('role', ['agentAdmin', 'ownerAdmin'])
                ->select(['id', 'account_permissions'])->chunkById(200, function ($users) {
                    foreach ($users as $user) {
                        $grants = json_decode($user->account_permissions ?? '[]', true) ?: [];
                        $updated = array_values(array_unique(array_merge($grants, [self::VIEW, self::EDIT])));
                        if ($updated !== $grants) {
                            DB::table('users')->where('id', $user->id)->update(['account_permissions' => json_encode($updated)]);
                        }
                    }
                });

            $permissions = config('permission.table_names.permissions');
            $roles = config('permission.table_names.roles');
            $pivot = config('permission.table_names.role_has_permissions');
            if (!Schema::hasTable($permissions) || !Schema::hasTable($roles) || !Schema::hasTable($pivot)) return;

            $permissionKey = config('permission.column_names.permission_pivot_key') ?: 'permission_id';
            $roleKey = config('permission.column_names.role_pivot_key') ?: 'role_id';
            foreach ([self::VIEW, self::EDIT] as $name) {
                if (!DB::table($permissions)->where('name', $name)->where('guard_name', 'web')->exists()) {
                    DB::table($permissions)->insert(['name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            $viewId = DB::table($permissions)->where('name', self::VIEW)->where('guard_name', 'web')->value('id');
            DB::table($roles)->where('guard_name', 'web')->select('id')->chunkById(100, function ($batch) use ($pivot, $viewId, $permissionKey, $roleKey) {
                DB::table($pivot)->insertOrIgnore($batch->map(fn ($role) => [$roleKey => $role->id, $permissionKey => $viewId])->all());
            });
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Data-only grants: keep administrator choices on rollback.
    }
};
