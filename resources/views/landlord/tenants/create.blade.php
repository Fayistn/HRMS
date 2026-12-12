@extends('landlord.layouts.app')

@section('title', 'Add company — V1')

@section('content')
@php
    $selectedCountryId = (int) old('country_id', $defaultCountryId);
    $selectedCountry = $countries->firstWhere('id', $selectedCountryId);
    $selectedPlanPriceId = (int) old('plan_price_id');
    $selectedPlanPrice = $selectedCountry?->planPrices->firstWhere('id', $selectedPlanPriceId)
        ?? $selectedCountry?->planPrices->first();
@endphp

<a href="{{ route('landlord.tenants.index') }}" class="text-decoration-none">← Companies</a>
<div class="mt-3 mb-4">
    <h1 class="h3 fw-bold mb-1">Add company</h1>
    <p class="text-muted mb-0">Choose the company's country and one plan configured specifically for that country.</p>
</div>

<form id="createCompanyForm" method="POST" action="{{ route('landlord.tenants.store') }}" enctype="multipart/form-data" class="card border-0 shadow-sm rounded-4" style="max-width: 960px">
    @csrf
    <div class="card-body p-3 p-md-4">
        <div class="row g-3">
            <div class="col-md-6">
                <label for="company_name" class="form-label fw-semibold">Company name</label>
                <input id="company_name" name="company_name" class="form-control @error('company_name') is-invalid @enderror" value="{{ old('company_name') }}" required maxlength="255">
                @error('company_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="slug" class="form-label fw-semibold">Subdomain</label>
                <input id="slug" name="slug" class="form-control @error('slug') is-invalid @enderror" value="{{ old('slug') }}" required pattern="[a-z0-9-]+" minlength="2" maxlength="50">
                <div class="form-text">Automatically created from the company name. You can edit it using lowercase letters, numbers and hyphens.</div>
                @error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12">
                <label for="logo" class="form-label fw-semibold">Company logo <span class="text-muted fw-normal">(optional)</span></label>
                <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3">
                    <div id="logoPreviewFrame" class="border rounded-3 bg-light d-none align-items-center justify-content-center overflow-hidden" style="width: 72px; height: 72px;">
                        <img id="logoPreview" src="" alt="Selected company logo preview" class="w-100 h-100" style="object-fit: contain;">
                    </div>
                    <div class="flex-grow-1">
                        <input id="logo" type="file" name="logo" class="form-control @error('logo') is-invalid @enderror" accept="image/png,image/jpeg,image/webp">
                        <div class="form-text">PNG, JPG or WebP. Maximum 2 MB and 2000 × 2000 pixels.</div>
                        @error('logo')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
            <div class="col-12 mt-4">
                <h2 class="h5 fw-bold mb-0">Primary contact person</h2>
                <p class="small text-muted mb-0">This person will be the first Company Admin and our main contact for this company.</p>
            </div>
            <div class="col-md-6">
                <label for="contact_name" class="form-label fw-semibold">Contact name</label>
                <input id="contact_name" name="contact_name" class="form-control @error('contact_name') is-invalid @enderror" value="{{ old('contact_name') }}" required minlength="2" maxlength="150" autocomplete="name">
                @error('contact_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="contact_designation" class="form-label fw-semibold">Designation</label>
                <input id="contact_designation" name="contact_designation" class="form-control @error('contact_designation') is-invalid @enderror" value="{{ old('contact_designation') }}" required minlength="2" maxlength="100" placeholder="Example: HR Manager">
                @error('contact_designation')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="contact_email" class="form-label fw-semibold">Company administrator email</label>
                <input id="contact_email" type="email" name="contact_email" class="form-control @error('contact_email') is-invalid @enderror" value="{{ old('contact_email') }}" required>
                @error('contact_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="contact_phone" class="form-label fw-semibold">Contact number</label>
                <input id="contact_phone" type="tel" name="contact_phone" class="form-control @error('contact_phone') is-invalid @enderror" value="{{ old('contact_phone') }}" required minlength="7" maxlength="50" autocomplete="tel" placeholder="Example: +91 98765 43210">
                @error('contact_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 mt-4">
                <h2 class="h5 fw-bold mb-0">Customer acquisition</h2>
                <p class="small text-muted mb-0">Record how this company discovered or entered our sales pipeline.</p>
            </div>
            <div class="col-md-6">
                <label for="lead_source" class="form-label fw-semibold">Customer source</label>
                <select id="lead_source" name="lead_source" class="form-select @error('lead_source') is-invalid @enderror" required>
                    <option value="">Select a source</option>
                    @foreach($leadSources as $leadSource)
                        <option value="{{ $leadSource->value }}" data-requires-details="{{ $leadSource->requiresDetails() ? '1' : '0' }}" @selected(old('lead_source') === $leadSource->value)>{{ $leadSource->label() }}</option>
                    @endforeach
                </select>
                @error('lead_source')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="lead_source_details" id="leadSourceDetailsLabel" class="form-label fw-semibold">Source details <span class="text-muted fw-normal">(optional)</span></label>
                <input id="lead_source_details" name="lead_source_details" class="form-control @error('lead_source_details') is-invalid @enderror" value="{{ old('lead_source_details') }}" maxlength="255" placeholder="Campaign, referrer or sales executive name">
                <div id="leadSourceDetailsHelp" class="form-text">Add a campaign, referrer, partner, or sales executive name when available.</div>
                @error('lead_source_details')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>

        <hr class="my-4">

        <h2 class="h5 fw-bold mb-3">Country and plan</h2>
        <div class="row g-3">
            <div class="col-md-6">
                <label for="country_id" class="form-label fw-semibold">Company country</label>
                <select id="country_id" name="country_id" class="form-select @error('country_id') is-invalid @enderror" required>
                    @foreach($countries as $country)
                        <option value="{{ $country->id }}" @selected($selectedCountryId === $country->id)>
                            {{ $country->name }} ({{ $country->code }})
                        </option>
                    @endforeach
                </select>
                @error('country_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="plan_price_id" class="form-label fw-semibold">Country-specific plan</label>
                <select id="plan_price_id" name="plan_price_id" class="form-select @error('plan_price_id') is-invalid @enderror" required>
                    @foreach($selectedCountry?->planPrices ?? [] as $planPrice)
                        <option value="{{ $planPrice->id }}" @selected($selectedPlanPriceId === $planPrice->id)>
                            {{ $planPrice->plan?->name }} — {{ $planPrice->currency }} {{ number_format((float) $planPrice->per_user_monthly, \App\Services\Landlord\BillingMoney::decimals($planPrice->currency)) }}/user/month
                        </option>
                    @endforeach
                </select>
                @error('plan_price_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">Only active plans with a price for the selected country are available.</div>
            </div>
        </div>

        <div class="row g-3 mt-1">
            <div class="col-md-6">
                <label for="allocated_users" class="form-label fw-semibold">Allocated users</label>
                <input id="allocated_users" name="allocated_users" type="number" min="1" max="100000" step="1" value="{{ old('allocated_users', 1) }}" class="form-control @error('allocated_users') is-invalid @enderror" required>
                <div class="form-text">Count active/on-leave employee records and active administration logins. An employee and linked login use one licence.</div>
                @error('allocated_users')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>

        <div id="pricingMissing" class="alert alert-warning mt-3 mb-0 d-none" role="alert">
            No plan price is configured for this country.
            <a id="configurePricingLink" href="{{ route('landlord.plans.index') }}" class="alert-link">Configure country pricing</a>
            before creating the company.
        </div>

        <div class="row g-3 mt-1">
            <div class="col-md-5">
                <div class="border rounded-3 p-3 h-100 bg-light">
                    <div class="small text-uppercase text-muted fw-semibold mb-2">Country details</div>
                    <div class="fw-bold" id="countryDetailsName">—</div>
                    <div class="small text-muted mt-1"><span id="countryDetailsCurrency">—</span> · <span id="countryDetailsTimezone">—</span></div>
                </div>
            </div>
            <div class="col-md-7">
                <div class="border rounded-3 p-3 h-100 bg-light">
                    <div class="small text-uppercase text-muted fw-semibold mb-2">Plan details</div>
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <div>
                            <div class="fw-bold" id="planDetailsName">—</div>
                            <div class="small text-muted" id="planDetailsEmployees">—</div>
                            <div class="small fw-semibold text-success" id="planDetailsTrial">—</div>
                        </div>
                        <div class="text-md-end">
                            <div class="fw-bold text-primary" id="planDetailsMonthly">—</div>
                            <div class="small text-muted" id="planDetailsYearly">—</div>
                        </div>
                    </div>
                    <p class="small text-muted mt-2 mb-0" id="planDetailsDescription"></p>
                </div>
            </div>
        </div>

        <div class="row g-3 mt-1">
            <div class="col-md-6">
                <label for="additional_trial_days" class="form-label fw-semibold">Additional trial days <span class="text-muted fw-normal">(optional)</span></label>
                <input id="additional_trial_days" name="additional_trial_days" type="number" min="0" max="365" step="1" value="{{ old('additional_trial_days', 0) }}" class="form-control @error('additional_trial_days') is-invalid @enderror">
                <div class="form-text">Applies only to this company and is added to the selected plan's standard trial.</div>
                @error('additional_trial_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>

        <p class="small text-muted mt-3 mb-0">The country sets the workspace currency and timezone. Monthly and yearly totals are the allocated users multiplied by the selected per-user rate. No payment is collected during company creation.</p>

        <hr class="my-4">

        <div class="row g-3">
            <div class="col-12">
                <div class="form-check">
                    <input id="auto_approve" name="auto_approve" type="checkbox" value="1" class="form-check-input" @checked(old('auto_approve'))>
                    <label for="auto_approve" id="trialActivationLabel" class="form-check-label fw-semibold">Activate workspace and start the {{ $selectedPlanPrice?->trial_days ?? 'configured' }}-day trial now</label>
                </div>
                <p class="small text-muted mt-2 mb-0">Leave unchecked to save as pending and activate later.</p>
            </div>
            <div class="col-md-6">
                <label for="initial_admin_password" class="form-label fw-semibold">Initial password <span class="text-muted fw-normal">(if activating now)</span></label>
                <input id="initial_admin_password" name="initial_admin_password" type="password" autocomplete="new-password" class="form-control @error('initial_admin_password') is-invalid @enderror" minlength="12">
                <div class="form-text">At least 12 characters, including uppercase, lowercase, a number and a symbol.</div>
                @error('initial_admin_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="initial_admin_password_confirmation" class="form-label fw-semibold">Confirm initial password</label>
                <input id="initial_admin_password_confirmation" name="initial_admin_password_confirmation" type="password" autocomplete="new-password" class="form-control" minlength="12">
            </div>
        </div>
    </div>
    <div class="card-footer bg-white border-0 px-3 px-md-4 pb-4 d-flex flex-column flex-sm-row gap-2">
        <button id="createCompanyButton" type="submit" class="btn btn-primary">Create company</button>
        <a class="btn btn-light border" href="{{ route('landlord.tenants.index') }}">Cancel</a>
    </div>
</form>

<div class="modal fade" id="confirmCompanyModal" tabindex="-1" aria-labelledby="confirmCompanyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h2 class="modal-title h5 fw-bold" id="confirmCompanyModalLabel">Confirm company setup</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning d-flex gap-2" role="alert">
                    <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                    <div>
                        <div class="fw-semibold">Review the protected workspace details carefully.</div>
                        <div class="small">Workspace, country, timezone, and operating currency cannot be changed from the company edit page after creation.</div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="border rounded-3 p-3 h-100">
                            <div class="small text-uppercase text-muted fw-semibold mb-2">Company</div>
                            <dl class="row small mb-0">
                                <dt class="col-5">Company name</dt><dd class="col-7 text-break" id="reviewCompanyName">—</dd>
                                <dt class="col-5">Workspace</dt><dd class="col-7 text-break" id="reviewWorkspace">—</dd>
                                <dt class="col-5">Country</dt><dd class="col-7" id="reviewCountry">—</dd>
                                <dt class="col-5">Timezone</dt><dd class="col-7 text-break" id="reviewTimezone">—</dd>
                                <dt class="col-5">Currency</dt><dd class="col-7 mb-0" id="reviewCurrency">—</dd>
                            </dl>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="border rounded-3 p-3 h-100">
                            <div class="small text-uppercase text-muted fw-semibold mb-2">Initial access</div>
                            <dl class="row small mb-0">
                                <dt class="col-5">Plan</dt><dd class="col-7" id="reviewPlan">—</dd>
                                <dt class="col-5">Allocated users</dt><dd class="col-7" id="reviewAllocatedUsers">—</dd>
                                <dt class="col-5">Monthly total</dt><dd class="col-7" id="reviewMonthlyTotal">—</dd>
                                <dt class="col-5">Yearly total</dt><dd class="col-7" id="reviewYearlyTotal">—</dd>
                                <dt class="col-5">Trial period</dt><dd class="col-7" id="reviewTrial">—</dd>
                                <dt class="col-5">Activation</dt><dd class="col-7 mb-0" id="reviewActivation">—</dd>
                                <dt class="col-5 mt-2">Customer source</dt><dd class="col-7 mt-2 mb-0" id="reviewLeadSource">—</dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Go back and edit</button>
                <button type="button" id="confirmCreateCompanyButton" class="btn btn-primary">
                    <i class="bi bi-check-circle-fill me-1"></i>Confirm and create company
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const countries = {{ Illuminate\Support\Js::from($countryOptions) }};
        const baseDomain = @json(config('tenancy.base_domain'));
        const createCompanyForm = document.getElementById('createCompanyForm');
        const countrySelect = document.getElementById('country_id');
        const planSelect = document.getElementById('plan_price_id');
        const createButton = document.getElementById('createCompanyButton');
        const missingAlert = document.getElementById('pricingMissing');
        const pricingLink = document.getElementById('configurePricingLink');
        const previousPlanPriceId = @json((string) old('plan_price_id', ''));
        const logoInput = document.getElementById('logo');
        const logoPreview = document.getElementById('logoPreview');
        const logoPreviewFrame = document.getElementById('logoPreviewFrame');
        const trialActivationLabel = document.getElementById('trialActivationLabel');
        const additionalTrialDaysInput = document.getElementById('additional_trial_days');
        const allocatedUsersInput = document.getElementById('allocated_users');
        const companyNameInput = document.getElementById('company_name');
        const workspaceInput = document.getElementById('slug');
        const autoApproveInput = document.getElementById('auto_approve');
        const leadSourceSelect = document.getElementById('lead_source');
        const leadSourceDetailsInput = document.getElementById('lead_source_details');
        const leadSourceDetailsLabel = document.getElementById('leadSourceDetailsLabel');
        const leadSourceDetailsHelp = document.getElementById('leadSourceDetailsHelp');
        const confirmCreateButton = document.getElementById('confirmCreateCompanyButton');
        const confirmationModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('confirmCompanyModal'));
        let creationConfirmed = false;
        let subdomainManuallyEdited = workspaceInput.value.trim() !== '';

        function generateSubdomain(companyName) {
            return companyName
                .normalize('NFKD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLowerCase()
                .replace(/&/g, ' and ')
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '')
                .replace(/-{2,}/g, '-')
                .slice(0, 50)
                .replace(/-+$/g, '');
        }

        function money(currency, amount) {
            return `${currency} ${Number(amount).toLocaleString(undefined, { minimumFractionDigits: currency === 'BHD' ? 3 : 2, maximumFractionDigits: currency === 'BHD' ? 3 : 2 })}`;
        }

        function selectedCountry() {
            return countries.find(country => String(country.id) === countrySelect.value);
        }

        function selectedPlan(country) {
            return country?.plans.find(plan => String(plan.planPriceId) === planSelect.value);
        }

        function updateDetails() {
            const country = selectedCountry();
            const plan = selectedPlan(country);
            const additionalDays = Math.max(0, Number.parseInt(additionalTrialDaysInput.value, 10) || 0);
            const totalTrialDays = plan ? Number(plan.trialDays) + additionalDays : 0;
            const allocatedUsers = Math.max(1, Number.parseInt(allocatedUsersInput.value, 10) || 1);

            document.getElementById('countryDetailsName').textContent = country ? `${country.name} (${country.code})` : '—';
            document.getElementById('countryDetailsCurrency').textContent = country?.currency ?? '—';
            document.getElementById('countryDetailsTimezone').textContent = country?.timezone ?? '—';
            document.getElementById('planDetailsName').textContent = plan?.name ?? 'No plan selected';
            document.getElementById('planDetailsEmployees').textContent = plan ? `${allocatedUsers} allocated users (includes Company Admin)` : '—';
            document.getElementById('planDetailsTrial').textContent = plan
                ? (additionalDays > 0
                    ? `${plan.trialDays} standard + ${additionalDays} additional = ${totalTrialDays} trial days`
                    : `${plan.trialDays}-day standard trial`)
                : '—';
            document.getElementById('planDetailsMonthly').textContent = plan ? `${allocatedUsers} × ${money(plan.currency, plan.monthly)} = ${money(plan.currency, allocatedUsers * Number(plan.monthly))} / month` : '—';
            document.getElementById('planDetailsYearly').textContent = plan ? `${allocatedUsers} × ${money(plan.currency, plan.yearly)} = ${money(plan.currency, allocatedUsers * Number(plan.yearly))} / year` : '—';
            document.getElementById('planDetailsDescription').textContent = plan?.description ?? '';
            trialActivationLabel.textContent = plan ? `Activate workspace and start the ${totalTrialDays}-day trial now` : 'Activate workspace and start the configured trial now';
        }

        function updatePlans(keepPreviousSelection) {
            const country = selectedCountry();
            const requestedPlanPriceId = keepPreviousSelection ? (planSelect.value || previousPlanPriceId) : '';
            planSelect.replaceChildren();

            for (const plan of country?.plans ?? []) {
                const option = document.createElement('option');
                option.value = plan.planPriceId;
                option.textContent = `${plan.name} — ${money(plan.currency, plan.monthly)}/user/month`;
                option.selected = String(plan.planPriceId) === String(requestedPlanPriceId);
                planSelect.appendChild(option);
            }

            const hasPlans = planSelect.options.length > 0;
            planSelect.disabled = !hasPlans;
            createButton.disabled = !hasPlans;
            missingAlert.classList.toggle('d-none', hasPlans);
            pricingLink.href = `{{ route('landlord.plans.index') }}?country=${encodeURIComponent(countrySelect.value)}`;
            updateDetails();
        }

        function updateConfirmation() {
            const country = selectedCountry();
            const plan = selectedPlan(country);
            const additionalDays = Math.max(0, Number.parseInt(additionalTrialDaysInput.value, 10) || 0);
            const totalTrialDays = plan ? Number(plan.trialDays) + additionalDays : 0;
            const workspace = workspaceInput.value.trim();

            document.getElementById('reviewCompanyName').textContent = companyNameInput.value.trim() || '—';
            document.getElementById('reviewWorkspace').textContent = workspace ? `${workspace}.${baseDomain}` : '—';
            document.getElementById('reviewCountry').textContent = country ? `${country.name} (${country.code})` : '—';
            document.getElementById('reviewTimezone').textContent = country?.timezone ?? '—';
            document.getElementById('reviewCurrency').textContent = country?.currency ?? '—';
            document.getElementById('reviewPlan').textContent = plan?.name ?? '—';
            const allocatedUsers = Math.max(1, Number.parseInt(allocatedUsersInput.value, 10) || 1);
            document.getElementById('reviewAllocatedUsers').textContent = String(allocatedUsers);
            document.getElementById('reviewMonthlyTotal').textContent = plan ? money(plan.currency, allocatedUsers * Number(plan.monthly)) : '—';
            document.getElementById('reviewYearlyTotal').textContent = plan ? money(plan.currency, allocatedUsers * Number(plan.yearly)) : '—';
            document.getElementById('reviewTrial').textContent = plan ? `${totalTrialDays} days` : '—';
            document.getElementById('reviewActivation').textContent = autoApproveInput.checked
                ? 'Activate immediately'
                : 'Save as pending';
            const leadSourceLabel = leadSourceSelect.selectedOptions[0]?.textContent.trim() || '—';
            const sourceDetails = leadSourceDetailsInput.value.trim();
            document.getElementById('reviewLeadSource').textContent = sourceDetails
                ? `${leadSourceLabel} — ${sourceDetails}`
                : leadSourceLabel;
        }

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

        countrySelect.addEventListener('change', () => updatePlans(false));
        planSelect.addEventListener('change', updateDetails);
        additionalTrialDaysInput.addEventListener('input', updateDetails);
        allocatedUsersInput.addEventListener('input', updateDetails);
        leadSourceSelect.addEventListener('change', updateLeadSourceDetails);
        companyNameInput.addEventListener('input', function () {
            if (! subdomainManuallyEdited) {
                workspaceInput.value = generateSubdomain(this.value);
            }
        });
        workspaceInput.addEventListener('input', function () {
            subdomainManuallyEdited = true;
        });
        logoInput.addEventListener('change', function () {
            const file = this.files?.[0];
            if (! file) {
                logoPreview.removeAttribute('src');
                logoPreviewFrame.classList.add('d-none');
                logoPreviewFrame.classList.remove('d-flex');
                return;
            }

            logoPreview.src = URL.createObjectURL(file);
            logoPreviewFrame.classList.remove('d-none');
            logoPreviewFrame.classList.add('d-flex');
        });

        createCompanyForm.addEventListener('submit', function (event) {
            if (creationConfirmed) {
                return;
            }

            event.preventDefault();
            updateConfirmation();
            confirmationModal.show();
        });

        confirmCreateButton.addEventListener('click', function () {
            creationConfirmed = true;
            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Creating company…';
            confirmationModal.hide();
            createCompanyForm.requestSubmit();
        });
        updateLeadSourceDetails();
        updatePlans(true);
    });
</script>
@endpush
