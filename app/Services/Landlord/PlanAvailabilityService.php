<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use App\Models\Landlord\Invoice;
use App\Models\Landlord\Plan;
use App\Models\Landlord\Subscription;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class PlanAvailabilityService
{
    public function invoiceAvailable(Invoice $invoice): bool
    {
        $plan = Plan::find($invoice->billing_snapshot['plan_id'] ?? null);

        return $plan !== null && $this->canSelect($plan, Subscription::find($invoice->subscription_id));
    }

    public function canSelect(Plan $plan, ?Subscription $subscription = null): bool
    {
        return $plan->is_active || $subscription?->plan_id === $plan->id;
    }

    /** Call within the purchase/assignment transaction to serialize with availability changes. */
    public function assertSelectable(int $planId, ?Subscription $subscription = null): Plan
    {
        $plan = Plan::whereKey($planId)->lockForUpdate()->firstOrFail();

        if (! $this->canSelect($plan, $subscription)) {
            throw new InvalidArgumentException('This plan is disabled for new subscriptions and plan changes. Existing subscribers can continue and renew their saved agreement.');
        }

        return $plan;
    }

    public function setAvailability(Plan $plan, bool $active): void
    {
        DB::connection('landlord')->transaction(function () use ($plan, $active): void {
            $lockedPlan = Plan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if ($lockedPlan->is_active === $active) {
                return;
            }

            $before = $lockedPlan->is_active;
            $lockedPlan->update(['is_active' => $active]);
            BillingAudit::record(null, 'plan_availability_changed', [
                'plan_id' => $lockedPlan->id,
                'plan_name' => $lockedPlan->name,
                'previous_is_active' => $before,
                'is_active' => $active,
            ]);
        });
    }
}
