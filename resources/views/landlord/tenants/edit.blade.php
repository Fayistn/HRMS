@extends('landlord.layouts.app')

@section('title', 'Edit '.$tenant->company_name.' — V1')

@section('content')
<a href="{{ route('landlord.tenants.show', $tenant) }}" class="text-decoration-none">← Company details</a>

<div class="mt-3 mb-4">
    <h1 class="h3 fw-bold mb-1">Edit company details</h1>
    <p class="text-muted mb-0">Update the company profile and primary contact without changing workspace, country, pricing, or subscription access.</p>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <form method="POST" action="{{ route('landlord.tenants.update', $tenant) }}" enctype="multipart/form-data" class="card border-0 shadow-sm rounded-4">
            @csrf
            @method('PUT')
            <div class="card-body p-3 p-md-4">
                <div class="row g-3">
                    <div class="col-12">
                        <label for="company_name" class="form-label fw-semibold">Company name</label>
                        <input id="company_name" name="company_name" class="form-control @error('company_name') is-invalid @enderror" value="{{ old('company_name', $tenant->company_name) }}" required maxlength="255">
                        @error('company_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-12">
                        <label for="logo" class="form-label fw-semibold">Company logo <span class="text-muted fw-normal">(optional replacement)</span></label>
                        <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3">
                            <div id="logoPreviewFrame" class="border rounded-3 bg-light d-flex align-items-center justify-content-center overflow-hidden" style="width: 88px; height: 88px;">
                                @if($tenant->logo_url)
                                    <img id="logoPreview" src="{{ $tenant->logo_url }}" alt="{{ $tenant->company_name }} logo" class="w-100 h-100" style="object-fit: contain;">
                                @else
                                    <i id="logoPlaceholder" class="bi bi-building fs-2 text-muted"></i>
                                    <img id="logoPreview" src="" alt="Selected company logo preview" class="w-100 h-100 d-none" style="object-fit: contain;">
                                @endif
                            </div>
                            <div class="flex-grow-1">
                                <input id="logo" type="file" name="logo" class="form-control @error('logo') is-invalid @enderror" accept="image/png,image/jpeg,image/webp">
                                <div class="form-text">PNG, JPG or WebP. Maximum 2 MB and 2000 × 2000 pixels.</div>
                                @error('logo')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                @if($tenant->logo_path)
                                    <div class="form-check mt-2">
                                        <input id="remove_logo" name="remove_logo" type="checkbox" value="1" class="form-check-input" @checked(old('remove_logo'))>
                                        <label for="remove_logo" class="form-check-label">Remove current logo</label>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="col-12 mt-4">
                        <h2 class="h5 fw-bold mb-0">Primary contact person</h2>
                        <p class="small text-muted mb-0">For a provisioned workspace, changing the email also changes the primary Company Admin login and linked employee email.</p>
                    </div>
                    <div class="col-md-6">
                        <label for="contact_name" class="form-label fw-semibold">Contact name</label>
                        <input id="contact_name" name="contact_name" class="form-control @error('contact_name') is-invalid @enderror" value="{{ old('contact_name', $tenant->contact_name) }}" required minlength="2" maxlength="150" autocomplete="name">
                        @error('contact_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="contact_designation" class="form-label fw-semibold">Designation</label>
                        <input id="contact_designation" name="contact_designation" class="form-control @error('contact_designation') is-invalid @enderror" value="{{ old('contact_designation', $tenant->contact_designation) }}" required minlength="2" maxlength="100">
                        @error('contact_designation')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="contact_email" class="form-label fw-semibold">Company and Admin email</label>
                        <input id="contact_email" type="email" name="contact_email" class="form-control @error('contact_email') is-invalid @enderror" value="{{ old('contact_email', $tenant->contact_email) }}" required>
                        @error('contact_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">This is the single email used for the company contact, primary Company Admin login, and its employee profile.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="contact_phone" class="form-label fw-semibold">Contact number</label>
                        <input id="contact_phone" type="tel" name="contact_phone" class="form-control @error('contact_phone') is-invalid @enderror" value="{{ old('contact_phone', $tenant->contact_phone) }}" required minlength="7" maxlength="50" autocomplete="tel">
                        @error('contact_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-12 mt-4">
                        <h2 class="h5 fw-bold mb-0">Customer acquisition</h2>
                        <p class="small text-muted mb-0">Correct or complete how this company entered our sales pipeline.</p>
                    </div>
                    <div class="col-md-6">
                        <label for="lead_source" class="form-label fw-semibold">Customer source</label>
                        <select id="lead_source" name="lead_source" class="form-select @error('lead_source') is-invalid @enderror" required>
                            <option value="">Select a source</option>
                            @foreach($leadSources as $leadSource)
                                <option value="{{ $leadSource->value }}" data-requires-details="{{ $leadSource->requiresDetails() ? '1' : '0' }}" @selected(old('lead_source', $tenant->lead_source?->value) === $leadSource->value)>{{ $leadSource->label() }}</option>
                            @endforeach
                        </select>
                        @error('lead_source')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="lead_source_details" id="leadSourceDetailsLabel" class="form-label fw-semibold">Source details <span class="text-muted fw-normal">(optional)</span></label>
                        <input id="lead_source_details" name="lead_source_details" class="form-control @error('lead_source_details') is-invalid @enderror" value="{{ old('lead_source_details', $tenant->lead_source_details) }}" maxlength="255">
                        <div id="leadSourceDetailsHelp" class="form-text">Add a campaign, referrer, partner, or sales executive name when available.</div>
                        @error('lead_source_details')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
            <div class="card-footer bg-white border-0 px-3 px-md-4 pb-4 d-flex flex-column flex-sm-row gap-2">
                <button type="submit" class="btn btn-primary">Save company details</button>
                <a class="btn btn-light border" href="{{ route('landlord.tenants.show', $tenant) }}">Cancel</a>
            </div>
        </form>
    </div>

    <div class="col-lg-4">
        <aside class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4">
                <h2 class="h5 fw-bold">Protected workspace settings</h2>
                <p class="small text-muted">These values control routing, tenant isolation, localization, and billing. Manage subscription details from the company page.</p>
                <dl class="mb-0 small">
                    <dt>Workspace</dt><dd class="text-muted text-break">{{ $tenant->slug }}</dd>
                    <dt>Country</dt><dd class="text-muted">{{ $tenant->country }}</dd>
                    <dt>Timezone</dt><dd class="text-muted">{{ $tenant->timezone }}</dd>
                    <dt>Currency</dt><dd class="text-muted mb-0">{{ $tenant->currency }}</dd>
                </dl>
            </div>
        </aside>

        @if(in_array($tenant->status, ['active', 'suspended'], true))
            <form method="POST" action="{{ route('landlord.tenants.admin-password.update', $tenant) }}" class="card border-0 shadow-sm rounded-4 mt-4">
                @csrf
                @method('PUT')
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold">Reset Company Admin password</h2>
                    <p class="small text-muted">Changes the password for the primary Company Admin created during workspace provisioning. Existing passwords cannot be viewed.</p>

                    <div class="mb-3">
                        <label for="admin_password" class="form-label fw-semibold">New password</label>
                        <input id="admin_password" type="password" name="admin_password" class="form-control @error('admin_password') is-invalid @enderror" required minlength="12" autocomplete="new-password">
                        @error('admin_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Use at least 12 characters with uppercase, lowercase, number, and symbol.</div>
                    </div>

                    <div class="mb-3">
                        <label for="admin_password_confirmation" class="form-label fw-semibold">Confirm new password</label>
                        <input id="admin_password_confirmation" type="password" name="admin_password_confirmation" class="form-control" required minlength="12" autocomplete="new-password">
                    </div>

                    <button type="submit" class="btn btn-outline-danger w-100">Reset admin password</button>
                    <p class="small text-muted mt-2 mb-0">For security, the password itself is never written to the lifecycle log.</p>
                </div>
            </form>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const logoInput = document.getElementById('logo');
        const logoPreview = document.getElementById('logoPreview');
        const logoPlaceholder = document.getElementById('logoPlaceholder');
        const removeLogo = document.getElementById('remove_logo');
        const leadSourceSelect = document.getElementById('lead_source');
        const leadSourceDetailsInput = document.getElementById('lead_source_details');
        const leadSourceDetailsLabel = document.getElementById('leadSourceDetailsLabel');
        const leadSourceDetailsHelp = document.getElementById('leadSourceDetailsHelp');

        function updateLeadSourceDetails() {
            const selectedOption = leadSourceSelect.selectedOptions[0];
            const requiresDetails = selectedOption?.dataset.requiresDetails === '1';
            const source = leadSourceSelect.value;

            leadSourceDetailsInput.required = requiresDetails;
            leadSourceDetailsLabel.innerHTML = requiresDetails
                ? 'Source details'
                : 'Source details <span class="text-muted fw-normal">(optional)</span>';

            if (source === 'referral') {
                leadSourceDetailsInput.placeholder = 'Referrer name or company';
            } else if (source === 'sales_executive') {
                leadSourceDetailsInput.placeholder = 'Sales executive name';
            } else if (source === 'partner') {
                leadSourceDetailsInput.placeholder = 'Partner name';
            } else if (source === 'digital_marketing') {
                leadSourceDetailsInput.placeholder = 'Campaign or channel, such as Google Ads';
            } else {
                leadSourceDetailsInput.placeholder = 'Enter source details';
            }

            leadSourceDetailsHelp.textContent = requiresDetails
                ? 'Required for the selected customer source.'
                : 'Add more information when available.';
        }

        logoInput.addEventListener('change', function () {
            const file = this.files?.[0];
            if (! file) {
                return;
            }

            logoPreview.src = URL.createObjectURL(file);
            logoPreview.classList.remove('d-none');
            logoPlaceholder?.classList.add('d-none');
            if (removeLogo) {
                removeLogo.checked = false;
            }
        });

        removeLogo?.addEventListener('change', function () {
            if (this.checked) {
                logoInput.value = '';
            }
        });
        leadSourceSelect.addEventListener('change', updateLeadSourceDetails);
        updateLeadSourceDetails();
    });
</script>
@endpush
