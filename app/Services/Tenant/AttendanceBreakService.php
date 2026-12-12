<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceBreakRequest;
use App\Models\Tenant\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AttendanceBreakService
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
        private readonly AuditService $auditService,
        private readonly PayrollPeriodGuard $periodGuard
    ) {}

    public function submit(Attendance $attendance, User $employeeUser, int $minutes, string $reason): AttendanceBreakRequest
    {
        abort_unless($employeeUser->hasPermission('view_own_attendance')
            && $employeeUser->employee_id !== null && $employeeUser->employee_id === $attendance->employee_id, 403);

        return DB::connection('tenant')->transaction(function () use ($attendance, $employeeUser, $minutes, $reason): AttendanceBreakRequest {
            $this->periodGuard->assertOpen($attendance->date->toDateString());
            $attendance = Attendance::query()->lockForUpdate()->findOrFail($attendance->id);
            $this->assertEligible($attendance);
            $this->assertReduction($attendance, $minutes);
            if (trim($reason) === '') {
                throw ValidationException::withMessages(['reason' => 'Explain why you need a smaller break deduction.']);
            }
            if (AttendanceBreakRequest::where('attendance_id', $attendance->id)->where('status', 'pending')->exists()) {
                throw new InvalidArgumentException('A break time correction request is already pending for this day.');
            }
            $request = AttendanceBreakRequest::create([
                'attendance_id' => $attendance->id,
                'employee_id' => $attendance->employee_id,
                'requested_by' => $employeeUser->id,
                'original_break_minutes' => $attendance->break_minutes,
                'requested_break_minutes' => $minutes,
                'reason' => trim($reason),
                'status' => 'pending',
                'attendance_snapshot' => $this->snapshot($attendance),
            ]);
            $this->auditService->log('attendance.break_requested', null, [
                'request_id' => $request->id, ...$this->snapshot($attendance),
                'requested_break_minutes' => $minutes, 'reason' => trim($reason),
            ], $employeeUser);

            return $request;
        });
    }

    public function review(AttendanceBreakRequest $request, User $admin, string $decision, ?string $notes): AttendanceBreakRequest
    {
        abort_unless($admin->hasPermission('manage_attendance'), 403);
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => 'Choose Approve or Reject.']);
        }
        $notes = trim((string) $notes);
        if ($decision === 'rejected' && $notes === '') {
            throw ValidationException::withMessages(['review_notes' => 'Explain why this request is being rejected.']);
        }

        return DB::connection('tenant')->transaction(function () use ($request, $admin, $decision, $notes): AttendanceBreakRequest {
            $this->periodGuard->lock();
            $request = AttendanceBreakRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($request->status !== 'pending') {
                throw new InvalidArgumentException('This request has already been reviewed.');
            }
            if ($decision === 'approved') {
                $attendance = Attendance::query()->lockForUpdate()->find($request->attendance_id);
                if (! $attendance || $attendance->employee_id !== $request->employee_id) {
                    throw new InvalidArgumentException('This attendance entry is no longer available. Reject this request.');
                }
                $this->periodGuard->assertOpen($attendance->date->toDateString());
                $this->assertEligible($attendance);
                // MySQL may reorder JSON object keys; array value comparison is order-independent.
                if ($request->attendance_snapshot != $this->snapshot($attendance)) {
                    throw new InvalidArgumentException('Attendance changed after this request was submitted. Reject it and ask the employee to submit a new request.');
                }
                $this->assertReduction($attendance, $request->requested_break_minutes);
                $data = [
                    'clock_in' => $attendance->clock_in,
                    'clock_out' => $attendance->clock_out,
                    'status' => $attendance->status,
                    'break_minutes' => $request->requested_break_minutes,
                ];
                $preview = $this->attendanceService->reviewManualAttendance($attendance->employee, $attendance->date->toDateString(), $data, $attendance);
                if ($preview['suggested_status'] !== null) {
                    $data['status'] = $preview['suggested_status'];
                }
                // Approval is the explicit HR decision; the shared service still checks leave/status conflicts.
                $data['override_confirmed'] = true;
                $data['override_reason'] = 'Approved break request: '.$request->reason.($notes !== '' ? ' HR notes: '.$notes : '');
                $this->attendanceService->updateAttendance($attendance, $data);
            }
            $request->update([
                'status' => $decision, 'reviewed_by' => $admin->id,
                'reviewed_at' => now(), 'review_notes' => $notes !== '' ? $notes : null,
            ]);
            $this->auditService->log('attendance.break_'.$decision, ['request_id' => $request->id, 'status' => 'pending'], [
                'request_id' => $request->id, 'attendance_id' => $request->attendance_id,
                'status' => $decision, 'original_break_minutes' => $request->original_break_minutes,
                'requested_break_minutes' => $request->requested_break_minutes, 'review_notes' => $notes,
            ], $admin);

            return $request->fresh();
        });
    }

    private function assertEligible(Attendance $attendance): void
    {
        if ($attendance->is_finalized) {
            throw new InvalidArgumentException('Finalized attendance cannot be changed.');
        }
        if (! $attendance->clock_in || ! $attendance->clock_out || $attendance->break_minutes === null
            || ! in_array($attendance->status, ['present', 'late', 'half_day'], true)) {
            throw new InvalidArgumentException('Break changes require a completed working attendance entry.');
        }
    }

    private function assertReduction(Attendance $attendance, int $minutes): void
    {
        $scheduled = $attendance->scheduled_break_minutes ?? $attendance->workSchedule?->unpaid_break_minutes ?? 0;
        $maximum = min($scheduled, $attendance->recorded_minutes ?? 0);
        if ($minutes < 0 || $minutes > $maximum || $minutes >= $attendance->break_minutes) {
            throw ValidationException::withMessages([
                'requested_break_minutes' => 'Enter a smaller break than the current deduction, from 0 to '.$maximum.' minutes.',
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(Attendance $attendance): array
    {
        return [
            ...AttendanceInterval::snapshot($attendance),
            'attendance_id' => $attendance->id,
            'employee_id' => $attendance->employee_id,
            'date' => $attendance->date->toDateString(),
            'clock_in' => $attendance->clock_in ? Carbon::parse($attendance->clock_in)->format('H:i:s') : null,
            'clock_out' => $attendance->clock_out ? Carbon::parse($attendance->clock_out)->format('H:i:s') : null,
            'work_schedule_id' => $attendance->work_schedule_id,
            'scheduled_break_minutes' => $attendance->scheduled_break_minutes,
            'break_minutes' => $attendance->break_minutes,
            'worked_minutes' => $attendance->worked_minutes,
            'status' => $attendance->status,
        ];
    }
}
