<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\Tenant\PermissionCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TenantDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds on the tenant database.
     */
    public function run(): void
    {
        // 1. Seed Roles
        $roles = [
            ['name' => 'Company Admin', 'description' => 'Full platform superuser access across all operational modules and system settings.', 'is_system' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'HR Manager', 'description' => 'Oversees employee onboarding, timesheets, leave approvals, payroll, and asset allocations.', 'is_system' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Department Lead', 'description' => 'Supervises assigned department staff, monitors team attendance, and approves leave requests.', 'is_system' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Employee', 'description' => 'Standard self-service portal access for clock-in/out, leave applications, and payslips.', 'is_system' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Accountant', 'description' => 'Financial operations access for salary structures, payroll generation, and payslip disbursement.', 'is_system' => true, 'created_at' => now(), 'updated_at' => now()],
        ];

        foreach ($roles as $role) {
            DB::connection('tenant')->table('roles')->updateOrInsert(
                ['name' => $role['name']],
                $role
            );
        }

        // Retrieve role IDs
        $adminRoleId = DB::connection('tenant')->table('roles')->where('name', 'Company Admin')->value('id');
        $hrRoleId = DB::connection('tenant')->table('roles')->where('name', 'HR Manager')->value('id');
        $leadRoleId = DB::connection('tenant')->table('roles')->where('name', 'Department Lead')->value('id');
        $empRoleId = DB::connection('tenant')->table('roles')->where('name', 'Employee')->value('id');
        $acctRoleId = DB::connection('tenant')->table('roles')->where('name', 'Accountant')->value('id');

        // 2. Seed Permissions from PermissionCatalog
        $permissions = PermissionCatalog::getFlatPermissions();

        foreach ($permissions as $permission) {
            DB::connection('tenant')->table('permissions')->updateOrInsert(
                ['name' => $permission['name']],
                $permission
            );
        }

        // 3. Link Roles to Permissions
        // Company Admin gets everything
        $allPermissionIds = DB::connection('tenant')->table('permissions')->pluck('id');
        foreach ($allPermissionIds as $permId) {
            DB::connection('tenant')->table('role_has_permissions')->updateOrInsert(
                ['role_id' => $adminRoleId, 'permission_id' => $permId]
            );
        }

        // HR Manager permissions
        $hrPermissions = [
            'view_employees', 'create_employees', 'edit_employees', 'manage_employee_credentials',
            'view_own_attendance', 'clock_own_attendance', 'view_attendance', 'manage_attendance', 'edit_attendance',
            'view_leaves', 'apply_leaves', 'approve_leaves',
            'view_payroll', 'process_payroll', 'approve_payroll',
            'view_assets', 'create_assets', 'edit_assets', 'manage_assets',
            'view_organization', 'create_organization', 'edit_organization',
            'view_reports', 'export_reports',
            'view_audit_logs',
        ];
        $hrPermissionIds = DB::connection('tenant')->table('permissions')->whereIn('name', $hrPermissions)->pluck('id');
        foreach ($hrPermissionIds as $permId) {
            DB::connection('tenant')->table('role_has_permissions')->updateOrInsert(
                ['role_id' => $hrRoleId, 'permission_id' => $permId]
            );
        }

        // Department Lead permissions
        $leadPermissions = [
            'view_own_attendance', 'clock_own_attendance', 'view_team_attendance',
            'view_leaves', 'apply_leaves', 'approve_leaves',
            'view_own_assets',
            'view_organization',
        ];
        $leadPermissionIds = DB::connection('tenant')->table('permissions')->whereIn('name', $leadPermissions)->pluck('id');
        foreach ($leadPermissionIds as $permId) {
            DB::connection('tenant')->table('role_has_permissions')->updateOrInsert(
                ['role_id' => $leadRoleId, 'permission_id' => $permId]
            );
        }

        // Employee permissions
        $empPermissions = [
            'view_own_attendance', 'clock_own_attendance',
            'view_leaves', 'apply_leaves',
            'view_own_payslips',
            'view_own_assets',
        ];
        $empPermissionIds = DB::connection('tenant')->table('permissions')->whereIn('name', $empPermissions)->pluck('id');
        foreach ($empPermissionIds as $permId) {
            DB::connection('tenant')->table('role_has_permissions')->updateOrInsert(
                ['role_id' => $empRoleId, 'permission_id' => $permId]
            );
        }

        // Accountant permissions
        $acctPermissions = [
            'view_employees',
            'view_own_attendance', 'clock_own_attendance', 'view_attendance',
            'view_leaves',
            'view_payroll', 'process_payroll', 'approve_payroll', 'mark_paid_payroll', 'manage_salary_structures',
            'view_assets',
            'view_reports', 'export_reports',
        ];
        $acctPermissionIds = DB::connection('tenant')->table('permissions')->whereIn('name', $acctPermissions)->pluck('id');
        foreach ($acctPermissionIds as $permId) {
            DB::connection('tenant')->table('role_has_permissions')->updateOrInsert(
                ['role_id' => $acctRoleId, 'permission_id' => $permId]
            );
        }

        // 4. Seed Leave Types
        $leaveTypes = [
            ['name' => 'Annual Leave', 'days_per_year' => 30, 'is_paid' => true, 'requires_proof' => false, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Sick Leave', 'days_per_year' => 15, 'is_paid' => true, 'requires_proof' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Casual Leave', 'days_per_year' => 7, 'is_paid' => true, 'requires_proof' => false, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Maternity Leave', 'days_per_year' => 90, 'is_paid' => true, 'requires_proof' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Unpaid Leave', 'days_per_year' => 365, 'is_paid' => false, 'requires_proof' => false, 'created_at' => now(), 'updated_at' => now()],
        ];

        foreach ($leaveTypes as $leaveType) {
            DB::connection('tenant')->table('leave_types')->updateOrInsert(
                ['name' => $leaveType['name']],
                $leaveType
            );
        }

        // 5. Seed a safe, editable baseline schedule. Companies must configure it before production use.
        DB::connection('tenant')->table('work_schedules')->updateOrInsert(
            ['name' => 'Standard Weekday Schedule'],
            [
                'timezone' => null,
                'shift_start' => '09:00:00',
                'shift_end' => '18:00:00',
                'working_days' => json_encode([1, 2, 3, 4, 5], JSON_THROW_ON_ERROR),
                'grace_minutes' => 15,
                'standard_day_minutes' => 480,
                'half_day_minutes' => 240,
                'unpaid_break_minutes' => 60,
                'overtime_after_minutes' => 480,
                'is_default' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }
}
