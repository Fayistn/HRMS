<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Models\Tenant\WorkSchedule;
use App\Services\Tenant\AttendanceService;
use App\Services\Tenant\CompanyCalendar;
use App\Services\Tenant\OvertimeService;
use App\Services\Tenant\PayrollCalculator;
use App\Services\Tenant\PayrollService;
use App\Services\Tenant\SalaryHistoryService;
use App\Services\TenantService;
use App\Support\CompanyTime;
use Carbon\CarbonPeriod;
use Tests\TestCase;

class CompanyTimeFormatTest extends TestCase
{
    private Tenant $tenant;

    private Employee $employee;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::create(['company_name' => 'Time Corp', 'slug' => 'timecorp', 'database_name' => 'hrms_tenant_timecorp', 'contact_email' => 'admin@timecorp.test', 'country' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'active']);
        Subscription::create(['tenant_id' => $this->tenant->id, 'plan_id' => 1, 'status' => 'active', 'starts_at' => '2026-01-01', 'expires_at' => '2027-01-01']);
        resolve(TenantService::class)->provisionTenant($this->tenant);
        $this->post('http://timecorp.localhost:8000/login', ['email' => 'admin@timecorp.test', 'password' => 'Password@123'])->assertSessionHasNoErrors();
        resolve(TenantService::class)->switchToTenant($this->tenant);
        $this->employee = Employee::firstOrFail();
        $this->admin = User::where('employee_id', $this->employee->id)->firstOrFail();
        $this->employee->update(['joining_date' => '2026-01-01', 'basic_salary' => '18000.00', 'payroll_enabled' => true]);
        CompanySetting::findOrFail(1)->update(['reviewed_at' => now(), 'reviewed_by' => $this->admin->id, 'holidays' => [], 'payroll_policy' => ['unpaid_basis' => 'basic', 'unpaid_divisor' => 'fixed_30']]);
    }

    protected function tearDown(): void
    {
        resolve(TenantService::class)->deleteTestingTenantDatabase($this->tenant);
        parent::tearDown();
    }

    private function format(string $mode): void
    {
        $this->put('http://timecorp.localhost:8000/settings/company/display', ['time_format' => $mode])->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    private function clock(string $name, string $time, string $period, string $mode = '12'): array
    {
        return [$name => '09:00', $name.'_display' => $time, $name.'_period' => $period, $name.'_format' => $mode];
    }

    public function test_default_and_both_formats_render_consistently_and_read_only(): void
    {
        $this->assertSame('12', CompanySetting::findOrFail(1)->time_format);
        $record = resolve(AttendanceService::class)->logManualAttendance(['employee_id' => $this->employee->id, 'date' => '2026-08-10', 'clock_in' => '13:00', 'clock_out' => '20:00', 'status' => 'present', 'break_minutes' => 60, 'override_confirmed' => true, 'override_reason' => 'Reviewed shortened afternoon shift']);
        $before = $record->fresh()->toArray();
        $this->get('http://timecorp.localhost:8000/attendance?date=2026-08-10')->assertOk()->assertSee('01:00 PM')->assertSee('08:00 PM')->assertSee('clock_in_period', false)->assertDontSee('type="time"', false);
        $this->get('http://timecorp.localhost:8000/attendance?view=monthly&year=2026&month=8')->assertOk()->assertSee('data-clock-in="01:00 PM"', false);
        $this->get('http://timecorp.localhost:8000/attendance/schedules')->assertOk()->assertSee('shift_start_period', false)->assertSee('06:00 PM');
        $this->get('http://timecorp.localhost:8000/settings/company')->assertOk()->assertSee('Display preferences');
        $this->format('24');
        $this->get('http://timecorp.localhost:8000/attendance?date=2026-08-10')->assertOk()->assertSee('13:00')->assertSee('20:00')->assertDontSee('name="clock_in_period"', false)->assertSee('Clock in (24-hour)');
        $this->get('http://timecorp.localhost:8000/attendance/schedules')->assertOk()->assertSee('18:00')->assertDontSee('name="shift_start_period"', false);
        $this->assertSame($before, $record->fresh()->toArray());
    }

    public function test_time_preference_preserves_policy_review_and_is_audited_once(): void
    {
        $settings = CompanySetting::findOrFail(1);
        $before = $settings->only(['payroll_policy', 'holidays', 'leave_counting', 'reviewed_at', 'reviewed_by']);
        $this->format('24');
        $this->format('24');
        $this->assertEquals($before, $settings->fresh()->only(array_keys($before)));
        $this->assertSame(1, AuditLog::where('action', 'settings.time_format_updated')->count());
        $this->put('http://timecorp.localhost:8000/settings/company/display', ['time_format' => '13'])->assertSessionHasErrors('time_format');
        $this->assertSame('24', $settings->fresh()->time_format);
        $this->admin->update(['role_id' => Role::where('name', 'Employee')->firstOrFail()->id]);
        $this->actingAs($this->admin->fresh());
        $this->put('http://timecorp.localhost:8000/settings/company/display', ['time_format' => '12'])->assertForbidden();
        $this->assertSame('24', $settings->fresh()->time_format);
    }

    public function test_manual_am_pm_and_next_day_ot_use_visible_input_even_with_stale_hidden_times(): void
    {
        $input = ['employee_id' => $this->employee->id, 'date' => '2026-08-10', 'clock_out_date' => '2026-08-11', 'status' => 'present', 'break_minutes' => 60,
            ...$this->clock('clock_in', '09:00', 'AM'), ...$this->clock('clock_out', '01:00', 'AM')];
        $this->postJson('http://timecorp.localhost:8000/attendance/manual-review', $input)->assertOk()->assertJsonPath('duration.worked_minutes', 900);
        $this->post('http://timecorp.localhost:8000/attendance', $input)->assertSessionHasNoErrors()->assertSessionHas('success');
        $record = Attendance::firstOrFail();
        $this->assertSame('01:00', substr($record->clock_out, 0, 5));
        $this->assertSame(900, $record->worked_minutes);
        $this->assertSame(420, $record->overtime_minutes);
        $this->put('http://timecorp.localhost:8000/attendance/'.$record->id, ['status' => 'present', 'clock_out_date' => '2026-08-10', 'break_minutes' => 60,
            ...$this->clock('clock_in', '09:00', 'AM'), ...$this->clock('clock_out', '06:00', 'PM')])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('18:00', substr($record->fresh()->clock_out, 0, 5));
        $this->assertSame(480, $record->fresh()->worked_minutes);
        $this->assertSame(0, $record->fresh()->overtime_minutes);
    }

    public function test_invalid_or_missing_am_pm_cannot_save_stale_canonical_values(): void
    {
        foreach ([['13:00', 'PM'], ['09:60', 'AM'], ['09:00', null], ['12:00', 'invalid']] as [$time, $period]) {
            $input = ['employee_id' => $this->employee->id, 'date' => '2026-08-10', 'status' => 'present', 'clock_in' => '09:00', 'clock_out' => '18:00',
                'clock_in_display' => $time, 'clock_in_format' => '12', 'clock_in_period' => $period];
            $this->post('http://timecorp.localhost:8000/attendance', $input)->assertSessionHasErrors('clock_in');
            $this->assertSame(0, Attendance::count());
        }
    }

    public function test_night_schedule_converts_am_pm_before_automatic_threshold_calculation(): void
    {
        $this->post('http://timecorp.localhost:8000/attendance/schedules', ['name' => 'Night hours', 'timezone' => null, 'ends_next_day' => true,
            'working_days' => [1, 2, 3, 4, 5], 'grace_minutes' => 15, 'unpaid_break_minutes' => 60, 'half_day_mode' => 'auto', 'overtime_mode' => 'auto', 'is_default' => false, 'is_active' => true,
            ...$this->clock('shift_start', '08:00', 'PM'), ...$this->clock('shift_end', '04:00', 'AM')])->assertSessionHasNoErrors()->assertSessionHas('success');
        $schedule = WorkSchedule::where('name', 'Night hours')->firstOrFail();
        $this->assertSame('20:00', substr($schedule->shift_start, 0, 5));
        $this->assertSame('04:00', substr($schedule->shift_end, 0, 5));
        $this->assertSame(420, $schedule->standard_day_minutes);
        $this->assertSame(210, $schedule->half_day_minutes);
        $this->assertSame(420, $schedule->overtime_after_minutes);
    }

    public function test_an_open_am_pm_form_remains_correct_after_the_preference_changes(): void
    {
        $this->format('24');
        $this->post('http://timecorp.localhost:8000/attendance', [
            'employee_id' => $this->employee->id, 'date' => '2026-08-10', 'status' => 'present', 'break_minutes' => 60,
            ...$this->clock('clock_in', '09:00', 'AM'), ...$this->clock('clock_out', '06:00', 'PM'),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $record = Attendance::firstOrFail();
        $this->assertSame('18:00', substr($record->clock_out, 0, 5));
        $this->assertSame(480, $record->worked_minutes);
        $this->format('12');
        $this->put('http://timecorp.localhost:8000/attendance/'.$record->id, [
            'status' => 'present', 'break_minutes' => 60,
            ...$this->clock('clock_in', '09:00', 'AM', '24'), ...$this->clock('clock_out', '18:00', 'AM', '24'),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('18:00', substr($record->fresh()->clock_out, 0, 5));
        $this->assertSame(480, $record->fresh()->worked_minutes);
    }

    public function test_invalid_visible_input_can_be_corrected_on_the_reopened_form(): void
    {
        $input = ['attendance_form' => 'create', 'employee_id' => $this->employee->id, 'date' => '2026-08-10', 'status' => 'present',
            ...$this->clock('clock_in', '13:70', 'PM'), ...$this->clock('clock_out', '06:00', 'PM')];
        $this->from('http://timecorp.localhost:8000/attendance?date=2026-08-10')
            ->post('http://timecorp.localhost:8000/attendance', $input)->assertSessionHasErrors('clock_in');
        $this->get('http://timecorp.localhost:8000/attendance?date=2026-08-10')->assertOk()->assertSee('value="13:70"', false);
        $input['clock_in_display'] = ['invalid'];
        $input['clock_in_period'] = ['invalid'];
        $this->from('http://timecorp.localhost:8000/attendance?date=2026-08-10')
            ->post('http://timecorp.localhost:8000/attendance', $input)->assertSessionHasErrors('clock_in');
        $this->get('http://timecorp.localhost:8000/attendance?date=2026-08-10')->assertOk();
        $this->assertSame(0, Attendance::count());
    }

    public function test_changing_display_does_not_invalidate_ot_draft_or_published_salary(): void
    {
        resolve(SalaryHistoryService::class)->save($this->employee, ['basic_salary' => '18000.00', 'housing_allowance' => '3000.00', 'effective_from' => '2026-08-01', 'reason' => 'Reviewed package', 'overtime_enabled' => true, 'overtime_hourly_rate' => '150.00']);
        $settings = CompanySetting::findOrFail(1);
        foreach (CarbonPeriod::create('2026-08-01', '2026-08-31') as $date) {
            $working = resolve(CompanyCalendar::class)->isWorkingDay($this->employee->id, $date->toDateString(), $settings);
            Attendance::create(['employee_id' => $this->employee->id, 'date' => $date->toDateString(), 'status' => $working ? 'present' : 'holiday', 'clock_in' => $working ? '09:00' : null, 'clock_out' => $working ? '18:00' : null, 'worked_minutes' => $working ? 480 : null, 'break_minutes' => $working ? 60 : null, 'overtime_minutes' => 0]);
        }
        $record = Attendance::whereDate('date', '2026-08-10')->firstOrFail();
        resolve(AttendanceService::class)->updateAttendance($record, ['status' => 'present', 'clock_in' => '09:00', 'clock_out' => '01:00', 'clock_out_date' => '2026-08-11', 'break_minutes' => 60]);
        $ot = resolve(OvertimeService::class)->preview($record->fresh());
        resolve(OvertimeService::class)->confirm([['attendance_id' => $record->id, 'context_token' => hash('sha256', json_encode($ot['context'], JSON_THROW_ON_ERROR)), 'minutes' => 420]], $this->admin);
        $service = resolve(PayrollService::class);
        $payroll = $service->generateMonthlyPayroll(8, 2026, $this->employee);
        $slip = $payroll->salarySlips()->firstOrFail();
        $saved = $slip->toArray();
        $fingerprint = $payroll->input_fingerprint;
        $this->assertSame('22050.00', $slip->net_salary);
        $this->assertSame('1050.00', $slip->earnings_breakdown['overtime_pay']);
        $this->format('24');
        $this->assertTrue(resolve(OvertimeService::class)->preview($record->fresh())['review_valid']);
        $this->assertSame($fingerprint, resolve(PayrollCalculator::class)->calculate(8, 2026, $settings->fresh())['fingerprint']);
        $service->approvePayroll($payroll->fresh(), $this->employee);
        $this->assertSame($saved, $slip->fresh()->toArray());
        $this->get('http://timecorp.localhost:8000/payroll/slips/'.$slip->id.'/breakdown')->assertOk()->assertSee('01:00 · 11 Aug');
        $this->format('12');
        $this->get('http://timecorp.localhost:8000/payroll/slips/'.$slip->id.'/breakdown')->assertOk()->assertSee('01:00 AM · 11 Aug');
        $this->get('http://timecorp.localhost:8000/payroll/slips/'.$slip->id.'/print')->assertOk()->assertSee('1,050.00');
        $this->assertSame($saved, $slip->fresh()->toArray());
    }

    public function test_display_preference_is_isolated_when_switching_company_connections(): void
    {
        $this->assertSame('12', CompanyTime::mode());
        $other = Tenant::create(['company_name' => 'Other Time Corp', 'slug' => 'othertime', 'database_name' => 'hrms_tenant_othertime', 'contact_email' => 'other@time.test', 'country' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'active']);
        $service = resolve(TenantService::class);
        try {
            $service->provisionTenant($other);
            $service->switchToTenant($other);
            CompanySetting::findOrFail(1)->update(['time_format' => '24']);
            $this->assertSame('24', CompanyTime::mode());
            $service->switchToTenant($this->tenant);
            $this->assertSame('12', CompanyTime::mode());
            $this->assertSame('12', CompanySetting::findOrFail(1)->time_format);
        } finally {
            $service->deleteTestingTenantDatabase($other);
            $service->switchToTenant($this->tenant);
        }
    }
}
