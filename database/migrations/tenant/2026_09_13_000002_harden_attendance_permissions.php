<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant';

    /**
     * Split employee self-service from privileged attendance administration.
     */
    public function up(): void
    {
        if (!Schema::connection('tenant')->hasTable('permissions')) {
            return;
        }

        $permissionNames = [
            'view_own_attendance',
            'clock_own_attendance',
            'view_team_attendance',
            'manage_attendance',
        ];

        foreach ($permissionNames as $permissionName) {
            DB::connection('tenant')->table('permissions')->updateOrInsert(
                ['name' => $permissionName],
                ['group' => 'attendance', 'updated_at' => now(), 'created_at' => now()]
            );
        }

        $rolePermissions = [
            'Company Admin' => $permissionNames,
            'HR Manager' => ['view_own_attendance', 'clock_own_attendance', 'view_attendance', 'manage_attendance'],
            'Department Lead' => ['view_own_attendance', 'clock_own_attendance', 'view_team_attendance'],
            'Employee' => ['view_own_attendance', 'clock_own_attendance'],
            'Accountant' => ['view_own_attendance', 'clock_own_attendance', 'view_attendance'],
        ];

        foreach ($rolePermissions as $roleName => $permissions) {
            $roleId = DB::connection('tenant')->table('roles')->where('name', $roleName)->value('id');

            if (!$roleId) {
                continue;
            }

            $permissionIds = DB::connection('tenant')->table('permissions')
                ->whereIn('name', $permissions)
                ->pluck('id');

            foreach ($permissionIds as $permissionId) {
                DB::connection('tenant')->table('role_has_permissions')->updateOrInsert([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }

        $restrictedRoleIds = DB::connection('tenant')->table('roles')
            ->whereIn('name', ['Employee', 'Department Lead'])
            ->pluck('id');
        $legacyBroadPermissionIds = DB::connection('tenant')->table('permissions')
            ->whereIn('name', ['view_attendance', 'log_attendance'])
            ->pluck('id');

        DB::connection('tenant')->table('role_has_permissions')
            ->whereIn('role_id', $restrictedRoleIds)
            ->whereIn('permission_id', $legacyBroadPermissionIds)
            ->delete();
    }

    public function down(): void
    {
        if (!Schema::connection('tenant')->hasTable('permissions')) {
            return;
        }

        $permissionIds = DB::connection('tenant')->table('permissions')
            ->whereIn('name', [
                'view_own_attendance',
                'clock_own_attendance',
                'view_team_attendance',
                'manage_attendance',
            ])
            ->pluck('id');

        DB::connection('tenant')->table('role_has_permissions')
            ->whereIn('permission_id', $permissionIds)
            ->delete();
        DB::connection('tenant')->table('permissions')
            ->whereIn('id', $permissionIds)
            ->delete();
    }
};
