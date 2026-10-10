@extends('tenant.layouts.app')

@section('title', 'My Asset - ' . $asset->asset_code)

@section('content')
<div class="d-flex flex-wrap align-items-center gap-3 mb-4">
    <a href="{{ route('tenant.assets.index') }}" class="btn btn-light border" aria-label="Back to My Assets"><i class="bi bi-arrow-left"></i></a>
    <div>
        <h3 class="fw-bold mb-1">{{ $asset->name }}</h3>
        <p class="text-secondary mb-0">Assigned to you · <span class="font-monospace">{{ $asset->asset_code }}</span></p>
    </div>
</div>
<div class="card-custom p-4 shadow-sm border">
    <h5 class="fw-bold mb-4">Equipment details</h5>
    <dl class="row g-3 mb-0">
        <div class="col-12 col-sm-6"><dt class="text-secondary small fw-normal">Category</dt><dd class="mb-0">{{ $asset->category_label }}</dd></div>
        <div class="col-12 col-sm-6"><dt class="text-secondary small fw-normal">Assigned on</dt><dd class="mb-0">{{ $asset->assigned_date?->format('d M Y') ?? '—' }}</dd></div>
        <div class="col-12 col-sm-6"><dt class="text-secondary small fw-normal">Brand</dt><dd class="mb-0">{{ $asset->brand ?? '—' }}</dd></div>
        <div class="col-12 col-sm-6"><dt class="text-secondary small fw-normal">Model</dt><dd class="mb-0">{{ $asset->model ?? '—' }}</dd></div>
        <div class="col-12"><dt class="text-secondary small fw-normal">Serial number</dt><dd class="mb-0 font-monospace">{{ $asset->serial_number ?? '—' }}</dd></div>
    </dl>
</div>
@endsection
