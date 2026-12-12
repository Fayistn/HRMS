<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Attendance;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\LeaveRequest;
use App\Models\Tenant\Payroll;
use App\Models\Tenant\SalaryRevision;
use App\Models\Tenant\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Recorded minutes are candidates; only a current, explicit HR confirmation creates payable OT. */
final class OvertimeService
{
    public function salaryInput(?SalaryRevision $revision): array
    {
        $input = ['revision_id' => $revision?->id, 'policy' => $revision?->overtime_policy];
        if (resolve(OvertimeRate::class)->usesSchedule($input['policy'] ?? [])) {
            $input['basic_salary'] = $revision->components['basic_salary'] ?? '0';
        }

        return $input;
    }

    public function preview(Attendance $attendance, ?CompanySetting $settings = null, ?array $salary = null, ?array $calendar = null, ?bool $hasLeave = null): array
    {
        $employee = $attendance->employee;
        $date = $attendance->date->toDateString();
        $settings ??= CompanySetting::findOrFail(1);
        $savedReview = $attendance->is_finalized ? $attendance->overtime_review_context : null;
        if ($savedReview) {
            $salary = $savedReview['salary'];
            $calendar = $savedReview['calendar'];
            $hasLeave = $savedReview['has_approved_leave'];
        }
        if ($salary === null) {
            $revision = SalaryRevision::where('employee_id', $employee->id)->whereDate('effective_from', '<=', $date)->latestEffective()->first();
            $salary = $this->salaryInput($revision);
        }
        $policy = $salary['policy'] ?? [];
        $enabled = (bool) ($policy['enabled'] ?? false);
        $rate = $enabled ? Money::decimal(Money::minor($policy['hourly_rate'] ?? '0')) : '0.00';
        $calendar ??= resolve(CompanyCalendar::class)->context($employee->id, $date, $settings);
        $rateError = null;
        if (! $savedReview && resolve(OvertimeRate::class)->usesSchedule($policy)) {
            try {
                $policy = ['enabled' => true] + resolve(OvertimeRate::class)->scheduled($salary['basic_salary'] ?? '0', $date, $policy['percentage'], $calendar);
                $rate = $policy['hourly_rate'];
                $salary['policy'] = $policy;
            } catch (InvalidArgumentException $error) {
                $rateError = $error->getMessage();
            }
        }
        unset($salary['basic_salary']);
        $hasLeave ??= LeaveRequest::where('employee_id', $employee->id)->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->get()
            ->contains(fn ($leave) => $leave->chargeable_dates === null || in_array($date, $leave->chargeable_dates, true));
        $context = ['version' => 1, 'date' => $date, 'employee_id' => $employee->id,
            'joining_date' => $employee->joining_date->toDateString(), 'leaving_date' => $employee->leaving_date?->toDateString(),
            'payroll_enabled' => (bool) $employee->payroll_enabled, 'salary' => $salary, 'calendar' => $calendar,
            'clock_in' => $attendance->clock_in, 'clock_out' => $attendance->clock_out,
            'worked_minutes' => $attendance->worked_minutes, 'break_minutes' => $attendance->break_minutes,
            'status' => $attendance->status, 'has_approved_leave' => $hasLeave];
        $context = $savedReview ?? [...$context, ...AttendanceInterval::snapshot($attendance)];
        $error = null;
        $eligible = 0;
        $complete = $attendance->clock_in && $attendance->clock_out && $attendance->worked_minutes !== null && $attendance->break_minutes !== null;
        if ($enabled && ($date < $context['joining_date'] || ($context['leaving_date'] && $date > $context['leaving_date']) || ! $context['payroll_enabled'])) {
            $error = 'This date is outside the employee’s payroll eligibility.';
        } elseif ($enabled && $rateError !== null) {
            $error = $rateError;
        } elseif ($enabled && Money::minor($rate) <= 0) {
            $error = 'Set a positive OT rate in Salary & Benefits.';
        } elseif (! $complete) {
            if ($attendance->clock_in || $attendance->clock_out || in_array($attendance->status, ['present', 'late', 'half_day'], true)) {
                $error = 'Complete clock-in, clock-out and break details before confirming OT.';
            }
        } else {
            [$in, $out] = AttendanceInterval::bounds($attendance, $calendar['timezone']);
            $elapsed = (int) floor($in->diffInMinutes($out));
            if (! $out->greaterThan($in) || $elapsed > 1440 || $attendance->break_minutes < 0 || $attendance->break_minutes > $elapsed
                || $attendance->worked_minutes !== $elapsed - $attendance->break_minutes) {
                $error = 'Correct inconsistent clock times, break or working minutes in attendance first.';
            } elseif ($hasLeave || ! in_array($attendance->status, ['present', 'late', 'half_day'], true)) {
                $error = 'Correct the attendance status or approved leave conflict before confirming OT.';
            } elseif ($calendar['is_working_day'] && $calendar['overtime_after_minutes'] === null) {
                $error = 'Assign a work schedule with an OT threshold before confirming OT.';
            } else {
                $eligible = $calendar['is_working_day']
                    ? max(0, $attendance->worked_minutes - $calendar['overtime_after_minutes']) : $attendance->worked_minutes;
            }
        }
        $confirmed = $attendance->confirmed_overtime_minutes;
        $valid = $enabled && $error === null && $confirmed !== null && $confirmed >= 0 && $confirmed <= $eligible
            && $attendance->overtime_reviewed_at !== null && $attendance->overtime_reviewed_by !== null
            && $attendance->overtime_review_context == $context;
        $payable = $valid ? $confirmed : 0;

        return ['attendance_id' => $attendance->id, 'employee' => $employee->full_name, 'date' => $date,
            'day_type' => $calendar['day_type'], 'enabled' => $enabled, 'hourly_rate' => $rate,
            'eligible_minutes' => $eligible, 'confirmed_minutes' => $confirmed, 'payable_minutes' => $payable,
            'review_valid' => $valid, 'needs_review' => $enabled && ($error !== null || (($eligible > 0 || $confirmed !== null) && ! $valid)),
            'error' => $error, 'context' => $context,
            'estimated_pay' => Money::decimal(Money::divide(Money::minor($rate) * $eligible, 60)),
            'pay_numerator' => Money::minor($rate) * $payable,
            'reviewed_at' => $attendance->overtime_reviewed_at?->toISOString(), 'reviewed_by' => $attendance->overtime_reviewed_by,
            'reason' => $attendance->overtime_review_reason, 'locked' => (bool) $attendance->is_finalized];
    }

