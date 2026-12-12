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
use App\Models\Tenant\SalaryRevision;
use App\Models\Tenant\User;
use App\Services\Tenant\CompanyCalendar;
use App\Services\Tenant\OvertimeService;
use App\Services\Tenant\PayrollService;
use App\Services\Tenant\SalaryBreakdownService;
use App\Services\Tenant\SalaryHistoryService;
use App\Services\TenantService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SameDateSalaryRevisionTest extends TestCase
{
    private Tenant $tenant;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-11 10:00:00', 'Asia/Kolkata'));
        $this->tenant = Tenant::create(['company_name' => 'Same Date Corp', 'slug' => 'samedate', 'database_name' => 'hrms_tenant_samedate',
            'contact_email' => 'admin@samedate.test', 'country' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'active']);
        Subscription::create(['tenant_id' => $this->tenant->id, 'plan_id' => 1, 'status' => 'active', 'starts_at' => now(), 'expires_at' => now()->addMonth()]);
        resolve(TenantService::class)->provisionTenant($this->tenant);
        $this->post('http://samedate.localhost:8000/login', ['email' => 'admin@samedate.test', 'password' => 'Password@123'])->assertSessionHasNoErrors();
        resolve(TenantService::class)->switchToTenant($this->tenant);
        $this->employee = Employee::firstOrFail();
        $this->employee->update(['joining_date' => '2026-01-01', 'basic_salary' => '18000.00', 'payroll_enabled' => true]);
        $settings = CompanySetting::findOrFail(1);
        $settings->update(['reviewed_at' => now()]);
        foreach (CarbonPeriod::create('2026-08-01', '2026-08-31') as $day) {
            $working = resolve(CompanyCalendar::class)->isWorkingDay($this->employee->id, $day->toDateString(), $settings);
            Attendance::create(['employee_id' => $this->employee->id, 'date' => $day->toDateString(), 'status' => $working ? 'present' : 'holiday',
                'clock_in' => $working ? '09:00' : null, 'clock_out' => $working ? '18:00' : null,
                'worked_minutes' => $working ? 480 : null, 'break_minutes' => $working ? 60 : null]);
        }
    }

    protected function tearDown(): void
    {
        resolve(TenantService::class)->deleteTestingTenantDatabase($this->tenant);
        parent::tearDown();
    }

    private function save(string $date, string $basic = '18000', array $extra = []): SalaryRevision
    {
        $this->put('http://samedate.localhost:8000/salary-structures/'.$this->employee->id,
            array_replace(['effective_from' => $date, 'basic_salary' => $basic, 'housing_allowance' => '3000', 'reason' => 'Reviewed package change'], $extra))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        return SalaryRevision::where('employee_id', $this->employee->id)->whereDate('effective_from', $date)->latestEffective()->firstOrFail();
    }

    private function confirm(Attendance $attendance): void
    {
        $service = resolve(OvertimeService::class);
        $preview = $service->preview($attendance);
        $service->confirm([['attendance_id' => $attendance->id, 'minutes' => 90,
            'context_token' => hash('sha256', json_encode($preview['context'], JSON_THROW_ON_ERROR))]], User::firstOrFail());
    }

    public function test_same_date_salary_and_ot_events_keep_history_and_use_the_latest_complete_package(): void
    {
        $first = $this->save('2026-08-01');
        $original = $first->getRawOriginal();
        $second = $this->save('2026-08-01', '24000', ['overtime_enabled' => 1, 'overtime_rate_method' => 'percentage', 'overtime_percentage' => '150']);
        $third = $this->save('2026-08-01', '24000', ['overtime_enabled' => 1, 'overtime_rate_method' => 'percentage', 'overtime_percentage' => '200']);
        $this->assertSame(3, SalaryRevision::whereDate('effective_from', '2026-08-01')->count());
        $this->assertSame($original, $first->fresh()->getRawOriginal());
        $this->assertSame('24000.00', resolve(SalaryHistoryService::class)->currentComponents($this->employee)['basic_salary']);
        $this->assertSame('200.00', resolve(SalaryHistoryService::class)->currentOvertime($this->employee)['percentage']);
        $this->assertSame('24000.00', $this->employee->fresh()->basic_salary);
        $audit = AuditLog::where('action', 'payroll.salary_revision')->latest('id')->firstOrFail();
        $this->assertSame($second->id, $audit->old_values['id']);
        $this->assertSame($second->id, $audit->new_values['supersedes_revision_id']);
        $this->assertSame($third->id, $audit->new_values['revision_id']);
        $this->get('http://samedate.localhost:8000/employees/salary-benefits')->assertOk()
            ->assertSee('24,000.00')->assertSee('200.00')->assertSee('What changed');
        $record = Attendance::whereDate('date', '2026-08-10')->firstOrFail();
        $record->update(['clock_out' => '19:30', 'worked_minutes' => 570]);
        $this->assertSame('193.55', resolve(OvertimeService::class)->preview($record)['hourly_rate']);
        $this->assertSame('193.55', resolve(OvertimeService::class)->rows(collect([$record]))[0]['hourly_rate']);
        $this->confirm($record);
        $payroll = resolve(PayrollService::class)->generateMonthlyPayroll(8, 2026, $this->employee);
        $slip = $payroll->salarySlips->firstOrFail();
        $this->assertSame('24000.00', $slip->basic_salary);
        $this->assertSame('290.33', $slip->earnings_breakdown['overtime_pay']);
        $this->assertSame('27290.33', $slip->net_salary);
        foreach ($slip->calculation_snapshot['daily_inputs'] as $input) {
            $this->assertSame($third->id, $input['revision_id']);
        }
        $this->assertSame([], resolve(SalaryBreakdownService::class)->explain($slip)['warnings']);
    }

    public function test_effective_date_precedes_save_order_and_future_events_do_not_replace_current_salary(): void
    {
        $this->save('2026-08-01');
        $later = $this->save('2026-08-16', '24000');
        $backdated = $this->save('2026-08-01', '21000');
        $payroll = resolve(PayrollService::class)->generateMonthlyPayroll(8, 2026, $this->employee);
        $this->assertSame('22548.39', $payroll->salarySlips->first()->basic_salary);
        foreach ($payroll->salarySlips->first()->calculation_snapshot['daily_inputs'] as $input) {
            $this->assertSame($input['date'] < '2026-08-16' ? $backdated->id : $later->id, $input['revision_id']);
        }
        $this->save('2026-11-01', '27000');
        $this->save('2026-11-01', '30000');
        $this->assertSame('24000.00', resolve(SalaryHistoryService::class)->currentComponents($this->employee)['basic_salary']);
        $this->assertSame('24000.00', $this->employee->fresh()->basic_salary);
        $future = resolve(PayrollService::class)->generateMonthlyPayroll(11, 2026, $this->employee);
        $this->assertSame('30000.00', $future->salarySlips->first()->basic_salary);
    }

    public function test_same_date_ot_change_invalidates_confirmation_and_requires_draft_regeneration(): void
    {
        $this->save('2026-08-01', '18000', ['overtime_enabled' => 1, 'overtime_hourly_rate' => '150']);
        $record = Attendance::whereDate('date', '2026-08-10')->firstOrFail();
        $record->update(['clock_out' => '19:30', 'worked_minutes' => 570]);
        $this->confirm($record);
        $payroll = resolve(PayrollService::class)->generateMonthlyPayroll(8, 2026, $this->employee);
        $this->save('2026-08-01', '18000', ['overtime_enabled' => 1, 'overtime_hourly_rate' => '200']);
        $preview = resolve(OvertimeService::class)->preview($record->fresh());
        $this->assertFalse($preview['review_valid']);
        $this->assertTrue($preview['needs_review']);
        $this->assertSame('200.00', $preview['hourly_rate']);
        $this->post('http://samedate.localhost:8000/payroll/'.$payroll->id.'/approve')->assertSessionHas('error');
        $this->confirm($record->fresh());
        $this->post('http://samedate.localhost:8000/payroll/'.$payroll->id.'/approve')->assertSessionHas('error');
        $payroll = resolve(PayrollService::class)->generateMonthlyPayroll(8, 2026, $this->employee);
        $this->assertSame('300.00', $payroll->salarySlips->first()->earnings_breakdown['overtime_pay']);
        resolve(PayrollService::class)->approvePayroll($payroll, $this->employee);
    }

    public function test_same_date_changes_cannot_rewrite_approved_paid_or_archived_payroll(): void
    {
        $revision = $this->save('2026-08-01');
        $service = resolve(PayrollService::class);
        $payroll = $service->generateMonthlyPayroll(8, 2026, $this->employee);
        $service->approvePayroll($payroll, $this->employee);
        $slip = $payroll->salarySlips->first();
        $saved = $slip->getRawOriginal();
        $count = SalaryRevision::count();
        foreach (['approved', 'paid', 'archived'] as $state) {
            if ($state === 'paid') {
                $service->markPayrollAsPaid($payroll->fresh());
                $saved = $slip->fresh()->getRawOriginal();
            } elseif ($state === 'archived') {
                $payroll->delete();
            }
            $this->put('http://samedate.localhost:8000/salary-structures/'.$this->employee->id,
                ['effective_from' => '2026-08-01', 'basic_salary' => '24000', 'reason' => 'Same-date correction'])->assertSessionHas('error');
            $this->assertSame($count, SalaryRevision::count());
            $this->assertSame('18000.00', $revision->fresh()->components['basic_salary']);
            $this->assertSame($saved, $slip->fresh()->getRawOriginal());
        }
    }

    public function test_employee_permissions_and_wrong_tenant_sessions_cannot_add_same_date_events(): void
    {
        $this->save('2026-08-01');
        $count = SalaryRevision::count();
        $data = ['effective_from' => '2026-08-01', 'basic_salary' => '24000', 'reason' => 'Forbidden correction'];
        $user = User::firstOrFail()->replicate();
        $user->id = User::firstOrFail()->id;
        $user->role_id = Role::where('name', 'Employee')->firstOrFail()->id;
        $user->unsetRelation('role');
        $this->actingAs($user);
        $this->put('http://samedate.localhost:8000/salary-structures/'.$this->employee->id, $data)->assertForbidden();
        $this->assertSame($count, SalaryRevision::count());
        $this->actingAs(User::firstOrFail())->withSession(['authenticated_tenant_id' => $this->tenant->id + 999]);
        $this->put('http://samedate.localhost:8000/salary-structures/'.$this->employee->id, $data)->assertForbidden();
        resolve(TenantService::class)->switchToTenant($this->tenant);
        $this->assertSame($count, SalaryRevision::count());
    }

    public function test_index_migration_and_rollback_preserve_existing_salary_rows(): void
    {
        $this->save('2026-08-01');
        $rows = SalaryRevision::all()->map->getRawOriginal()->all();
        $migration = require database_path('migrations/tenant/2026_10_11_000001_allow_same_date_salary_revisions.php');
        $migration->down();
        $indexes = collect(Schema::connection('tenant')->getIndexes('salary_revisions'));
        $this->assertTrue($indexes->firstWhere('name', 'salary_revisions_employee_id_effective_from_unique')['unique']);
        $migration->up();
        $indexes = collect(Schema::connection('tenant')->getIndexes('salary_revisions'));
        $this->assertFalse($indexes->firstWhere('name', 'salary_revisions_effective_lookup')['unique']);
        $this->assertSame($rows, SalaryRevision::all()->map->getRawOriginal()->all());
        $this->save('2026-08-01', '24000');
        $this->assertSame(2, SalaryRevision::whereDate('effective_from', '2026-08-01')->count());
    }

    public function test_rollback_refuses_to_discard_same_date_history(): void
    {
        $this->save('2026-08-01');
        $this->save('2026-08-01', '24000');
        $migration = require database_path('migrations/tenant/2026_10_11_000001_allow_same_date_salary_revisions.php');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('multiple saved entries');
        $migration->down();
    }
}
