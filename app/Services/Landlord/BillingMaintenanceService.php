<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use App\Models\Landlord\Subscription;
use App\Models\Landlord\SubscriptionChange;
use App\Services\Tenant\LicensedUserUsage;
use Illuminate\Support\Facades\DB;

class BillingMaintenanceService
{
    public function run(): int
    {
        $count = 0;
        foreach (Subscription::with('tenant')->whereNotNull('billing_managed_at')->cursor() as $item) {
            if (! $item->tenant?->database_name) {
                continue;
            }
            resolve(LicensedUserUsage::class)->withLockedTenant($item->tenant, function () use ($item, &$count): void {
                DB::connection('landlord')->transaction(function () use ($item, &$count): void {
                    $subscription = Subscription::whereKey($item->id)->lockForUpdate()->firstOrFail();
                    resolve(SubscriptionBillingService::class)->projectCurrentPeriod($subscription);
                    $subscription->refresh();
                    if ($subscription->cancel_at_period_end && $subscription->grace_ends_at?->lessThanOrEqualTo(now())) {
                        $subscription->update(['status' => 'cancelled', 'cancelled_at' => $subscription->cancelled_at ?? now()]);
                        SubscriptionChange::where('subscription_id', $subscription->id)->where('status', 'pending')->where('kind', 'cancel')->update(['status' => 'applied']);
                    } elseif (in_array($subscription->status, ['active', 'past_due', 'expired'], true)) {
                        $subscription->update(['status' => $subscription->expires_at?->isFuture() ? 'active' : ($subscription->isValid() ? 'past_due' : 'expired')]);
                    }
                    if (! $subscription->cancel_at_period_end && $subscription->expires_at && $subscription->expires_at->lessThanOrEqualTo(now()->addDays(14))) {
                        $key = 'renewal:'.$subscription->id.':'.$subscription->expires_at->getTimestamp().':'.now('UTC')->toDateString();
                        BillingAudit::record($item->tenant, 'renewal_reminder', ['paid_through' => $subscription->expires_at->toISOString(), 'status' => $subscription->status], $key);
                    }
                    $count++;
                });
            });
        }

        return $count;
    }
}
