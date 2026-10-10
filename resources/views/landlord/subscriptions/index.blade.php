@extends('landlord.layouts.app')
@section('title', 'Trials & subscriptions — V1')
@section('content')
<h1 class="h3 fw-bold">Trials & subscriptions</h1><p class="text-muted">Review upcoming end dates, extend a trial, or update subscription status from the company page. Status updates do not collect payments.</p>
<nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Subscription filters">
@foreach(['all'=>'All companies','trialing'=>'Active trials','expiring'=>'Ending within 14 days','needs_attention'=>'Needs attention'] as $value=>$label)<a class="btn {{ $filter===$value ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('landlord.subscriptions.index', ['filter'=>$value]) }}">{{ $label }}</a>@endforeach
</nav>
@if($filter === 'expiring')
<form method="GET" action="{{ route('landlord.subscriptions.index') }}" class="row g-2 align-items-end justify-content-end mb-3">
    <input type="hidden" name="filter" value="expiring">
    <div class="col-sm-7 col-md-5 col-lg-4">
        <label for="sort" class="form-label fw-semibold">Sort by Access ends</label>
        <select id="sort" name="sort" class="form-select">
            <option value="access_ends_asc" @selected($sort === 'access_ends_asc')>Earliest ending first</option>
            <option value="access_ends_desc" @selected($sort === 'access_ends_desc')>Latest ending first</option>
            <option value="company_asc" @selected($sort === 'company_asc')>Company name A–Z</option>
        </select>
    </div>
    <div class="col-sm-auto">
        <button type="submit" class="btn btn-outline-primary w-100">Apply sorting</button>
    </div>
</form>
@endif
<div class="card">@include('landlord.tenants.table')</div><div class="mt-3">{{ $tenants->links() }}</div>
@endsection
