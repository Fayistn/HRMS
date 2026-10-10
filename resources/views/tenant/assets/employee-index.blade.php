@extends('tenant.layouts.app')

@section('title', 'My Assets')

@section('content')
<div class="mb-4">
    <h3 class="fw-bold mb-1">My Assets</h3>
    <p class="text-secondary mb-0">Company equipment currently assigned to you.</p>
</div>

<div class="card-custom p-3 mb-4 shadow-sm">
    <form method="GET" action="{{ route('tenant.assets.index') }}" class="d-flex flex-wrap gap-2">
        <input type="search" name="search" value="{{ request('search') }}" class="form-control flex-grow-1 w-auto" placeholder="Search your assets" aria-label="Search your assets">
        <button type="submit" class="btn btn-primary">Search</button>
        @if(request()->anyFilled(['search', 'category', 'status']))
            <a href="{{ route('tenant.assets.index') }}" class="btn btn-light border">Clear filters</a>
        @endif
    </form>
</div>

<div class="card-custom p-0 overflow-hidden shadow-sm">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Asset</th>
                    <th>Category</th>
                    <th>Brand / Model</th>
                    <th>Serial number</th>
                    <th>Assigned on</th>
                    <th class="text-end">Details</th>
                </tr>
            </thead>
            <tbody>
                @forelse($assets as $asset)
                    <tr>
                        <td>
                            <a href="{{ route('tenant.assets.show', $asset) }}" class="fw-semibold text-decoration-none">{{ $asset->name }}</a>
                            <small class="text-muted d-block font-monospace">{{ $asset->asset_code }}</small>
                        </td>
                        <td>{{ $asset->category_label }}</td>
                        <td>{{ trim(($asset->brand ?? '') . ' ' . ($asset->model ?? '')) ?: '—' }}</td>
                        <td class="font-monospace">{{ $asset->serial_number ?? '—' }}</td>
                        <td>{{ $asset->assigned_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-end"><a href="{{ route('tenant.assets.show', $asset) }}" class="btn btn-sm btn-light border">View</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-5 text-secondary">
                            <i class="bi bi-laptop fs-1 text-muted d-block mb-3"></i>
                            {{ request()->anyFilled(['search', 'category', 'status']) ? 'No assigned assets match your filters.' : 'No assets are currently assigned to you.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($assets->hasPages())
        <div class="p-3 border-top">{{ $assets->links() }}</div>
    @endif
</div>
@endsection
