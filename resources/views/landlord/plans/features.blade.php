@extends('landlord.layouts.app')
@section('title', 'Manage Plan Features')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1">{{ $plan->name }} — Features</h3>
        <p class="text-muted mb-0">Choose the modules included in this plan. These choices apply across all countries.</p>
    </div>
    <a href="{{ route('landlord.plans.index', ['country' => $country]) }}" class="btn btn-light border"><i class="bi bi-arrow-left me-1"></i> Back to plans</a>
</div>
<div class="alert alert-light border rounded-4 d-flex gap-3" role="note">
    <i class="bi bi-shield-check text-success fs-4" aria-hidden="true"></i>
    <div><strong>Existing subscribers keep their agreed features.</strong>
        <p class="small mb-0 mt-1">Changes apply to new company agreements and new payment requests for a different plan. Renewals, saved payment requests and already-paid periods keep their saved features. User roles still control who can use an included module.</p>
    </div>
</div>
@if(!$plan->is_active)<div class="alert alert-warning">This plan is disabled for new subscriptions. You can edit its features; saving will not enable it.</div>@endif
<form method="POST" action="{{ route('landlord.plans.features.update', $plan) }}">
    @csrf @method('PUT')
    <input type="hidden" name="country" value="{{ $country }}">
    <input type="hidden" name="feature_version" value="{{ old('feature_version', $featureVersion) }}">
    @error('feature_version')<div class="alert alert-warning">{{ $message }} <a href="{{ route('landlord.plans.features', [$plan, 'country' => $country]) }}">Reload latest features</a></div>@enderror
    @error('features')<div class="alert alert-danger">{{ $message }}</div>@enderror
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-header bg-white p-4 rounded-top-4"><h5 class="mb-1">Included modules</h5><p class="text-muted small mb-0">Check a module to include it; leave it unchecked to exclude it.</p></div>
        <div class="list-group list-group-flush">
            @foreach($catalog as $key => $feature)
            <div class="list-group-item px-4 py-3">
                <div class="d-flex gap-3 align-items-start">
                    <i class="bi {{ $feature['icon'] }} text-primary fs-5 mt-1" aria-hidden="true"></i>
                    <div class="flex-grow-1">
                        <label for="feature-{{ $key }}" class="fw-semibold d-block mb-1">{{ $feature['label'] }}</label>
                        <p class="text-muted small mb-0" id="feature-help-{{ $key }}">{{ $feature['description'] }}</p>
                    </div>
                    <input type="hidden" name="features[{{ $key }}]" value="0">
                    <input id="feature-{{ $key }}" type="checkbox" class="form-check-input flex-shrink-0 mt-1" style="width:1.25rem;height:1.25rem" name="features[{{ $key }}]" value="1" @checked((bool) old('features.'.$key, $selected[$key])) aria-describedby="feature-help-{{ $key }}">
                </div>
                @error('features.'.$key)<div class="text-danger small mt-2">{{ $message }}</div>@enderror
            </div>
            @endforeach
        </div>
        <div class="card-footer bg-light p-4 rounded-bottom-4 small text-muted">Company setup, branches, billing, administration accounts and account security remain available with their normal permissions. Other saved plan options are preserved. Disabling a module does not delete its records or change the price.</div>
    </div>
    <div class="d-flex flex-wrap justify-content-end gap-2">
        <a href="{{ route('landlord.plans.index', ['country' => $country]) }}" class="btn btn-light border">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i> Save features</button>
    </div>
</form>
@endsection
