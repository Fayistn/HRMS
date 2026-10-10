@extends('tenant.layouts.app')

@section('title', 'Departments')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1">Departments</h3>
        <p class="text-secondary mb-0">Manage your company functional departments.</p>
    </div>
    @if(auth()->user()->hasPermission('create_organization') || auth()->user()->hasPermission('manage_settings'))
    <a href="{{ route('tenant.departments.create') }}" class="btn btn-primary fw-semibold px-4 rounded-3 shadow-sm">
        <i class="bi bi-plus-circle me-1"></i> Add New Department
    </a>
    @endif
</div>

<div class="card-custom">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Dept Code</th>
                    <th>Department Name</th>
                    <th>Branch Office</th>
                    <th>Department Head</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($departments as $dept)
                <tr>
                    <td>
                        <span class="badge bg-light text-primary border border-primary border-opacity-10 px-3 py-2 fw-bold">
                            {{ $dept->code }}
                        </span>
                    </td>
                    <td>
                        <div class="fw-bold text-dark">{{ $dept->name }}</div>
                    </td>
                    <td>
                        <div class="text-dark fw-semibold">
                            <i class="bi bi-geo-alt me-1 text-secondary"></i>
                            {{ $dept->branch->name ?? 'N/A' }}
                        </div>
                    </td>
                    <td>
                        @if($dept->headOfDepartment)
                            <div class="d-flex align-items-center gap-2">
                                <i class="bi bi-person-badge text-primary"></i>
                                <span class="text-dark fw-semibold">{{ $dept->headOfDepartment->full_name }}</span>
                            </div>
                        @else
                            <span class="text-muted small">Not Assigned</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="d-flex justify-content-end gap-2">
                            @if(auth()->user()->hasPermission('edit_organization') || auth()->user()->hasPermission('manage_settings'))
                            <a href="{{ route('tenant.departments.edit', $dept) }}" class="btn btn-sm btn-light border" title="Edit">
                                <i class="bi bi-pencil-fill text-secondary"></i>
                            </a>
                            @endif

                            @if(auth()->user()->hasPermission('delete_organization') || auth()->user()->hasPermission('manage_settings'))
                            <form method="POST" action="{{ route('tenant.departments.destroy', $dept) }}" class="d-inline">
                                @csrf
                                @method('DELETE')
                                <button type="button" class="btn btn-sm btn-light border confirm-action" 
                                    data-confirm-title="Delete Department?"
                                    data-confirm-text="Are you sure you want to delete this department? This cannot be undone."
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
                        <i class="bi bi-diagram-3 fs-1 text-muted d-block mb-3"></i>
                        No departments defined yet.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
