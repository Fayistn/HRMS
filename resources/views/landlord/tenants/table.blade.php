<div class="table-responsive">
<table class="table mb-0"><thead><tr><th>Company</th><th>Primary contact</th><th>Workspace status</th><th>Subscription</th><th>Access ends</th><th>Action</th></tr></thead><tbody>
@forelse($tenants as $company)
@php($subscription = $company->subscription)
<tr><td><div class="fw-semibold">{{ $company->company_name }}</div><div class="small text-muted">{{ $company->slug }} · {{ $company->country }}</div></td>
<td>{{ $company->contact_name ?: 'Not recorded' }}<div class="small text-muted">{{ $company->contact_phone ?: $company->contact_email }}</div></td>
<td>{{ ucfirst($company->status) }}</td>
<td>{{ $subscription ? ucfirst(str_replace('_',' ', $subscription->status)) : 'Not set' }}
@if($subscription && !$subscription->isValid())<div class="small text-danger">No subscription access</div>@endif</td>
<td>{{ ($subscription?->status === 'trialing' ? $subscription->trial_ends_at : $subscription?->expires_at)?->format('d M Y') ?? 'Not set' }}</td>
<td><a class="btn btn-sm btn-outline-primary" href="{{ route('landlord.tenants.show', $company) }}">Manage</a></td></tr>
@empty<tr><td colspan="6" class="p-4 text-muted">No companies match this view.</td></tr>@endforelse
</tbody></table></div>
