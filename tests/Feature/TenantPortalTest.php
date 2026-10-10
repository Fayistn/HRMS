<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Tenant;
use App\Models\Landlord\Subscription;
use App\Services\TenantService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantPortalTest extends TestCase
{
    protected Tenant $tenant;
    protected TenantService $tenantService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantService = resolve(TenantService::class);

        // 1. Provision a test tenant in landlord DB
        $this->tenant = Tenant::on('landlord')->updateOrCreate(
            ['slug' => 'testingcompany'],
            [
                'company_name' => 'Testing Company',
                'database_name' => 'hrms_tenant_testingcompany',
                'contact_email' => 'admin@testingcompany.test',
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

        // Provision the database (migrations, seeders, admin user)
        $this->tenantService->provisionTenant($this->tenant);
    }

    protected function tearDown(): void
    {
        // Switch back to landlord and cleanup test database
        $this->tenantService->deleteTestingTenantDatabase($this->tenant);
        $this->tenantService->switchToLandlord();
        Tenant::on('landlord')->where('slug', 'testingcompany')->delete();

        parent::tearDown();
    }

    /**
     * Test redirection of guest users on tenant subdomain.
     */
    public function test_guest_is_redirected_to_login_on_tenant_subdomain(): void
    {
        $response = $this->get('http://testingcompany.localhost:8000/');

        $response->assertStatus(302);
        $response->assertRedirect('http://testingcompany.localhost:8000/login');
    }

    /**
     * Test successful login on tenant portal.
     */
    public function test_tenant_admin_can_login_successfully(): void
    {
        $this->get('http://testingcompany.localhost:8000/login')
            ->assertOk()
            ->assertSeeText('Show password')
            ->assertSee('id="showPassword"', false);

        $response = $this->post('http://testingcompany.localhost:8000/login', [
            'email' => 'admin@testingcompany.test',
            'password' => 'Password@123',
        ]);

        $response->assertStatus(302);
        $response->assertRedirect('http://testingcompany.localhost:8000');
        $this->assertAuthenticated('web');
    }

    /**
     * Test branch creation inside tenant workspace.
     */
    public function test_authenticated_admin_can_create_branch(): void
    {
        // Log in the Company Admin
        $this->post('http://testingcompany.localhost:8000/login', [
            'email' => 'admin@testingcompany.test',
            'password' => 'Password@123',
        ]);

        // Post new branch data
        $response = $this->post('http://testingcompany.localhost:8000/branches', [
            'name' => 'Manama Branch',
            'code' => 'MNM-01',
            'country' => 'Bahrain',
            'timezone' => 'Asia/Bahrain',
            'city' => 'Manama',
            'is_active' => '1',
        ]);

        $response->assertStatus(302);
        $response->assertRedirect('http://testingcompany.localhost:8000/branches');

        // Verify the record exists in the tenant's database
        $this->tenantService->switchToTenant($this->tenant);
        $this->assertDatabaseHas('branches', [
            'code' => 'MNM-01',
            'name' => 'Manama Branch',
        ], 'tenant');
    }

    /**
     * Test branch editing, updating, and deleting.
     */
    public function test_authenticated_admin_can_edit_update_and_delete_branch(): void
    {
        // Log in the Company Admin
        $this->post('http://testingcompany.localhost:8000/login', [
            'email' => 'admin@testingcompany.test',
            'password' => 'Password@123',
        ]);

        // Create a test branch directly
        $this->tenantService->switchToTenant($this->tenant);
        $branchId = DB::connection('tenant')->table('branches')->insertGetId([
            'name' => 'Original Branch',
            'code' => 'ORG-01',
            'country' => 'Bahrain',
            'timezone' => 'Asia/Bahrain',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Test Edit page returns 200
        $editResponse = $this->get("http://testingcompany.localhost:8000/branches/{$branchId}/edit");
        $editResponse->assertStatus(200);
        $editResponse->assertSee('Original Branch');

        // 2. Test Update request
        $updateResponse = $this->put("http://testingcompany.localhost:8000/branches/{$branchId}", [
            'name' => 'Updated Branch Name',
            'code' => 'ORG-01',
            'country' => 'Bahrain',
            'timezone' => 'Asia/Bahrain',
            'is_active' => '1',
        ]);
        $updateResponse->assertStatus(302);
        $updateResponse->assertRedirect('http://testingcompany.localhost:8000/branches');

        $this->tenantService->switchToTenant($this->tenant);
        $this->assertDatabaseHas('branches', [
            'id' => $branchId,
            'name' => 'Updated Branch Name',
        ], 'tenant');

        // 3. Test Delete request
        $deleteResponse = $this->delete("http://testingcompany.localhost:8000/branches/{$branchId}");
        $deleteResponse->assertStatus(302);
        $deleteResponse->assertRedirect('http://testingcompany.localhost:8000/branches');

        $this->tenantService->switchToTenant($this->tenant);
        $this->assertSoftDeleted('branches', [
            'id' => $branchId,
        ], 'tenant');
    }
}
