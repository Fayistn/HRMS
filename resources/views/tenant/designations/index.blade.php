@extends('tenant.layouts.app')

@section('title', 'Designations')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1">Designations</h3>
        <p class="text-secondary mb-0">Manage job roles and corporate titles.</p>
    </div>
    @if(auth()->user()->hasPermission('create_organization') || auth()->user()->hasPermission('manage_settings'))
    <a href="{{ route('tenant.designations.create') }}" class="btn btn-primary fw-semibold px-4 rounded-3 shadow-sm">
        <i class="bi bi-plus-circle me-1"></i> Add New Designation
    </a>
    @endif
</div>

<div class="card-custom">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Job Title</th>
                    <th>Department</th>
                    <th>Branch Location</th>
                    <th>Description</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($designations as $desig)
                <tr>
                    <td>
                        <div class="fw-bold text-dark">{{ $desig->title }}</div>
                    </td>
                    <td>
                        <div class="text-dark fw-semibold">
                            {{ $desig->department->name ?? 'N/A' }}
                        </div>
                    </td>
                    <td>
                        <div class="text-muted small">
                            <i class="bi bi-geo-alt me-1"></i>
                            {{ $desig->department->branch->name ?? 'N/A' }}
                        </div>
                    </td>
                    <td>
                        <span class="text-secondary small">{{ $desig->description ?? 'No description provided' }}</span>
                    </td>
                    <td class="text-end">
                        <div class="d-flex justify-content-end gap-2">
                            @if(auth()->user()->hasPermission('edit_organization') || auth()->user()->hasPermission('manage_settings'))
                            <a href="{{ route('tenant.designations.edit', $desig) }}" class="btn btn-sm btn-light border" title="Edit">
                                <i class="bi bi-pencil-fill text-secondary"></i>
                            </a>
                            @endif
                            @if(auth()->user()->hasPermission('delete_organization') || auth()->user()->hasPermission('manage_settings'))
                            <form method="POST" action="{{ route('tenant.designations.destroy', $desig) }}" class="d-inline">
                                @csrf
                                @method('DELETE')
                                <button type="button" class="btn btn-sm btn-light border confirm-action" 
                                    data-confirm-title="Delete Designation?"
                                    data-confirm-text="Are you sure you want to delete this designation? This cannot be undone."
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
                    <td colspan="5" class="text-center py-5 text-secondary">
                        <i class="bi bi-mortarboard fs-1 text-muted d-block mb-3"></i>
                        No designations defined yet.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