    /** Batch dependencies for attendance/payroll review; no writes or per-row salary/leave queries. */
    public function rows(Collection $attendances): array
    {
        if ($attendances->isEmpty()) {
            return [];
        }
        $attendances = new \Illuminate\Database\Eloquent\Collection($attendances->all());
        $attendances->loadMissing('employee');
        $ids = $attendances->pluck('employee_id')->unique()->all();
        $start = $attendances->min(fn ($row) => $row->date->toDateString());
        $end = $attendances->max(fn ($row) => $row->date->toDateString());
        $revisions = SalaryRevision::whereIn('employee_id', $ids)->whereDate('effective_from', '<=', $end)->effectiveTimeline()->get()->groupBy('employee_id');
        $leaves = LeaveRequest::whereIn('employee_id', $ids)->where('status', 'approved')->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->get()->groupBy('employee_id');
        $settings = CompanySetting::findOrFail(1);
        $calendar = resolve(CompanyCalendar::class);
        $calendar->preload($ids, $start, $end);

        return $attendances->map(function ($record) use ($revisions, $leaves, $settings, $calendar): array {
            $date = $record->date->toDateString();
            $revision = $revisions->get($record->employee_id, collect())->last(fn ($row) => $row->effective_from->toDateString() <= $date);
            $hasLeave = $leaves->get($record->employee_id, collect())->contains(fn ($leave) => $leave->start_date->toDateString() <= $date && $leave->end_date->toDateString() >= $date
                && ($leave->chargeable_dates === null || in_array($date, $leave->chargeable_dates, true)));

            return $this->preview($record, $settings, $this->salaryInput($revision),
                $calendar->context($record->employee_id, $date, $settings), $hasLeave);
        })->filter(fn ($row) => $row['enabled'] && ($row['eligible_minutes'] > 0 || $row['confirmed_minutes'] !== null || $row['error'] !== null))->values()->all();
    }

