@extends('tenant.layouts.app')

@section('title', 'Attendance')

@push('styles')
@include('tenant.attendance.partials.matrix-time-styles')
@endpush

@section('content')
@include('tenant.attendance.partials.records-header')
@include('tenant.attendance.partials.overtime-review')

<!-- Month & Year Filters Card -->
<div class="card-custom mb-4">
    <form method="GET" action="{{ route('tenant.attendance.index') }}" class="row g-3 align-items-center">
        <input type="hidden" name="view" value="monthly">
        <!-- Month Navigator -->
        <div class="col-md-3">
            <label class="form-label small text-muted mb-1">Month</label>
            <select name="month" class="form-select fw-semibold" onchange="this.form.submit()">
                @for($m = 1; $m <= 12; $m++)
                    <option value="{{ $m }}" {{ $month == $m ? 'selected' : '' }}>
                        {{ date('F', mktime(0, 0, 0, $m, 1)) }}
                    </option>
                @endfor
            </select>
        </div>

        <div class="col-md-2">
            <label class="form-label small text-muted mb-1">Year</label>
            <select name="year" class="form-select fw-semibold" onchange="this.form.submit()">
                @for($y = (int)date('Y') - 2; $y <= (int)date('Y') + 1; $y++)
                    <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>
                        {{ $y }}
                    </option>
                @endfor
            </select>
        </div>

        <div class="col-md-3">
            <label class="form-label small text-muted mb-1">Branch</label>
            <select name="branch_id" id="filter_branch_id" class="form-select">
                <option value="">All Branches</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" {{ request('branch_id') == $branch->id ? 'selected' : '' }}>
                        {{ $branch->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="col-md-2">
            <label class="form-label small text-muted mb-1">Department</label>
            <select name="department_id" id="filter_department_id" class="form-select">
                <option value="">All Departments</option>
                @foreach($departments as $department)
                    <option value="{{ $department->id }}" data-branch-id="{{ $department->branch_id }}" {{ request('department_id') == $department->id ? 'selected' : '' }}>
                        {{ $department->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="col-md-2 d-flex gap-2 align-self-end">
            <button type="submit" class="btn btn-dark w-100" title="Apply Filter">
                <i class="bi bi-filter me-1"></i> Apply
            </button>
            @if(request()->hasAny(['branch_id', 'department_id', 'month', 'year']))
                <a href="{{ route('tenant.attendance.index', ['view' => 'monthly']) }}" class="btn btn-light border" title="Reset Filters">
                    <i class="bi bi-x-circle"></i>
                </a>
            @endif
        </div>
    </form>
</div>

<!-- Status Legend -->
<div class="d-flex flex-wrap align-items-center gap-3 mb-3 p-3 bg-white rounded-3 border">
    <span class="small fw-bold text-uppercase text-muted">Legend:</span>
    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1">P : Present</span>
    <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 px-2 py-1">L : Late</span>
    <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 px-2 py-1">HD : Half Day</span>
    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-2 py-1">LV : On Leave</span>
    <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2 py-1">H : Holiday</span>
    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2 py-1">A : Absent</span>
    <span class="badge bg-light text-muted border px-2 py-1">WE : Weekend</span>
</div>

<div id="attendanceMonthlySheet" class="attendance-sheet-compact">
    <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
        <div>
            <h2 class="h6 mb-1">Monthly attendance</h2>
            <p class="small text-muted mb-0">{{ \Carbon\Carbon::createFromDate($year, $month, 1)->format('F Y') }} · {{ count($matrixData['matrix']) }} employees</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-shrink-0">
            <span id="attendanceSheetViewState" class="attendance-sheet-view-state d-none d-sm-inline" aria-live="polite">Compact view</span>
            <button type="button" id="attendanceSheetToggle" class="btn btn-light border attendance-sheet-toggle"
                aria-label="Expand sheet to show daily time details" aria-expanded="false" aria-controls="attendanceMonthlyTable" title="Expand sheet">
                <i class="bi bi-arrows-fullscreen" aria-hidden="true"></i>
            </button>
        </div>
    </div>

<div class="attendance-time-legend d-flex flex-wrap align-items-center gap-3 mb-3">
    <span><strong class="text-dark">Bold time</strong> = working time after break</span>
    <span><i class="bi bi-pause-circle me-1" aria-hidden="true"></i>Unpaid break</span>
    <span><i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Overtime (included in working time)</span>
</div>
<p class="small text-muted mb-3"><i class="bi bi-clock me-1" aria-hidden="true"></i>Click or tap a recorded day for its full time breakdown.</p>

<!-- Matrix Table Sheet -->
<div class="card-custom p-0 overflow-hidden">
    <div class="table-responsive" style="max-height: 700px;">
        <table id="attendanceMonthlyTable" aria-label="Monthly attendance — compact view" class="attendance-matrix table table-bordered table-hover mb-0 align-middle text-center" style="font-size: 0.82rem;">
            <thead class="table-light position-sticky top-0 shadow-sm" style="z-index: 2;">
                <tr>
                    <th class="attendance-employee text-start p-3 bg-light" style="min-width: 220px; z-index: 3;">Employee</th>
                    @for($d = 1; $d <= $matrixData['daysInMonth']; $d++)
                    @php
                        $dayOfWeek = \Carbon\Carbon::createFromDate($year, $month, $d)->format('D');
                        $isWeekend = in_array($dayOfWeek, ['Fri', 'Sat', 'Sun']); // Gulf weekend or standard
                    @endphp
                    <th class="attendance-day-heading p-1 {{ $isWeekend ? 'bg-light text-muted' : '' }}" >
                        <span class="d-block fw-bold">{{ $d }}</span>
                        <small class="text-muted d-block" style="font-size: 0.65rem;">{{ substr($dayOfWeek, 0, 2) }}</small>
                    </th>
                    @endfor
                    <th class="bg-light fw-bold text-success" style="min-width: 60px;">Present</th>
                    <th class="bg-light fw-bold text-warning" style="min-width: 50px;">Late</th>
                    <th class="bg-light fw-bold text-dark" style="min-width: 75px;">Hours</th>
                </tr>
            </thead>
            <tbody>
                @forelse($matrixData['matrix'] as $row)
                <tr>
                    <td class="attendance-employee text-start p-2 bg-white">
                        <div class="d-flex align-items-center gap-2">
                            <div class="avatar-placeholder avatar-xs" style="width: 28px; height: 28px; font-size: 0.75rem;">
                                {{ strtoupper(substr($row['employee']->first_name, 0, 1)) }}
                            </div>
                            <div>
                                @if(auth()->user()->hasPermission('view_employees'))
                                <a href="{{ route('tenant.employees.show', $row['employee']) }}" class="fw-semibold text-dark text-decoration-none d-block lh-1">
                                    {{ $row['employee']->full_name }}
                                </a>
                                @else
                                <span class="fw-semibold d-block lh-1">{{ $row['employee']->full_name }}</span>
                                @endif
                                <small class="text-muted font-monospace" style="font-size: 0.7rem;">
                                    {{ $row['employee']->employee_code }} • {{ $row['employee']->department?->name ?? '—' }}
                                </small>
                            </div>
                        </div>
                    </td>
                    @for($d = 1; $d <= $matrixData['daysInMonth']; $d++)
                    @php
                        $dayData = $row['days'][$d] ?? null;
                        $currentDayCarbon = \Carbon\Carbon::createFromDate($year, $month, $d);
                        $isFuture = $currentDayCarbon->isFuture();
                    @endphp
                    <td class="attendance-day-cell p-1">
                        @if($dayData)
                            @include('tenant.attendance.partials.matrix-day')
                        @elseif($isFuture)
                            <span class="text-muted opacity-25">•</span>
                        @else
                            <span class="text-muted opacity-50 font-monospace" style="font-size: 0.7rem;">—</span>
                        @endif
                    </td>
                    @endfor
                    <td class="fw-bold text-success">{{ $row['present_days'] }}</td>
                    <td class="fw-bold text-warning">{{ $row['late_days'] }}</td>
                    <td class="fw-bold text-dark font-monospace">{{ $row['total_hours'] }}h
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="{{ $matrixData['daysInMonth'] + 4 }}" class="text-center py-5 text-secondary">
                        <i class="bi bi-calendar-x fs-2 text-muted d-block mb-2"></i>
                        No active employees found to generate monthly sheet.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
</div>
@include('tenant.attendance.partials.matrix-time-details')
@include('tenant.attendance.partials.manual-modal')
@endsection

@push('scripts')
@include('tenant.attendance.partials.matrix-time-script')
@include('tenant.attendance.partials.manual-modal-script')
<script>
    $(document).ready(function() {
        function filterDepartments() {
            const selectedBranch = $('#filter_branch_id').val();
            const currentDept = $('#filter_department_id').val();
            let validCurrentDept = false;

            $('#filter_department_id option').each(function() {
                const branchId = $(this).data('branch-id');
                if (!$(this).val() || !branchId || branchId == selectedBranch || !selectedBranch) {
                    $(this).show().prop('disabled', false);
                    if ($(this).val() == currentDept) {
                        validCurrentDept = true;
                    }
                } else {
                    $(this).hide().prop('disabled', true);
                }
            });

            if (!validCurrentDept && currentDept) {
                $('#filter_department_id').val('');
            }
        }

        $('#filter_branch_id').on('change', filterDepartments);
        filterDepartments();
    });
</script>
@include('tenant.attendance.partials.manual-review-script')
@endpush
