<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Asset;
use App\Models\Tenant\AssetAssignment;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\Employee;
use App\Models\Tenant\Permission;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Services\TenantService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantAssetAndReportTest extends TestCase
{
    protected Tenant $tenant;

    protected TenantService $tenantService;

    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantService = resolve(TenantService::class);

        // 1. Provision a test tenant in landlord DB
        $this->tenant = Tenant::on('landlord')->updateOrCreate(
            ['slug' => 'assetcorp'],
            [
                'company_name' => 'Asset Corp',
                'database_name' => 'hrms_tenant_assetcorp',
                'contact_email' => 'admin@assetcorp.test',
                'status' => 'active',
                'country' => 'United Arab Emirates',
                'currency' => 'AED',
                'timezone' => 'Asia/Dubai',
            ]
        );

        Subscription::on('landlord')->updateOrCreate(
            ['tenant_id' => $this->tenant->id],
            [
                'plan_id' => 1,
                'status' => 'active',
                'starts_at' => now(),
                'expires_at' => now()->addMonth(),
            ]
        );

        // Provision tenant database
        $this->tenantService->provisionTenant($this->tenant);

        $this->tenantService->switchToTenant($this->tenant);
        $this->employee = Employee::first();
        $this->tenantService->switchToLandlord();
    }

    protected function tearDown(): void
    {
        $this->tenantService->deleteTestingTenantDatabase($this->tenant);
        parent::tearDown();
    }

    /**
     * Test registering, assigning, and returning an asset.
     */
    public function test_can_manage_asset_lifecycle(): void
    {
        $this->post('http://assetcorp.localhost:8000/login', [
            'email' => 'admin@assetcorp.test',
            'password' => 'Password@123',
        ]);

        // 1. Register Asset
        $createResponse = $this->post('http://assetcorp.localhost:8000/assets', [
            'name' => 'MacBook Pro 16 M3 Max',
            'category' => 'laptop',
            'brand' => 'Apple',
            'model' => '36GB RAM, 1TB SSD',
            'serial_number' => 'C02G1234MD6R',
            'purchase_cost' => 12500.00,
            'purchase_date' => '2026-01-15',
        ]);

        $createResponse->assertStatus(302);
        $createResponse->assertSessionHas('success');

        $this->tenantService->switchToTenant($this->tenant);
        $asset = Asset::where('serial_number', 'C02G1234MD6R')->first();
        $this->assertNotNull($asset);
        $this->assertEquals('available', $asset->status);
        $this->assertEquals('AST-0001', $asset->asset_code);

        // Verify Audit Log
        $this->assertNotNull(AuditLog::where('action', 'asset.created')->first());

        // 2. Assign Asset to Employee
        $assignResponse = $this->post("http://assetcorp.localhost:8000/assets/{$asset->id}/assign", [
            'employee_id' => $this->employee->id,
            'assigned_date' => '2026-02-01',
            'condition_on_assignment' => 'Brand New',
            'notes' => 'Includes 140W USB-C charger and sleeve.',
        ]);

        $assignResponse->assertStatus(302);
        $assignResponse->assertSessionHas('success');

        $asset->refresh();
        $this->assertEquals('assigned', $asset->status);
        $this->assertEquals($this->employee->id, $asset->employee_id);
        $this->assertEquals('2026-02-01', $asset->assigned_date->toDateString());

        $assignment = AssetAssignment::where('asset_id', $asset->id)->first();
        $this->assertNotNull($assignment);
        $this->assertEquals('Brand New', $assignment->condition_on_assignment);
        $this->assertNull($assignment->returned_date);

        // 3. Return Asset to Inventory
        $returnResponse = $this->post("http://assetcorp.localhost:8000/assets/{$asset->id}/return", [
            'returned_date' => '2026-08-31',
            'condition_on_return' => 'Good',
            'notes' => 'Returned with charger, minor scratches on cover.',
        ]);

        $returnResponse->assertStatus(302);
        $returnResponse->assertSessionHas('success');

        $asset->refresh();
        $assignment->refresh();

        $this->assertEquals('available', $asset->status);
        $this->assertNull($asset->employee_id);
        $this->assertEquals('2026-08-31', $assignment->returned_date->toDateString());
        $this->assertEquals('Good', $assignment->condition_on_return);

        // 4. View Asset Details & History page
        $showResponse = $this->get("http://assetcorp.localhost:8000/assets/{$asset->id}");
        $showResponse->assertStatus(200);
        $showResponse->assertSee('MacBook Pro 16 M3 Max');
        $showResponse->assertSee('Custody History');
    }

    /**
     * Test viewing audit logs archive.
     */
    public function test_self_service_asset_access_hides_inventory_and_blocks_every_management_action(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $user = $this->createAssetPortalUser('Employee');
        $own = Asset::create([
            'asset_code' => 'PRIVATE-OWN', 'name' => 'My assigned laptop', 'category' => 'laptop',
            'status' => 'assigned', 'employee_id' => $user->employee_id, 'assigned_date' => '2026-09-01',
            'brand' => 'Own brand', 'serial_number' => 'OWN-SERIAL', 'purchase_cost' => 98765.43,
            'notes' => 'CONFIDENTIAL-INTERNAL-NOTE',
        ]);
        $other = Asset::create([
            'asset_code' => 'PRIVATE-OTHER', 'name' => 'Other employee laptop', 'category' => 'laptop',
            'status' => 'assigned', 'employee_id' => $this->employee->id, 'assigned_date' => '2026-09-01',
        ]);
        $returned = Asset::create([
            'asset_code' => 'PRIVATE-RETURNED', 'name' => 'Returned device', 'category' => 'mobile',
            'status' => 'available',
        ]);
        AssetAssignment::create([
            'asset_id' => $own->id, 'employee_id' => $this->employee->id,
            'assigned_date' => '2026-08-01', 'returned_date' => '2026-08-31',
            'notes' => 'CONFIDENTIAL-CUSTODY-HISTORY',
        ]);
        AssetAssignment::create([
            'asset_id' => $returned->id, 'employee_id' => $user->employee_id,
            'assigned_date' => '2026-08-01', 'returned_date' => '2026-08-31',
        ]);

        foreach (['Employee', 'Department Lead'] as $roleName) {
            $this->tenantService->switchToTenant($this->tenant);
            $role = Role::where('name', $roleName)->firstOrFail();
            $this->assertFalse($role->permissions->contains('name', 'view_assets'));
            $this->assertTrue($role->permissions->contains('name', 'view_own_assets'));
            $user->update(['role_id' => $role->id]);
            $this->post('http://assetcorp.localhost:8000/login', [
                'email' => $user->email, 'password' => 'Password@123',
            ])->assertRedirect();

            $list = $this->get('http://assetcorp.localhost:8000/assets?employee_id='.$this->employee->id);
            $list->assertOk()->assertSee('My Assets')->assertSee('My assigned laptop')
                ->assertDontSee('Other employee laptop')->assertDontSee('Returned device')
                ->assertDontSee('Total Inventory')->assertDontSee('Assigned to Staff')
                ->assertDontSee('Available in Stock')->assertDontSee('Under Maintenance')
                ->assertDontSee('98,765.43')->assertDontSee('CONFIDENTIAL-INTERNAL-NOTE')
                ->assertDontSee('Register New Asset')->assertDontSee('Current Holder');
            $this->assertNull($list->viewData('assets')->first()->purchase_cost);

            $this->get('http://assetcorp.localhost:8000/assets/'.$own->id)
                ->assertOk()->assertSee('OWN-SERIAL')->assertSee('Own brand')
                ->assertDontSee('Purchase Cost')->assertDontSee('98,765.43')
                ->assertDontSee('CONFIDENTIAL-INTERNAL-NOTE')->assertDontSee('CONFIDENTIAL-CUSTODY-HISTORY')
                ->assertDontSee('Assignment &amp; Custody History', false)
                ->assertDontSee('id="editAssetModal"', false)->assertDontSee('id="assignModal"', false)
                ->assertDontSee('id="returnModal"', false);
            $this->get('http://assetcorp.localhost:8000/assets/'.$other->id)->assertForbidden();
            $this->get('http://assetcorp.localhost:8000/assets/'.$returned->id)->assertForbidden();
            $this->get('http://assetcorp.localhost:8000/assets?search=PRIVATE-OTHER')->assertOk()->assertDontSee('Other employee laptop');
            $this->post('http://assetcorp.localhost:8000/assets', ['name' => 'Blocked asset', 'category' => 'laptop'])->assertForbidden();
            $this->put('http://assetcorp.localhost:8000/assets/'.$own->id, ['name' => 'Blocked change'])->assertForbidden();
            $this->delete('http://assetcorp.localhost:8000/assets/'.$returned->id)->assertForbidden();
            $this->post('http://assetcorp.localhost:8000/assets/'.$returned->id.'/assign', [
                'employee_id' => $user->employee_id, 'assigned_date' => '2026-09-01',
            ])->assertForbidden();
            $this->post('http://assetcorp.localhost:8000/assets/'.$own->id.'/return', [
                'returned_date' => '2026-09-02', 'condition_on_return' => 'Good',
            ])->assertForbidden();
            $this->post('http://assetcorp.localhost:8000/logout');
        }

        $this->tenantService->switchToTenant($this->tenant);
        $this->assertDatabaseMissing('assets', ['name' => 'Blocked asset']);
        $this->assertSame('My assigned laptop', $own->fresh()->name);
        $this->assertSame('assigned', $own->fresh()->status);
        $this->assertNull($returned->fresh()->deleted_at);

        $user->update(['role_id' => Role::where('name', 'Employee')->firstOrFail()->id, 'employee_id' => null]);
        $this->post('http://assetcorp.localhost:8000/login', ['email' => $user->email, 'password' => 'Password@123']);
        $this->get('http://assetcorp.localhost:8000/assets')->assertOk()
            ->assertSee('No assets are currently assigned to you.')->assertDontSee('Returned device');
        $this->get('http://assetcorp.localhost:8000/assets/'.$own->id)->assertForbidden();
    }

    public function test_inventory_viewer_sees_inventory_but_has_no_management_forms_or_actions(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $user = $this->createAssetPortalUser('Accountant');
        $asset = Asset::create([
            'asset_code' => 'FINANCE-ASSET', 'name' => 'Finance visible device', 'category' => 'laptop',
            'status' => 'assigned', 'employee_id' => $this->employee->id, 'assigned_date' => '2026-09-01',
            'purchase_cost' => 4321.98,
        ]);
        $user->role->permissions()->detach(Permission::where('name', 'view_employees')->firstOrFail()->id);
        $this->post('http://assetcorp.localhost:8000/login', ['email' => $user->email, 'password' => 'Password@123']);

        $this->get('http://assetcorp.localhost:8000/assets')->assertOk()
            ->assertSee('Total Inventory')->assertSee('4,321.98')->assertSee('Finance visible device')
            ->assertDontSee('id="createAssetModal"', false)->assertDontSee('id="assignModal"', false)
            ->assertDontSee('id="returnModal"', false)
            ->assertDontSee('href="http://assetcorp.localhost:8000/employees/'.$this->employee->id.'"', false);
        $this->get('http://assetcorp.localhost:8000/assets/'.$asset->id)->assertOk()
            ->assertSee('Purchase Cost')->assertSee('4,321.98')
            ->assertDontSee('id="editAssetModal"', false)->assertDontSee('id="assignModal"', false)
            ->assertDontSee('id="returnModal"', false)
            ->assertDontSee('href="http://assetcorp.localhost:8000/employees/'.$this->employee->id.'"', false);
        $this->post('http://assetcorp.localhost:8000/assets', ['name' => 'Blocked asset', 'category' => 'laptop'])->assertForbidden();
        $this->put('http://assetcorp.localhost:8000/assets/'.$asset->id, ['name' => 'Blocked change'])->assertForbidden();
        $this->delete('http://assetcorp.localhost:8000/assets/'.$asset->id)->assertForbidden();
        $this->post('http://assetcorp.localhost:8000/assets/'.$asset->id.'/assign')->assertForbidden();
        $this->post('http://assetcorp.localhost:8000/assets/'.$asset->id.'/return')->assertForbidden();
    }

    public function test_asset_action_permissions_do_not_grant_unrelated_operations(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $role = Role::create(['name' => 'Granular Asset Operator', 'is_system' => false]);
        $user = $this->createAssetPortalUser($role->name);
        foreach (['create_assets', 'edit_assets', 'delete_assets', 'manage_assets', 'manage_settings'] as $action) {
            $this->tenantService->switchToTenant($this->tenant);
            $role->permissions()->sync(Permission::whereIn('name', ['view_assets', $action])->pluck('id'));
            $asset = Asset::create([
                'asset_code' => 'SPEC-'.$action, 'name' => 'Operation test equipment',
                'category' => 'laptop', 'status' => 'available',
            ]);
            $workflowAsset = Asset::create([
                'asset_code' => 'WORKFLOW-'.$action, 'name' => 'Workflow test equipment',
                'category' => 'laptop', 'status' => 'available',
            ]);
            $this->post('http://assetcorp.localhost:8000/login', ['email' => $user->email, 'password' => 'Password@123']);

            $list = $this->get('http://assetcorp.localhost:8000/assets')->assertOk();
            $details = $this->get('http://assetcorp.localhost:8000/assets/'.$asset->id)->assertOk();
            if ($action === 'create_assets') {
                $list->assertSee('id="createAssetModal"', false);
            } else {
                $list->assertDontSee('id="createAssetModal"', false);
            }
            if ($action === 'edit_assets') {
                $details->assertSee('id="editAssetModal"', false);
            } else {
                $details->assertDontSee('id="editAssetModal"', false);
            }
            if ($action === 'manage_assets') {
                $details->assertSee('id="assignModal"', false);
            } else {
                $details->assertDontSee('id="assignModal"', false);
            }

            $create = $this->post('http://assetcorp.localhost:8000/assets', [
                'name' => 'New '.$action, 'category' => 'laptop',
            ]);
            $edit = $this->put('http://assetcorp.localhost:8000/assets/'.$asset->id, [
                'name' => 'Changed '.$action, 'category' => 'laptop', 'status' => 'available',
            ]);
            $delete = $this->delete('http://assetcorp.localhost:8000/assets/'.$asset->id);
            $assign = $this->post('http://assetcorp.localhost:8000/assets/'.$workflowAsset->id.'/assign', [
                'employee_id' => $user->employee_id, 'assigned_date' => '2026-09-01',
            ]);
            $return = $this->post('http://assetcorp.localhost:8000/assets/'.$workflowAsset->id.'/return', [
                'returned_date' => '2026-09-02', 'condition_on_return' => 'Good',
            ]);
            $create->assertStatus($action === 'create_assets' ? 302 : 403);
            $edit->assertStatus($action === 'edit_assets' ? 302 : 403);
            $delete->assertStatus($action === 'delete_assets' ? 302 : 403);
            $assign->assertStatus($action === 'manage_assets' ? 302 : 403);
            $return->assertStatus($action === 'manage_assets' ? 302 : 403);

            $this->tenantService->switchToTenant($this->tenant);
            $this->assertSame($action === 'create_assets', Asset::where('name', 'New '.$action)->exists());
            $this->assertSame($action === 'edit_assets' ? 'Changed '.$action : 'Operation test equipment', Asset::withTrashed()->findOrFail($asset->id)->name);
            $this->assertSame($action === 'delete_assets', Asset::withTrashed()->findOrFail($asset->id)->trashed());
            $this->assertSame('available', $workflowAsset->fresh()->status);
            if ($action === 'manage_assets') {
                $this->assertSame('2026-09-02', $workflowAsset->assignments()->firstOrFail()->returned_date->toDateString());
            }
            $this->post('http://assetcorp.localhost:8000/logout');
        }
    }

    public function test_asset_privacy_migration_corrects_legacy_grants_and_preserves_authorised_roles(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $permissionId = Permission::where('name', 'view_assets')->firstOrFail()->id;
        $ownPermissionId = Permission::where('name', 'view_own_assets')->firstOrFail()->id;
        foreach (['Employee', 'Department Lead'] as $roleName) {
            Role::where('name', $roleName)->firstOrFail()->permissions()->sync([$permissionId]);
        }
        $custom = Role::create(['name' => 'Equipment Reviewer', 'is_system' => false]);
        $custom->permissions()->attach($permissionId);
        $migration = require database_path('migrations/tenant/2026_10_04_000002_restrict_employee_asset_permissions.php');
        $migration->up();

        foreach (['Employee', 'Department Lead'] as $roleName) {
            $role = Role::where('name', $roleName)->firstOrFail();
            $this->assertFalse($role->permissions->contains('id', $permissionId));
            $this->assertTrue($role->permissions->contains('id', $ownPermissionId));
        }
        foreach (['Company Admin', 'HR Manager', 'Accountant', 'Equipment Reviewer'] as $roleName) {
            $this->assertTrue(Role::where('name', $roleName)->firstOrFail()->permissions->contains('id', $permissionId));
        }
        $this->assertSame(2, AuditLog::where('action', 'role.asset_privacy_corrected')->count());
        $migration->up();
        $this->assertSame(2, AuditLog::where('action', 'role.asset_privacy_corrected')->count());
    }

    private function createAssetPortalUser(string $roleName): User
    {
        $employee = Employee::create([
            'employee_code' => 'ASSET-VIEWER', 'first_name' => 'Portal', 'last_name' => 'Viewer',
            'email' => 'asset.viewer@assetcorp.test', 'joining_date' => '2026-01-01',
            'employment_type' => 'full_time', 'employment_status' => 'active',
        ]);

        return User::create([
            'employee_id' => $employee->id, 'name' => $employee->full_name, 'email' => $employee->email,
            'password' => bcrypt('Password@123'), 'role_id' => Role::where('name', $roleName)->firstOrFail()->id,
            'is_active' => true,
        ]);
    }

    public function test_can_view_audit_logs(): void
    {
        $this->post('http://assetcorp.localhost:8000/login', [
            'email' => 'admin@assetcorp.test',
            'password' => 'Password@123',
        ]);

        $response = $this->get('http://assetcorp.localhost:8000/audit-logs');
        $response->assertStatus(200);
        $response->assertSee('Security Audit Trail');
    }

    /**
     * Test executive analytics dashboard and reports.
     */
    public function test_can_view_analytics_and_reports(): void
    {
        $this->post('http://assetcorp.localhost:8000/login', [
            'email' => 'admin@assetcorp.test',
            'password' => 'Password@123',
        ]);

        // 1. Executive Analytics
        $analyticsResponse = $this->get('http://assetcorp.localhost:8000/reports/analytics');
        $analyticsResponse->assertStatus(200);
        $analyticsResponse->assertSee('Executive HR Analytics');
        $analyticsResponse->assertSee('payrollTrendChart');

        // 2. Attendance Summary Report
        $attendanceResponse = $this->get('http://assetcorp.localhost:8000/reports/attendance');
        $attendanceResponse->assertStatus(200);
        $attendanceResponse->assertSee('Attendance Summary Report');

        // 3. Annual Payroll Report
        $payrollReportResponse = $this->get('http://assetcorp.localhost:8000/reports/payroll');
        $payrollReportResponse->assertStatus(200);
        $payrollReportResponse->assertSee('Annual Payroll Expenditure Report');
    }
}
