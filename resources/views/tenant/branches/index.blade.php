@extends('tenant.layouts.app')

@section('title', 'Branch Locations')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1">Branch Locations</h3>
        <p class="text-secondary mb-0">Manage your company offices and operational locations.</p>
    </div>
    @if(auth()->user()->hasPermission('create_organization') || auth()->user()->hasPermission('manage_settings'))
    <a href="{{ route('tenant.branches.create') }}" class="btn btn-primary fw-semibold px-4 rounded-3 shadow-sm">
        <i class="bi bi-plus-circle me-1"></i> Add New Branch
    </a>
    @endif
</div>

<div class="card-custom">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Branch Code</th>
                    <th>Branch Name</th>
                    <th>Country / City</th>
                    <th>Timezone</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($branches as $branch)
                <tr>
                    <td>
                        <span class="badge bg-light text-primary border border-primary border-opacity-10 px-3 py-2 fw-bold">
                            {{ $branch->code }}
                        </span>
                    </td>
                    <td>
                        <div class="fw-bold text-dark">{{ $branch->name }}</div>
                        <div class="text-muted small">{{ Str::limit($branch->address, 50) }}</div>
                    </td>
                    <td>
                        <div class="text-dark fw-semibold">{{ $branch->country }}</div>
                        <div class="text-muted small">{{ $branch->city ?? $branch->state ?? 'N/A' }}</div>
                    </td>
                    <td>
                        <code class="text-secondary small">{{ $branch->timezone }}</code>
                    </td>
                    <td>
                        @if($branch->is_active)
                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-10 px-3 py-2 rounded-pill small fw-semibold">
                                Active
                            </span>
                        @else
                            <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-10 px-3 py-2 rounded-pill small fw-semibold">
                                Inactive
                            </span>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="d-flex justify-content-end gap-2">
                            @if(auth()->user()->hasPermission('edit_organization') || auth()->user()->hasPermission('manage_settings'))
                            <a href="{{ route('tenant.branches.edit', $branch) }}" class="btn btn-sm btn-light border" title="Edit">
                                <i class="bi bi-pencil-fill text-secondary"></i>
                            </a>
                            @endif

                            @if(auth()->user()->hasPermission('delete_organization') || auth()->user()->hasPermission('manage_settings'))
                            <form method="POST" action="{{ route('tenant.branches.destroy', $branch) }}" class="d-inline">
                                @csrf
                                @method('DELETE')
                                <button type="button" class="btn btn-sm btn-light border confirm-action" 
                                    data-confirm-title="Delete Branch?"
                                    data-confirm-text="Are you sure you want to delete this branch? This cannot be undone."
                                    data-confirm-icon="warning"
                                    data-confirm-btn="Yes, Delete"
                                    data-confirm-color="#ef4444"
                                    title="Delete">
                                    <i class="bi bi-trash-fill text-danger"></i>
                                </button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="text-center py-5 text-secondary">
                        <i class="bi bi-geo-alt fs-1 text-muted d-block mb-3"></i>
                        No branch locations defined yet.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
