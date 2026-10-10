<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use App\Models\Landlord\PlanPrice;
use InvalidArgumentException;

class PerUserPricing
{
    /** @return array{per_user_monthly: string, per_user_yearly: string, price_monthly: string, price_yearly: string} */
    public function snapshot(PlanPrice $price, int $allocatedUsers): array
    {
        if ($allocatedUsers < 1 || $allocatedUsers > 100000) {
            throw new InvalidArgumentException('Allocate between 1 and 100,000 users.');
        }
        if ($price->per_user_monthly === null || $price->per_user_yearly === null) {
            throw new InvalidArgumentException('Set monthly and yearly per-user rates for this country and plan before assigning it.');
        }

        return [
            'per_user_monthly' => $price->per_user_monthly,
            'per_user_yearly' => $price->per_user_yearly,
            'price_monthly' => $this->total($price->per_user_monthly, $allocatedUsers),
            'price_yearly' => $this->total($price->per_user_yearly, $allocatedUsers),
        ];
    }

    public function total(string $rate, int $allocatedUsers): string
    {
        [$whole, $fraction] = array_pad(explode('.', $rate, 2), 2, '');
        $minor = ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
        $total = $minor * $allocatedUsers;
        if ($total > 9999999999) {
            throw new InvalidArgumentException('The calculated price exceeds the supported billing amount. Reduce the rate or allocated users.');
        }

        return sprintf('%d.%02d', intdiv($total, 100), $total % 100);
    }
}
