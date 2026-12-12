<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use App\Models\Landlord\BillingCountrySetting;
use App\Models\Landlord\Country;
use App\Models\Landlord\Plan;
use App\Models\Landlord\PlanPrice;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PlanPricingService
{
    /** @param array<string, mixed> $data */
    public function updateCountryPrice(Plan $plan, Country $country, array $data): PlanPrice
    {
        if (! $country->is_active) {
            throw new InvalidArgumentException('Pricing cannot be configured for an inactive country.');
        }

        return DB::connection('landlord')->transaction(function () use ($plan, $country, $data): PlanPrice {
            Country::whereKey($country->id)->lockForUpdate()->firstOrFail();
            $price = PlanPrice::on('landlord')
                ->withTrashed()
                ->where('plan_id', $plan->id)
                ->where('country_id', $country->id)
                ->lockForUpdate()
                ->first();

            $attributes = [
                'currency' => $data['currency'],
                'per_user_monthly' => $data['per_user_monthly'],
                'per_user_yearly' => $data['per_user_yearly'],
                'trial_days' => $data['trial_days'],
                'is_active' => true,
            ];

            if ($price) {
                if ($price->trashed()) {
                    $price->restore();
                }
                $price->update($attributes);
            } else {
                $price = $plan->prices()->create($attributes + [
                    'country_id' => $country->id,
                    'price_monthly' => 0,
                    'price_yearly' => 0,
                ]);
            }

            BillingCountrySetting::where('country_id', $country->id)->update(['prices_confirmed' => false, 'live_enabled' => false]);
            BillingAudit::record(null, 'country_price_changed', ['country_id' => $country->id, 'plan_price_id' => $price->id,
                'currency' => $price->currency, 'monthly_rate' => $price->per_user_monthly, 'yearly_rate' => $price->per_user_yearly]);

            return $price->fresh(['plan', 'country']);
        });
    }
}
