<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\PayrollAttendanceSummary;
use PHPUnit\Framework\TestCase;

final class PayrollAttendanceSummaryTest extends TestCase
{
    public function test_only_saved_working_days_without_attendance_or_approved_leave_are_pending(): void
    {
        $day = ['date' => '2026-08-10', 'is_working_day' => true, 'attendance' => null, 'leave_id' => null];
        $inputs = [$day];
        foreach ([
            ['is_working_day' => false], // Holiday or scheduled day off.
            ['leave_id' => 1], // Approved paid or unpaid leave.
            ['attendance' => ['status' => 'absent']],
            ['attendance' => ['status' => 'half_day']],
            ['attendance' => ['status' => 'present', 'clock_out' => null]], // Separate incomplete-punch review issue.
        ] as $index => $values) {
            $inputs[] = array_replace($day, ['date' => '2026-08-'.(11 + $index)], $values);
        }
        $this->assertSame(1, PayrollAttendanceSummary::pendingDays(['daily_inputs' => $inputs]));
        $this->assertSame(0, PayrollAttendanceSummary::pendingDays(['daily_inputs' => array_slice($inputs, 1)]));
    }

    public function test_legacy_or_incomplete_snapshots_report_unknown_instead_of_zero(): void
    {
        foreach ([null, [], ['daily_inputs' => null], ['eligible_calendar_days' => 31, 'daily_inputs' => []],
            ['daily_inputs' => [['date' => '2026-08-10', 'attendance' => null, 'leave_id' => null]]],
            ['daily_inputs' => [['date' => '2026-08-10', 'is_working_day' => true]]],
        ] as $snapshot) {
            $this->assertNull(PayrollAttendanceSummary::pendingDays($snapshot));
        }
    }
}
