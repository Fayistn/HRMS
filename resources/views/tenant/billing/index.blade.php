@extends('tenant.layouts.app')
@section('title', 'Subscription & Billing')
@section('content')
@php($money = \App\Services\Landlord\BillingMoney::class)
<div class="mb-4"><h2>Subscription & Billing</h2><p class="text-secondary">Choose employee capacity and review your payments. Automatic renewal is off.</p></div>
@if(!$settings->live_enabled)<div class="alert alert-info">Billing setup is in progress. You can try the test workflow. <strong>Do not transfer money for a test request.</strong></div>@endif
@if(in_array($tenant->status, ['suspended', 'terminated']))<div class="alert alert-danger">Company access is {{ $tenant->status }}. Paying does not remove this restriction. Contact Super Admin for a separate access review.</div>@endif
@if(!$subscription->billing_managed_at)<div class="alert alert-light border">Your existing agreement remains in place. A verified real renewal will move it to the new billing workflow.</div>@endif
@if($subscription->plan && !$subscription->plan->is_active)<div class="alert alert-light border"><i class="bi bi-shield-check text-success me-1"></i> Your plan is closed to new subscriptions. Your access and saved agreement continue, including renewals and licence changes.</div>@endif
<div class="row g-3 mb-4">
    @foreach([($subscription->billing_managed_at ? 'Purchased licences' : 'Allocated licences') => $subscription->allocated_users ?? 'Legacy limit', 'Used places' => $usage, 'Available places' => $subscription->allocated_users === null ? '—' : max(0, $subscription->allocated_users - $usage), 'Status' => ($subscription->status === 'trialing' ? 'Trial' : ($subscription->billing_managed_at && !$subscription->expires_at?->isFuture() && $subscription->grace_ends_at?->isFuture() ? 'Grace period' : ucfirst($subscription->status)))] as $label => $value)
        <div class="col-6 col-lg-3"><div class="card-custom h-100 mb-0"><div class="text-secondary small">{{ $label }}</div><div class="h4 mt-2 mb-0">{{ $value }}</div></div></div>
    @endforeach
</div>
<div class="card-custom"><div class="row g-3">
    <div class="col-md-4"><span class="text-secondary">Current plan</span><div class="fw-semibold">{{ $subscription->plan?->name }}</div><div>{{ $subscription->billing_cycle ? ucfirst($subscription->billing_cycle) : 'Billing period not configured' }}</div></div>
    <div class="col-md-4"><span class="text-secondary">Agreed price per user</span><div>{{ $money::format($subscription->per_user_monthly, $subscription->billing_currency ?? $tenant->currency) }}/month</div><div>{{ $money::format($subscription->per_user_yearly, $subscription->billing_currency ?? $tenant->currency) }}/year</div><small class="text-secondary">Prices include applicable taxes.</small></div>
    <div class="col-md-4"><span class="text-secondary">{{ $subscription->status === 'trialing' ? 'Trial ends' : 'Renewal due' }}</span><div>{{ ($subscription->status === 'trialing' ? $subscription->trial_ends_at : $subscription->expires_at)?->timezone($tenant->timezone)->format('d M Y, h:i A') ?? 'Not configured' }}</div><small class="text-secondary">{{ $tenant->timezone }}</small><div class="mt-1">Grace ends: {{ $subscription->grace_ends_at?->timezone($tenant->timezone)->format('d M Y, h:i A') ?? '—' }}</div>@if($subscription->access_extended_until?->isFuture())<div class="small text-info mt-1">Support access until {{ $subscription->access_extended_until->timezone($tenant->timezone)->format('d M Y, h:i A') }} (no payment recorded)</div>@endif</div>
