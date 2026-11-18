<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landlord;

use App\Enums\LeadSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\ApproveTenantRequest;
use App\Http\Requests\Landlord\ResetTenantAdminPasswordRequest;
use App\Http\Requests\Landlord\StoreTenantRequest;
use App\Http\Requests\Landlord\UpdateSubscriptionRequest;
use App\Http\Requests\Landlord\UpdateTenantRequest;
use App\Http\Requests\Landlord\UpdateTenantStatusRequest;
use App\Models\Landlord\BillingEvent;
use App\Models\Landlord\Country;
use App\Models\Landlord\LandlordUser;
use App\Models\Landlord\PlanPrice;
use App\Models\Landlord\SubscriptionChange;
use App\Models\Landlord\Tenant;
use App\Services\Landlord\CompanyActivityLogger;
use App\Services\Landlord\TenantLifecycleService;
use App\Services\Tenant\LicensedUserUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class TenantController extends Controller
{
    public function __construct(
        private readonly TenantLifecycleService $tenantLifecycleService,
        private readonly CompanyActivityLogger $activityLogger,
        private readonly LicensedUserUsage $licensedUserUsage,
    ) {}

    /**
     * Display a listing of all tenant companies.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', '');
        $query = Tenant::on('landlord')->with(['subscription.plan', 'subscription.planPrice']);

        if ($search !== '') {
            $escapedSearch = addcslashes($search, '%_\\');
            $query->where(function ($query) use ($escapedSearch): void {
                $query->where('company_name', 'like', "%{$escapedSearch}%")
                    ->orWhere('slug', 'like', "%{$escapedSearch}%")
                    ->orWhere('contact_name', 'like', "%{$escapedSearch}%")
                    ->orWhere('contact_designation', 'like', "%{$escapedSearch}%")
                    ->orWhere('contact_email', 'like', "%{$escapedSearch}%")
                    ->orWhere('contact_phone', 'like', "%{$escapedSearch}%")
                    ->orWhere('lead_source', 'like', "%{$escapedSearch}%")
                    ->orWhere('lead_source_details', 'like', "%{$escapedSearch}%")
                    ->orWhere('country', 'like', "%{$escapedSearch}%");
            });
        }

        if (in_array($status, ['pending', 'active', 'suspended', 'terminated'], true)) {
            $query->where('status', $status);
        } else {
            $status = '';
        }

        if ($request->input('access') === 'valid') {
            $query->where('status', 'active')->whereHas('subscription', fn ($q) => $q->currentlyValid());
        }
        $tenants = $query->latest()->paginate(10)->withQueryString();

        return view('landlord.tenants.index', [
            'tenants' => $tenants,
            'search' => $search,
            'status' => $status,
        ]);
    }

    /**
     * Show the form for registering a new client company.
     */
    public function create(): View|RedirectResponse
    {
        $countries = Country::on('landlord')
            ->with(['planPrices' => fn ($query) => $query
                ->with('plan')
                ->where('is_active', true)
                ->whereNotNull('per_user_monthly')
                ->whereNotNull('per_user_yearly')
                ->whereHas('plan', fn ($planQuery) => $planQuery->where('is_active', true))
                ->orderBy('plan_id')])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        if (! $countries->contains(fn (Country $country): bool => $country->planPrices->isNotEmpty())) {
            return redirect()->route('landlord.plans.index')
                ->with('error', 'Configure at least one active country plan price before registering a company.');
        }

        $defaultCountryId = $countries->firstWhere('code', 'IN')?->id
            ?? $countries->first(fn (Country $country): bool => $country->planPrices->isNotEmpty())?->id;
        $countryOptions = $countries->map(fn (Country $country): array => [
            'id' => $country->id,
            'code' => $country->code,
            'name' => $country->name,
            'currency' => $country->currency_code,
            'timezone' => $country->timezone,
            'plans' => $country->planPrices->map(fn (PlanPrice $price): array => [
                'planPriceId' => $price->id,
                'planId' => $price->plan_id,
                'name' => $price->plan?->name,
                'description' => $price->plan?->description,
                'currency' => $price->currency,
                'monthly' => $price->per_user_monthly,
                'yearly' => $price->per_user_yearly,
                'trialDays' => $price->trial_days,
            ])->values(),
        ])->values();

        return view('landlord.tenants.create', [
            'countries' => $countries,
            'countryOptions' => $countryOptions,
            'defaultCountryId' => $defaultCountryId,
            'leadSources' => LeadSource::cases(),
        ]);
    }

    /**
     * Store a newly created tenant in the central database.
     */
    public function store(StoreTenantRequest $request): RedirectResponse
    {
        /** @var LandlordUser $administrator */
        $administrator = Auth::guard('landlord')->user();

        try {
            $tenant = $this->tenantLifecycleService->register($request->validated(), $administrator);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            $tenant = Tenant::on('landlord')->where('slug', $request->string('slug')->toString())->first();

            if ($tenant) {
                return redirect()->route('landlord.tenants.show', $tenant)->with(
                    'error',
                    'The company was saved as pending, but workspace provisioning failed. Correct the server issue and approve it again.'
                );
            }

            return back()->withInput()->with('error', 'The tenant could not be registered. Please retry or review the platform logs.');
        }

        return redirect()->route('landlord.tenants.show', $tenant)
            ->with('success', $tenant->isActive()
                ? "Tenant company [{$tenant->company_name}] registered and provisioned successfully."
                : "Tenant company [{$tenant->company_name}] registered and is awaiting approval.");
    }

    /**
     * Display detailed profile and subscription for a tenant.
     */
    public function show(Tenant $tenant): View
    {
        $this->activityLogger->recordDueEvents($tenant);

        $tenant->load([
            'subscription.plan',
            'subscription.planPrice',
            'invoices' => fn ($query) => $query->latest()->limit(10),
            'approver',
            'activityLogs' => fn ($query) => $query->with('actor')->orderByDesc('occurred_at')->orderByDesc('id')->limit(50),
        ]);

        $country = Country::on('landlord')->where('name', $tenant->country)->first();
        $planPrices = PlanPrice::on('landlord')
            ->with('plan')
            ->where('country_id', $country?->id)
            ->where('is_active', true)
            ->whereNotNull('per_user_monthly')
            ->whereNotNull('per_user_yearly')
            ->selectableFor($tenant->subscription)
            ->get()
            ->sortBy(fn (PlanPrice $price) => $price->plan?->id)
            ->values();

        try {
            $usedUsers = $this->licensedUserUsage->forTenant($tenant);
        } catch (\RuntimeException $exception) {
            report($exception);
            $usedUsers = null;
        }

        $billingChanges = SubscriptionChange::where('subscription_id', $tenant->subscription?->id)->whereIn('status', ['pending', 'funded'])->get();
        $billingEvents = BillingEvent::where('tenant_id', $tenant->id)->latest()->limit(30)->get();

        return view('landlord.tenants.show', compact('tenant', 'planPrices', 'usedUsers', 'billingChanges', 'billingEvents'));
    }

    /**
     * Show the controlled company-profile edit form.
     */
    public function edit(Tenant $tenant): View
    {
        return view('landlord.tenants.edit', [
            'tenant' => $tenant,
            'leadSources' => LeadSource::cases(),
        ]);
    }

    /**
     * Update safe company-profile fields without changing tenant isolation or billing.
     */
    public function update(Tenant $tenant, UpdateTenantRequest $request): RedirectResponse
    {
        /** @var LandlordUser $administrator */
        $administrator = Auth::guard('landlord')->user();

        try {
            $tenant = $this->tenantLifecycleService->updateDetails($tenant, $request->validated(), $administrator);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The company details could not be updated. Please retry or review the platform logs.');
        }

        return redirect()->route('landlord.tenants.show', $tenant)
            ->with('success', "Company details for [{$tenant->company_name}] updated successfully.");
    }

    public function resetAdminPassword(Tenant $tenant, ResetTenantAdminPasswordRequest $request): RedirectResponse
    {
        /** @var LandlordUser $administrator */
        $administrator = Auth::guard('landlord')->user();

        try {
            $this->tenantLifecycleService->resetCompanyAdminPassword(
                $tenant,
                (string) $request->validated('admin_password'),
                $administrator,
            );
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'The Company Admin password could not be reset. Verify that the workspace database and primary administrator account are available.');
        }

        return back()->with('success', "The primary Company Admin password for [{$tenant->company_name}] was reset successfully.");
    }

    /**
     * Approve and provision a pending tenant company.
     */
    public function approve(Tenant $tenant, ApproveTenantRequest $request): RedirectResponse
    {
        /** @var LandlordUser $administrator */
        $administrator = Auth::guard('landlord')->user();

        try {
            $this->tenantLifecycleService->approve(
                $tenant,
                $administrator,
                (string) $request->validated('initial_admin_password'),
                $request->validated('admin_account_type', 'employee') === 'employee'
            );
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Workspace provisioning failed. The tenant remains pending and can be retried safely.');
        }

        return back()->with('success', "Tenant [{$tenant->company_name}] approved and provisioned successfully.");
    }

    /**
     * Toggle tenant status between Active and Suspended.
     */
    public function toggleStatus(Tenant $tenant, UpdateTenantStatusRequest $request): RedirectResponse
    {
        /** @var LandlordUser $administrator */
        $administrator = Auth::guard('landlord')->user();
        $newStatus = (string) $request->validated('status');
        $suspensionReason = $newStatus === 'suspended'
            ? (string) $request->validated('suspension_reason')
            : null;

        try {
            $this->tenantLifecycleService->changeStatus($tenant, $newStatus, $administrator, $suspensionReason);
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Tenant [{$tenant->company_name}] status changed to [{$newStatus}].");
    }

    public function updateSubscription(Tenant $tenant, UpdateSubscriptionRequest $request): RedirectResponse
    {
        /** @var LandlordUser $administrator */
        $administrator = Auth::guard('landlord')->user();

        try {
            $this->tenantLifecycleService->updateSubscription($tenant, $request->validated(), $administrator);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Subscription for [{$tenant->company_name}] updated successfully.");
    }
}
