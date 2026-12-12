<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use App\Models\Landlord\Plan;
use App\Support\PlanFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PlanFeatureService
{
    public function version(Plan $plan): string
    {
        $features = $plan->features ?? [];
        ksort($features);

        return hash('sha256', json_encode($features, JSON_THROW_ON_ERROR));
    }

    /** @param array<string, bool|int|string> $features */
    public function update(Plan $plan, array $features, string $version): void
    {
        DB::connection('landlord')->transaction(function () use ($plan, $features, $version): void {
            $locked = Plan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $before = $locked->features ?? [];
            $after = $before;
            foreach (array_keys(PlanFeatures::catalog()) as $key) {
                $value = $features[$key] ?? null;
                if (! in_array($value, [true, false, 0, 1, '0', '1'], true)) {
                    throw ValidationException::withMessages(['features' => 'Choose Included or Excluded for every feature.']);
                }
                $after[$key] = (bool) $value;
            }
            // An identical retry is safe even if its original version is now old.
            if ($before === $after) {
                return;
            }
            if (! hash_equals($this->version($locked), $version)) {
                throw ValidationException::withMessages(['feature_version' => 'This plan was changed by another administrator. Reload this page and review the latest features before saving.']);
            }
            $locked->update(['features' => $after]);
            BillingAudit::record(null, 'plan_features_changed', [
                'plan_id' => $locked->id,
                'plan_name' => $locked->name,
                'previous_features' => $before,
                'features' => $after,
            ]);
        });
    }
}