</div></div>
<div class="card-custom"><div class="d-flex flex-wrap justify-content-between gap-3"><div><span class="text-secondary">Next full renewal amount</span><div class="h4 mb-0">{{ $subscription->billing_cycle && $subscription->allocated_users ? $money::format($subscription->billing_cycle === 'monthly' ? $subscription->price_monthly : $subscription->price_yearly, $subscription->billing_currency) : 'Review a payment request to choose a period' }}</div></div><div class="small text-secondary">Based on the current saved agreement. Scheduled changes and future paid periods are shown separately.<br>No automatic debit. Renewal requires verified manual payment.</div></div></div>
@foreach($reminders as $reminder)<div class="alert alert-warning">Renewal reminder: your paid access ends {{ \Carbon\Carbon::parse($reminder->details['paid_through'])->timezone($tenant->timezone)->format('d M Y, h:i A') }}. Submit your renewal payment for verification.</div>@endforeach
<div class="card-custom"><h5>Renew or add licences</h5><p class="text-secondary small">Review a saved payment request before paying. Additional licences cover the remaining paid time. Prices and renewal dates are shown before submission.</p>
<form method="POST" action="{{ route('tenant.billing.prepare') }}">@csrf
    <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
    <div class="row g-3">
        <div class="col-md-4"><label class="form-label" for="billing-purpose">Action</label><select id="billing-purpose" name="purpose" class="form-select"><option value="renew">Renew subscription / first purchase</option><option value="add" @disabled(!$subscription->billing_managed_at || !$subscription->isValid() || $subscription->cancel_at_period_end)>Add licences</option></select></div>
        <div class="col-md-4"><label class="form-label" for="billing-plan">Plan</label><select id="billing-plan" name="plan_price_id" class="form-select" required>@foreach($prices as $price)
            @php($ownPrice = $price->id === $subscription->plan_price_id)
            <option value="{{ $price->id }}" @selected($ownPrice)>{{ $price->plan?->name }}{{ !$price->plan?->is_active ? ' (current plan — existing subscribers)' : '' }} · {{ $money::format($ownPrice ? ($subscription->per_user_monthly ?? $price->per_user_monthly) : $price->per_user_monthly, $price->currency) }}/user/month · {{ $money::format($ownPrice ? ($subscription->per_user_yearly ?? $price->per_user_yearly) : $price->per_user_yearly, $price->currency) }}/user/year</option>
        @endforeach</select></div>
        <div class="col-md-4"><label class="form-label" for="billing-cycle">Billing period</label><select id="billing-cycle" name="billing_cycle" class="form-select"><option value="monthly" @selected($subscription->billing_cycle !== 'yearly')>Monthly</option><option value="yearly" @selected($subscription->billing_cycle === 'yearly')>Yearly</option></select></div>
        <div class="col-md-4"><label class="form-label" for="billing-quantity">Number of licences</label><input id="billing-quantity" name="quantity" type="number" min="1" max="100000" class="form-control" value="{{ max(1, $subscription->allocated_users ?? $usage) }}" required><small class="text-secondary">For Add licences, enter the extra quantity.</small></div>
        <div class="col-md-4"><label class="form-label" for="billing-mode">Payment mode</label><select id="billing-mode" name="is_test" class="form-select"><option value="1">Test — no money transfer</option><option value="0" @disabled(!$settings->live_enabled)>Real payment</option></select></div>
        <div class="col-md-4"><label class="form-label" for="billing-test-rate">Fictional unit price (test only)</label><input id="billing-test-rate" name="test_rate" class="form-control" inputmode="decimal" placeholder="For example, 50.00"><small class="text-secondary">Optional when a saved price is available. Never used for real payments.</small></div>
    </div><button class="btn btn-primary mt-3">Review payment request</button>
