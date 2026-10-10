<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveRequest;
use App\Models\Tenant\LeaveType;
use App\Models\Tenant\Payroll;
use App\Models\Tenant\Role;
use App\Models\Tenant\SalarySlip;
use App\Models\Tenant\User;
use App\Services\TenantService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantPrivacyAuthorizationTest extends TestCase
{
    private Tenant $tenant;
    private TenantService $tenantService;
    private Employee $alice;
    private Employee $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantService = resolve(TenantService::class);
        $this->tenant = Tenant::on('landlord')->create([
            'company_name' => 'Privacy Corp',
            'slug' => 'privacycorp',
            'database_name' => 'hrms_tenant_privacycorp',
            'contact_email' => 'admin@privacycorp.test',
            'status' => 'active',
            'country' => 'United Arab Emirates',
            'currency' => 'AED',
            'timezone' => 'Asia/Dubai',
        ]);

        Subscription::on('landlord')->create([
            'tenant_id' => $this->tenant->id,
            'plan_id' => 1,
            'status' => 'active',
            'starts_at' => now(),
            'expires_at' => now()->addMonth(),
        ]);

        $this->tenantService->provisionTenant($this->tenant);
        $this->tenantService->switchToTenant($this->tenant);

        $employeeRole = Role::where('name', 'Employee')->firstOrFail();
        $this->alice = $this->createEmployeeAndUser('EMP-0101', 'Alice', 'alice@privacycorp.test', $employeeRole);
        $this->bob = $this->createEmployeeAndUser('EMP-0102', 'Bob', 'bob@privacycorp.test', $employeeRole);
        $this->tenantService->switchToLandlord();
    }

    protected function tearDown(): void
    {
        $this->tenantService->deleteTestingTenantDatabase($this->tenant);
        parent::tearDown();
    }

    public function test_employee_can_print_only_their_own_payslip(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $payroll = Payroll::create([
            'month' => 8,
            'year' => 2026,
            'total_employees' => 2,
            'total_gross' => 10000,
            'total_deductions' => 0,
            'total_net' => 10000,
            'status' => 'paid',
        ]);
        $aliceSlip = $this->createSlip($payroll, $this->alice);
        $bobSlip = $this->createSlip($payroll, $this->bob);

        $this->post('http://privacycorp.localhost:8000/login', [
            'email' => 'alice@privacycorp.test',
            'password' => 'AliceSecure@2026',
        ])->assertRedirect('http://privacycorp.localhost:8000');

        $this->get("http://privacycorp.localhost:8000/payroll/slips/{$aliceSlip->id}/print")->assertOk();
        $this->get("http://privacycorp.localhost:8000/payroll/slips/{$bobSlip->id}/print")->assertForbidden();
    }

    public function test_employee_can_download_only_their_own_leave_document(): void
    {
        Storage::fake('local');
        $this->tenantService->switchToTenant($this->tenant);
        $leaveType = LeaveType::firstOrFail();
        Storage::disk('local')->put('alice-proof.pdf', 'alice');
        Storage::disk('local')->put('bob-proof.pdf', 'bob');

        $aliceLeave = $this->createLeave($this->alice, $leaveType, 'alice-proof.pdf');
        $bobLeave = $this->createLeave($this->bob, $leaveType, 'bob-proof.pdf');

        $this->post('http://privacycorp.localhost:8000/login', [
            'email' => 'alice@privacycorp.test',
            'password' => 'AliceSecure@2026',
        ]);

        $this->get("http://privacycorp.localhost:8000/leaves/{$aliceLeave->id}/document")->assertOk();
        $this->get("http://privacycorp.localhost:8000/leaves/{$bobLeave->id}/document")->assertForbidden();
    }

    private function createEmployeeAndUser(string $code, string $name, string $email, Role $role): Employee
    {
        $employee = Employee::create([
            'employee_code' => $code,
            'first_name' => $name,
            'email' => $email,
            'joining_date' => '2026-01-01',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
        ]);

        User::create([
            'employee_id' => $employee->id,
            'name' => $name,
            'email' => $email,
            'password' => $name . 'Secure@2026',
            'role_id' => $role->id,
            'is_active' => true,
        ]);

        return $employee;
    }

    private function createSlip(Payroll $payroll, Employee $employee): SalarySlip
    {
        return SalarySlip::create([
            'payroll_id' => $payroll->id,
            'employee_id' => $employee->id,
            'basic_salary' => 5000,
            'total_allowances' => 0,
            'total_deductions' => 0,
            'net_salary' => 5000,
            'payment_status' => 'paid',
            'payment_date' => '2026-08-31',
        ]);
    }

    private function createLeave(Employee $employee, LeaveType $leaveType, string $documentPath): LeaveRequest
    {
        return LeaveRequest::create([
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => '2026-09-20',
            'end_date' => '2026-09-20',
            'total_days' => 1,
            'reason' => 'Private medical appointment',
            'document_path' => $documentPath,
            'status' => 'pending',
        ]);
    }
}
