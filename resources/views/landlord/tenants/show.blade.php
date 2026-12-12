@extends('landlord.layouts.app')
@section('title', $tenant->company_name.' — V1')
@section('content')
<a href="{{ route('landlord.tenants.index') }}" class="d-inline-block mb-3">← Companies</a>
<div class="d-flex flex-wrap justify-content-between gap-3 mb-4"><div class="d-flex align-items-center gap-3">@if($tenant->logo_url)<img src="{{ $tenant->logo_url }}" alt="{{ $tenant->company_name }} logo" class="border rounded-3 bg-white p-1" style="width:64px;height:64px;object-fit:contain;">@endif<div><h1 class="h3 fw-bold">{{ $tenant->company_name }}</h1><p class="text-muted mb-0">{{ $tenant->slug }} · {{ $tenant->country }} · {{ $tenant->currency }}</p></div></div><div class="d-flex flex-wrap align-items-start gap-2"><a href="{{ route('landlord.tenants.edit', $tenant) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-pencil-square me-1"></i>Edit company details</a><span class="badge badge-subtle-primary">{{ ucfirst($tenant->status) }}</span></div></div>
<div class="row g-4">
<div class="col-lg-5"><div class="card p-4 h-100"><h2 class="h5">Company & access</h2><div class="mb-3"><div class="small text-uppercase text-muted fw-semibold">Company domain</div><a class="fw-semibold text-break" href="{{ route('tenant.login', ['tenant_slug' => $tenant->slug]) }}" target="_blank" rel="noopener noreferrer">{{ $tenant->slug }}.{{ config('tenancy.base_domain') }} <i class="bi bi-box-arrow-up-right small ms-1" aria-hidden="true"></i></a><div class="small text-muted">Opens the company login page in a new tab.</div></div><div class="mb-3"><div class="small text-uppercase text-muted fw-semibold">Primary contact</div><p class="fw-semibold mb-0">{{ $tenant->contact_name ?: 'Not recorded' }}</p><p class="small text-muted mb-2">{{ $tenant->contact_designation ?: 'Designation not recorded' }}</p><p class="mb-1">{{ $tenant->contact_email }}</p><p class="text-muted mb-0">{{ $tenant->contact_phone ?: 'No phone recorded' }}</p></div><div class="mb-3"><div class="small text-uppercase text-muted fw-semibold">Customer source</div><p class="mb-0">{{ $tenant->lead_source?->label() ?? 'Not recorded' }}</p>@if($tenant->lead_source_details)<p class="small text-muted mb-0">{{ $tenant->lead_source_details }}</p>@endif</div>
@if($tenant->status === 'pending')
<p class="text-muted">This company is awaiting setup. Approval creates its workspace and starts its trial.</p><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#approveTenantModal">Set up workspace</button>
@elseif($tenant->status === 'active')
<button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#suspendTenantModal">Suspend access</button>
@elseif($tenant->status === 'suspended')
<p class="text-muted">Company access is suspended. Its subscription must be valid before reactivation.</p><form method="POST" action="{{ route('landlord.tenants.status', $tenant) }}">@csrf<input type="hidden" name="status" value="active"><button type="submit" class="btn btn-primary confirm-action" data-confirm-title="Reactivate this company?" data-confirm-text="Users will regain access if the subscription is valid.">Reactivate access</button></form>
@else<p class="text-muted">This workspace is terminated.</p>@endif
<p class="small text-muted mt-3 mb-0">Company status and subscription dates both control access.</p>
</div></div>
<div class="col-lg-7"><div class="card p-4 h-100"><h2 class="h5">Trial & subscription</h2>
@if($tenant->subscription)
@php
    $subscription = $tenant->subscription;
