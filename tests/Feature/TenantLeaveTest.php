<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveBalance;
use App\Models\Tenant\LeaveRequest;
use App\Models\Tenant\LeaveType;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Services\Tenant\LeaveService;
use App\Services\TenantService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantLeaveTest extends TestCase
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
            ['slug' => 'leavecorp'],
            [
                'company_name' => 'Leave Corp',
                'database_name' => 'hrms_tenant_leavecorp',
                'contact_email' => 'admin@leavecorp.test',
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
                'starts_at' => now(),
                'expires_at' => now()->addMonth(),
            ]
        );

        // Provision tenant database (creates default roles, permissions, leave types, and EMP-0001)
        $this->tenantService->provisionTenant($this->tenant);

        $this->tenantService->switchToTenant($this->tenant);
        $this->employee = Employee::first();
        $this->tenantService->switchToLandlord();
    }

    protected function tearDown(): void
    {
        $this->tenantService->deleteTestingTenantDatabase($this->tenant);
        parent::tearDown();
    }

    /**
     * Test leave hub index renders balances and history.
     */
    public function test_can_view_leave_hub(): void
    {
        $this->post('http://leavecorp.localhost:8000/login', [
            'email' => 'admin@leavecorp.test',
            'password' => 'Password@123',
        ]);

        $response = $this->get('http://leavecorp.localhost:8000/leaves');
        $response->assertStatus(200);
        $response->assertSee('Leave Management & Approvals');
        $response->assertSee('Annual Leave');
    }

    /**
     * Test employee can apply for leave and balances are reserved.
     */
    public function test_employee_can_apply_for_leave(): void
    {
        $this->post('http://leavecorp.localhost:8000/login', [
            'email' => 'admin@leavecorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);
        $annualLeave = LeaveType::where('name', 'Annual Leave')->first();

        $startDate = now()->addDays(5)->toDateString();
        $endDate = now()->addDays(7)->toDateString(); // 3 days

        $response = $this->post('http://leavecorp.localhost:8000/leaves', [
            'leave_type_id' => $annualLeave->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'reason' => 'Family vacation',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');

        $this->tenantService->switchToTenant($this->tenant);
        $leaveRequest = LeaveRequest::where('employee_id', $this->employee->id)->first();
        $this->assertNotNull($leaveRequest);
        $this->assertEquals(3, $leaveRequest->total_days);
        $this->assertEquals('pending', $leaveRequest->status);

        $balance = LeaveBalance::where('employee_id', $this->employee->id)
            ->where('leave_type_id', $annualLeave->id)
            ->first();
        $this->assertEquals(3, $balance->pending_days);
        $this->assertEquals(27, $balance->remaining_days); // 30 - 3
    }

    /**
     * Test HR can approve leave request and attendance synchronizes automatically.
     */
    public function test_manager_can_approve_leave_and_sync_attendance(): void
    {
        $this->post('http://leavecorp.localhost:8000/login', [
            'email' => 'admin@leavecorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);
        $annualLeave = LeaveType::where('name', 'Annual Leave')->first();
        $applicant = $this->createLeaveApplicant('EMP-0201', 'approval.applicant@leavecorp.test');

        $startDate = now()->addDays(2)->toDateString();
        $endDate = now()->addDays(3)->toDateString(); // 2 days

        $leaveRequest = LeaveRequest::create([
            'employee_id' => $applicant->id,
            'leave_type_id' => $annualLeave->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'total_days' => 2,
            'reason' => 'Medical checkup',
            'status' => 'pending',
        ]);

        $balance = LeaveBalance::create([
            'employee_id' => $applicant->id,
            'leave_type_id' => $annualLeave->id,
            'year' => (int) now()->format('Y'),
            'allocated_days' => 30,
            'used_days' => 0,
            'pending_days' => 2,
        ]);

        // Create a pre-existing soft-deleted attendance record for start_date
        $softDeletedAtt = Attendance::create([
            'employee_id' => $applicant->id,
            'date' => $startDate,
            'status' => 'absent',
        ]);
        $softDeletedAtt->delete(); // Trashed

        // Approve leave
        $response = $this->post("http://leavecorp.localhost:8000/leaves/{$leaveRequest->id}/approve", [
            'admin_remarks' => 'Approved by Director',
        ]);

        $response->assertStatus(302);
        $this->assertNull(session('error'), (string) session('error'));
        $response->assertSessionHas('success');

        $leaveRequest->refresh();
        $balance->refresh();

        $this->assertEquals('approved', $leaveRequest->status);
        $this->assertEquals('Approved by Director', $leaveRequest->admin_remarks);
        $this->assertEquals(2, $balance->used_days);
        $this->assertEquals(0, $balance->pending_days);

        // Verify Attendance records synchronized for both days
        $att1 = Attendance::where('employee_id', $applicant->id)->whereDate('date', $startDate)->first();
        $att2 = Attendance::where('employee_id', $applicant->id)->whereDate('date', $endDate)->first();

        $this->assertNotNull($att1);
        $this->assertNotNull($att2);
        $this->assertEquals('on_leave', $att1->status);
        $this->assertEquals('on_leave', $att2->status);
    }

    /**
     * Test HR can reject leave request and reserved balance is restored.
     */
    public function test_manager_can_reject_leave_request(): void
    {
        $this->post('http://leavecorp.localhost:8000/login', [
            'email' => 'admin@leavecorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);
        $casualLeave = LeaveType::where('name', 'Casual Leave')->first();
        $applicant = $this->createLeaveApplicant('EMP-0202', 'rejection.applicant@leavecorp.test');

        $leaveRequest = LeaveRequest::create([
            'employee_id' => $applicant->id,
            'leave_type_id' => $casualLeave->id,
            'start_date' => now()->addDays(10)->toDateString(),
            'end_date' => now()->addDays(11)->toDateString(),
            'total_days' => 2,
            'reason' => 'Personal work',
            'status' => 'pending',
        ]);

        $balance = LeaveBalance::create([
            'employee_id' => $applicant->id,
            'leave_type_id' => $casualLeave->id,
            'year' => (int) now()->format('Y'),
            'allocated_days' => 7,
            'used_days' => 0,
            'pending_days' => 2,
        ]);

        // Reject leave
        $response = $this->post("http://leavecorp.localhost:8000/leaves/{$leaveRequest->id}/reject", [
            'admin_remarks' => 'Peak project milestone week',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');

        $leaveRequest->refresh();
        $balance->refresh();

        $this->assertEquals('rejected', $leaveRequest->status);
        $this->assertEquals(0, $balance->pending_days);
        $this->assertEquals(0, $balance->used_days);
    }

    /**
     * Test employee can upload supporting medical certificate document.
     */
    public function test_employee_can_upload_supporting_document_for_leave(): void
    {
        Storage::fake('local');

        $this->post('http://leavecorp.localhost:8000/login', [
            'email' => 'admin@leavecorp.test',
            'password' => 'Password@123',
        ]);

        $this->tenantService->switchToTenant($this->tenant);
        $sickLeave = LeaveType::where('name', 'Sick Leave')->first();

        $file = UploadedFile::fake()->create('medical-report.pdf', 500, 'application/pdf');

        $response = $this->post('http://leavecorp.localhost:8000/leaves', [
            'leave_type_id' => $sickLeave->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(1)->toDateString(),
            'reason' => 'Hospital doctor consultation',
            'document_file' => $file,
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');

        $this->tenantService->switchToTenant($this->tenant);
        $leaveRequest = LeaveRequest::where('employee_id', $this->employee->id)->where('reason', 'Hospital doctor consultation')->first();
        $this->assertNotNull($leaveRequest);
        $this->assertNotNull($leaveRequest->document_path);
        Storage::disk('local')->assertExists($leaveRequest->document_path);
    }

    public function test_recommended_document_is_optional_for_application_and_authorized_approval(): void
    {
        $this->post('http://leavecorp.localhost:8000/login', ['email' => 'admin@leavecorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        $admin = User::where('email', 'admin@leavecorp.test')->firstOrFail();
        $sickLeave = LeaveType::where('name', 'Sick Leave')->firstOrFail();
        $sickLeave->update(['requires_proof' => true]);
        $applicant = $this->createLeaveApplicant('PROOF-OPTIONAL', 'optional@leavecorp.test');
        $staffUser = User::create([
            'employee_id' => $applicant->id, 'name' => $applicant->full_name, 'email' => $applicant->email,
            'password' => 'Password@123', 'role_id' => Role::where('name', 'Employee')->firstOrFail()->id, 'is_active' => true,
        ]);
        $this->actingAs($staffUser, 'web');
        $this->post('http://leavecorp.localhost:8000/leaves', [
            'leave_type_id' => $sickLeave->id, 'start_date' => '2026-11-02', 'end_date' => '2026-11-02', 'reason' => 'Unwell; no certificate available',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $leave = LeaveRequest::where('employee_id', $applicant->id)->firstOrFail();
        $this->assertNull($leave->document_path);
        $this->assertSame('pending', $leave->status);
        $page = $this->get('http://leavecorp.localhost:8000/leaves')->assertOk()->assertSee('Document recommended')
            ->assertSee('Supporting Certificate / Document (Optional)');
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//*[@id="leave_document_file"]/@required')->length);
        $this->assertSame(0, $xpath->query('//label[@for="leave_document_file"]//span[contains(@class,"text-danger")]')->length);
        $this->post('http://leavecorp.localhost:8000/leaves/'.$leave->id.'/approve')->assertForbidden();
        $this->assertSame('pending', $leave->refresh()->status);

        $this->actingAs($admin, 'web');
        $review = $this->get('http://leavecorp.localhost:8000/leaves')->assertOk()->assertSee('No supporting document is attached.');
        @$document->loadHTML($review->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame('1', $xpath->evaluate('string(//button[@data-bs-target="#approveModal" and @data-id="'.$leave->id.'"]/@data-proof-missing)'));
        $this->post('http://leavecorp.localhost:8000/leaves/'.$leave->id.'/approve', ['admin_remarks' => 'Reviewed without a certificate'])
            ->assertSessionHasNoErrors()->assertSessionHas('success')->assertSessionMissing('error');
        $this->assertSame('approved', $leave->refresh()->status);
        $this->assertNull($leave->document_path);
        $this->assertSame($this->employee->id, $leave->approved_by);
        $balance = LeaveBalance::where('employee_id', $applicant->id)->where('leave_type_id', $sickLeave->id)->firstOrFail();
        $this->assertEquals(1, $balance->used_days);
        $this->assertEquals(0, $balance->pending_days);
        $this->assertSame('on_leave', Attendance::where('employee_id', $applicant->id)->whereDate('date', '2026-11-02')->firstOrFail()->status);
    }

    public function test_proof_reminder_is_not_marked_for_attached_documents_or_other_leave_types(): void
    {
        Storage::fake('local');
        $this->post('http://leavecorp.localhost:8000/login', ['email' => 'admin@leavecorp.test', 'password' => 'Password@123']);
        $this->tenantService->switchToTenant($this->tenant);
        $sick = LeaveType::where('name', 'Sick Leave')->firstOrFail();
        $sick->update(['requires_proof' => true]);
        $annual = LeaveType::where('name', 'Annual Leave')->firstOrFail();
        $annual->update(['requires_proof' => false]);
        $applicant = $this->createLeaveApplicant('PROOF-PRESENT', 'proof@leavecorp.test');
        $service = resolve(LeaveService::class);
        $withoutReminder = $service->applyLeave($applicant, [
            'leave_type_id' => $annual->id, 'start_date' => '2026-11-03', 'end_date' => '2026-11-03', 'reason' => 'Annual leave',
        ]);
        $withDocument = $service->applyLeave($applicant, [
            'leave_type_id' => $sick->id, 'start_date' => '2026-11-04', 'end_date' => '2026-11-04', 'reason' => 'Supported leave',
        ], UploadedFile::fake()->createWithContent('supporting.txt', 'Supporting information'));
        $page = $this->get('http://leavecorp.localhost:8000/leaves')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new \DOMXPath($document);
        foreach ([$withoutReminder, $withDocument] as $leave) {
            $this->assertSame('0', $xpath->evaluate('string(//button[@data-bs-target="#approveModal" and @data-id="'.$leave->id.'"]/@data-proof-missing)'));
        }
        Storage::disk('local')->assertExists($withDocument->document_path);
        $this->post('http://leavecorp.localhost:8000/leaves/'.$withDocument->id.'/approve')
            ->assertSessionHas('success')->assertSessionMissing('error');
        $this->assertSame('approved', $withDocument->refresh()->status);
        Storage::disk('local')->assertExists($withDocument->document_path);
    }

    private function createLeaveApplicant(string $employeeCode, string $email): Employee
    {
        return Employee::create([
            'employee_code' => $employeeCode,
            'first_name' => 'Leave',
            'last_name' => 'Applicant',
            'email' => $email,
            'joining_date' => now()->subYear()->toDateString(),
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'reporting_manager_id' => $this->employee->id,
        ]);
    }
}
