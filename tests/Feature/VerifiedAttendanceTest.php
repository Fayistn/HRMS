<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrustAttendanceProxies;
use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceArrangement;
use App\Models\Tenant\AttendanceChallenge;
use App\Models\Tenant\AttendanceCorrection;
use App\Models\Tenant\AttendancePunch;
use App\Models\Tenant\AttendanceVerificationAttempt;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\Branch;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveRequest;
use App\Models\Tenant\LeaveType;
use App\Models\Tenant\Payroll;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Services\Tenant\AttendanceCorrectionService;
use App\Services\Tenant\AttendancePolicyService;
use App\Services\Tenant\AttendanceService;
use App\Services\Tenant\AttendanceVerificationService;
use App\Services\Tenant\PayrollService;
use App\Services\TenantService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class VerifiedAttendanceTest extends TestCase
{
    private Tenant $tenant;

    private User $admin;

    private User $user;

    private Employee $employee;

    private Branch $branch;

    private string $base = 'http://verified.localhost:8000';

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::create(['company_name' => 'Verified Attendance', 'slug' => 'verified', 'database_name' => 'hrms_tenant_verified', 'contact_email' => 'admin@verified.test', 'country' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'active']);
        Subscription::create(['tenant_id' => $this->tenant->id, 'plan_id' => 1, 'status' => 'active', 'starts_at' => '2026-01-01', 'expires_at' => '2027-01-01']);
        resolve(TenantService::class)->provisionTenant($this->tenant);
        resolve(TenantService::class)->switchToTenant($this->tenant);
        $this->admin = User::firstOrFail();
        Employee::whereKey($this->admin->employee_id)->update(['payroll_enabled' => false]);
        $this->branch = Branch::create(['name' => 'Main Office', 'code' => 'MAIN', 'country' => 'India', 'timezone' => 'Asia/Kolkata', 'is_active' => true]);
        $this->employee = Employee::create(['employee_code' => 'EMP-VERIFY', 'first_name' => 'Verified', 'last_name' => 'Employee', 'email' => 'worker@verified.test', 'joining_date' => '2026-01-01', 'employment_status' => 'active', 'employment_type' => 'full_time', 'branch_id' => $this->branch->id, 'basic_salary' => 18000, 'payroll_enabled' => true]);
        $this->user = User::create(['employee_id' => $this->employee->id, 'name' => 'Verified Employee', 'email' => $this->employee->email, 'password' => 'TestOnly@123', 'role_id' => Role::where('name', 'Employee')->firstOrFail()->id, 'is_active' => true]);
        $this->actingAs($this->user, 'web')->withSession(['authenticated_tenant_id' => $this->tenant->id]);
        Carbon::setTestNow(Carbon::parse('2026-09-29 12:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        resolve(TenantService::class)->deleteTestingTenantDatabase($this->tenant);
        parent::tearDown();
    }

    private function enable(string $method = 'location'): void
    {
        $policy = ['enabled' => true, 'method' => $method, 'max_accuracy' => 50];
        $config = ['latitude' => 11.8, 'longitude' => 75.5, 'radius' => 150, 'networks' => ['127.0.0.1', '2001:db8::/32'], 'tested' => true];
        $config['test_signature'] = resolve(AttendancePolicyService::class)->signature($config, $policy);
        CompanySetting::findOrFail(1)->update(['attendance_policy' => $policy]);
        $this->branch->update(['attendance_verification' => $config]);
    }

    private function proof(string $action = 'clock_in', array $changes = []): array
    {
        $response = $this->postJson($this->base.'/attendance/punch-challenge', ['action' => $action])->assertOk();

        return [...$response->json(), 'latitude' => 11.8, 'longitude' => 75.5, 'accuracy' => 10, 'captured_at' => now()->getTimestampMs(), ...$changes];
    }

    private function correction(array $changes = []): AttendanceCorrection
    {
        $this->post($this->base.'/attendance/corrections', [
            'date' => '2026-09-28', 'clock_in' => '09:00', 'clock_out' => '18:00', 'clock_out_date' => '2026-09-28', 'reason' => 'Office internet was unavailable.', ...$changes,
        ])->assertRedirect()->assertSessionHasNoErrors();

        return AttendanceCorrection::latest('id')->firstOrFail();
    }

    private function reviewCorrection(AttendanceCorrection $correction, array $data): TestResponse
    {
        $token = resolve(AttendanceCorrectionService::class)->reviewToken($correction->fresh());

        return $this->post($this->base.'/attendance/corrections/'.$correction->id.'/review', ['review_token' => $token, ...$data]);
    }

    public function test_unrestricted_compatibility_and_protected_direct_post_cannot_bypass(): void
    {
        $this->post($this->base.'/attendance/clock-in')->assertRedirect()->assertSessionHas('success');
        $record = Attendance::firstOrFail();
        $this->assertSame('unrestricted', $record->punches()->first()->verification['result']);
        $this->enable();
        // Its saved unrestricted policy continues to apply to this already open session.
        Carbon::setTestNow(now('UTC')->addHour());
        $this->post($this->base.'/attendance/clock-out')->assertSessionHas('success');
        Carbon::setTestNow(now('UTC')->addDay());
        $this->post($this->base.'/attendance/clock-in')->assertSessionHas('attendance_verification_attempt');
        $this->assertSame(1, Attendance::count());
        $this->assertSame(2, AttendancePunch::count());
    }

    public function test_location_success_and_replay_action_user_and_expiry_checks(): void
    {
        $this->enable();
        $proof = $this->proof();
        $this->post($this->base.'/attendance/clock-in', $proof)->assertSessionHas('success');
        $saved = AttendancePunch::firstOrFail()->verification;
        $this->assertSame('office_verified', $saved['result']);
        $this->assertSame($this->branch->id, $saved['branch_id']);
        $this->post($this->base.'/attendance/clock-in', $proof)->assertSessionHas('attendance_verification_attempt');
        $this->assertSame(1, AttendancePunch::count());
        $wrongAction = $this->proof();
        $this->post($this->base.'/attendance/clock-out', $wrongAction)->assertSessionHas('attendance_verification_attempt');
        $expired = $this->proof('clock_out');
        Carbon::setTestNow(now('UTC')->addSeconds(61));
        $this->post($this->base.'/attendance/clock-out', $expired)->assertSessionHas('attendance_verification_attempt');
        $this->assertNull(Attendance::first()->clock_out);
        $this->post($this->base.'/attendance/clock-out', $this->proof('clock_out'))->assertSessionHas('success');
    }

    public function test_outside_inaccurate_missing_and_stale_locations_never_create_attendance(): void
    {
        $this->enable();
        foreach ([['latitude' => 12.8], ['accuracy' => 200], ['latitude' => null, 'longitude' => null], ['captured_at' => now()->subMinutes(2)->getTimestampMs()]] as $changes) {
            $this->post($this->base.'/attendance/clock-in', $this->proof('clock_in', $changes))->assertSessionHas('attendance_verification_attempt');
            $this->assertSame(0, Attendance::count());
        }
        $this->assertSame(4, AttendanceVerificationAttempt::count());
        $this->assertSame(4, AttendanceChallenge::whereNotNull('used_at')->count());
        $this->get($this->base.'/attendance/corrections?attempt='.AttendanceVerificationAttempt::first()->id)->assertOk()->assertSee('Request a correction');
    }

    public function test_network_both_same_office_and_forwarded_header_spoofing(): void
    {
        $this->enable('network');
        $config = $this->branch->attendance_verification;
        $config['networks'] = ['198.51.100.20'];
        $policy = CompanySetting::first()->attendance_policy;
        $config['test_signature'] = resolve(AttendancePolicyService::class)->signature($config, $policy);
        $this->branch->update(['attendance_verification' => $config]);
        $this->withHeaders(['X-Forwarded-For' => '198.51.100.20'])->post($this->base.'/attendance/clock-in', $this->proof())->assertSessionHas('attendance_verification_attempt');
        $this->assertSame(0, Attendance::count());
        $this->enable('both');
        $this->post($this->base.'/attendance/clock-in', $this->proof('clock_in', ['latitude' => 12.8]))->assertSessionHas('attendance_verification_attempt');
        $this->post($this->base.'/attendance/clock-in', $this->proof())->assertSessionHas('success');
    }

    public function test_ip_ranges_ipv6_and_distance_boundary_rules(): void
    {
        $service = resolve(AttendanceVerificationService::class);
        foreach (['198.51.100.1', '198.51.100.0/24', '198.51.100.1-198.51.100.254', '2001:db8::/32', '2001:db8::1-2001:db8::ff'] as $network) {
            $this->assertTrue($service->validNetwork($network));
        }
        foreach (['bogus', '0.0.0.0/0', '198.51.100.0/99', '2001:db8::2-198.51.100.3', '198.51.100.3-198.51.100.1'] as $network) {
            $this->assertFalse($service->validNetwork($network));
        }
        $this->assertTrue($service->networkMatches('2001:db8::10', ['2001:db8::1-2001:db8::ff']));
        $this->assertFalse($service->networkMatches('2001:db9::10', ['2001:db8::/32']));
        $this->enable();
        $policy = $service->policy($this->employee, 'clock_in');
        $this->assertSame('office_verified', $service->evaluate($policy, ['latitude' => 11.801, 'longitude' => 75.5, 'accuracy' => 50, 'captured_at' => now()->getTimestampMs()], '127.0.0.1')['result']);
        $this->expectException(\InvalidArgumentException::class);
        $service->evaluate($policy, ['latitude' => 11.802, 'longitude' => 75.5, 'accuracy' => 50, 'captured_at' => now()->getTimestampMs()], '127.0.0.1');
    }

    public function test_dated_remote_arrangement_overnight_snapshot_and_field_requirements(): void
    {
        $this->enable();
        AttendanceArrangement::create(['employee_id' => $this->employee->id, 'mode' => 'remote', 'starts_on' => '2026-09-29', 'ends_on' => '2026-09-29', 'reason' => 'Approved home working', 'created_by' => $this->admin->id]);
        Carbon::setTestNow(Carbon::parse('2026-09-29 20:00', 'Asia/Kolkata'));
        $proof = $this->proof();
        $this->assertFalse($proof['requires_location']);
        $this->post($this->base.'/attendance/clock-in', ['challenge' => $proof['challenge']])->assertSessionHas('success');
        Carbon::setTestNow(Carbon::parse('2026-09-30 04:00', 'Asia/Kolkata'));
        $checkout = $this->proof('clock_out');
        $this->assertFalse($checkout['requires_location']);
        $this->post($this->base.'/attendance/clock-out', ['challenge' => $checkout['challenge']])->assertSessionHas('success');
        $record = Attendance::firstOrFail();
        $this->assertSame('2026-09-29', $record->date->toDateString());
        $this->assertSame('2026-09-30', $record->clock_out_date->toDateString());
        $this->assertSame(420, $record->worked_minutes);
        $this->assertTrue($this->proof()['requires_location']);
        AttendanceArrangement::create(['employee_id' => $this->employee->id, 'mode' => 'field', 'starts_on' => '2026-09-30', 'reason' => 'Customer visits', 'created_by' => $this->admin->id]);
        $this->post($this->base.'/attendance/clock-in', $this->proof('clock_in', ['latitude' => 13]))->assertSessionHas('success');
        $this->assertSame('field_location_captured', AttendancePunch::latest('id')->first()->verification['result']);
    }

    public function test_correction_create_amend_cancel_and_duplicate_pending_are_safe(): void
    {
        $correction = $this->correction(['clock_out' => null, 'clock_out_date' => null]);
        $this->assertSame(0, Attendance::count());
        $this->post($this->base.'/attendance/corrections', ['date' => '2026-09-28', 'clock_in' => '09:00', 'reason' => 'Duplicate'])->assertSessionHasErrors('date');
        $this->put($this->base.'/attendance/corrections/'.$correction->id, ['date' => '2026-09-28', 'clock_in' => '09:00', 'clock_out' => '18:00', 'reason' => 'Added clock-out'])->assertSessionHasNoErrors();
        $this->assertSame('18:00', $correction->refresh()->requested_interval['clock_out']);
        $this->get($this->base.'/attendance/corrections')->assertOk()->assertSee('Edit request')->assertSee('06:00');
        $this->delete($this->base.'/attendance/corrections/'.$correction->id)->assertSessionHas('success');
        $this->assertSame('cancelled', $correction->refresh()->status);
        $this->assertSame(0, Attendance::count());
    }

    public function test_hr_approval_uses_shared_calculation_and_is_read_only_until_approved(): void
    {
        $correction = $this->correction();
        $before = AuditLog::count();
        $this->actingAs($this->admin)->get($this->base.'/attendance/corrections')->assertOk()->assertSee('Proposed working time');
        $this->assertSame($before, AuditLog::count());
        $this->reviewCorrection($correction, ['decision' => 'approved'])->assertSessionHas('success');
        $record = Attendance::firstOrFail();
        $this->assertSame(480, $record->worked_minutes);
        $this->assertSame(60, $record->break_minutes);
        $this->assertSame('present', $record->status);
        $this->assertSame('approved', $correction->refresh()->status);
        $this->assertSame('manual', AttendancePunch::first()->source);
        $this->assertSame('approved_correction', AttendancePunch::first()->verification['result']);
        $this->assertSame('2026-09-28 03:30:00', AttendancePunch::first()->getRawOriginal('occurred_at_utc'));
        $this->reviewCorrection($correction, ['decision' => 'approved'])->assertSessionHas('error');
        $count = AuditLog::count();
        $this->actingAs($this->user)->get($this->base.'/attendance/'.$record->id.'/verification')->assertOk()->assertSee('Approved correction');
        $this->assertSame($count, AuditLog::count());
    }

    public function test_stale_correction_rejection_notes_and_self_approval_protection(): void
    {
        $correction = $this->correction();
        $this->reviewCorrection($correction, ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($this->admin);
        $this->reviewCorrection($correction, ['decision' => 'rejected'])->assertSessionHasErrors('review_notes');
        Attendance::create(['employee_id' => $this->employee->id, 'date' => '2026-09-28', 'status' => 'absent']);
        $this->reviewCorrection($correction, ['decision' => 'approved'])->assertSessionHas('error');
        $this->assertSame('pending', $correction->refresh()->status);
        $this->reviewCorrection($correction, ['decision' => 'rejected', 'review_notes' => 'Please resubmit against the updated record.'])->assertSessionHas('success');
        $this->assertSame('rejected', $correction->refresh()->status);
        $self = AttendanceCorrection::create(['employee_id' => $this->admin->employee_id, 'requested_by' => $this->admin->id, 'date' => '2026-09-28', 'requested_interval' => ['clock_in' => '09:00'], 'reason' => 'Own request', 'status' => 'pending']);
        $this->post($this->base.'/attendance/corrections/'.$self->id.'/review', ['decision' => 'approved'])->assertForbidden();
        $this->admin->update(['employee_id' => null]);
        $this->post($this->base.'/attendance/corrections/'.$self->id.'/review', ['decision' => 'approved'])->assertForbidden();
    }

    public function test_settings_permissions_test_action_and_configuration_changes(): void
    {
        $this->get($this->base.'/attendance/settings')->assertForbidden();
        $this->actingAs($this->admin);
        $this->get($this->base.'/attendance/settings')->assertOk()->assertSee('Unrestricted—setup required');
        $this->put($this->base.'/attendance/settings', ['enabled' => true, 'method' => 'network', 'max_accuracy' => 50])->assertSessionHasErrors('enabled');
        $this->put($this->base.'/attendance/settings', ['enabled' => false, 'method' => 'network', 'max_accuracy' => 50])->assertSessionHasNoErrors();
        $this->put($this->base.'/attendance/settings/branches/'.$this->branch->id, ['radius' => 150, 'networks' => '127.0.0.1'])->assertSessionHasNoErrors();
        $this->postJson($this->base.'/attendance/settings/branches/'.$this->branch->id.'/test')->assertOk()->assertJsonPath('message', 'Verification passed. No attendance was created.');
        $this->assertSame(0, Attendance::count());
        $this->assertSame(0, AttendancePunch::count());
        $this->put($this->base.'/attendance/settings', ['enabled' => true, 'method' => 'network', 'max_accuracy' => 50])->assertSessionHasNoErrors();
        $this->put($this->base.'/attendance/settings', ['enabled' => true, 'method' => 'both', 'max_accuracy' => 50])->assertSessionHasErrors('enabled');
        $this->put($this->base.'/attendance/settings/branches/'.$this->branch->id, ['radius' => 150, 'networks' => '0.0.0.0/0'])->assertSessionHasErrors('networks');
    }

    public function test_pending_corrections_block_payroll_and_closed_periods_remain_locked(): void
    {
        CompanySetting::first()->update(['reviewed_at' => now()]);
        $this->actingAs($this->admin);
        $draft = resolve(PayrollService::class)->generateMonthlyPayroll(9, 2026, $this->admin->employee);
        $this->actingAs($this->user);
        $correction = $this->correction();
        $this->assertNull($draft->refresh()->input_fingerprint);
        $this->actingAs($this->admin);
        $draft = resolve(PayrollService::class)->generateMonthlyPayroll(9, 2026, $this->admin->employee);
        $this->assertStringContainsString('pending attendance correction', implode(' ', $draft->review_issues));
        try {
            resolve(PayrollService::class)->approvePayroll($draft, $this->admin->employee);
            $this->fail('Pending correction must block approval.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('pending attendance correction', $exception->getMessage());
        }
        $draft->update(['status' => 'approved']);
        $draft->delete();
        $this->reviewCorrection($correction, ['decision' => 'approved'])->assertSessionHas('error');
        $this->assertSame('pending', $correction->refresh()->status);
        $this->assertSame(0, Attendance::count());
    }

    public function test_employee_cannot_view_other_evidence_requests_or_manage_arrangements(): void
    {
        $record = Attendance::create(['employee_id' => $this->admin->employee_id, 'date' => '2026-09-28', 'status' => 'present']);
        $other = AttendanceCorrection::create(['employee_id' => $this->admin->employee_id, 'requested_by' => $this->admin->id, 'date' => '2026-09-28', 'requested_interval' => ['clock_in' => '09:00'], 'reason' => 'Private HR request', 'status' => 'pending']);
        $this->get($this->base.'/attendance/'.$record->id.'/verification')->assertForbidden();
        $this->get($this->base.'/attendance/corrections')->assertOk()->assertDontSee('Private HR request');
        $this->put($this->base.'/attendance/corrections/'.$other->id, ['date' => '2026-09-28', 'reason' => 'Changed'])->assertForbidden();
        $this->delete($this->base.'/attendance/corrections/'.$other->id)->assertForbidden();
        $this->post($this->base.'/attendance/settings/arrangements', ['employee_id' => $this->employee->id, 'mode' => 'remote', 'starts_on' => '2026-09-29', 'reason' => 'Self exemption'])->assertForbidden();
        $this->employee->update(['employment_status' => 'terminated', 'leaving_date' => '2026-09-01']);
        $this->postJson($this->base.'/attendance/punch-challenge', ['action' => 'clock_in'])->assertStatus(422);
    }

    public function test_challenge_is_user_bound_and_policy_change_requires_a_new_challenge(): void
    {
        $this->enable();
        $proof = $this->proof();
        $this->actingAs($this->admin);
        $this->admin->employee->update(['joining_date' => '2026-01-01']);
        $this->post($this->base.'/attendance/clock-in', $proof)->assertSessionHas('attendance_verification_attempt');
        $this->actingAs($this->user);
        $this->branch->update(['is_active' => false]);
        $this->post($this->base.'/attendance/clock-in', $proof)->assertSessionHas('attendance_verification_attempt');
        $this->assertSame('policy_changed', AttendanceVerificationAttempt::latest('id')->first()->failure_code);
        $this->assertSame(0, Attendance::count());
        $this->post($this->base.'/attendance/clock-in', $this->proof())->assertSessionHas('error', 'Your approved office has not been configured and tested. Contact HR or request a correction.');
    }

    public function test_both_checks_cannot_be_satisfied_using_two_different_offices(): void
    {
        $this->enable('both');
        $firstConfig = $this->branch->attendance_verification;
        $policy = CompanySetting::first()->attendance_policy;
        $firstConfig['networks'] = ['198.51.100.1'];
        $firstConfig['test_signature'] = resolve(AttendancePolicyService::class)->signature($firstConfig, $policy);
        $this->branch->update(['attendance_verification' => $firstConfig]);
        $second = Branch::create(['name' => 'Far Office', 'code' => 'FAR', 'country' => 'India', 'is_active' => true]);
        $secondConfig = [...$firstConfig, 'latitude' => 20, 'networks' => ['127.0.0.1']];
        $secondConfig['test_signature'] = resolve(AttendancePolicyService::class)->signature($secondConfig, $policy);
        $second->update(['attendance_verification' => $secondConfig]);
        AttendanceArrangement::create(['employee_id' => $this->employee->id, 'mode' => 'office', 'starts_on' => '2026-09-01', 'branch_ids' => [$second->id], 'reason' => 'Two offices', 'created_by' => $this->admin->id]);
        $this->post($this->base.'/attendance/clock-in', $this->proof())->assertSessionHas('attendance_verification_attempt');
        $this->assertSame(0, Attendance::count());
    }

    public function test_correction_recalculates_custom_break_and_invalidates_previously_confirmed_ot(): void
    {
        $this->actingAs($this->admin);
        $record = resolve(AttendanceService::class)->logManualAttendance(['employee_id' => $this->employee->id, 'date' => '2026-09-28', 'clock_in' => '09:00', 'clock_out' => '19:00', 'status' => 'present', 'break_minutes' => 30]);
        $record->update(['confirmed_overtime_minutes' => 90, 'overtime_review_context' => ['old' => true], 'overtime_reviewed_by' => $this->admin->id, 'overtime_reviewed_at' => now()]);
        $this->actingAs($this->user);
        $correction = $this->correction(['clock_out' => '20:00']);
        $this->actingAs($this->admin);
        $this->reviewCorrection($correction, ['decision' => 'approved'])->assertSessionHas('success');
        $this->assertSame(630, $record->refresh()->worked_minutes);
        $this->assertSame(30, $record->break_minutes);
        $this->assertNull($record->confirmed_overtime_minutes);
    }

    public function test_approved_leave_overlap_future_times_and_locked_punches_cannot_be_bypassed(): void
    {
        $this->post($this->base.'/attendance/corrections', ['date' => '2026-09-30', 'clock_in' => '09:00', 'reason' => 'Future'])->assertSessionHasErrors('date');
        $this->post($this->base.'/attendance/corrections', ['date' => '2026-09-29', 'clock_in' => '23:59', 'reason' => 'Future time'])->assertSessionHasErrors('clock_in');
        $correction = $this->correction();
        $leaveType = LeaveType::firstOrFail();
        LeaveRequest::create(['employee_id' => $this->employee->id, 'leave_type_id' => $leaveType->id, 'start_date' => '2026-09-28', 'end_date' => '2026-09-28', 'total_days' => 1, 'reason' => 'Approved leave', 'status' => 'approved']);
        $this->actingAs($this->admin);
        $this->reviewCorrection($correction, ['decision' => 'approved'])->assertSessionHasErrors('status');
        $this->assertSame(0, Attendance::count());
        Payroll::create(['month' => 9, 'year' => 2026, 'status' => 'paid', 'total_employees' => 1, 'processed_by' => $this->admin->employee_id, 'total_gross' => 0, 'total_deductions' => 0, 'total_net' => 0]);
        $this->actingAs($this->user)->post($this->base.'/attendance/clock-in')->assertSessionHas('error');
        $this->assertSame(0, Attendance::count());
    }

    public function test_trusted_proxy_is_explicit_and_direct_forwarded_headers_are_ignored(): void
    {
        $middleware = new TrustAttendanceProxies;
        $request = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '192.0.2.10', 'HTTP_X_FORWARDED_FOR' => '198.51.100.20']);
        config(['attendance.trusted_proxies' => []]);
        $middleware->handle($request, function ($request) {
            $this->assertSame('192.0.2.10', $request->ip());

            return response('ok');
        });
        config(['attendance.trusted_proxies' => ['192.0.2.10']]);
        $middleware->handle($request, function ($request) {
            $this->assertSame('198.51.100.20', $request->ip());

            return response('ok');
        });
        config(['attendance.trusted_proxies' => []]);
    }

    public function test_cross_tenant_session_cannot_reuse_challenge_or_read_evidence(): void
    {
        $this->enable();
        $proof = $this->proof();
        $other = Tenant::create(['company_name' => 'Other Verified', 'slug' => 'verified-other', 'database_name' => 'hrms_tenant_verified_other', 'contact_email' => 'admin@other.test', 'country' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'active']);
        Subscription::create(['tenant_id' => $other->id, 'plan_id' => 1, 'status' => 'active', 'starts_at' => '2026-01-01', 'expires_at' => '2027-01-01']);
        resolve(TenantService::class)->provisionTenant($other);
        $this->post('http://verified-other.localhost:8000/attendance/clock-in', $proof)->assertForbidden();
        resolve(TenantService::class)->switchToTenant($this->tenant);
        $this->assertSame(0, Attendance::count());
    }

    public function test_hr_cannot_approve_an_employee_amendment_using_an_old_review_form(): void
    {
        $correction = $this->correction();
        $oldToken = resolve(AttendanceCorrectionService::class)->reviewToken($correction);
        $this->put($this->base.'/attendance/corrections/'.$correction->id, ['date' => '2026-09-28', 'clock_in' => '09:00', 'clock_out' => '20:00', 'reason' => 'Updated clock-out'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin);
        $this->post($this->base.'/attendance/corrections/'.$correction->id.'/review', ['decision' => 'approved', 'review_token' => $oldToken])->assertSessionHas('error');
        $this->assertSame(0, Attendance::count());
        $this->reviewCorrection($correction, ['decision' => 'approved'])->assertSessionHas('success');
        $this->assertSame(600, Attendance::firstOrFail()->worked_minutes);
    }

    public function test_radius_and_browser_accuracy_are_independent_limits(): void
    {
        $this->enable();
        $settings = CompanySetting::findOrFail(1);
        $policy = [...$settings->attendance_policy, 'max_accuracy' => 20];
        $settings->update(['attendance_policy' => $policy]);
        $config = [...$this->branch->attendance_verification, 'latitude' => 0, 'longitude' => 0];
        $config['test_signature'] = resolve(AttendancePolicyService::class)->signature($config, $policy);
        $this->branch->update(['attendance_verification' => $config]);
        $service = resolve(AttendanceVerificationService::class);
        $resolved = $service->policy($this->employee, 'clock_in');

        foreach ([
            [0, 10, true], [100, 20, true], [120, 20, true], [140, 20, true],
            [150, 20, true], [150.01, 5, false], [170, 20, false], [200, 10, false],
            [100, 20.01, false], [0, 200, false],
        ] as [$distance, $accuracy, $allowed]) {
            $input = ['latitude' => rad2deg($distance / 6371000), 'longitude' => 0,
                'accuracy' => $accuracy, 'captured_at' => now()->getTimestampMs()];
            try {
                $proof = $service->evaluate($resolved, $input, '127.0.0.1');
                $this->assertTrue($allowed, "Unexpected acceptance at {$distance} m with {$accuracy} m accuracy.");
                $this->assertEqualsWithDelta($distance, $proof['distance_metres'], 0.000001);
                $this->assertSame((float) $accuracy, $proof['location'][2]);
            } catch (\InvalidArgumentException $exception) {
                $this->assertFalse($allowed, $exception->getMessage());
                $this->assertStringContainsString($accuracy > 20 ? 'accuracy' : 'outside', $exception->getMessage());
            }
        }
        $this->assertSame(0, Attendance::count());
        $this->assertSame(0, AttendancePunch::count());
    }

    public function test_numeric_overflow_in_accuracy_is_rejected_and_recorded_safely(): void
    {
        $this->enable();
        $this->post($this->base.'/attendance/clock-in', $this->proof('clock_in', ['accuracy' => '1e309']))
            ->assertSessionHas('attendance_verification_attempt');
        $attempt = AttendanceVerificationAttempt::firstOrFail();
        $this->assertSame('rejected', $attempt->evidence['result']);
        $this->assertArrayNotHasKey('location', $attempt->evidence);
        $this->assertSame(0, Attendance::count());
        $this->assertSame(0, AttendancePunch::count());
    }

    public function test_failed_checkout_keeps_session_open_and_fresh_duplicate_punches_do_not_write(): void
    {
        $this->enable();
        $this->post($this->base.'/attendance/clock-in', $this->proof())->assertSessionHas('success');
        $record = Attendance::firstOrFail();
        $before = $record->getAttributes();
        $this->post($this->base.'/attendance/clock-in', $this->proof())->assertSessionHas('error');
        Carbon::setTestNow(now('UTC')->addHours(2));
        foreach ([['latitude' => 12.8], ['accuracy' => 51], ['latitude' => null, 'longitude' => null, 'location_error' => 'denied']] as $changes) {
            $this->post($this->base.'/attendance/clock-out', $this->proof('clock_out', $changes))
                ->assertSessionHas('attendance_verification_attempt');
            $this->assertSame($before, $record->fresh()->getAttributes());
            $this->assertSame(1, AttendancePunch::count());
        }
        $this->post($this->base.'/attendance/clock-out', $this->proof('clock_out'))->assertSessionHas('success');
        $this->assertNotNull($record->fresh()->clock_out);
        $this->assertSame(2, AttendancePunch::count());
        $this->post($this->base.'/attendance/clock-out', $this->proof('clock_out'))->assertSessionHas('error');
        $this->assertSame(2, AttendancePunch::count());
    }

    public function test_admin_can_simulate_location_checks_without_creating_attendance(): void
    {
        $this->actingAs($this->admin);
        $this->put($this->base.'/attendance/settings', ['enabled' => false, 'method' => 'location', 'max_accuracy' => 20])
            ->assertSessionHasNoErrors();
        $branchData = ['latitude' => 0, 'longitude' => 0, 'radius' => 150];
        $this->put($this->base.'/attendance/settings/branches/'.$this->branch->id, $branchData)->assertSessionHasNoErrors();
        $input = ['latitude' => rad2deg(120 / 6371000), 'longitude' => 0,
            'accuracy' => 20, 'captured_at' => now()->getTimestampMs()];
        $url = $this->base.'/attendance/settings/branches/'.$this->branch->id.'/test';
        $this->postJson($url, $input)->assertOk()->assertJsonPath('distance_metres', 120);
        $this->assertTrue($this->branch->fresh()->attendance_verification['tested']);
        $this->put($this->base.'/attendance/settings/branches/'.$this->branch->id, $branchData)->assertSessionHasNoErrors();
        $this->postJson($url, [...$input, 'latitude' => rad2deg(170 / 6371000)])->assertStatus(422)->assertJsonPath('message', 'You are outside the permitted office area.');
        $this->postJson($url, [...$input, 'accuracy' => 21])->assertStatus(422);
        $this->assertFalse($this->branch->fresh()->attendance_verification['tested']);
        $this->assertSame(0, Attendance::count());
        $this->assertSame(0, AttendancePunch::count());
        $this->assertFalse(CompanySetting::findOrFail(1)->attendance_policy['enabled']);
    }
}
