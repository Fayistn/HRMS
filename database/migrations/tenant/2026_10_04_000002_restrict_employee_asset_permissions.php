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
        if (! Schema::connection('tenant')->hasTable('permissions')) {
            return;
        }

        DB::connection('tenant')->transaction(function (): void {
            $db = DB::connection('tenant');
            $db->table('permissions')->insertOrIgnore([
                'name' => 'view_own_assets', 'group' => 'assets',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $ownPermissionId = $db->table('permissions')->where('name', 'view_own_assets')->value('id');
            $inventoryPermissionId = $db->table('permissions')->where('name', 'view_assets')->value('id');

            $roles = $db->table('roles')->where('is_system', true)
                ->whereIn('name', ['Employee', 'Department Lead'])->get();
            foreach ($roles as $role) {
                $grants = $db->table('role_has_permissions')->where('role_id', $role->id);
                $hadInventory = $inventoryPermissionId && (clone $grants)->where('permission_id', $inventoryPermissionId)->exists();
                $hadOwnAssets = (clone $grants)->where('permission_id', $ownPermissionId)->exists();
                if ($inventoryPermissionId) {
                    (clone $grants)->where('permission_id', $inventoryPermissionId)->delete();
                }
                $db->table('role_has_permissions')->insertOrIgnore([
                    'role_id' => $role->id, 'permission_id' => $ownPermissionId,
                ]);

                if ($hadInventory || ! $hadOwnAssets) {
                    resolve(AuditService::class)->log('role.asset_privacy_corrected', [
                        'role_id' => $role->id, 'role_name' => $role->name,
                        'view_assets' => (bool) $hadInventory, 'view_own_assets' => $hadOwnAssets,
                    ], [
                        'role_id' => $role->id, 'role_name' => $role->name,
                        'view_assets' => false, 'view_own_assets' => true,
                        'reason' => 'Self-service roles can view only their currently assigned equipment; company inventory requires explicit authorisation.',
                    ]);
                }
            }

            $adminRoleId = $db->table('roles')->where('name', 'Company Admin')->where('is_system', true)->value('id');
            if ($adminRoleId) {
                $db->table('role_has_permissions')->insertOrIgnore([
                    'role_id' => $adminRoleId, 'permission_id' => $ownPermissionId,
                ]);
            }
        });
    }

    public function down(): void
    {
        // Rollback must not automatically restore company-wide access for employees.
        // An authorised administrator can deliberately grant inventory access in the permission matrix.
    }
};
