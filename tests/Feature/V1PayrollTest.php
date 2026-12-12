<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveBalance;
use App\Models\Tenant\LeaveType;
use App\Models\Tenant\Payroll;
use App\Models\Tenant\PayrollAdjustment;
use App\Models\Tenant\Permission;
use App\Models\Tenant\Role;
use App\Models\Tenant\SalaryRevision;
use App\Services\Tenant\AttendanceService;
use App\Services\Tenant\LeaveService;
use App\Services\Tenant\PayrollService;
use App\Services\Tenant\SalaryHistoryService;
use App\Services\TenantService;
use Carbon\CarbonPeriod;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class V1PayrollTest extends TestCase
{
    private Tenant $tenant;

    private Employee $employee;

    private PayrollService $payroll;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::create(['company_name' => 'V1 Kerala', 'slug' => 'v1', 'database_name' => 'hrms_tenant_v1', 'contact_email' => 'v1@example.test', 'country' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'active']);
        Subscription::create(['tenant_id' => $this->tenant->id, 'plan_id' => 1, 'status' => 'active', 'starts_at' => now(), 'expires_at' => now()->addMonth()]);
        resolve(TenantService::class)->provisionTenant($this->tenant);
        $this->post('http://v1.localhost:8000/login', ['email' => 'v1@example.test', 'password' => 'Password@123'])->assertSessionHasNoErrors();
        resolve(TenantService::class)->switchToTenant($this->tenant);
        $this->employee = Employee::first();
        $this->employee->update(['joining_date' => '2026-01-01', 'basic_salary' => '6200.00', 'payroll_enabled' => true]);
        CompanySetting::findOrFail(1)->update(['reviewed_at' => now(), 'reviewed_by' => auth()->id()]);
        foreach (CarbonPeriod::create('2026-08-01', '2026-08-31') as $day) {
            Attendance::create(['employee_id' => $this->employee->id, 'date' => $day->toDateString(), 'status' => 'present']);
        }
        $this->payroll = resolve(PayrollService::class);
    }

    private function draft(): Payroll
    {
        return $this->payroll->generateMonthlyPayroll(8, 2026, $this->employee);
    }

    public function test_recording_leaving_prorates_salary_and_protects_locked_payroll(): void
    {
        $worker = Employee::create([
            'employee_code' => 'LEAVING-PAY', 'first_name' => 'Leaving worker', 'email' => 'leaving@example.test',
            'joining_date' => '2026-08-01', 'employment_type' => 'full_time', 'employment_status' => 'active',
            'basic_salary' => '3100.00', 'payroll_enabled' => true,
        ]);
        foreach (CarbonPeriod::create('2026-08-01', '2026-08-31') as $day) {
            Attendance::create(['employee_id' => $worker->id, 'date' => $day->toDateString(), 'status' => 'present']);
        }
        $endpoint = "http://v1.localhost:8000/employees/{$worker->id}/leaving";
        $this->put($endpoint, ['employment_status' => 'resigned', 'leaving_date' => '2026-08-15'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post('http://v1.localhost:8000/payroll/generate', ['month' => 8, 'year' => 2026])->assertSessionHasNoErrors();
        $draft = Payroll::firstOrFail();
        $this->assertSame('7700.00', $draft->total_net);
        $this->assertSame('1500.00', $draft->salarySlips()->where('employee_id', $worker->id)->firstOrFail()->net_salary);
        $this->post("http://v1.localhost:8000/payroll/{$draft->id}/approve")->assertSessionHas('success');
        $this->assertSame('approved', $draft->refresh()->status);
        foreach (['2026-08-10', '2026-09-01'] as $date) {
            $this->put($endpoint, ['employment_status' => 'terminated', 'leaving_date' => $date])
                ->assertSessionHasErrorsIn('employeeLeaving', ['leaving_date']);
            $this->assertSame('2026-08-15', $worker->refresh()->leaving_date->toDateString());
            $this->assertSame('resigned', $worker->employment_status);
        }
        $this->put("http://v1.localhost:8000/employees/{$worker->id}", [
            'first_name' => $worker->first_name, 'email' => $worker->email, 'employee_code' => $worker->employee_code,
            'joining_date' => '2026-08-01', 'employment_type' => 'full_time', 'employment_status' => 'resigned', 'leaving_date' => '2026-08-10',
        ])->assertSessionHas('error');
        $this->assertSame('2026-08-15', $worker->refresh()->leaving_date->toDateString());
        $this->put($endpoint, ['employment_status' => 'terminated', 'leaving_date' => '2026-08-15'])->assertSessionHasNoErrors();
        $this->assertSame('terminated', $worker->refresh()->employment_status);
        $this->assertSame('7700.00', $draft->refresh()->total_net);
        $this->assertSame(31, Attendance::where('employee_id', $worker->id)->count());
        $this->assertNull($worker->deleted_at);
    }

    public function test_new_employee_requires_salary_setup_before_payroll_approval(): void
    {
        $this->post('http://v1.localhost:8000/employees', [
            'first_name' => 'New starter', 'email' => 'starter@example.test',
            'joining_date' => '2026-08-01', 'employment_type' => 'full_time',
            'employment_status' => 'active', 'payroll_enabled' => true,
        ])->assertSessionHasNoErrors();
        $starter = Employee::where('email', 'starter@example.test')->firstOrFail();
        foreach (CarbonPeriod::create('2026-08-01', '2026-08-31') as $day) {
            Attendance::create(['employee_id' => $starter->id, 'date' => $day->toDateString(), 'status' => 'present']);
        }
        $this->post('http://v1.localhost:8000/payroll/generate', ['month' => 8, 'year' => 2026])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $draft = Payroll::where('month', 8)->where('year', 2026)->firstOrFail();
        $this->assertContains($starter->employee_code.': zero gross salary requires a salary setup.', $draft->review_issues);
        $this->post("http://v1.localhost:8000/payroll/{$draft->id}/approve")->assertSessionHas('error');
        $this->assertSame('draft', $draft->fresh()->status);

        $this->put("http://v1.localhost:8000/salary-structures/{$starter->id}", [
            'basic_salary' => '3100.00', 'effective_from' => '2026-08-01', 'reason' => 'Initial salary setup',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post('http://v1.localhost:8000/payroll/generate', ['month' => 8, 'year' => 2026])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $draft = Payroll::where('month', 8)->where('year', 2026)->firstOrFail();
        $this->assertEmpty($draft->review_issues);
        $this->assertSame('9300.00', $draft->total_net);
        $approval = $this->post("http://v1.localhost:8000/payroll/{$draft->id}/approve");
        $this->assertSame('approved', $draft->fresh()->status, (string) session('error'));
        $approval->assertSessionHas('success');
    }

    public function test_unpaid_leave_reduces_salary_once_and_cross_year_balances_split(): void
    {
        Attendance::whereDate('date', '2026-08-10')->delete();
        $leave = resolve(LeaveService::class)->applyLeave($this->employee, ['leave_type_id' => LeaveType::where('is_paid', false)->first()->id, 'start_date' => '2026-08-10', 'end_date' => '2026-08-10', 'reason' => 'Unpaid personal day']);
        resolve(LeaveService::class)->approveLeave($leave, $this->employee);
        $this->assertSame('6000.00', $this->draft()->total_net);
        $annual = LeaveType::where('name', 'Annual Leave')->first();
        resolve(LeaveService::class)->applyLeave($this->employee, ['leave_type_id' => $annual->id, 'start_date' => '2026-12-31', 'end_date' => '2027-01-02', 'reason' => 'Year end']);
        $this->assertEquals(1, LeaveBalance::where('year', 2026)->where('leave_type_id', $annual->id)->first()->pending_days);
        $this->assertEquals(2, LeaveBalance::where('year', 2027)->where('leave_type_id', $annual->id)->first()->pending_days);
    }

    public function test_approved_and_paid_batches_are_locked_and_exports_reconcile(): void
    {
        $draft = $this->draft();
        $this->post("http://v1.localhost:8000/payroll/{$draft->id}/mark-paid")->assertSessionHas('error');
        $this->assertSame('draft', $draft->fresh()->status);
        $this->payroll->approvePayroll($draft, $this->employee);
        $this->delete("http://v1.localhost:8000/payroll/{$draft->id}")->assertSessionHas('error');
        $this->assertNotNull(Payroll::find($draft->id));
        $this->payroll->markPayrollAsPaid($draft);
        $this->post("http://v1.localhost:8000/payroll/{$draft->id}/approve")->assertSessionHas('error');
        $this->assertSame('paid', $draft->fresh()->status);
        $this->get("http://v1.localhost:8000/payroll/{$draft->id}/export")->assertOk()->assertDownload();
        $this->assertTrue(Attendance::first()->is_finalized);
    }

    public function test_period_eligibility_proration_and_stale_slip_reconciliation(): void
    {
        $other = Employee::create(['employee_code' => 'V1-2', 'first_name' => 'Future', 'email' => 'future@example.test', 'joining_date' => '2026-09-01', 'employment_status' => 'active', 'employment_type' => 'full_time', 'basic_salary' => '3100.00']);
        $this->assertEquals(1, $this->draft()->total_employees);
        $other->update(['joining_date' => '2026-08-17']);
        $draft = $this->draft();
        $this->assertSame('7700.00', $draft->total_net);
        $other->delete();
        $draft = $this->draft();
        $this->assertSame('6200.00', $draft->total_net);
        $this->assertEquals(6200, $draft->salarySlips()->sum('net_salary'));
        $this->assertEquals(1, $draft->salarySlips()->count());
    }

    public function test_salary_revisions_apply_by_day_and_future_changes_preserve_previous_month(): void
    {
        resolve(SalaryHistoryService::class)->save($this->employee, ['basic_salary' => '9300.00', 'effective_from' => '2026-08-17', 'reason' => 'Promotion']);
        resolve(SalaryHistoryService::class)->save($this->employee, ['basic_salary' => '12400.00', 'effective_from' => '2026-09-01', 'reason' => 'New package']);
        $this->assertSame('7700.00', $this->draft()->total_net);
        $this->assertEquals(3, SalaryRevision::count());
    }

    public function test_changed_inputs_and_missing_attendance_block_approval(): void
    {
        $draft = $this->draft();
        Attendance::whereDate('date', '2026-08-10')->update(['status' => 'absent']);
        $this->post("http://v1.localhost:8000/payroll/{$draft->id}/approve")->assertSessionHas('error');
        $this->assertSame('draft', $draft->fresh()->status);
        $this->assertStringContainsString('inputs changed', (string) session('error'));
        Attendance::whereDate('date', '2026-08-11')->delete();
        $draft = $this->draft();
        $this->assertNotEmpty($draft->review_issues);
        $this->post("http://v1.localhost:8000/payroll/{$draft->id}/approve")->assertSessionHas('error');
    }

    public function test_locked_period_rejects_attendance_and_leave_changes(): void
    {
        $this->payroll->approvePayroll($this->draft(), $this->employee);
        $this->expectException(\InvalidArgumentException::class);
        resolve(AttendanceService::class)->logManualAttendance(['employee_id' => $this->employee->id, 'date' => '2026-08-10', 'status' => 'absent', 'notes' => 'Late correction']);
    }

    public function test_settings_salary_history_and_payroll_review_render(): void
    {
        $this->get('http://v1.localhost:8000/')->assertOk()->assertSee('HRMS')->assertDontSee('HRMS V1');
        $this->get('http://v1.localhost:8000/settings/company')->assertOk()->assertSee('Company settings')->assertSee('Company holiday calendar');
        $this->get('http://v1.localhost:8000/salary-structures')->assertRedirect('http://v1.localhost:8000/employees/salary-benefits');
        $this->get('http://v1.localhost:8000/employees/salary-benefits')->assertOk()->assertSee('Salary & benefits change history');
        $draft = $this->draft();
        $this->get("http://v1.localhost:8000/payroll/{$draft->id}")->assertOk()->assertSee('Review before approval');
        $this->get('http://v1.localhost:8000/payroll/slips/'.$draft->salarySlips()->first()->id.'/print')->assertOk()->assertSee('DRAFT SALARY REVIEW');
    }

    public function test_company_admin_can_mark_holidays_from_company_settings(): void
    {
        $this->put('http://v1.localhost:8000/settings/company', [
            'unpaid_basis' => 'basic',
            'unpaid_divisor' => 'calendar',
            'leave_counting' => 'working',
            'holidays' => "2026-12-25\n2026-10-02\n2026-12-25",
            'reviewed' => '1',
        ])->assertSessionHas('success');

        $settings = CompanySetting::findOrFail(1)->fresh();
        $this->assertSame(['2026-10-02', '2026-12-25'], $settings->holidays);
        $this->assertSame('working', $settings->leave_counting);

        $this->get('http://v1.localhost:8000/settings/company')
            ->assertOk()
            ->assertSee('Company holiday calendar')
            ->assertSee('2026-10-02')
            ->assertSee('2026-12-25');
    }

    public function test_adjustment_is_audited_and_reflected_in_draft(): void
    {
        $draft = $this->draft();
        $this->post("http://v1.localhost:8000/payroll/{$draft->id}/adjustments", ['employee_id' => $this->employee->id, 'kind' => 'earning', 'amount' => '125.50', 'reason' => 'July approved expense adjustment'])->assertSessionHas('success');
        $this->assertSame('6325.50', $draft->fresh()->total_net);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payroll.adjustment_added'], 'tenant');
    }

    public function test_adjustments_can_be_edited_and_removed_with_recalculation_and_before_after_audit(): void
    {
        $draft = $this->draft();
        $url = "http://v1.localhost:8000/payroll/{$draft->id}";
        $data = ['employee_id' => $this->employee->id, 'kind' => 'earning', 'amount' => '125.50', 'reason' => 'August approved bonus'];
        $this->from($url)->post($url.'/adjustments', $data)->assertRedirect($url)->assertSessionHas('success');
        $adjustment = PayrollAdjustment::firstOrFail();
        $creator = $adjustment->created_by;
        $this->get($url)->assertOk()->assertSee('One-time adjustments')->assertSee('August approved bonus')->assertSee('Edit adjustment for')->assertSee('Remove adjustment for');

        $this->from($url)->put($url.'/adjustments/'.$adjustment->id, [...$data, 'kind' => 'deduction', 'amount' => '50.25', 'reason' => 'Corrected August deduction'])
            ->assertRedirect($url)->assertSessionHas('success');
        $this->assertSame('6149.75', $draft->fresh()->total_net);
        $this->assertSame('50.25', $draft->salarySlips()->first()->deductions_breakdown['period_adjustment']);
        $this->assertSame('0.00', $draft->salarySlips()->first()->earnings_breakdown['period_adjustment']);
        $this->assertSame($creator, $adjustment->fresh()->created_by);
        $audit = AuditLog::where('action', 'payroll.adjustment_updated')->firstOrFail();
        $this->assertSame('125.50', $audit->old_values['amount']);
        $this->assertSame('earning', $audit->old_values['kind']);
        $this->assertSame('50.25', $audit->new_values['amount']);
        $this->assertSame('deduction', $audit->new_values['kind']);
        $this->assertSame('August approved bonus', $audit->old_values['reason']);
        $this->assertSame('Corrected August deduction', $audit->new_values['reason']);
        $this->assertEquals(auth()->id(), $audit->user_id);

        $this->from($url)->delete($url.'/adjustments/'.$adjustment->id)->assertRedirect($url)->assertSessionHas('success');
        $this->assertSoftDeleted('payroll_adjustments', ['id' => $adjustment->id], 'tenant');
        $this->assertSame('6200.00', $draft->fresh()->total_net);
        $this->assertSame([], $draft->salarySlips()->first()->calculation_snapshot['adjustments']);
        $removal = AuditLog::where('action', 'payroll.adjustment_removed')->firstOrFail();
        $this->assertNull($removal->old_values['deleted_at']);
        $this->assertNotNull($removal->new_values['deleted_at']);
        $this->get($url)->assertOk()->assertDontSee('Corrected August deduction');
        $this->put($url.'/adjustments/'.$adjustment->id, $data)->assertNotFound();
    }

    public function test_adjustment_changes_rollback_if_recalculation_fails_and_preserve_form_input(): void
    {
        $draft = $this->draft();
        $url = "http://v1.localhost:8000/payroll/{$draft->id}";
        $data = ['employee_id' => $this->employee->id, 'kind' => 'earning', 'amount' => '100.00', 'reason' => 'Reviewed August bonus'];
        $this->from($url)->post($url.'/adjustments', $data)->assertSessionHas('success');
        $adjustment = PayrollAdjustment::firstOrFail();
        $before = $draft->fresh()->input_fingerprint;
        $auditCount = AuditLog::count();
        $this->from($url)->put($url.'/adjustments/'.$adjustment->id, [...$data, 'adjustment_form' => 'edit', 'adjustment_id' => $adjustment->id, 'kind' => 'deduction', 'amount' => '99999.00'])
            ->assertRedirect($url)->assertSessionHas('error')->assertSessionHasInput('amount', '99999.00');
        $this->assertSame('100.00', $adjustment->fresh()->amount);
        $this->assertSame('earning', $adjustment->fresh()->kind);
        $this->assertSame('6300.00', $draft->fresh()->total_net);
        $this->assertSame($before, $draft->fresh()->input_fingerprint);
        $this->assertSame($auditCount, AuditLog::count());
        $this->get($url)->assertOk()->assertSee('deductions exceed gross pay')->assertSee('99999.00');

        $this->from($url)->put($url.'/adjustments/'.$adjustment->id, [...$data, 'amount' => '-1'])->assertSessionHasErrors('amount');
        $this->assertSame('100.00', $adjustment->fresh()->amount);
        $this->from($url)->put($url.'/adjustments/'.$adjustment->id, [...$data, 'amount' => '1.001'])->assertSessionHasErrors('amount');
        $this->from($url)->put($url.'/adjustments/'.$adjustment->id, [...$data, 'reason' => 'short'])->assertSessionHasErrors('reason');
    }

    public function test_approved_and_paid_adjustments_reject_all_mutations_and_hide_actions(): void
    {
        $draft = $this->draft();
        $url = "http://v1.localhost:8000/payroll/{$draft->id}";
        $data = ['employee_id' => $this->employee->id, 'kind' => 'earning', 'amount' => '100.00', 'reason' => 'Reviewed August bonus'];
        $this->from($url)->post($url.'/adjustments', $data)->assertSessionHas('success');
        $adjustment = PayrollAdjustment::firstOrFail();
        $this->from($url)->post($url.'/approve')->assertSessionHas('success');
        foreach (['approved', 'paid'] as $status) {
            if ($status === 'paid') {
                $this->payroll->markPayrollAsPaid($draft);
            }
            $before = $draft->fresh()->getRawOriginal();
            $auditCount = AuditLog::count();
            $this->from($url)->post($url.'/adjustments', $data)->assertSessionHas('error');
            $this->from($url)->put($url.'/adjustments/'.$adjustment->id, [...$data, 'amount' => '250'])->assertSessionHas('error');
            $this->from($url)->delete($url.'/adjustments/'.$adjustment->id)->assertSessionHas('error');
            $this->assertSame($before, $draft->fresh()->getRawOriginal());
            $this->assertSame($auditCount, AuditLog::count());
            $this->assertSame('100.00', $adjustment->fresh()->amount);
            $this->assertSame(1, PayrollAdjustment::count());
            $this->get($url)->assertOk()->assertSee('Reviewed August bonus')->assertDontSee('Edit adjustment for')->assertDontSee('Remove adjustment for')->assertDontSee('Record a one-time adjustment');
        }
    }

    public function test_adjustment_routes_are_scoped_to_the_parent_payroll_and_require_processing_permission(): void
    {
        $draft = $this->draft();
        $url = "http://v1.localhost:8000/payroll/{$draft->id}";
        $data = ['employee_id' => $this->employee->id, 'kind' => 'earning', 'amount' => '100.00', 'reason' => 'Reviewed August bonus'];
        $this->post($url.'/adjustments', $data)->assertSessionHas('success');
        $adjustment = PayrollAdjustment::firstOrFail();
        $other = $this->payroll->generateMonthlyPayroll(9, 2026, $this->employee);
        $otherUrl = "http://v1.localhost:8000/payroll/{$other->id}/adjustments/{$adjustment->id}";
        $this->put($otherUrl, $data)->assertNotFound();
        $this->delete($otherUrl)->assertNotFound();
        $this->assertSame('6300.00', $draft->fresh()->total_net);

        $viewer = Role::create(['name' => 'Payroll reader', 'is_system' => false]);
        $viewer->permissions()->attach(Permission::where('name', 'view_payroll')->firstOrFail());
        $user = auth()->user();
        $user->update(['role_id' => $viewer->id]);
        $user->unsetRelation('role');
        $this->get($url)->assertOk()->assertSee('Reviewed August bonus')->assertDontSee('Edit adjustment for')->assertDontSee('Remove adjustment for');
        $this->post($url.'/adjustments', $data)->assertForbidden();
        $this->put($url.'/adjustments/'.$adjustment->id, $data)->assertForbidden();
        $this->delete($url.'/adjustments/'.$adjustment->id)->assertForbidden();
        $this->assertSame(1, PayrollAdjustment::count());

        $user->update(['role_id' => Role::where('name', 'Employee')->firstOrFail()->id]);
        $user->unsetRelation('role');
        $this->get($url)->assertForbidden();
        $this->post($url.'/adjustments', $data)->assertForbidden();
        $this->put($url.'/adjustments/'.$adjustment->id, $data)->assertForbidden();
        $this->delete($url.'/adjustments/'.$adjustment->id)->assertForbidden();
        $this->assertSame('100.00', $adjustment->fresh()->amount);
    }

    public function test_saving_an_unchanged_adjustment_recalculates_stale_inputs_without_duplicate_adjustment_audit(): void
    {
        $draft = $this->draft();
        $url = "http://v1.localhost:8000/payroll/{$draft->id}";
        $data = ['employee_id' => $this->employee->id, 'kind' => 'earning', 'amount' => '100.00', 'reason' => 'Reviewed August bonus'];
        $this->from($url)->post($url.'/adjustments', $data)->assertSessionHas('success');
        $adjustment = PayrollAdjustment::firstOrFail();
        $before = $adjustment->getRawOriginal();
        Attendance::whereDate('date', '2026-08-10')->update(['status' => 'absent']);
        $this->from($url)->put($url.'/adjustments/'.$adjustment->id, $data)->assertSessionHas('success');
        $this->assertSame('6100.00', $draft->fresh()->total_net);
        $this->assertSame($before, $adjustment->fresh()->getRawOriginal());
        $this->assertSame(0, AuditLog::where('action', 'payroll.adjustment_updated')->count());
        $this->assertSame(1, PayrollAdjustment::count());
    }

    public function test_adjustment_employee_can_change_and_ineligible_employee_changes_are_rejected(): void
    {
        $other = Employee::create(['employee_code' => 'V1-ADJUST', 'first_name' => 'Another', 'email' => 'another@example.test', 'joining_date' => '2026-08-01', 'employment_status' => 'active', 'employment_type' => 'full_time', 'basic_salary' => '3100.00', 'payroll_enabled' => true]);
        $draft = $this->draft();
        $url = "http://v1.localhost:8000/payroll/{$draft->id}";
        $data = ['employee_id' => $this->employee->id, 'kind' => 'earning', 'amount' => '100.00', 'reason' => 'Reviewed August bonus'];
        $this->from($url)->post($url.'/adjustments', $data)->assertSessionHas('success');
        $adjustment = PayrollAdjustment::firstOrFail();
        $this->from($url)->put($url.'/adjustments/'.$adjustment->id, [...$data, 'employee_id' => $other->id])->assertSessionHas('success');
        $this->assertSame('6200.00', $draft->salarySlips()->where('employee_id', $this->employee->id)->first()->net_salary);
        $this->assertSame('3200.00', $draft->salarySlips()->where('employee_id', $other->id)->first()->net_salary);
        $this->assertSame('9400.00', $draft->fresh()->total_net);

        $other->update(['payroll_enabled' => false]);
        $before = $adjustment->fresh()->getRawOriginal();
        $this->from($url)->put($url.'/adjustments/'.$adjustment->id, [...$data, 'employee_id' => $other->id, 'amount' => '200.00'])->assertSessionHas('error');
        $this->assertSame($before, $adjustment->fresh()->getRawOriginal());
        $this->assertSame('9400.00', $draft->fresh()->total_net);
        // Removing an adjustment for an employee no longer eligible remains possible.
        $this->from($url)->delete($url.'/adjustments/'.$adjustment->id)->assertSessionHas('success');
        $this->assertSame('6200.00', $draft->fresh()->total_net);
    }

    public function test_csv_preview_commit_and_duplicate_rejection(): void
    {
        $csv = "employee_code,first_name,last_name,email,joining_date,basic_salary\nV1-IMPORT,Asha,Nair,asha@example.test,2026-08-01,25000.00\n";
        $this->post('http://v1.localhost:8000/imports/employees/preview', ['csv' => UploadedFile::fake()->createWithContent('employees.csv', $csv)])->assertSessionHas('success');
        $this->assertFalse(Employee::where('employee_code', 'V1-IMPORT')->exists());
        $this->get('http://v1.localhost:8000/imports/employees')->assertOk()->assertSee('Asha');
        $this->post('http://v1.localhost:8000/imports/employees/commit')->assertSessionHas('success');
        $this->assertTrue(Employee::where('employee_code', 'V1-IMPORT')->exists());
        $this->post('http://v1.localhost:8000/imports/employees/preview', ['csv' => UploadedFile::fake()->createWithContent('employees.csv', $csv)])->assertSessionHasErrors('csv');
    }

    public function test_revoked_session_loses_access(): void
    {
        auth()->user()->update(['is_active' => false]);
        $this->get('http://v1.localhost:8000/payroll')->assertForbidden();
    }

    public function test_opening_balances_preserve_approved_usage(): void
    {
        $type = LeaveType::where('name', 'Annual Leave')->first();
        $balance = LeaveBalance::create(['employee_id' => $this->employee->id, 'leave_type_id' => $type->id, 'year' => 2026, 'allocated_days' => 30, 'used_days' => 3, 'pending_days' => 2]);
        $this->post('http://v1.localhost:8000/settings/leave-balances', ['employee_id' => $this->employee->id, 'leave_type_id' => $type->id, 'year' => 2026, 'allocated_days' => 35, 'opening_used_days' => 4, 'reason' => 'Verified opening Excel balance'])->assertSessionHas('success');
        $this->assertEquals(7, $balance->fresh()->used_days);
        $this->assertEquals(2, $balance->fresh()->pending_days);
        $this->post('http://v1.localhost:8000/settings/leave-balances', ['employee_id' => $this->employee->id, 'leave_type_id' => $type->id, 'year' => 2026, 'allocated_days' => 35, 'opening_used_days' => 5, 'reason' => 'Corrected opening Excel balance'])->assertSessionHas('success');
        $this->assertEquals(8, $balance->fresh()->used_days);
    }

    public function test_wrong_workspace_session_is_rejected(): void
    {
        $this->withSession(['authenticated_tenant_id' => $this->tenant->id + 1])->get('http://v1.localhost:8000/payroll')->assertForbidden();
    }

    public function test_employee_cannot_print_own_unapproved_slip(): void
    {
        $slip = $this->draft()->salarySlips()->first();
        $user = auth()->user();
        $user->update(['role_id' => Role::where('name', 'Employee')->firstOrFail()->id]);
        $user->unsetRelation('role');
        $this->get('http://v1.localhost:8000/payroll/slips/'.$slip->id.'/print')->assertForbidden();
    }

    public function test_working_day_leave_excludes_weekend_and_company_holiday(): void
    {
        CompanySetting::findOrFail(1)->update(['leave_counting' => 'working', 'holidays' => ['2026-09-21']]);
        $leave = resolve(LeaveService::class)->applyLeave($this->employee, ['leave_type_id' => LeaveType::where('name', 'Annual Leave')->first()->id, 'start_date' => '2026-09-18', 'end_date' => '2026-09-22', 'reason' => 'Working day policy test']);
        $this->assertEquals(2, $leave->total_days);
        $this->assertSame(['2026-09-18', '2026-09-22'], $leave->chargeable_dates);
    }

    public function test_fresh_request_selects_tenant_before_authentication(): void
    {
        // Simulate a new PHP request with no cached authenticated user or tenant connection.
        app('auth')->forgetGuards();
        resolve(TenantService::class)->switchToLandlord();
        config(['database.connections.tenant.database' => 'not-a-valid-tenant-database']);
        DB::purge('tenant');
        $this->get('http://v1.localhost:8000/')->assertOk()->assertSee('HRMS')->assertDontSee('HRMS V1');
    }

    public function test_india_employee_pages_hide_gulf_identification_and_visa_fields(): void
    {
        $this->get('http://v1.localhost:8000/employees/'.$this->employee->id)
            ->assertOk()
            ->assertDontSee('Gulf ID & Visa')
            ->assertDontSee('Government Identification & Visa Details')
            ->assertDontSee('Residence Visa / Work Permit');

        $this->get('http://v1.localhost:8000/employees/create')
            ->assertOk()
            ->assertDontSee('National Identification & Visa Compliance');

        $this->get('http://v1.localhost:8000/employees/'.$this->employee->id.'/edit')
            ->assertOk()
            ->assertDontSee('National Identification & Visa Compliance');
    }
}
