<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Tenant\OvertimeRate;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OvertimeRateTest extends TestCase
{
    public static function calendarMonths(): array
    {
        return [['2026-02-10', 28, '80.36', '120.54'], ['2024-02-10', 29, '77.59', '116.38'],
            ['2026-09-10', 30, '75.00', '112.50'], ['2026-08-10', 31, '72.58', '108.87']];
    }

    #[DataProvider('calendarMonths')]
    public function test_automatic_rate_uses_the_attendance_month(string $date, int $days, string $basic, string $ot): void
    {
        $rate = (new OvertimeRate)->scheduled('18000', $date, '150', ['schedule_id' => 1, 'schedule_rules' => ['standard_day_minutes' => 480]]);
        $this->assertSame($days, $rate['calendar_days']);
        $this->assertSame($basic, $rate['basic_hourly_rate']);
        $this->assertSame($ot, $rate['hourly_rate']);
    }

    public function test_exact_scheduled_minutes_and_unrounded_hourly_pay_are_used(): void
    {
        $rate = (new OvertimeRate)->scheduled('1', '2026-08-10', '150', ['schedule_id' => 1, 'schedule_rules' => ['standard_day_minutes' => 7]]);
        $this->assertSame('0.28', $rate['basic_hourly_rate']);
        $this->assertSame('0.41', $rate['hourly_rate']);
    }

    public function test_automatic_rate_requires_a_real_schedule(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new OvertimeRate)->scheduled('18000', '2026-08-10', '150', ['schedule_id' => null, 'schedule_rules' => null]);
    }

    public function test_percentage_uses_basic_salary_and_explicit_monthly_hours(): void
    {
        $rate = (new OvertimeRate)->percentage('18000.00', '240', '150');
        $this->assertSame('75.00', $rate['basic_hourly_rate']);
        $this->assertSame('112.50', $rate['hourly_rate']);
        $this->assertSame('150.00', $rate['percentage']);
        $this->assertSame('240.00', $rate['base_monthly_hours']);
    }

    public function test_the_displayed_basic_hourly_rate_is_not_used_as_a_rounded_intermediate(): void
    {
        $rate = (new OvertimeRate)->percentage('1.00', '6', '150');
        $this->assertSame('0.17', $rate['basic_hourly_rate']);
        $this->assertSame('0.25', $rate['hourly_rate']);
    }

    public function test_decimal_percentage_and_hours_remain_exact(): void
    {
        $this->assertSame('155.77', (new OvertimeRate)->percentage('18000', '173.33', '150')['hourly_rate']);
        $this->assertSame('108.61', (new OvertimeRate)->percentage('18000', '208', '125.50')['hourly_rate']);
    }

    public static function invalidInputs(): array
    {
        return [['0', '240', '150'], ['18000', '0', '150'], ['18000', '10000.01', '150'],
            ['18000', '240', '0'], ['18000', '240', '1000.01'], ['18000', '240', '-1'],
            ['18000', '240', '150.001'], ['0.01', '10000', '1'], ['999999999.99', '0.01', '1000']];
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_or_unrepresentable_rates_are_rejected(string $basic, string $hours, string $percent): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new OvertimeRate)->percentage($basic, $hours, $percent);
    }
}
