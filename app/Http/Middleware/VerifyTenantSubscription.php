<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Landlord\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTenantSubscription
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Tenant|null $tenant */
        $tenant = $request->attributes->get('tenant');

        if (! $tenant) {
            return $next($request);
        }

        // Allow access to workspace status pages to prevent infinite redirect loops
        $path = $request->path();
        // Authentication and protected billing remain reachable after expiry. Billing routes
        // retain their normal session, tenant and permission middleware.
        if ($path === 'login' || $path === 'logout' || $path === 'billing' || str_starts_with($path, 'billing/')) {
            return $next($request);
        }
        if ($path === 'workspace/suspended' || $path === 'workspace/expired') {
            return $next($request);
        }

        // 1. Check if the tenant status is suspended or terminated
        if ($tenant->status === 'suspended' || $tenant->status === 'terminated') {
            return redirect()->route('tenant.workspace.suspended');
        }

        // 2. Check if the subscription is invalid or expired
        $subscription = $tenant->subscription;
        if (! $subscription || ! $subscription->isValid()) {
            if ($request->isMethod('GET') && $request->routeIs('tenant.payroll.export')) {
                return $next($request);
            }

            return redirect()->route('tenant.workspace.expired');
        }

        return $next($request);
    }
}
