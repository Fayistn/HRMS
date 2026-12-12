<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Attendance;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveBalance;
use App\Models\Tenant\LeaveRequest;
use App\Models\Tenant\LeaveType;
use App\Models\Tenant\User;
use App\Services\TenantService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

class LeaveService
{
    public function __construct(
        private readonly PrivateDocumentStorage $documentStorage
    ) {}

    /**
     * Initialize annual leave balances for an employee if not already provisioned.
     *
     * @return Collection<int, LeaveBalance>
     */
    public function initializeYearlyBalances(Employee $employee, ?int $year = null): Collection
    {
        $year = $year ?? (int) now()->format('Y');
        $leaveTypes = LeaveType::all();

        foreach ($leaveTypes as $type) {
            LeaveBalance::firstOrCreate(
                [
                    'employee_id' => $employee->id,
                    'leave_type_id' => $type->id,
                    'year' => $year,
                ],
                [
                    'allocated_days' => $type->days_per_year,
                    'used_days' => 0,
                    'pending_days' => 0,
                ]
            );
        }

        return LeaveBalance::with('leaveType')
            ->where('employee_id', $employee->id)
            ->where('year', $year)
            ->get();
    }

    /**
     * Get an employee's leave balances for a year.
     *
     * @return Collection<int, LeaveBalance>
     */
    public function getEmployeeBalances(Employee $employee, ?int $year = null): Collection
    {
        $year = $year ?? (int) now()->format('Y');
        $this->initializeYearlyBalances($employee, $year);

        return LeaveBalance::with('leaveType')
            ->where('employee_id', $employee->id)
            ->where('year', $year)
            ->get();
    }

    /**
     * Submit a new leave request for an employee.
     *
     * @param  array<string, mixed>  $data
     */
    public function applyLeave(Employee $employee, array $data, ?UploadedFile $file = null): LeaveRequest
    {
        $documentPath = null;

        try {
            return DB::transaction(function () use ($employee, $data, $file, &$documentPath) {
                $startDate = Carbon::parse($data['start_date'])->startOfDay();
                $endDate = Carbon::parse($data['end_date'])->endOfDay();
                resolve(PayrollPeriodGuard::class)->assertOpen($startDate->toDateString(), $endDate->toDateString());

                if ($endDate->lessThan($startDate)) {
                    throw new InvalidArgumentException('Leave end date cannot be earlier than start date.');
                }

                if ($startDate->diffInDays($endDate) > 366) {
                    throw new InvalidArgumentException('Submit leave requests in periods of at most one year.');
                }
                if (LeaveRequest::where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved'])
                    ->whereDate('start_date', '<=', $endDate)->whereDate('end_date', '>=', $startDate)->exists()) {
                    throw new InvalidArgumentException('This request overlaps existing pending or approved leave.');
                }
                $dates = resolve(CompanyCalendar::class)->leaveDates($employee->id, $startDate->toDateString(), $endDate->toDateString());
                $totalDays = count($dates);
                if (! $totalDays) {
                    throw new InvalidArgumentException('This request contains no chargeable leave days.');
                }

                /** @var LeaveType $leaveType */
                $leaveType = LeaveType::findOrFail($data['leave_type_id']);

                // Supporting document is optional (users can attach or upload later)

                resolve(LeaveLedger::class)->move($employee, $leaveType, $dates, 'reserve');

                // Handle supporting certificate file upload with tenant isolation
                if ($file) {
                    $tenantSlug = request()->attributes->get('tenant')?->slug
                        ?? resolve(TenantService::class)->getTenant()?->slug
                        ?? session('active_tenant_slug', 'default');

                    $documentPath = $this->documentStorage->store(
                        $file,
                        "tenants/{$tenantSlug}/employees/{$employee->id}/leaves",
                        'leave-support'
                    );
                }

                return LeaveRequest::create([
                    'employee_id' => $employee->id,
                    'leave_type_id' => $leaveType->id,
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                    'total_days' => $totalDays,
                    'chargeable_dates' => $dates,
                    'reason' => $data['reason'],
                    'document_path' => $documentPath,
                    'status' => 'pending',
                ]);
            });
        } catch (Throwable $exception) {
            $this->documentStorage->deleteIfExists($documentPath);
            throw $exception;
        }
    }

