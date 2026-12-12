<?php

declare(strict_types=1);

namespace App\Services\Landlord;

use App\Models\Landlord\BillingEvent;
use App\Models\Landlord\Tenant;
use Illuminate\Support\Str;

final class BillingAudit
{
    public static function record(?Tenant $tenant, string $kind, array $details, ?string $key = null): void
    {
        BillingEvent::firstOrCreate(['event_key' => $key ?? (string) Str::uuid()], [
            'tenant_id' => $tenant?->id, 'kind' => $kind,
            'details' => $details + ['landlord_user_id' => auth('landlord')->id(),
                'tenant_user_id' => $tenant && request()->attributes->get('tenant')?->id === $tenant->id
                    && session('authenticated_tenant_id') === $tenant->id ? auth('web')->id() : null],
        ]);
    }
}
