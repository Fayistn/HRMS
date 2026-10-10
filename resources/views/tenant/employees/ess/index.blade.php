@extends('tenant.layouts.app')

@section('title', 'ESS - Employee Self-Service')

@section('content')
<div class="mb-4">
    <h3 class="fw-bold mb-1">ESS (Employee Self-Service)</h3>
    <p class="text-secondary mb-0">Manage employee login accounts, passwords and access.</p>
</div>

<div class="card-custom mb-4">
    <form method="GET" action="{{ route('tenant.employee_ess.index') }}" class="row g-3 align-items-end">
        <div class="col-12 col-md-6">
            <label for="ess-search" class="form-label">Search employees</label>
            <input id="ess-search" name="search" type="search" class="form-control" value="{{ request('search') }}" placeholder="Name, employee code or email" maxlength="255">
        </div>
        <div class="col-12 col-md-4">
            <label for="ess-access" class="form-label">Login access</label>
            <select id="ess-access" name="access" class="form-select">
                <option value="">All employees</option>
                <option value="enabled" @selected(request('access') === 'enabled')>Enabled</option>
                <option value="disabled" @selected(request('access') === 'disabled')>Disabled</option>
                <option value="no_account" @selected(request('access') === 'no_account')>No account</option>
            </select>
        </div>
        <div class="col-12 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
            @if(request()->anyFilled(['search', 'access']))
                <a href="{{ route('tenant.employee_ess.index') }}" class="btn btn-light border" aria-label="Reset filters"><i class="bi bi-x-circle"></i></a>
            @endif
        </div>
    </form>
</div>

<div class="card-custom p-0 overflow-hidden">
    <div class="table-responsive">
        <table class="table mb-0 align-middle" style="min-width: 700px;">
            <thead><tr><th style="min-width: 160px;">Employee</th><th style="min-width: 220px;">Login email</th><th>Role</th><th>Login access</th><th class="text-end">Action</th></tr></thead>
            <tbody>
                @forelse($employees as $employee)
                    <tr>
                        <td><div class="fw-semibold">{{ $employee->full_name }}</div><small class="text-secondary">{{ $employee->employee_code }} · {{ $employee->department?->name ?? '—' }}</small></td>
                        <td class="text-break">{{ $employee->user?->email ?? '—' }}</td>
                        <td>{{ $employee->user?->role?->name ?? '—' }}</td>
                        <td>
                            @if(!$employee->user)
                                <span class="badge bg-secondary-subtle text-secondary">No account</span>
                            @elseif($employee->user->is_active)
                                <span class="badge bg-success-subtle text-success">Enabled</span>
                            @else
                                <span class="badge bg-danger-subtle text-danger">Disabled</span>
                            @endif
                        </td>
                        <td class="text-end"><a href="{{ route('tenant.employee_ess.show', $employee) }}" class="btn btn-sm btn-light border">Manage</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-5">No employees match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($employees->hasPages())
        <div class="p-3 border-top">{{ $employees->links() }}</div>
    @endif
</div>
@endsection
