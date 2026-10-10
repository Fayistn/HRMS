@extends('tenant.layouts.app')

@section('title', 'Employee Directory')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1">Employee Directory</h3>
        <p class="text-secondary mb-0">Manage employee profiles, contracts, and documents.</p>
    </div>
    @if(auth()->user()->hasPermission('manage_employees') || auth()->user()->hasPermission('create_employees'))
    <a href="{{ route('tenant.employees.create') }}" class="btn btn-primary fw-semibold px-4 rounded-3 shadow-sm">
        <i class="bi bi-person-plus-fill me-1"></i> Add New Employee
    </a>
    @endif
</div>

@if($allocatedUsers !== null && $usedUsers !== null)
<div class="alert alert-light border d-flex flex-wrap gap-3 align-items-center mb-4" role="status">
    <span><strong>{{ $allocatedUsers }}</strong> allocated users</span>
    <span><strong>{{ $usedUsers }}</strong> active employees</span>
    <span><strong>{{ max(0, $allocatedUsers - $usedUsers) }}</strong> available to create</span>
    <span class="small text-secondary">The Company Admin counts as one user.</span>
</div>
@endif

<!-- Search & Filter Card -->
<div class="card-custom mb-4">
    <form method="GET" action="{{ route('tenant.employees.index') }}" class="row g-3">
        <div class="col-md-4">
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0 text-muted">
                    <i class="bi bi-search"></i>
                </span>
                <input type="text" name="search" class="form-control border-start-0" 
                    placeholder="Search by name, code, or email..." 
                    value="{{ request('search') }}">
            </div>
        </div>
        <div class="col-md-3">
            <select name="branch_id" id="filter_branch_id" class="form-select">
                <option value="">All Branches</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" {{ request('branch_id') == $branch->id ? 'selected' : '' }}>
                        {{ $branch->name }} ({{ $branch->code }})
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <select name="department_id" id="filter_department_id" class="form-select">
                <option value="">All Departments</option>
                @foreach($departments as $department)
                    <option value="{{ $department->id }}" data-branch-id="{{ $department->branch_id }}" {{ request('department_id') == $department->id ? 'selected' : '' }}>
                        {{ $department->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <select name="status" class="form-select">
                <option value="">All Statuses</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="on_leave" {{ request('status') === 'on_leave' ? 'selected' : '' }}>On Leave</option>
                <option value="resigned" {{ request('status') === 'resigned' ? 'selected' : '' }}>Resigned</option>
                <option value="terminated" {{ request('status') === 'terminated' ? 'selected' : '' }}>Terminated</option>
            </select>
            <button type="submit" class="btn btn-dark px-3" title="Apply Filter">
                <i class="bi bi-filter"></i>
            </button>
            @if(request()->hasAny(['search', 'branch_id', 'department_id', 'status']))
                <a href="{{ route('tenant.employees.index') }}" class="btn btn-light border" title="Clear Filters">
                    <i class="bi bi-x-circle"></i>
                </a>
            @endif
        </div>
    </form>
</div>

<!-- Employees Directory Table -->
<div class="card-custom">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Code</th>
                    <th>Department & Designation</th>
                    <th>Branch</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($employees as $employee)
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-3">
                            @if($employee->avatar_path)
                                <img src="{{ asset('storage/' . $employee->avatar_path) }}" 
                                     alt="{{ $employee->full_name }}" 
                                     class="rounded-circle object-fit-cover border" 
                                     width="44" height="44">
                            @else
                                <div class="rounded-circle bg-primary bg-opacity-10 text-primary fw-bold d-flex align-items-center justify-content-center border border-primary border-opacity-25" 
                                     style="width: 44px; height: 44px; font-size: 1.1rem;">
                                    {{ strtoupper(substr($employee->first_name, 0, 1) . substr($employee->last_name ?? '', 0, 1)) }}
                                </div>
                            @endif
                            <div>
                                <a href="{{ route('tenant.employees.show', $employee) }}" class="fw-bold text-dark text-decoration-none">
                                    {{ $employee->full_name }}
                                </a>
                                <div class="text-muted small">
                                    <i class="bi bi-envelope me-1"></i>{{ $employee->email }}
                                </div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span class="badge bg-light text-primary border border-primary border-opacity-10 px-2.5 py-1.5 fw-bold font-monospace">
                            {{ $employee->employee_code }}
                        </span>
                    </td>
                    <td>
                        <div class="fw-semibold text-dark">{{ $employee->designation->title ?? 'No Designation' }}</div>
                        <div class="text-muted small">{{ $employee->department->name ?? 'No Department' }}</div>
                    </td>
                    <td>
                        <div class="text-dark fw-medium">{{ $employee->branch->name ?? 'Main Branch' }}</div>
                        <div class="text-muted small">{{ $employee->branch->country ?? '' }}</div>
                    </td>
                    <td>
                        @if($employee->employment_status === 'active')
                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-10 px-3 py-1.5 rounded-pill small fw-semibold">
                                Active
                            </span>
                        @elseif($employee->employment_status === 'on_leave')
                            <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-10 px-3 py-1.5 rounded-pill small fw-semibold">
                                On Leave
                            </span>
                        @elseif($employee->employment_status === 'resigned')
                            <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-10 px-3 py-1.5 rounded-pill small fw-semibold">
                                Resigned
                            </span>
                        @else
                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-10 px-3 py-1.5 rounded-pill small fw-semibold">
                                Terminated
                            </span>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="d-flex justify-content-end gap-1">
                            <a href="{{ route('tenant.employees.show', $employee) }}" class="btn btn-sm btn-light border" title="View Profile">
                                <i class="bi bi-eye-fill text-primary"></i>
                            </a>
                            @if(auth()->user()->hasPermission('manage_employees') || auth()->user()->hasPermission('edit_employees'))
                            <a href="{{ route('tenant.employees.edit', $employee) }}" class="btn btn-sm btn-light border" title="Edit">
                                <i class="bi bi-pencil-fill text-secondary"></i>
                            </a>
                            @endif
                            @if(auth()->user()->hasPermission('manage_employees') || auth()->user()->hasPermission('delete_employees'))
                            <form method="POST" action="{{ route('tenant.employees.destroy', $employee) }}" class="d-inline">
                                @csrf
                                @method('DELETE')
                                <button type="button" class="btn btn-sm btn-light border confirm-action" 
                                    data-confirm-title="Archive Employee?"
                                    data-confirm-text="Are you sure you want to archive [{{ $employee->full_name }}]? Their portal access will be disabled."
                                    data-confirm-icon="warning"
                                    data-confirm-btn="Yes, Archive"
                                    data-confirm-color="#ef4444"
                                    title="Archive">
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
                        <i class="bi bi-people fs-1 text-muted d-block mb-3"></i>
                        No employees found matching your filter criteria.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($employees->hasPages())
    <div class="mt-4 d-flex justify-content-center">
        {{ $employees->links() }}
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        function filterDepartments() {
            const selectedBranch = $('#filter_branch_id').val();
            const currentDept = $('#filter_department_id').val();
            let validCurrentDept = false;

            $('#filter_department_id option').each(function() {
                const branchId = $(this).data('branch-id');
                // Option value="" is the "All Departments" placeholder
                if (!$(this).val() || !branchId || branchId == selectedBranch || !selectedBranch) {
                    $(this).show().prop('disabled', false);
                    if ($(this).val() == currentDept) {
                        validCurrentDept = true;
                    }
                } else {
                    $(this).hide().prop('disabled', true);
                }
            });

            // If the currently selected department doesn't belong to the newly chosen branch, reset to "All Departments"
            if (!validCurrentDept && currentDept) {
                $('#filter_department_id').val('');
            }
        }

        $('#filter_branch_id').on('change', filterDepartments);
        
        // Run on initial page load to sync with existing query parameters
        filterDepartments();
    });
</script>
@endpush
