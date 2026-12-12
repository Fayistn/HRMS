<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use Carbon\Carbon;
use InvalidArgumentException;

/** Builds a configured hourly rate from explicit inputs, without assuming a monthly-hours policy. */
final class OvertimeRate
{
    public function usesSchedule(array $policy): bool
    {
        return ($policy['enabled'] ?? false) && ($policy['rate_method'] ?? null) === 'percentage'
            && ($policy['rate_basis'] ?? null) === 'calendar_schedule';
    }

    public function scheduleToken(string $date, array $calendar): string
    {
        return hash('sha256', json_encode(['date' => $date, 'schedule_id' => $calendar['schedule_id'],
            'schedule_rules' => $calendar['schedule_rules']], JSON_THROW_ON_ERROR));
    }

    /** Convert monthly basic pay using exact scheduled minutes, never rounded display hours. */
    public function scheduled(mixed $basicSalary, string $date, mixed $percentage, array $calendar): array
    {
        $basicMinor = Money::minor($basicSalary);
        $percentHundredths = Money::minor($percentage);
        $minutes = $calendar['schedule_rules']['standard_day_minutes'] ?? null;
        if (! $calendar['schedule_id'] || ! is_int($minutes) || $minutes <= 0 || $minutes > 1440) {
            throw new InvalidArgumentException('Assign a valid work schedule with positive standard working minutes before calculating percentage OT.');
        }
        if ($basicMinor <= 0 || $percentHundredths <= 0 || $percentHundredths > 100000) {
            throw new InvalidArgumentException('Percentage OT needs a positive basic salary and a percentage greater than zero and at most 1,000%.');
        }
        $days = Carbon::parse($date)->daysInMonth;
        $monthlyMinutes = $days * $minutes;
        $rateMinor = Money::divide($basicMinor * 60 * $percentHundredths, $monthlyMinutes * 10000);
        if ($rateMinor <= 0 || $rateMinor > 99999999999) {
            throw new InvalidArgumentException('The calculated hourly OT rate must be between 0.01 and 999,999,999.99.');
        }

        return ['rate_method' => 'percentage', 'rate_basis' => 'calendar_schedule',
            'percentage' => Money::decimal($percentHundredths), 'basic_monthly_salary' => Money::decimal($basicMinor),
            'calendar_days' => $days, 'standard_day_minutes' => $minutes, 'schedule_id' => $calendar['schedule_id'],
            'base_monthly_hours' => Money::decimal(Money::divide($monthlyMinutes * 100, 60)),
            'basic_hourly_rate' => Money::decimal(Money::divide($basicMinor * 60, $monthlyMinutes)),
            'hourly_rate' => Money::decimal($rateMinor)];
    }

    public function percentage(mixed $basicSalary, mixed $monthlyHours, mixed $percentage): array
    {
        $basicMinor = Money::minor($basicSalary);
        // Hours and percentages use hundredths for exact integer arithmetic; these are not money amounts.
        $hoursHundredths = Money::minor($monthlyHours);
        $percentHundredths = Money::minor($percentage);
        if ($basicMinor <= 0) {
            throw new InvalidArgumentException('Percentage-based OT requires a positive basic salary.');
        }
        if ($hoursHundredths <= 0 || $hoursHundredths > 1000000) {
            throw new InvalidArgumentException('Monthly hours must be greater than zero and at most 10,000.');
        }
        if ($percentHundredths <= 0 || $percentHundredths > 100000) {
            throw new InvalidArgumentException('OT percentage must be greater than zero and at most 1,000%.');
        }

        // Apply the percentage to the unrounded basic hourly rate, then round the configured OT rate once.
        // Input bounds keep every multiplication within a 64-bit integer.
        $rateMinor = Money::divide($basicMinor * $percentHundredths, $hoursHundredths * 100);
        if ($rateMinor <= 0 || $rateMinor > 99999999999) {
            throw new InvalidArgumentException('The calculated hourly OT rate must be between 0.01 and 999,999,999.99.');
        }

        return ['rate_method' => 'percentage', 'percentage' => Money::decimal($percentHundredths),
            'basic_monthly_salary' => Money::decimal($basicMinor), 'base_monthly_hours' => Money::decimal($hoursHundredths),
            'basic_hourly_rate' => Money::decimal(Money::divide($basicMinor * 100, $hoursHundredths)),
            'hourly_rate' => Money::decimal($rateMinor)];
    }
}
