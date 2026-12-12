<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use App\Models\Landlord\Country;
use App\Models\Landlord\Invoice;
use App\Models\Landlord\PlanPrice;
use App\Models\Landlord\Subscription;
use App\Models\Landlord\SubscriptionChange;
use App\Models\Landlord\SubscriptionPayment;
use App\Models\Landlord\SubscriptionPaymentSubmission;
use App\Models\Landlord\SubscriptionPeriod;
use App\Models\Landlord\Tenant;
use App\Services\Tenant\LicensedUserUsage;
use App\Support\PlanFeatures;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SubscriptionBillingService
{
    public function country(Tenant $tenant): Country
    {
        return Country::where('name', $tenant->country)->whereIn('code', ['IN', 'BH'])->firstOrFail();
    }

    public function context(Subscription $subscription): string
    {
        return hash('sha256', json_encode([
            $subscription->only(['id', 'plan_price_id', 'allocated_users', 'billing_currency', 'per_user_monthly', 'per_user_yearly', 'expires_at', 'billing_cycle', 'cancel_at_period_end']),
            SubscriptionPeriod::where('subscription_id', $subscription->id)->orderBy('id')->get()->map->only(['id', 'quantity', 'starts_at', 'ends_at', 'agreement'])->all(),
            SubscriptionChange::where('subscription_id', $subscription->id)->where('status', 'pending')->orderBy('id')->get()->map->only(['id', 'kind', 'quantity', 'plan_price_id', 'effective_at'])->all(),
        ], JSON_THROW_ON_ERROR));
    }

    public function prepare(Tenant $tenant, array $data, int $actorId): Invoice
    {
        return resolve(LicensedUserUsage::class)->withLockedTenant($tenant, fn () => DB::connection('landlord')->transaction(function () use ($tenant, $data, $actorId): Invoice {
            $subscription = $tenant->subscription()->lockForUpdate()->firstOrFail();
            $existing = Invoice::where('request_key', $data['request_key'])->first();
            if ($existing) {
                abort_unless($existing->tenant_id === $tenant->id && ($existing->billing_snapshot['actor_id'] ?? null) === $actorId, 403);

                return $existing;
            }
            $snapshot = $this->quote($tenant, $subscription, $data);
            $invoice = Invoice::create([
                'tenant_id' => $tenant->id, 'subscription_id' => $subscription->id,
                'invoice_number' => ($snapshot['is_test'] ? 'TEST-' : 'BILL-').Str::upper(Str::random(16)),
                'amount' => $snapshot['amount'], 'currency' => $snapshot['currency'], 'status' => 'unpaid',
                'is_test' => $snapshot['is_test'], 'billing_state' => 'awaiting_payment', 'request_key' => $data['request_key'],
                'billing_snapshot' => $snapshot + ['actor_id' => $actorId, 'context' => $this->context($subscription),
                    'company_name' => $tenant->company_name, 'prepared_at' => now('UTC')->toISOString()],
            ]);
            BillingAudit::record($tenant, 'payment_request_created', ['invoice_id' => $invoice->id, 'is_test' => $invoice->is_test]);

            return $invoice;
        }));
    }

    private function quote(Tenant $tenant, Subscription $subscription, array $data): array
    {
        $country = $this->country($tenant);
        $settingsService = resolve(BillingSettingsService::class);
        $settings = $settingsService->settings($country);
        $test = (bool) ($data['is_test'] ?? false);
        if (! $test) {
            $settingsService->assertLive($country, $settings);
        }
        $kind = $data['purpose'];
        $cycle = $data['billing_cycle'];
        $quantity = (int) $data['quantity'];
        if ($kind === 'renew' && SubscriptionChange::where('subscription_id', $subscription->id)->where('kind', 'cancel')->where('status', 'pending')->exists()) {
            throw new InvalidArgumentException('Cancel the scheduled cancellation before preparing a renewal.');
        }
        if (! in_array($kind, ['renew', 'add'], true) || ! in_array($cycle, ['monthly', 'yearly'], true) || $quantity < 1 || $quantity > 100000) {
            throw new InvalidArgumentException('Choose a billing period and between 1 and 100,000 licences.');
        }
        $price = PlanPrice::with('plan')->where('country_id', $country->id)->where('is_active', true)
            ->findOrFail($data['plan_price_id']);
        $currentPlan = resolve(PlanAvailabilityService::class)->assertSelectable($price->plan_id, $subscription);
        if ($price->currency !== $country->currency_code) {
            throw new InvalidArgumentException('The plan currency must match the billing country.');
        }
        $currency = $price->currency;
        $change = SubscriptionChange::where('subscription_id', $subscription->id)->where('status', 'pending')->whereIn('kind', ['reduce', 'plan'])->first();
        if ($kind === 'renew' && $change && (($change->quantity !== null && $quantity !== $change->quantity) || ($change->plan_price_id && $price->id !== $change->plan_price_id))) {
            throw new InvalidArgumentException('Use the scheduled licence/plan change for renewal, or cancel that change first.');
        }
        $monthly = $price->per_user_monthly;
        $yearly = $price->per_user_yearly;
        if ($price->id === $subscription->plan_price_id && $subscription->per_user_monthly !== null && $subscription->per_user_yearly !== null) {
            $monthly = $subscription->per_user_monthly;
            $yearly = $subscription->per_user_yearly;
        }
        $rate = $cycle === 'monthly' ? $monthly : $yearly;
        if ($rate === null && ! $test) {
            throw new InvalidArgumentException('The selected price has not been configured.');
        }
        if ($test && isset($data['test_rate']) && $data['test_rate'] !== '') {
            $rate = (string) $data['test_rate'];
            $monthly = $cycle === 'monthly' ? $rate : ($monthly ?? $rate);
            $yearly = $cycle === 'yearly' ? $rate : ($yearly ?? $rate);
        }
        if ($rate === null || $monthly === null || $yearly === null) {
            throw new InvalidArgumentException('Enter an explicitly fictional test price, or configure both plan rates.');
        }
        $unit = BillingMoney::minor($rate, $currency);
        if ($unit <= 0 || $unit * $quantity > BillingMoney::maximumMinor($currency)) {
            throw new InvalidArgumentException('The selected amount must be positive and within the billing limit.');
        }
        $now = now('UTC');
        $start = $subscription->expires_at?->copy()->utc();
        $insideGrace = ($subscription->grace_ends_at?->isFuture() ?? false);
        if (! $start || (! $start->isFuture() && ! $insideGrace) || $subscription->status === 'trialing') {
            $start = $now->copy();
        }
        $lastPeriod = SubscriptionPeriod::where('subscription_id', $subscription->id)->orderByDesc('ends_at')->first();
        $resetAnchor = $start->isSameSecond($now) || $lastPeriod?->agreement['billing_cycle'] !== $cycle;
        $anchorDay = $resetAnchor ? $start->day : ($lastPeriod?->agreement['anchor_day'] ?? $start->day);
        $anchorMonth = $resetAnchor ? $start->month : ($lastPeriod?->agreement['anchor_month'] ?? $start->month);
        $end = $this->periodEnd($start, $cycle, $anchorDay, $anchorMonth);
        $contributions = [];
        $amount = $unit * $quantity;
        $nextRenewal = $amount;
        $nextQuantity = $quantity;
        if ($kind === 'add') {
            if (! $subscription->billing_managed_at || ! $subscription->isValid() || $subscription->cancel_at_period_end
                || $price->id !== $subscription->plan_price_id || $cycle !== $subscription->billing_cycle) {
                throw new InvalidArgumentException('Additional licences require an active managed subscription with the same plan and billing period. Renew/migrate the agreement first.');
            }
            $periods = SubscriptionPeriod::where('subscription_id', $subscription->id)->where('ends_at', '>', $now)->orderBy('starts_at')->get();
            if ($periods->isEmpty() || $periods->first()->starts_at->isFuture()) {
                throw new InvalidArgumentException('Add licences after the first paid billing period starts. Existing access remains unchanged until that date.');
            }
            $sum = BigRational::of(0);
            foreach ($periods as $period) {
                $agreement = $period->agreement;
                $seconds = $period->ends_at->getTimestamp() - max($now->getTimestamp(), $period->starts_at->getTimestamp());
                $duration = $period->ends_at->getTimestamp() - $period->starts_at->getTimestamp();
                $piece = BigRational::of($agreement['unit_minor'])->multipliedBy($quantity)->multipliedBy($seconds)->dividedBy($duration);
                $sum = $sum->plus($piece);
                $contributions[] = ['period_id' => $period->id, 'quantity_before' => $period->quantity, 'extra_quantity' => $quantity,
                    'unit_minor' => $agreement['unit_minor'], 'remaining_seconds' => $seconds, 'period_seconds' => $duration,
                    'starts_at' => $period->starts_at->toISOString(), 'ends_at' => $period->ends_at->toISOString()];
            }
            $amount = $sum->toScale(0, RoundingMode::HalfUp)->toInt();
            $start = $now->copy();
            $end = $periods->last()->ends_at->copy();
            $nextQuantity = $periods->last()->quantity + $quantity;
            $nextRenewal = $periods->last()->agreement['unit_minor'] * $nextQuantity;
            $quantity += $subscription->allocated_users;
        }
        if ($quantity < resolve(LicensedUserUsage::class)->current() || $quantity > 100000 || $amount <= 0 || $amount > BillingMoney::maximumMinor($currency)) {
            throw new InvalidArgumentException('The requested quantity must cover current usage and the amount must be within billing limits.');
        }
        resolve(PerUserPricing::class)->total($monthly, $quantity, $currency);
        resolve(PerUserPricing::class)->total($yearly, $quantity, $currency);
        $tax = $settings->tax_profile;
        $net = $tax ? BillingMoney::divide($amount * 10000, 10000 + $tax['rate_basis_points']) : null;

        return [
            'purpose' => $kind, 'is_test' => $test, 'currency' => $currency, 'billing_cycle' => $cycle,
            'plan_price_id' => $price->id, 'plan_id' => $price->plan_id, 'plan_name' => $price->plan->name,
            'quantity' => $quantity, 'unit_minor' => $unit, 'monthly_rate' => $monthly, 'yearly_rate' => $yearly,
            'amount' => BillingMoney::decimal($amount, $currency), 'net_amount' => $net === null ? null : BillingMoney::decimal($net, $currency),
            'tax_amount' => $net === null ? null : BillingMoney::decimal($amount - $net, $currency), 'tax_profile' => $tax,
            'starts_at' => $start->toISOString(), 'ends_at' => $end->toISOString(), 'contributions' => $contributions,
            'anchor_day' => $anchorDay, 'anchor_month' => $anchorMonth,
            'next_renewal_amount' => BillingMoney::decimal($nextRenewal, $currency), 'next_renewal_quantity' => $nextQuantity,
            'line_items' => [['description' => $kind === 'add' ? 'Additional user licences — remaining paid time' : 'Subscription user licences',
                'quantity' => $kind === 'add' ? $contributions[0]['extra_quantity'] : $quantity,
                'unit_minor' => $unit, 'amount' => BillingMoney::decimal($amount, $currency)]],
            'settings_signature' => $settingsService->signature($settings),
            'receiving_snapshot' => $test ? ['test' => true] : ['bank' => $settings->bank_details, 'qr_path' => $settings->qr_path, 'qr_instructions' => $settings->qr_instructions],
            'methods' => $test ? ['bank' => true, 'qr' => true] : $settingsService->methods($settings),
            'feature_snapshot' => $price->plan_id !== $subscription->plan_id ? PlanFeatures::snapshot($currentPlan->features) : ($subscription->feature_snapshot ?? ['legacy_access' => true]),
        ];
    }

    public function submit(Invoice $invoice, array $data, int $actorId, ?string $receipt): SubscriptionPaymentSubmission
    {
        return DB::connection('landlord')->transaction(function () use ($invoice, $data, $actorId, $receipt): SubscriptionPaymentSubmission {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->billing_state !== 'awaiting_payment' || SubscriptionPaymentSubmission::where('invoice_id', $invoice->id)->where('status', 'pending')->exists()) {
                throw new InvalidArgumentException('This request is already paid, closed or awaiting verification.');
            }
            $snapshot = $invoice->billing_snapshot;
            resolve(PlanAvailabilityService::class)->assertSelectable(
                (int) $snapshot['plan_id'],
                Subscription::findOrFail($invoice->subscription_id)
            );
            $this->assertProrationOpen($snapshot);
            if (! isset($snapshot['methods'][$data['method']])) {
                throw new InvalidArgumentException('Choose an available payment method.');
            }
            if (! $invoice->is_test) {
                $country = $this->country(Tenant::findOrFail($invoice->tenant_id));
                $settings = resolve(BillingSettingsService::class)->settings($country);
                resolve(BillingSettingsService::class)->assertLive($country, $settings, $data['method']);
                if (! hash_equals($snapshot['settings_signature'], resolve(BillingSettingsService::class)->signature($settings))) {
                    throw new InvalidArgumentException('Payment instructions changed. Prepare a new payment request.');
                }
            }
            BillingMoney::minor($data['amount'], $data['currency']);
            $reference = trim($data['reference']);
            if ($reference === '') {
                throw new InvalidArgumentException('Enter a transaction reference.');
            }
            // A reference cannot be reused by changing the selected method or receiving instructions.
            $hash = hash('sha256', json_encode([$invoice->is_test, $invoice->currency, mb_strtolower($reference)], JSON_THROW_ON_ERROR));
            if (SubscriptionPayment::where('reference_hash', $hash)->exists()) {
                throw new InvalidArgumentException('This payment reference has already settled another request.');
            }
            $submission = SubscriptionPaymentSubmission::create([
                'invoice_id' => $invoice->id, 'tenant_id' => $invoice->tenant_id, 'submitted_by_user_id' => $actorId,
                'method' => $data['method'], 'reference' => $reference, 'reference_hash' => $hash,
                'amount' => $data['amount'], 'currency' => $data['currency'], 'payment_date' => $data['payment_date'], 'receipt_path' => $receipt,
            ]);
            BillingAudit::record(Tenant::findOrFail($invoice->tenant_id), 'payment_submitted', ['submission_id' => $submission->id]);

            return $submission;
        });
    }

    public function review(SubscriptionPaymentSubmission $submission, bool $approve, ?string $notes, int $reviewerId): void
    {
        $tenant = Tenant::findOrFail($submission->tenant_id);
        resolve(LicensedUserUsage::class)->withLockedTenant($tenant, fn () => DB::connection('landlord')->transaction(function () use ($tenant, $submission, $approve, $notes, $reviewerId): void {
            $subscription = $tenant->subscription()->lockForUpdate()->firstOrFail();
            $invoice = Invoice::whereKey($submission->invoice_id)->lockForUpdate()->firstOrFail();
            $submission = SubscriptionPaymentSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();
            if ($submission->status === 'approved' && $approve) {
                return;
            }
            if ($submission->status !== 'pending') {
                throw new InvalidArgumentException('This payment has already been reviewed.');
            }
            if (! $approve && ! trim((string) $notes)) {
                throw new InvalidArgumentException('Enter a reason for rejecting this payment.');
            }
            if ($approve) {
                $saved = $invoice->billing_snapshot;
                resolve(PlanAvailabilityService::class)->assertSelectable((int) $saved['plan_id'], $subscription);
                $this->assertProrationOpen($saved);
                if ($invoice->billing_state !== 'awaiting_payment' || $submission->currency !== $invoice->currency
                    || BillingMoney::minor($submission->amount, $submission->currency) !== BillingMoney::minor($invoice->amount, $invoice->currency)) {
                    throw new InvalidArgumentException('The payment amount/currency does not match this unpaid request. Resolve it before approval.');
                }
                if (! hash_equals($saved['context'], $this->context($subscription))) {
                    throw new InvalidArgumentException('Subscription or scheduled changes changed. Prepare a corrected request and reconcile the received payment before approval.');
                }
                if (! $invoice->is_test) {
                    $country = $this->country($tenant);
                    $settings = resolve(BillingSettingsService::class)->settings($country);
                    resolve(BillingSettingsService::class)->assertLive($country, $settings, $submission->method);
                    if (! hash_equals($saved['settings_signature'], resolve(BillingSettingsService::class)->signature($settings))) {
                        throw new InvalidArgumentException('Receiving or tax settings changed. Review a corrected payment request.');
                    }
                    if ($saved['quantity'] < resolve(LicensedUserUsage::class)->current()) {
                        throw new InvalidArgumentException('The company now uses more licences than this purchase covers.');
                    }
                }
                if (SubscriptionPayment::where('reference_hash', $submission->reference_hash)->exists()) {
                    throw new InvalidArgumentException('This transaction reference is already verified.');
                }
                try {
                    SubscriptionPayment::create(['invoice_id' => $invoice->id, 'submission_id' => $submission->id, 'reference_hash' => $submission->reference_hash,
                        'amount' => $invoice->amount, 'currency' => $invoice->currency, 'verified_by' => $reviewerId, 'verified_at' => now()]);
                } catch (UniqueConstraintViolationException $exception) {
                    throw new InvalidArgumentException('This transaction reference or invoice has already been verified. Reconcile the receiving account before trying again.', previous: $exception);
                }
                if (! $invoice->is_test) {
                    $this->applyPurchase($subscription, $invoice);
                }
                $invoice->update(['status' => 'paid', 'billing_state' => 'paid', 'payment_method' => $submission->method, 'paid_at' => now(), 'applied_at' => $invoice->is_test ? null : now()]);
            }
            $submission->update(['status' => $approve ? 'approved' : 'rejected', 'review_notes' => $notes, 'reviewed_by' => $reviewerId, 'reviewed_at' => now()]);
            BillingAudit::record($tenant, $approve ? 'payment_verified' : 'payment_rejected', ['invoice_id' => $invoice->id, 'submission_id' => $submission->id, 'is_test' => $invoice->is_test]);
        }));
    }

    private function applyPurchase(Subscription $subscription, Invoice $invoice): void
    {
        $saved = $invoice->billing_snapshot;
        if ($saved['purpose'] === 'add') {
            $extra = $saved['quantity'] - $subscription->allocated_users;
            foreach ($saved['contributions'] as $contribution) {
                $period = SubscriptionPeriod::whereKey($contribution['period_id'])->lockForUpdate()->firstOrFail();
                $period->update(['quantity' => $period->quantity + $extra]);
            }
        } else {
            [$start, $end] = $this->activationPeriod($subscription, $saved);
            if (! $start->equalTo(Carbon::parse($saved['starts_at']))) {
                $saved['anchor_day'] = $start->day;
                $saved['anchor_month'] = $start->month;
            }
            SubscriptionPeriod::create(['subscription_id' => $subscription->id, 'invoice_id' => $invoice->id,
                'starts_at' => $start, 'ends_at' => $end, 'quantity' => $saved['quantity'], 'agreement' => $saved]);
            $subscription->update(['billing_managed_at' => $subscription->billing_managed_at ?? now(), 'status' => 'active',
                'starts_at' => $subscription->starts_at && $subscription->starts_at->lessThan($start) ? $subscription->starts_at : $start,
                'expires_at' => $end, 'grace_ends_at' => $end->copy()->addDays(7), 'cancel_at_period_end' => false, 'cancelled_at' => null]);
            SubscriptionChange::where('subscription_id', $subscription->id)->where('status', 'pending')->whereIn('kind', ['reduce', 'plan'])
                ->update(['status' => 'funded', 'fulfilled_invoice_id' => $invoice->id]);
        }
        $this->projectCurrentPeriod($subscription->fresh());
    }

    /** Dates shown to the reviewer use the same rule as the approval transaction. */
    public function activationPeriod(Subscription $subscription, array $saved): array
    {
        $start = Carbon::parse($saved['starts_at']);
        $end = Carbon::parse($saved['ends_at']);
        if ($saved['purpose'] === 'renew' && $start->lessThan(now('UTC'))
            && (! $subscription->expires_at || $subscription->cancel_at_period_end || ($subscription->grace_ends_at?->lessThanOrEqualTo(now('UTC')) ?? true))) {
            $start = now('UTC')->startOfSecond();
            $end = $this->periodEnd($start, $saved['billing_cycle'], $start->day, $start->month);
        }

        return [$start, $end];
    }

    private function assertProrationOpen(array $saved): void
    {
        if ($saved['purpose'] === 'add' && Carbon::parse($saved['contributions'][0]['ends_at'])->lessThanOrEqualTo(now('UTC'))) {
            throw new InvalidArgumentException('The quoted proration period has ended. Prepare a new request and reconcile any money already received before approval.');
        }
    }

    public function projectCurrentPeriod(Subscription $subscription): void
    {
        $period = SubscriptionPeriod::where('subscription_id', $subscription->id)->where('starts_at', '<=', now('UTC'))->where('ends_at', '>', now('UTC'))->orderByDesc('starts_at')->first();
        if (! $period) {
            return;
        }
        if ($period->quantity < resolve(LicensedUserUsage::class)->current()) {
            BillingAudit::record(Tenant::findOrFail($subscription->tenant_id), 'capacity_review_required', ['period_id' => $period->id, 'purchased' => $period->quantity], 'capacity:'.$period->id.':'.$period->quantity);

            return;
        }
        $saved = $period->agreement;
        $subscription->update(['plan_id' => $saved['plan_id'], 'plan_price_id' => $saved['plan_price_id'], 'billing_currency' => $saved['currency'],
            'allocated_users' => $period->quantity, 'per_user_monthly' => $saved['monthly_rate'], 'per_user_yearly' => $saved['yearly_rate'],
            'price_monthly' => resolve(PerUserPricing::class)->total($saved['monthly_rate'], $period->quantity, $saved['currency']),
            'price_yearly' => resolve(PerUserPricing::class)->total($saved['yearly_rate'], $period->quantity, $saved['currency']),
            'billing_cycle' => $saved['billing_cycle'], 'current_period_start' => $period->starts_at, 'current_period_end' => $period->ends_at,
            'feature_snapshot' => $saved['feature_snapshot']]);
        SubscriptionChange::where('fulfilled_invoice_id', $period->invoice_id)->where('status', 'funded')->update(['status' => 'applied']);
    }

    private function periodEnd(Carbon $start, string $cycle, int $anchorDay, int $anchorMonth): Carbon
    {
        $end = $cycle === 'monthly' ? $start->copy()->startOfMonth()->addMonth() : $start->copy()->startOfYear()->addYear()->month($anchorMonth);

        return $end->day(min($anchorDay, $end->daysInMonth))->setTime($start->hour, $start->minute, $start->second);
    }

    public function schedule(Tenant $tenant, array $data, int $actorId): void
    {
        resolve(LicensedUserUsage::class)->withLockedTenant($tenant, fn () => DB::connection('landlord')->transaction(function () use ($tenant, $data, $actorId): void {
            $subscription = $tenant->subscription()->lockForUpdate()->firstOrFail();
            if (! $subscription->billing_managed_at || ! $subscription->expires_at?->isFuture()) {
                throw new InvalidArgumentException('A paid managed subscription is required to schedule this change.');
            }
            if (SubscriptionChange::where('subscription_id', $subscription->id)->where('status', 'pending')->exists()) {
                throw new InvalidArgumentException('Cancel the existing scheduled change before scheduling another.');
            }
            if ($data['kind'] === 'reduce' && ((int) $data['quantity'] >= $subscription->allocated_users || (int) $data['quantity'] < resolve(LicensedUserUsage::class)->current())) {
                throw new InvalidArgumentException('The reduced quantity must be smaller than purchased capacity and cover current usage.');
            }
            if ($data['kind'] === 'plan') {
                $price = PlanPrice::where('country_id', $this->country($tenant)->id)->where('currency', $subscription->billing_currency)->where('is_active', true)
                    ->findOrFail($data['plan_price_id']);
                resolve(PlanAvailabilityService::class)->assertSelectable($price->plan_id);
            }
            SubscriptionChange::create(['subscription_id' => $subscription->id, 'kind' => $data['kind'],
                'quantity' => $data['kind'] === 'reduce' ? $data['quantity'] : null,
                'plan_price_id' => $data['kind'] === 'plan' ? $data['plan_price_id'] : null,
                'requested_by_user_id' => $actorId, 'effective_at' => $subscription->expires_at]);
            if ($data['kind'] === 'cancel') {
                $subscription->update(['cancel_at_period_end' => true]);
            }
            BillingAudit::record($tenant, 'change_scheduled', ['kind' => $data['kind'], 'effective_at' => $subscription->expires_at->toISOString()]);
        }));
    }

    public function cancelChange(Tenant $tenant, SubscriptionChange $change): void
    {
        resolve(LicensedUserUsage::class)->withLockedTenant($tenant, fn () => DB::connection('landlord')->transaction(function () use ($tenant, $change): void {
            $subscription = $tenant->subscription()->lockForUpdate()->firstOrFail();
            $change = SubscriptionChange::whereKey($change->id)->where('subscription_id', $subscription->id)->lockForUpdate()->firstOrFail();
            if ($change->status !== 'pending') {
                throw new InvalidArgumentException('This change is no longer pending.');
            }
            $change->update(['status' => 'cancelled']);
            if ($change->kind === 'cancel') {
                $subscription->update(['cancel_at_period_end' => false]);
            }
            BillingAudit::record($tenant, 'change_cancelled', ['change_id' => $change->id]);
        }));
    }
}
