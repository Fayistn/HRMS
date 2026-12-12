<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendancePunch;
use App\Models\Tenant\AuditLog;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveRequest;
use App\Models\Tenant\WorkSchedule;
use App\Services\TenantService;
use App\Support\CompanyTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AttendanceService
{
    public function __construct(
        private readonly AuditService $auditService
    ) {}

    /**
     * Standard work shift settings.
     */
    public const SHIFT_START_TIME = '09:00:00';

    public const LATE_THRESHOLD_TIME = '09:15:00';

    public const HALF_DAY_MAX_HOURS = 4.0;

    /**
     * Record an employee's self-service clock-in for today.
     *
     * @param  array<string, mixed>  $options
     */
    public function clockIn(Employee $employee, array $options = []): Attendance
    {
        $options['verification'] = resolve(AttendanceVerificationService::class)->verify($employee, 'clock_in', $options);
        return DB::transaction(function () use ($employee, $options) {
            resolve(PayrollPeriodGuard::class)->lock();
            Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $today = now()->toDateString();
            $schedule = $this->resolveSchedule($employee, $today);
            $clockNow = now('UTC')->setTimezone($this->attendanceTimezone($employee, $today, $schedule));
            $today = $clockNow->toDateString();
            $nowTime = $clockNow->format('H:i:s');
            resolve(PayrollPeriodGuard::class)->assertOpen($today);

            /** @var Attendance|null $attendance */
            $attendance = Attendance::withTrashed()
                ->where('employee_id', $employee->id)
                ->whereDate('date', $today)
                ->lockForUpdate()
                ->first();

            if ($attendance && ! $attendance->trashed() && $attendance->clock_in) {
                throw new InvalidArgumentException('You have already clocked in for today at '.Carbon::parse($attendance->clock_in)->format(CompanyTime::pattern()).'.');
            }
            if ($attendance?->is_finalized) {
                throw new InvalidArgumentException('Finalized attendance cannot be changed.');
            }

            if ($attendance && in_array($attendance->status, ['on_leave', 'holiday'], true)) {
                throw new InvalidArgumentException('Attendance cannot be clocked against approved leave or a holiday. Ask HR to correct the schedule first.');
            }

            if (Attendance::where('employee_id', $employee->id)->whereNotNull('clock_in')->whereNull('clock_out')->exists()) {
                throw new InvalidArgumentException('An earlier shift is still open. Clock out of that shift first, or ask HR to correct the missing punch.');
            }
            $interval = AttendanceInterval::resolve($today, $nowTime, null, null, $clockNow->timezoneName);
            $interval['clock_in_at_utc'] = $clockNow->copy()->utc()->format('Y-m-d H:i:s');
            $this->assertNoOverlap($employee->id, $interval, $attendance?->id);

            // Determine if late arrival
            $lateThreshold = Carbon::parse($today.' '.($schedule?->shift_start ?? self::SHIFT_START_TIME))
                ->addMinutes($schedule?->grace_minutes ?? 15)
                ->format('H:i:s');
            $status = ($nowTime > $lateThreshold) ? 'late' : 'present';

            if ($attendance) {
                if ($attendance->trashed()) {
                    $attendance->restore();
                }
                $attendance->update([
                    ...$interval,
                    'clock_in' => $nowTime,
                    'clock_out' => null,
                    'break_minutes' => null,
                    'break_review_required' => false,
                    'worked_minutes' => null,
                    'payable_minutes' => null,
                    'overtime_minutes' => null,
                    'total_hours' => null,
                    'work_schedule_id' => $schedule?->id,
                    'scheduled_break_minutes' => $schedule?->unpaid_break_minutes ?? 0,
                    'scheduled_shift_minutes' => $schedule ? $schedule->standard_day_minutes + $schedule->unpaid_break_minutes : null,
                    'status' => $status,
                    'clock_in_ip' => $options['ip'] ?? request()->ip(),
                    'clock_in_location' => $options['location'] ?? null,
                    'notes' => $options['notes'] ?? $attendance->notes,
                ]);
                resolve(OvertimeService::class)->refreshRecorded($attendance);
                $this->recordPunch($attendance, 'clock_in', $options);
                $this->auditService->log('attendance.clock_in', null, $this->auditSnapshot($attendance->fresh()));

                return $attendance->fresh();
            }

            $attendance = Attendance::create([
                'employee_id' => $employee->id,
                'work_schedule_id' => $schedule?->id,
                'scheduled_break_minutes' => $schedule?->unpaid_break_minutes ?? 0,
                'scheduled_shift_minutes' => $schedule ? $schedule->standard_day_minutes + $schedule->unpaid_break_minutes : null,
                'date' => $today,
                ...$interval,
                'clock_in' => $nowTime,
                'status' => $status,
                'clock_in_ip' => $options['ip'] ?? request()->ip(),
                'clock_in_location' => $options['location'] ?? null,
                'notes' => $options['notes'] ?? null,
            ]);

            resolve(OvertimeService::class)->refreshRecorded($attendance);
            $this->recordPunch($attendance, 'clock_in', $options);
            $this->auditService->log('attendance.clock_in', null, $this->auditSnapshot($attendance));

            return $attendance;
        });
    }

    /**
     * Record an employee's self-service clock-out for today.
     *
     * @param  array<string, mixed>  $options
     */
    public function clockOut(Employee $employee, array $options = []): Attendance
    {
        $options['verification'] = resolve(AttendanceVerificationService::class)->verify($employee, 'clock_out', $options);
        return DB::transaction(function () use ($employee, $options) {
            // Lock all open sessions: an overnight session belongs to its starting date.
            resolve(PayrollPeriodGuard::class)->lock();
            Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $open = Attendance::where('employee_id', $employee->id)->whereNotNull('clock_in')
                ->whereNull('clock_out')->lockForUpdate()->get();
            if ($open->count() !== 1) {
                throw new InvalidArgumentException($open->isEmpty()
                    ? 'You must clock in before you can clock out. Ask HR to submit a correction if a punch is missing.'
                    : 'Multiple open shifts were found. Ask HR to correct them before clocking out.');
            }
            $attendance = $open->first();
            if ($attendance->is_finalized) {
                throw new InvalidArgumentException('Finalized attendance cannot be changed.');
            }
            $today = $attendance->date->toDateString();
            $schedule = $attendance->workSchedule ?? $this->resolveSchedule($employee, $today);
            $zone = $attendance->attendance_timezone ?: $this->attendanceTimezone($employee, $today, $schedule);
            $clockNow = now('UTC')->setTimezone($zone);
            $nowTime = $clockNow->format('H:i:s');
            $duration = $this->calculateDuration($today, $attendance->clock_in, $nowTime, $schedule, $attendance,
                ['clock_out_date' => $clockNow->toDateString()], $clockNow->copy()->utc());
            $this->guardInterval($today, $duration, $attendance);
            $this->assertNoOverlap($employee->id, $duration, $attendance->id);
            if (($duration['worked_minutes'] + $duration['break_minutes']) > 960) {
                throw new InvalidArgumentException('This shift exceeds 16 hours. Ask HR to review and record the clock-out with a reason.');
            }
            $halfDayMinutes = $schedule?->half_day_minutes ?? (int) (self::HALF_DAY_MAX_HOURS * 60);

            $status = $attendance->status;
            if ($duration['worked_minutes'] !== null && $duration['worked_minutes'] <= $halfDayMinutes) {
                $status = 'half_day';
            }

            $attendance->update([
                ...$duration,
                'clock_out' => $nowTime,
                'status' => $status,
                'notes' => $options['notes'] ?? $attendance->notes,
            ]);

            resolve(OvertimeService::class)->refreshRecorded($attendance);
            $this->recordPunch($attendance, 'clock_out', $options);
            $this->auditService->log('attendance.clock_out', null, $this->auditSnapshot($attendance->fresh()));

            return $attendance->fresh();
        });
    }

    /**
     * Log manual attendance for an employee (by HR / Admin).
     *
     * @param  array<string, mixed>  $data
     */
    public function logManualAttendance(array $data): Attendance
    {
        return DB::transaction(function () use ($data) {
            resolve(PayrollPeriodGuard::class)->assertOpen($data['date']);

            $existing = Attendance::withTrashed()
                ->where('employee_id', $data['employee_id'])
                ->whereDate('date', $data['date'])
                ->lockForUpdate()
                ->first();

            if ($existing?->is_finalized) {
                throw new InvalidArgumentException('Finalized attendance cannot be changed.');
            }

            $schedule = $existing?->workSchedule
                ?? $this->resolveSchedule(Employee::findOrFail($data['employee_id']), $data['date']);
            $duration = $this->calculateDuration($data['date'], $data['clock_in'] ?? null, $data['clock_out'] ?? null, $schedule, $existing, $data);
            $review = $this->reviewManualAttendance(Employee::findOrFail($data['employee_id']), $data['date'], $data, $existing);
            $this->assertManualReview($review, $data);
            $this->guardInterval($data['date'], $duration, $existing);

            if ($existing) {
                $oldValues = $this->auditSnapshot($existing);
                if ($existing->trashed()) {
                    $existing->restore();
                }
                $existing->update([
                    ...$duration,
                    'work_schedule_id' => $schedule?->id,
                    'clock_in' => $data['clock_in'] ?? null,
                    'clock_out' => $data['clock_out'] ?? null,
                    'status' => $data['status'],
                    'clock_in_ip' => request()->ip(),
                    'notes' => $data['notes'] ?? null,
                ]);
                resolve(OvertimeService::class)->refreshRecorded($existing);
                $this->auditService->log('attendance.manual_update', $oldValues, $this->manualAuditSnapshot($existing->fresh(), $review, $data));

                return $existing->fresh();
            }

            $attendance = Attendance::create([
                ...$duration,
                'employee_id' => $data['employee_id'],
                'work_schedule_id' => $schedule?->id,
                'date' => $data['date'],
                'clock_in' => $data['clock_in'] ?? null,
                'clock_out' => $data['clock_out'] ?? null,
                'status' => $data['status'],
                'clock_in_ip' => request()->ip(),
                'notes' => $data['notes'] ?? null,
            ]);

            resolve(OvertimeService::class)->refreshRecorded($attendance);
            $this->auditService->log('attendance.manual_create', null, $this->manualAuditSnapshot($attendance, $review, $data));

            return $attendance;
        });
    }

    /**
     * Update an existing attendance record.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateAttendance(Attendance $attendance, array $data): Attendance
    {
        return DB::transaction(function () use ($attendance, $data) {
            resolve(PayrollPeriodGuard::class)->assertOpen($attendance->date->toDateString());
            $attendance = Attendance::query()->lockForUpdate()->findOrFail($attendance->id);
            if ($attendance->is_finalized) {
                throw new InvalidArgumentException('Finalized attendance cannot be edited.');
            }
            $oldValues = $this->auditSnapshot($attendance);
            $clockIn = array_key_exists('clock_in', $data) ? $data['clock_in'] : $attendance->clock_in;
            $clockOut = array_key_exists('clock_out', $data) ? $data['clock_out'] : $attendance->clock_out;
            $dateStr = $attendance->date->toDateString();
            $schedule = $attendance->workSchedule ?? $this->resolveSchedule($attendance->employee, $dateStr);
            $duration = $this->calculateDuration($dateStr, $clockIn, $clockOut, $schedule, $attendance, $data);
            $reviewData = [...$data, 'clock_in' => $clockIn, 'clock_out' => $clockOut];
            $review = $this->reviewManualAttendance($attendance->employee, $dateStr, $reviewData, $attendance);
            $this->assertManualReview($review, $reviewData);
            $this->guardInterval($dateStr, $duration, $attendance);

            $attendance->update([
                ...$duration,
                'work_schedule_id' => $schedule?->id,
                'clock_in' => $clockIn,
                'clock_out' => $clockOut,
                'status' => $data['status'],
                'notes' => $data['notes'] ?? $attendance->notes,
            ]);

            resolve(OvertimeService::class)->refreshRecorded($attendance);
            $this->auditService->log('attendance.manual_update', $oldValues, $this->manualAuditSnapshot($attendance->fresh(), $review, $data));

            return $attendance->fresh();
        });
    }

    public function deleteAttendance(Attendance $attendance): void
    {
        DB::transaction(function () use ($attendance): void {
            resolve(PayrollPeriodGuard::class)->assertOpen($attendance->date->toDateString());
            $attendance = Attendance::query()->lockForUpdate()->findOrFail($attendance->id);
            if ($attendance->is_finalized) {
                throw new InvalidArgumentException('Finalized attendance cannot be deleted.');
            }
            $this->guardInterval($attendance->date->toDateString(), [], $attendance);
            $oldValues = $this->auditSnapshot($attendance);
            $attendance->delete();

            $this->auditService->log('attendance.delete', $oldValues, [
                'attendance_id' => $attendance->id,
                'deleted_at' => $attendance->deleted_at?->toISOString(),
            ]);
        });
    }

    /**
     * Load the current exception reason from the latest attendance write, in one tenant-scoped query.
     * A later correction without an exception must not revive an older reason.
     *
     * @param  array<int>  $attendanceIds
     * @return array<int, string|null>
     */
    public function savedExceptionReasons(array $attendanceIds): array
    {
        if (! $attendanceIds) {
            return [];
        }

        $logs = AuditLog::whereIn('action', [
            'attendance.manual_create', 'attendance.manual_update',
            'attendance.clock_in', 'attendance.clock_out',
        ])->whereIn('new_values->attendance_id', $attendanceIds)->latest('id')->get(['new_values']);

        $reasons = [];
        foreach ($logs as $log) {
            $attendanceId = (int) $log->new_values['attendance_id'];
            if (array_key_exists($attendanceId, $reasons)) {
                continue;
            }

            $review = $log->new_values['status_review'] ?? [];
            $reason = trim((string) ($review['override_reason'] ?? ''));
            $reasons[$attendanceId] = ! empty($review['override_confirmed']) && $reason !== '' ? $reason : null;
        }

        return $reasons;
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function reviewManualAttendance(Employee $employee, string $date, array $data, ?Attendance $existing = null): array
    {
        $schedule = $existing?->workSchedule ?? $this->resolveSchedule($employee, $date);
        $duration = $this->calculateDuration($date, $data['clock_in'] ?? null, $data['clock_out'] ?? null, $schedule, $existing, $data);
        $settings = CompanySetting::findOrFail(1);
        $workingDay = resolve(CompanyCalendar::class)->isWorkingDay($employee->id, $date, $settings);
        $leaves = LeaveRequest::where('employee_id', $employee->id)->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->get()
            ->filter(fn ($leave) => $leave->chargeable_dates === null || in_array($date, $leave->chargeable_dates, true));
        $status = $data['status'];
        $hasTimes = ! empty($data['clock_in']) || ! empty($data['clock_out']);
        $warnings = [];
        $errors = [];
        try {
            $this->assertNoOverlap($employee->id, $duration, $existing?->id);
        } catch (InvalidArgumentException $error) {
            $errors[] = $error->getMessage();
        }
        if (($duration['worked_minutes'] ?? 0) + ($duration['break_minutes'] ?? 0) > 960) {
            $warnings[] = 'This continuous shift exceeds 16 hours. Check the clock-out date and confirm the HR exception with a reason.';
        }
        $suggested = null;
        if ($existing?->is_finalized) {
            $errors[] = 'Finalized attendance cannot be changed.';
        }
        if ($leaves->count() > 1) {
            $errors[] = 'Overlapping approved leave requests cover this date. Resolve them in Leave Requests first.';
        }
        if ($status === 'on_leave' && $leaves->isEmpty()) {
            $errors[] = 'Approve a leave request for this employee and date before choosing On Leave.';
        }
        if ($leaves->isNotEmpty() && $status !== 'on_leave') {
            $errors[] = 'Approved leave covers this date. Correct or cancel the leave request before choosing a different attendance status.';
        }
        if (in_array($status, ['absent', 'on_leave', 'holiday'], true) && $hasTimes) {
            $errors[] = 'Absent, On Leave and Holiday cannot include clock times. Clear the times, or record the actual work using a working status.';
        }
        if (in_array($status, ['present', 'late', 'half_day'], true)) {
            if (! $workingDay) {
                $warnings[] = 'This date is a company holiday or scheduled day off. Confirm why work was recorded.';
            }
            if ($duration['worked_minutes'] === null) {
                $warnings[] = 'The working status cannot be fully checked without both clock times. Confirm the attendance from your records.';
            } elseif ($duration['worked_minutes'] <= 0) {
                $warnings[] = 'No working minutes remain after the unpaid break. Review the times and break policy before confirming this status.';
            } else {
                $halfDay = $schedule?->half_day_minutes ?? (int) (self::HALF_DAY_MAX_HOURS * 60);
                if ($duration['worked_minutes'] <= $halfDay) {
                    $suggested = 'half_day';
                } elseif ($schedule && ! empty($data['clock_in'])) {
                    $zone = $schedule->timezone ?: config('app.timezone');
                    $lateAfter = Carbon::parse($date.' '.$schedule->shift_start, $zone)->addMinutes($schedule->grace_minutes);
                    $suggested = Carbon::parse($date.' '.$data['clock_in'], $zone)->greaterThan($lateAfter) ? 'late' : 'present';
                } else {
                    $warnings[] = 'No work schedule is available to check arrival time. Confirm the selected status.';
                }
                if ($suggested !== null && $status !== $suggested) {
                    $label = ['present' => 'Present', 'late' => 'Late Arrival', 'half_day' => 'Half Day'][$suggested];
                    $warnings[] = 'The clock times and schedule suggest '.$label.', but a different status is selected.';
                }
            }
        } elseif ($status === 'holiday' && $workingDay) {
            $warnings[] = 'This is a scheduled working day and is not in the company holiday calendar. Confirm why it should be Holiday.';
        } elseif ($status === 'absent' && ! $workingDay) {
            $warnings[] = 'This is a company holiday or scheduled day off. Attendance absence does not deduct salary on this date; review the selected status.';
        }
        if ($leaves->isNotEmpty()) {
            $suggested = 'on_leave';
        } elseif (! $workingDay && ! $hasTimes) {
            $suggested = 'holiday';
        }

        return [
            'suggested_status' => $suggested,
            'warnings' => $warnings,
            'errors' => $errors,
            'duration' => $duration,
            'max_break_minutes' => min(
                $duration['scheduled_break_minutes'],
                ($duration['worked_minutes'] ?? 0) + ($duration['break_minutes'] ?? 0)
            ),
            'context' => [
                'scheduled_break_minutes' => $duration['scheduled_break_minutes'],
                'schedule_id' => $schedule?->id, 'schedule_name' => $schedule?->name,
                'ends_next_day' => (bool) $schedule?->ends_next_day,
                'shift_start' => $schedule?->shift_start, 'grace_minutes' => $schedule?->grace_minutes,
                'half_day_minutes' => $schedule?->half_day_minutes, 'is_working_day' => $workingDay,
                'approved_leave_ids' => $leaves->pluck('id')->values()->all(),
            ],
        ];
    }

    /** @param array<string, mixed> $review
     * @param  array<string, mixed>  $data
     */
    private function assertManualReview(array $review, array $data): void
    {
        if ($review['errors']) {
            throw ValidationException::withMessages(['status' => $review['errors']]);
        }
        if ($review['warnings']) {
            if (! filter_var($data['override_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                throw ValidationException::withMessages(['status' => [...$review['warnings'], 'Correct the entry, or confirm the HR exception and provide a reason.']]);
            }
            if (trim((string) ($data['override_reason'] ?? '')) === '') {
                throw ValidationException::withMessages(['override_reason' => 'Explain why this attendance status is being used despite the warning.']);
            }
        }
    }

    /** @param array<string, mixed> $review
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function manualAuditSnapshot(Attendance $attendance, array $review, array $data): array
    {
        return [...$this->auditSnapshot($attendance), 'status_review' => [
            'suggested_status' => $review['suggested_status'], 'warnings' => $review['warnings'],
            'context' => $review['context'], 'override_confirmed' => (bool) $review['warnings'],
            'override_reason' => $review['warnings'] ? trim((string) $data['override_reason']) : null,
        ]];
    }

    /** @return array<string, int|float|null> */
    private function calculateDuration(string $date, ?string $clockIn, ?string $clockOut, ?WorkSchedule $schedule, ?Attendance $existing = null, array $data = [], ?Carbon $actualOut = null): array
    {
        $plannedBreak = $existing?->scheduled_break_minutes ?? $schedule?->unpaid_break_minutes ?? 0;
        $shiftMinutes = $existing?->scheduled_shift_minutes ?? ($schedule ? $schedule->standard_day_minutes + $plannedBreak : null);
        $timezone = $existing?->attendance_timezone ?: ($schedule?->timezone ?: (resolve(TenantService::class)->getTenant()?->timezone ?: config('app.timezone')));
        $outDate = array_key_exists('clock_out_date', $data) ? $data['clock_out_date'] : $existing?->clock_out_date?->toDateString();
        $interval = AttendanceInterval::resolve($date, $clockIn, $clockOut, $outDate, $timezone, false);
        // A break/status-only edit must retain the original punch instant, including a DST fold.
        foreach (['clock_in' => 'clock_in_at_utc', 'clock_out' => 'clock_out_at_utc'] as $timeField => $utcField) {
            $value = $timeField === 'clock_in' ? $clockIn : $clockOut;
            if ($value && $existing?->$utcField && Carbon::parse($value)->format('H:i:s') === Carbon::parse($existing->$timeField)->format('H:i:s')
                && ($timeField === 'clock_in' || ($outDate ?: $date) === ($existing->clock_out_date?->toDateString() ?: $date))) {
                $interval[$utcField] = $existing->$utcField;
            }
        }
        // Preserve the actual UTC instant on self-service checkout, including DST changes.
        if ($actualOut && $existing?->clock_in_at_utc) {
            $interval['clock_in_at_utc'] = $existing->clock_in_at_utc;
            $interval['clock_out_at_utc'] = $actualOut->format('Y-m-d H:i:s');
        }
        $snapshot = [...$interval, 'scheduled_break_minutes' => $plannedBreak, 'scheduled_shift_minutes' => $shiftMinutes, 'break_review_required' => false];
        if (empty($clockIn) || empty($clockOut)) {
            return [
                ...$snapshot,
                'total_hours' => null,
                'worked_minutes' => null,
                'payable_minutes' => null,
                'break_minutes' => null,
                'overtime_minutes' => null,
            ];
        }

        $in = Carbon::parse($interval['clock_in_at_utc'], 'UTC');
        $out = Carbon::parse($interval['clock_out_at_utc'], 'UTC');
        AttendanceInterval::validate($in, $out);

        $elapsedMinutes = (int) floor($in->diffInMinutes($out));
        $maximumBreak = min($plannedBreak, $elapsedMinutes);
        if (isset($data['break_minutes']) && $data['break_minutes'] !== '') {
            $breakMinutes = filter_var($data['break_minutes'], FILTER_VALIDATE_INT);
            if ($breakMinutes === false || $breakMinutes < 0 || $breakMinutes > $maximumBreak) {
                throw ValidationException::withMessages([
                    'break_minutes' => 'Unpaid break must be a whole number from 0 to '.$maximumBreak.' minutes. It cannot exceed the scheduled break or recorded attendance time.',
                ]);
            }
        } elseif (! array_key_exists('break_minutes', $data) && $existing?->break_minutes !== null) {
            // Preserve the daily deduction on edits that omit it; cap it if clock times shorten.
            $breakMinutes = min($existing->break_minutes, $maximumBreak);
        } else {
            $breakMinutes = $maximumBreak;
        }
        $workedMinutes = $elapsedMinutes - $breakMinutes;
        $overtimeThreshold = $schedule?->overtime_after_minutes;

        return [
            ...$snapshot,
            'total_hours' => round($workedMinutes / 60, 2),
            'worked_minutes' => $workedMinutes,
            'payable_minutes' => $workedMinutes,
            'break_minutes' => $breakMinutes,
            'overtime_minutes' => $overtimeThreshold === null ? null : max(0, $workedMinutes - $overtimeThreshold),
        ];
    }

    private function attendanceTimezone(Employee $employee, string $date, ?WorkSchedule $schedule): string
    {
        return $schedule?->timezone ?: (resolve(TenantService::class)->getTenant()?->timezone ?: config('app.timezone'));
    }

    private function guardInterval(string $date, array $interval, ?Attendance $existing = null): void
    {
        foreach (array_unique(array_filter([$date, $interval['clock_out_date'] ?? null, $existing?->clock_out_date?->toDateString()])) as $day) {
            resolve(PayrollPeriodGuard::class)->assertOpen($day);
        }
    }

    private function assertNoOverlap(int $employeeId, array $interval, ?int $exceptId): void
    {
        if (empty($interval['clock_in_at_utc'])) {
            return;
        }
        $start = Carbon::parse($interval['clock_in_at_utc'], 'UTC');
        $end = empty($interval['clock_out_at_utc']) ? null : Carbon::parse($interval['clock_out_at_utc'], 'UTC');
        $date = $start->copy()->setTimezone($interval['attendance_timezone'])->toDateString();
        $records = Attendance::where('employee_id', $employeeId)->whereNotNull('clock_in')
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))
            ->where(fn ($query) => $query->where(fn ($days) => $days
                ->whereDate('date', '>=', Carbon::parse($date)->subDay()->toDateString())
                ->whereDate('date', '<=', Carbon::parse($date)->addDay()->toDateString()))->orWhereNull('clock_out'))->get();
        foreach ($records as $record) {
            [$otherStart, $otherEnd] = AttendanceInterval::bounds($record, $interval['attendance_timezone']);
            if ($otherStart && (! $otherEnd || $start->lessThan($otherEnd)) && (! $end || $otherStart->lessThan($end))) {
                throw new InvalidArgumentException('This session overlaps another attendance entry for this employee. Correct the dates and times first.');
            }
        }
    }

    private function resolveSchedule(Employee $employee, string $localDate): ?WorkSchedule
    {
        return resolve(CompanyCalendar::class)->scheduleFor($employee->id, $localDate);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function recordPunch(Attendance $attendance, string $eventType, array $options): void
    {
        AttendancePunch::create([
            'attendance_id' => $attendance->id,
            'employee_id' => $attendance->employee_id,
            'event_type' => $eventType,
            'occurred_at_utc' => now()->utc(),
            'local_date' => now($attendance->attendance_timezone ?: config('app.timezone'))->toDateString(),
            'timezone' => $attendance->attendance_timezone ?: (string) config('app.timezone', 'UTC'),
            'source' => 'self_service',
            'verification' => $options['verification'] ?? null,
            'actor_user_id' => auth()->id(),
            'ip_address' => $options['ip'] ?? request()->ip(),
            'location' => $options['location'] ?? null,
            'notes' => $options['notes'] ?? null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function auditSnapshot(Attendance $attendance): array
    {
        return [
            'attendance_id' => $attendance->id,
            'employee_id' => $attendance->employee_id,
            'date' => $attendance->date?->toDateString(),
            'clock_in' => $attendance->clock_in,
            ...AttendanceInterval::snapshot($attendance),
            'clock_out' => $attendance->clock_out,
            'total_hours' => $attendance->total_hours,
            'work_schedule_id' => $attendance->work_schedule_id,
            'worked_minutes' => $attendance->worked_minutes,
            'payable_minutes' => $attendance->payable_minutes,
            'break_minutes' => $attendance->break_minutes,
            'scheduled_break_minutes' => $attendance->scheduled_break_minutes,
            'scheduled_shift_minutes' => $attendance->scheduled_shift_minutes,
            'break_review_required' => $attendance->break_review_required,
            'overtime_minutes' => $attendance->overtime_minutes,
            'status' => $attendance->status,
            'notes' => $attendance->notes,
        ];
    }

    /**
     * Compute summary statistics for a given date.
     *
     * @return array<string, int>
     */
    public function getDailyAttendanceStats(
        string $date,
        ?int $branchId = null,
        ?int $departmentId = null,
        ?array $visibleEmployeeIds = null
    ): array {
        $employeeQuery = Employee::where('employment_status', 'active');

        if ($visibleEmployeeIds !== null) {
            $employeeQuery->whereIn('id', $visibleEmployeeIds);
        }

        if ($branchId) {
            $employeeQuery->where('branch_id', $branchId);
        }
        if ($departmentId) {
            $employeeQuery->where('department_id', $departmentId);
        }

        $totalActive = $employeeQuery->count();
        $employeeIds = $employeeQuery->pluck('id');

        $attendances = Attendance::whereIn('employee_id', $employeeIds)
            ->whereDate('date', $date)
            ->get();

        $confirmedAttendances = $attendances;
        $present = $confirmedAttendances->where('status', 'present')->count();
        $late = $confirmedAttendances->where('status', 'late')->count();
        $halfDay = $confirmedAttendances->where('status', 'half_day')->count();
        $onLeave = $attendances->where('status', 'on_leave')->count();
        $holiday = $attendances->where('status', 'holiday')->count();

        $loggedTotal = $present + $late + $halfDay + $onLeave + $holiday;
        $absent = max(0, $totalActive - $loggedTotal);

        return [
            'total_active' => $totalActive,
            'present' => $present,
            'late' => $late,
            'half_day' => $halfDay,
            'on_leave' => $onLeave,
            'holiday' => $holiday,
            'absent' => $absent,
            'present_total' => $present + $late + $halfDay,
        ];
    }

    /**
     * Compute month matrix grid data for all employees.
     *
     * @return array<string, mixed>
     */
    public function getMonthlyAttendanceMatrix(
        int $year,
        int $month,
        ?int $branchId = null,
        ?int $departmentId = null,
        ?array $visibleEmployeeIds = null
    ): array {
        $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $daysInMonth = $startDate->daysInMonth;

        $employeeQuery = Employee::with(['branch', 'department', 'designation'])
            ->where('employment_status', 'active');

        if ($visibleEmployeeIds !== null) {
            $employeeQuery->whereIn('id', $visibleEmployeeIds);
        }

        if ($branchId) {
            $employeeQuery->where('branch_id', $branchId);
        }
        if ($departmentId) {
            $employeeQuery->where('department_id', $departmentId);
        }

        $employees = $employeeQuery->orderBy('first_name')->get();
        $employeeIds = $employees->pluck('id');

        $attendances = Attendance::whereIn('employee_id', $employeeIds)
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->get()
            ->groupBy('employee_id');

        $matrix = [];
        foreach ($employees as $employee) {
            $empAttendances = $attendances->get($employee->id, collect());
            $days = [];
            $totalHours = 0.0;
            $presentDays = 0;
            $lateDays = 0;

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $currentDate = Carbon::createFromDate($year, $month, $day)->toDateString();
                $record = $empAttendances->firstWhere('date', Carbon::parse($currentDate));

                if ($record) {
                    // Display captured daily values, without recalculating historical schedules.
                    $workedMinutes = $record->worked_minutes;
                    if ($workedMinutes === null && $record->total_hours !== null) {
                        $workedMinutes = (int) round((float) $record->total_hours * 60);
                    }
                    if (! $record->clock_out) {
                        $workedMinutes = null;
                    }

                    $days[$day] = [
                        'status' => $record->status,
                        'clock_in' => $record->clock_in,
                        'clock_out' => $record->clock_out,
                        'clock_out_date' => $record->clock_out_date?->toDateString(),
                        'date' => $currentDate,
                        'total_hours' => (float) ($record->total_hours ?? 0),
                        'worked_minutes' => $workedMinutes,
                        'recorded_minutes' => $record->recorded_minutes,
                        'break_minutes' => $record->clock_out ? $record->break_minutes : null,
                        'overtime_minutes' => $record->clock_out ? $record->overtime_minutes : null,
                    ];
                    $totalHours += (float) ($record->total_hours ?? 0);
                    if (in_array($record->status, ['present', 'late', 'half_day'])) {
                        $presentDays++;
                    }
                    if ($record->status === 'late') {
                        $lateDays++;
                    }
                } else {
                    $days[$day] = null;
                }
            }

            $matrix[] = [
                'employee' => $employee,
                'days' => $days,
                'total_hours' => round($totalHours, 2),
                'present_days' => $presentDays,
                'late_days' => $lateDays,
            ];
        }

        return [
            'year' => $year,
            'month' => $month,
            'daysInMonth' => $daysInMonth,
            'matrix' => $matrix,
        ];
    }
}
