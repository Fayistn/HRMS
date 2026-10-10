<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Landlord\Country;
use App\Models\Landlord\PlanPrice;
use App\Models\Landlord\Tenant;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubscriptionStatusController extends Controller
{
    /**
     * Show active plans and country pricing when a workspace has no valid access.
     */
    public function expired(Request $request): View
    {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');
        $tenant->loadMissing('subscription');

        $country = Country::on('landlord')
            ->where('name', $tenant->country)
            ->where('is_active', true)
            ->first();

        $planPrices = PlanPrice::on('landlord')
            ->with('plan')
            ->where('country_id', $country?->id)
            ->where('is_active', true)
            ->whereNotNull('per_user_monthly')
            ->whereNotNull('per_user_yearly')
            ->whereHas('plan', fn ($query) => $query->where('is_active', true))
            ->orderBy('plan_id')
            ->get();

        return view('errors.tenant-expired', [
            'tenant' => $tenant,
            'planPrices' => $planPrices,
        ]);
    }
}
