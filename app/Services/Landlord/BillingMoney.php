<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use InvalidArgumentException;

final class BillingMoney
{
    public static function decimals(string $currency): int
    {
        return strtoupper($currency) === 'BHD' ? 3 : 2;
    }

    public static function maximumMinor(string $currency): int
    {
        // DECIMAL(13,3) permits ten digits before the decimal point.
        return (10 ** (10 + self::decimals($currency))) - 1;
    }

    public static function minor(string|int|float $value, string $currency): int
    {
        $places = self::decimals($currency);
        if (! preg_match('/^\d{1,10}(?:\.\d{1,'.$places.'})?$/D', (string) $value)) {
            throw new InvalidArgumentException("Enter a non-negative {$currency} amount with up to {$places} decimal places.");
        }
        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');

        return (int) $whole * (10 ** $places) + (int) str_pad($fraction, $places, '0');
    }

    public static function decimal(int $minor, string $currency): string
    {
        $places = self::decimals($currency);
        $factor = 10 ** $places;

        return ($minor < 0 ? '-' : '').intdiv(abs($minor), $factor).'.'.str_pad((string) (abs($minor) % $factor), $places, '0', STR_PAD_LEFT);
    }

    public static function divide(int $amount, int $divisor): int
    {
        if ($amount < 0 || $divisor <= 0) {
            throw new InvalidArgumentException('Invalid billing calculation.');
        }

        return intdiv($amount, $divisor) + (($amount % $divisor) * 2 >= $divisor ? 1 : 0);
    }

    public static function format(string|int|float|null $value, string $currency): string
    {
        return $currency.' '.($value === null ? 'Not configured' : number_format((float) $value, self::decimals($currency)));
    }
}
