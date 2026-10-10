<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landlord;

use App\Http\Controllers\Controller;
use App\Models\Landlord\Tenant;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $filter = (string) $request->input('filter', 'all');
        if (! in_array($filter, ['all', 'trialing', 'expiring', 'needs_attention'], true)) {
            $filter = 'all';
        }

        $defaultSort = $filter === 'expiring' ? 'access_ends_asc' : 'company_asc';
        $sort = (string) $request->input('sort', $defaultSort);
        if (! in_array($sort, ['access_ends_asc', 'access_ends_desc', 'company_asc'], true)) {
            $sort = $defaultSort;
        }

        $query = Tenant::query()
            ->with('subscription.plan')
            ->leftJoin('subscriptions as subscription_sort', 'subscription_sort.tenant_id', '=', 'tenants.id')
            ->select('tenants.*');

        if ($filter === 'trialing') {
            $query->where('tenants.status', 'active')->whereHas('subscription', fn ($q) => $q->currentlyValid()->where('status', 'trialing'));
        } elseif ($filter === 'expiring') {
            $query->where('tenants.status', 'active')->whereHas('subscription', function ($q): void {
                $q->currentlyValid()->where(function ($q): void {
                    $q->where(fn ($q) => $q->where('status', 'trialing')->where('trial_ends_at', '<=', now()->addDays(14)))
                        ->orWhere(fn ($q) => $q->whereIn('status', ['active', 'past_due'])->where('expires_at', '<=', now()->addDays(14)));
                });
            });
        } elseif ($filter === 'needs_attention') {
            $query->where('tenants.status', 'active')->where(function ($q): void {
                $q->whereDoesntHave('subscription', fn ($q) => $q->currentlyValid())
                    ->orWhereHas('subscription', fn ($q) => $q->where('status', 'past_due'));
            });
        }

        if (str_starts_with($sort, 'access_ends_')) {
            $direction = $sort === 'access_ends_desc' ? 'desc' : 'asc';
            $accessEnds = "CASE WHEN subscription_sort.status = 'trialing' THEN subscription_sort.trial_ends_at ELSE subscription_sort.expires_at END";

            $query->orderByRaw("CASE WHEN {$accessEnds} IS NULL THEN 1 ELSE 0 END")
                ->orderByRaw("{$accessEnds} {$direction}")
                ->orderBy('tenants.company_name');
        } else {
            $query->orderBy('tenants.company_name');
        }

        return view('landlord.subscriptions.index', [
            'tenants' => $query->paginate(15)->withQueryString(),
            'filter' => $filter,
            'sort' => $sort,
        ]);
    }
}
