<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceBreakRequest;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\Payroll;
use App\Models\Tenant\SalarySlip;
use App\Models\Tenant\SalaryStructure;
use App\Models\Tenant\WorkSchedule;
use App\Services\TenantService;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantPayrollTest extends TestCase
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
            ['slug' => 'paycorp'],
            [
                'company_name' => 'Pay Corp',
                'database_name' => 'hrms_tenant_paycorp',
                'contact_email' => 'admin@paycorp.test',
                'status' => 'active',
                'country' => 'India',
                'currency' => 'INR',
                'timezone' => 'Asia/Kolkata',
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

        // Provision tenant database (creates default roles, permissions, leave types, and EMP-0001)
        $this->tenantService->provisionTenant($this->tenant);

        $this->tenantService->switchToTenant($this->tenant);
        $this->employee = Employee::first();
        $this->employee->update(['basic_salary' => 6000.00, 'employment_status' => 'active', 'joining_date' => '2026-01-01', 'payroll_enabled' => true]);
        CompanySetting::findOrFail(1)->update(['payroll_policy' => ['unpaid_basis' => 'basic', 'unpaid_divisor' => 'fixed_30', 'working_days' => [1, 2, 3, 4, 5]], 'reviewed_at' => now()]);
        foreach (CarbonPeriod::create('2026-08-01', '2026-08-31') as $day) {
            if (! in_array($day->toDateString(), ['2026-08-10', '2026-08-11', '2026-08-12'], true)) {
                Attendance::create(['employee_id' => $this->employee->id, 'date' => $day->toDateString(), 'status' => 'present']);
            }
        }
        $this->tenantService->switchToLandlord();
    }

    protected function tearDown(): void
    {
        $this->tenantService->deleteTestingTenantDatabase($this->tenant);
        parent::tearDown();
    }

    public function test_custom_daily_break_changes_invalidate_draft_and_remain_locked_after_approval(): void
    {
        $this->post('http://paycorp.localhost:8000/login', ['email' => 'admin@paycorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        foreach (['2026-08-10', '2026-08-11', '2026-08-12'] as $date) {
            Attendance::create(['employee_id' => $this->employee->id, 'date' => $date, 'status' => 'absent']);
        }
        $record = Attendance::whereDate('date', '2026-08-31')->firstOrFail();
        $record->update([
            'clock_in' => '09:00', 'clock_out' => '10:30', 'work_schedule_id' => WorkSchedule::firstOrFail()->id,
            'scheduled_break_minutes' => 60, 'scheduled_shift_minutes' => 540,
            'break_minutes' => 0, 'worked_minutes' => 90, 'payable_minutes' => 90, 'total_hours' => 1.5, 'status' => 'half_day',
        ]);
        $this->post('http://paycorp.localhost:8000/payroll/generate', ['month' => 8, 'year' => 2026])->assertSessionHas('success');
        $payroll = Payroll::firstOrFail();
        $this->assertSame([], $payroll->review_issues);
        $payload = ['clock_in' => '09:00', 'clock_out' => '10:30', 'status' => 'half_day', 'break_minutes' => 10];
        $this->put("http://paycorp.localhost:8000/attendance/{$record->id}", $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(80, $record->fresh()->worked_minutes);
        $approve = "http://paycorp.localhost:8000/payroll/{$payroll->id}/approve";
        $this->post($approve)->assertSessionHas('error');
        $this->assertStringContainsString('inputs changed', (string) session('error'));
        $this->assertSame('draft', $payroll->fresh()->status);
        $this->post('http://paycorp.localhost:8000/payroll/generate', ['month' => 8, 'year' => 2026])->assertSessionHas('success');
        $this->post($approve)->assertSessionHas('success');
        $this->assertSame('approved', $payroll->fresh()->status);
        $this->assertTrue($record->fresh()->is_finalized);
        $this->put("http://paycorp.localhost:8000/attendance/{$record->id}", [...$payload, 'break_minutes' => 0])->assertSessionHas('error');
        $this->assertSame(10, $record->fresh()->break_minutes);
    }

    public function test_pending_employee_break_request_blocks_approval_and_approved_change_invalidates_draft(): void
    {
        $this->post('http://paycorp.localhost:8000/login', ['email' => 'admin@paycorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        foreach (['2026-08-10', '2026-08-11', '2026-08-12'] as $date) {
            Attendance::create(['employee_id' => $this->employee->id, 'date' => $date, 'status' => 'absent']);
        }
        $record = Attendance::whereDate('date', '2026-08-31')->firstOrFail();
        $this->put("http://paycorp.localhost:8000/attendance/{$record->id}", ['clock_in' => '09:00', 'clock_out' => '18:00', 'status' => 'present', 'break_minutes' => 60])->assertSessionHas('success');
        $this->post('http://paycorp.localhost:8000/payroll/generate', ['month' => 8, 'year' => 2026])->assertSessionHas('success');
        $payroll = Payroll::firstOrFail();
        $approve = "http://paycorp.localhost:8000/payroll/{$payroll->id}/approve";
        $this->post("http://paycorp.localhost:8000/attendance/{$record->id}/break-requests", ['requested_break_minutes' => 20, 'reason' => 'Only twenty minutes of break.'])->assertSessionHas('success');
        $request = AttendanceBreakRequest::firstOrFail();
        $this->post($approve)->assertSessionHas('error');
        $this->assertStringContainsString('pending break time correction requests', (string) session('error'));
        $this->assertSame('draft', $payroll->fresh()->status);
        $this->post("http://paycorp.localhost:8000/attendance/break-requests/{$request->id}/review", ['decision' => 'approved'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(520, $record->fresh()->worked_minutes);
        $this->post($approve)->assertSessionHas('error');
        $this->assertStringContainsString('inputs changed', (string) session('error'));
        $this->post('http://paycorp.localhost:8000/payroll/generate', ['month' => 8, 'year' => 2026])->assertSessionHas('success');
        $this->post($approve)->assertSessionHas('success');
        $this->assertTrue($record->fresh()->is_finalized);
    }

    /**
     * Test payroll dashboard renders properly.
     */
    public function test_can_view_payroll_dashboard(): void
    {
        $this->post('http://paycorp.localhost:8000/login', [
            'email' => 'admin@paycorp.test',
            'password' => 'Password@123',
        ]);

        $response = $this->get('http://paycorp.localhost:8000/payroll');
        $response->assertStatus(200);
        $response->assertSee('Monthly Payroll Batches');
        $response->assertSee('Run Monthly Payroll');
    }

    /**
     * Test configuring employee salary structure.
     */
    public function test_can_update_employee_salary_structure(): void
    {
        $this->post('http://paycorp.localhost:8000/login', [
            'email' => 'admin@paycorp.test',
            'password' => 'Password@123',
        ]);

        $response = $this->put("http://paycorp.localhost:8000/salary-structures/{$this->employee->id}", [
            'effective_from' => '2026-01-01', 'reason' => 'Initial reviewed salary',
            'basic_salary' => 8000.00,
            'housing_allowance' => 2000.00,
            'transport_allowance' => 1000.00,
            'medical_allowance' => 500.00,
            'tax_deduction' => 300.00,
            'provident_fund_pension' => 200.00,
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');

        $this->tenantService->switchToTenant($this->tenant);
        $structure = SalaryStructure::where('employee_id', $this->employee->id)->first();
        $this->assertNotNull($structure);
        $this->assertEquals(8000.00, (float) $structure->basic_salary);
        $this->assertEquals(3500.00, $structure->total_allowances);
        $this->assertEquals(11500.00, $structure->gross_salary);
        $this->assertEquals(500.00, $structure->total_deductions);
        $this->assertEquals(11000.00, (float) $structure->net_salary);
    }

    /**
     * Test batch payroll calculation factors in attendance absences and generates salary slips.
     */
    public function test_can_generate_batch_payroll_with_attendance_deductions(): void
    {
        $this->post('http://paycorp.localhost:8000/login', [
            'email' => 'admin@paycorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);

        // Setup structure: Basic 6000 -> Daily rate = 200 AED/day
        SalaryStructure::updateOrCreate(
            ['employee_id' => $this->employee->id],
            [
                'basic_salary' => 6000.00,
                'housing_allowance' => 1000.00,
                'transport_allowance' => 0.00,
                'medical_allowance' => 0.00,
                'other_allowances' => 0.00,
                'tax_deduction' => 0.00,
                'provident_fund_pension' => 0.00,
                'other_deductions' => 0.00,
                'net_salary' => 7000.00,
            ]
        );

        // Log 2 unexcused absent days and 1 half-day in August 2026
        // 2 absents * 200 = 400 AED; 1 half-day * 100 = 100 AED => Total attendance cut = 500 AED
        Attendance::create([
            'employee_id' => $this->employee->id,
            'date' => '2026-08-10',
            'status' => 'absent',
        ]);
        Attendance::create([
            'employee_id' => $this->employee->id,
            'date' => '2026-08-11',
            'status' => 'absent',
        ]);
        Attendance::create([
            'employee_id' => $this->employee->id,
            'date' => '2026-08-12',
            'status' => 'half_day',
        ]);

        // Run payroll for August 2026 (Month 8, Year 2026)
        $response = $this->post('http://paycorp.localhost:8000/payroll/generate', [
            'month' => 8,
            'year' => 2026,
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');

        $this->tenantService->switchToTenant($this->tenant);
        $payroll = Payroll::where('month', 8)->where('year', 2026)->first();
        $this->assertNotNull($payroll);
        $this->assertEquals('draft', $payroll->status);
        $this->assertEquals(1, $payroll->total_employees);

        $slip = SalarySlip::where('payroll_id', $payroll->id)->where('employee_id', $this->employee->id)->first();
        $this->assertNotNull($slip);
        $this->assertEquals(6000.00, (float) $slip->basic_salary);
        $this->assertEquals(1000.00, (float) $slip->total_allowances);
        $this->assertEquals(500.00, (float) $slip->total_deductions); // 500 AED cut
        $this->assertEquals(6500.00, (float) $slip->net_salary); // 7000 - 500 = 6500

        // Test Approval
        $approveResponse = $this->post("http://paycorp.localhost:8000/payroll/{$payroll->id}/approve");
        $approveResponse->assertStatus(302);
        $payroll->refresh();
        $this->assertEquals('approved', $payroll->status);

        // Test Mark as Paid
        $paidResponse = $this->post("http://paycorp.localhost:8000/payroll/{$payroll->id}/mark-paid");
        $paidResponse->assertStatus(302);
        $payroll->refresh();
        $slip->refresh();
        $this->assertEquals('paid', $payroll->status);
        $this->assertEquals('paid', $slip->payment_status);
        $this->assertNotNull($slip->payment_date);
    }

    /**
     * Test printable salary slip view renders properly.
     */
    public function test_can_view_printable_salary_slip(): void
    {
        $this->post('http://paycorp.localhost:8000/login', [
            'email' => 'admin@paycorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);

        $payroll = Payroll::create([
            'month' => 7,
            'year' => 2026,
            'total_employees' => 1,
            'total_gross' => 7000.00,
            'total_deductions' => 0.00,
            'total_net' => 7000.00,
            'status' => 'paid',
        ]);

        $slip = SalarySlip::create([
            'payroll_id' => $payroll->id,
            'employee_id' => $this->employee->id,
            'basic_salary' => 6000.00,
            'total_allowances' => 1000.00,
            'total_deductions' => 0.00,
            'net_salary' => 7000.00,
            'earnings_breakdown' => ['housing_allowance' => 1000.00],
            'payment_status' => 'paid',
            'payment_date' => now()->toDateString(),
        ]);

        $response = $this->get("http://paycorp.localhost:8000/payroll/slips/{$slip->id}/print");
        $response->assertStatus(200);
        $response->assertSee('OFFICIAL SALARY SLIP');
        $response->assertSee('July 2026');
        $response->assertSee('7,000.00');
    }

    /**
     * Test generating payroll for a month where a previous draft was soft-deleted.
     */
    public function test_can_regenerate_payroll_after_soft_deleting_draft_batch(): void
    {
        $this->post('http://paycorp.localhost:8000/login', [
            'email' => 'admin@paycorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);

        // Generate payroll for June 2026
        $this->post('http://paycorp.localhost:8000/payroll/generate', [
            'month' => 6,
            'year' => 2026,
        ]);

        $this->tenantService->switchToTenant($this->tenant);
        $payroll = Payroll::where('month', 6)->where('year', 2026)->first();
        $this->assertNotNull($payroll);

        // Soft delete the draft batch
        $deleteResponse = $this->delete("http://paycorp.localhost:8000/payroll/{$payroll->id}");
        $deleteResponse->assertStatus(302);

        $this->tenantService->switchToTenant($this->tenant);
        $this->assertNull(Payroll::where('month', 6)->where('year', 2026)->first());
        $this->assertNotNull(Payroll::withTrashed()->where('month', 6)->where('year', 2026)->first());

        // Re-generate payroll for June 2026 (must restore and not throw duplicate entry exception)
        $regenResponse = $this->post('http://paycorp.localhost:8000/payroll/generate', [
            'month' => 6,
            'year' => 2026,
        ]);
        $regenResponse->assertStatus(302);
        $regenResponse->assertSessionHas('success');

        $this->tenantService->switchToTenant($this->tenant);
        $restored = Payroll::where('month', 6)->where('year', 2026)->first();
        $this->assertNotNull($restored);
        $this->assertEquals('draft', $restored->status);
    }
}
