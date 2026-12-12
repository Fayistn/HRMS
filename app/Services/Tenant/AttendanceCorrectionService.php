<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceCorrection;
use App\Models\Tenant\AttendancePunch;
use App\Models\Tenant\AttendanceVerificationAttempt;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\Payroll;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AttendanceCorrectionService
{
    public function submit(Employee $employee, array $input, ?AttendanceCorrection $correction = null): AttendanceCorrection
    {
        abort_unless(auth()->user()->employee_id === $employee->id && auth()->user()->hasPermission('view_own_attendance'), 403);

        return DB::connection('tenant')->transaction(function () use ($employee, $input, $correction): AttendanceCorrection {
            $guard = resolve(PayrollPeriodGuard::class);
            $guard->assertOpen($input['date'], $input['clock_out_date'] ?? null);
            Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            if ($correction) {
                $correction = AttendanceCorrection::whereKey($correction->id)->lockForUpdate()->firstOrFail();
                abort_unless($correction->employee_id === $employee->id, 403);
                $this->pending($correction);
                if ($correction->date->toDateString() !== $input['date']) {
                    throw ValidationException::withMessages(['date' => 'The attendance starting date cannot change. Cancel and submit a new request.']);
                }
            }
            if (AttendanceCorrection::where('employee_id', $employee->id)->whereDate('date', $input['date'])->where('status', 'pending')
                ->when($correction, fn ($query) => $query->where('id', '!=', $correction->id))->exists()) {
                throw ValidationException::withMessages(['date' => 'A correction is already pending for this date. Edit that request instead.']);
            }
            $attendance = Attendance::withTrashed()->where('employee_id', $employee->id)->whereDate('date', $input['date'])->first();
            $this->validateInterval($employee, $input, $attendance);
            $attempt = ! empty($input['verification_attempt_id'])
                ? AttendanceVerificationAttempt::where('employee_id', $employee->id)->findOrFail($input['verification_attempt_id']) : null;
            $data = ['employee_id' => $employee->id, 'requested_by' => auth()->id(), 'attendance_id' => $attendance?->id,
                'verification_attempt_id' => $attempt?->id, 'date' => $input['date'],
                'requested_interval' => array_intersect_key($input, array_flip(['clock_in', 'clock_out', 'clock_out_date'])),
                'attendance_snapshot' => $attendance?->getRawOriginal(), 'reason' => trim($input['reason'])];
            if ($correction) {
                $correction->update($data);
            } else {
                $correction = AttendanceCorrection::create([...$data, 'status' => 'pending']);
            }
            $this->staleDrafts($input['date'], $input['clock_out_date'] ?? $input['date']);
            resolve(AuditService::class)->log('attendance.correction_requested', null, ['request_id' => $correction->id, 'employee_id' => $employee->id, 'date' => $input['date']]);

            return $correction;
        });
    }

    public function cancel(AttendanceCorrection $correction): void
    {
        abort_unless(auth()->user()->employee_id === $correction->employee_id, 403);
        DB::connection('tenant')->transaction(function () use ($correction): void {
            resolve(PayrollPeriodGuard::class)->lock();
            $correction = AttendanceCorrection::whereKey($correction->id)->lockForUpdate()->firstOrFail();
            $this->pending($correction);
            $correction->update(['status' => 'cancelled']);
            $this->staleDrafts($correction->date->toDateString(), $correction->requested_interval['clock_out_date'] ?? $correction->date->toDateString());
            resolve(AuditService::class)->log('attendance.correction_cancelled', null, ['request_id' => $correction->id]);
        });
    }

    public function review(AttendanceCorrection $correction, string $decision, ?string $notes, string $reviewToken): void
    {
        abort_unless(auth()->user()->hasPermission('manage_attendance')
            && auth()->user()->employee_id !== $correction->employee_id && auth()->id() !== $correction->requested_by, 403);
        if (! in_array($decision, ['approved', 'rejected'], true) || ($decision === 'rejected' && trim((string) $notes) === '')) {
            throw ValidationException::withMessages(['decision' => 'Choose Approve or Reject and explain any rejection.']);
        }
        DB::connection('tenant')->transaction(function () use ($correction, $decision, $notes, $reviewToken): void {
            resolve(PayrollPeriodGuard::class)->lock();
            $correction = AttendanceCorrection::whereKey($correction->id)->lockForUpdate()->firstOrFail();
            $this->pending($correction);
            if (! hash_equals($this->reviewToken($correction), $reviewToken)) {
                throw new InvalidArgumentException('This request or its calculation changed while you were reviewing it. Reload and review the latest details.');
            }
            if ($decision === 'approved') {
                if (! $correction->employee) {
                    throw new InvalidArgumentException('This employee is archived or unavailable. Reject this request.');
                }
                $date = $correction->date->toDateString();
                $interval = $correction->requested_interval;
                resolve(PayrollPeriodGuard::class)->assertOpen($date, $interval['clock_out_date'] ?? null);
                Employee::whereKey($correction->employee_id)->lockForUpdate()->firstOrFail();
                $attendance = Attendance::withTrashed()->where('employee_id', $correction->employee_id)->whereDate('date', $date)->lockForUpdate()->first();
                if ($attendance?->getRawOriginal() != $correction->attendance_snapshot) {
                    throw new InvalidArgumentException('Attendance changed after submission. Reject this request and ask the employee to resubmit.');
                }
                $this->validateInterval($correction->employee, ['date' => $date, ...$interval], $attendance);
                $data = ['employee_id' => $correction->employee_id, 'date' => $date,
                    'clock_in' => $interval['clock_in'] ?? $attendance?->clock_in,
                    'clock_out' => $interval['clock_out'] ?? $attendance?->clock_out,
                    'clock_out_date' => $interval['clock_out_date'] ?? $attendance?->clock_out_date?->toDateString(),
                    'status' => 'present', 'override_confirmed' => true,
                    'override_reason' => 'Approved attendance correction: '.$correction->reason.($notes ? ' HR: '.$notes : ''),
                    'notes' => $attendance?->notes];
                $service = resolve(AttendanceService::class);
                $preview = $service->reviewManualAttendance($correction->employee, $date, $data, $attendance);
                $data['status'] = $preview['suggested_status'] ?? 'present';
                $saved = $attendance && ! $attendance->trashed() ? $service->updateAttendance($attendance, $data) : $service->logManualAttendance($data);
                // Corrections are explicit HR decisions, never retrospectively labelled GPS verified.
                foreach (['clock_in', 'clock_out'] as $event) {
                    if (empty($interval[$event])) {
                        continue;
                    }
                    AttendancePunch::create([
                        'attendance_id' => $saved->id, 'employee_id' => $saved->employee_id,
                        'event_type' => $event,
                        'occurred_at_utc' => Carbon::parse($saved->{$event.'_at_utc'}, 'UTC'),
                        'local_date' => $event === 'clock_out' ? ($saved->clock_out_date?->toDateString() ?: $date) : $date,
                        'timezone' => $saved->attendance_timezone ?: config('app.timezone'), 'source' => 'manual',
                        'actor_user_id' => auth()->id(), 'ip_address' => request()->ip(),
                        'verification' => ['result' => 'approved_correction', 'request_id' => $correction->id,
                            'reviewed_by' => auth()->id(), 'reviewed_at_utc' => now()->utc()->toISOString()],
                    ]);
                }
            }
            $correction->update(['status' => $decision, 'reviewed_by' => auth()->id(), 'reviewed_at' => now(), 'review_notes' => $notes]);
            $this->staleDrafts($correction->date->toDateString(), $correction->requested_interval['clock_out_date'] ?? $correction->date->toDateString());
            resolve(AuditService::class)->log('attendance.correction_'.$decision, null, ['request_id' => $correction->id, 'employee_id' => $correction->employee_id, 'review_notes' => $notes]);
        });
    }

    public function preview(AttendanceCorrection $correction): array
    {
        if (! $correction->employee) {
            return ['errors' => ['This employee is archived or unavailable. Reject this request.'], 'warnings' => [], 'duration' => []];
        }
        $attendance = Attendance::withTrashed()->where('employee_id', $correction->employee_id)->whereDate('date', $correction->date)->first();
        if ($attendance?->getRawOriginal() != $correction->attendance_snapshot) {
            return ['errors' => ['Attendance changed after submission. A new request is needed.'], 'warnings' => [], 'duration' => []];
        }
        try {
            return resolve(AttendanceService::class)->reviewManualAttendance($correction->employee, $correction->date->toDateString(), [
                'clock_in' => $correction->requested_interval['clock_in'] ?? $attendance?->clock_in,
                'clock_out' => $correction->requested_interval['clock_out'] ?? $attendance?->clock_out,
                'clock_out_date' => $correction->requested_interval['clock_out_date'] ?? $attendance?->clock_out_date?->toDateString(), 'status' => 'present',
            ], $attendance);
        } catch (InvalidArgumentException $exception) {
            return ['errors' => [$exception->getMessage()], 'warnings' => [], 'duration' => []];
        }
    }

    public function reviewToken(AttendanceCorrection $correction, ?array $preview = null): string
    {
        return hash('sha256', json_encode([$correction->id, $correction->requested_interval,
            $correction->reason, $correction->attendance_snapshot, $preview ?? $this->preview($correction)], JSON_THROW_ON_ERROR));
    }

    private function validateInterval(Employee $employee, array $input, ?Attendance $attendance): void
    {
        $date = $input['date'];
        $zone = $attendance?->attendance_timezone ?: resolve(CompanyCalendar::class)->scheduleFor($employee->id, $date)?->timezone
            ?: $employee->branch?->timezone ?: CompanySetting::findOrFail(1)->timezone ?: config('app.timezone');
        if ($date < $employee->joining_date?->toDateString() || ($employee->leaving_date && $date > $employee->leaving_date->toDateString()) || $date > now($zone)->toDateString()) {
            throw ValidationException::withMessages(['date' => 'Choose a past or current date within your employment dates.']);
        }
        $in = $input['clock_in'] ?? $attendance?->clock_in;
        $out = $input['clock_out'] ?? $attendance?->clock_out;
        if (! $in || (! ($input['clock_in'] ?? null) && ! ($input['clock_out'] ?? null))) {
            throw ValidationException::withMessages(['clock_in' => 'Provide a clock-in time, or request a clock-out for an existing clock-in.']);
        }
        $interval = AttendanceInterval::resolve($date, $in, $out, $input['clock_out_date'] ?? $attendance?->clock_out_date?->toDateString(), $zone);
        foreach (['clock_in_at_utc', 'clock_out_at_utc'] as $key) {
            if (! empty($interval[$key]) && Carbon::parse($interval[$key], 'UTC')->greaterThan(now('UTC'))) {
                throw ValidationException::withMessages(['clock_in' => 'Requested punch times cannot be in the future.']);
            }
        }
    }

    private function pending(AttendanceCorrection $correction): void
    {
        if ($correction->status !== 'pending') {
            throw new InvalidArgumentException('This request has already been reviewed or cancelled.');
        }
    }

    private function staleDrafts(string $start, string $end): void
    {
        foreach (Payroll::where('status', 'draft')->get() as $payroll) {
            $period = Carbon::create($payroll->year, $payroll->month, 1)->startOfDay();
            if ($period->toDateString() <= $end && $period->endOfMonth()->toDateString() >= $start) {
                $payroll->update(['input_fingerprint' => null]);
            }
        }
    }
}
