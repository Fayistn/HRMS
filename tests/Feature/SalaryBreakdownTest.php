<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveType;
use App\Models\Tenant\PayrollAdjustment;
use App\Models\Tenant\Role;
use App\Models\Tenant\SalarySlip;
use App\Models\Tenant\User;
use App\Services\Tenant\LeaveService;
use App\Services\Tenant\PayrollService;
use App\Services\Tenant\SalaryBreakdownService;
use App\Services\Tenant\SalaryHistoryService;
use App\Services\TenantService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SalaryBreakdownTest extends TestCase
{
    protected Tenant $tenant;

    protected Employee $employee;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::create(['company_name' => 'Calculation Corp', 'slug' => 'salarycalc', 'database_name' => 'hrms_tenant_salarycalc', 'contact_email' => 'admin@salarycalc.test', 'country' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'active']);
        Subscription::create(['tenant_id' => $this->tenant->id, 'plan_id' => 1, 'status' => 'active', 'starts_at' => now(), 'expires_at' => now()->addMonth()]);
        resolve(TenantService::class)->provisionTenant($this->tenant);
        $this->post('http://salarycalc.localhost:8000/login', ['email' => 'admin@salarycalc.test', 'password' => 'Password@123'])->assertSessionHasNoErrors();
        resolve(TenantService::class)->switchToTenant($this->tenant);
        $this->employee = Employee::firstOrFail();
        $this->admin = User::where('employee_id', $this->employee->id)->firstOrFail();
        $this->employee->update(['joining_date' => '2026-01-01', 'basic_salary' => '31000.00', 'payroll_enabled' => true]);
        CompanySetting::findOrFail(1)->update(['reviewed_at' => now(), 'reviewed_by' => $this->admin->id, 'holidays' => ['2026-08-15'], 'payroll_policy' => ['unpaid_basis' => 'basic', 'unpaid_divisor' => 'calendar']]);
        resolve(SalaryHistoryService::class)->save($this->employee, ['basic_salary' => '31000.00', 'housing_allowance' => '3100.00', 'tax_deduction' => '310.00', 'provident_fund_pension' => '60.00', 'other_deductions' => '40.00', 'effective_from' => '2026-08-01', 'reason' => 'Initial package']);
        foreach (CarbonPeriod::create('2026-08-01', '2026-08-31') as $day) {
            Attendance::create(['employee_id' => $this->employee->id, 'date' => $day->toDateString(), 'status' => 'present', 'clock_in' => '09:00', 'clock_out' => '18:00', 'worked_minutes' => 480, 'break_minutes' => 60, 'overtime_minutes' => 0]);
        }
    }

    protected function tearDown(): void
    {
        resolve(TenantService::class)->deleteTestingTenantDatabase($this->tenant);
        parent::tearDown();
    }

    protected function prepareSlip(): SalarySlip
    {
        $payroll = resolve(PayrollService::class)->generateMonthlyPayroll(8, 2026, $this->employee);

        return $payroll->salarySlips()->firstOrFail()->load('payroll');
    }

    protected function explanation(SalarySlip $slip): array
    {
        return resolve(SalaryBreakdownService::class)->explain($slip);
    }

    protected function page(SalarySlip $slip): TestResponse
    {
        return $this->get('http://salarycalc.localhost:8000/payroll/slips/'.$slip->id.'/breakdown');
    }

    public static function deductionPolicies(): array
    {
        return [
            'basic calendar' => ['basic', 'calendar', '3500.00', '30490.00'],
            'gross calendar' => ['gross', 'calendar', '3850.00', '30140.00'],
            'basic fixed 30' => ['basic', 'fixed_30', '3616.67', '30373.33'],
            'gross fixed 30' => ['gross', 'fixed_30', '3978.33', '30011.67'],
        ];
    }

    #[DataProvider('deductionPolicies')]
    public function test_saved_attendance_calculation_reconciles_for_each_policy(string $basis, string $divisor, string $deduction, string $net): void
    {
        CompanySetting::findOrFail(1)->update(['payroll_policy' => ['unpaid_basis' => $basis, 'unpaid_divisor' => $divisor]]);
        Attendance::where(fn ($query) => $query->whereDate('date', '2026-08-10')->orWhereDate('date', '2026-08-11')->orWhereDate('date', '2026-08-14'))->update(['status' => 'absent', 'clock_in' => null, 'clock_out' => null, 'worked_minutes' => null, 'break_minutes' => null, 'overtime_minutes' => null]);
        Attendance::whereDate('date', '2026-08-12')->update(['status' => 'half_day']);
        Attendance::whereDate('date', '2026-08-15')->update(['status' => 'holiday']);
        Attendance::whereDate('date', '2026-08-17')->update(['status' => 'late']);
        Attendance::whereDate('date', '2026-08-13')->delete();
        foreach ([['2026-08-13', true], ['2026-08-14', false]] as [$date, $paid]) {
            $leave = resolve(LeaveService::class)->applyLeave($this->employee, ['leave_type_id' => LeaveType::where('is_paid', $paid)->firstOrFail()->id, 'start_date' => $date, 'end_date' => $date, 'reason' => 'Test leave']);
            resolve(LeaveService::class)->approveLeave($leave, $this->employee);
        }
        $slip = $this->prepareSlip();
        PayrollAdjustment::create(['payroll_id' => $slip->payroll_id, 'employee_id' => $this->employee->id, 'kind' => 'earning', 'amount' => '500.00', 'reason' => '<script>alert(1)</script>', 'created_by' => $this->admin->id]);
        PayrollAdjustment::create(['payroll_id' => $slip->payroll_id, 'employee_id' => $this->employee->id, 'kind' => 'deduction', 'amount' => '200.00', 'reason' => 'Advance recovery', 'created_by' => $this->admin->id]);
        $slip = $this->prepareSlip();
        $data = $this->explanation($slip);
        $this->assertSame($deduction, $data['attendance_deduction']);
        $this->assertSame($net, $data['net']);
        $this->assertSame('34600.00', $data['gross']);
        $this->assertSame('610.00', $data['other_deductions']);
        $this->assertSame(3, $data['full_unpaid_days']);
        $this->assertSame(1, $data['half_unpaid_days']);
        $this->assertSame(3.5, $data['unpaid_days']);
        $this->assertCount(31, $data['days']);
        $this->assertSame([], $data['warnings']);
        $days = collect($data['days'])->keyBy('date');
        $this->assertSame('1 unpaid day', $days['2026-08-14']['effect']);
        $this->assertStringContainsString('Approved unpaid leave', $days['2026-08-14']['attendance']);
        $this->assertSame('No attendance deduction', $days['2026-08-13']['effect']);
        $this->assertSame('Company holiday', $days['2026-08-15']['day_type']);
        $this->assertSame('Non-working day', $days['2026-08-16']['day_type']);
        $this->assertSame('No attendance deduction', $days['2026-08-17']['effect']);
        $page = $this->page($slip)->assertOk()->assertSee('Salary calculation breakdown')->assertSee('One-time adjustments included above')->assertDontSee('<script>alert(1)</script>', false);
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(31, $xpath->query('//table[@id="salaryAttendanceTable"]/tbody/tr')->length);
        $this->assertSame('false', $xpath->evaluate('string(//button[@aria-controls="salaryAttendanceDetails"]/@aria-expanded)'));
        $this->get('http://salarycalc.localhost:8000/payroll/'.$slip->payroll_id)->assertOk()->assertSee('View calculation');
    }

    public function test_saved_history_survives_live_changes_and_read_does_not_write(): void
    {
        Attendance::whereDate('date', '2026-08-10')->update(['status' => 'absent']);
        $slip = $this->prepareSlip();
        $before = $this->explanation($slip);
        $this->employee->update(['first_name' => 'Changed live name', 'basic_salary' => '99000.00']);
        Attendance::query()->update(['status' => 'half_day', 'worked_minutes' => 1, 'break_minutes' => 1]);
        CompanySetting::findOrFail(1)->update(['holidays' => [], 'payroll_policy' => ['unpaid_basis' => 'gross', 'unpaid_divisor' => 'fixed_30']]);
        $savedSlip = $slip->getRawOriginal();
        $savedPayroll = $slip->payroll->getRawOriginal();
        $attendance = Attendance::all()->map->getRawOriginal()->all();
        $audits = AuditLog::count();
        $this->assertSame($before, $this->explanation($slip->fresh()->load('payroll')));
        $this->page($slip)->assertOk()->assertDontSee('Changed live name');
        $this->assertSame($savedSlip, $slip->refresh()->getRawOriginal());
        $this->assertSame($savedPayroll, $slip->payroll->getRawOriginal());
        $this->assertSame($attendance, Attendance::all()->map->getRawOriginal()->all());
        $this->assertSame($audits, AuditLog::count());
    }

    public function test_mid_month_salary_changes_are_explained_at_their_saved_rates(): void
    {
        resolve(SalaryHistoryService::class)->save($this->employee, ['basic_salary' => '62000.00', 'effective_from' => '2026-08-16', 'reason' => 'Promotion']);
        Attendance::where(fn ($query) => $query->whereDate('date', '2026-08-10')->orWhereDate('date', '2026-08-20'))->update(['status' => 'absent']);
        $slip = $this->prepareSlip();
        $data = $this->explanation($slip);
        $this->assertSame('3000.00', $data['attendance_deduction']);
        $this->assertSame('45301.62', $data['net']);
        $this->assertCount(2, $data['rate_groups']);
        $this->assertSame([1, 1], array_column($data['rate_groups'], 'unpaid_days'));
        $this->assertSame([], $data['warnings']);
        $this->page($slip)->assertOk()->assertSee('31000.00 × 15 days + 62000.00 × 16 days');
    }

    public function test_partial_month_and_missing_days_do_not_invent_absence(): void
    {
        $this->employee->update(['joining_date' => '2026-08-10', 'leaving_date' => '2026-08-20']);
        Attendance::whereDate('date', '2026-08-11')->delete();
        $slip = $this->prepareSlip();
        $data = $this->explanation($slip);
        $this->assertSame(11, $data['included_days']);
        $this->assertSame('11000.00', $slip->basic_salary);
        $this->assertSame('11954.52', $data['net']);
        $this->assertSame('0.00', $data['attendance_deduction']);
        $this->assertSame(1, $data['missing_days']);
        $days = collect($data['days'])->keyBy('date');
        $this->assertSame('Missing attendance — requires review', $days['2026-08-11']['effect']);
        foreach (['2026-08-09', '2026-08-21'] as $date) {
            $this->assertSame('Not included in the saved calculation', $days[$date]['effect']);
        }
        $this->page($slip)->assertOk()->assertSee('They have not been assumed absent');
    }

    public function test_legacy_slip_and_inconsistent_snapshot_show_saved_amounts(): void
    {
        $slip = $this->prepareSlip();
        $snapshot = $slip->calculation_snapshot;
        $snapshot['daily_inputs'][0]['components']['basic_salary'] = '100.00';
        $slip->update(['calculation_snapshot' => $snapshot]);
        $data = $this->explanation($slip);
        $this->assertNotEmpty($data['warnings']);
        $this->assertSame('33690.00', $data['net']);
        $slip->update(['calculation_snapshot' => null, 'earnings_breakdown' => null, 'deductions_breakdown' => null]);
        $data = $this->explanation($slip);
        $this->assertFalse($data['has_details']);
        $this->assertNull($data['attendance_deduction']);
        $this->page($slip)->assertOk()->assertSee('unavailable for this older payslip')->assertSee('INR 33,690.00')->assertDontSee('salaryAttendanceTable');
    }

    public function test_employee_ownership_publication_and_archived_parent_apply_to_breakdown_and_print(): void
    {
        $slip = $this->prepareSlip();
        $employeeRole = Role::where('name', 'Employee')->firstOrFail();
        $user = $this->admin;
        $user->update(['role_id' => $employeeRole->id]);
        $user->unsetRelation('role');
        $this->actingAs($user, 'web');
        $this->page($slip)->assertForbidden();
        $slip->payroll->update(['status' => 'approved']);
        $this->page($slip)->assertOk();
        $this->get('http://salarycalc.localhost:8000/payroll/my-slips')->assertOk()->assertSee('View calculation')->assertSee('Net payable')->assertDontSee('Net Amount Paid');
        $other = Employee::create(['employee_code' => 'OTHER', 'first_name' => 'Other employee', 'email' => 'other@salarycalc.test', 'joining_date' => '2026-01-01', 'employment_type' => 'full_time', 'employment_status' => 'active']);
        $otherSlip = $slip->replicate();
        $otherSlip->employee_id = $other->id;
        $otherSlip->save();
        $this->page($otherSlip)->assertForbidden();
        $this->get('http://salarycalc.localhost:8000/payroll/slips/'.$otherSlip->id.'/print')->assertForbidden();
        $slip->payroll->update(['status' => 'paid']);
        $this->page($slip)->assertOk();
        $slip->payroll->delete();
        $this->page($slip)->assertNotFound();
        $this->get('http://salarycalc.localhost:8000/payroll/slips/'.$slip->id.'/print')->assertNotFound();
    }

    public static function calendarMonths(): array
    {
        return [[2026, 2, 28, '1107.14'], [2028, 2, 29, '1068.97'], [2026, 4, 30, '1033.33'], [2026, 7, 31, '1000.00']];
    }

    #[DataProvider('calendarMonths')]
    public function test_actual_calendar_divisor_and_all_dates_including_leap_year(int $year, int $month, int $days, string $expected): void
    {
        $start = Carbon::create($year, $month, 1);
        foreach (CarbonPeriod::create($start, $start->copy()->endOfMonth()) as $date) {
            Attendance::create(['employee_id' => $this->employee->id, 'date' => $date->toDateString(), 'status' => $date->day === 10 ? 'absent' : 'present']);
        }
        $payroll = resolve(PayrollService::class)->generateMonthlyPayroll($month, $year, $this->employee);
        $slip = $payroll->salarySlips()->firstOrFail()->load('payroll');
        $data = $this->explanation($slip);
        $this->assertSame($days, $data['divisor']);
        $this->assertSame($expected, $data['attendance_deduction']);
        $this->assertCount($days, $data['days']);
        $this->assertSame([], $data['warnings']);
        $this->page($slip)->assertOk();
    }

    public function test_rounding_occurs_after_combining_unpaid_days_at_different_salary_rates(): void
    {
        resolve(SalaryHistoryService::class)->save($this->employee, ['basic_salary' => '1.00', 'effective_from' => '2026-08-02', 'reason' => 'Rounding fixture']);
        resolve(SalaryHistoryService::class)->save($this->employee, ['basic_salary' => '1.01', 'effective_from' => '2026-08-11', 'reason' => 'Rounding fixture']);
        Attendance::where(fn ($query) => $query->whereDate('date', '2026-08-10')->orWhereDate('date', '2026-08-11'))->update(['status' => 'half_day']);
        $slip = $this->prepareSlip();
        $data = $this->explanation($slip);
        $this->assertSame('0.03', $data['attendance_deduction']);
        $this->assertCount(3, $data['rate_groups']);
        $this->assertSame([], $data['warnings']);
        $this->page($slip)->assertOk()->assertSee('INR 0.03');
    }

    public function test_zero_pending_and_overtime_times_are_informational_not_additional_pay(): void
    {
        Attendance::whereDate('date', '2026-08-10')->update(['status' => 'half_day', 'clock_in' => '11:30', 'clock_out' => '12:00', 'worked_minutes' => 0, 'break_minutes' => 30, 'overtime_minutes' => 0]);
        Attendance::whereDate('date', '2026-08-11')->update(['clock_out' => null, 'worked_minutes' => 0, 'break_minutes' => 0, 'overtime_minutes' => 0]);
        Attendance::whereDate('date', '2026-08-12')->update(['clock_out' => '20:00', 'worked_minutes' => 600, 'overtime_minutes' => 120]);
        $slip = $this->prepareSlip();
        $data = $this->explanation($slip);
        $days = collect($data['days'])->keyBy('date');
        $this->assertSame('0m', $days['2026-08-10']['working']);
        $this->assertSame('Half an unpaid day', $days['2026-08-10']['effect']);
        $this->assertSame('—', $days['2026-08-11']['working']);
        $this->assertSame('—', $days['2026-08-11']['break']);
        $this->assertTrue($days['2026-08-11']['review']);
        $this->assertSame('2h', $days['2026-08-12']['overtime']);
        $this->assertSame('34100.00', $data['gross']);
        $this->assertSame('500.00', $data['attendance_deduction']);
        $this->page($slip)->assertOk();
    }

    public function test_partial_older_snapshot_and_legacy_day_counts_are_not_money_lines(): void
    {
        $slip = $this->prepareSlip();
        $snapshot = $slip->calculation_snapshot;
        unset($snapshot['daily_inputs'][0]['components']);
        $slip->update(['calculation_snapshot' => $snapshot, 'deductions_breakdown' => ['absent_deduction' => '300.00', 'half_day_deduction' => '110.00', 'absent_days' => 2, 'half_days' => 1]]);
        $data = $this->explanation($slip);
        $this->assertFalse($data['has_details']);
        $this->assertSame('410.00', $data['attendance_deduction']);
        $this->assertCount(2, $data['deduction_lines']);
        $this->page($slip)->assertOk()->assertSee('unavailable for this older payslip');
    }

    public function test_wrong_tenant_session_cannot_read_calculation(): void
    {
        $slip = $this->prepareSlip();
        $this->withSession(['authenticated_tenant_id' => 999999]);
        $this->page($slip)->assertForbidden();
    }

    public function test_unpaid_attendance_on_a_holiday_is_flagged_without_changing_the_saved_deduction(): void
    {
        Attendance::whereDate('date', '2026-08-15')->update(['status' => 'half_day']);
        $slip = $this->prepareSlip();
        // Simulate an already-published pre-OT slip: its saved non-working-day loss must remain authoritative.
        $snapshot = $slip->calculation_snapshot;
        foreach ($snapshot['daily_inputs'] as &$input) {
            if ($input['date'] === '2026-08-15') {
                $input['unpaid_half_days'] = 1;
            }
        }
        unset($input);
        $deductions = $slip->deductions_breakdown;
        $deductions['total_unpaid_deduction'] = '500.00';
        $policy = $slip->payroll->policy_snapshot;
        unset($policy['attendance_deductions'], $policy['overtime']);
        $slip->payroll->update(['policy_snapshot' => $policy]);
        $slip->update(['calculation_snapshot' => $snapshot, 'deductions_breakdown' => $deductions, 'total_deductions' => '910.00', 'net_salary' => '33190.00']);
        $slip->refresh()->load('payroll');
        $before = $slip->getRawOriginal();
        $data = $this->explanation($slip);
        $day = collect($data['days'])->keyBy('date')['2026-08-15'];
        $this->assertSame('Company holiday', $day['day_type']);
        $this->assertSame('Half an unpaid day', $day['effect']);
        $this->assertTrue($day['review']);
        $this->assertSame('500.00', $data['attendance_deduction']);
        $this->page($slip)->assertOk()->assertSee('Unpaid attendance was counted on a non-working day')->assertSee('Requires review');
        $this->assertSame($before, $slip->refresh()->getRawOriginal());
    }
}