@endphp
<dl class="row mb-3"><dt class="col-sm-5">Status</dt><dd class="col-sm-7">{{ ucfirst(str_replace('_',' ',$subscription->status)) }}</dd><dt class="col-sm-5">Current plan</dt><dd class="col-sm-7">{{ $subscription->plan?->name ?? 'Not set' }}</dd><dt class="col-sm-5">Allocated users</dt><dd class="col-sm-7">{{ $subscription->allocated_users ?? 'Legacy allocation' }}</dd><dt class="col-sm-5">Used licences</dt><dd class="col-sm-7">{{ $usedUsers ?? 'Unavailable' }}</dd><dt class="col-sm-5">Available to create</dt><dd class="col-sm-7">{{ $subscription->allocated_users !== null && $usedUsers !== null ? max(0, $subscription->allocated_users - $usedUsers) : 'Set an allocation' }}</dd><dt class="col-sm-5">Monthly total</dt><dd class="col-sm-7">{{ $subscription->billing_currency }} {{ number_format((float) $subscription->price_monthly, \App\Services\Landlord\BillingMoney::decimals($subscription->billing_currency ?? $tenant->currency)) }}</dd><dt class="col-sm-5">Yearly total</dt><dd class="col-sm-7">{{ $subscription->billing_currency }} {{ number_format((float) $subscription->price_yearly, \App\Services\Landlord\BillingMoney::decimals($subscription->billing_currency ?? $tenant->currency)) }}</dd><dt class="col-sm-5">Additional trial granted</dt><dd class="col-sm-7">{{ $subscription->additional_trial_days }} {{ Str::plural('day', $subscription->additional_trial_days) }}</dd><dt class="col-sm-5">Access starts</dt><dd class="col-sm-7">{{ $subscription->starts_at?->format('d M Y') ?? 'Not started' }}</dd><dt class="col-sm-5">{{ $subscription->status === 'trialing' ? 'Trial ends' : 'Paid access ends' }}</dt><dd class="col-sm-7">{{ ($subscription->status === 'trialing' ? $subscription->trial_ends_at : $subscription->expires_at)?->format('d M Y') ?? 'Not set' }}</dd></dl>
@if($subscription->per_user_monthly !== null && $subscription->per_user_yearly !== null)
<p class="small text-muted">Agreed rate: {{ $subscription->billing_currency }} {{ number_format((float) $subscription->per_user_monthly, \App\Services\Landlord\BillingMoney::decimals($subscription->billing_currency ?? $tenant->currency)) }} per user/month or {{ $subscription->billing_currency }} {{ number_format((float) $subscription->per_user_yearly, \App\Services\Landlord\BillingMoney::decimals($subscription->billing_currency ?? $tenant->currency)) }} per user/year.</p>
@endif
<p class="{{ $subscription->isValid() ? 'text-success' : 'text-danger' }}">{{ $subscription->isValid() ? 'Subscription permits access. Company must also be active.' : 'Subscription does not currently permit access.' }}</p>
@if(!$subscription->billing_managed_at)<button class="btn btn-primary align-self-start" data-bs-toggle="modal" data-bs-target="#subscriptionModal">Manage Subscription</button>@else<a class="btn btn-outline-primary align-self-start" href="{{ route('landlord.billing.index') }}">Review subscription payments</a>@endif<p class="small text-muted mt-3 mb-0">Changing allocated users keeps this company's agreed rate. Changing plans uses the new plan's current rate. No payment is collected here.</p>
@else<p class="text-muted">No subscription record exists. Complete company setup first.</p>@endif
</div></div>
</div>
@if($tenant->subscription)
<div class="card p-4 mt-4"><h2 class="h5">Billing agreement & payment history</h2>
<p class="text-secondary">{{ $subscription->billing_managed_at ? 'Managed billing agreement' : 'Legacy agreement — review before migration' }} · Automatic collection is off.</p>
<div class="row g-3 mb-3"><div class="col-md-4">Billing period: {{ ucfirst($subscription->billing_cycle ?? 'Not configured') }}</div><div class="col-md-4">Grace ends: {{ $subscription->grace_ends_at?->format('d M Y h:i A') ?? 'Not configured' }}</div><div class="col-md-4">Support extension: {{ $subscription->access_extended_until?->format('d M Y h:i A') ?? 'None' }}</div></div>
@if($usedUsers !== null && $subscription->allocated_users !== null && $usedUsers > $subscription->allocated_users)<div class="alert alert-warning">Licence review required: usage exceeds the saved allocation. No employees were archived.</div>@endif
@foreach($billingChanges as $change)<p class="small">Scheduled {{ $change->kind }} {{ $change->quantity }} · {{ $change->effective_at->format('d M Y') }}</p>@endforeach
<div class="table-responsive"><table class="table"><thead><tr><th>Request</th><th>Created</th><th>Amount</th><th>Status</th><th></th></tr></thead><tbody>@forelse($tenant->invoices as $invoice)<tr><td>{{ $invoice->invoice_number }} @if($invoice->is_test)<span class="badge bg-secondary">Test</span>@endif</td><td>{{ $invoice->created_at->format('d M Y') }}</td><td>{{ \App\Services\Landlord\BillingMoney::format($invoice->amount, $invoice->currency) }}</td><td>{{ $invoice->billing_state ?? $invoice->status }}</td><td><a href="{{ route('landlord.billing.invoice', $invoice) }}">Details</a></td></tr>@empty<tr><td colspan="5" class="text-secondary">No invoices recorded. An active status is not evidence of a payment.</td></tr>@endforelse</tbody></table></div>
<button class="btn btn-outline-secondary align-self-start" data-bs-toggle="collapse" data-bs-target="#support-access" @disabled($tenant->status === 'pending')>Extend access without payment</button>
<form id="support-access" class="collapse mt-3" method="POST" action="{{ route('landlord.billing.extend', $tenant) }}">@csrf<div class="row g-3"><div class="col-md-4"><label class="form-label" for="support-until">Access until</label><input type="date" id="support-until" name="until" class="form-control" min="{{ now()->addDay()->toDateString() }}" required></div><div class="col-md-8"><label class="form-label" for="support-reason">Reason</label><input id="support-reason" name="reason" class="form-control" minlength="5" maxlength="1000" required></div></div><button class="btn btn-primary mt-3">Save audited extension</button><p class="text-secondary small mt-2">Does not create a payment, change paid-through dates, or remove company suspension. For a trial, this explicitly updates the trial end date.</p></form>
<details class="mt-3"><summary>Billing activity</summary><ul class="small mt-2">@foreach($billingEvents as $event)<li>{{ $event->created_at->format('d M Y h:i A') }} · {{ str_replace('_', ' ', $event->kind) }} · User {{ $event->details['landlord_user_id'] ?? $event->details['tenant_user_id'] ?? 'system' }}</li>@endforeach</ul></details>
</div>
@endif
<details class="card p-3 mt-4" aria-labelledby="companyActivityHeading">
    <summary class="fw-semibold" id="companyActivityHeading">
        Company lifecycle log
        <span class="badge text-bg-light border ms-2">{{ $tenant->activityLogs->count() }} {{ Str::plural('event', $tenant->activityLogs->count()) }}</span>
    </summary>
    <div class="pt-3">
        <p class="small text-muted mb-2">Creation, trial, access, plan, and subscription history. Newest events appear first.</p>
        <div class="list-group list-group-flush">
            @forelse($tenant->activityLogs as $activity)
                @php
                    $badgeClass = match($activity->event_type) {
                        'trial_started', 'workspace_activated', 'subscription_period_started', 'company_reactivated' => 'text-bg-success',
                        'trial_ended', 'subscription_period_ended', 'company_suspended', 'subscription_cancelled' => 'text-bg-danger',
                        'subscription_renewed', 'trial_adjusted', 'plan_changed' => 'text-bg-warning',
                        default => 'text-bg-primary',
                    };
                    $previousStatus = data_get($activity->metadata, 'previous_status');
                    $newStatus = data_get($activity->metadata, 'new_status');
                @endphp
                <article class="list-group-item px-0 py-3">
                    <div class="d-flex flex-column flex-md-row justify-content-between gap-2">
                        <div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <span class="badge {{ $badgeClass }}">{{ str($activity->event_type)->replace('_', ' ')->title() }}</span>
                                <h3 class="h6 fw-bold mb-0">{{ $activity->title }}</h3>
                            </div>
                            @if($activity->description)<p class="small text-muted mb-1">{{ $activity->description }}</p>@endif
                            @if($previousStatus && $newStatus)
                                <div class="d-flex flex-wrap align-items-center gap-2 small mb-1" aria-label="Status changed from {{ $previousStatus }} to {{ $newStatus }}">
                                    <span class="text-muted fw-semibold">Status:</span>
                                    @if($previousStatus === $newStatus)
                                        <span class="badge text-bg-light border text-dark">{{ str($newStatus)->replace('_', ' ')->title() }}</span>
                                        <span class="text-muted">unchanged</span>
                                    @else
                                        <span class="badge text-bg-light border text-dark">{{ str($previousStatus)->replace('_', ' ')->title() }}</span>
                                        <i class="bi bi-arrow-right text-muted" aria-hidden="true"></i>
                                        <span class="badge text-bg-light border text-dark">{{ str($newStatus)->replace('_', ' ')->title() }}</span>
                                    @endif
                                </div>
                            @endif
                            <div class="small text-muted">Recorded by {{ $activity->actor?->name ?? 'System' }}</div>
                        </div>
                        <time class="small text-muted text-md-end text-nowrap" datetime="{{ $activity->occurred_at->toISOString() }}">
                            {{ $activity->occurred_at->timezone($tenant->timezone ?: 'UTC')->format('d M Y, h:i A') }}
                            <span class="d-block">{{ $tenant->timezone ?: 'UTC' }}</span>
                        </time>
                    </div>
                </article>
            @empty
                <div class="text-center text-muted py-4">No lifecycle events have been recorded yet.</div>
            @endforelse
        </div>
    </div>