    /**
     * Approve a pending leave request and synchronize attendance.
     */
    public function approveLeave(LeaveRequest $leaveRequest, Employee|User $approver, ?string $remarks = null): LeaveRequest
    {
        return DB::transaction(function () use ($leaveRequest, $approver, $remarks) {
            resolve(PayrollPeriodGuard::class)->assertOpen($leaveRequest->start_date->toDateString(), $leaveRequest->end_date->toDateString());
            $leaveRequest = LeaveRequest::query()->lockForUpdate()->findOrFail($leaveRequest->id);

            if ($leaveRequest->status !== 'pending') {
                throw new InvalidArgumentException('Only pending leave requests can be approved.');
            }

            // Supporting proof is advisory. The approval screen warns HR when it is missing.

            $dates = resolve(LeaveLedger::class)->dates($leaveRequest);
            resolve(LeaveLedger::class)->move($leaveRequest->employee, $leaveRequest->leaveType, $dates, 'approve');

            // Update leave request
            $leaveRequest->update([
                'status' => 'approved',
                'approved_by' => $approver instanceof Employee ? $approver->id : $approver->employee_id,
                'reviewed_by_user_id' => $approver instanceof Employee ? auth()->id() : $approver->id,
                'actioned_at' => now(),
                'admin_remarks' => $remarks,
            ]);

            // Synchronize with attendance records for every day of the approved leave
            foreach ($dates as $date) {
                $dateStr = Carbon::parse($date)->toDateString();

                $existingAtt = Attendance::withTrashed()
                    ->where('employee_id', $leaveRequest->employee_id)
                    ->whereDate('date', $dateStr)
                    ->first();

                if ($existingAtt) {
                    if ($existingAtt->is_finalized) {
                        throw new InvalidArgumentException('Attendance is finalized for '.$dateStr);
                    }
                    if (! $existingAtt->trashed() && in_array($existingAtt->status, ['present', 'late', 'half_day'], true)) {
                        throw new InvalidArgumentException(
                            "Leave overlaps worked attendance on {$dateStr}. Correct the attendance or adjust the leave request before approval."
                        );
                    }

                    if ($existingAtt->trashed()) {
                        $existingAtt->restore();
                    }
                    $existingAtt->update([
                        'status' => 'on_leave',
                        'notes' => "Approved Leave: {$leaveRequest->leaveType->name}",
                        'clock_in' => null,
                        'clock_out' => null,
                        'clock_out_date' => null,
                        'attendance_timezone' => null,
                        'clock_in_at_utc' => null,
                        'clock_out_at_utc' => null,
                        'total_hours' => null,
                    ]);
                } else {
                    Attendance::create([
                        'employee_id' => $leaveRequest->employee_id,
                        'date' => $dateStr,
                        'status' => 'on_leave',
                        'notes' => "Approved Leave: {$leaveRequest->leaveType->name}",
                    ]);
                }
            }

            return $leaveRequest->fresh();
        });
    }

