<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use App\Models\Landlord\BillingCountrySetting;
use App\Models\Landlord\Country;
use App\Models\Landlord\PlanPrice;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BillingSettingsService
{
    public function settings(Country $country): BillingCountrySetting
    {
        return BillingCountrySetting::firstOrNew(['country_id' => $country->id]);
    }

    public function signature(BillingCountrySetting $settings): string
    {
        $tax = $settings->tax_profile === null ? null : Arr::except($settings->tax_profile, ['reviewed_by']);

        return hash('sha256', json_encode([$settings->country_id, $tax, $settings->bank_details, $settings->qr_path, $settings->qr_instructions], JSON_THROW_ON_ERROR));
    }

    public function methods(BillingCountrySetting $settings): array
    {
        return array_filter([
            'bank' => ! empty($settings->bank_details['beneficiary']) && ! empty($settings->bank_details['account']),
            'qr' => ! empty($settings->qr_path) && ! empty($settings->qr_instructions)
                && Storage::disk('local')->exists($settings->qr_path),
        ]);
    }

    public function assertLive(Country $country, BillingCountrySetting $settings, ?string $method = null): void
    {
        if (! in_array($country->code, ['IN', 'BH'], true) || ! $settings->live_enabled
            || ! $settings->prices_confirmed || ! $settings->pilot_verified_at
            || ! isset($settings->tax_profile['rate_basis_points']) || empty($settings->tax_profile['seller_name'])
            || empty($settings->tax_profile['name']) || ! $this->methods($settings)
            || ($method !== null && ! isset($this->methods($settings)[$method]))) {
            throw ValidationException::withMessages(['billing' => 'Real payments are closed. Super Admin must complete prices, tax setup, receiving details and the controlled pilot for this country.']);
        }
    }

    public function save(Country $country, array $data, ?string $qrPath): BillingCountrySetting
    {
        abort_unless(in_array($country->code, ['IN', 'BH'], true), 422);

        return DB::connection('landlord')->transaction(function () use ($country, $data, $qrPath): BillingCountrySetting {
            Country::whereKey($country->id)->lockForUpdate()->firstOrFail();
            $settings = BillingCountrySetting::where('country_id', $country->id)->lockForUpdate()->first()
                ?? new BillingCountrySetting(['country_id' => $country->id]);
            $before = $this->signature($settings);
            $settings->fill([
                'live_enabled' => (bool) ($data['live_enabled'] ?? false),
                'prices_confirmed' => (bool) ($data['prices_confirmed'] ?? false),
                'bank_details' => array_filter(['beneficiary' => $data['beneficiary'] ?? null, 'bank' => $data['bank'] ?? null, 'account' => $data['account'] ?? null, 'routing' => $data['routing'] ?? null]),
                'qr_path' => $qrPath ?? $settings->qr_path,
                'qr_instructions' => $data['qr_instructions'] ?? null,
                'tax_profile' => ($data['tax_rate'] ?? null) !== null && ! empty($data['tax_name']) && ! empty($data['seller_name'])
                    ? ['name' => $data['tax_name'], 'seller_name' => $data['seller_name'], 'registration' => $data['tax_registration'] ?? null,
                        'rate_basis_points' => BillingMoney::minor((string) $data['tax_rate'], 'INR'), 'reviewed_by' => auth('landlord')->id()]
                    : null,
            ]);
            if ($before !== $this->signature($settings)) {
                $settings->pilot_verified_at = null;
            }
            if (! empty($data['pilot_confirmed'])) {
                $settings->pilot_verified_at = now();
            }
            if ($settings->live_enabled) {
                $this->assertLive($country, $settings);
                if (! PlanPrice::where('country_id', $country->id)->where('currency', $country->currency_code)
                    ->where('is_active', true)->where('per_user_monthly', '>', 0)->where('per_user_yearly', '>', 0)
                    ->whereHas('plan', fn ($query) => $query->where(fn ($plans) => $plans->where('is_active', true)
                        ->orWhereHas('subscriptions', fn ($subscriptions) => $subscriptions->whereHas('tenant', fn ($tenants) => $tenants->where('country', $country->name)))))->exists()) {
                    throw ValidationException::withMessages(['prices_confirmed' => 'Configure a country plan price before opening payments.']);
                }
            }
            $settings->save();
            BillingAudit::record(null, 'country_settings', ['country_id' => $country->id, 'live_enabled' => $settings->live_enabled, 'settings_signature' => $this->signature($settings)]);

            return $settings;
        });
    }
}
