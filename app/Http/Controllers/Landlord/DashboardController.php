<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landlord;

use App\Http\Controllers\Controller;
use App\Models\Landlord\Plan;
use App\Models\Landlord\Subscription;
use App\Models\Landlord\SubscriptionPaymentSubmission;
use App\Models\Landlord\Tenant;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Display Super Admin Platform Dashboard.
     */
    public function index(): View
    {
        $totalTenants = Tenant::on('landlord')->count();
        $activeTenants = Tenant::on('landlord')
            ->where('status', 'active')
            ->whereHas('subscription', fn ($query) => $query->currentlyValid())
            ->count();
        $pendingTenants = Tenant::on('landlord')->where('status', 'pending')->count();
        $suspendedTenants = Tenant::on('landlord')->where('status', 'suspended')->count();

        $activeSubscriptions = Subscription::on('landlord')
            ->currentlyValid()
            ->whereHas('tenant', fn ($query) => $query->where('status', 'active'))
            ->count();

        $plansCount = Plan::on('landlord')->where('is_active', true)->count();

        // Eager load subscriptions and plans to prevent N+1 queries
        $recentTenants = Tenant::on('landlord')
            ->with(['subscription.plan'])
            ->latest()
            ->take(8)
            ->get();

        return view('landlord.dashboard', [
            'totalTenants' => $totalTenants,
            'activeTenants' => $activeTenants,
            'pendingTenants' => $pendingTenants,
            'suspendedTenants' => $suspendedTenants,
            'activeSubscriptions' => $activeSubscriptions,
            'plansCount' => $plansCount,
            'activeTrials' => Subscription::currentlyValid()->where('status', 'trialing')->whereHas('tenant', fn ($q) => $q->where('status', 'active'))->count(),
            'needsAttention' => Tenant::where('status', 'active')->where(function ($q): void {
                $q->whereDoesntHave('subscription', fn ($q) => $q->currentlyValid())->orWhereHas('subscription', fn ($q) => $q->where('status', 'past_due'));
            })->count(),
            'recentTenants' => $recentTenants,
            'paymentsPending' => SubscriptionPaymentSubmission::where('status', 'pending')->count(),
            'inGrace' => Subscription::whereNotNull('billing_managed_at')->where('expires_at', '<=', now())->where('grace_ends_at', '>', now())->where('cancel_at_period_end', false)->count(),
        ]);
    }
}
