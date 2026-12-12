<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Attendance;
use Carbon\Carbon;
use InvalidArgumentException;

/** One continuous session, attributed to its starting date. Legacy rows remain same-day. */
final class AttendanceInterval
{
    public static function resolve(string $date, ?string $in, ?string $out, ?string $outDate, string $zone, bool $validate = true): array
    {
        $outDate = $outDate ?: $date;
        foreach ([$date, $outDate] as $day) {
            if (! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $day) || Carbon::parse($day)->toDateString() !== $day) {
                throw new InvalidArgumentException('Enter a valid attendance and clock-out date.');
            }
        }
        foreach ([$in, $out] as $time) {
            if ($time && ! preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?\z/', $time)) {
                throw new InvalidArgumentException('Enter a valid clock time.');
            }
        }
        if ($out && ($outDate < $date || $outDate > Carbon::parse($date)->addDay()->toDateString())) {
            throw new InvalidArgumentException('Clock-out date must be the attendance date or the next day.');
        }
        $start = $in ? self::localInstant($date, $in, $zone) : null;
        $end = $out ? self::localInstant($outDate, $out, $zone) : null;
        if ($validate) {
            self::validate($start, $end);
        }

        return ['clock_out_date' => $out ? $outDate : null, 'attendance_timezone' => $zone,
            'clock_in_at_utc' => $start?->format('Y-m-d H:i:s'), 'clock_out_at_utc' => $end?->format('Y-m-d H:i:s')];
    }

    private static function localInstant(string $date, string $time, string $zone): Carbon
    {
        $instant = Carbon::parse($date.' '.$time, $zone);
        $expected = strlen($time) === 5 ? $time.':00' : $time;
        if ($instant->format('Y-m-d H:i:s') !== $date.' '.$expected) {
            throw new InvalidArgumentException('This local clock time does not exist because of a time-zone change. Check the clock time.');
        }

        return $instant->utc();
    }

    /** Add context only for new-format rows, preserving existing review fingerprints. */
    public static function snapshot(Attendance $record): array
    {
        if (! $record->attendance_timezone && ! $record->clock_out_date && ! $record->clock_in_at_utc && ! $record->clock_out_at_utc) {
            return [];
        }

        return ['clock_out_date' => $record->clock_out_date?->toDateString(), 'attendance_timezone' => $record->attendance_timezone,
            'clock_in_at_utc' => $record->clock_in_at_utc, 'clock_out_at_utc' => $record->clock_out_at_utc];
    }

    public static function bounds(Attendance $record, ?string $fallbackZone = null): array
    {
        $zone = $record->attendance_timezone ?: ($fallbackZone ?: config('app.timezone'));
        $date = $record->date->toDateString();
        $start = $record->clock_in_at_utc
            ? Carbon::parse($record->clock_in_at_utc, 'UTC')
            : ($record->clock_in ? Carbon::parse($date.' '.$record->clock_in, $zone)->utc() : null);
        $end = $record->clock_out_at_utc
            ? Carbon::parse($record->clock_out_at_utc, 'UTC')
            : ($record->clock_out ? Carbon::parse(($record->clock_out_date?->toDateString() ?: $date).' '.$record->clock_out, $zone)->utc() : null);

        return [$start, $end];
    }

    public static function validate(?Carbon $start, ?Carbon $end): void
    {
        if ($start && $end && (! $end->greaterThan($start) || $start->diffInSeconds($end) > 86400)) {
            throw new InvalidArgumentException('Clock-out must follow clock-in, with a continuous session no longer than 24 hours. Check both dates and times.');
        }
    }
}
