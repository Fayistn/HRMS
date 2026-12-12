<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Tenant\AttendanceInterval;
use Carbon\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AttendanceIntervalTest extends TestCase
{
    #[DataProvider('validIntervals')]
    public function test_utc_duration_handles_dates_months_and_dst(string $date, string $in, string $out, string $endDate, string $zone, int $minutes): void
    {
        $input = AttendanceInterval::resolve($date, $in, $out, $endDate, $zone);
        $start = Carbon::parse($input['clock_in_at_utc'], 'UTC');
        $end = Carbon::parse($input['clock_out_at_utc'], 'UTC');
        $this->assertSame($minutes, (int) $start->diffInMinutes($end));
        $this->assertSame($endDate, $input['clock_out_date']);
        $this->assertSame($zone, $input['attendance_timezone']);
    }

    public static function validIntervals(): array
    {
        return [
            'night shift' => ['2026-10-11', '20:00', '04:00', '2026-10-12', 'Asia/Kolkata', 480],
            'day shift extended' => ['2026-10-11', '09:00', '01:00', '2026-10-12', 'Asia/Kolkata', 960],
            'month end' => ['2026-08-31', '20:00', '04:00', '2026-09-01', 'Asia/Dubai', 480],
            'leap day' => ['2028-02-29', '20:00', '04:00', '2028-03-01', 'Asia/Kuala_Lumpur', 480],
            'year end' => ['2026-12-31', '20:00', '04:00', '2027-01-01', 'UTC', 480],
            'spring DST' => ['2026-03-07', '20:00', '04:00', '2026-03-08', 'America/New_York', 420],
            'fall DST' => ['2026-10-31', '20:00', '04:00', '2026-11-01', 'America/New_York', 540],
            'same day unchanged' => ['2026-10-11', '09:00', '18:00', '2026-10-11', 'Asia/Kolkata', 540],
        ];
    }

    #[DataProvider('invalidIntervals')]
    public function test_bad_dates_times_and_long_sessions_are_rejected(string $in, string $out, ?string $endDate): void
    {
        $this->expectException(InvalidArgumentException::class);
        AttendanceInterval::resolve('2026-10-11', $in, $out, $endDate, 'Asia/Kolkata');
    }

    public static function invalidIntervals(): array
    {
        return [
            ['20:00', '04:00', null], ['20:00', '20:00', '2026-10-11'],
            ['09:00', '10:00', '2026-10-12'], ['09:00', '18:00', '2026-10-10'],
            ['09:00', '18:00', '2026-10-13'], ['25:00', '18:00', '2026-10-11'],
            ['09:00', '18:60', '2026-10-11'], ['9:00', '18:00', '2026-10-11'],
        ];
    }
}
