<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landlord;

use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\UpdateCountryPlanPriceRequest;
use App\Http\Requests\Landlord\UpdatePlanFeaturesRequest;
use App\Models\Landlord\Country;
use App\Models\Landlord\Plan;
use App\Services\Landlord\PlanAvailabilityService;
use App\Services\Landlord\PlanFeatureService;
use App\Services\Landlord\PlanPricingService;
use App\Support\PlanFeatures;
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

    public function updateAvailability(Request $request, Plan $plan, PlanAvailabilityService $availability): RedirectResponse
    {
        $request->validate([
            'is_active' => ['required', 'boolean'],
            'country' => ['nullable', 'integer', 'exists:landlord.countries,id'],
        ]);
        $active = $request->boolean('is_active');
        $availability->setAvailability($plan, $active);

        return redirect()->route('landlord.plans.index', ['country' => $request->input('country')])
            ->with('success', $active
                ? "{$plan->name} enabled. Country pricing and billing readiness still apply."
                : "{$plan->name} disabled for new subscriptions. Existing companies keep their access, agreed prices, licences and renewals.");
    }

    public function features(Request $request, Plan $plan, PlanFeatureService $features): View
    {
        return view('landlord.plans.features', [
            'plan' => $plan,
            'catalog' => PlanFeatures::catalog(),
            'selected' => PlanFeatures::snapshot($plan->features),
            'featureVersion' => $features->version($plan),
            'country' => $request->integer('country') ?: null,
        ]);
    }

    public function updateFeatures(UpdatePlanFeaturesRequest $request, Plan $plan, PlanFeatureService $features): RedirectResponse
    {
        $data = $request->validated();
        $features->update($plan, $data['features'], $data['feature_version']);

        return redirect()->route('landlord.plans.features', [$plan, 'country' => $data['country'] ?? null])
            ->with('success', "Features saved for {$plan->name}. Existing company agreements remain unchanged.");
    }
}
