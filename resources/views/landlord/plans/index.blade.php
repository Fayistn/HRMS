@extends('landlord.layouts.app')

@section('title', 'Plans & Country Pricing')

@push('styles')
<style>
    .plan-availability-toggle {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        width: 44px;
        height: 44px;
        margin-top: -8px;
        padding: 0;
        border: 0;
        border-radius: .5rem;
        background: transparent;
    }
    .plan-availability-toggle:focus-visible {
        outline: 3px solid var(--hrms-primary, #4f46e5);
        outline-offset: 2px;
    }
    .plan-availability-toggle .plan-toggle-track {
        display: block;
        width: 36px;
        height: 22px;
        padding: 3px;
        border-radius: 20px;
        background: #64748b;
    }
    .plan-availability-toggle .plan-toggle-track::after {
        content: '';
        display: block;
        width: 16px;
        height: 16px;
        border-radius: 50%;
        background: #fff;
    }
    .plan-availability-toggle[aria-checked="true"] .plan-toggle-track {
        background: var(--hrms-primary, #4f46e5);
    }
    .plan-availability-toggle[aria-checked="true"] .plan-toggle-track::after {
        transform: translateX(14px);
    }
    .plan-feature-list {
        font-size: .8125rem;
        line-height: 1.45;
    }
    .plan-feature-list li + li {
        margin-top: .15rem;
    }
    .plan-card-actions .btn {
        flex: 1 1 140px;
    }
</style>
@endpush

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1">Plans & country pricing</h3>
        <p class="text-muted small mb-0">Manage which plans new companies can choose, with tax-inclusive prices per licensed user.</p>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-3 p-md-4">
        <form method="GET" action="{{ route('landlord.plans.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-sm-8 col-md-5">
                <label for="pricingCountry" class="form-label fw-semibold">Country</label>
                <select id="pricingCountry" name="country" class="form-select" onchange="this.form.submit()">
                    @foreach($countries as $country)
                        <option value="{{ $country->id }}" @selected($selectedCountry?->id === $country->id)>
                            {{ $country->name }} ({{ $country->currency_code }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-sm-4 col-md-auto">
                <button type="submit" class="btn btn-primary w-100">Show prices</button>
            </div>
        </form>
    </div>
</div>

<p class="small text-muted">Plan availability applies to all countries. Country pricing is managed separately.</p>
<div class="alert alert-light border rounded-4 d-flex gap-2 align-items-start mb-4" role="alert">
    <i class="bi bi-shield-check text-primary mt-1"></i>
    <div class="small">
        Disabling a plan stops new subscriptions and switches into that plan. <strong>Existing companies keep their access, agreed prices, licences and renewals.</strong>
        Available plans still need configured country prices and billing readiness before purchase.
    </div>
</div>

<div class="row g-3">
    @foreach($plans as $plan)
    @php($price = $plan->prices->first())
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm rounded-4 {{ $plan->is_active ? '' : 'bg-light' }}" data-plan-id="{{ $plan->id }}">
            <div class="card-body p-3 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <h4 class="h5 fw-bold text-dark mb-1">{{ $plan->name }}</h4>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge text-wrap text-start {{ $plan->is_active ? 'badge-subtle-success' : 'bg-warning-subtle text-warning-emphasis' }}">
                                <i class="bi {{ $plan->is_active ? 'bi-check-circle' : 'bi-pause-circle' }} me-1"></i>{{ $plan->is_active ? 'Active plan' : 'Disabled for new subscriptions' }}
                            </span>
                            <span class="small text-muted">{{ $plan->subscriptions_count }} subscribers</span>
                        </div>
                    </div>
                    @if($plan->is_active)
                        <button type="button" class="plan-availability-toggle" role="switch" aria-checked="true"
                                aria-label="Offer {{ $plan->name }} to new subscribers" title="Disable {{ $plan->name }}"
                                data-bs-toggle="modal" data-bs-target="#disablePlanModal{{ $plan->id }}">
                            <span class="plan-toggle-track" aria-hidden="true"></span>
                        </button>
                    @else
                        <form action="{{ route('landlord.plans.availability.update', $plan) }}" method="POST" class="flex-shrink-0">
                            @csrf @method('PUT')
                            <input type="hidden" name="is_active" value="1">
                            <input type="hidden" name="country" value="{{ $selectedCountry?->id }}">
                            <button type="submit" class="plan-availability-toggle" role="switch" aria-checked="false"
                                    aria-label="Offer {{ $plan->name }} to new subscribers" title="Enable {{ $plan->name }}">
                                <span class="plan-toggle-track" aria-hidden="true"></span>
                            </button>
                        </form>
                    @endif
                </div>

                <div class="bg-light p-2 rounded-3 border mb-3">
                    <span class="text-muted small">{{ $selectedCountry?->name }} price per user</span>
                    @if($price?->per_user_monthly !== null && $price?->per_user_yearly !== null)
                        <div class="h5 fw-bold text-primary my-1">
                            {{ $price->currency }} {{ number_format((float) $price->per_user_monthly, \App\Services\Landlord\BillingMoney::decimals($price->currency)) }}
                            <span class="small text-muted fw-normal">/month</span>
                        </div>
                        <div class="text-muted small">
                            {{ $price->currency }} {{ number_format((float) $price->per_user_yearly, \App\Services\Landlord\BillingMoney::decimals($price->currency)) }} per user/year
                        </div>
                        <div class="small fw-semibold text-success mt-1">
                            <i class="bi bi-hourglass-split me-1"></i>{{ $price->trial_days }}-day trial
                        </div>
                    @else
                        <div class="fw-semibold text-warning mt-1">Not configured</div>
                        <div class="text-muted small">Set monthly and yearly rates.</div>
                    @endif
                </div>

                @php($includedFeatures = array_filter(\App\Support\PlanFeatures::catalog(), fn ($feature, $key) => \App\Support\PlanFeatures::included($plan->features ?? [], $key), ARRAY_FILTER_USE_BOTH))
                <div class="small fw-semibold mb-2">Included features</div>
                <ul class="plan-feature-list list-unstyled mb-3" aria-label="Included features for {{ $plan->name }}">
                    @forelse($includedFeatures as $feature)
                    <li class="d-flex align-items-start gap-2">
                        <i class="bi bi-check2 text-success flex-shrink-0" aria-hidden="true"></i>
                        <span>{{ $feature['label'] }}</span>
                    </li>
                    @empty
                    <li class="text-muted">No modules included.</li>
                    @endforelse
                </ul>

                <div class="plan-card-actions mt-auto pt-2 border-top d-flex flex-wrap gap-2">
                    <a class="btn btn-sm btn-outline-primary rounded-3" href="{{ route('landlord.plans.features', [$plan, 'country' => $selectedCountry?->id]) }}">
                        <i class="bi bi-ui-checks-grid me-1"></i> Manage features
                    </a>
                    <button class="btn btn-sm {{ $plan->is_active ? 'btn-primary' : 'btn-outline-secondary' }} rounded-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#countryPriceModal{{ $plan->id }}">
                        <i class="bi bi-cash-coin me-1"></i> {{ $price?->per_user_monthly !== null ? 'Edit pricing & trial' : 'Set pricing & trial' }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    @if($plan->is_active)
    <div class="modal fade" id="disablePlanModal{{ $plan->id }}" tabindex="-1" aria-labelledby="disablePlanTitle{{ $plan->id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="{{ route('landlord.plans.availability.update', $plan) }}" method="POST" class="modal-content border-0 shadow-lg rounded-4">
                @csrf @method('PUT')
                <input type="hidden" name="is_active" value="0">
                <input type="hidden" name="country" value="{{ $selectedCountry?->id }}">
                <div class="modal-header"><h5 class="modal-title fw-bold" id="disablePlanTitle{{ $plan->id }}">Disable {{ $plan->name }}?</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <p>New companies and companies changing plans will no longer be able to choose {{ $plan->name }}.</p>
                    <div class="alert alert-success"><strong><i class="bi bi-shield-check me-1"></i> Existing subscribers are protected</strong><p class="small mb-0 mt-2">Access, agreed prices, licences and renewals continue unchanged. No company is moved to another plan.</p></div>
                    <p class="small text-muted mb-0">You can enable this plan again at any time. This applies to all countries.</p>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Disable for new subscriptions</button></div>
            </form>
        </div>
    </div>
    @endif

    <div class="modal fade" id="countryPriceModal{{ $plan->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('landlord.plans.country-price.update', [$plan, $selectedCountry]) }}" class="modal-content border-0 shadow-lg rounded-4">
                @csrf
                @method('PUT')
                <input type="hidden" name="country_price_plan_id" value="{{ $plan->id }}">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">{{ $selectedCountry?->name }} · {{ $plan->name }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Currency</label>
                        <input type="text" name="currency" class="form-control text-uppercase @error('currency') is-invalid @enderror" value="{{ (int) old('country_price_plan_id') === $plan->id ? old('currency') : ($price?->currency ?? $selectedCountry?->currency_code) }}" minlength="3" maxlength="3" required>
                        @error('currency')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <label class="form-label fw-semibold">Price per user / month</label>
                            <input type="number" name="per_user_monthly" class="form-control @error('per_user_monthly') is-invalid @enderror" value="{{ (int) old('country_price_plan_id') === $plan->id ? old('per_user_monthly') : $price?->per_user_monthly }}" min="0" max="99999999.99" step="{{ $selectedCountry?->currency_code === 'BHD' ? '0.001' : '0.01' }}" required>
                            @error('per_user_monthly')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label fw-semibold">Price per user / year</label>
                            <input type="number" name="per_user_yearly" class="form-control @error('per_user_yearly') is-invalid @enderror" value="{{ (int) old('country_price_plan_id') === $plan->id ? old('per_user_yearly') : $price?->per_user_yearly }}" min="0" max="99999999.99" step="{{ $selectedCountry?->currency_code === 'BHD' ? '0.001' : '0.01' }}" required>
                            @error('per_user_yearly')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Trial period (days)</label>
                            <input type="number" name="trial_days" class="form-control @error('trial_days') is-invalid @enderror" value="{{ (int) old('country_price_plan_id') === $plan->id ? old('trial_days') : $price?->trial_days }}" min="1" max="365" step="1" required>
                            <div class="form-text">Used when a company on this country and plan is activated for the first time.</div>
                            @error('trial_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save pricing & trial</button>
                </div>
            </form>
        </div>
    </div>
    @endforeach
</div>
@endsection

@push('scripts')
@if($errors->any())
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const modalId = @json(old('country_price_plan_id') ? 'countryPriceModal'.old('country_price_plan_id') : null);
        const modal = modalId ? document.getElementById(modalId) : null;
        if (modal) {
            new bootstrap.Modal(modal).show();
        }
    });
</script>
@endif
@endpush
