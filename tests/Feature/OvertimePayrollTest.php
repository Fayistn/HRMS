<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceBreakRequest;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveRequest;
use App\Models\Tenant\LeaveType;
use App\Models\Tenant\PayrollAdjustment;
use App\Models\Tenant\Role;
use App\Models\Tenant\SalaryRevision;
use App\Models\Tenant\SalarySlip;
use App\Models\Tenant\User;
use App\Models\Tenant\WorkSchedule;
use App\Services\Tenant\AttendanceService;
use App\Services\Tenant\CompanyCalendar;
use App\Services\Tenant\OvertimeService;
use App\Services\Tenant\PayrollService;
use App\Services\Tenant\SalaryBreakdownService;
use App\Services\Tenant\SalaryHistoryService;
use App\Services\TenantService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OvertimePayrollTest extends TestCase
{
    protected Tenant $tenant;

    protected Employee $employee;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::create(['company_name' => 'OT Corp', 'slug' => 'otcorp', 'database_name' => 'hrms_tenant_otcorp', 'contact_email' => 'admin@otcorp.test', 'country' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'active']);
        Subscription::create(['tenant_id' => $this->tenant->id, 'plan_id' => 1, 'status' => 'active', 'starts_at' => now(), 'expires_at' => now()->addMonth()]);
        resolve(TenantService::class)->provisionTenant($this->tenant);
        $this->post('http://otcorp.localhost:8000/login', ['email' => 'admin@otcorp.test', 'password' => 'Password@123'])->assertSessionHasNoErrors();
        resolve(TenantService::class)->switchToTenant($this->tenant);
        $this->employee = Employee::firstOrFail();
        $this->admin = User::where('employee_id', $this->employee->id)->firstOrFail();
        $this->employee->update(['joining_date' => '2026-01-01', 'basic_salary' => '18000.00', 'payroll_enabled' => true]);
        CompanySetting::findOrFail(1)->update(['reviewed_at' => now(), 'holidays' => ['2026-08-15'], 'payroll_policy' => ['unpaid_basis' => 'basic', 'unpaid_divisor' => 'fixed_30']]);
        $this->rate('2026-08-01', '150.00');
        $settings = CompanySetting::findOrFail(1);
        foreach (CarbonPeriod::create('2026-08-01', '2026-08-31') as $day) {
            $working = resolve(CompanyCalendar::class)->isWorkingDay($this->employee->id, $day->toDateString(), $settings);
            Attendance::create(['employee_id' => $this->employee->id, 'date' => $day->toDateString(), 'status' => $working ? 'present' : 'holiday',
                'clock_in' => $working ? '09:00:00' : null, 'clock_out' => $working ? '18:00:00' : null,
                'worked_minutes' => $working ? 480 : null, 'break_minutes' => $working ? 60 : null, 'overtime_minutes' => $working ? 0 : null]);
        }
    }

    protected function tearDown(): void
    {
        resolve(TenantService::class)->deleteTestingTenantDatabase($this->tenant);
        parent::tearDown();
    }

    private function rate(string $date, string $rate, bool $enabled = true): void
    {
        resolve(SalaryHistoryService::class)->save($this->employee, ['basic_salary' => '18000.00', 'housing_allowance' => '3000.00',
            'effective_from' => $date, 'reason' => 'Reviewed OT rate', 'overtime_enabled' => $enabled, 'overtime_hourly_rate' => $rate]);
    }

    private function work(string $date = '2026-08-10', string $out = '19:30', string $status = 'present', int $break = 60): Attendance
    {
        $record = Attendance::whereDate('date', $date)->firstOrFail();
        resolve(AttendanceService::class)->updateAttendance($record, ['status' => $status, 'clock_in' => '09:00', 'clock_out' => $out, 'break_minutes' => $break,
            'override_confirmed' => true, 'override_reason' => 'Reviewed company-approved work']);

        return $record->fresh();
    }

    private function entry(Attendance $record, ?int $minutes = null, ?string $reason = null): array
    {
        $ot = resolve(OvertimeService::class)->preview($record->fresh());

        return ['attendance_id' => $record->id, 'minutes' => $minutes ?? $ot['eligible_minutes'], 'reason' => $reason,
            'context_token' => hash('sha256', json_encode($ot['context'], JSON_THROW_ON_ERROR))];
    }

    private function confirm(Attendance $record, ?int $minutes = null, ?string $reason = null): void
    {
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id.'/overtime', $this->entry($record, $minutes, $reason))->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    private function slip(): SalarySlip
    {
        return resolve(PayrollService::class)->generateMonthlyPayroll(8, 2026, $this->employee)->salarySlips()->firstOrFail()->load('payroll');
    }

    public function test_ninety_minutes_pay_and_two_step_deduction_reconcile_with_print_and_ess(): void
    {
        $record = $this->work();
        $this->assertSame(90, $record->overtime_minutes);
        $this->confirm($record);
        foreach (['2026-08-11', '2026-08-12', '2026-08-13'] as $date) {
            Attendance::whereDate('date', $date)->update(['status' => 'absent', 'clock_in' => null, 'clock_out' => null, 'worked_minutes' => null, 'break_minutes' => null]);
        }
        $slip = $this->slip();
        $this->assertSame([], $slip->payroll->review_issues);
        $this->assertSame('225.00', $slip->earnings_breakdown['overtime_pay']);
        $this->assertSame('1800.00', $slip->deductions_breakdown['total_unpaid_deduction']);
        $this->assertSame('19425.00', $slip->net_salary);
        $data = resolve(SalaryBreakdownService::class)->explain($slip);
        $this->assertSame(90, $data['ot_minutes']);
        $this->assertSame('600.00', $data['rate_groups'][0]['daily_rate']);
        $this->assertSame([], $data['warnings']);
        $breakdownPage = $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/breakdown')->assertOk()->assertSee('600.00')->assertSee('per day')->assertSee('90 minutes')->assertSee('INR 225.00');
        // Optional rendered fixtures for desktop/mobile verification without altering a real company.
        $previewDir = getenv('HRMS_OT_PREVIEW_DIR');
        if ($previewDir && is_dir($previewDir)) {
            file_put_contents($previewDir.'/ot-salary-calculation-render.html', $breakdownPage->getContent());
            file_put_contents($previewDir.'/ot-confirmation-render.html', $this->get('http://otcorp.localhost:8000/attendance?date=2026-08-10')->assertOk()->getContent());
        }
        $this->get('http://otcorp.localhost:8000/payroll/'.$slip->payroll_id)->assertOk()->assertSee('Overtime confirmation')->assertSee('OT pay (included)');
        resolve(PayrollService::class)->approvePayroll($slip->payroll, $this->employee);
        $printPage = $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/print')->assertOk()->assertSee('Overtime pay')->assertSee('225.00');
        if ($previewDir && is_dir($previewDir)) {
            file_put_contents($previewDir.'/ot-payslip-print-render.html', $printPage->getContent());
        }
        $export = $this->get('http://otcorp.localhost:8000/payroll/'.$slip->payroll_id.'/export')->assertOk();
        $this->assertStringContainsString('Overtime pay (included in gross)', $export->streamedContent());
        $this->assertStringContainsString('225.00', $export->streamedContent());
    }

    public function test_pending_partial_and_zero_confirmation(): void
    {
        $record = $this->work();
        $slip = $this->slip();
        $this->assertNotEmpty($slip->payroll->review_issues);
        $this->assertSame('0.00', $slip->earnings_breakdown['overtime_pay']);
        $this->post('http://otcorp.localhost:8000/payroll/'.$slip->payroll_id.'/approve')->assertSessionHas('error');
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id.'/overtime', $this->entry($record, 60))->assertSessionHasErrors('overtime');
        $this->confirm($record, 60, 'Only one hour payable after HR review');
        $this->assertSame('150.00', $this->slip()->earnings_breakdown['overtime_pay']);
        $this->confirm($record, 0, 'Recorded extension corrected after HR review');
        $this->assertSame('0.00', $this->slip()->earnings_breakdown['overtime_pay']);
        $this->assertFalse(resolve(OvertimeService::class)->preview($record->fresh())['needs_review']);
        $this->assertSame(2, AuditLog::where('action', 'attendance.overtime_confirmed')->count());
    }

    public static function invalidMinutes(): array
    {
        return [[-1], [91], ['1.5']];
    }

    #[DataProvider('invalidMinutes')]
    public function test_invalid_confirmation_minutes_are_rejected(mixed $minutes): void
    {
        $record = $this->work();
        $entry = $this->entry($record);
        $entry['minutes'] = $minutes;
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id.'/overtime', $entry)->assertSessionHasErrors();
        $this->assertNull($record->fresh()->confirmed_overtime_minutes);
    }

    public function test_holiday_and_weekly_off_all_work_counts_once_without_half_day_deduction(): void
    {
        foreach (['2026-08-15', '2026-08-16'] as $date) {
            $record = $this->work($date, '12:00', 'half_day', 30);
            $this->assertSame(150, $record->overtime_minutes);
            $this->confirm($record);
        }
        Attendance::whereDate('date', '2026-08-09')->update(['status' => 'absent']);
        $slip = $this->slip();
        $this->assertSame('750.00', $slip->earnings_breakdown['overtime_pay']);
        $this->assertSame('0.00', $slip->deductions_breakdown['total_unpaid_deduction']);
        $this->assertSame('21750.00', $slip->net_salary);
        $this->assertSame([], $slip->payroll->review_issues);
    }

    public function test_rate_changes_and_fractional_rounding_use_aggregate_minutes(): void
    {
        $this->rate('2026-08-02', '0.01');
        $this->rate('2026-08-11', '0.02');
        $this->confirm($this->work('2026-08-10', '18:01'));
        $this->confirm($this->work('2026-08-11', '18:15'));
        $slip = $this->slip();
        // 1 paise * 1 minute + 2 paise * 15 minutes = 31/60 paise => 1 paise.
        $this->assertSame('0.01', $slip->earnings_breakdown['overtime_pay']);
        $data = resolve(SalaryBreakdownService::class)->explain($slip);
        $this->assertCount(2, $data['ot_groups']);
        $this->assertSame(16, $data['ot_minutes']);
        $this->assertSame([], $data['warnings']);
    }

    public function test_salary_and_ot_rate_changes_midmonth_do_not_prorate_ot_twice(): void
    {
        $this->confirm($this->work('2026-08-10'));
        resolve(SalaryHistoryService::class)->save($this->employee, ['basic_salary' => '36000.00', 'effective_from' => '2026-08-16', 'reason' => 'Promotion', 'overtime_enabled' => true, 'overtime_hourly_rate' => '200.00']);
        $this->confirm($this->work('2026-08-17'));
        $slip = $this->slip();
        $this->assertSame('525.00', $slip->earnings_breakdown['overtime_pay']);
        $this->assertSame('27290.32', $slip->basic_salary);
        $this->assertCount(2, resolve(SalaryBreakdownService::class)->explain($slip)['ot_groups']);
    }

    public function test_bulk_confirmation_is_atomic_and_stale_forms_are_rejected(): void
    {
        $first = $this->work('2026-08-10');
        $second = $this->work('2026-08-11');
        $entries = [$this->entry($first), $this->entry($second)];
        $second->update(['break_minutes' => 30, 'worked_minutes' => 600]);
        $this->post('http://otcorp.localhost:8000/attendance/overtime/confirm', ['entries' => $entries])->assertSessionHasErrors('overtime');
        $this->assertNull($first->fresh()->confirmed_overtime_minutes);
        $this->post('http://otcorp.localhost:8000/attendance/overtime/confirm', ['entries' => [$this->entry($first), $this->entry($second)]])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('525.00', $this->slip()->earnings_breakdown['overtime_pay']);
    }

    public function test_break_schedule_calendar_and_rate_changes_invalidate_reviews(): void
    {
        $record = $this->work();
        $this->confirm($record);
        WorkSchedule::where('is_default', true)->update(['shift_start' => '08:30']);
        $this->assertTrue(resolve(OvertimeService::class)->preview($record->fresh())['needs_review']);
        $this->confirm($record);
        WorkSchedule::where('is_default', true)->update(['overtime_after_minutes' => 600]);
        $this->assertSame(0, resolve(OvertimeService::class)->preview($record->fresh())['eligible_minutes']);
        $this->assertTrue(resolve(OvertimeService::class)->preview($record->fresh())['needs_review']);
        $this->confirm($record, 0);
        WorkSchedule::where('is_default', true)->update(['overtime_after_minutes' => 510]);
        $preview = resolve(OvertimeService::class)->preview($record->fresh());
        $this->assertSame(60, $preview['eligible_minutes']);
        $this->assertTrue($preview['needs_review']);
        $this->confirm($record);
        CompanySetting::findOrFail(1)->update(['holidays' => ['2026-08-10']]);
        $this->assertTrue(resolve(OvertimeService::class)->preview($record->fresh())['needs_review']);
        $this->assertSame(570, resolve(OvertimeService::class)->preview($record->fresh())['eligible_minutes']);
        $this->confirm($record);
        $this->rate('2026-08-02', '200.00');
        $this->assertTrue(resolve(OvertimeService::class)->preview($record->fresh())['needs_review']);
        $this->confirm($record);
        $this->work('2026-08-10', '19:30', 'present', 30);
        $this->assertNull($record->fresh()->confirmed_overtime_minutes);
        $this->assertTrue(resolve(OvertimeService::class)->preview($record->fresh())['needs_review']);
    }

    public function test_ot_confirmation_requires_recalculation_and_history_stays_read_only_and_locked(): void
    {
        $record = $this->work();
        $slip = $this->slip();
        $this->confirm($record);
        $this->post('http://otcorp.localhost:8000/payroll/'.$slip->payroll_id.'/approve')->assertSessionHas('error');
        $slip = $this->slip();
        resolve(PayrollService::class)->approvePayroll($slip->payroll, $this->employee);
        $before = resolve(SalaryBreakdownService::class)->explain($slip);
        $auditCount = AuditLog::count();
        $stored = $slip->getRawOriginal();
        SalaryRevision::where('employee_id', $this->employee->id)->update(['overtime_policy' => ['enabled' => true, 'hourly_rate' => '999.00']]);
        CompanySetting::findOrFail(1)->update(['holidays' => ['2026-08-10']]);
        WorkSchedule::where('is_default', true)->update(['overtime_after_minutes' => 600]);
        $this->assertSame($before, resolve(SalaryBreakdownService::class)->explain($slip->fresh()->load('payroll')));
        $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/breakdown')->assertOk()->assertSee('INR 225.00');
        $this->assertSame($auditCount, AuditLog::count());
        $this->assertSame($stored, $slip->refresh()->getRawOriginal());
        $this->assertTrue(resolve(OvertimeService::class)->preview($record->fresh())['review_valid']);
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id.'/overtime', $this->entry($record))->assertSessionHas('error');
        $slip->payroll->delete();
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id.'/overtime', $this->entry($record))->assertSessionHas('error');
        $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/breakdown')->assertNotFound();
    }

    public function test_disabled_ot_legacy_and_missing_schedule_are_safe(): void
    {
        $this->rate('2026-08-02', '0', false);
        $record = $this->work();
        $this->assertSame('0.00', $this->slip()->earnings_breakdown['overtime_pay']);
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id.'/overtime', $this->entry($record))->assertSessionHasErrors('overtime');
        $this->rate('2026-08-03', '150');
        WorkSchedule::query()->update(['is_active' => false]);
        $preview = resolve(OvertimeService::class)->preview($record->fresh());
        $this->assertStringContainsString('Assign a work schedule', $preview['error']);
        $this->assertSame(0, $preview['payable_minutes']);
        $this->assertNotEmpty($this->slip()->payroll->review_issues);
        $slip = $this->slip();
        $policy = $slip->payroll->policy_snapshot;
        unset($policy['overtime']);
        $slip->payroll->update(['policy_snapshot' => $policy]);
        $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/breakdown')->assertOk()->assertSee('OT calculation details unavailable');
    }

    public function test_joining_and_leaving_exclude_ot_outside_employment_and_adjustments_remain_separate(): void
    {
        $this->employee->update(['joining_date' => '2026-08-10', 'leaving_date' => '2026-08-20']);
        $inside = $this->work('2026-08-10');
        $this->confirm($inside);
        $outside = $this->work('2026-08-21');
        $this->put('http://otcorp.localhost:8000/attendance/'.$outside->id.'/overtime', $this->entry($outside))->assertSessionHasErrors('overtime');
        $slip = $this->slip();
        PayrollAdjustment::create(['payroll_id' => $slip->payroll_id, 'employee_id' => $this->employee->id, 'kind' => 'earning', 'amount' => '500.00', 'reason' => 'Bonus']);
        PayrollAdjustment::create(['payroll_id' => $slip->payroll_id, 'employee_id' => $this->employee->id, 'kind' => 'deduction', 'amount' => '200.00', 'reason' => 'Advance']);
        $slip = $this->slip();
        $this->assertSame('225.00', $slip->earnings_breakdown['overtime_pay']);
        $this->assertSame('500.00', $slip->earnings_breakdown['period_adjustment']);
        $this->assertSame('7976.62', $slip->net_salary);
        $this->assertSame(11, $slip->calculation_snapshot['eligible_calendar_days']);
    }

    public function test_conflicting_leave_absence_missing_punches_and_minutes_need_correction(): void
    {
        $record = $this->work();
        foreach ([['status' => 'absent'], ['clock_out' => null], ['clock_in' => null, 'status' => 'absent'], ['worked_minutes' => 1]] as $change) {
            $original = $record->getAttributes();
            $record->update($change);
            $this->put('http://otcorp.localhost:8000/attendance/'.$record->id.'/overtime', $this->entry($record))->assertSessionHasErrors('overtime');
            $record->setRawAttributes($original)->save();
            $record->refresh();
        }
        LeaveRequest::create(['employee_id' => $this->employee->id, 'leave_type_id' => LeaveType::firstOrFail()->id, 'start_date' => '2026-08-10', 'end_date' => '2026-08-10', 'total_days' => 1, 'reason' => 'Leave', 'status' => 'approved']);
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id.'/overtime', $this->entry($record))->assertSessionHasErrors('overtime');
    }

    public function test_employee_cannot_confirm_or_read_others_ot_and_draft_payslips(): void
    {
        $record = $this->work();
        $this->confirm($record);
        $slip = $this->slip();
        $other = Employee::create(['employee_code' => 'EMP-OTHER', 'first_name' => 'Other', 'last_name' => 'Person', 'email' => 'other@test.example', 'joining_date' => '2026-01-01', 'employment_status' => 'active', 'basic_salary' => 0]);
        $user = User::create(['name' => $other->full_name, 'email' => 'other@test.example', 'password' => bcrypt('Password@123'), 'employee_id' => $other->id, 'role_id' => Role::where('name', 'Employee')->firstOrFail()->id, 'is_active' => true]);
        $this->actingAs($user);
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id.'/overtime', $this->entry($record))->assertForbidden();
        $this->post('http://otcorp.localhost:8000/attendance/overtime/confirm', ['entries' => [$this->entry($record)]])->assertForbidden();
        $this->get('http://otcorp.localhost:8000/attendance?view=monthly&year=2026&month=8')->assertOk()->assertDontSee('150.00')->assertDontSee('Overtime confirmation');
        $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/breakdown')->assertForbidden();
        $this->actingAs($this->admin);
        $this->withSession(['authenticated_tenant_id' => 999999]);
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id.'/overtime', $this->entry($record))->assertForbidden();
    }

    public function test_salary_form_saves_ot_and_requires_positive_rate(): void
    {
        $url = 'http://otcorp.localhost:8000/salary-structures/'.$this->employee->id;
        $payload = ['basic_salary' => '18000.00', 'effective_from' => '2026-08-02', 'reason' => 'OT setup', 'overtime_enabled' => 1];
        foreach ([null, '0', '-1', '1.234'] as $rate) {
            $this->put($url, [...$payload, 'overtime_hourly_rate' => $rate])->assertSessionHasErrors('overtime_hourly_rate');
        }
        $this->put($url, [...$payload, 'overtime_hourly_rate' => '175.50'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(['enabled' => true, 'hourly_rate' => '175.50'], SalaryRevision::whereDate('effective_from', '2026-08-02')->firstOrFail()->overtime_policy);
        $this->get('http://otcorp.localhost:8000/employees/salary-benefits')->assertOk()->assertSee('OT rate per hour')->assertSee('175.50');
    }

    public static function lossPoliciesWithOt(): array
    {
        return [['basic', 'calendar', '1451.61', '20073.39'], ['gross', 'calendar', '1693.55', '19831.45'],
            ['basic', 'fixed_30', '1500.00', '20025.00'], ['gross', 'fixed_30', '1750.00', '19775.00']];
    }

    #[DataProvider('lossPoliciesWithOt')]
    public function test_ot_and_adjustments_are_excluded_from_all_attendance_deduction_bases(string $basis, string $divisor, string $deduction, string $net): void
    {
        CompanySetting::findOrFail(1)->update(['payroll_policy' => ['unpaid_basis' => $basis, 'unpaid_divisor' => $divisor]]);
        $this->confirm($this->work());
        foreach (['2026-08-11', '2026-08-14'] as $date) {
            Attendance::whereDate('date', $date)->update(['status' => 'absent', 'clock_in' => null, 'clock_out' => null, 'worked_minutes' => null, 'break_minutes' => null]);
        }
        $this->work('2026-08-12', '13:00', 'half_day', 0);
        Attendance::whereDate('date', '2026-08-13')->update(['status' => 'on_leave', 'clock_in' => null, 'clock_out' => null, 'worked_minutes' => null, 'break_minutes' => null]);
        foreach ([['2026-08-13', true], ['2026-08-14', false]] as [$date, $paid]) {
            LeaveRequest::create(['employee_id' => $this->employee->id, 'leave_type_id' => LeaveType::where('is_paid', $paid)->firstOrFail()->id,
                'start_date' => $date, 'end_date' => $date, 'total_days' => 1, 'reason' => 'Reviewed leave', 'status' => 'approved']);
        }
        $slip = $this->slip();
        PayrollAdjustment::create(['payroll_id' => $slip->payroll_id, 'employee_id' => $this->employee->id, 'kind' => 'earning', 'amount' => '500.00', 'reason' => 'Bonus']);
        PayrollAdjustment::create(['payroll_id' => $slip->payroll_id, 'employee_id' => $this->employee->id, 'kind' => 'deduction', 'amount' => '200.00', 'reason' => 'Advance']);
        $slip = $this->slip();
        $this->assertSame('225.00', $slip->earnings_breakdown['overtime_pay']);
        $this->assertSame($deduction, $slip->deductions_breakdown['total_unpaid_deduction']);
        $this->assertSame($net, $slip->net_salary);
        $this->assertSame([], $slip->payroll->review_issues);
        $data = resolve(SalaryBreakdownService::class)->explain($slip);
        $this->assertSame(2.5, $data['unpaid_days']);
        $this->assertSame([], $data['warnings']);
    }

    public function test_employee_reads_only_own_confirmed_ot_and_published_payslip(): void
    {
        $record = $this->work();
        $this->confirm($record);
        $slip = $this->slip();
        $employeeRole = Role::where('name', 'Employee')->firstOrFail();
        $user = $this->admin->replicate();
        $user->id = $this->admin->id;
        $user->role_id = $employeeRole->id;
        $user->unsetRelation('role');
        $this->actingAs($user);
        $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/breakdown')->assertForbidden();
        $this->get('http://otcorp.localhost:8000/attendance?view=monthly&year=2026&month=8')->assertOk()->assertSee('My overtime')->assertSee('Confirmed: 1h30m')->assertDontSee('<button type="submit" class="btn btn-primary ot-submit"', false);
        $this->actingAs($this->admin);
        resolve(PayrollService::class)->approvePayroll($slip->payroll, $this->employee);
        $this->actingAs($user);
        $this->get('http://otcorp.localhost:8000/payroll/my-slips')->assertOk()->assertSee('OT pay')->assertSee('225.00')->assertSee('Other earnings');
        $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/breakdown')->assertOk()->assertSee('INR 225.00');
        $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/print')->assertOk()->assertSee('Overtime pay');
    }

    public function test_approved_employee_break_correction_invalidates_ot_confirmation(): void
    {
        $record = $this->work();
        $this->confirm($record);
        $this->post('http://otcorp.localhost:8000/attendance/'.$record->id.'/break-requests', ['requested_break_minutes' => 30, 'reason' => 'Only thirty minutes of break'])->assertSessionHas('success');
        $request = AttendanceBreakRequest::firstOrFail();
        $this->post('http://otcorp.localhost:8000/attendance/break-requests/'.$request->id.'/review', ['decision' => 'approved'])->assertSessionHas('success');
        $this->assertNull($record->fresh()->confirmed_overtime_minutes);
        $this->assertSame(120, $record->fresh()->overtime_minutes);
        $this->assertNotEmpty($this->slip()->payroll->review_issues);
        $this->confirm($record);
        $this->assertSame('300.00', $this->slip()->earnings_breakdown['overtime_pay']);
    }

    public static function monthLengths(): array
    {
        return [[2026, 2, 28, '642.86', '20582.14'], [2024, 2, 29, '620.69', '20604.31'],
            [2026, 4, 30, '600.00', '20625.00'], [2026, 7, 31, '580.65', '20644.35']];
    }

    public function test_team_attendance_permission_does_not_expose_other_employees_ot_pay_rates(): void
    {
        $this->work();
        $worker = Employee::create(['employee_code' => 'EMP-TEAM', 'first_name' => 'Team', 'last_name' => 'Worker', 'email' => 'team@otcorp.test',
            'joining_date' => '2026-01-01', 'employment_status' => 'active', 'payroll_enabled' => true, 'reporting_manager_id' => $this->employee->id]);
        resolve(SalaryHistoryService::class)->save($worker, ['basic_salary' => '18000.00', 'effective_from' => '2026-08-01', 'reason' => 'Salary setup', 'overtime_enabled' => true, 'overtime_hourly_rate' => '200.00']);
        $record = Attendance::create(['employee_id' => $worker->id, 'date' => '2026-08-10', 'status' => 'present', 'clock_in' => '09:00', 'clock_out' => '19:30', 'worked_minutes' => 570, 'break_minutes' => 60]);
        $user = $this->admin->replicate();
        $user->id = $this->admin->id;
        $user->role_id = Role::where('name', 'Department Lead')->firstOrFail()->id;
        $user->unsetRelation('role');
        $this->actingAs($user);
        foreach (['?date=2026-08-10', '?view=monthly&year=2026&month=8'] as $selection) {
            $this->get('http://otcorp.localhost:8000/attendance'.$selection)->assertOk()->assertSee('Team Worker')->assertDontSee('INR 200.00')
                ->assertViewHas('overtimeRows', fn (array $rows) => count($rows) === 1 && $rows[0]['attendance_id'] !== $record->id && $rows[0]['hourly_rate'] === '150.00');
        }
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id.'/overtime', $this->entry($record))->assertForbidden();
    }

    #[DataProvider('monthLengths')]
    public function test_calendar_and_fixed_divisors_for_all_month_lengths_with_ot(int $year, int $month, int $days, string $deduction, string $net): void
    {
        $this->employee->update(['joining_date' => '2024-01-01']);
        $start = Carbon::create($year, $month, 1);
        $this->rate($start->toDateString(), '150.00');
        $settings = CompanySetting::findOrFail(1);
        $settings->update(['holidays' => [], 'payroll_policy' => ['unpaid_basis' => 'basic', 'unpaid_divisor' => 'calendar']]);
        $workingDates = [];
        foreach (CarbonPeriod::create($start, $start->copy()->endOfMonth()) as $day) {
            $date = $day->toDateString();
            $working = resolve(CompanyCalendar::class)->isWorkingDay($this->employee->id, $date, $settings);
            Attendance::create(['employee_id' => $this->employee->id, 'date' => $date, 'status' => $working ? 'present' : 'absent',
                'clock_in' => $working ? '09:00:00' : null, 'clock_out' => $working ? '18:00:00' : null,
                'worked_minutes' => $working ? 480 : null, 'break_minutes' => $working ? 60 : null]);
            if ($working) {
                $workingDates[] = $date;
            }
        }
        Attendance::whereDate('date', $workingDates[0])->update(['status' => 'absent', 'clock_in' => null, 'clock_out' => null, 'worked_minutes' => null, 'break_minutes' => null]);
        $this->confirm($this->work($workingDates[1]));
        $payroll = resolve(PayrollService::class)->generateMonthlyPayroll($month, $year, $this->employee);
        $slip = $payroll->salarySlips()->firstOrFail()->load('payroll');
        $this->assertSame([], $payroll->review_issues);
        $this->assertSame($days, $slip->calculation_snapshot['calendar_days']);
        $this->assertSame('225.00', $slip->earnings_breakdown['overtime_pay']);
        $this->assertSame($deduction, $slip->deductions_breakdown['total_unpaid_deduction']);
        $this->assertSame($net, $slip->net_salary);
        $this->assertSame([], resolve(SalaryBreakdownService::class)->explain($slip)['warnings']);
        $settings->update(['payroll_policy' => ['unpaid_basis' => 'basic', 'unpaid_divisor' => 'fixed_30']]);
        $slip = resolve(PayrollService::class)->generateMonthlyPayroll($month, $year, $this->employee)->salarySlips()->firstOrFail();
        $this->assertSame('600.00', $slip->deductions_breakdown['total_unpaid_deduction']);
        $this->assertSame('20625.00', $slip->net_salary);
    }
}