    /**
     * Reject a leave request and return reserved days to balance.
     */
    public function rejectLeave(LeaveRequest $leaveRequest, Employee|User $approver, string $remarks): LeaveRequest
    {
        return DB::transaction(function () use ($leaveRequest, $approver, $remarks) {
            resolve(PayrollPeriodGuard::class)->lock();
            $leaveRequest = LeaveRequest::query()->lockForUpdate()->findOrFail($leaveRequest->id);

            if ($leaveRequest->status !== 'pending') {
                throw new InvalidArgumentException('Only pending leave requests can be rejected.');
            }

            resolve(LeaveLedger::class)->move($leaveRequest->employee, $leaveRequest->leaveType, resolve(LeaveLedger::class)->dates($leaveRequest), 'release');

            $leaveRequest->update([
                'status' => 'rejected',
                'approved_by' => $approver instanceof Employee ? $approver->id : $approver->employee_id,
                'reviewed_by_user_id' => $approver instanceof Employee ? auth()->id() : $approver->id,
                'actioned_at' => now(),
                'admin_remarks' => $remarks,
            ]);

            return $leaveRequest->fresh();
        });
    }

    /**
     * Cancel an active or pending leave request.
     */
    public function cancelLeave(LeaveRequest $leaveRequest, Employee $cancellingEmployee): LeaveRequest
    {
        return DB::transaction(function () use ($leaveRequest) {
            resolve(PayrollPeriodGuard::class)->assertOpen($leaveRequest->start_date->toDateString(), $leaveRequest->end_date->toDateString());
            $leaveRequest = LeaveRequest::query()->lockForUpdate()->findOrFail($leaveRequest->id);
            if (! in_array($leaveRequest->status, ['pending', 'approved'], true)) {
                throw new InvalidArgumentException('Only pending or approved leave can be cancelled.');
            }
            resolve(LeaveLedger::class)->move($leaveRequest->employee, $leaveRequest->leaveType, resolve(LeaveLedger::class)->dates($leaveRequest), $leaveRequest->status === 'approved' ? 'cancel_approved' : 'release');

            // If it was approved, remove the on_leave attendance records
            if ($leaveRequest->status === 'approved') {
                $period = CarbonPeriod::create($leaveRequest->start_date, $leaveRequest->end_date);
                foreach ($period as $date) {
                    Attendance::where('employee_id', $leaveRequest->employee_id)
                        ->whereDate('date', $date->toDateString())
                        ->where('status', 'on_leave')
                        ->delete();
                }
            }

            $leaveRequest->update([
                'status' => 'cancelled',
            ]);

            return $leaveRequest->fresh();
        });
    }

    /**
     * Retrieve all pending leave requests for company review.
     *
     * @return Collection<int, LeaveRequest>
     */
    public function getPendingApprovals(
        ?int $branchId = null,
        ?int $departmentId = null,
        ?int $reportingManagerId = null
    ): Collection {
        $query = LeaveRequest::with(['employee.branch', 'employee.department', 'leaveType'])
            ->where('status', 'pending');

        if ($branchId) {
            $query->whereHas('employee', fn ($q) => $q->where('branch_id', $branchId));
        }

        if ($departmentId) {
            $query->whereHas('employee', fn ($q) => $q->where('department_id', $departmentId));
        }

        if ($reportingManagerId) {
            $query->whereHas('employee', fn ($q) => $q->where('reporting_manager_id', $reportingManagerId));
        }

        return $query->orderBy('created_at', 'asc')->get();
    }

    /**
     * Attach or update supporting document on an existing leave request.
     */
    public function uploadSupportingDocument(LeaveRequest $leaveRequest, UploadedFile $file): LeaveRequest
    {
        $tenantSlug = request()->attributes->get('tenant')?->slug
            ?? resolve(TenantService::class)->getTenant()?->slug
            ?? session('active_tenant_slug', 'default');

        $documentPath = $this->documentStorage->store(
            $file,
            "tenants/{$tenantSlug}/employees/{$leaveRequest->employee_id}/leaves",
            'leave-support'
        );

        $oldDocumentPath = $leaveRequest->document_path;

        try {
            $leaveRequest->update([
                'document_path' => $documentPath,
            ]);
        } catch (Throwable $exception) {
            $this->documentStorage->deleteIfExists($documentPath);
            throw $exception;
        }

        $this->documentStorage->deleteIfExists($oldDocumentPath);

        return $leaveRequest->fresh();
    }
}
