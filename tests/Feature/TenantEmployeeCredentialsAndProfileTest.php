<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\Employee;
use App\Models\Tenant\EmployeeDocument;
use App\Models\Tenant\Permission;
use App\Models\Tenant\Role;
use App\Models\Tenant\SalaryRevision;
use App\Models\Tenant\SalaryStructure;
use App\Models\Tenant\User;
use App\Services\Tenant\SalaryHistoryService;
use App\Services\TenantService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantEmployeeCredentialsAndProfileTest extends TestCase
{
    protected Tenant $tenant;

    protected TenantService $tenantService;

    protected Employee $adminEmployee;

    public function test_profile_updates_without_credentials_preserve_login_access_and_sync_email(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $admin = User::where('employee_id', $this->adminEmployee->id)->firstOrFail();
        $worker = Employee::create([
            'employee_code' => 'ESS-PRESERVE', 'first_name' => 'Account', 'last_name' => 'Worker',
            'email' => 'account@credcorp.test', 'joining_date' => '2026-01-01',
            'employment_type' => 'full_time', 'employment_status' => 'active', 'basic_salary' => '10000.00',
        ]);
        $user = User::create([
            'employee_id' => $worker->id, 'name' => $worker->full_name, 'email' => $worker->email,
            'password' => 'AccountTest@123', 'role_id' => Role::where('name', 'Employee')->firstOrFail()->id, 'is_active' => true,
        ]);
        $this->actingAs($admin, 'web')->withSession(['authenticated_tenant_id' => $this->tenant->id]);
        $hash = $user->password;
        $roleId = $user->role_id;
        $payload = ['first_name' => 'Updated', 'last_name' => 'Worker', 'email' => 'updated@credcorp.test',
            'employee_code' => $worker->employee_code, 'joining_date' => '2026-01-01',
            'employment_type' => 'full_time', 'employment_status' => 'active'];

        foreach ([true, false] as $enabled) {
            $user->update(['is_active' => $enabled]);
            $this->put("http://credcorp.localhost:8000/employees/{$worker->id}", $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
            $this->assertSame($enabled, $user->refresh()->is_active);
            $this->assertSame($hash, $user->password);
            $this->assertSame($roleId, $user->role_id);
            $this->assertSame($payload['email'], $user->email);
        }

        $this->put("http://credcorp.localhost:8000/employees/{$worker->id}", $payload + ['basic_salary' => '12000.00'])
            ->assertSessionHas('error');
        $this->assertSame('10000.00', $worker->refresh()->basic_salary);
        $this->put("http://credcorp.localhost:8000/employees/{$worker->id}", $payload + ['basic_salary' => null])
            ->assertSessionHas('error');
        $this->assertSame('10000.00', $worker->refresh()->basic_salary);
    }

    public function test_employee_profile_permission_does_not_grant_ess_or_salary_administration(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $role = Role::create(['name' => 'Profile Editor', 'is_system' => false]);
        $role->permissions()->sync(Permission::whereIn('name', ['view_employees', 'edit_employees'])->pluck('id'));
        $user = User::where('employee_id', $this->adminEmployee->id)->firstOrFail();
        $user->update(['role_id' => $role->id]);
        $this->actingAs($user, 'web')->withSession(['authenticated_tenant_id' => $this->tenant->id]);
        $this->get('http://credcorp.localhost:8000/employees')->assertOk()->assertDontSee('href="http://credcorp.localhost:8000/employees/ess"', false);
        $this->get('http://credcorp.localhost:8000/employees/ess')->assertForbidden();
        $this->get("http://credcorp.localhost:8000/employees/ess/{$this->adminEmployee->id}")->assertForbidden();
        $this->get('http://credcorp.localhost:8000/employees/salary-benefits')->assertForbidden();
        $this->put("http://credcorp.localhost:8000/employees/{$this->adminEmployee->id}", [
            'first_name' => $this->adminEmployee->first_name, 'email' => $this->adminEmployee->email,
            'employee_code' => $this->adminEmployee->employee_code, 'joining_date' => $this->adminEmployee->joining_date->toDateString(),
            'employment_type' => 'full_time', 'employment_status' => 'active', 'portal_access' => false,
        ])->assertForbidden();
        $this->assertTrue($user->refresh()->is_active);
    }

    public function test_ess_list_filters_accounts_and_reuses_existing_account_actions(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $admin = User::where('employee_id', $this->adminEmployee->id)->firstOrFail();
        $worker = Employee::create([
            'employee_code' => 'ESS-FILTER', 'first_name' => 'Filter', 'last_name' => 'Worker',
            'email' => 'filter@credcorp.test', 'joining_date' => '2026-01-01',
            'employment_type' => 'full_time', 'employment_status' => 'active',
        ]);
        $this->actingAs($admin, 'web')->withSession(['authenticated_tenant_id' => $this->tenant->id]);
        $this->get('http://credcorp.localhost:8000/employees/ess?access=no_account')->assertOk()->assertSee('ESS-FILTER')->assertDontSee($this->adminEmployee->employee_code);
        $this->from("http://credcorp.localhost:8000/employees/ess/{$worker->id}")
            ->post("http://credcorp.localhost:8000/employees/{$worker->id}/reset-password", [
                'password' => 'EssTest@123', 'password_confirmation' => 'EssTest@123',
            ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $account = $worker->fresh()->user;
        $this->assertNotNull($account);
        $this->get('http://credcorp.localhost:8000/employees/ess?access=enabled&search=ESS-FILTER')->assertOk()->assertSee('filter@credcorp.test');
        $this->post("http://credcorp.localhost:8000/employees/{$worker->id}/toggle-access")->assertSessionHas('success');
        $this->assertFalse($account->refresh()->is_active);
        $this->get('http://credcorp.localhost:8000/employees/ess?access=disabled')->assertOk()->assertSee('ESS-FILTER')->assertDontSee($this->adminEmployee->employee_code);
        $this->get("http://credcorp.localhost:8000/employees/ess/{$worker->id}")->assertOk()->assertSee('Account Disabled')->assertSee('Enable Access');
        $this->assertSame(1, User::where('employee_id', $worker->id)->count());
        $profile = $this->get("http://credcorp.localhost:8000/employees/{$worker->id}")->assertOk();
        $profile->assertDontSee('id="resetPasswordModal"', false)->assertDontSee('id="credentials-tab"', false);
    }

    public function test_salary_page_prefills_effective_revision_and_keeps_future_revisions_in_history(): void
    {
        Carbon::setTestNow('2026-10-10 12:00:00');
        $this->tenantService->switchToTenant($this->tenant);
        $admin = User::where('employee_id', $this->adminEmployee->id)->firstOrFail();
        $worker = Employee::create([
            'employee_code' => 'SALARY-CURRENT', 'first_name' => 'Salary', 'last_name' => 'Worker',
            'email' => 'salary@credcorp.test', 'joining_date' => '2026-01-01',
            'employment_type' => 'full_time', 'employment_status' => 'active', 'basic_salary' => '999.00',
        ]);
        SalaryStructure::create(['employee_id' => $worker->id, 'basic_salary' => '999.00', 'net_salary' => '999.00']);
        SalaryRevision::create(['employee_id' => $worker->id, 'effective_from' => '2026-01-01', 'components' => ['basic_salary' => '20000.00', 'housing_allowance' => '1000.00'], 'reason' => 'Current salary']);
        SalaryRevision::create(['employee_id' => $worker->id, 'effective_from' => '2026-10-11', 'components' => ['basic_salary' => '22000.00', 'housing_allowance' => '1500.00'], 'reason' => 'Future raise']);
        $this->actingAs($admin, 'web')->withSession(['authenticated_tenant_id' => $this->tenant->id]);
        $url = "http://credcorp.localhost:8000/employees/salary-benefits?employee_id={$worker->id}";
        $page = $this->get($url)->assertOk()->assertSee('Future raise');
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame('20000', $xpath->evaluate('string(//button[@data-employee-id="'.$worker->id.'"]/@data-basic)'));
        $this->assertSame('1000.00', $xpath->evaluate('string(//button[@data-employee-id="'.$worker->id.'"]/@data-housing)'));
        $this->assertSame('20000.00', resolve(SalaryHistoryService::class)->currentComponents($worker)['basic_salary']);
        Carbon::setTestNow('2026-10-11 12:00:00');
        $this->get($url)->assertOk()->assertSee('data-basic="22000"', false);
        $this->assertSame('22000.00', resolve(SalaryHistoryService::class)->currentComponents($worker)['basic_salary']);
        $this->assertSame('999.00', $worker->refresh()->basic_salary);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantService = resolve(TenantService::class);

        // 1. Provision a test tenant in landlord DB
        $this->tenant = Tenant::on('landlord')->updateOrCreate(
            ['slug' => 'credcorp'],
            [
                'company_name' => 'Credentials Corp',
                'database_name' => 'hrms_tenant_credcorp',
                'contact_email' => 'admin@credcorp.test',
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
        $this->adminEmployee = Employee::first();
        $this->tenantService->switchToLandlord();
    }

    protected function tearDown(): void
    {
        $this->tenantService->deleteTestingTenantDatabase($this->tenant);
        parent::tearDown();
    }

    public function test_self_service_roles_cannot_browse_private_profiles_but_can_download_their_own_documents(): void
    {
        Storage::fake('local');
        $this->tenantService->switchToTenant($this->tenant);
        $employee = Employee::create([
            'employee_code' => 'PRIVACY-001', 'first_name' => 'Self Service', 'last_name' => 'Employee',
            'email' => 'self@credcorp.test', 'joining_date' => '2026-01-01',
            'employment_type' => 'full_time', 'employment_status' => 'active',
        ]);
        $this->adminEmployee->update(['bank_account_number' => 'PRIVATE-OTHER-BANK-987654']);
        $document = EmployeeDocument::create([
            'employee_id' => $employee->id, 'document_type' => 'national_id', 'title' => 'Own ID Document',
            'file_name' => 'own.pdf', 'file_path' => 'privacy-test/own.pdf', 'file_size' => 10, 'mime_type' => 'application/pdf',
        ]);
        $otherDocument = EmployeeDocument::create([
            'employee_id' => $this->adminEmployee->id, 'document_type' => 'contract', 'title' => 'Other Employee Contract',
            'file_name' => 'other.pdf', 'file_path' => 'privacy-test/other.pdf', 'file_size' => 10, 'mime_type' => 'application/pdf',
        ]);
        Storage::disk('local')->put($document->file_path, 'own content');
        Storage::disk('local')->put($otherDocument->file_path, 'other private content');
        $user = User::create([
            'employee_id' => $employee->id, 'name' => $employee->full_name, 'email' => $employee->email,
            'password' => 'PrivacyTest@123', 'role_id' => Role::where('name', 'Employee')->firstOrFail()->id, 'is_active' => true,
        ]);

        foreach (['Employee', 'Department Lead'] as $roleName) {
            $role = Role::where('name', $roleName)->firstOrFail();
            $this->assertFalse($role->permissions()->where('name', 'view_employees')->exists());
            $user->update(['role_id' => $role->id]);
            $this->post('http://credcorp.localhost:8000/login', ['email' => $user->email, 'password' => 'PrivacyTest@123']);
            $this->get('http://credcorp.localhost:8000/my-profile?employee_id='.$this->adminEmployee->id)
                ->assertOk()->assertSee($employee->full_name)->assertSee('Own ID Document')
                ->assertDontSee('Other Employee Contract')->assertDontSee('PRIVATE-OTHER-BANK-987654');
            $this->get('http://credcorp.localhost:8000/employees')->assertForbidden();
            $this->get('http://credcorp.localhost:8000/employees/ess')->assertForbidden();
            $this->get('http://credcorp.localhost:8000/employees/ess/'.$employee->id)->assertForbidden();
            $this->get('http://credcorp.localhost:8000/employees/salary-benefits')->assertForbidden();
            $this->get('http://credcorp.localhost:8000/employees/'.$this->adminEmployee->id)->assertForbidden();
            $this->get('http://credcorp.localhost:8000/employees/'.$employee->id)->assertForbidden();
            $this->get('http://credcorp.localhost:8000/employees/'.$this->adminEmployee->id.'/edit')->assertForbidden();
            $this->get("http://credcorp.localhost:8000/employees/{$employee->id}/documents/{$document->id}/download")
                ->assertOk()->assertDownload('own.pdf');
            $this->get("http://credcorp.localhost:8000/employees/{$this->adminEmployee->id}/documents/{$otherDocument->id}/download")->assertForbidden();
            $this->get("http://credcorp.localhost:8000/employees/{$employee->id}/documents/{$otherDocument->id}/download")->assertForbidden();
            $this->delete("http://credcorp.localhost:8000/employees/{$employee->id}/documents/{$document->id}")->assertForbidden();
            $this->post('http://credcorp.localhost:8000/employees/'.$this->adminEmployee->id.'/reset-password', [
                'password' => 'NotAllowed@123', 'password_confirmation' => 'NotAllowed@123',
            ])->assertForbidden();
            $this->get('http://credcorp.localhost:8000/attendance')->assertOk()
                ->assertSee('http://credcorp.localhost:8000/my-profile', false)
                ->assertDontSee('http://credcorp.localhost:8000/employees/'.$employee->id.'"', false);
            $this->post('http://credcorp.localhost:8000/logout');
        }
    }

    public function test_privacy_migration_repairs_legacy_roles_preserves_hr_access_and_is_idempotent(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $permission = Permission::where('name', 'view_employees')->firstOrFail();
        $employeeRole = Role::where('name', 'Employee')->firstOrFail();
        $leadRole = Role::where('name', 'Department Lead')->firstOrFail();
        $employeeRole->permissions()->syncWithoutDetaching([$permission->id]);
        $leadRole->permissions()->syncWithoutDetaching([$permission->id]);
        $customRole = Role::create(['name' => 'Custom HR Reviewer', 'is_system' => false]);
        $customRole->permissions()->attach($permission->id);

        $migration = require base_path('database/migrations/tenant/2026_10_04_000001_restrict_employee_profile_permissions.php');
        $migration->up();
        $this->assertFalse($employeeRole->permissions()->where('name', 'view_employees')->exists());
        $this->assertFalse($leadRole->permissions()->where('name', 'view_employees')->exists());
        $this->assertTrue($employeeRole->permissions()->where('name', 'view_own_payslips')->exists());
        $this->assertTrue($leadRole->permissions()->where('name', 'view_team_attendance')->exists());
        foreach (['Company Admin', 'HR Manager', 'Accountant', 'Custom HR Reviewer'] as $roleName) {
            $this->assertTrue(Role::where('name', $roleName)->firstOrFail()->permissions()->where('name', 'view_employees')->exists());
        }
        $logs = AuditLog::where('action', 'role.legacy_profile_access_removed')->get();
        $this->assertCount(2, $logs);
        $this->assertTrue($logs[0]->old_values['view_employees']);
        $this->assertFalse($logs[0]->new_values['view_employees']);
        $migration->up();
        $this->assertSame(2, AuditLog::where('action', 'role.legacy_profile_access_removed')->count());
    }

    /**
     * Test creating an employee profile and then enabling login through ESS.
     */
    public function test_employee_creation_cannot_submit_salary_or_ess_setup_fields(): void
    {
        $this->post('http://credcorp.localhost:8000/login', [
            'email' => 'admin@credcorp.test', 'password' => 'Password@123',
        ]);
        $this->tenantService->switchToTenant($this->tenant);
        $beforeEmployees = Employee::count();
        $beforeUsers = User::count();
        $this->post('http://credcorp.localhost:8000/employees', [
            'first_name' => 'Bypass', 'email' => 'bypass@credcorp.test',
            'joining_date' => '2026-01-01', 'employment_type' => 'full_time', 'employment_status' => 'active',
            'basic_salary' => '10000.00', 'create_user_account' => '1',
            'user_role_id' => Role::where('name', 'Company Admin')->firstOrFail()->id,
            'user_password' => 'SecretPass@2026',
        ])->assertSessionHasErrors(['basic_salary', 'create_user_account', 'user_role_id', 'user_password']);
        $this->assertSame($beforeEmployees, Employee::count());
        $this->assertSame($beforeUsers, User::count());
    }

    public function test_can_create_employee_profile_then_provision_ess_credentials(): void
    {
        // Admin logs in
        $this->post('http://credcorp.localhost:8000/login', [
            'email' => 'admin@credcorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);
        $employeeRole = Role::where('name', 'Employee')->first();

        $this->get('http://credcorp.localhost:8000/employees/create')->assertOk()
            ->assertDontSee('name="basic_salary"', false)
            ->assertDontSee('name="create_user_account"', false)
            ->assertDontSee('name="user_role_id"', false)
            ->assertDontSee('name="user_password"', false);

        // Register the profile first; account creation requires the ESS action.
        $response = $this->post('http://credcorp.localhost:8000/employees', [
            'first_name' => 'David',
            'last_name' => 'Miller',
            'email' => 'david.miller@credcorp.test',
            'phone' => '+971501112233',
            'joining_date' => '2026-03-01',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
        ]);

        $response->assertStatus(302);

        $this->tenantService->switchToTenant($this->tenant);
        $newEmployee = Employee::where('email', 'david.miller@credcorp.test')->first();
        $this->assertNotNull($newEmployee);
        $this->assertNull($newEmployee->user);
        $this->assertNull($newEmployee->basic_salary);
        $this->get("http://credcorp.localhost:8000/employees/ess/{$newEmployee->id}")
            ->assertOk()->assertSee('Create ESS Account');
        $this->post("http://credcorp.localhost:8000/employees/{$newEmployee->id}/reset-password", [
            'password' => 'David@12', 'password_confirmation' => 'David@12', 'role_id' => $employeeRole->id,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $user = User::where('employee_id', $newEmployee->id)->first();
        $this->assertNotNull($user);
        $this->assertEquals('David Miller', $user->name);
        $this->assertEquals($employeeRole->id, $user->role_id);
        $this->assertTrue($user->is_active);

        // Logout admin and verify David Miller can log in with his custom credentials
        $this->post('http://credcorp.localhost:8000/logout');

        $loginResponse = $this->post('http://credcorp.localhost:8000/login', [
            'email' => 'david.miller@credcorp.test',
            'password' => 'David@12',
        ]);

        $loginResponse->assertStatus(302);
        $loginResponse->assertRedirect('http://credcorp.localhost:8000');
    }

    /**
     * Test admin resetting an employee's portal password.
     */
    public function test_admin_can_reset_employee_password(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $employee = Employee::create([
            'employee_code' => 'EMP-0099',
            'first_name' => 'Alex',
            'last_name' => 'Turner',
            'email' => 'alex@credcorp.test',
            'joining_date' => '2026-01-01',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
        ]);

        // Admin logs in
        $this->post('http://credcorp.localhost:8000/login', [
            'email' => 'admin@credcorp.test',
            'password' => 'Password@123',
        ]);

        // Admin resets Alex's password
        $resetResponse = $this->post("http://credcorp.localhost:8000/employees/{$employee->id}/reset-password", [
            'password' => 'Alex@123',
            'password_confirmation' => 'Alex@123',
        ]);

        $resetResponse->assertStatus(302);
        $resetResponse->assertSessionHas('success');

        // Logout admin and verify Alex can log in with new password
        $this->post('http://credcorp.localhost:8000/logout');

        $loginResponse = $this->post('http://credcorp.localhost:8000/login', [
            'email' => 'alex@credcorp.test',
            'password' => 'Alex@123',
        ]);

        $loginResponse->assertStatus(302);
        $loginResponse->assertRedirect('http://credcorp.localhost:8000');
    }

    /**
     * Test admin toggling employee portal access on and off.
     */
    public function test_admin_can_toggle_employee_portal_access(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $employee = Employee::create([
            'employee_code' => 'EMP-0088',
            'first_name' => 'Emma',
            'last_name' => 'Watson',
            'email' => 'emma@credcorp.test',
            'joining_date' => '2026-01-01',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
        ]);

        // Admin logs in
        $this->post('http://credcorp.localhost:8000/login', [
            'email' => 'admin@credcorp.test',
            'password' => 'Password@123',
        ]);

        // Toggling cannot create an account with a shared default password.
        $toggleResponse = $this->post("http://credcorp.localhost:8000/employees/{$employee->id}/toggle-access");
        $toggleResponse->assertStatus(302);
        $toggleResponse->assertSessionHas('error');

        $this->tenantService->switchToTenant($this->tenant);
        $this->assertNull(User::where('employee_id', $employee->id)->first());

        // Provision the account explicitly with a unique password.
        $resetResponse = $this->post("http://credcorp.localhost:8000/employees/{$employee->id}/reset-password", [
            'password' => 'EmmaSecure@2026',
            'password_confirmation' => 'EmmaSecure@2026',
        ]);
        $resetResponse->assertStatus(302);
        $resetResponse->assertSessionHas('success');

        $this->tenantService->switchToTenant($this->tenant);
        $user = User::where('employee_id', $employee->id)->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->is_active);

        // Existing accounts can be safely disabled and re-enabled.
        $this->post("http://credcorp.localhost:8000/employees/{$employee->id}/toggle-access");
        $user->refresh();
        $this->assertFalse($user->is_active);

        $this->post("http://credcorp.localhost:8000/employees/{$employee->id}/toggle-access");
        $user->refresh();
        $this->assertTrue($user->is_active);
    }

    /**
     * Test employee viewing their own profile and updating password via self-service.
     */
    public function test_employee_can_view_my_profile_and_change_own_password(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $role = Role::where('name', 'Employee')->first();

        $employee = Employee::create([
            'employee_code' => 'EMP-0077',
            'first_name' => 'Lucas',
            'last_name' => 'Scott',
            'email' => 'lucas@credcorp.test',
            'joining_date' => '2026-01-01',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
        ]);

        User::create([
            'employee_id' => $employee->id,
            'name' => 'Lucas Scott',
            'email' => 'lucas@credcorp.test',
            'password' => bcrypt('OriginalPass@123'),
            'role_id' => $role->id,
            'is_active' => true,
        ]);

        // Lucas logs in
        $this->post('http://credcorp.localhost:8000/login', [
            'email' => 'lucas@credcorp.test',
            'password' => 'OriginalPass@123',
        ]);

        // Accesses /my-profile
        $profileResponse = $this->get('http://credcorp.localhost:8000/my-profile');
        $profileResponse->assertStatus(200);
        $profileResponse->assertSee('Lucas Scott');
        $profileResponse->assertSee('EMP-0077');
        $profileResponse->assertSee('Account Security');

        // Lucas changes his own password
        $changePassResponse = $this->put('http://credcorp.localhost:8000/my-profile/password', [
            'current_password' => 'OriginalPass@123',
            'password' => 'LucasBrandNewPass@456',
            'password_confirmation' => 'LucasBrandNewPass@456',
        ]);

        $changePassResponse->assertStatus(302);
        $changePassResponse->assertSessionHas('success');

        // Logout and verify new password works
        $this->post('http://credcorp.localhost:8000/logout');

        $newLogin = $this->post('http://credcorp.localhost:8000/login', [
            'email' => 'lucas@credcorp.test',
            'password' => 'LucasBrandNewPass@456',
        ]);

        $newLogin->assertStatus(302);
        $newLogin->assertRedirect('http://credcorp.localhost:8000');
    }

    /**
     * Test admin can view edit page with credential setup section and update credentials of existing employee.
     */
    public function test_admin_can_view_edit_page_with_credentials_and_update_existing_employee(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $employeeRole = Role::where('name', 'Employee')->first();

        $employee = Employee::create([
            'employee_code' => 'EMP-0055',
            'first_name' => 'Sarah',
            'last_name' => 'Connor',
            'email' => 'sarah.connor@credcorp.test',
            'joining_date' => '2026-02-01',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
        ]);

        // Admin logs in
        $this->post('http://credcorp.localhost:8000/login', [
            'email' => 'admin@credcorp.test',
            'password' => 'Password@123',
        ]);

        // Visit edit page
        $editPageResponse = $this->get("http://credcorp.localhost:8000/employees/{$employee->id}/edit");
        $editPageResponse->assertStatus(200);
        $editPageResponse->assertSee('Manage ESS account')->assertDontSee('name="user_password"', false);
        $this->get("http://credcorp.localhost:8000/employees/ess/{$employee->id}")
            ->assertOk()->assertSee('Create ESS Account')->assertSee('Assigned System Role')->assertSee('New Password');

        // Admin updates employee: enables portal access and sets new password
        $updateResponse = $this->put("http://credcorp.localhost:8000/employees/{$employee->id}", [
            'first_name' => 'Sarah',
            'last_name' => 'Connor',
            'email' => 'sarah.connor@credcorp.test',
            'employee_code' => 'EMP-0055',
            'joining_date' => '2026-02-01',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'portal_access' => '1',
            'user_role_id' => $employeeRole->id,
            'user_password' => 'Sarah@12',
        ]);

        $updateResponse->assertStatus(302);
        $updateResponse->assertSessionHas('success');

        // Verify User was provisioned
        $this->tenantService->switchToTenant($this->tenant);
        $user = User::where('employee_id', $employee->id)->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->is_active);
        $this->assertEquals($employeeRole->id, $user->role_id);

        // Verify Sarah Connor can now log in
        $this->post('http://credcorp.localhost:8000/logout');

        $loginResponse = $this->post('http://credcorp.localhost:8000/login', [
            'email' => 'sarah.connor@credcorp.test',
            'password' => 'Sarah@12',
        ]);

        $loginResponse->assertStatus(302);
        $loginResponse->assertRedirect('http://credcorp.localhost:8000');
    }
}
