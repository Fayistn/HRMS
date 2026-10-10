<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use InvalidArgumentException;

/** INR arithmetic in integer paise. Never use binary floats in payroll calculations. */
final class Money
{
    public static function minor(mixed $amount): int
    {
        $value = (string) ($amount ?? '0');
        if (! preg_match('/^\d{1,9}(?:\.\d{1,2})?$/D', $value)) {
            throw new InvalidArgumentException('Amounts must be non-negative, with at most two decimal places and nine whole digits.');
        }
        $parts = explode('.', $value);

        return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
    }

    public static function decimal(int $minor): string
    {
        return ($minor < 0 ? '-' : '').intdiv(abs($minor), 100).'.'.str_pad((string) (abs($minor) % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function divide(int $numerator, int $denominator): int
    {
        if ($denominator <= 0) {
            throw new InvalidArgumentException('A positive calculation divisor is required.');
        }

        return intdiv($numerator, $denominator) + (($numerator % $denominator) * 2 >= $denominator ? 1 : 0);
    }
}
