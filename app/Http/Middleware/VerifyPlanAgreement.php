<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\PlanFeatures;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyPlanAgreement
{
    public function handle(Request $request, Closure $next): Response
    {
        $features = $request->attributes->get('tenant')?->subscription?->feature_snapshot;
        // Only an explicitly reviewed plan change introduces feature restrictions.
        if ($features === null || ($features['legacy_access'] ?? false) || $request->routeIs('tenant.payroll.export')) {
            return $next($request);
        }
        foreach (PlanFeatures::forRequest($request) as $feature) {
            abort_unless(PlanFeatures::included($features, $feature), 403, 'This module is not included in the saved subscription agreement. Contact your Company Admin.');
        }

        return $next($request);
    }
}
