@extends('tenant.layouts.app')

@section('title', 'Edit Branch')

@section('content')
<div class="mb-4">
    <a href="{{ route('tenant.branches.index') }}" class="text-decoration-none text-primary small fw-semibold">
        <i class="bi bi-arrow-left"></i> Back to Branches List
    </a>
    <h3 class="fw-bold text-dark mt-2">Edit Branch: {{ $branch->name }}</h3>
    <p class="text-secondary mb-0">Modify configuration details for this office location.</p>
</div>

<div class="row">
    <div class="col-12 col-lg-8">
        <div class="card-custom">
            <form method="POST" action="{{ route('tenant.branches.update', $branch) }}">
                @csrf
                @method('PUT')

                <h5 class="fw-bold text-primary mb-3">1. General Information</h5>
                <div class="row g-3 mb-4">
                    <div class="col-12 col-md-6">
                        <label for="name" class="form-label fw-semibold text-secondary small">Branch Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $branch->name) }}" required>
                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="code" class="form-label fw-semibold text-secondary small">Branch Code <span class="text-danger">*</span></label>
                        <input type="text" class="form-control @error('code') is-invalid @enderror" id="code" name="code" value="{{ old('code', $branch->code) }}" required>
                        @error('code')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <hr class="my-4 text-muted opacity-25">

                <h5 class="fw-bold text-primary mb-3">2. Location & Localization Settings</h5>
                <div class="row g-3 mb-4">
                    <div class="col-12 col-md-6">
                        <label for="country" class="form-label fw-semibold text-secondary small">Country <span class="text-danger">*</span></label>
                        <select class="form-select @error('country') is-invalid @enderror" id="country" name="country" required>
                            <optgroup label="Gulf / GCC Countries">
                                <option value="United Arab Emirates" {{ old('country', $branch->country) === 'United Arab Emirates' ? 'selected' : '' }}>United Arab Emirates (UAE)</option>
                                <option value="Saudi Arabia" {{ old('country', $branch->country) === 'Saudi Arabia' ? 'selected' : '' }}>Saudi Arabia (KSA)</option>
                                <option value="Qatar" {{ old('country', $branch->country) === 'Qatar' ? 'selected' : '' }}>Qatar</option>
                                <option value="Bahrain" {{ old('country', $branch->country) === 'Bahrain' ? 'selected' : '' }}>Bahrain</option>
                                <option value="Kuwait" {{ old('country', $branch->country) === 'Kuwait' ? 'selected' : '' }}>Kuwait</option>
                                <option value="Oman" {{ old('country', $branch->country) === 'Oman' ? 'selected' : '' }}>Oman</option>
                            </optgroup>
                            <optgroup label="Other Global Regions">
                                <option value="India" {{ old('country', $branch->country) === 'India' ? 'selected' : '' }}>India</option>
                                <option value="United Kingdom" {{ old('country', $branch->country) === 'United Kingdom' ? 'selected' : '' }}>United Kingdom</option>
                                <option value="United States" {{ old('country', $branch->country) === 'United States' ? 'selected' : '' }}>United States</option>
                                <option value="Canada" {{ old('country', $branch->country) === 'Canada' ? 'selected' : '' }}>Canada</option>
                                <option value="Australia" {{ old('country', $branch->country) === 'Australia' ? 'selected' : '' }}>Australia</option>
                                <option value="Singapore" {{ old('country', $branch->country) === 'Singapore' ? 'selected' : '' }}>Singapore</option>
                                <option value="Germany" {{ old('country', $branch->country) === 'Germany' ? 'selected' : '' }}>Germany</option>
                            </optgroup>
                        </select>
                        @error('country')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="timezone" class="form-label fw-semibold text-secondary small">Branch Timezone <span class="text-danger">*</span></label>
                        <select class="form-select @error('timezone') is-invalid @enderror" id="timezone" name="timezone" required>
                            <optgroup label="Gulf / Middle East Timezones">
                                <option value="Asia/Dubai" {{ old('timezone', $branch->timezone) === 'Asia/Dubai' ? 'selected' : '' }}>Asia/Dubai (GST - UTC+4)</option>
                                <option value="Asia/Riyadh" {{ old('timezone', $branch->timezone) === 'Asia/Riyadh' ? 'selected' : '' }}>Asia/Riyadh (AST - UTC+3)</option>
                                <option value="Asia/Qatar" {{ old('timezone', $branch->timezone) === 'Asia/Qatar' ? 'selected' : '' }}>Asia/Qatar (AST - UTC+3)</option>
                                <option value="Asia/Bahrain" {{ old('timezone', $branch->timezone) === 'Asia/Bahrain' ? 'selected' : '' }}>Asia/Bahrain (AST - UTC+3)</option>
                                <option value="Asia/Kuwait" {{ old('timezone', $branch->timezone) === 'Asia/Kuwait' ? 'selected' : '' }}>Asia/Kuwait (AST - UTC+3)</option>
                                <option value="Asia/Muscat" {{ old('timezone', $branch->timezone) === 'Asia/Muscat' ? 'selected' : '' }}>Asia/Muscat (GST - UTC+4)</option>
                            </optgroup>
                            <optgroup label="Other Regional Timezones">
                                <option value="Asia/Kolkata" {{ old('timezone', $branch->timezone) === 'Asia/Kolkata' ? 'selected' : '' }}>Asia/Kolkata (IST - India)</option>
                                <option value="Europe/London" {{ old('timezone', $branch->timezone) === 'Europe/London' ? 'selected' : '' }}>Europe/London (GMT/BST - UK)</option>
                                <option value="Europe/Berlin" {{ old('timezone', $branch->timezone) === 'Europe/Berlin' ? 'selected' : '' }}>Europe/Berlin (CET - Germany)</option>
                                <option value="America/New_York" {{ old('timezone', $branch->timezone) === 'America/New_York' ? 'selected' : '' }}>America/New_York (EST/EDT - US East)</option>
                                <option value="America/Chicago" {{ old('timezone', $branch->timezone) === 'America/Chicago' ? 'selected' : '' }}>America/Chicago (CST/CDT - US Central)</option>
                                <option value="America/Los_Angeles" {{ old('timezone', $branch->timezone) === 'America/Los_Angeles' ? 'selected' : '' }}>America/Los_Angeles (PST/PDT - US West)</option>
                                <option value="Australia/Sydney" {{ old('timezone', $branch->timezone) === 'Australia/Sydney' ? 'selected' : '' }}>Australia/Sydney (AEST - Australia)</option>
                                <option value="Asia/Singapore" {{ old('timezone', $branch->timezone) === 'Asia/Singapore' ? 'selected' : '' }}>Asia/Singapore (SGT - Singapore)</option>
                            </optgroup>
                        </select>
                        @error('timezone')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-12 col-md-6">
                        <label for="state" class="form-label fw-semibold text-secondary small">State / Province</label>
                        <input type="text" class="form-control @error('state') is-invalid @enderror" id="state" name="state" value="{{ old('state', $branch->state) }}">
                        @error('state')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="city" class="form-label fw-semibold text-secondary small">City</label>
                        <input type="text" class="form-control @error('city') is-invalid @enderror" id="city" name="city" value="{{ old('city', $branch->city) }}">
                        @error('city')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="mb-4">
                    <label for="address" class="form-label fw-semibold text-secondary small">Full Address</label>
                    <textarea class="form-control @error('address') is-invalid @enderror" id="address" name="address" rows="3">{{ old('address', $branch->address) }}</textarea>
                    @error('address')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-check p-3 bg-light rounded-3 border mb-4">
                    <input class="form-check-input ms-0 me-2" type="checkbox" id="is_active" name="is_active" value="1" {{ old('is_active', $branch->is_active) ? 'checked' : '' }}>
                    <label class="form-check-label fw-semibold text-dark" for="is_active">
                        Activate this branch immediately
                    </label>
                    <div class="text-muted small ms-4">Inactive branches cannot be assigned to departments or employees.</div>
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('tenant.branches.index') }}" class="btn btn-light border px-4">Cancel</a>
                    <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm">
                        Update Branch Settings
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        const countryTimezones = {
            'United Arab Emirates': 'Asia/Dubai',
            'Saudi Arabia': 'Asia/Riyadh',
            'Qatar': 'Asia/Qatar',
            'Bahrain': 'Asia/Bahrain',
            'Kuwait': 'Asia/Kuwait',
            'Oman': 'Asia/Muscat',
            'India': 'Asia/Kolkata',
            'United Kingdom': 'Europe/London',
            'United States': 'America/New_York',
            'Canada': 'America/New_York',
            'Australia': 'Australia/Sydney',
            'Singapore': 'Asia/Singapore',
            'Germany': 'Europe/Berlin'
        };

        $('#country').on('change', function() {
            const selectedCountry = $(this).val();
            if (countryTimezones[selectedCountry]) {
                $('#timezone').val(countryTimezones[selectedCountry]);
            }
        });
    });
</script>
@endpush
