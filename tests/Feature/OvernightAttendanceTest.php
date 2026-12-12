<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendancePunch;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\Payroll;
use App\Models\Tenant\SalarySlip;
use App\Models\Tenant\User;
use App\Models\Tenant\WorkSchedule;
use App\Services\Tenant\AttendanceBreakService;
use App\Services\Tenant\AttendanceService;
use App\Services\Tenant\CompanyCalendar;
use App\Services\Tenant\OvertimeService;
use App\Services\Tenant\PayrollService;
use App\Services\Tenant\SalaryHistoryService;
use App\Services\Tenant\WorkScheduleService;
use App\Services\TenantService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OvernightAttendanceTest extends TestCase
{
    protected Tenant $tenant;

    protected Employee $employee;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::create(['company_name' => 'OT Corp', 'slug' => 'otcorp', 'database_name' => 'hrms_tenant_otcorp', 'contact_email' => 'admin@otcorp.test', 'country' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'active']);
        Subscription::create(['tenant_id' => $this->tenant->id, 'plan_id' => 1, 'status' => 'active', 'starts_at' => '2026-01-01', 'expires_at' => '2027-01-01']);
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

    private function overnight(string $date = '2026-08-10', string $in = '09:00', string $out = '01:00', int $break = 60): Attendance
    {
        $record = Attendance::whereDate('date', $date)->firstOrFail();

        return resolve(AttendanceService::class)->updateAttendance($record, ['status' => 'present', 'clock_in' => $in, 'clock_out' => $out,
            'clock_out_date' => Carbon::parse($date)->addDay()->toDateString(), 'break_minutes' => $break,
            'override_confirmed' => true, 'override_reason' => 'Reviewed continuous overnight work']);
    }

    public function test_day_shift_continuing_next_day_pays_ot_once_and_saves_dates(): void
    {
        $record = $this->overnight();
        $this->assertSame(960, $record->recorded_minutes);
        $this->assertSame(900, $record->worked_minutes);
        $this->assertSame(60, $record->break_minutes);
        $this->assertSame(420, $record->overtime_minutes);
        $this->confirm($record);
        $slip = $this->slip();
        $this->assertSame('1050.00', $slip->earnings_breakdown['overtime_pay']);
        $this->assertSame('22050.00', $slip->net_salary);
        $this->assertSame([], $slip->payroll->review_issues);
        $day = collect($slip->calculation_snapshot['daily_inputs'])->firstWhere('date', '2026-08-10');
        $this->assertSame('2026-08-11', $day['attendance']['clock_out_date']);
        $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/breakdown')->assertOk()->assertSee('01:00 AM · 11 Aug')->assertSee('INR 1,050.00');
        resolve(PayrollService::class)->approvePayroll($slip->payroll, $this->employee);
        $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/print')->assertOk()->assertSee('1,050.00');
    }

    public function test_planned_night_shift_derives_thresholds_and_records_normal_hours(): void
    {
        $schedule = WorkSchedule::where('is_default', true)->firstOrFail();
        $schedule = resolve(WorkScheduleService::class)->save($schedule, [
            'name' => 'Night shift', 'shift_start' => '20:00', 'shift_end' => '04:00', 'ends_next_day' => true,
            'working_days' => [1, 2, 3, 4, 5], 'timezone' => 'Asia/Kolkata', 'grace_minutes' => 15,
            'unpaid_break_minutes' => 60, 'half_day_mode' => 'auto', 'overtime_mode' => 'auto', 'is_default' => true, 'is_active' => true]);
        $this->assertSame(420, $schedule->standard_day_minutes);
        $this->assertSame(210, $schedule->half_day_minutes);
        $this->assertSame(420, $schedule->overtime_after_minutes);
        $record = $this->overnight('2026-08-10', '20:00', '04:00');
        $this->assertSame(420, $record->worked_minutes);
        $this->assertSame(0, $record->overtime_minutes);
        $this->get('http://otcorp.localhost:8000/attendance/schedules')->assertOk()->assertSee('Shift ends the next day')->assertSee('Next day');
    }

    public function test_ess_closes_previous_date_and_month_without_creating_a_second_row(): void
    {
        Attendance::whereDate('date', '2026-08-31')->delete();
        WorkSchedule::where('is_default', true)->update(['shift_start' => '20:00', 'shift_end' => '04:00', 'ends_next_day' => true,
            'standard_day_minutes' => 420, 'half_day_minutes' => 210, 'overtime_after_minutes' => 420]);
        $this->travelTo(Carbon::parse('2026-08-31 20:00:00', 'Asia/Kolkata'));
        $record = resolve(AttendanceService::class)->clockIn($this->employee);
        $this->travelTo(Carbon::parse('2026-09-01 04:00:00', 'Asia/Kolkata'));
        $this->assertSame($record->id, $this->employee->current_shift_attendance->id);
        $this->get('http://otcorp.localhost:8000/attendance')->assertOk()->assertSee('Shift started 31 Aug 2026')->assertSee('Clock Out Now');
        $record = resolve(AttendanceService::class)->clockOut($this->employee);
        $this->assertSame('2026-08-31', $record->date->toDateString());
        $this->assertSame('2026-09-01', $record->clock_out_date->toDateString());
        $this->assertSame(420, $record->worked_minutes);
        $punch = AttendancePunch::where('event_type', 'clock_out')->firstOrFail();
        $this->assertSame('2026-09-01', $punch->local_date->toDateString());
        $this->assertSame('Asia/Kolkata', $punch->timezone);
        $this->assertSame(0, Attendance::whereDate('date', '2026-09-01')->count());
        $this->rate('2026-09-01', '300.00');
        $slip = $this->slip();
        $day = collect($slip->calculation_snapshot['daily_inputs'])->firstWhere('date', '2026-08-31');
        $this->assertSame('150.00', $day['overtime']['hourly_rate']);
        $matrix = resolve(AttendanceService::class)->getMonthlyAttendanceMatrix(2026, 8)['matrix'][0]['days'][31];
        $this->assertSame(480, $matrix['recorded_minutes']);
        $this->assertSame('2026-09-01', $matrix['clock_out_date']);
    }

    public function test_manual_http_accepts_next_day_and_edit_preserves_date_with_break_correction(): void
    {
        $record = Attendance::whereDate('date', '2026-08-10')->firstOrFail();
        $payload = ['status' => 'present', 'clock_in' => '09:00', 'clock_out' => '01:00', 'clock_out_date' => '2026-08-11', 'break_minutes' => 60];
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id, $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->confirm($record->fresh());
        $request = resolve(AttendanceBreakService::class)->submit($record->fresh(), $this->admin, 30, 'Only a half-hour break taken');
        resolve(AttendanceBreakService::class)->review($request, $this->admin, 'approved', 'Checked register');
        $record->refresh();
        $this->assertSame('2026-08-11', $record->clock_out_date->toDateString());
        $this->assertSame(930, $record->worked_minutes);
        $this->assertSame(450, $record->overtime_minutes);
        $this->assertNull($record->confirmed_overtime_minutes);
        $this->confirm($record);
        $this->assertSame('1125.00', $this->slip()->earnings_breakdown['overtime_pay']);
    }

    public function test_overlapping_sessions_reject_but_adjacent_sessions_are_allowed(): void
    {
        $record = Attendance::whereDate('date', '2026-08-10')->firstOrFail();
        try {
            $this->overnight('2026-08-10', '10:00', '10:00');
            $this->fail('Overlap accepted');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('overlaps', json_encode($error->errors()));
        }
        $this->assertSame('18:00:00', $record->fresh()->clock_out);
        $record = $this->overnight('2026-08-10', '09:00', '09:00');
        $this->assertSame(1380, $record->worked_minutes);
        $this->assertSame('2026-08-11', $record->clock_out_date->toDateString());
    }

    public function test_open_shift_prevents_new_clock_in_and_overdue_checkout_requires_hr(): void
    {
        Attendance::whereDate('date', '2026-08-31')->delete();
        $this->travelTo(Carbon::parse('2026-08-31 20:00:00', 'Asia/Kolkata'));
        $record = resolve(AttendanceService::class)->clockIn($this->employee);
        $this->travelTo(Carbon::parse('2026-09-01 05:00:00', 'Asia/Kolkata'));
        try {
            resolve(AttendanceService::class)->clockIn($this->employee);
            $this->fail('Open shift accepted');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('earlier shift', $error->getMessage());
        }
        $this->travelTo(Carbon::parse('2026-09-02 05:00:00', 'Asia/Kolkata'));
        try {
            resolve(AttendanceService::class)->clockOut($this->employee);
            $this->fail('Overdue checkout accepted');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('date', $error->getMessage());
        }
        $this->assertNull($record->fresh()->clock_out);
    }

    public function test_explicit_next_day_required_and_invalid_dates_durations_do_not_write(): void
    {
        $record = Attendance::whereDate('date', '2026-08-10')->firstOrFail();
        foreach ([['clock_out' => '01:00'], ['clock_out' => '18:00', 'clock_out_date' => '2026-08-09'],
            ['clock_out' => '18:00', 'clock_out_date' => '2026-08-12'], ['clock_out' => '10:00', 'clock_out_date' => '2026-08-11']] as $change) {
            $this->put('http://otcorp.localhost:8000/attendance/'.$record->id, ['status' => 'present', 'clock_in' => '09:00', ...$change])->assertSessionHas('error');
            $this->assertSame('18:00:00', $record->fresh()->clock_out);
        }
    }

    public function test_long_manual_shift_requires_explicit_hr_reason(): void
    {
        Attendance::whereDate('date', '2026-08-11')->delete();
        $record = Attendance::whereDate('date', '2026-08-10')->firstOrFail();
        $payload = ['status' => 'present', 'clock_in' => '09:00', 'clock_out' => '05:00', 'clock_out_date' => '2026-08-11'];
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id, $payload)->assertSessionHasErrors('status');
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id, [...$payload, 'override_confirmed' => 1])->assertSessionHasErrors('override_reason');
        $this->put('http://otcorp.localhost:8000/attendance/'.$record->id, [...$payload, 'override_confirmed' => 1, 'override_reason' => 'Approved emergency work'])->assertSessionHas('success');
        $this->assertSame(1140, $record->fresh()->worked_minutes);
        $this->assertSame('Approved emergency work', resolve(AttendanceService::class)->savedExceptionReasons([$record->id])[$record->id]);
    }

    public function test_holiday_start_date_qualifies_all_work_without_double_counting_next_day(): void
    {
        $record = $this->overnight('2026-08-15', '20:00', '04:00');
        $this->assertSame(420, $record->worked_minutes);
        $this->assertSame(420, $record->overtime_minutes);
        $this->confirm($record);
        $this->assertSame('1050.00', $this->slip()->earnings_breakdown['overtime_pay']);
    }

    public function test_overnight_confirmation_and_break_request_stale_when_end_date_changes(): void
    {
        $record = $this->overnight();
        $this->confirm($record);
        $request = resolve(AttendanceBreakService::class)->submit($record, $this->admin, 30, 'Reduced break');
        resolve(AttendanceService::class)->updateAttendance($record, ['status' => 'present', 'clock_in' => '09:00', 'clock_out' => '19:00', 'clock_out_date' => '2026-08-10']);
        $this->assertNull($record->fresh()->confirmed_overtime_minutes);
        try {
            resolve(AttendanceBreakService::class)->review($request, $this->admin, 'approved', '');
            $this->fail('Stale request approved');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('changed', $error->getMessage());
        }
    }

    public function test_new_manual_entry_records_an_explicit_next_day_clock_out(): void
    {
        $this->post('http://otcorp.localhost:8000/attendance', [
            'employee_id' => $this->employee->id, 'date' => '2026-09-07', 'status' => 'present',
            'clock_in' => '09:00', 'clock_out' => '01:00', 'clock_out_date' => '2026-09-08',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $record = Attendance::whereDate('date', '2026-09-07')->firstOrFail();
        $this->assertSame(900, $record->worked_minutes);
        $this->assertSame(420, $record->overtime_minutes);
        $this->get('http://otcorp.localhost:8000/attendance?date=2026-09-07')->assertOk()->assertSee('next day')->assertSee('2026-09-08');
        $matrix = $this->get('http://otcorp.localhost:8000/attendance?view=monthly&year=2026&month=9')->assertOk();
        $matrix->assertSee('01:00 AM · 08 Sep (next day)');
    }

    public function test_next_month_locked_payroll_prevents_overlapping_endpoint_changes(): void
    {
        $record = $this->overnight('2026-08-31');
        Payroll::create(['month' => 9, 'year' => 2026, 'status' => 'paid',
            'total_employees' => 1, 'total_gross' => 0, 'total_deductions' => 0, 'total_net' => 0]);
        foreach (['edit', 'delete'] as $operation) {
            try {
                $operation === 'edit'
                    ? resolve(AttendanceService::class)->updateAttendance($record, ['status' => 'present', 'clock_out' => '00:30'])
                    : resolve(AttendanceService::class)->deleteAttendance($record);
                $this->fail('Locked endpoint changed');
            } catch (\InvalidArgumentException $error) {
                $this->assertStringContainsString('locked payroll', $error->getMessage());
            }
        }
        $this->assertFalse($record->fresh()->trashed());
        $this->assertSame('01:00', substr($record->fresh()->clock_out, 0, 5));
    }

    public function test_ess_utc_punches_and_break_correction_preserve_a_repeated_dst_hour(): void
    {
        WorkSchedule::where('is_default', true)->update(['timezone' => 'America/New_York']);
        $this->travelTo(Carbon::parse('2026-11-01T05:15:00Z'));
        $record = resolve(AttendanceService::class)->clockIn($this->employee);
        $this->assertSame('2026-11-01 05:15:00', $record->clock_in_at_utc);
        $this->travelTo(Carbon::parse('2026-11-01T06:45:00Z'));
        $record = resolve(AttendanceService::class)->clockOut($this->employee);
        $this->assertSame('2026-11-01 06:45:00', $record->clock_out_at_utc);
        $this->assertSame('01:15:00', $record->clock_in);
        $this->assertSame('01:45:00', $record->clock_out);
        $this->assertSame(90, $record->recorded_minutes);
        $this->assertSame(30, $record->worked_minutes);
        $request = resolve(AttendanceBreakService::class)->submit($record, $this->admin, 0, 'No break during short visit');
        resolve(AttendanceBreakService::class)->review($request, $this->admin, 'approved', 'Reviewed source punches');
        $this->assertSame(90, $record->fresh()->recorded_minutes);
        $this->assertSame(90, $record->fresh()->worked_minutes);
        $this->assertSame(90, resolve(OvertimeService::class)->preview($record->fresh())['eligible_minutes']);
    }

    public function test_finalized_overnight_history_is_immutable_and_page_read_only(): void
    {
        $record = $this->overnight();
        $this->confirm($record);
        $slip = $this->slip();
        resolve(PayrollService::class)->approvePayroll($slip->payroll, $this->employee);
        $saved = $slip->calculation_snapshot;
        $count = AuditLog::count();
        $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/breakdown')->assertOk();
        $page = $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/breakdown')->assertOk()->getContent();
        WorkSchedule::where('is_default', true)->update(['timezone' => 'Europe/London', 'shift_start' => '10:00', 'overtime_after_minutes' => 900]);
        $this->assertSame($page, $this->get('http://otcorp.localhost:8000/payroll/slips/'.$slip->id.'/breakdown')->assertOk()->getContent());
        $this->assertSame($saved, $slip->fresh()->calculation_snapshot);
        $this->assertSame($count, AuditLog::count());
        try {
            resolve(AttendanceService::class)->updateAttendance($record->fresh(), ['status' => 'present']);
            $this->fail('Locked shift changed');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringContainsString('locked payroll', $error->getMessage());
        }
    }
}