</details>
<details class="card p-3 mt-4"><summary class="fw-semibold">Technical details</summary><dl class="row mt-3 mb-0"><dt class="col-sm-4">Database</dt><dd class="col-sm-8 text-break">{{ $tenant->database_name ?: 'Not provisioned' }}</dd><dt class="col-sm-4">Timezone</dt><dd class="col-sm-8">{{ $tenant->timezone }}</dd></dl></details>

@if($tenant->status === 'pending')
<div class="modal fade" id="approveTenantModal" tabindex="-1" aria-labelledby="approveTenantModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('landlord.tenants.approve', $tenant) }}" class="modal-content border-0 shadow">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="approveTenantModalLabel">Approve & Provision {{ $tenant->company_name }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info small d-flex gap-2" role="alert">
                    <i class="bi bi-info-circle-fill mt-1"></i>
                    <span>This creates the isolated workspace database and its first Company Admin account. Choose a password you can deliver to the client through a secure channel.</span>
                </div>
                <div class="mb-3">
                    <label for="admin-account-type" class="form-label fw-semibold">First Company Admin account</label>
                    <select id="admin-account-type" name="admin_account_type" class="form-select mb-2" required><option value="administration" @selected(old('admin_account_type', 'administration') === 'administration')>Administration account — no employee record</option><option value="employee" @selected(old('admin_account_type') === 'employee')>Employee with ESS account</option></select>
                    <p class="form-text">Each choice uses one licence. Choose Administration for an owner or administrator who is not an employee.</p>
                    <label for="initial_admin_password" class="form-label fw-semibold">Initial Company Admin Password</label>
                    <input type="password" class="form-control @error('initial_admin_password') is-invalid @enderror" id="initial_admin_password" name="initial_admin_password" autocomplete="new-password" required minlength="12">
                    @error('initial_admin_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="initial_admin_password_confirmation" class="form-label fw-semibold">Confirm Password</label>
                    <input type="password" class="form-control" id="initial_admin_password_confirmation" name="initial_admin_password_confirmation" autocomplete="new-password" required minlength="12">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success"><i class="bi bi-check-circle-fill me-1"></i> Approve & Provision</button>
            </div>
        </form>
    </div>
</div>
@endif

@if($tenant->status === 'active')
<div class="modal fade" id="suspendTenantModal" tabindex="-1" aria-labelledby="suspendTenantModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('landlord.tenants.status', $tenant) }}" class="modal-content border-0 shadow">
            @csrf
            <input type="hidden" name="status" value="suspended">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="suspendTenantModalLabel">Suspend company access?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning small">Users at this company will lose access. Their records will remain stored.</div>
                <label for="suspension_reason" class="form-label fw-semibold">Reason for suspension <span class="required-field-marker" aria-hidden="true">*</span></label>
                <textarea class="form-control @error('suspension_reason') is-invalid @enderror" id="suspension_reason" name="suspension_reason" rows="4" maxlength="1000" required placeholder="Explain why access is being suspended">{{ old('suspension_reason') }}</textarea>
                @error('suspension_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">This reason will be saved in the company lifecycle log.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Suspend access</button>
            </div>
        </form>
    </div>
</div>
@endif

<div class="modal fade" id="subscriptionModal" tabindex="-1" aria-labelledby="subscriptionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('landlord.tenants.subscription.update', $tenant) }}" class="modal-content border-0 shadow">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="subscriptionModalLabel">Manage Subscription</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info small">
                    Subscription access is evaluated from its status and dates. Past-due subscriptions retain access only until their expiry date; expired and cancelled subscriptions are blocked.
                </div>
                <div class="mb-3">
                    <label for="subscription_plan_price_id" class="form-label fw-semibold">Plan</label>
                    <select id="subscription_plan_price_id" name="plan_price_id" class="form-select @error('plan_price_id') is-invalid @enderror" required>
                        @foreach($planPrices as $planPrice)
                            @php($usesAgreedRate = $planPrice->id === $subscription->plan_price_id && $subscription->per_user_monthly !== null)
                            <option value="{{ $planPrice->id }}" @selected((int) old('plan_price_id', $tenant->subscription?->plan_price_id) === $planPrice->id)>
                                {{ $planPrice->plan?->name }} — {{ $usesAgreedRate ? $subscription->billing_currency : $planPrice->currency }} {{ number_format((float) ($usesAgreedRate ? $subscription->per_user_monthly : $planPrice->per_user_monthly), \App\Services\Landlord\BillingMoney::decimals($usesAgreedRate ? $subscription->billing_currency : $planPrice->currency)) }}/user/month, {{ number_format((float) ($usesAgreedRate ? $subscription->per_user_yearly : $planPrice->per_user_yearly), \App\Services\Landlord\BillingMoney::decimals($usesAgreedRate ? $subscription->billing_currency : $planPrice->currency)) }}/user/year {{ $usesAgreedRate ? '(agreed rate)' : '(current rate)' }}
                            </option>
                        @endforeach
                    </select>
                    @error('plan_price_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Only plans priced for {{ $tenant->country }} are available.</div>
                </div>
                <div class="mb-3">
                    <label for="subscription_allocated_users" class="form-label fw-semibold">Allocated users</label>
                    <input id="subscription_allocated_users" name="allocated_users" type="number" min="1" max="100000" step="1" value="{{ old('allocated_users', $subscription->allocated_users) }}" class="form-control @error('allocated_users') is-invalid @enderror" {{ $subscription->allocated_users !== null ? 'required' : '' }}>
                    @error('allocated_users')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Count active employees, including the Company Admin. The allocation cannot be less than the number already active. Changing seats on the current plan keeps its agreed rate. For a legacy subscription, enter a number to move it to per-user pricing.</div>
                </div>
                <div class="mb-3">
                    <label for="subscription_status" class="form-label fw-semibold">Subscription status</label>
                    <select id="subscription_status" name="status" class="form-select @error('status') is-invalid @enderror" required>
                        @foreach(['trialing' => 'Trialing', 'active' => 'Active', 'past_due' => 'Past Due', 'expired' => 'Expired', 'cancelled' => 'Cancelled'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', $tenant->subscription?->status) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3" id="cancellationReasonField">
                    <label for="cancellation_reason" class="form-label fw-semibold">Cancellation reason <span class="required-field-marker" aria-hidden="true">*</span></label>
                    <textarea id="cancellation_reason" name="cancellation_reason" class="form-control @error('cancellation_reason') is-invalid @enderror" rows="4" maxlength="1000" placeholder="Explain why this subscription is being cancelled">{{ old('cancellation_reason') }}</textarea>
                    @error('cancellation_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">This reason will be saved permanently in the company lifecycle log.</div>
                </div>
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label for="subscription_starts_at" class="form-label fw-semibold">Access starts</label>
                        <input id="subscription_starts_at" type="date" name="starts_at" class="form-control @error('starts_at') is-invalid @enderror" value="{{ old('starts_at', $tenant->subscription?->starts_at?->toDateString()) }}">
                        @error('starts_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="subscription_expires_at" class="form-label fw-semibold">Paid access ends</label>
                        <input id="subscription_expires_at" type="date" name="expires_at" class="form-control @error('expires_at') is-invalid @enderror" value="{{ old('expires_at', $tenant->subscription?->expires_at?->toDateString()) }}">
                        @error('expires_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12" id="trialEndField">
                        <label for="subscription_trial_ends_at" class="form-label fw-semibold">Trial ends</label>
                        <input id="subscription_trial_ends_at" type="date" name="trial_ends_at" class="form-control @error('trial_ends_at') is-invalid @enderror" value="{{ old('trial_ends_at', $tenant->subscription?->trial_ends_at?->toDateString()) }}">
                        @error('trial_ends_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
            <div class="px-3 pb-3"><label class="form-label" for="administrative-reason">Reason for access extension</label><input id="administrative-reason" name="administrative_reason" class="form-control" minlength="5" maxlength="1000"><small class="text-secondary">Required when extending trial or subscription dates. No payment is recorded here.</small></div>
<div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save access dates and status</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const statusField = document.getElementById('subscription_status');
        const trialField = document.getElementById('trialEndField');
        const cancellationReasonField = document.getElementById('cancellationReasonField');
        const cancellationReasonInput = document.getElementById('cancellation_reason');

        function toggleStatusFields() {
            if (statusField && trialField) {
                trialField.classList.toggle('d-none', statusField.value !== 'trialing');
            }

            if (statusField && cancellationReasonField && cancellationReasonInput) {
                const isCancelled = statusField.value === 'cancelled';
                cancellationReasonField.classList.toggle('d-none', ! isCancelled);
                cancellationReasonInput.required = isCancelled;
            }
        }

        statusField?.addEventListener('change', toggleStatusFields);
        toggleStatusFields();

        @if($tenant->status === 'active' && $errors->has('suspension_reason'))
            new bootstrap.Modal(document.getElementById('suspendTenantModal')).show();
        @elseif($tenant->status === 'pending' && $errors->has('initial_admin_password'))
            new bootstrap.Modal(document.getElementById('approveTenantModal')).show();
        @elseif($errors->hasAny(['plan_price_id', 'allocated_users', 'status', 'cancellation_reason', 'starts_at', 'expires_at', 'trial_ends_at']))
            new bootstrap.Modal(document.getElementById('subscriptionModal')).show();
        @endif
    });
</script>
@endpush
