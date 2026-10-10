@extends('tenant.layouts.app')

@section('title', 'Attendance Summary Report')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold mb-1">Attendance Summary Report</h3>
        <p class="text-secondary mb-0">Period: <strong>{{ \Carbon\Carbon::parse($startDate)->format('d M Y') }}</strong> to <strong>{{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}</strong> ({{ $report['totalDays'] }} Days)</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('tenant.reports.analytics') }}" class="btn btn-light border">
            <i class="bi bi-arrow-left me-1"></i> Analytics Hub
        </a>
        <button onclick="window.print()" class="btn btn-primary">
            <i class="bi bi-printer me-1"></i> Print / Export Report
        </button>
    </div>
</div>

<!-- Filters -->
<div class="card-custom p-3 mb-4 shadow-sm no-print">
    <form method="GET" action="{{ route('tenant.reports.attendance') }}" class="row g-2 align-items-center">
        <div class="col-12 col-md-3">
            <label class="form-label small fw-semibold">Start Date</label>
            <input type="date" name="start_date" value="{{ $startDate }}" class="form-control">
        </div>
        <div class="col-12 col-md-3">
            <label class="form-label small fw-semibold">End Date</label>
            <input type="date" name="end_date" value="{{ $endDate }}" class="form-control">
        </div>
        <div class="col-12 col-md-2">
            <label class="form-label small fw-semibold">Department</label>
            <select name="department_id" class="form-select">
                <option value="">All Departments</option>
                @foreach($departments as $dept)
                    <option value="{{ $dept->id }}" {{ request('department_id') == $dept->id ? 'selected' : '' }}>
                        {{ $dept->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-2">
            <label class="form-label small fw-semibold">Branch</label>
            <select name="branch_id" class="form-select">
                <option value="">All Branches</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" {{ request('branch_id') == $branch->id ? 'selected' : '' }}>
                        {{ $branch->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-2 d-flex align-items-end gap-2">
            <button type="submit" class="btn btn-primary w-100">Filter</button>
            @if(request()->anyFilled(['department_id', 'branch_id']))
                <a href="{{ route('tenant.reports.attendance') }}" class="btn btn-light border"><i class="bi bi-x-lg"></i></a>
            @endif
        </div>
    </form>
</div>

<!-- Report Table -->
<div class="card-custom p-0 overflow-hidden shadow-sm">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Employee Details</th>
                    <th>Present</th>
                    <th>Late</th>
                    <th>Half-Day</th>
                    <th>On Leave</th>
                    <th>Holidays</th>
                    <th>Absences</th>
                    <th class="text-end">Attendance Rate</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report['rows'] as $row)
                @php $emp = $row['employee']; @endphp
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="avatar-placeholder avatar-sm">
                                {{ strtoupper(substr($emp->first_name, 0, 1)) }}
                            </div>
                            <div>
                                @if(auth()->user()->hasPermission('view_employees'))
                                <a href="{{ route('tenant.employees.show', $emp) }}" class="fw-semibold text-dark text-decoration-none">
                                    {{ $emp->full_name }}
                                </a>
                                @else
                                <span class="fw-semibold">{{ $emp->full_name }}</span>
                                @endif
                                <small class="text-muted d-block font-monospace">{{ $emp->employee_code }} • {{ $emp->department?->name ?? '—' }}</small>
                            </div>
                        </div>
                    </td>
                    <td><span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">{{ $row['present'] }} days</span></td>
                    <td><span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">{{ $row['late'] }} days</span></td>
                    <td><span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">{{ $row['half_day'] }} days</span></td>
                    <td><span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25">{{ $row['on_leave'] }} days</span></td>
                    <td><span class="badge bg-light text-muted border">{{ $row['holiday'] }} days</span></td>
                    <td>
                        @if($row['absent'] > 0)
                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">{{ $row['absent'] }} days</span>
                        @else
                            <span class="text-muted small">0 days</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="d-flex align-items-center justify-content-end gap-2">
                            <div class="progress" style="width: 70px; height: 6px;">
                                <div class="progress-bar {{ $row['rate'] >= 85 ? 'bg-success' : ($row['rate'] >= 70 ? 'bg-warning' : 'bg-danger') }}" style="width: {{ $row['rate'] }}%;"></div>
                            </div>
                            <span class="fw-bold {{ $row['rate'] >= 85 ? 'text-success' : ($row['rate'] >= 70 ? 'text-warning' : 'text-danger') }} small font-monospace">{{ $row['rate'] }}%</span>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-5 text-secondary">
                        No active employee records found for this period.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection
