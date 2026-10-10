<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landlord;

use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\UpdateCountryPlanPriceRequest;
use App\Models\Landlord\Country;
use App\Models\Landlord\Plan;
use App\Services\Landlord\PlanPricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class PlanController extends Controller
{
    public function __construct(
        private readonly PlanPricingService $planPricingService
    ) {}

    /**
     * List all subscription plans.
     */
    public function index(Request $request): View
    {
        $countries = Country::on('landlord')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $selectedCountry = $countries->firstWhere('id', $request->integer('country')) ?? $countries->first();
        $plans = Plan::on('landlord')
            ->with(['prices' => fn ($query) => $query->where('country_id', $selectedCountry?->id)])
            ->withCount('subscriptions')
            ->orderBy('id')
            ->get();

        return view('landlord.plans.index', compact('plans', 'countries', 'selectedCountry'));
    }

    public function updateCountryPrice(UpdateCountryPlanPriceRequest $request, Plan $plan, Country $country): RedirectResponse
    {
        try {
            $this->planPricingService->updateCountryPrice($plan, $country, $request->validated());
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('landlord.plans.index', ['country' => $country->id])
            ->with('success', "{$country->name} pricing updated for [{$plan->name}].");
    }
}
