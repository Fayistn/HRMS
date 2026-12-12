<?php

declare(strict_types=1);

namespace App\Support;

/** Attendance completeness from saved payroll inputs only; no live records or deductions. */
final class PayrollAttendanceSummary
{
    public static function pendingDays(?array $snapshot): ?int
    {
        if (! isset($snapshot['daily_inputs']) || ! is_array($snapshot['daily_inputs'])) {
            return null;
        }
        if ($snapshot['daily_inputs'] === [] && ($snapshot['eligible_calendar_days'] ?? 0) > 0) {
            return null;
        }

        $dates = [];
        foreach ($snapshot['daily_inputs'] as $input) {
            if (! is_array($input) || ! isset($input['date'])
                || ! is_bool($input['is_working_day'] ?? null)
                || ! array_key_exists('attendance', $input) || ! array_key_exists('leave_id', $input)) {
                return null;
            }
            $dates[$input['date']] = self::isPending($input);
        }

        return count(array_filter($dates));
    }

    public static function isPending(array $input): bool
    {
        return ($input['is_working_day'] ?? false) && empty($input['attendance']) && empty($input['leave_id']);
    }
}
