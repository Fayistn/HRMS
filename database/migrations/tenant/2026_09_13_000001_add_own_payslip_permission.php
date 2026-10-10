<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        $now = now();

        DB::connection('tenant')->table('permissions')->updateOrInsert(
            ['name' => 'view_own_payslips'],
            ['group' => 'payroll', 'created_at' => $now, 'updated_at' => $now]
        );

        $employeeRoleId = DB::connection('tenant')->table('roles')->where('name', 'Employee')->value('id');
        $permissionId = DB::connection('tenant')->table('permissions')->where('name', 'view_own_payslips')->value('id');

        if ($employeeRoleId && $permissionId) {
            DB::connection('tenant')->table('role_has_permissions')->updateOrInsert([
                'role_id' => $employeeRoleId,
                'permission_id' => $permissionId,
            ]);
        }
    }

    public function down(): void
    {
        $permissionId = DB::connection('tenant')->table('permissions')->where('name', 'view_own_payslips')->value('id');

        if ($permissionId) {
            DB::connection('tenant')->table('role_has_permissions')->where('permission_id', $permissionId)->delete();
            DB::connection('tenant')->table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
