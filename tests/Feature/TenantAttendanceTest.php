<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceBreakRequest;
use App\Models\Tenant\AttendancePunch;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\EmployeeWorkSchedule;
use App\Models\Tenant\LeaveRequest;
use App\Models\Tenant\LeaveType;
use App\Models\Tenant\Payroll;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Models\Tenant\WorkSchedule;
use App\Services\Tenant\AttendanceService;
use App\Services\Tenant\ReportService;
use App\Services\TenantService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantAttendanceTest extends TestCase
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
            ['slug' => 'attcorp'],
            [
                'company_name' => 'Attendance Corp',
                'database_name' => 'hrms_tenant_attcorp',
                'contact_email' => 'admin@attcorp.test',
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
                'starts_at' => '2026-01-01',
                'expires_at' => '2027-01-01',
            ]
        );

        // Provision the database (runs migrations and seeds Company Admin as EMP-0001)
        $this->tenantService->provisionTenant($this->tenant);

        $this->tenantService->switchToTenant($this->tenant);
        $this->employee = Employee::first();
        // Punch eligibility now checks employment dates; historical clock fixtures need a historical join date.
        $this->employee->update(['joining_date' => '2026-01-01']);
        $this->tenantService->switchToLandlord();
    }

    protected function tearDown(): void
    {
        $this->tenantService->deleteTestingTenantDatabase($this->tenant);
        parent::tearDown();
    }

    private function dailyBreakFixture(): array
    {
        $this->tenantService->switchToTenant($this->tenant);
        $admin = User::where('employee_id', $this->employee->id)->firstOrFail();
        $worker = Employee::create([
            'employee_code' => 'EMP-BREAK', 'first_name' => 'Break', 'last_name' => 'Worker',
            'email' => 'break@attcorp.test', 'joining_date' => '2026-01-01',
            'employment_type' => 'full_time', 'employment_status' => 'active',
        ]);
        $user = User::create([
            'employee_id' => $worker->id, 'name' => $worker->full_name, 'email' => $worker->email,
            'password' => 'EmployeeSecure@2026', 'is_active' => true,
            'role_id' => Role::where('name', 'Employee')->firstOrFail()->id,
        ]);
        $this->actingAs($admin, 'web')->withSession(['authenticated_tenant_id' => $this->tenant->id]);
        $record = resolve(AttendanceService::class)->logManualAttendance([
            'employee_id' => $worker->id, 'date' => '2026-09-07',
            'clock_in' => '09:00', 'clock_out' => '18:00', 'status' => 'present',
        ]);

        return [$record, $user, $admin];
    }

    public function test_ess_daily_summary_uses_own_selected_date_and_saved_times(): void
    {
        [$record, $user, $admin] = $this->dailyBreakFixture();
        resolve(AttendanceService::class)->updateAttendance($record, ['break_minutes' => 20, 'status' => 'present']);
        $record->refresh();
        WorkSchedule::whereKey($record->work_schedule_id)->update(['unpaid_break_minutes' => 90]);
        Attendance::create(['employee_id' => $user->employee_id, 'date' => '2026-09-08', 'status' => 'late', 'clock_in' => '10:01', 'clock_out' => '17:02', 'worked_minutes' => 401, 'break_minutes' => 20, 'overtime_minutes' => 0]);
        Attendance::create(['employee_id' => $admin->employee_id, 'date' => '2026-09-07', 'status' => 'present', 'clock_in' => '06:01', 'clock_out' => '15:02', 'worked_minutes' => 511, 'break_minutes' => 30, 'overtime_minutes' => 31]);
        $before = $record->getRawOriginal();
        $auditCount = AuditLog::count();
        $this->actingAs($user, 'web');

        // A list filter must not replace the employee's selected-day summary.
        $page = $this->get('http://attcorp.localhost:8000/attendance?date=2026-09-07&status=late')->assertOk();
        $page->assertSee('My attendance')->assertSee('Monday, 07 Sep 2026')
            ->assertDontSee('Active Staff')->assertDontSee('Present Total')
            ->assertDontSee($admin->name)->assertDontSee('06:01')->assertDontSee('15:02');
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new \DOMXPath($document);
        foreach (['status' => 'Present', 'clock-in' => '09:00 AM', 'clock-out' => '06:00 PM', 'working' => '8h40m', 'break' => '20m', 'overtime' => '40m'] as $field => $expected) {
            $this->assertSame($expected, trim($xpath->evaluate('string(//section[@id="personalAttendanceSummary"]//dd[@data-summary-field="'.$field.'"])')));
        }
        $this->assertSame($before, $record->refresh()->getRawOriginal());
        $this->assertSame($auditCount, AuditLog::count());
        $this->get('http://attcorp.localhost:8000/attendance?employee_id='.$admin->employee_id)->assertForbidden();
    }

    public function test_ess_daily_summary_distinguishes_missing_pending_zero_and_legacy_times(): void
    {
        [$record, $user] = $this->dailyBreakFixture();
        $record->update(['clock_in' => '11:30', 'clock_out' => '12:00', 'clock_in_at_utc' => null, 'clock_out_at_utc' => null, 'worked_minutes' => 0, 'total_hours' => 0, 'break_minutes' => 30, 'overtime_minutes' => 0]);
        Attendance::create(['employee_id' => $user->employee_id, 'date' => '2026-09-08', 'status' => 'present', 'clock_in' => '09:00', 'worked_minutes' => 0, 'total_hours' => 0, 'break_minutes' => 0, 'overtime_minutes' => 0]);
        Attendance::create(['employee_id' => $user->employee_id, 'date' => '2026-09-09', 'status' => 'present', 'clock_in' => '09:00', 'clock_out' => '15:30', 'total_hours' => 6.5]);
        Attendance::create(['employee_id' => $user->employee_id, 'date' => '2026-09-10', 'status' => 'on_leave']);
        $this->actingAs($user, 'web');
        foreach ([
            '2026-09-07' => ['Present', '0m', '30m', '0m'],
            '2026-09-08' => ['Present', '—', '—', '—'],
            '2026-09-09' => ['Present', '6h30m', '—', '—'],
            '2026-09-10' => ['On Leave', '—', '—', '—'],
            '2026-09-11' => ['No record', '—', '—', '—'],
        ] as $date => $expected) {
            $page = $this->get('http://attcorp.localhost:8000/attendance?date='.$date)->assertOk();
            $document = new \DOMDocument;
            @$document->loadHTML($page->getContent());
            $xpath = new \DOMXPath($document);
            foreach (array_combine(['status', 'working', 'break', 'overtime'], $expected) as $field => $value) {
                $this->assertSame($value, trim($xpath->evaluate('string(//section[@id="personalAttendanceSummary"]//dd[@data-summary-field="'.$field.'"])')), $date.' '.$field);
            }
            if ($date === '2026-09-11') {
                $this->assertSame('No record', trim($xpath->evaluate('string(//tbody/tr/td[6]/span)')));
            }
        }
    }

    public function test_daily_management_totals_remain_available_and_team_scoped(): void
    {
        [$record, $user, $admin] = $this->dailyBreakFixture();
        $this->get('http://attcorp.localhost:8000/attendance?date=2026-09-07')->assertOk()
            ->assertSee('Active Staff')->assertSee('Excludes late arrivals and half-days')->assertDontSee('Present Total')->assertDontSee('personalAttendanceSummary')
            ->assertViewHas('stats', fn (array $stats) => $stats['total_active'] === 2);

        $user->update(['role_id' => Role::where('name', 'Department Lead')->firstOrFail()->id]);
        $user->unsetRelation('role');
        Employee::create(['employee_code' => 'EMP-SUB', 'first_name' => 'VisibleSubordinate', 'email' => 'sub@attcorp.test', 'joining_date' => '2026-01-01', 'employment_type' => 'full_time', 'employment_status' => 'active', 'reporting_manager_id' => $user->employee_id]);
        $this->actingAs($user, 'web');
        $this->get('http://attcorp.localhost:8000/attendance?date=2026-09-07')->assertOk()
            ->assertSee('Active Staff')->assertSee('VisibleSubordinate')->assertDontSee('personalAttendanceSummary')
            ->assertDontSee($admin->name)->assertViewHas('stats', fn (array $stats) => $stats['total_active'] === 2);
    }

    public function test_daily_status_cards_do_not_count_half_days_or_late_arrivals_as_present(): void
    {
        [$record, $user, $admin] = $this->dailyBreakFixture();
        $employees = collect([$this->employee, $record->employee]);
        foreach (['Third', 'Fourth'] as $name) {
            $employees->push(Employee::create([
                'employee_code' => 'EMP-'.$name, 'first_name' => $name,
                'email' => strtolower($name).'@attcorp.test', 'joining_date' => '2026-01-01',
                'employment_type' => 'full_time', 'employment_status' => 'active',
            ]));
        }

        // Two half-days plus two missing entries must display four distinct people.
        foreach ($employees->take(2) as $employee) {
            Attendance::create(['employee_id' => $employee->id, 'date' => '2026-09-23', 'status' => 'half_day']);
        }
        foreach ([
            '2026-09-24' => ['present', 'late', 'absent', 'on_leave'],
            '2026-09-25' => ['holiday', 'half_day', 'on_leave', 'absent'],
        ] as $date => $statuses) {
            foreach ($employees as $index => $employee) {
                Attendance::create(['employee_id' => $employee->id, 'date' => $date, 'status' => $statuses[$index]]);
            }
        }

        $this->actingAs($admin, 'web');
        $recordsBefore = Attendance::orderBy('id')->get()->map->getRawOriginal()->all();
        $auditCount = AuditLog::count();
        foreach ([
            '2026-09-23' => ['total-active' => 4, 'present' => 0, 'late' => 0, 'half-day' => 2, 'absent' => 2, 'on-leave' => 0],
            '2026-09-24' => ['total-active' => 4, 'present' => 1, 'late' => 1, 'half-day' => 0, 'absent' => 1, 'on-leave' => 1],
            '2026-09-25' => ['total-active' => 4, 'present' => 0, 'late' => 0, 'half-day' => 1, 'absent' => 1, 'on-leave' => 1, 'holiday' => 1],
        ] as $date => $expected) {
            $page = $this->get('http://attcorp.localhost:8000/attendance?date='.$date)->assertOk()->assertDontSee('Present Total');
            $document = new \DOMDocument;
            @$document->loadHTML($page->getContent());
            $xpath = new \DOMXPath($document);
            foreach ($expected as $field => $count) {
                $this->assertSame((string) $count, trim($xpath->evaluate('string(//*[@id="dailyAttendanceSummary"]//*[@data-summary-field="'.$field.'"])')), $date.' '.$field);
            }
            $this->assertSame(4, array_sum($expected) - $expected['total-active']);
        }

        // Keep the inclusive on-duty statistic for other consumers; only the card changes.
        $scoped = resolve(AttendanceService::class)->getDailyAttendanceStats('2026-09-23', visibleEmployeeIds: $employees->take(2)->pluck('id')->all());
        $this->assertSame(2, $scoped['total_active']);
        $this->assertSame(0, $scoped['present']);
        $this->assertSame(2, $scoped['half_day']);
        $this->assertSame(2, $scoped['present_total']);
        $this->assertSame(0, $scoped['absent']);
        $this->assertSame($recordsBefore, Attendance::orderBy('id')->get()->map->getRawOriginal()->all());
        $this->assertSame($auditCount, AuditLog::count());
    }

    public function test_monthly_time_breakdown_uses_saved_daily_minutes_after_schedule_changes(): void
    {
        [$record] = $this->dailyBreakFixture();
        $service = resolve(AttendanceService::class);
        $service->updateAttendance($record, ['break_minutes' => 20, 'status' => 'present']);
        $record->refresh();
        WorkSchedule::whereKey($record->work_schedule_id)->update(['unpaid_break_minutes' => 90]);
        $before = $record->getRawOriginal();
        $auditCount = AuditLog::count();

        $matrix = $service->getMonthlyAttendanceMatrix(2026, 9, visibleEmployeeIds: [$record->employee_id]);
        $day = $matrix['matrix'][0]['days'][7];
        $this->assertSame(540, $day['recorded_minutes']);
        $this->assertSame(520, $day['worked_minutes']);
        $this->assertSame(20, $day['break_minutes']);
        $this->assertSame(40, $day['overtime_minutes']);
        $this->assertSame(1, count($matrix['matrix']));

        $page = $this->get('http://attcorp.localhost:8000/attendance?view=monthly&year=2026&month=9')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new \DOMXPath($document);
        $cell = '//button[@data-employee-id="'.$record->employee_id.'" and @data-day="7"]';
        $this->assertSame('8h40m', $xpath->evaluate('string('.$cell.'/@data-working)'));
        $this->assertSame('20m', $xpath->evaluate('string('.$cell.'/@data-break)'));
        $this->assertSame('40m', $xpath->evaluate('string('.$cell.'/@data-overtime)'));
        $this->assertSame('9h', $xpath->evaluate('string('.$cell.'/@data-recorded)'));
        $this->assertSame($before, $record->refresh()->getRawOriginal());
        $this->assertSame($auditCount, AuditLog::count());
    }

    public function test_monthly_time_breakdown_distinguishes_zero_pending_and_legacy_values(): void
    {
        [$record] = $this->dailyBreakFixture();
        $employeeId = $record->employee_id;
        $record->update(['clock_in' => '11:30', 'clock_out' => '12:00', 'clock_in_at_utc' => null, 'clock_out_at_utc' => null, 'worked_minutes' => 0, 'total_hours' => 0, 'break_minutes' => 30, 'overtime_minutes' => 0]);
        Attendance::create(['employee_id' => $employeeId, 'date' => '2026-09-08', 'status' => 'present', 'clock_in' => '09:00', 'worked_minutes' => 0, 'total_hours' => 0, 'break_minutes' => 0, 'overtime_minutes' => 0]);
        Attendance::create(['employee_id' => $employeeId, 'date' => '2026-09-09', 'status' => 'present', 'clock_in' => '09:00', 'clock_out' => '10:20', 'total_hours' => 1.33]);
        Attendance::create(['employee_id' => $employeeId, 'date' => '2026-09-10', 'status' => 'on_leave']);

        $days = resolve(AttendanceService::class)->getMonthlyAttendanceMatrix(2026, 9, visibleEmployeeIds: [$employeeId])['matrix'][0]['days'];
        $this->assertSame(0, $days[7]['worked_minutes']);
        $this->assertSame(30, $days[7]['recorded_minutes']);
        $this->assertNull($days[8]['worked_minutes']);
        $this->assertNull($days[8]['break_minutes']);
        $this->assertNull($days[8]['overtime_minutes']);
        $this->assertSame(80, $days[9]['worked_minutes']);
        $this->assertNull($days[9]['break_minutes']);
        $this->assertNull($days[9]['overtime_minutes']);
        $this->assertNull($days[11]);

        $page = $this->get('http://attcorp.localhost:8000/attendance?view=monthly&year=2026&month=9')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new \DOMXPath($document);
        $cell = '//button[@data-employee-id="'.$employeeId.'"]';
        $this->assertSame('0m', $xpath->evaluate('string('.$cell.'[@data-day="7"]/@data-working)'));
        $this->assertSame('0m', $xpath->evaluate('string('.$cell.'[@data-day="7"]/@data-overtime)'));
        $this->assertSame('—', $xpath->evaluate('string('.$cell.'[@data-day="8"]/@data-working)'));
        $this->assertSame('Not clocked out', $xpath->evaluate('string('.$cell.'[@data-day="8"]/@data-clock-out)'));
        $this->assertSame('1h20m', $xpath->evaluate('string('.$cell.'[@data-day="9"]/@data-working)'));
        $this->assertSame(0, $xpath->query($cell.'[@data-day="10"]')->length);
    }

    public function test_employee_monthly_time_details_do_not_expose_other_employee_records(): void
    {
        [$record, $user, $admin] = $this->dailyBreakFixture();
        $worker = $record->employee;
        $worker->update(['first_name' => '<img src=x onerror=alert(1)>']);
        Attendance::create(['employee_id' => $admin->employee_id, 'date' => '2026-09-07', 'status' => 'present', 'clock_in' => '06:01', 'clock_out' => '15:02', 'worked_minutes' => 511, 'break_minutes' => 30, 'overtime_minutes' => 31]);
        $this->actingAs($user, 'web');
        $page = $this->get('http://attcorp.localhost:8000/attendance?view=monthly&year=2026&month=9')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//button[@data-employee-id="'.$user->employee_id.'"]')->length);
        $this->assertSame(0, $xpath->query('//button[@data-employee-id="'.$admin->employee_id.'"]')->length);
        $page->assertDontSee('06:01')->assertDontSee('15:02')->assertDontSee('<img src=x onerror=alert(1)>', false);
        $this->assertStringContainsString('<img src=x onerror=alert(1)>', $xpath->evaluate('string(//button[@data-employee-id="'.$user->employee_id.'"]/@data-employee)'));
    }

    public function test_manual_attendance_modal_and_monthly_sheet_share_the_attendance_page(): void
    {
        [$record, $user, $admin] = $this->dailyBreakFixture();
        $url = "http://attcorp.localhost:8000/attendance?employee_id={$record->employee_id}&date=2026-09-08&log=1";
        $page = $this->get($url)->assertOk()->assertSee('Log Attendance (Manual)')->assertSee('manualAttendanceModal');
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame((string) $record->employee_id, $xpath->evaluate('string(//select[@id="manual_employee_id"]/option[@selected]/@value)'));
        $this->assertSame('2026-09-08', $xpath->evaluate('string(//input[@id="manual_date"]/@value)'));
        $this->assertSame(5, $xpath->query('//nav[@id="attendanceSubmenu"]/a')->length);
        $this->assertStringEndsWith('/attendance', $xpath->evaluate('string(//nav[@id="attendanceSubmenu"]/a[@aria-current="page"]/@href)'));
        $this->get('http://attcorp.localhost:8000/attendance?employee_id=999999&log=1')->assertNotFound();
        $this->get('http://attcorp.localhost:8000/attendance/manual?date=2026-09-08')
            ->assertRedirect('http://attcorp.localhost:8000/attendance?date=2026-09-08&log=1');
        $monthlyUrl = 'http://attcorp.localhost:8000/attendance?view=monthly&year=2026&month=9';
        $monthly = $this->get($monthlyUrl)->assertOk()->assertSee('Monthly Sheet Matrix')->assertSee('manualAttendanceModal');
        $this->assertStringContainsString('name="view" value="monthly"', $monthly->getContent());

        $payload = [
            'attendance_form' => 'create', 'employee_id' => $record->employee_id, 'date' => '2026-09-08',
            'clock_in' => '09:00', 'clock_out' => '18:00', 'status' => 'late', 'break_minutes' => 20,
        ];
        $this->from($url)->post('http://attcorp.localhost:8000/attendance', $payload)->assertRedirect($url)->assertSessionHasErrors('status');
        $retry = $this->get($url)->assertOk();
        $retryDocument = new \DOMDocument;
        @$retryDocument->loadHTML($retry->getContent());
        $retryXpath = new \DOMXPath($retryDocument);
        $this->assertSame('20', $retryXpath->evaluate('string(//input[@id="break-minutes-create"]/@value)'));
        $this->assertSame('late', $retryXpath->evaluate('string(//select[@id="manual_status"]/option[@selected]/@value)'));
        $this->from($url)->post('http://attcorp.localhost:8000/attendance', [...$payload, 'status' => 'present'])
            ->assertRedirect($url)->assertSessionHasNoErrors()->assertSessionHas('success');
        $saved = Attendance::where('employee_id', $record->employee_id)->whereDate('date', '2026-09-08')->firstOrFail();
        $this->assertSame(20, $saved->break_minutes);
        $this->assertSame(520, $saved->worked_minutes);
        $this->assertSame('present', $saved->status);
        $this->get('http://attcorp.localhost:8000/attendance?date=2026-09-08')->assertOk()->assertSee('manualAttendanceModal');
        $this->from($monthlyUrl)->post('http://attcorp.localhost:8000/attendance', [
            ...$payload, 'date' => '2026-09-09', 'status' => 'present',
        ])->assertRedirect($monthlyUrl)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->get($monthlyUrl)->assertOk()->assertSee('Monthly Sheet Matrix');
        $this->assertSame(520, Attendance::where('employee_id', $record->employee_id)->whereDate('date', '2026-09-09')->firstOrFail()->worked_minutes);
    }

    public function test_custom_daily_break_is_capped_and_audited_without_break_review(): void
    {
        [$record, $user, $admin] = $this->dailyBreakFixture();
        $url = "http://attcorp.localhost:8000/attendance/{$record->id}";
        $payload = ['clock_in' => '09:00', 'clock_out' => '18:00', 'status' => 'present'];
        foreach ([61, -1, '1.5'] as $invalid) {
            $this->put($url, [...$payload, 'break_minutes' => $invalid])->assertSessionHasErrors('break_minutes');
            $this->assertSame(60, $record->fresh()->break_minutes);
        }
        $this->put($url, [...$payload, 'break_minutes' => 20])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(520, $record->fresh()->worked_minutes);
        $this->assertSame(40, $record->fresh()->overtime_minutes);
        $audit = AuditLog::where('action', 'attendance.manual_update')->latest('id')->firstOrFail();
        $this->assertSame(60, $audit->old_values['break_minutes']);
        $this->assertSame(20, $audit->new_values['break_minutes']);
        WorkSchedule::findOrFail($record->work_schedule_id)->update(['unpaid_break_minutes' => 90]);
        $this->put($url, $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(20, $record->fresh()->break_minutes);
        $this->assertSame(60, $record->fresh()->scheduled_break_minutes);
        $this->put($url, [...$payload, 'break_minutes' => 61])->assertSessionHasErrors('break_minutes');
        $this->put($url, [...$payload, 'break_minutes' => 0])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(540, $record->fresh()->worked_minutes);
        $this->get('http://attcorp.localhost:8000/attendance?date=2026-09-07')->assertOk()
            ->assertSee('Unpaid break (minutes)')->assertSee('Break Time Corrections')->assertDontSee('Reason for changing the break');
    }

    public function test_short_attendance_defaults_to_capped_scheduled_break_and_can_be_reduced(): void
    {
        [$record, $user, $admin] = $this->dailyBreakFixture();
        $payload = ['employee_id' => $user->employee_id, 'date' => '2026-09-08', 'clock_in' => '11:30', 'clock_out' => '12:00', 'status' => 'half_day'];
        $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', $payload)->assertOk()
            ->assertJsonPath('duration.break_minutes', 30)->assertJsonPath('duration.worked_minutes', 0)
            ->assertJsonPath('max_break_minutes', 30)->assertJsonPath('errors', []);
        foreach ([31, 60] as $invalid) {
            $this->post('http://attcorp.localhost:8000/attendance', [...$payload, 'break_minutes' => $invalid])->assertSessionHasErrors('break_minutes');
        }
        $this->post('http://attcorp.localhost:8000/attendance', [...$payload, 'break_minutes' => 0])->assertSessionHasNoErrors()->assertSessionHas('success');
        $short = Attendance::whereDate('date', '2026-09-08')->firstOrFail();
        $this->assertSame(30, $short->worked_minutes);
        $this->put("http://attcorp.localhost:8000/attendance/{$short->id}", [...$payload, 'break_minutes' => 10])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(20, $short->fresh()->worked_minutes);
        $this->assertSame(10, $short->fresh()->break_minutes);
        $this->put("http://attcorp.localhost:8000/attendance/{$short->id}", [...$payload, 'break_minutes' => '', 'override_confirmed' => true, 'override_reason' => 'Confirmed recorded attendance with zero net time.'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(30, $short->fresh()->break_minutes);
        $this->assertSame(0, $short->fresh()->worked_minutes);
        $this->assertFalse($short->fresh()->break_review_required);
        $schedule = WorkSchedule::firstOrFail();
        $schedule->update(['unpaid_break_minutes' => 0]);
        $this->post('http://attcorp.localhost:8000/attendance', [...$payload, 'date' => '2026-09-09', 'break_minutes' => 1])->assertSessionHasErrors('break_minutes');
    }

    public function test_employee_punches_ignore_custom_break_and_can_request_a_reduction(): void
    {
        [$full, $user, $admin] = $this->dailyBreakFixture();
        $this->actingAs($user, 'web');
        $this->travelTo(Carbon::create(2026, 9, 8, 11, 30, 0, 'Asia/Dubai'));
        $this->post('http://attcorp.localhost:8000/attendance/clock-in', ['break_minutes' => 0])->assertSessionHas('success');
        $this->travel(30)->minutes();
        $this->post('http://attcorp.localhost:8000/attendance/clock-out', ['break_minutes' => 0])->assertSessionHas('success');
        $this->tenantService->switchToTenant($this->tenant);
        $short = Attendance::whereDate('date', '2026-09-08')->firstOrFail();
        $this->assertSame(30, $short->break_minutes);
        $this->assertSame(0, $short->worked_minutes);
        $this->assertSame('half_day', $short->status);
        $this->assertFalse($short->break_review_required);
        $this->put("http://attcorp.localhost:8000/attendance/{$short->id}", ['status' => 'half_day', 'break_minutes' => 0])->assertForbidden();
        $this->post('http://attcorp.localhost:8000/attendance', ['employee_id' => $user->employee_id, 'date' => '2026-09-09', 'status' => 'half_day', 'break_minutes' => 0])->assertForbidden();
        $this->get('http://attcorp.localhost:8000/attendance?date=2026-09-08')->assertOk()
            ->assertDontSee('Break review needed')->assertSee('My Break Time Corrections')->assertSee('Request Break Time Correction')->assertDontSee('id="break-minutes-edit"', false);
        $this->post("http://attcorp.localhost:8000/attendance/{$short->id}/break-requests", [
            'requested_break_minutes' => 0, 'reason' => 'No break taken during this short visit.',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(0, $short->fresh()->worked_minutes, 'Submitting a request must not change attendance.');
        $request = AttendanceBreakRequest::latest('id')->firstOrFail();
        $this->get('http://attcorp.localhost:8000/attendance/break-requests')->assertOk()->assertSee('No break taken during this short visit.')->assertDontSee('Approve &amp; update attendance', false);
        $this->post("http://attcorp.localhost:8000/attendance/break-requests/{$request->id}/review", ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($admin, 'web');
        $this->post("http://attcorp.localhost:8000/attendance/break-requests/{$request->id}/review", ['decision' => 'approved'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(0, $short->fresh()->break_minutes);
        $this->assertSame(30, $short->fresh()->worked_minutes);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame($admin->id, $request->fresh()->reviewed_by);
        $this->assertSame(1, AuditLog::where('action', 'attendance.break_approved')->count());
        $stats = resolve(AttendanceService::class)->getDailyAttendanceStats('2026-09-08', visibleEmployeeIds: [$user->employee_id]);
        $this->assertSame(1, $stats['half_day']);
        $this->assertSame(1, $stats['present_total']);
        $matrix = resolve(AttendanceService::class)->getMonthlyAttendanceMatrix(2026, 9, visibleEmployeeIds: [$user->employee_id]);
        $this->assertSame(8.5, $matrix['matrix'][0]['total_hours']);
        $this->assertSame(2, $matrix['matrix'][0]['present_days']);
        $summary = resolve(ReportService::class)->getAttendanceSummaryReport('2026-09-07', '2026-09-08');
        $row = collect($summary['rows'])->firstWhere('employee.id', $user->employee_id);
        $this->assertSame(1, $row['half_day']);
        $this->assertNotNull($row['rate']);
        $this->get('http://attcorp.localhost:8000/reports/attendance?start_date=2026-09-07&end_date=2026-09-08')->assertOk();
        $this->travelBack();
    }

    public function test_break_requests_enforce_ownership_limits_privacy_and_rejection_rules(): void
    {
        [$record, $user, $admin] = $this->dailyBreakFixture();
        $other = resolve(AttendanceService::class)->logManualAttendance([
            'employee_id' => $admin->employee_id, 'date' => '2026-09-08',
            'clock_in' => '09:00', 'clock_out' => '18:00', 'status' => 'present',
        ]);
        $this->actingAs($user, 'web');
        $url = "http://attcorp.localhost:8000/attendance/{$record->id}/break-requests";
        $this->post("http://attcorp.localhost:8000/attendance/{$other->id}/break-requests", ['requested_break_minutes' => 0, 'reason' => 'Not mine'])->assertForbidden();
        foreach ([60, 61, -1, '1.5'] as $invalid) {
            $this->post($url, ['requested_break_minutes' => $invalid, 'reason' => 'Invalid deduction'])->assertSessionHasErrors('requested_break_minutes');
        }
        $this->post($url, ['requested_break_minutes' => 10, 'reason' => '   '])->assertSessionHasErrors('reason');
        $this->post($url, ['requested_break_minutes' => 20, 'reason' => 'Only twenty minutes of break.'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $request = AttendanceBreakRequest::firstOrFail();
        $this->post($url, ['requested_break_minutes' => 0, 'reason' => 'Duplicate request'])->assertSessionHas('error');
        $this->assertSame(1, AttendanceBreakRequest::count());
        AttendanceBreakRequest::create(['attendance_id' => $other->id, 'employee_id' => $admin->employee_id,
            'requested_by' => $admin->id, 'requested_break_minutes' => 0, 'reason' => 'Private request from another employee', 'status' => 'pending']);
        $this->get('http://attcorp.localhost:8000/attendance/break-requests')->assertOk()->assertSee('Only twenty minutes of break.')->assertDontSee('Private request from another employee')->assertDontSee('Reject request');
        $user->update(['employee_id' => null]);
        $this->actingAs($user->fresh(), 'web');
        $this->get('http://attcorp.localhost:8000/attendance/break-requests')->assertOk()->assertDontSee('Only twenty minutes of break.');
        $this->post($url, ['requested_break_minutes' => 0, 'reason' => 'Unlinked account'])->assertForbidden();
        $this->actingAs($admin, 'web');
        $this->get('http://attcorp.localhost:8000/attendance/break-requests')->assertOk()->assertSee('Private request from another employee')->assertSee('Approve &amp; update attendance', false);
        $reviewUrl = "http://attcorp.localhost:8000/attendance/break-requests/{$request->id}/review";
        $this->post($reviewUrl, ['decision' => 'rejected'])->assertSessionHasErrors('review_notes');
        $this->post($reviewUrl, ['decision' => 'rejected', 'review_notes' => 'Supervisor confirmed the full break.'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertSame(60, $record->fresh()->break_minutes);
        $this->assertSame(480, $record->fresh()->worked_minutes);
        $this->assertSame(1, AuditLog::where('action', 'attendance.break_rejected')->count());
        $this->post($reviewUrl, ['decision' => 'approved'])->assertSessionHas('error');
    }

    public function test_break_approval_rejects_stale_entries_and_locked_periods_but_allows_rejection(): void
    {
        [$record, $user, $admin] = $this->dailyBreakFixture();
        $this->actingAs($user, 'web');
        $url = "http://attcorp.localhost:8000/attendance/{$record->id}/break-requests";
        $this->post($url, ['requested_break_minutes' => 20, 'reason' => 'Shorter break'])->assertSessionHas('success');
        $request = AttendanceBreakRequest::firstOrFail();
        $reviewUrl = "http://attcorp.localhost:8000/attendance/break-requests/{$request->id}/review";
        $this->actingAs($admin, 'web');
        $this->put("http://attcorp.localhost:8000/attendance/{$record->id}", ['clock_in' => '09:00', 'clock_out' => '19:00', 'status' => 'present', 'break_minutes' => 60])->assertSessionHas('success');
        $this->post($reviewUrl, ['decision' => 'approved'])->assertSessionHas('error');
        $this->assertStringContainsString('changed after', (string) session('error'));
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(540, $record->fresh()->worked_minutes);
        $record->update(['is_finalized' => true]);
        $this->post($reviewUrl, ['decision' => 'approved'])->assertSessionHas('error');
        $this->actingAs($user, 'web');
        $this->post($url, ['requested_break_minutes' => 0, 'reason' => 'Finalized day'])->assertSessionHas('error');
        $record->update(['is_finalized' => false]);
        Payroll::create(['month' => 9, 'year' => 2026, 'status' => 'paid', 'total_employees' => 1, 'total_gross' => 0, 'total_deductions' => 0, 'total_net' => 0])->delete();
        $this->post($url, ['requested_break_minutes' => 0, 'reason' => 'Locked month'])->assertSessionHas('error');
        $this->actingAs($admin, 'web');
        $this->post($reviewUrl, ['decision' => 'approved'])->assertSessionHas('error');
        $this->post($reviewUrl, ['decision' => 'rejected', 'review_notes' => 'Outdated request; month is locked.'])->assertSessionHas('success');
        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertSame(60, $record->fresh()->break_minutes);
    }

    public function test_break_approval_uses_captured_limit_and_recalculates_status_and_overtime(): void
    {
        [$record, $user, $admin] = $this->dailyBreakFixture();
        $this->put("http://attcorp.localhost:8000/attendance/{$record->id}", [
            'clock_in' => '09:00', 'clock_out' => '13:30', 'status' => 'half_day', 'break_minutes' => 60,
        ])->assertSessionHas('success');
        $this->actingAs($user, 'web');
        $this->post("http://attcorp.localhost:8000/attendance/{$record->id}/break-requests", ['requested_break_minutes' => 0, 'reason' => 'No break on this day.'])->assertSessionHas('success');
        $request = AttendanceBreakRequest::firstOrFail();
        WorkSchedule::where('id', $record->work_schedule_id)->update(['unpaid_break_minutes' => 90]);
        $this->actingAs($admin, 'web');
        $this->post("http://attcorp.localhost:8000/attendance/break-requests/{$request->id}/review", ['decision' => 'approved'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(60, $record->fresh()->scheduled_break_minutes);
        $this->assertSame(270, $record->fresh()->worked_minutes);
        $this->assertSame('present', $record->fresh()->status);
        $full = resolve(AttendanceService::class)->logManualAttendance([
            'employee_id' => $user->employee_id, 'date' => '2026-09-08', 'clock_in' => '09:00', 'clock_out' => '18:00', 'status' => 'present',
            'break_minutes' => 60,
        ]);
        $this->actingAs($user, 'web');
        $this->post("http://attcorp.localhost:8000/attendance/{$full->id}/break-requests", ['requested_break_minutes' => 20, 'reason' => 'Twenty minute break.'])->assertSessionHas('success');
        $fullRequest = AttendanceBreakRequest::latest('id')->firstOrFail();
        $this->actingAs($admin, 'web');
        $this->post("http://attcorp.localhost:8000/attendance/break-requests/{$fullRequest->id}/review", ['decision' => 'approved'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(520, $full->fresh()->worked_minutes);
        $this->assertSame(40, $full->fresh()->overtime_minutes);
    }

    public function test_custom_break_corrections_keep_finalized_and_paid_periods_locked(): void
    {
        [$record, $user, $admin] = $this->dailyBreakFixture();
        $url = "http://attcorp.localhost:8000/attendance/{$record->id}";
        $payload = ['clock_in' => '09:00', 'clock_out' => '18:00', 'status' => 'present', 'break_minutes' => 0];
        $record->update(['is_finalized' => true]);
        $this->put($url, $payload)->assertSessionHas('error');
        $this->assertSame(60, $record->fresh()->break_minutes);
        $record->update(['is_finalized' => false]);
        Payroll::create(['month' => 9, 'year' => 2026, 'status' => 'paid', 'total_employees' => 1, 'total_gross' => 0, 'total_deductions' => 0, 'total_net' => 0])->delete();
        $this->put($url, $payload)->assertSessionHas('error');
        $this->assertSame(60, $record->fresh()->break_minutes);
    }

    public function test_daily_break_migration_preserves_legacy_totals_and_locked_periods(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $migration = require database_path('migrations/tenant/2026_10_04_000003_add_daily_break_review.php');
        $migration->down();
        $schedule = WorkSchedule::firstOrFail();
        $base = ['employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'status' => 'half_day', 'clock_in' => '10:30', 'clock_out' => '11:45',
            'worked_minutes' => 15, 'payable_minutes' => 15, 'break_minutes' => 60, 'total_hours' => 0.25];
        $open = Attendance::create([...$base, 'date' => '2026-10-01']);
        $finalized = Attendance::create([...$base, 'date' => '2026-10-02', 'is_finalized' => true]);
        $paid = Attendance::create([...$base, 'date' => '2026-09-07']);
        Payroll::create(['month' => 9, 'year' => 2026, 'status' => 'paid', 'total_employees' => 1, 'total_gross' => 0, 'total_deductions' => 0, 'total_net' => 0])->delete();
        $migration->up();
        $this->assertTrue($open->fresh()->break_review_required);
        $this->assertSame(15, $open->fresh()->worked_minutes);
        $this->assertSame(60, $open->fresh()->break_minutes);
        $this->assertSame(540, $open->fresh()->scheduled_shift_minutes);
        $this->assertSame('0.25', $open->fresh()->total_hours);
        $this->assertFalse($finalized->fresh()->break_review_required);
        $this->assertFalse($paid->fresh()->break_review_required);
        $this->assertSame(0, AttendanceBreakRequest::count());
        $open->update(['break_minutes' => 0, 'worked_minutes' => 75, 'total_hours' => 1.25, 'break_review_required' => false]);
        $migration->up();
        $this->assertSame(0, $open->fresh()->break_minutes, 'Retry must preserve a reviewed daily deduction.');
        $this->assertFalse($open->fresh()->break_review_required);
    }

    public function test_simplification_migration_preserves_recorded_and_locked_totals_and_resolves_only_open_pending_entries(): void
    {
        [$saved, $user, $admin] = $this->dailyBreakFixture();
        $saved->update(['break_review_required' => true]);
        $schedule = WorkSchedule::firstOrFail();
        $base = ['employee_id' => $user->employee_id, 'work_schedule_id' => $schedule->id,
            'clock_in' => '11:30', 'clock_out' => '12:00', 'status' => 'late',
            'scheduled_break_minutes' => 60, 'scheduled_shift_minutes' => 540, 'break_review_required' => true];
        $pending = Attendance::create([...$base, 'date' => '2026-09-08']);
        $locked = Attendance::create([...$base, 'date' => '2026-09-09', 'is_finalized' => true]);
        $paid = Attendance::create([...$base, 'date' => '2026-08-31']);
        Payroll::create(['month' => 8, 'year' => 2026, 'status' => 'paid', 'total_employees' => 1, 'total_gross' => 0, 'total_deductions' => 0, 'total_net' => 0])->delete();
        $request = AttendanceBreakRequest::create(['attendance_id' => $saved->id, 'employee_id' => $user->employee_id,
            'requested_by' => $user->id, 'requested_break_minutes' => 10, 'reason' => 'Historical pending request', 'status' => 'pending']);
        $migration = require database_path('migrations/tenant/2026_10_04_000004_simplify_daily_attendance_breaks.php');
        $migration->up();
        $this->assertSame(60, $saved->fresh()->break_minutes);
        $this->assertSame(480, $saved->fresh()->worked_minutes);
        $this->assertFalse($saved->fresh()->break_review_required);
        $this->assertSame(30, $pending->fresh()->break_minutes);
        $this->assertSame(0, $pending->fresh()->worked_minutes);
        $this->assertSame('half_day', $pending->fresh()->status);
        $this->assertNull($locked->fresh()->worked_minutes);
        $this->assertNull($paid->fresh()->worked_minutes);
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame(1, AttendanceBreakRequest::count());
        $this->assertSame(1, AuditLog::where('action', 'attendance.break_default_applied')->count());
        $migration->up();
        $this->assertSame(1, AuditLog::where('action', 'attendance.break_default_applied')->count());
        $this->assertSame(0, Attendance::where('break_review_required', true)->count());
    }

    /**
     * Test employee self-service clock-in and clock-out.
     */
    public function test_employee_can_clock_in_and_clock_out(): void
    {
        // Keep this same-day punch test independent of the real clock crossing local midnight.
        $this->travelTo(Carbon::parse('2026-09-07 09:00:00', 'Asia/Dubai'));
        $this->post('http://attcorp.localhost:8000/login', [
            'email' => 'admin@attcorp.test',
            'password' => 'Password@123',
        ]);

        // 1. Clock In
        $inResponse = $this->post('http://attcorp.localhost:8000/attendance/clock-in', [
            'notes' => 'On-site Dubai office',
        ]);
        $inResponse->assertStatus(302);
        $this->assertNull(session('error'), (string) session('error'));
        $inResponse->assertSessionHas('success');

        $this->tenantService->switchToTenant($this->tenant);
        $attendance = Attendance::where('employee_id', $this->employee->id)->whereDate('date', now()->toDateString())->first();

        $this->assertNotNull($attendance);
        $this->assertNotNull($attendance->clock_in);
        $this->assertNotNull($attendance->work_schedule_id);
        $this->assertNull($attendance->clock_out);
        $this->assertEquals('On-site Dubai office', $attendance->notes);

        // 2. Prevent duplicate clock-in on same day
        $dupResponse = $this->post('http://attcorp.localhost:8000/attendance/clock-in');
        $dupResponse->assertStatus(302);
        $dupResponse->assertSessionHas('error');

        // 3. Clock Out
        $this->travel(5)->minutes();
        $outResponse = $this->post('http://attcorp.localhost:8000/attendance/clock-out', [
            'notes' => 'Completed day shift',
        ]);
        $outResponse->assertStatus(302);
        $this->assertNull(session('error'), (string) session('error'));
        $outResponse->assertSessionHas('success');

        $attendance->refresh();
        $this->assertNotNull($attendance->clock_out);
        $this->assertEquals('Completed day shift', $attendance->notes);

        $repeatResponse = $this->post('http://attcorp.localhost:8000/attendance/clock-out');
        $repeatResponse->assertSessionHas('error');

        $attendance->refresh();
        $this->assertEquals('Completed day shift', $attendance->notes);
        $this->assertSame(1, AuditLog::where('action', 'attendance.clock_in')->count());
        $this->assertSame(1, AuditLog::where('action', 'attendance.clock_out')->count());
        $this->assertSame(1, AttendancePunch::where('event_type', 'clock_in')->count());
        $this->assertSame(1, AttendancePunch::where('event_type', 'clock_out')->count());
    }

    public function test_employee_cannot_clock_out_without_clocking_in(): void
    {
        $this->post('http://attcorp.localhost:8000/login', [
            'email' => 'admin@attcorp.test',
            'password' => 'Password@123',
        ]);

        $response = $this->post('http://attcorp.localhost:8000/attendance/clock-out');

        $response->assertStatus(302);
        $response->assertSessionHas('error');

        $this->tenantService->switchToTenant($this->tenant);
        $this->assertSame(0, Attendance::count());
    }

    /**
     * Test HR manual attendance logging and updating.
     */
    public function test_hr_can_log_manual_attendance_and_update(): void
    {
        $this->post('http://attcorp.localhost:8000/login', [
            'email' => 'admin@attcorp.test',
            'password' => 'Password@123',
        ]);

        $yesterday = '2026-09-29'; // A scheduled Tuesday, independent of the test runner's date.

        // 1. Store manual attendance
        $storeResponse = $this->post('http://attcorp.localhost:8000/attendance', [
            'employee_id' => $this->employee->id,
            'date' => $yesterday,
            'clock_in' => '09:00',
            'clock_out' => '18:00',
            'status' => 'present',
            'notes' => 'Manual entry verified',
        ]);

        $storeResponse->assertStatus(302);
        $storeResponse->assertSessionHas('success');

        $this->tenantService->switchToTenant($this->tenant);
        $record = Attendance::where('employee_id', $this->employee->id)->whereDate('date', $yesterday)->first();
        $this->assertNotNull($record);
        $this->assertEquals('present', $record->status);
        $this->assertEquals(8.00, (float) $record->total_hours);
        $this->assertSame(480, $record->worked_minutes);
        $this->assertSame(60, $record->break_minutes);
        $this->assertSame(0, $record->overtime_minutes);

        // 2. Update attendance record
        $updateResponse = $this->put("http://attcorp.localhost:8000/attendance/{$record->id}", [
            'clock_in' => '09:30',
            'clock_out' => '18:00',
            'break_minutes' => 60,
            'status' => 'late',
            'notes' => 'Approved late entry',
        ]);

        $updateResponse->assertStatus(302);
        $updateResponse->assertSessionHas('success');

        $record->refresh();
        $this->assertEquals('late', $record->status);
        $this->assertEquals(7.50, (float) $record->total_hours);
        $this->assertSame(450, $record->worked_minutes);
        $this->assertSame(60, $record->break_minutes);
        $this->assertSame(1, AuditLog::where('action', 'attendance.manual_create')->count());
        $this->assertSame(1, AuditLog::where('action', 'attendance.manual_update')->count());

        // 3. Delete attendance record (Soft delete)
        $deleteResponse = $this->delete("http://attcorp.localhost:8000/attendance/{$record->id}");
        $deleteResponse->assertStatus(302);
        $deleteResponse->assertSessionHas('success');

        $this->tenantService->switchToTenant($this->tenant);
        $this->assertNull(Attendance::find($record->id));
        $this->assertNotNull(Attendance::withTrashed()->find($record->id));
        $this->assertSame(1, AuditLog::where('action', 'attendance.delete')->count());
    }

    public function test_standard_employee_can_view_only_self_and_cannot_log_manual_attendance(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $role = Role::where('name', 'Employee')->firstOrFail();
        $employee = Employee::create([
            'employee_code' => 'EMP-ATT-002',
            'first_name' => 'Standard',
            'last_name' => 'Employee',
            'email' => 'employee@attcorp.test',
            'joining_date' => now()->subMonth()->toDateString(),
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'reporting_manager_id' => $this->employee->id,
        ]);
        User::create([
            'employee_id' => $employee->id,
            'name' => 'Standard Employee',
            'email' => 'employee@attcorp.test',
            'password' => 'EmployeeSecure@2026',
            'role_id' => $role->id,
            'is_active' => true,
        ]);

        $this->post('http://attcorp.localhost:8000/login', [
            'email' => 'employee@attcorp.test',
            'password' => 'EmployeeSecure@2026',
        ]);

        $this->get('http://attcorp.localhost:8000/attendance')
            ->assertOk()
            ->assertSee('Standard Employee')
            ->assertDontSee($this->employee->full_name)
            ->assertSee('My Break Time Corrections')
            ->assertDontSee('Log Attendance (Manual)')
            ->assertDontSee('Work Schedules');

        $this->get('http://attcorp.localhost:8000/attendance?view=monthly&year=2026&month=9')
            ->assertOk()->assertSee('Standard Employee')->assertDontSee($this->employee->full_name)
            ->assertDontSee('manualAttendanceModal')->assertDontSee('Log Attendance (Manual)');
        $this->get('http://attcorp.localhost:8000/attendance/manual')->assertForbidden();
        $this->get('http://attcorp.localhost:8000/attendance/schedules')->assertForbidden();

        $this->post('http://attcorp.localhost:8000/attendance', [
            'employee_id' => $this->employee->id,
            'date' => now()->toDateString(),
            'status' => 'present',
        ])->assertForbidden();
        $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', [
            'employee_id' => $employee->id, 'date' => '2026-09-07', 'status' => 'present',
        ])->assertForbidden();
    }

    /**
     * Test monthly sheet view and matrix rendering.
     */
    public function test_can_view_monthly_attendance_sheet(): void
    {
        $this->post('http://attcorp.localhost:8000/login', [
            'email' => 'admin@attcorp.test',
            'password' => 'Password@123',
        ]);

        $this->get('http://attcorp.localhost:8000/attendance/sheet?year=2026&month=8')
            ->assertRedirect('http://attcorp.localhost:8000/attendance?year=2026&month=8&view=monthly');
        $response = $this->get('http://attcorp.localhost:8000/attendance?view=monthly&year=2026&month=8');
        $response->assertStatus(200);
        $response->assertSee('Attendance records')->assertSee('Monthly Sheet Matrix')->assertSee('Log Attendance (Manual)');
    }

    public function test_admin_can_create_and_effectively_assign_work_schedule(): void
    {
        $this->post('http://attcorp.localhost:8000/login', [
            'email' => 'admin@attcorp.test',
            'password' => 'Password@123',
        ]);
        $this->get('http://attcorp.localhost:8000/attendance/schedules')
            ->assertOk()
            ->assertSee('Work Schedules');

        $this->post('http://attcorp.localhost:8000/attendance/schedules', [
            'name' => 'Dubai Operations',
            'timezone' => 'Asia/Dubai',
            'shift_start' => '08:00',
            'shift_end' => '17:00',
            'working_days' => [1, 2, 3, 4, 5, 6],
            'grace_minutes' => 10,
            'standard_day_minutes' => 999,
            'half_day_mode' => 'auto',
            'half_day_minutes' => 999,
            'unpaid_break_minutes' => 60,
            'overtime_mode' => 'auto',
            'overtime_after_minutes' => 999,
            'is_default' => '0',
            'is_active' => '1',
        ])->assertSessionHas('success');

        $this->tenantService->switchToTenant($this->tenant);
        $schedule = WorkSchedule::where('name', 'Dubai Operations')->firstOrFail();
        $this->assertSame(480, $schedule->standard_day_minutes);
        $this->assertSame(240, $schedule->half_day_minutes);
        $this->assertSame(480, $schedule->overtime_after_minutes);

        $this->put("http://attcorp.localhost:8000/attendance/schedules/{$schedule->id}", [
            'name' => 'Dubai Operations',
            'timezone' => 'Asia/Dubai',
            'shift_start' => '08:00',
            'shift_end' => '17:00',
            'working_days' => [1, 2, 3, 4, 5, 6],
            'grace_minutes' => 10,
            'half_day_mode' => 'auto',
            'half_day_minutes' => 999,
            'unpaid_break_minutes' => 30,
            'overtime_mode' => 'auto',
            'overtime_after_minutes' => 999,
            'is_default' => '0',
            'is_active' => '1',
        ])->assertSessionHas('success');
        $this->assertSame(510, $schedule->fresh()->standard_day_minutes);
        $this->assertSame(255, $schedule->fresh()->half_day_minutes);
        $this->assertSame(510, $schedule->fresh()->overtime_after_minutes);

        $customSchedule = [
            'name' => 'Dubai Operations',
            'timezone' => 'Asia/Dubai',
            'shift_start' => '08:00',
            'shift_end' => '17:00',
            'working_days' => [1, 2, 3, 4, 5, 6],
            'grace_minutes' => 10,
            'half_day_mode' => 'custom',
            'half_day_minutes' => 300,
            'unpaid_break_minutes' => 30,
            'overtime_mode' => 'custom',
            'overtime_after_minutes' => 600,
            'is_default' => '0',
            'is_active' => '1',
        ];
        $this->put("http://attcorp.localhost:8000/attendance/schedules/{$schedule->id}", $customSchedule)
            ->assertSessionHas('success');
        $this->assertSame(300, $schedule->fresh()->half_day_minutes);

        $customSchedule['shift_end'] = '18:00';
        $this->put("http://attcorp.localhost:8000/attendance/schedules/{$schedule->id}", $customSchedule)
            ->assertSessionHas('success');
        $this->assertSame(570, $schedule->fresh()->standard_day_minutes);
        $this->assertSame(600, $schedule->fresh()->overtime_after_minutes);

        $customSchedule['overtime_after_minutes'] = null;
        $this->put("http://attcorp.localhost:8000/attendance/schedules/{$schedule->id}", $customSchedule)
            ->assertSessionHasErrors('overtime_after_minutes');
        $customSchedule['overtime_after_minutes'] = 600;

        $customSchedule['half_day_minutes'] = 570;
        $this->put("http://attcorp.localhost:8000/attendance/schedules/{$schedule->id}", $customSchedule)
            ->assertSessionHasErrors('half_day_minutes');
        $this->assertSame(300, $schedule->fresh()->half_day_minutes);

        $customSchedule['half_day_minutes'] = 300;
        $customSchedule['overtime_mode'] = 'auto';
        unset($customSchedule['overtime_after_minutes']);
        $this->put("http://attcorp.localhost:8000/attendance/schedules/{$schedule->id}", $customSchedule)
            ->assertSessionHas('success');
        $this->assertSame(570, $schedule->fresh()->overtime_after_minutes);

        $this->post('http://attcorp.localhost:8000/attendance/schedule-assignments', [
            'employee_id' => $this->employee->id,
            'work_schedule_id' => $schedule->id,
            'effective_from' => '2026-10-01',
        ])->assertSessionHas('success');

        $this->assertTrue(EmployeeWorkSchedule::where('employee_id', $this->employee->id)
            ->where('work_schedule_id', $schedule->id)
            ->exists());
    }

    public function test_clock_out_includes_exact_half_day_limit_and_preserves_lateness_above_it(): void
    {
        $this->post('http://attcorp.localhost:8000/login', [
            'email' => 'admin@attcorp.test',
            'password' => 'Password@123',
        ]);

        foreach ([[6, 9, 299, 'half_day'], [7, 9, 300, 'half_day'], [8, 10, 301, 'late']] as [$day, $hour, $minutes, $status]) {
            $this->travelTo(Carbon::create(2026, 10, $day, $hour, 0, 0, 'Asia/Dubai'));
            $this->post('http://attcorp.localhost:8000/attendance/clock-in')
                ->assertSessionHas('success')->assertSessionMissing('error');
            // A verified daily deduction isolates the half-day boundary from daily break deduction.
            $this->tenantService->switchToTenant($this->tenant);
            Attendance::whereDate('date', sprintf('2026-10-%02d', $day))->update(['break_minutes' => 60]);
            $this->travel($minutes)->minutes();
            $this->post('http://attcorp.localhost:8000/attendance/clock-out')
                ->assertSessionHas('success')->assertSessionMissing('error');

            $this->tenantService->switchToTenant($this->tenant);
            $record = Attendance::where('employee_id', $this->employee->id)
                ->whereDate('date', sprintf('2026-10-%02d', $day))->firstOrFail();
            $this->assertSame($status, $record->status);
            $this->assertSame($minutes - 60, $record->worked_minutes);
            $this->assertSame(60, $record->break_minutes);
        }

        $this->travelBack();
    }

    public function test_clock_out_excludes_breaks_from_worked_time_and_overtime(): void
    {
        $this->post('http://attcorp.localhost:8000/login', [
            'email' => 'admin@attcorp.test',
            'password' => 'Password@123',
        ]);

        foreach ([[12, 540, 480, 60, 0], [13, 570, 510, 60, 30], [14, 30, 0, 30, 0]] as [$day, $elapsed, $worked, $break, $overtime]) {
            $this->travelTo(Carbon::create(2026, 10, $day, 9, 0, 0, 'Asia/Dubai'));
            $this->post('http://attcorp.localhost:8000/attendance/clock-in')
                ->assertSessionHas('success')->assertSessionMissing('error');
            $this->travel($elapsed)->minutes();
            $this->post('http://attcorp.localhost:8000/attendance/clock-out')
                ->assertSessionHas('success')->assertSessionMissing('error');

            $this->tenantService->switchToTenant($this->tenant);
            $record = Attendance::where('employee_id', $this->employee->id)
                ->whereDate('date', sprintf('2026-10-%02d', $day))->firstOrFail();
            $this->assertSame($worked, $record->worked_minutes);
            $this->assertSame($worked, $record->payable_minutes);
            $this->assertSame($break, $record->break_minutes);
            $this->assertSame($overtime, $record->overtime_minutes);
            $this->assertSame($worked === null, $record->break_review_required);
            if ($worked === null) {
                $this->assertNull($record->total_hours);
                $this->assertSame($elapsed, $record->recorded_minutes);
            } else {
                $this->assertEquals(round($worked / 60, 2), (float) $record->total_hours);
            }
        }
        $this->travelBack();
    }

    public function test_manual_corrections_recalculate_overtime_and_clear_incomplete_durations(): void
    {
        $this->post('http://attcorp.localhost:8000/login', [
            'email' => 'admin@attcorp.test',
            'password' => 'Password@123',
        ]);
        $this->tenantService->switchToTenant($this->tenant);
        $schedule = WorkSchedule::where('is_default', true)->firstOrFail();
        $schedule->update(['overtime_after_minutes' => 510]);
        $date = '2026-09-29';
        $payload = [
            'employee_id' => $this->employee->id,
            'date' => $date,
            'clock_in' => '09:00',
            'clock_out' => '19:00',
            'status' => 'present',
        ];
        $this->post('http://attcorp.localhost:8000/attendance', $payload)->assertSessionHas('success');
        $this->tenantService->switchToTenant($this->tenant);
        $record = Attendance::where('employee_id', $this->employee->id)->whereDate('date', $date)->firstOrFail();
        $this->assertSame($schedule->id, $record->work_schedule_id);
        $this->assertSame(540, $record->worked_minutes);
        $this->assertSame(30, $record->overtime_minutes);

        $payload['clock_out'] = '18:00';
        $this->post('http://attcorp.localhost:8000/attendance', $payload)->assertSessionHas('success');
        $record->refresh();
        $this->assertSame(480, $record->worked_minutes);
        $this->assertSame(60, $record->break_minutes);
        $this->assertSame(0, $record->overtime_minutes);

        $this->put("http://attcorp.localhost:8000/attendance/{$record->id}", [
            'clock_in' => '09:00', 'clock_out' => '19:00', 'status' => 'present',
        ])->assertSessionHas('success');
        $record->refresh();
        $this->assertSame(540, $record->worked_minutes);
        $this->assertSame(30, $record->overtime_minutes);

        $this->put("http://attcorp.localhost:8000/attendance/{$record->id}", [
            'clock_in' => '09:00', 'clock_out' => null, 'status' => 'present',
            'override_confirmed' => true, 'override_reason' => 'Missing departure time; HR verified attendance from the paper register.',
        ])->assertSessionHas('success');
        $record->refresh();
        $this->assertNull($record->worked_minutes);
        $this->assertNull($record->total_hours);
        $this->assertNull($record->break_minutes);
        $this->assertNull($record->overtime_minutes);

        $schedule->update(['unpaid_break_minutes' => 0]);
        $this->put("http://attcorp.localhost:8000/attendance/{$record->id}", [
            'clock_in' => '09:00', 'clock_out' => '18:00', 'status' => 'present',
        ])->assertSessionHas('success');
        $record->refresh();
        $this->assertSame(480, $record->worked_minutes);
        $this->assertSame(60, $record->break_minutes, 'Schedule edits must not replace a recorded daily break.');
        $this->put("http://attcorp.localhost:8000/attendance/{$record->id}", [
            'clock_in' => '09:00', 'clock_out' => '18:00', 'status' => 'present',
            'break_minutes' => 0,
        ])->assertSessionHas('success');
        $record->refresh();
        $this->assertSame(540, $record->worked_minutes);
        $this->assertSame(0, $record->break_minutes);
        $this->assertSame(30, $record->overtime_minutes);
    }

    public function test_edit_attendance_loads_latest_saved_exception_reason_and_preserves_failed_input(): void
    {
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        $payload = [
            'employee_id' => $this->employee->id, 'date' => '2026-09-14',
            'status' => 'late', 'clock_in' => '09:00', 'clock_out' => '18:00',
            'override_confirmed' => true, 'override_reason' => 'Verified "off-site" work <from register>',
        ];
        $this->post('http://attcorp.localhost:8000/attendance', $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
        $record = Attendance::firstOrFail();
        $service = resolve(AttendanceService::class);
        $this->assertSame([$record->id => $payload['override_reason']], $service->savedExceptionReasons([$record->id]));
        $page = $this->get('http://attcorp.localhost:8000/attendance?date=2026-09-14')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame($payload['override_reason'], $xpath->evaluate('string(//button[@data-id="'.$record->id.'"]/@data-exception-reason)'));

        $url = "http://attcorp.localhost:8000/attendance/{$record->id}";
        $payload['override_reason'] = 'Updated reason reviewed by HR';
        $this->put($url, $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([$record->id => $payload['override_reason']], $service->savedExceptionReasons([$record->id]));
        $this->from('http://attcorp.localhost:8000/attendance?date=2026-09-14')->put($url, [
            ...$payload, 'attendance_form' => 'edit', 'attendance_id' => $record->id,
            'override_confirmed' => false, 'override_reason' => 'Unsaved replacement reason',
        ])->assertSessionHasErrors('status');
        $page = $this->get('http://attcorp.localhost:8000/attendance?date=2026-09-14')->assertOk();
        @$document->loadHTML($page->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame('Unsaved replacement reason', $xpath->evaluate('string(//textarea[@id="edit-override-reason"])'));
        $this->assertSame($payload['override_reason'], $xpath->evaluate('string(//form[@id="editAttendanceForm"]//div[contains(@class,"attendance-review")]/@data-saved-reason)'));

        // Record-scoped lookup must not fetch another employee/date's reason.
        $other = Attendance::create(['employee_id' => $this->employee->id, 'date' => '2026-09-15', 'status' => 'absent']);
        $this->assertSame([], $service->savedExceptionReasons([$other->id]));
        $this->put($url, [...$payload, 'status' => 'present'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([$record->id => null], $service->savedExceptionReasons([$record->id]));
        $this->assertSame('Updated reason reviewed by HR', AuditLog::where('action', 'attendance.manual_update')->orderBy('id')->firstOrFail()->new_values['status_review']['override_reason']);
    }

    public function test_manual_review_accepts_matching_entries_for_all_six_statuses(): void
    {
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        LeaveRequest::create([
            'employee_id' => $this->employee->id, 'leave_type_id' => LeaveType::firstOrFail()->id,
            'start_date' => '2026-09-11', 'end_date' => '2026-09-11', 'total_days' => 1,
            'status' => 'approved', 'reason' => 'Approved day off', 'chargeable_dates' => ['2026-09-11'],
        ]);
        foreach ([
            ['2026-09-07', 'present', '09:00', '18:00'],
            ['2026-09-08', 'late', '09:16', '18:00'],
            ['2026-09-09', 'half_day', '09:00', '14:00'],
            ['2026-09-10', 'absent', null, null],
            ['2026-09-11', 'on_leave', null, null],
            ['2026-09-13', 'holiday', null, null],
        ] as [$date, $status, $in, $out]) {
            $payload = ['employee_id' => $this->employee->id, 'date' => $date, 'status' => $status, 'clock_in' => $in, 'clock_out' => $out,
                'break_minutes' => 60];
            $before = Attendance::count();
            $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', $payload)
                ->assertOk()->assertJsonPath('errors', [])->assertJsonPath('warnings', []);
            $this->assertSame($before, Attendance::count(), 'Review must not create attendance.');
            $this->post('http://attcorp.localhost:8000/attendance', $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
            $record = Attendance::whereDate('date', $date)->firstOrFail();
            $this->assertSame($status, $record->status);
        }
        $this->assertSame(6, AuditLog::where('action', 'attendance.manual_create')->count());
        $audit = AuditLog::where('action', 'attendance.manual_create')->latest('id')->firstOrFail();
        $this->assertFalse($audit->new_values['status_review']['override_confirmed']);
        $this->assertNull($audit->new_values['status_review']['override_reason']);
        $this->assertNotNull($audit->user_id);
        $duplicate = $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', [
            'employee_id' => $this->employee->id, 'date' => '2026-09-07', 'status' => 'present', 'clock_in' => '09:00', 'clock_out' => '18:00',
        ])->assertOk();
        $this->assertContains('Attendance already exists for this employee and date. Use Edit to correct it.', $duplicate->json('errors'));
    }

    public function test_manual_status_mismatches_require_confirmation_and_reason_and_are_audited_on_create_and_edit(): void
    {
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        foreach ([
            ['2026-09-07', 'present', '09:16', '18:00', 'late'],
            ['2026-09-07', 'late', '09:00', '18:00', 'present'],
            ['2026-09-07', 'half_day', '09:00', '18:00', 'present'],
            ['2026-09-07', 'present', '09:00', '14:00', 'half_day'],
            ['2026-09-07', 'holiday', null, null, null],
            ['2026-09-13', 'absent', null, null, 'holiday'],
            ['2026-09-13', 'present', '09:00', '18:00', 'present'],
            ['2026-09-07', 'present', null, null, null],
            ['2026-09-07', 'late', '09:00', null, null],
            ['2026-09-07', 'present', '09:00', '09:30', 'half_day'],
        ] as [$date, $status, $in, $out, $suggestion]) {
            $payload = ['employee_id' => $this->employee->id, 'date' => $date, 'status' => $status, 'clock_in' => $in, 'clock_out' => $out,
                'break_minutes' => $out === '09:30' ? 0 : 60];
            $review = $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', $payload)
                ->assertOk()->assertJsonPath('errors', [])->assertJsonPath('suggested_status', $suggestion);
            $this->assertNotEmpty($review->json('warnings'));
            $this->post('http://attcorp.localhost:8000/attendance', $payload)->assertSessionHasErrors('status');
            $this->assertSame(0, Attendance::count());
        }
        $this->assertSame(0, AuditLog::where('action', 'attendance.manual_create')->count());
        $payload = ['employee_id' => $this->employee->id, 'date' => '2026-09-07', 'status' => 'late', 'clock_in' => '09:00', 'clock_out' => '18:00'];
        $this->post('http://attcorp.localhost:8000/attendance', [...$payload, 'override_confirmed' => true])
            ->assertSessionHasErrors('override_reason');
        $this->post('http://attcorp.localhost:8000/attendance', [...$payload, 'override_reason' => 'Checked paper register'])
            ->assertSessionHasErrors('status');
        $this->from('http://attcorp.localhost:8000/attendance')->post('http://attcorp.localhost:8000/attendance', [
            ...$payload, 'attendance_form' => 'create', 'override_confirmed' => true, 'override_reason' => '   ',
        ])->assertSessionHasErrors('override_reason');
        $this->get('http://attcorp.localhost:8000/attendance')->assertOk()->assertSee('Reason for exception');

        $payload['override_confirmed'] = true;
        $payload['override_reason'] = 'HR verified a late return after approved off-site work.';
        $this->post('http://attcorp.localhost:8000/attendance', $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
        $record = Attendance::firstOrFail();
        $this->assertSame('late', $record->status);
        $audit = AuditLog::where('action', 'attendance.manual_create')->firstOrFail();
        $this->assertTrue($audit->new_values['status_review']['override_confirmed']);
        $this->assertSame($payload['override_reason'], $audit->new_values['status_review']['override_reason']);
        $this->assertSame('present', $audit->new_values['status_review']['suggested_status']);
        $this->assertSame(480, $audit->new_values['worked_minutes']);

        $edit = ['status' => 'half_day', 'clock_in' => '09:00', 'clock_out' => '18:00', 'attendance_form' => 'edit', 'attendance_id' => $record->id];
        $url = "http://attcorp.localhost:8000/attendance/{$record->id}";
        $this->from('http://attcorp.localhost:8000/attendance')->put($url, $edit)->assertSessionHasErrors('status');
        $this->assertSame('late', $record->fresh()->status);
        $page = $this->get('http://attcorp.localhost:8000/attendance')->assertOk();
        $page->assertSee('Reason for exception')->assertSee('editAttendanceModal');
        $this->put($url, [...$edit, 'override_confirmed' => true, 'override_reason' => 'Reviewed HR classification exception'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('half_day', $record->fresh()->status);
        $audit = AuditLog::where('action', 'attendance.manual_update')->firstOrFail();
        $this->assertSame('late', $audit->old_values['status']);
        $this->assertSame('half_day', $audit->new_values['status']);
        $this->assertSame('Reviewed HR classification exception', $audit->new_values['status_review']['override_reason']);
    }

    public function test_nonworking_statuses_and_approved_leave_cannot_be_overridden_with_working_times(): void
    {
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        $base = ['employee_id' => $this->employee->id, 'date' => '2026-09-07', 'override_confirmed' => true, 'override_reason' => 'Cannot bypass a protected rule'];
        foreach (['absent', 'on_leave', 'holiday'] as $status) {
            $payload = [...$base, 'status' => $status, 'clock_in' => '09:00', 'clock_out' => '18:00'];
            $review = $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', $payload)->assertOk();
            $this->assertNotEmpty($review->json('errors'));
            $this->post('http://attcorp.localhost:8000/attendance', $payload)->assertSessionHasErrors('status');
        }
        $this->post('http://attcorp.localhost:8000/attendance', [...$base, 'status' => 'on_leave'])->assertSessionHasErrors('status');
        $leave = LeaveRequest::create([
            'employee_id' => $this->employee->id, 'leave_type_id' => LeaveType::firstOrFail()->id,
            'start_date' => '2026-09-07', 'end_date' => '2026-09-08', 'total_days' => 1,
            'status' => 'approved', 'reason' => 'Approved day off', 'chargeable_dates' => ['2026-09-07'],
        ]);
        foreach (['present', 'late', 'half_day', 'absent', 'holiday'] as $status) {
            $review = $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', [...$base, 'status' => $status])->assertOk();
            $review->assertJsonPath('suggested_status', 'on_leave');
            $this->assertNotEmpty($review->json('errors'));
            $this->post('http://attcorp.localhost:8000/attendance', [...$base, 'status' => $status])->assertSessionHasErrors('status');
        }
        $this->assertSame(0, Attendance::count());
        // Stored chargeable dates take precedence over the broad request range.
        $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', [
            ...$base, 'date' => '2026-09-08', 'status' => 'present', 'clock_in' => '09:00', 'clock_out' => '18:00',
        ])->assertOk()->assertJsonPath('errors', [])->assertJsonPath('warnings', []);
        $this->post('http://attcorp.localhost:8000/attendance', [...$base, 'status' => 'on_leave'])->assertSessionHas('success');
        $record = Attendance::firstOrFail();
        $this->put("http://attcorp.localhost:8000/attendance/{$record->id}", [...$base, 'status' => 'present', 'clock_in' => '09:00', 'clock_out' => '18:00'])
            ->assertSessionHasErrors('status');
        $this->assertSame('on_leave', $record->fresh()->status);
        $leave->delete();
        $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', [
            ...$base, 'attendance_id' => $record->id, 'status' => 'on_leave',
        ])->assertOk()->assertJsonPath('context.approved_leave_ids', []);
    }

    public function test_manual_review_uses_date_specific_schedule_thresholds_and_holiday_calendar(): void
    {
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        $default = WorkSchedule::where('is_default', true)->firstOrFail();
        $schedule = $default->replicate();
        $schedule->fill([
            'name' => 'Evening shift', 'is_default' => false, 'shift_start' => '13:00', 'shift_end' => '20:30',
            'unpaid_break_minutes' => 30, 'standard_day_minutes' => 420, 'half_day_minutes' => 210,
            'grace_minutes' => 10, 'overtime_after_minutes' => 420,
        ])->save();
        EmployeeWorkSchedule::create([
            'employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'effective_from' => '2026-09-07', 'effective_to' => '2026-09-11',
        ]);
        foreach ([['13:10', '20:30', 'present', 410], ['13:11', '20:30', 'late', 409], ['13:00', '17:00', 'half_day', 210], ['13:00', '17:01', 'present', 211]] as [$in, $out, $status, $worked]) {
            $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', [
                'employee_id' => $this->employee->id, 'date' => '2026-09-07', 'status' => $status, 'clock_in' => $in, 'clock_out' => $out,
                'break_minutes' => 30,
            ])->assertOk()->assertJsonPath('context.schedule_id', $schedule->id)
                ->assertJsonPath('suggested_status', $status)->assertJsonPath('duration.worked_minutes', $worked)
                ->assertJsonPath('errors', [])->assertJsonPath('warnings', []);
        }
        CompanySetting::findOrFail(1)->update(['holidays' => ['2026-09-14']]);
        $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', [
            'employee_id' => $this->employee->id, 'date' => '2026-09-14', 'status' => 'holiday',
        ])->assertOk()->assertJsonPath('context.schedule_id', $default->id)
            ->assertJsonPath('suggested_status', 'holiday')->assertJsonPath('warnings', []);
        // A historical record's linked schedule remains the basis when its assignment changes.
        $record = Attendance::create([
            'employee_id' => $this->employee->id, 'date' => '2026-09-15', 'status' => 'present', 'work_schedule_id' => $schedule->id,
        ]);
        $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', [
            'employee_id' => $this->employee->id, 'date' => '2026-09-15', 'attendance_id' => $record->id,
            'status' => 'present', 'clock_in' => '13:00', 'clock_out' => '20:30',
        ])->assertOk()->assertJsonPath('context.schedule_id', $schedule->id)->assertJsonPath('warnings', []);
        $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', [
            'employee_id' => $this->employee->id, 'date' => '2026-09-14', 'attendance_id' => $record->id, 'status' => 'holiday',
        ])->assertNotFound();
    }

    public function test_manual_review_and_saving_keep_finalized_records_and_locked_payroll_protected(): void
    {
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        $record = Attendance::create(['employee_id' => $this->employee->id, 'date' => '2026-09-07', 'status' => 'absent', 'is_finalized' => true]);
        $payload = ['employee_id' => $this->employee->id, 'date' => '2026-09-07', 'attendance_id' => $record->id, 'status' => 'holiday', 'override_confirmed' => true, 'override_reason' => 'Cannot bypass locks'];
        $review = $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', $payload)->assertOk();
        $this->assertContains('Finalized attendance cannot be changed.', $review->json('errors'));
        $this->put("http://attcorp.localhost:8000/attendance/{$record->id}", $payload)->assertSessionHas('error');
        $this->assertSame('absent', $record->fresh()->status);
        $record->delete();
        $deletedReview = $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', [...$payload, 'attendance_id' => null])->assertOk();
        $this->assertContains('Finalized attendance cannot be changed.', $deletedReview->json('errors'));
        $this->post('http://attcorp.localhost:8000/attendance', $payload)->assertSessionHas('error');
        $this->assertTrue(Attendance::withTrashed()->findOrFail($record->id)->trashed());
        $record->restore();
        Payroll::create(['year' => 2026, 'month' => 9, 'status' => 'approved', 'total_employees' => 1, 'total_gross' => 0, 'total_deductions' => 0, 'total_net' => 0]);
        $this->postJson('http://attcorp.localhost:8000/attendance/manual-review', [...$payload, 'date' => '2026-09-08', 'attendance_id' => null])->assertUnprocessable();
        $this->post('http://attcorp.localhost:8000/attendance', [...$payload, 'date' => '2026-09-08'])->assertSessionHas('error');
        $this->assertSame(1, Attendance::count());
        $this->assertSame(0, AuditLog::whereIn('action', ['attendance.manual_create', 'attendance.manual_update'])->count());
    }

    public function test_attendance_csv_import_requires_review_and_records_each_exception_reason(): void
    {
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        $this->employee->update(['joining_date' => '2026-01-01']);
        $code = $this->employee->employee_code;
        $csv = "employee_code,date,status,notes\n{$code},2026-09-07,present,Verified signed paper register\n{$code},2026-09-08,absent,Confirmed unpaid absence\n";
        $this->post('http://attcorp.localhost:8000/imports/attendance/preview', ['csv' => UploadedFile::fake()->createWithContent('attendance.csv', $csv)])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->get('http://attcorp.localhost:8000/imports/attendance')->assertOk()->assertSee('Review attendance exceptions')->assertSee('without both clock times');
        $this->post('http://attcorp.localhost:8000/imports/attendance/commit')->assertSessionHasErrors('override_confirmed');
        $this->assertSame(0, Attendance::count());
        $this->post('http://attcorp.localhost:8000/imports/attendance/commit', ['override_confirmed' => '1'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(2, Attendance::count());
        $audits = AuditLog::where('action', 'attendance.manual_create')->orderBy('id')->get();
        $this->assertSame('Verified signed paper register', $audits[0]->new_values['status_review']['override_reason']);
        $this->assertFalse($audits[1]->new_values['status_review']['override_confirmed']);

        $csv = "employee_code,date,status,notes\n{$code},2026-09-09,present,Verified signed paper register\n{$code},2026-09-10,present,Verified signed paper register\n";
        $this->post('http://attcorp.localhost:8000/imports/attendance/preview', ['csv' => UploadedFile::fake()->createWithContent('attendance.csv', $csv)])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        LeaveRequest::create([
            'employee_id' => $this->employee->id, 'leave_type_id' => LeaveType::firstOrFail()->id,
            'start_date' => '2026-09-10', 'end_date' => '2026-09-10', 'total_days' => 1,
            'status' => 'approved', 'reason' => 'Approved after import preview',
        ]);
        $this->post('http://attcorp.localhost:8000/imports/attendance/commit', ['override_confirmed' => '1'])->assertSessionHasErrors('csv');
        $this->assertSame(2, Attendance::count());
        $this->assertSame(2, AuditLog::where('action', 'attendance.manual_create')->count());
    }

    public function test_admin_can_remove_unused_future_assignment_and_replace_it_without_losing_history(): void
    {
        Subscription::on('landlord')->where('tenant_id', $this->tenant->id)->update(['starts_at' => '2026-01-01', 'expires_at' => '2027-01-01']);
        $this->travelTo(Carbon::create(2026, 9, 30, 10, 0, 0, 'Asia/Dubai'));
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        $default = WorkSchedule::where('is_default', true)->firstOrFail();
        $schedule = $default->replicate();
        $schedule->name = 'Future evening shift';
        $schedule->is_default = false;
        $schedule->save();
        $assignment = EmployeeWorkSchedule::create([
            'employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'effective_from' => '2026-10-01', 'effective_to' => '2026-10-31',
        ]);
        $page = $this->get('http://attcorp.localhost:8000/attendance/schedules')->assertOk();
        $page->assertSee('Remove assignment?')->assertSee('Yes, remove assignment');
        $url = "http://attcorp.localhost:8000/attendance/schedule-assignments/{$assignment->id}";
        $this->delete($url)->assertSessionHas('success');
        $this->assertNull(EmployeeWorkSchedule::find($assignment->id));
        $this->assertTrue(EmployeeWorkSchedule::withTrashed()->findOrFail($assignment->id)->trashed());
        $this->assertNotNull(WorkSchedule::find($schedule->id));
        $audit = AuditLog::where('action', 'attendance.schedule_assignment_remove')->firstOrFail();
        $this->assertNull($audit->old_values['deleted_at']);
        $this->assertNotNull($audit->new_values['deleted_at']);
        $this->assertNotNull($audit->user_id);
        $this->delete($url)->assertNotFound();
        $this->assertSame(1, AuditLog::where('action', 'attendance.schedule_assignment_remove')->count());

        // The removed assignment must not affect future schedule resolution.
        $this->travelTo(Carbon::create(2026, 10, 1, 9, 0, 0, 'Asia/Dubai'));
        $this->post('http://attcorp.localhost:8000/attendance/clock-in')->assertSessionHas('success');
        $record = Attendance::where('employee_id', $this->employee->id)->whereDate('date', '2026-10-01')->firstOrFail();
        $this->assertSame($default->id, $record->work_schedule_id);
        $this->post('http://attcorp.localhost:8000/attendance/schedule-assignments', [
            'employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'effective_from' => '2026-10-01', 'effective_to' => '2026-10-31',
        ])->assertSessionHas('success');
        $replacement = EmployeeWorkSchedule::firstOrFail();
        $this->assertNotSame($assignment->id, $replacement->id);
        $this->assertSame(2, EmployeeWorkSchedule::withTrashed()->count());
        $this->assertTrue(EmployeeWorkSchedule::withTrashed()->findOrFail($assignment->id)->trashed());
        $this->post('http://attcorp.localhost:8000/attendance/schedule-assignments', [
            'employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'effective_from' => '2026-10-01', 'effective_to' => '2026-10-31',
        ])->assertSessionHas('error');
        $this->assertStringContainsString('overlapping', (string) session('error'));
        $this->assertSame(1, EmployeeWorkSchedule::count());
        $this->assertSame(2, EmployeeWorkSchedule::withTrashed()->count());
        $this->travelBack();
    }

    public function test_assignment_removal_blocks_started_recorded_and_protected_periods(): void
    {
        Subscription::on('landlord')->where('tenant_id', $this->tenant->id)->update(['starts_at' => '2026-01-01', 'expires_at' => '2027-01-01']);
        $this->travelTo(Carbon::create(2026, 9, 30, 10, 0, 0, 'Asia/Dubai'));
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        $schedule = WorkSchedule::firstOrFail();
        $assignment = EmployeeWorkSchedule::create([
            'employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'effective_from' => '2026-09-30', 'effective_to' => null,
        ]);
        $url = "http://attcorp.localhost:8000/attendance/schedule-assignments/{$assignment->id}";
        $this->get('http://attcorp.localhost:8000/attendance/schedules')->assertOk()->assertDontSee('Yes, remove assignment');
        $this->delete($url)->assertSessionHas('error');
        $this->assertStringContainsString('already started', (string) session('error'));
        $this->assertFalse($assignment->fresh()->trashed());
        $assignment->update(['effective_from' => '2026-09-29']);
        $this->delete($url)->assertSessionHas('error');

        $assignment->update(['effective_from' => '2026-10-01', 'effective_to' => '2026-10-31']);
        $record = Attendance::create(['employee_id' => $this->employee->id, 'date' => '2026-10-31', 'status' => 'present']);
        $this->delete($url)->assertSessionHas('error');
        $this->assertStringContainsString('Attendance has already been recorded', (string) session('error'));
        $record->delete();
        $this->delete($url)->assertSessionHas('error');
        $this->assertFalse($assignment->fresh()->trashed());
        Attendance::withTrashed()->whereKey($record->id)->update(['is_finalized' => true]);
        $this->delete($url)->assertSessionHas('error');
        $this->assertStringContainsString('finalized attendance', (string) session('error'));

        $assignment->update(['effective_from' => '2026-11-01', 'effective_to' => null]);
        $payroll = Payroll::create(['month' => 11, 'year' => 2026, 'status' => 'approved', 'total_employees' => 1, 'total_gross' => 0, 'total_deductions' => 0, 'total_net' => 0]);
        $this->delete($url)->assertSessionHas('error');
        $this->assertStringContainsString('locked payroll', (string) session('error'));
        $payroll->update(['status' => 'paid']);
        $this->delete($url)->assertSessionHas('error');
        $this->assertFalse($assignment->fresh()->trashed());
        $this->assertSame(0, AuditLog::where('action', 'attendance.schedule_assignment_remove')->count());
        $this->travelBack();
    }

    public function test_standard_employee_cannot_remove_future_assignment(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $assignment = EmployeeWorkSchedule::create([
            'employee_id' => $this->employee->id, 'work_schedule_id' => WorkSchedule::firstOrFail()->id,
            'effective_from' => now()->addWeek()->toDateString(),
        ]);
        User::where('employee_id', $this->employee->id)->firstOrFail()
            ->update(['role_id' => Role::where('name', 'Employee')->firstOrFail()->id]);
        $this->tenantService->switchToLandlord();
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->delete("http://attcorp.localhost:8000/attendance/schedule-assignments/{$assignment->id}")->assertForbidden();
        $this->assertFalse($assignment->fresh()->trashed());
        $this->assertSame(0, AuditLog::where('action', 'attendance.schedule_assignment_remove')->count());
    }

    public function test_admin_can_edit_assignment_with_audit_and_overlap_validation(): void
    {
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        $schedule = WorkSchedule::firstOrFail();
        $alternate = $schedule->replicate();
        $alternate->name = 'Alternative schedule';
        $alternate->is_default = false;
        $alternate->save();
        $assignment = EmployeeWorkSchedule::create([
            'employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'effective_from' => '2026-12-01', 'effective_to' => '2026-12-31',
        ]);
        $record = Attendance::create([
            'employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'date' => '2026-12-15', 'status' => 'present', 'worked_minutes' => 480,
        ]);
        $this->get('http://attcorp.localhost:8000/attendance/schedules')->assertOk()->assertSee('Edit schedule assignment');
        $url = "http://attcorp.localhost:8000/attendance/schedule-assignments/{$assignment->id}";
        $payload = ['work_schedule_id' => $alternate->id, 'effective_from' => '2026-12-02', 'effective_to' => '2027-01-31'];
        $this->put($url, $payload)->assertSessionHasNoErrors()->assertSessionHas('success');
        $assignment->refresh();
        $this->assertSame($alternate->id, $assignment->work_schedule_id);
        $this->assertSame('2026-12-02', $assignment->effective_from->toDateString());
        $this->assertSame('2027-01-31', $assignment->effective_to->toDateString());
        $this->assertSame($schedule->id, $record->fresh()->work_schedule_id);
        $this->assertSame(480, $record->fresh()->worked_minutes);
        $audit = AuditLog::where('action', 'attendance.schedule_assignment_update')->firstOrFail();
        $this->assertSame($schedule->id, $audit->old_values['work_schedule_id']);
        $this->assertSame($alternate->id, $audit->new_values['work_schedule_id']);
        $this->assertNotNull($audit->user_id);

        $this->put($url, $payload)->assertSessionHas('success');
        $this->assertSame(1, AuditLog::where('action', 'attendance.schedule_assignment_update')->count());
        EmployeeWorkSchedule::create([
            'employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'effective_from' => '2027-02-01', 'effective_to' => null,
        ]);
        $payload['effective_to'] = '2027-02-01';
        $payload['schedule_form'] = 'assignment-edit-'.$assignment->id;
        $this->put($url, $payload)->assertSessionHas('error');
        $this->assertStringContainsString('overlapping', (string) session('error'));
        $this->assertSame('2027-01-31', $assignment->fresh()->effective_to->toDateString());
        $this->get('http://attcorp.localhost:8000/attendance/schedules')->assertOk()->assertSee('data-reopen="1"', false);

        $payload['employee_id'] = $this->employee->id;
        $this->put($url, $payload)->assertSessionHasErrors('employee_id');
        unset($payload['employee_id']);
        $payload['effective_to'] = '2026-12-01';
        $this->put($url, $payload)->assertSessionHasErrors('effective_to');
        $this->assertSame(1, AuditLog::where('action', 'attendance.schedule_assignment_update')->count());
    }

    public function test_assignment_changes_protect_finalized_attendance_and_locked_payroll(): void
    {
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        $schedule = WorkSchedule::firstOrFail();
        $assignment = EmployeeWorkSchedule::create([
            'employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'effective_from' => '2026-08-01', 'effective_to' => null,
        ]);
        Attendance::create(['employee_id' => $this->employee->id, 'date' => '2026-08-15', 'status' => 'present', 'is_finalized' => true]);
        Payroll::create(['month' => 8, 'year' => 2026, 'status' => 'approved', 'total_employees' => 1, 'total_gross' => 0, 'total_deductions' => 0, 'total_net' => 0]);
        $url = "http://attcorp.localhost:8000/attendance/schedule-assignments/{$assignment->id}";
        $payload = ['work_schedule_id' => $schedule->id, 'effective_from' => '2026-08-01', 'effective_to' => '2026-12-31'];
        // Ending future access does not alter August's locked history.
        $this->put($url, $payload)->assertSessionHas('success');
        $this->assertSame('2026-12-31', $assignment->fresh()->effective_to->toDateString());
        $payload['effective_from'] = '2026-08-20';
        $this->put($url, $payload)->assertSessionHas('error');
        $this->assertStringContainsString('locked payroll', (string) session('error'));
        $this->assertSame('2026-08-01', $assignment->fresh()->effective_from->toDateString());

        Payroll::query()->update(['status' => 'draft']);
        $this->put($url, $payload)->assertSessionHas('error');
        $this->assertStringContainsString('finalized attendance', (string) session('error'));
        $this->assertSame('2026-08-01', $assignment->fresh()->effective_from->toDateString());

        $alternate = $schedule->replicate();
        $alternate->name = 'New hours';
        $alternate->is_default = false;
        $alternate->save();
        $payload['effective_from'] = '2026-08-01';
        $payload['work_schedule_id'] = $alternate->id;
        $this->put($url, $payload)->assertSessionHas('error');
        $this->assertSame($schedule->id, $assignment->fresh()->work_schedule_id);
        $this->assertSame(1, AuditLog::where('action', 'attendance.schedule_assignment_update')->count());

        // Creation must obey the same protection as editing.
        $this->post('http://attcorp.localhost:8000/attendance/schedule-assignments', [
            'employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'effective_from' => '2026-07-01', 'effective_to' => '2026-07-31',
        ])->assertSessionHas('success');
        Payroll::create(['month' => 6, 'year' => 2026, 'status' => 'paid', 'total_employees' => 1, 'total_gross' => 0, 'total_deductions' => 0, 'total_net' => 0]);
        $this->post('http://attcorp.localhost:8000/attendance/schedule-assignments', [
            'employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'effective_from' => '2026-06-01', 'effective_to' => '2026-06-30',
        ])->assertSessionHas('error');
        $this->assertSame(2, EmployeeWorkSchedule::count());
    }

    public function test_assignment_edits_preserve_inactive_schedule_and_guard_date_boundaries(): void
    {
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        $schedule = WorkSchedule::firstOrFail();
        $assignment = EmployeeWorkSchedule::create([
            'employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'effective_from' => '2026-07-01', 'effective_to' => '2026-07-31',
        ]);
        $schedule->update(['is_active' => false]);
        $url = "http://attcorp.localhost:8000/attendance/schedule-assignments/{$assignment->id}";
        $payload = ['work_schedule_id' => $schedule->id, 'effective_from' => '2026-07-01', 'effective_to' => '2026-07-30'];
        $this->put($url, $payload)->assertSessionHas('success');
        $alternate = $schedule->replicate();
        $alternate->name = 'Inactive alternative';
        $alternate->is_default = false;
        $alternate->save();
        $payload['work_schedule_id'] = $alternate->id;
        $this->put($url, $payload)->assertSessionHas('error');
        $this->assertStringContainsString('active work schedule', (string) session('error'));
        $this->assertSame($schedule->id, $assignment->fresh()->work_schedule_id);

        // Moving a bounded assignment must not treat the intervening gap as changed.
        Payroll::create(['month' => 9, 'year' => 2026, 'status' => 'approved', 'total_employees' => 1, 'total_gross' => 0, 'total_deductions' => 0, 'total_net' => 0]);
        $payload = ['work_schedule_id' => $schedule->id, 'effective_from' => '2026-10-01', 'effective_to' => '2026-10-31'];
        $this->put($url, $payload)->assertSessionHas('success');
        $this->assertSame('2026-10-01', $assignment->fresh()->effective_from->toDateString());

        $record = Attendance::create(['employee_id' => $this->employee->id, 'date' => '2026-10-31', 'status' => 'present', 'is_finalized' => true]);
        $record->delete();
        $payload['effective_to'] = '2026-10-30';
        $this->put($url, $payload)->assertSessionHas('error');
        $this->assertStringContainsString('finalized attendance', (string) session('error'));
        $this->assertSame('2026-10-31', $assignment->fresh()->effective_to->toDateString());
    }

    public function test_standard_employee_cannot_edit_schedule_assignments(): void
    {
        $this->tenantService->switchToTenant($this->tenant);
        $schedule = WorkSchedule::firstOrFail();
        $assignment = EmployeeWorkSchedule::create([
            'employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id,
            'effective_from' => '2026-12-01',
        ]);
        $user = User::where('employee_id', $this->employee->id)->firstOrFail();
        $user->update(['role_id' => Role::where('name', 'Employee')->firstOrFail()->id]);
        $this->tenantService->switchToLandlord();
        $this->post('http://attcorp.localhost:8000/login', ['email' => 'admin@attcorp.test', 'password' => 'Password@123']);
        $this->put("http://attcorp.localhost:8000/attendance/schedule-assignments/{$assignment->id}", [
            'work_schedule_id' => $schedule->id, 'effective_from' => '2026-12-01', 'effective_to' => '2026-12-31',
        ])->assertForbidden();
        $this->assertNull($assignment->fresh()->effective_to);
        $this->assertSame(0, AuditLog::where('action', 'attendance.schedule_assignment_update')->count());
    }

    public function test_schedule_times_accept_zero_seconds_and_render_minutes_only(): void
    {
        $this->post('http://attcorp.localhost:8000/login', [
            'email' => 'admin@attcorp.test',
            'password' => 'Password@123',
        ]);
        $payload = [
            'name' => 'Evening shift',
            'timezone' => null,
            'shift_start' => '13:00:00',
            'shift_end' => '20:30:00',
            'working_days' => [1, 2, 3, 4, 5],
            'grace_minutes' => 10,
            'half_day_mode' => 'auto',
            'unpaid_break_minutes' => 30,
            'overtime_mode' => 'auto',
            'is_default' => '0',
            'is_active' => '1',
        ];
        $this->post('http://attcorp.localhost:8000/attendance/schedules', $payload)
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->tenantService->switchToTenant($this->tenant);
        $schedule = WorkSchedule::where('name', 'Evening shift')->firstOrFail();
        $this->assertSame(420, $schedule->standard_day_minutes);
        $this->assertSame(420, $schedule->overtime_after_minutes);

        // MySQL TIME columns return seconds, even when schedules use whole minutes.
        $schedule->update(['shift_start' => '13:00:00', 'shift_end' => '20:30:00']);
        $response = $this->get('http://attcorp.localhost:8000/attendance/schedules')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame('13:00', $xpath->evaluate('string(//input[@id="schedule-start-edit-'.$schedule->id.'"]/@value)'));
        $this->assertSame('20:30', $xpath->evaluate('string(//input[@id="schedule-end-edit-'.$schedule->id.'"]/@value)'));

        $payload['shift_end'] = '21:00:00';
        $this->put("http://attcorp.localhost:8000/attendance/schedules/{$schedule->id}", $payload)
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(450, $schedule->fresh()->standard_day_minutes);

        $payload['shift_start'] = '13:00';
        $payload['shift_end'] = '20:30';
        $this->put("http://attcorp.localhost:8000/attendance/schedules/{$schedule->id}", $payload)
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(420, $schedule->fresh()->standard_day_minutes);

        foreach (['25:00', '13:00:30', '1:00 PM'] as $invalidTime) {
            $payload['shift_start'] = $invalidTime;
            $this->put("http://attcorp.localhost:8000/attendance/schedules/{$schedule->id}", $payload)
                ->assertSessionHasErrors('shift_start');
            $this->assertSame(420, $schedule->fresh()->standard_day_minutes);
        }
    }

    public function test_assigned_schedule_controls_clock_out_timezone_break_and_custom_overtime(): void
    {
        $this->post('http://attcorp.localhost:8000/login', [
            'email' => 'admin@attcorp.test',
            'password' => 'Password@123',
        ]);
        $this->tenantService->switchToTenant($this->tenant);
        $schedule = WorkSchedule::create([
            'name' => 'Short regional shift',
            'timezone' => 'Asia/Kolkata',
            'shift_start' => '09:00',
            'shift_end' => '16:00',
            'working_days' => [1, 2, 3, 4, 5],
            'grace_minutes' => 15,
            'standard_day_minutes' => 390,
            'half_day_minutes' => 195,
            'unpaid_break_minutes' => 30,
            'overtime_after_minutes' => 420,
            'is_default' => false,
            'is_active' => true,
        ]);
        EmployeeWorkSchedule::create([
            'employee_id' => $this->employee->id,
            'work_schedule_id' => $schedule->id,
            'effective_from' => '2026-10-01',
        ]);
        $this->travelTo(Carbon::create(2026, 10, 15, 9, 0, 0, 'Asia/Kolkata'));
        $this->post('http://attcorp.localhost:8000/attendance/clock-in')
            ->assertSessionHas('success')->assertSessionMissing('error');
        $this->travel(480)->minutes();
        $this->post('http://attcorp.localhost:8000/attendance/clock-out')
            ->assertSessionHas('success')->assertSessionMissing('error');
        $this->tenantService->switchToTenant($this->tenant);
        $record = Attendance::where('employee_id', $this->employee->id)->whereDate('date', '2026-10-15')->firstOrFail();
        $this->assertSame($schedule->id, $record->work_schedule_id);
        $this->assertSame('17:00:00', $record->clock_out);
        $this->assertSame(450, $record->worked_minutes);
        $this->assertSame(30, $record->break_minutes);
        $this->assertSame(30, $record->overtime_minutes);
        $this->assertSame('present', $record->status);
        $this->travelBack();
    }
}
