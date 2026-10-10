<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use App\Models\Landlord\LandlordUser;
use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Landlord\TenantActivityLog;
use Carbon\CarbonInterface;

class CompanyActivityLogger
{
    /** @param array<string, mixed> $metadata */
    public function record(
        Tenant $tenant,
        string $eventType,
        string $title,
        ?string $description = null,
        array $metadata = [],
        ?LandlordUser $actor = null,
        ?CarbonInterface $occurredAt = null,
        ?string $eventKey = null,
    ): TenantActivityLog {
        $attributes = [
            'tenant_id' => $tenant->id,
            'actor_landlord_user_id' => $actor?->id,
            'event_type' => $eventType,
            'event_key' => $eventKey,
            'title' => $title,
            'description' => $description,
            'metadata' => $metadata ?: null,
            'occurred_at' => $occurredAt ?? now(),
        ];

        if ($eventKey) {
            return TenantActivityLog::on('landlord')->firstOrCreate(['event_key' => $eventKey], $attributes);
        }

        return TenantActivityLog::on('landlord')->create($attributes);
    }

    public function recordDueEvents(?Tenant $tenant = null): int
    {
        $eventsRecorded = 0;
        $query = Subscription::on('landlord')->with('tenant');

        if ($tenant) {
            $query->where('tenant_id', $tenant->id);
        }

        $expiredTrials = (clone $query)
            ->where('status', 'trialing')
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '<=', now())
            ->get();

        foreach ($expiredTrials as $subscription) {
            $key = $this->datedEventKey('trial_ended', $subscription, $subscription->trial_ends_at);
            $log = $this->record(
                $subscription->tenant,
                'trial_ended',
                'Trial ended',
                'The configured trial access period reached its end date.',
                ['subscription_id' => $subscription->id, 'trial_ended_at' => $subscription->trial_ends_at?->toISOString()],
                occurredAt: $subscription->trial_ends_at,
                eventKey: $key,
            );
            $eventsRecorded += $log->wasRecentlyCreated ? 1 : 0;
        }

        $endedPeriods = (clone $query)
            ->whereIn('status', ['active', 'past_due', 'expired'])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($endedPeriods as $subscription) {
            $key = $this->datedEventKey('subscription_period_ended', $subscription, $subscription->expires_at);
            $log = $this->record(
                $subscription->tenant,
                'subscription_period_ended',
                'Subscription period ended',
                'The recorded subscription access period reached its end date.',
                ['subscription_id' => $subscription->id, 'period_ended_at' => $subscription->expires_at?->toISOString()],
                occurredAt: $subscription->expires_at,
                eventKey: $key,
            );
            $eventsRecorded += $log->wasRecentlyCreated ? 1 : 0;
        }

        return $eventsRecorded;
    }

    private function datedEventKey(string $eventType, Subscription $subscription, ?CarbonInterface $date): string
    {
        return implode(':', [$eventType, $subscription->id, $date?->utc()->format('YmdHis') ?? 'none']);
    }
}
