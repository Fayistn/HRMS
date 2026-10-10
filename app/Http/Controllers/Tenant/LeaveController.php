<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\ApproveLeaveRequest;
use App\Http\Requests\Tenant\RejectLeaveRequest;
use App\Http\Requests\Tenant\StoreLeaveRequest;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveRequest;
use App\Models\Tenant\LeaveType;
use App\Services\Tenant\LeaveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\File;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class LeaveController extends Controller
{
    public function __construct(
        protected LeaveService $leaveService
    ) {}

    /**
     * Display the combined leave hub with balances, personal history, and approval queue.
     */
    public function index(Request $request): View
    {
        $year = (int) $request->get('year', (int) now()->format('Y'));
        $loggedInEmployee = auth()->user()->employee;

        // 1. Employee personal balances and history
        $balances = $loggedInEmployee
            ? $this->leaveService->getEmployeeBalances($loggedInEmployee, $year)
            : collect();

        $myRequests = $loggedInEmployee
            ? LeaveRequest::with(['leaveType', 'approver'])
                ->where('employee_id', $loggedInEmployee->id)
                ->orderBy('id', 'desc')
                ->paginate(10, ['*'], 'my_page')
            : null;

        // 2. Company / Department approval queue (for Admins, HR & Managers)
        $canApprove = auth()->user()->hasPermission('approve_leaves')
            || auth()->user()->hasPermission('manage_employees');
        $canApproveCompanyWide = auth()->user()->hasRole('Company Admin')
            || auth()->user()->hasRole('HR Manager');

        $pendingApprovals = $canApprove
            ? $this->leaveService->getPendingApprovals(
                reportingManagerId: $canApproveCompanyWide ? null : $loggedInEmployee?->id
            )
            : collect();

        $companyRequestsQuery = LeaveRequest::with(['employee.branch', 'employee.department', 'leaveType', 'approver'])
            ->orderBy('id', 'desc');

        if ($canApprove && ! $canApproveCompanyWide) {
            $companyRequestsQuery->whereHas(
                'employee',
                fn ($query) => $query->where('reporting_manager_id', $loggedInEmployee?->id)
            );
        }

        $allCompanyRequests = $canApprove
            ? $companyRequestsQuery->paginate(15, ['*'], 'company_page')
            : null;

        $leaveTypes = LeaveType::all();

        return view('tenant.leaves.index', [
            'year' => $year,
            'loggedInEmployee' => $loggedInEmployee,
            'balances' => $balances,
            'myRequests' => $myRequests,
            'canApprove' => $canApprove,
            'pendingApprovals' => $pendingApprovals,
            'allCompanyRequests' => $allCompanyRequests,
            'leaveTypes' => $leaveTypes,
        ]);
    }

    /**
     * Submit a new leave request.
     */
    public function store(StoreLeaveRequest $request): RedirectResponse
    {
        $employee = auth()->user()->employee;

        if (! $employee) {
            return back()->with('error', 'Your user account is not linked to an employee profile.');
        }

        try {
            $file = $request->file('document_file');
            $this->leaveService->applyLeave($employee, $request->validated(), $file);

            return back()->with('success', 'Leave application submitted successfully! It has been routed for manager approval.');
        } catch (Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Approve a pending leave request.
     */
    public function approve(ApproveLeaveRequest $request, LeaveRequest $leave): RedirectResponse
    {
        $approver = auth()->user()->employee ?? Employee::first();

        if (! $approver) {
            return back()->with('error', 'Approving user must be associated with an active employee.');
        }

        $this->authorizeLeaveApproval($leave, $approver);

        try {
            $this->leaveService->approveLeave($leave, $approver, $request->input('admin_remarks'));

            return back()->with('success', "Leave request for {$leave->employee->full_name} has been approved successfully. Attendance has been synchronized.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Reject a leave request.
     */
    public function reject(RejectLeaveRequest $request, LeaveRequest $leave): RedirectResponse
    {
        $approver = auth()->user()->employee ?? Employee::first();

        if (! $approver) {
            return back()->with('error', 'Rejecting user must be associated with an active employee.');
        }

        $this->authorizeLeaveApproval($leave, $approver);

        try {
            $this->leaveService->rejectLeave($leave, $approver, (string) $request->input('admin_remarks'));

            return back()->with('success', "Leave request for {$leave->employee->full_name} has been rejected.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Cancel an active or pending leave request.
     */
    public function cancel(LeaveRequest $leave): RedirectResponse
    {
        $employee = auth()->user()->employee;

        if (! $employee || ($leave->employee_id !== $employee->id && ! auth()->user()->hasPermission('approve_leaves'))) {
            abort(403, 'Unauthorized to cancel this leave request.');
        }

        try {
            $this->leaveService->cancelLeave($leave, $employee ?? $leave->employee);

            return back()->with('success', 'Leave request cancelled successfully. Balances have been restored.');
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Download attached medical certificate or supporting document.
     */
    public function downloadDocument(LeaveRequest $leave): StreamedResponse|RedirectResponse
    {
        $this->authorizeLeaveDocumentAccess($leave);

        if (empty($leave->document_path) || ! Storage::disk('local')->exists($leave->document_path)) {
            return back()->with('error', 'Supporting document file not found on storage.');
        }

        $fileName = 'leave-doc-'.$leave->id.'-'.basename($leave->document_path);

        return Storage::disk('local')->download($leave->document_path, $fileName);
    }

    /**
     * Upload or update document on an existing leave request.
     */
    public function uploadDocument(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $request->validate([
            'document_file' => [
                'required',
                File::types(config('document_uploads.extensions'))
                    ->max((int) config('document_uploads.max_kilobytes')),
            ],
        ]);

        $this->authorizeLeaveDocumentAccess($leave);

        try {
            /** @var UploadedFile $file */
            $file = $request->file('document_file');
            $this->leaveService->uploadSupportingDocument($leave, $file);

            return back()->with('success', 'Supporting document uploaded successfully.');
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['document_file' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors([
                'document_file' => 'The supporting document could not be saved. Please retry or contact the administrator.',
            ]);
        }
    }

    private function authorizeLeaveApproval(LeaveRequest $leave, Employee $approver): void
    {
        $user = auth()->user();

        if ($leave->employee_id === $approver->id) {
            abort(403, 'Employees cannot approve or reject their own leave requests.');
        }

        $canApproveCompanyWide = $user->hasRole('Company Admin') || $user->hasRole('HR Manager');
        $isDirectManager = $leave->employee?->reporting_manager_id === $approver->id;

        abort_unless($canApproveCompanyWide || $isDirectManager, 403, 'You may review only leave requests assigned to you.');
    }

    private function authorizeLeaveDocumentAccess(LeaveRequest $leave): void
    {
        $user = auth()->user();
        $employee = $user->employee;
        $isOwner = $employee && $leave->employee_id === $employee->id;
        $canApproveCompanyWide = $user->hasRole('Company Admin') || $user->hasRole('HR Manager');
        $isDirectManager = $employee && $leave->employee?->reporting_manager_id === $employee->id;

        abort_unless($isOwner || $canApproveCompanyWide || ($user->hasPermission('approve_leaves') && $isDirectManager), 403);
    }
}