    /** @return array<int, int> IDs of existing drafts recalculated after confirmation. */
    public function confirm(array $entries, User $reviewer): array
    {
        abort_unless($reviewer->hasAnyPermission(['manage_attendance', 'process_payroll']), 403);

        return DB::connection('tenant')->transaction(function () use ($entries, $reviewer): array {
            resolve(PayrollPeriodGuard::class)->lock();
            $periods = [];
            foreach ($entries as $entry) {
                $record = Attendance::with('employee')->lockForUpdate()->findOrFail($entry['attendance_id']);
                resolve(PayrollPeriodGuard::class)->assertOpen($record->date->toDateString());
                if ($record->is_finalized) {
                    throw new InvalidArgumentException('Finalized attendance cannot be changed.');
                }
                $preview = $this->preview($record);
                if (! $preview['enabled'] || $preview['error'] !== null) {
                    throw ValidationException::withMessages(['overtime' => $preview['error'] ?? 'OT pay is not enabled for this employee and date.']);
                }
                $minutes = filter_var($entry['minutes'], FILTER_VALIDATE_INT);
                $reason = trim((string) ($entry['reason'] ?? ''));
                if ($minutes === false || $minutes < 0 || $minutes > $preview['eligible_minutes']) {
                    throw ValidationException::withMessages(['overtime' => 'Confirmed OT must be a whole number from 0 to '.$preview['eligible_minutes'].' minutes.']);
                }
                if ($minutes < $preview['eligible_minutes'] && $reason === '') {
                    throw ValidationException::withMessages(['overtime' => 'Explain why fewer OT minutes are payable, including when confirming zero.']);
                }
                // Prevent a stale browser form from confirming newly changed attendance or rates.
                $expected = hash('sha256', json_encode($preview['context'], JSON_THROW_ON_ERROR));
                if (! hash_equals($expected, (string) ($entry['context_token'] ?? ''))) {
                    throw ValidationException::withMessages(['overtime' => 'OT inputs changed. Reload the page and review the updated minutes and rate.']);
                }
                $before = $record->only(['confirmed_overtime_minutes', 'overtime_reviewed_by', 'overtime_reviewed_at', 'overtime_review_reason']);
                $record->update(['overtime_minutes' => $preview['eligible_minutes'], 'overtime_context' => $preview['context'],
                    'confirmed_overtime_minutes' => $minutes, 'overtime_review_context' => $preview['context'],
                    'overtime_reviewed_by' => $reviewer->id, 'overtime_reviewed_at' => now(), 'overtime_review_reason' => $reason ?: null]);
                resolve(AuditService::class)->log('attendance.overtime_confirmed', $before,
                    ['attendance_id' => $record->id, 'eligible_minutes' => $preview['eligible_minutes'], 'confirmed_minutes' => $minutes,
                        'hourly_rate' => $preview['hourly_rate'], 'reason' => $reason, 'context' => $preview['context']], $reviewer);
                $periods[$record->date->format('Y-m')] = [$record->date->year, $record->date->month];
            }

            if ($periods === []) {
                return [];
            }
            // Refresh derived results only: never create or restore a payroll batch here.
            $drafts = Payroll::where('status', 'draft')->where(function ($query) use ($periods): void {
                foreach ($periods as [$year, $month]) {
                    $query->orWhere(fn ($period) => $period->where('year', $year)->where('month', $month));
                }
            })->orderBy('year')->orderBy('month')->lockForUpdate()->get();
            $recalculated = [];
            foreach ($drafts as $draft) {
                resolve(PayrollService::class)->generateMonthlyPayroll($draft->month, $draft->year, $reviewer);
                $recalculated[] = $draft->id;
            }

            return $recalculated;
        });
    }

    /** Only attendance writes refresh recorded OT; viewing payroll never changes attendance. */
    public function refreshRecorded(Attendance $attendance): void
    {
        $preview = $this->preview($attendance);
        $attendance->update(['overtime_minutes' => $attendance->clock_in && $attendance->clock_out ? $preview['eligible_minutes'] : null,
            'overtime_context' => $preview['context'], 'confirmed_overtime_minutes' => null, 'overtime_review_context' => null,
            'overtime_reviewed_by' => null, 'overtime_reviewed_at' => null, 'overtime_review_reason' => null]);
    }
}
