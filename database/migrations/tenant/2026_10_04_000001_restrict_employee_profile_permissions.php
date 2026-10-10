<?php

declare(strict_types=1);

use App\Services\Tenant\AuditService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        if (! Schema::connection('tenant')->hasTable('role_has_permissions')) {
            return;
        }

        DB::connection('tenant')->transaction(function (): void {
            $permissionId = DB::connection('tenant')->table('permissions')->where('name', 'view_employees')->value('id');
            if (! $permissionId) {
                return;
            }

            $roles = DB::connection('tenant')->table('roles')
                ->where('is_system', true)->whereIn('name', ['Employee', 'Department Lead'])->get();
            foreach ($roles as $role) {
                $grant = DB::connection('tenant')->table('role_has_permissions')
                    ->where('role_id', $role->id)->where('permission_id', $permissionId);
                if (! $grant->exists()) {
                    continue;
                }

                $grant->delete();
                resolve(AuditService::class)->log('role.legacy_profile_access_removed', [
                    'role_id' => $role->id, 'role_name' => $role->name, 'view_employees' => true,
                ], [
                    'role_id' => $role->id, 'role_name' => $role->name, 'view_employees' => false,
                    'reason' => 'Remove legacy company-wide private profile access from self-service roles. Own profile and own documents remain available.',
                ]);
            }
        });
    }

    public function down(): void
    {
        // Do not automatically reintroduce private-data access during a rollback.
        // An administrator can deliberately grant profile access through Roles & Permissions.
    }
};