</form></div>
<div class="card-custom"><h5>Changes for the next renewal</h5><p class="small text-secondary">Reductions and plan changes take effect with the corresponding paid renewal. No employees are removed automatically.</p>
@foreach($futurePeriods as $period)<div class="alert alert-light border">Already paid: {{ $period->agreement['plan_name'] }} · {{ $period->quantity }} licences · {{ $period->starts_at->timezone($tenant->timezone)->format('d M Y') }} to {{ $period->ends_at->timezone($tenant->timezone)->format('d M Y') }}. Next full period: {{ $money::format($money::decimal($period->agreement['unit_minor'] * $period->quantity, $period->agreement['currency']), $period->agreement['currency']) }}.</div>@endforeach
@foreach($changes as $change)<div class="d-flex flex-wrap justify-content-between gap-2 mb-3"><span>{{ ucfirst($change->kind) }} {{ $change->quantity ? 'to '.$change->quantity.' licences' : '' }} · {{ $change->effective_at->timezone($tenant->timezone)->format('d M Y') }} {{ $change->plan_price_id ? '· Price #'.$change->plan_price_id : '' }}</span>@if($change->status === 'pending')<form action="{{ route('tenant.billing.cancel', $change) }}" method="POST">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-secondary">Cancel this change</button></form>@else<span class="badge bg-success align-self-start">Paid for next period</span>@endif</div>@endforeach
<form action="{{ route('tenant.billing.schedule') }}" method="POST">@csrf<div class="row g-3">
    <div class="col-md-4"><label class="form-label" for="change-kind">Change</label><select class="form-select" name="kind" id="change-kind"><option value="reduce">Reduce licences</option><option value="plan">Change plan</option><option value="cancel">Cancel renewal</option></select></div>
    <div class="col-md-3"><label class="form-label" for="change-quantity">New licence quantity</label><input class="form-control" name="quantity" id="change-quantity" type="number" min="1" max="100000" placeholder="For reduction"></div>
    <div class="col-md-5"><label class="form-label" for="change-plan">New plan</label><select class="form-select" name="plan_price_id" id="change-plan">@foreach($prices->filter(fn ($price) => $price->plan?->is_active) as $price)<option value="{{ $price->id }}">{{ $price->plan?->name }}</option>@endforeach</select></div>
</div><button @disabled(!$subscription->billing_managed_at || !$subscription->expires_at?->isFuture()) class="btn btn-outline-secondary mt-3 confirm-action" data-confirm-title="Schedule subscription change?" data-confirm-text="This applies at the next renewal. Cancellation stops renewal reminders. The seven-day paid-subscription grace period still applies.">Schedule change</button></form></div>
<div class="card-custom"><h5>Invoices & payment requests</h5><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Reference</th><th>Created</th><th>Total</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($invoices as $invoice)<tr><td>{{ $invoice->invoice_number }} @if($invoice->is_test)<span class="badge bg-secondary">Test</span>@endif</td><td>{{ $invoice->created_at->format('d M Y') }}</td><td>{{ $money::format($invoice->amount, $invoice->currency) }}</td><td>{{ ucfirst(str_replace('_', ' ', $invoice->billing_state ?? $invoice->status)) }}</td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('tenant.billing.invoice', $invoice) }}">View details</a></td></tr>@empty<tr><td colspan="5" class="text-secondary">No payment requests yet.</td></tr>@endforelse
</tbody></table></div>{{ $invoices->links() }}</div>
@endsection
@push('scripts')
<script>
$(function () {
    $('#billing-purpose').on('change', function () {
        const adding = this.value === 'add';
        $('#billing-quantity').val(adding ? 1 : @json(max(1, $subscription->allocated_users ?? $usage)));
        $('label[for="billing-quantity"]').text(adding ? 'Extra licences to purchase' : 'Total licences for renewal');
        if (adding) {
            $('#billing-plan').val(@json($subscription->plan_price_id));
            $('#billing-cycle').val(@json($subscription->billing_cycle ?? 'monthly'));
        }
    });
    function changeFields() {
        const kind = $('#change-kind').val();
        $('#change-quantity').prop('disabled', kind !== 'reduce').prop('required', kind === 'reduce').closest('[class*="col-"]').toggle(kind === 'reduce');
        $('#change-plan').prop('disabled', kind !== 'plan').prop('required', kind === 'plan').closest('[class*="col-"]').toggle(kind === 'plan');
    }
    $('#change-kind').on('change', changeFields);
    changeFields();
    $('#billing-mode').on('change', function () { $('#billing-test-rate').prop('disabled', this.value === '0'); });
});
</script>
@endpush
