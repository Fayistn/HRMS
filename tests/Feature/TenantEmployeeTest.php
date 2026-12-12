<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Department;
use App\Models\Tenant\Designation;
use App\Models\Tenant\Employee;
use App\Models\Tenant\EmployeeDocument;
use App\Models\Tenant\Permission;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Services\TenantService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantEmployeeTest extends TestCase
{
    protected Tenant $tenant;

    protected TenantService $tenantService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantService = resolve(TenantService::class);

        // 1. Provision a test tenant in landlord DB
        $this->tenant = Tenant::on('landlord')->updateOrCreate(
            ['slug' => 'empcorp'],
            [
                'company_name' => 'Employee Corp',
                'database_name' => 'hrms_tenant_empcorp',
                'contact_email' => 'admin@empcorp.test',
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
                'allocated_users' => 15,
                'status' => 'active',
                'starts_at' => now(),
                'expires_at' => now()->addMonth(),
            ]
        );

        // Provision the database (which creates the default Company Admin as EMP-0001)
        $this->tenantService->provisionTenant($this->tenant);
    }

    protected function tearDown(): void
    {
        $this->tenantService->deleteTestingTenantDatabase($this->tenant);
        $this->tenantService->switchToLandlord();
        Tenant::on('landlord')->where('slug', 'empcorp')->delete();

        parent::tearDown();
    }

    public function test_real_jpeg_avatar_can_be_created_and_replaced_through_the_employee_forms(): void
    {
        Storage::fake('public');
        $this->post('http://empcorp.localhost:8000/login', [
            'email' => 'admin@empcorp.test', 'password' => 'Password@123',
        ])->assertSessionHasNoErrors();
        $payload = [
            'first_name' => 'Photo employee', 'email' => 'photo@empcorp.test',
            'joining_date' => '2026-01-01', 'employment_type' => 'full_time', 'employment_status' => 'active',
        ];
        $photo = new UploadedFile(base_path('tests/Fixtures/employee-avatar.jpeg'), 'images (1).jpeg', null, null, true);
        $this->assertSame('image/jpeg', $photo->getMimeType());
        $this->assertSame(35787, $photo->getSize());
        $this->post('http://empcorp.localhost:8000/employees', [...$payload, 'avatar' => $photo])->assertSessionHasNoErrors();
        $employee = Employee::where('email', 'photo@empcorp.test')->firstOrFail();
        $oldAvatar = $employee->avatar_path;
        $this->assertStringStartsWith('tenants/empcorp/avatars/', $oldAvatar);
        Storage::disk('public')->assertExists($oldAvatar);
        $this->get('http://empcorp.localhost:8000/employees/'.$employee->id)->assertOk()->assertSee('storage/'.$oldAvatar);

        $replacement = new UploadedFile(base_path('tests/Fixtures/employee-avatar.jpeg'), 'replacement.jpeg', null, null, true);
        $endpoint = 'http://empcorp.localhost:8000/employees/'.$employee->id;
        $update = [...$payload, 'employee_code' => $employee->employee_code, '_method' => 'PUT'];
        $this->post($endpoint, [...$update, 'avatar' => $replacement])->assertSessionHasNoErrors()->assertRedirect($endpoint);
        $newAvatar = $employee->refresh()->avatar_path;
        $this->assertNotSame($oldAvatar, $newAvatar);
        Storage::disk('public')->assertExists($newAvatar);
        Storage::disk('public')->assertMissing($oldAvatar);
        $this->assertSame(file_get_contents(base_path('tests/Fixtures/employee-avatar.jpeg')), Storage::disk('public')->get($newAvatar));
        $this->get($endpoint)->assertOk()->assertSee('storage/'.$newAvatar);

        $invalidContent = UploadedFile::fake()->createWithContent('invalid.txt', 'This is not an image.');
        $invalidImage = new UploadedFile($invalidContent->getPathname(), 'invalid.jpeg', null, null, true);
        $this->post($endpoint, [...$update, 'avatar' => $invalidImage])
            ->assertSessionHasErrors('avatar');
        $this->assertSame($newAvatar, $employee->refresh()->avatar_path);
        Storage::disk('public')->assertExists($newAvatar);
    }

    /**
     * Test profile creation followed by salary and ESS setup in their own submodules.
     */
    public function test_can_create_employee_then_configure_salary_and_ess(): void
    {
        // 1. Log in admin
        $this->post('http://empcorp.localhost:8000/login', [
            'email' => 'admin@empcorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);

        // Create sample branch, department, designation
        $branch = Branch::create([
            'name' => 'Dubai Main Office',
            'code' => 'DXB-01',
            'country' => 'United Arab Emirates',
            'timezone' => 'Asia/Dubai',
            'is_active' => true,
        ]);

        $dept = Department::create([
            'branch_id' => $branch->id,
            'name' => 'Engineering',
            'code' => 'ENG-01',
        ]);

        $desig = Designation::create([
            'department_id' => $dept->id,
            'title' => 'Senior Laravel Developer',
        ]);

        $role = Role::where('name', 'Employee')->first();

        // 2. Post new employee data
        $response = $this->post('http://empcorp.localhost:8000/employees', [
            'first_name' => 'Ahmed',
            'last_name' => 'Al Mansoori',
            'email' => 'ahmed.mansoori@empcorp.test',
            'phone' => '+971501234567',
            'gender' => 'male',
            'nationality' => 'Emirati',
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'designation_id' => $desig->id,
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'joining_date' => '2026-01-15',
            'national_id_number' => '784-1990-1234567-1',
            'passport_number' => 'N1234567',
            'passport_expiry_date' => '2030-05-20',
            'bank_name' => 'Emirates NBD',
            'bank_account_number' => '1234567890',
            'bank_swift_iban' => 'AE29033000001234567890',
        ]);

        $response->assertStatus(302);

        // 3. Verify record was created in database
        $this->tenantService->switchToTenant($this->tenant);
        $employee = Employee::where('email', 'ahmed.mansoori@empcorp.test')->first();

        $this->assertNotNull($employee);
        // Code should be EMP-0002 because EMP-0001 was assigned to Company Admin during provisioning
        $this->assertEquals('EMP-0002', $employee->employee_code);
        $this->assertEquals('Ahmed Al Mansoori', $employee->full_name);
        $this->assertNull($employee->basic_salary);
        $this->assertNull($employee->user);
        $this->assertSame('Emirates NBD', $employee->bank_name);
        $response->assertRedirect("http://empcorp.localhost:8000/employees/{$employee->id}");
        $this->get("http://empcorp.localhost:8000/employees/{$employee->id}")
            ->assertOk()->assertSee('Next steps')->assertSee('Set up Salary &amp; Benefits', false)->assertSee('Set up ESS');

        $this->put("http://empcorp.localhost:8000/salary-structures/{$employee->id}", [
            'basic_salary' => '15000.00', 'effective_from' => '2026-01-15', 'reason' => 'Initial package',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('15000.00', $employee->refresh()->basic_salary);

        $this->post("http://empcorp.localhost:8000/employees/{$employee->id}/reset-password", [
            'password' => 'SecretPass@2026', 'password_confirmation' => 'SecretPass@2026', 'role_id' => $role->id,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        // 4. Verify linked User account was created
        $user = User::where('employee_id', $employee->id)->first();
        $this->assertNotNull($user);
        $this->assertEquals('ahmed.mansoori@empcorp.test', $user->email);
        $this->assertEquals($role->id, $user->role_id);
    }

    public function test_employee_profile_records_leaving_without_deleting_history_and_disables_ess(): void
    {
        $this->post('http://empcorp.localhost:8000/login', ['email' => 'admin@empcorp.test', 'password' => 'Password@123']);
        $employee = Employee::create([
            'employee_code' => 'LEAVING-01', 'first_name' => 'Leaving employee', 'email' => 'leaving@empcorp.test',
            'joining_date' => '2026-01-01', 'employment_type' => 'full_time', 'employment_status' => 'active',
        ]);
        $user = User::create([
            'employee_id' => $employee->id, 'name' => $employee->full_name, 'email' => $employee->email,
            'password' => 'Password@123', 'role_id' => Role::where('name', 'Employee')->firstOrFail()->id, 'is_active' => true,
        ]);
        $this->get("http://empcorp.localhost:8000/employees/{$employee->id}")->assertOk()->assertSee('Record employee leaving');
        $endpoint = "http://empcorp.localhost:8000/employees/{$employee->id}/leaving";
        $this->put($endpoint, ['employment_status' => 'resigned', 'leaving_date' => '2026-09-30'])
            ->assertSessionHasNoErrors()->assertRedirect("http://empcorp.localhost:8000/employees/{$employee->id}");
        $this->assertSame('resigned', $employee->refresh()->employment_status);
        $this->assertSame('2026-09-30', $employee->leaving_date->toDateString());
        $this->assertNull($employee->deleted_at);
        $this->assertFalse($user->refresh()->is_active);
        $this->assertSame('leaving@empcorp.test', $user->email);
        $this->assertNotContains($employee->id, Employee::whereIn('employment_status', ['active', 'on_leave'])->pluck('id'));
        $log = AuditLog::where('action', 'employee.leaving_recorded')->firstOrFail();
        $this->assertSame('active', $log->old_values['employment_status']);
        $this->assertNull($log->old_values['leaving_date']);
        $this->assertSame('resigned', $log->new_values['employment_status']);
        $this->assertSame('2026-09-30', $log->new_values['leaving_date']);
        $this->get("http://empcorp.localhost:8000/employees/{$employee->id}")
            ->assertOk()->assertSee('Last Working Date:')->assertSee('30 Sep 2026')->assertSee('Edit leaving details');
        $this->put($endpoint, ['employment_status' => 'resigned', 'leaving_date' => '2026-09-30'])->assertSessionHasNoErrors();
        $this->assertSame(1, AuditLog::where('action', 'employee.leaving_recorded')->count());
        $this->put($endpoint, ['employment_status' => 'terminated', 'leaving_date' => '2026-09-29'])->assertSessionHasNoErrors();
        $this->assertSame('terminated', $employee->refresh()->employment_status);
        $this->assertSame('2026-09-29', $employee->leaving_date->toDateString());
        $this->assertSame(2, AuditLog::where('action', 'employee.leaving_recorded')->count());
    }

    public function test_leaving_details_require_valid_status_and_date_and_are_not_created_in_add_employee(): void
    {
        $this->post('http://empcorp.localhost:8000/login', ['email' => 'admin@empcorp.test', 'password' => 'Password@123']);
        $this->get('http://empcorp.localhost:8000/employees/create')->assertOk()
            ->assertDontSee('name="leaving_date"', false)->assertDontSee('<option value="resigned"', false)
            ->assertDontSee('<option value="terminated"', false);
        $this->post('http://empcorp.localhost:8000/employees', [
            'first_name' => 'Invalid starter', 'email' => 'invalid@empcorp.test', 'joining_date' => '2026-01-01',
            'employment_type' => 'full_time', 'employment_status' => 'resigned', 'leaving_date' => '2026-09-30',
        ])->assertSessionHasErrors(['employment_status', 'leaving_date']);
        $this->assertFalse(Employee::where('email', 'invalid@empcorp.test')->exists());
        $employee = Employee::create([
            'employee_code' => 'LEAVING-VALIDATE', 'first_name' => 'Validation employee', 'email' => 'validate@empcorp.test',
            'joining_date' => '2026-01-01', 'employment_type' => 'full_time', 'employment_status' => 'active',
        ]);
        foreach ([null, '2025-12-31', now()->addDay()->toDateString()] as $date) {
            $this->from("http://empcorp.localhost:8000/employees/{$employee->id}")
                ->put("http://empcorp.localhost:8000/employees/{$employee->id}/leaving", ['employment_status' => 'resigned', 'leaving_date' => $date])
                ->assertSessionHasErrorsIn('employeeLeaving', ['leaving_date']);
        }
        $this->put("http://empcorp.localhost:8000/employees/{$employee->id}/leaving", ['employment_status' => 'active', 'leaving_date' => '2026-09-30'])
            ->assertSessionHasErrorsIn('employeeLeaving', ['employment_status']);
        $this->assertSame('active', $employee->refresh()->employment_status);
        $this->assertNull($employee->leaving_date);
    }

    public function test_profile_viewers_cannot_record_employee_leaving(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $role = Role::create(['name' => 'Profile viewer', 'is_system' => false]);
        $role->permissions()->sync(Permission::where('name', 'view_employees')->pluck('id'));
        $user = User::where('email', 'admin@empcorp.test')->firstOrFail();
        $user->update(['role_id' => $role->id]);
        $this->actingAs($user, 'web')->withSession(['authenticated_tenant_id' => $this->tenant->id]);
        $this->get("http://empcorp.localhost:8000/employees/{$user->employee_id}")->assertOk()
            ->assertDontSee('Record employee leaving')->assertDontSee('id="employeeLeavingModal"', false);
        $this->put("http://empcorp.localhost:8000/employees/{$user->employee_id}/leaving", ['employment_status' => 'terminated', 'leaving_date' => now()->toDateString()])
            ->assertForbidden();
        $this->assertSame('active', $user->employee->refresh()->employment_status);
        $this->assertTrue($user->refresh()->is_active);
    }

    public function test_starter_plan_blocks_the_sixteenth_active_employee(): void
    {
        $this->post('http://empcorp.localhost:8000/login', [
            'email' => 'admin@empcorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);

        // Provisioning creates the first active employee (the Company Admin).
        foreach (range(2, 15) as $number) {
            Employee::create([
                'employee_code' => sprintf('EMP-%04d', $number),
                'first_name' => 'Employee '.$number,
                'email' => "employee{$number}@empcorp.test",
                'joining_date' => '2026-01-01',
                'employment_type' => 'full_time',
                'employment_status' => 'active',
            ]);
        }

        $response = $this->from('http://empcorp.localhost:8000/employees/create')
            ->post('http://empcorp.localhost:8000/employees', [
                'first_name' => 'Employee 16',
                'email' => 'employee16@empcorp.test',
                'joining_date' => '2026-01-01',
                'employment_type' => 'full_time',
                'employment_status' => 'active',
            ]);

        $response->assertRedirect('http://empcorp.localhost:8000/employees/create');
        $response->assertSessionHas(
            'error',
            'All 15 allocated user places are in use. Archive a former employee or ask the platform administrator to increase the allocation.'
        );

        $this->tenantService->switchToTenant($this->tenant);
        $this->assertSame(15, Employee::whereIn('employment_status', ['active', 'on_leave'])->count());
        $this->assertFalse(Employee::where('email', 'employee16@empcorp.test')->exists());
    }

    public function test_archived_and_resigned_employees_do_not_consume_plan_capacity(): void
    {
        $this->post('http://empcorp.localhost:8000/login', [
            'email' => 'admin@empcorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);

        foreach (range(2, 14) as $number) {
            Employee::create([
                'employee_code' => sprintf('EMP-%04d', $number),
                'first_name' => 'Employee '.$number,
                'email' => "employee{$number}@empcorp.test",
                'joining_date' => '2026-01-01',
                'employment_type' => 'full_time',
                'employment_status' => 'active',
            ]);
        }

        Employee::create([
            'employee_code' => 'EMP-0015',
            'first_name' => 'Former Employee',
            'email' => 'former@empcorp.test',
            'joining_date' => '2025-01-01',
            'leaving_date' => '2025-12-31',
            'employment_type' => 'full_time',
            'employment_status' => 'resigned',
        ]);

        $archivedEmployee = Employee::create([
            'employee_code' => 'EMP-0016',
            'first_name' => 'Archived Employee',
            'email' => 'archived@empcorp.test',
            'joining_date' => '2025-01-01',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
        ]);
        $archivedEmployee->delete();

        $response = $this->post('http://empcorp.localhost:8000/employees', [
            'first_name' => 'Replacement Employee',
            'email' => 'replacement@empcorp.test',
            'joining_date' => '2026-01-01',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
        ]);

        $response->assertSessionHasNoErrors();

        $this->tenantService->switchToTenant($this->tenant);
        $this->assertTrue(Employee::where('email', 'replacement@empcorp.test')->exists());
        $this->assertSame(15, Employee::whereIn('employment_status', ['active', 'on_leave'])->count());
    }

    /**
     * Test document vault uploading, streaming download, and deletion.
     */
    public function test_can_upload_and_download_employee_documents(): void
    {
        Storage::fake('local');

        $this->post('http://empcorp.localhost:8000/login', [
            'email' => 'admin@empcorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);

        $employee = Employee::create([
            'employee_code' => 'EMP-0002',
            'first_name' => 'Fatima',
            'last_name' => 'Al Hashimi',
            'email' => 'fatima@empcorp.test',
            'joining_date' => '2026-02-01',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
        ]);

        // 1. Upload document
        $fakeFile = UploadedFile::fake()->create('emirates_id_copy.pdf', 500, 'application/pdf');

        $uploadResponse = $this->post("http://empcorp.localhost:8000/employees/{$employee->id}/documents", [
            'document_type' => 'national_id',
            'title' => 'Valid Emirates ID Copy',
            'document_file' => $fakeFile,
            'expiry_date' => '2028-12-31',
        ]);

        $uploadResponse->assertStatus(302);
        $uploadResponse->assertSessionHasNoErrors();

        $this->tenantService->switchToTenant($this->tenant);
        $doc = EmployeeDocument::where('employee_id', $employee->id)->first();

        $this->assertNotNull($doc);
        $this->assertEquals('Valid Emirates ID Copy', $doc->title);
        $this->assertEquals('emirates_id_copy.pdf', $doc->file_name);
        Storage::disk('local')->assertExists($doc->file_path);

        // 2. Download document
        $downloadResponse = $this->get("http://empcorp.localhost:8000/employees/{$employee->id}/documents/{$doc->id}/download");
        $downloadResponse->assertStatus(200);

        // 3. Delete document (Soft delete)
        $deleteResponse = $this->delete("http://empcorp.localhost:8000/employees/{$employee->id}/documents/{$doc->id}");
        $deleteResponse->assertStatus(302);

        $this->tenantService->switchToTenant($this->tenant);
        $this->assertSoftDeleted('employee_documents', ['id' => $doc->id], 'tenant');
    }

    public function test_employee_document_upload_rejects_unsupported_file_types(): void
    {
        Storage::fake('local');

        $this->post('http://empcorp.localhost:8000/login', [
            'email' => 'admin@empcorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);
        $employee = Employee::firstOrFail();

        $response = $this->post("http://empcorp.localhost:8000/employees/{$employee->id}/documents", [
            'document_type' => 'other',
            'title' => 'Executable file',
            'document_file' => UploadedFile::fake()->create('unsafe.exe', 10, 'application/octet-stream'),
        ]);

        $response->assertStatus(302);
        $response->assertSessionHasErrors('document_file');
        $this->assertSame(0, EmployeeDocument::count());
    }

    public function test_employee_manager_can_upload_documents_without_separate_edit_permission(): void
    {
        Storage::fake('local');
        $this->tenantService->switchToTenant($this->tenant);
        $employee = Employee::firstOrFail();
        $role = Role::create(['name' => 'Document Manager', 'description' => 'Manages employees']);
        Permission::create(['name' => 'manage_employees', 'group' => 'employees']);
        $role->permissions()->sync(Permission::whereIn('name', ['view_employees', 'manage_employees'])->pluck('id'));
        $manager = User::create([
            'name' => 'Document Manager',
            'email' => 'document-manager@empcorp.test',
            'password' => 'Password@123',
            'role_id' => $role->id,
            'is_active' => true,
        ]);
        $this->post('http://empcorp.localhost:8000/login', [
            'email' => $manager->email,
            'password' => 'Password@123',
        ])->assertSessionHasNoErrors();

        $this->get("http://empcorp.localhost:8000/employees/{$employee->id}")
            ->assertOk()
            ->assertSee('Upload Document');
        $this->post("http://empcorp.localhost:8000/employees/{$employee->id}/documents", [
            'document_type' => 'other',
            'title' => 'Manager upload',
            'document_file' => UploadedFile::fake()->create('manager-note.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $this->tenantService->switchToTenant($this->tenant);
        $document = EmployeeDocument::where('employee_id', $employee->id)->firstOrFail();
        Storage::disk('local')->assertExists($document->file_path);
    }

    /**
     * Test employee soft delete and user account deactivation.
     */
    public function test_soft_deleting_employee_deactivates_user_account(): void
    {
        $this->post('http://empcorp.localhost:8000/login', [
            'email' => 'admin@empcorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);

        $employee = Employee::create([
            'employee_code' => 'EMP-0002',
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john.doe@empcorp.test',
            'joining_date' => '2026-01-01',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
        ]);

        $user = User::create([
            'employee_id' => $employee->id,
            'name' => 'John Doe',
            'email' => 'john.doe@empcorp.test',
            'password' => 'Password@123',
            'is_active' => true,
        ]);

        // Delete employee
        $deleteResponse = $this->delete("http://empcorp.localhost:8000/employees/{$employee->id}");
        $deleteResponse->assertStatus(302);
        $deleteResponse->assertRedirect('http://empcorp.localhost:8000/employees');

        $this->tenantService->switchToTenant($this->tenant);
        $this->assertSoftDeleted('employees', ['id' => $employee->id], 'tenant');
        $this->assertSoftDeleted('users', ['id' => $user->id], 'tenant');

        $user->refresh();
        $this->assertFalse((bool) $user->is_active);
    }
}
