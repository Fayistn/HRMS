<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Employee;
use App\Models\Tenant\Permission;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Services\TenantService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantRolePermissionMatrixTest extends TestCase
{
    protected Tenant $tenant;
    protected TenantService $tenantService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantService = resolve(TenantService::class);

        // 1. Provision a test tenant in landlord DB
        $this->tenant = Tenant::on('landlord')->updateOrCreate(
            ['slug' => 'matrixcorp'],
            [
                'company_name'  => 'Matrix Corp',
                'database_name' => 'hrms_tenant_matrixcorp',
                'contact_email' => 'admin@matrixcorp.test',
                'status'        => 'active',
                'country'       => 'United Arab Emirates',
                'currency'      => 'AED',
                'timezone'      => 'Asia/Dubai',
            ]
        );

        Subscription::on('landlord')->updateOrCreate(
            ['tenant_id' => $this->tenant->id],
            [
                'plan_id'    => 1,
                'status'     => 'active',
                'starts_at'  => now(),
                'expires_at' => now()->addMonth(),
            ]
        );

        // Provision tenant database
        $this->tenantService->provisionTenant($this->tenant);
        $this->tenantService->switchToLandlord();
    }

    protected function tearDown(): void
    {
        $this->tenantService->deleteTestingTenantDatabase($this->tenant);
        parent::tearDown();
    }

    /**
     * Test admin can view roles list and see sidebar menu link.
     */
    public function test_admin_can_view_roles_and_permissions_page_and_sidebar_link(): void
    {
        // Admin logs in
        $loginResponse = $this->post('http://matrixcorp.localhost:8000/login', [
            'email'    => 'admin@matrixcorp.test',
            'password' => 'Password@123',
        ]);
        $loginResponse->assertStatus(302);

        // Access /roles
        $response = $this->get('http://matrixcorp.localhost:8000/roles');
        $response->assertStatus(200);
        $response->assertSee('Roles & Permissions Management', false);
        $response->assertSee('Company Admin');
        $response->assertSee('HR Manager');
        $response->assertSee('Add Custom Role');
        $response->assertSee('Roles & Permissions'); // Sidebar link
    }

    /**
     * Test admin can view granular permissions matrix for a role.
     */
    public function test_admin_can_view_granular_permissions_matrix_for_role(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $hrRole = Role::where('name', 'HR Manager')->first();

        // Admin logs in
        $this->post('http://matrixcorp.localhost:8000/login', [
            'email'    => 'admin@matrixcorp.test',
            'password' => 'Password@123',
        ]);

        // Visit permissions matrix for HR Manager
        $response = $this->get("http://matrixcorp.localhost:8000/roles/{$hrRole->id}/permissions");
        $response->assertStatus(200);
        $response->assertSee('HR Manager');
        $response->assertSee('Employees');
        $response->assertSee('Attendance');
        $response->assertSee('Leave Requests');
        $response->assertSee('Payroll &amp; Compensation', false);
        $response->assertSee('Save Permissions Matrix');
    }

    /**
     * Test admin can update permissions matrix for a role.
     */
    public function test_admin_can_update_role_permissions_matrix(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $empRole = Role::where('name', 'Employee')->first();
        $permViewAssets = Permission::where('name', 'view_assets')->first();
        $permViewReports = Permission::where('name', 'view_reports')->first();

        // Admin logs in
        $this->post('http://matrixcorp.localhost:8000/login', [
            'email'    => 'admin@matrixcorp.test',
            'password' => 'Password@123',
        ]);

        // Update permissions for Employee to only have view_assets and view_reports
        $updateResponse = $this->put("http://matrixcorp.localhost:8000/roles/{$empRole->id}/permissions", [
            'description' => 'Updated employee role with restricted access.',
            'permissions' => [$permViewAssets->id, $permViewReports->id],
        ]);

        $updateResponse->assertStatus(302);
        $updateResponse->assertSessionHas('success');

        $this->tenantService->switchToTenant($this->tenant);
        $empRole->refresh();
        $this->assertEquals('Updated employee role with restricted access.', $empRole->description);
        $this->assertCount(2, $empRole->permissions);
        $this->assertTrue($empRole->permissions->contains('name', 'view_assets'));
        $this->assertTrue($empRole->permissions->contains('name', 'view_reports'));
    }

    /**
     * Test admin can create custom role and delete custom role.
     */
    public function test_admin_can_create_and_delete_custom_role(): void
    {
        // Admin logs in
        $this->post('http://matrixcorp.localhost:8000/login', [
            'email'    => 'admin@matrixcorp.test',
            'password' => 'Password@123',
        ]);

        // 1. Create custom role
        $createResponse = $this->post('http://matrixcorp.localhost:8000/roles', [
            'name'        => 'Quality Auditor',
            'description' => 'Audits compliance and employee operations.',
        ]);

        $createResponse->assertStatus(302);
        
        $this->tenantService->switchToTenant($this->tenant);
        $customRole = Role::where('name', 'Quality Auditor')->first();
        $this->assertNotNull($customRole);
        $this->assertFalse($customRole->is_system);

        // 2. System roles cannot be deleted
        $hrRole = Role::where('name', 'HR Manager')->first();
        $deleteSystemResponse = $this->delete("http://matrixcorp.localhost:8000/roles/{$hrRole->id}");
        $deleteSystemResponse->assertSessionHas('error');
        $this->assertNotNull(Role::where('name', 'HR Manager')->first());

        // 3. Custom role can be deleted
        $deleteCustomResponse = $this->delete("http://matrixcorp.localhost:8000/roles/{$customRole->id}");
        $deleteCustomResponse->assertSessionHas('success');

        $this->assertNull(Role::where('name', 'Quality Auditor')->first());
    }

    /**
     * Test unauthorized standard employee cannot access roles management.
     */
    public function test_standard_employee_cannot_access_roles_management(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $empRole = Role::where('name', 'Employee')->first();

        $employee = Employee::create([
            'employee_code'     => 'EMP-0012',
            'first_name'        => 'John',
            'last_name'         => 'Doe',
            'email'             => 'john.doe@matrixcorp.test',
            'joining_date'      => '2026-01-01',
            'employment_type'   => 'full_time',
            'employment_status' => 'active',
        ]);

        User::create([
            'employee_id' => $employee->id,
            'name'        => 'John Doe',
            'email'       => 'john.doe@matrixcorp.test',
            'password'    => bcrypt('Password@123'),
            'role_id'     => $empRole->id,
            'is_active'   => true,
        ]);

        // John logs in
        $this->post('http://matrixcorp.localhost:8000/login', [
            'email'    => 'john.doe@matrixcorp.test',
            'password' => 'Password@123',
        ]);

        // John attempts to visit /roles -> 403
        $response = $this->get('http://matrixcorp.localhost:8000/roles');
        $response->assertStatus(403);
    }

    /**
     * Test employee allocated create_assets permission can see the Register New Asset button and store assets.
     */
    public function test_employee_with_create_assets_permission_can_see_button_and_store_asset(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $empRole = Role::where('name', 'Employee')->first();
        $permViewAssets = Permission::where('name', 'view_assets')->first();
        $permCreateAssets = Permission::where('name', 'create_assets')->first();

        // Grant view_assets and create_assets to Employee role
        $empRole->permissions()->syncWithoutDetaching([$permViewAssets->id, $permCreateAssets->id]);

        $employee = Employee::create([
            'employee_code'     => 'EMP-0015',
            'first_name'        => 'Jhon',
            'last_name'         => 'Doe',
            'email'             => 'jhon.assets@matrixcorp.test',
            'joining_date'      => '2026-01-01',
            'employment_type'   => 'full_time',
            'employment_status' => 'active',
        ]);

        User::create([
            'employee_id' => $employee->id,
            'name'        => 'Jhon Doe',
            'email'       => 'jhon.assets@matrixcorp.test',
            'password'    => bcrypt('Password@123'),
            'role_id'     => $empRole->id,
            'is_active'   => true,
        ]);

        // Jhon logs in
        $this->post('http://matrixcorp.localhost:8000/login', [
            'email'    => 'jhon.assets@matrixcorp.test',
            'password' => 'Password@123',
        ]);

        // Visit /assets
        $response = $this->get('http://matrixcorp.localhost:8000/assets');
        $response->assertStatus(200);
        // Verify Register New Asset button is visible!
        $response->assertSee('Register New Asset');

        // Jhon registers a new asset
        $storeResponse = $this->post('http://matrixcorp.localhost:8000/assets', [
            'asset_code'    => 'AST-2026-001',
            'name'          => 'MacBook Pro M3',
            'category'      => 'laptop',
            'brand'         => 'Apple',
            'serial_number' => 'C02XYZ12345',
            'status'        => 'available',
        ]);

        $storeResponse->assertStatus(302);
        $storeResponse->assertSessionHas('success');

        $this->tenantService->switchToTenant($this->tenant);
        $this->assertDatabaseHas('assets', [
            'asset_code' => 'AST-2026-001',
            'name'       => 'MacBook Pro M3',
        ]);
    }

    public function test_standard_employee_can_view_assets_but_cannot_register_them(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $employee = Employee::create([
            'employee_code' => 'EMP-ASSET-VIEWER',
            'first_name' => 'Asset',
            'last_name' => 'Viewer',
            'email' => 'asset.viewer@matrixcorp.test',
            'joining_date' => '2026-01-01',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
        ]);
        User::create([
            'employee_id' => $employee->id,
            'name' => 'Asset Viewer',
            'email' => $employee->email,
            'password' => bcrypt('Password@123'),
            'role_id' => Role::where('name', 'Employee')->firstOrFail()->id,
            'is_active' => true,
        ]);

        $this->post('http://matrixcorp.localhost:8000/login', [
            'email' => $employee->email,
            'password' => 'Password@123',
        ])->assertRedirect();

        $this->get('http://matrixcorp.localhost:8000/assets')
            ->assertOk()
            ->assertSee('No assets are currently assigned to you.')
            ->assertDontSee('Register New Asset')
            ->assertDontSee('id="createAssetModal"', false)
            ->assertDontSee('id="assignModal"', false)
            ->assertDontSee('id="returnModal"', false);

        $this->get('http://matrixcorp.localhost:8000/assets?search=missing')
            ->assertOk()
            ->assertSee('No assigned assets match your filters.')
            ->assertDontSee('Register New Asset');

        $this->post('http://matrixcorp.localhost:8000/assets', [
            'name' => 'Unauthorised asset',
            'category' => 'laptop',
        ])->assertForbidden();

        $this->tenantService->switchToTenant($this->tenant);
        $this->assertDatabaseMissing('assets', ['name' => 'Unauthorised asset']);
    }

    /**
     * Test employee with create_employees can access create form and create an employee, while user without it is blocked.
     */
    public function test_employee_permission_enforcement_for_create_employee(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $empRole = Role::where('name', 'Employee')->first();
        $permViewEmployees = Permission::where('name', 'view_employees')->first();
        $permCreateEmployees = Permission::where('name', 'create_employees')->first();

        // 1. User without create_employees permission
        $empRole->permissions()->sync([$permViewEmployees->id]);

        $employee = Employee::create([
            'employee_code'     => 'EMP-0020',
            'first_name'        => 'Alice',
            'last_name'         => 'Smith',
            'email'             => 'alice@matrixcorp.test',
            'joining_date'      => '2026-01-01',
            'employment_type'   => 'full_time',
            'employment_status' => 'active',
        ]);

        User::create([
            'employee_id' => $employee->id,
            'name'        => 'Alice Smith',
            'email'       => 'alice@matrixcorp.test',
            'password'    => bcrypt('Password@123'),
            'role_id'     => $empRole->id,
            'is_active'   => true,
        ]);

        $this->post('http://matrixcorp.localhost:8000/login', [
            'email'    => 'alice@matrixcorp.test',
            'password' => 'Password@123',
        ]);

        // Trying to access employees.create -> 403
        $createPageResponse = $this->get('http://matrixcorp.localhost:8000/employees/create');
        $createPageResponse->assertStatus(403);

        // 2. Grant create_employees
        $this->tenantService->switchToTenant($this->tenant);
        $empRole->permissions()->attach($permCreateEmployees->id);

        $this->post('http://matrixcorp.localhost:8000/login', [
            'email'    => 'alice@matrixcorp.test',
            'password' => 'Password@123',
        ]);

        // Now access employees.create -> 200
        $allowedResponse = $this->get('http://matrixcorp.localhost:8000/employees/create');
        $allowedResponse->assertStatus(200);
        $allowedResponse->assertSee('Add New Employee');
    }

    /**
     * Test organization structure permissions enforcement.
     */
    public function test_organization_structure_permissions_enforcement(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $empRole = Role::where('name', 'Employee')->first();
        $permViewOrg = Permission::where('name', 'view_organization')->first();
        $permCreateOrg = Permission::where('name', 'create_organization')->first();

        $employee = Employee::create([
            'employee_code'     => 'EMP-0030',
            'first_name'        => 'Bob',
            'last_name'         => 'Brown',
            'email'             => 'bob@matrixcorp.test',
            'joining_date'      => '2026-01-01',
            'employment_type'   => 'full_time',
            'employment_status' => 'active',
        ]);

        User::create([
            'employee_id' => $employee->id,
            'name'        => 'Bob Brown',
            'email'       => 'bob@matrixcorp.test',
            'password'    => bcrypt('Password@123'),
            'role_id'     => $empRole->id,
            'is_active'   => true,
        ]);

        $this->post('http://matrixcorp.localhost:8000/login', [
            'email'    => 'bob@matrixcorp.test',
            'password' => 'Password@123',
        ]);

        // With no org permissions, accessing /branches returns 403
        $this->get('http://matrixcorp.localhost:8000/branches')->assertStatus(403);

        // Grant view_organization
        $this->tenantService->switchToTenant($this->tenant);
        $empRole->permissions()->attach($permViewOrg->id);

        $this->post('http://matrixcorp.localhost:8000/login', [
            'email'    => 'bob@matrixcorp.test',
            'password' => 'Password@123',
        ]);

        // Can view branches list now
        $this->get('http://matrixcorp.localhost:8000/branches')->assertStatus(200);
        // But create branch is forbidden (403)
        $this->get('http://matrixcorp.localhost:8000/branches/create')->assertStatus(403);

        // Grant create_organization
        $this->tenantService->switchToTenant($this->tenant);
        $empRole->permissions()->attach($permCreateOrg->id);

        $this->post('http://matrixcorp.localhost:8000/login', [
            'email'    => 'bob@matrixcorp.test',
            'password' => 'Password@123',
        ]);

        // Now create branch form is accessible
        $this->get('http://matrixcorp.localhost:8000/branches/create')->assertStatus(200);
    }
}
