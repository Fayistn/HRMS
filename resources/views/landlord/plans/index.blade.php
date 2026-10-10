@extends('landlord.layouts.app')

@section('title', 'Plans & Country Pricing')

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1">Plans & country pricing</h3>
        <p class="text-muted small mb-0">Set the monthly and yearly price for one active employee in each country and plan.</p>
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

<div class="alert alert-light border rounded-4 d-flex gap-2 align-items-start mb-4" role="alert">
    <i class="bi bi-info-circle-fill text-primary mt-1"></i>
    <div class="small">
        A company can select a plan only after its country has monthly and yearly per-user rates. Existing company prices stay unchanged until their allocation or plan is updated.
    </div>
</div>

<div class="row g-4">
    @foreach($plans as $plan)
    @php($price = $plan->prices->first())
    <div class="col-12 col-lg-4">
        <div class="card border-0 shadow-sm rounded-4 h-100">
            <div class="card-body p-4 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <h4 class="fw-bold text-dark mb-1">{{ $plan->name }}</h4>
                        <span class="badge {{ $plan->is_active ? 'badge-subtle-success' : 'badge-subtle-danger' }}">
                            {{ $plan->is_active ? 'Active plan' : 'Inactive plan' }}
                        </span>
                    </div>
                    <span class="badge bg-light text-primary border font-monospace">
                        {{ $plan->subscriptions_count }} subscribers
                    </span>
                </div>

                <p class="text-muted small mb-4">{{ $plan->description }}</p>

                <div class="bg-light p-3 rounded-3 border mb-4 text-center">
                    <span class="text-muted small">{{ $selectedCountry?->name }} price per user</span>
                    @if($price?->per_user_monthly !== null && $price?->per_user_yearly !== null)
                        <div class="display-6 fw-bold text-primary">
                            {{ $price->currency }} {{ number_format((float) $price->per_user_monthly, 2) }}
                            <span class="fs-6 text-muted fw-normal">/user/month</span>
                        </div>
                        <div class="text-muted small mt-1">
                            {{ $price->currency }} {{ number_format((float) $price->per_user_yearly, 2) }} per user/year
                        </div>
                        <div class="small fw-semibold text-success mt-2">
                            <i class="bi bi-hourglass-split me-1"></i>{{ $price->trial_days }}-day trial
                        </div>
                    @else
                        <div class="h4 fw-bold text-warning mt-2 mb-1">Not configured</div>
                        <div class="text-muted small">Set both per-user rates before offering this plan in {{ $selectedCountry?->name }}.</div>
                    @endif
                </div>

                <div class="mb-4 small"><i class="bi bi-people-fill text-primary me-2"></i>The user allocation is chosen separately for each company.</div>

                <div class="mt-auto pt-3 border-top d-grid gap-2">
                    <button class="btn btn-primary rounded-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#countryPriceModal{{ $plan->id }}">
                        <i class="bi bi-cash-coin me-1"></i> {{ $price?->per_user_monthly !== null ? 'Edit pricing & trial' : 'Set pricing & trial' }}
                    </button>
                </div>
            </div>
        </div>
    </div>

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
                            <input type="number" name="per_user_monthly" class="form-control @error('per_user_monthly') is-invalid @enderror" value="{{ (int) old('country_price_plan_id') === $plan->id ? old('per_user_monthly') : $price?->per_user_monthly }}" min="0" max="99999999.99" step="0.01" required>
                            @error('per_user_monthly')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label fw-semibold">Price per user / year</label>
                            <input type="number" name="per_user_yearly" class="form-control @error('per_user_yearly') is-invalid @enderror" value="{{ (int) old('country_price_plan_id') === $plan->id ? old('per_user_yearly') : $price?->per_user_yearly }}" min="0" max="99999999.99" step="0.01" required>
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
