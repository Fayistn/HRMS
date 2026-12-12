<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\CompanyTime;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CompanyTimeTest extends TestCase
{
    #[DataProvider('validTimes')]
    public function test_input_is_converted_without_changing_the_time(?string $input, string $mode, ?string $period, ?string $expected): void
    {
        $this->assertSame($expected, CompanyTime::canonical($input, $mode, $period));
    }

    public static function validTimes(): array
    {
        return [
            ['12:00', '12', 'AM', '00:00'], ['12:00', '12', 'PM', '12:00'],
            ['1:05', '12', 'AM', '01:05'], ['01:05', '12', 'PM', '13:05'],
            ['08:00', '12', 'PM', '20:00'], ['04:00', '12', 'AM', '04:00'],
            ['11:59', '12', 'PM', '23:59'], [' 09:00 ', '12', 'AM', '09:00'],
            ['', '12', null, null], [null, '24', null, null],
            ['0:00', '24', null, '00:00'], ['09:30', '24', null, '09:30'],
            ['23:59', '24', null, '23:59'],
        ];
    }

    #[DataProvider('invalidTimes')]
    public function test_ambiguous_or_invalid_time_is_rejected(string $input, string $mode, ?string $period): void
    {
        $this->expectException(InvalidArgumentException::class);
        CompanyTime::canonical($input, $mode, $period);
    }

    public static function invalidTimes(): array
    {
        return [['00:15', '12', 'AM'], ['13:00', '12', 'PM'], ['09:60', '12', 'AM'],
            ['09:00', '12', null], ['09:00', '12', 'pm'], ['09:00 PM', '12', 'PM'],
            ['24:00', '24', null], ['-1:00', '24', null], ['9:5', '24', null], ['09:00', 'invalid', null]];
    }

    public function test_display_preserves_midnight_noon_seconds_and_datetime_value(): void
    {
        $this->assertSame('12:00 AM', CompanyTime::format('00:00', false, '12'));
        $this->assertSame('12:00 PM', CompanyTime::format('12:00', false, '12'));
        $this->assertSame('01:30:45 PM', CompanyTime::format('13:30:45', true, '12'));
        $this->assertSame('13:30:45', CompanyTime::format('13:30:45', true, '24'));
        $this->assertSame('—', CompanyTime::format(null, false, '24'));
        $date = CarbonImmutable::parse('2026-10-11 20:00:00', 'Asia/Kolkata');
        $this->assertSame('08:00 PM', CompanyTime::format($date, false, '12'));
        $this->assertSame('2026-10-11 20:00:00', $date->format('Y-m-d H:i:s'));
        $this->assertSame('Asia/Kolkata', $date->timezoneName);
    }
}
