@extends('landlord.layouts.app')
@section('title', 'Overview — V1')
@section('content')
<div class="d-flex flex-wrap justify-content-between gap-3 mb-4">
    <div><span class="badge badge-subtle-primary mb-2">SUPER ADMIN · V1</span><h1 class="h3 fw-bold">Platform Overview</h1><p class="text-muted mb-0">Set up companies and keep their access up to date.</p></div>
    <a class="btn btn-primary align-self-center" href="{{ route('landlord.tenants.create') }}">Add company</a>
</div>
<div class="row g-3 mb-4">
@foreach([
 ['Companies', $totalTenants, route('landlord.tenants.index')],
 ['Companies with access', $activeTenants, route('landlord.tenants.index', ['status'=>'active', 'access'=>'valid'])],
 ['Active trials', $activeTrials, route('landlord.subscriptions.index', ['filter'=>'trialing'])],
 ['Subscriptions needing attention', $needsAttention, route('landlord.subscriptions.index', ['filter'=>'needs_attention'])]
] as [$label, $count, $url])
<div class="col-12 col-sm-6 col-xl-3"><a class="card h-100 p-4 text-decoration-none text-dark" href="{{ $url }}"><span class="text-muted">{{ $label }}</span><strong class="fs-2 mt-2">{{ $count }}</strong></a></div>
@endforeach
</div>
<div class="d-flex flex-wrap gap-2 mb-4">
<a class="btn btn-outline-primary" href="{{ route('landlord.billing.index') }}">Payments to verify: {{ $paymentsPending }}</a>
<a class="btn btn-outline-warning" href="{{ route('landlord.billing.index') }}">In grace: {{ $inGrace }}</a>
<a class="btn btn-outline-primary" href="{{ route('landlord.tenants.index', ['status'=>'pending']) }}">Awaiting setup: {{ $pendingTenants }}</a>
<a class="btn btn-outline-secondary" href="{{ route('landlord.subscriptions.index', ['filter'=>'expiring']) }}">Access ending within 14 days</a>
<a class="btn btn-outline-secondary" href="{{ route('landlord.tenants.index', ['status'=>'suspended']) }}">Suspended: {{ $suspendedTenants }}</a>
</div>
<div class="card"><div class="card-header d-flex flex-wrap justify-content-between gap-2"><h2 class="h5 mb-0">Recently added companies</h2><a href="{{ route('landlord.tenants.index') }}">View all companies</a></div>
@include('landlord.tenants.table', ['tenants'=>$recentTenants])
</div>
@endsection
