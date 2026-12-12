@extends('tenant.layouts.app')

@section('title', 'Attendance')

@section('content')
@include('tenant.attendance.partials.records-header')
@include('tenant.attendance.partials.overtime-review')

<!-- Self-Service Live Clock & Punch Widget (for linked employee) -->
@if($loggedInEmployee)
<div class="card-custom mb-4 bg-light border-primary border-opacity-25 shadow-sm">
    <div class="card-body p-3 p-md-4">
        <div class="row align-items-center gy-3">
            <div class="col-md-6 d-flex align-items-center gap-3">
                <div class="rounded-circle bg-primary bg-opacity-10 p-3 text-primary d-none d-sm-block">
                    <i class="bi bi-clock-history fs-2"></i>
                </div>
                <div>
                    <span class="text-uppercase text-secondary fw-semibold small tracking-wide">Live Punch Clock</span>
                    <h4 class="fw-bold text-dark mb-0 font-monospace" id="liveDigitalClock">--:--:-- --</h4>
                    <span class="text-muted small">{{ now()->format('l, d F Y') }}</span>
                </div>
            </div>
            <div class="col-md-6 d-flex flex-wrap justify-content-md-end align-items-center gap-3">
                @if(!$todayRecord || !$todayRecord->clock_in)
                    <div class="text-md-end">
                        <span class="badge bg-secondary bg-opacity-10 text-secondary border d-block mb-1">Not Clocked In</span>
                        <small class="text-muted">Record your attendance for today.</small>
                    </div>
                    <form method="POST" action="{{ route('tenant.attendance.clockIn') }}">
                        @csrf
                        <button type="submit" class="btn btn-success px-4 py-2 fw-semibold shadow-sm">
                            <i class="bi bi-box-arrow-in-right me-1"></i> Clock In Now
                        </button>
                    </form>
                @elseif(!$todayRecord->clock_out)
                    <div class="text-md-end">
                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 d-block mb-1">
                            <i class="bi bi-check-circle me-1"></i> Clocked In at {{ \Carbon\Carbon::parse($todayRecord->clock_in)->format(\App\Support\CompanyTime::pattern()) }}
                        </span>
                        <small class="text-muted">Shift started {{ $todayRecord->date->format('d M Y') }} · {{ $todayRecord->status_label }}</small>
                    </div>
                    <form method="POST" action="{{ route('tenant.attendance.clockOut') }}">
                        @csrf
                        <button type="submit" class="btn btn-danger px-4 py-2 fw-semibold shadow-sm">
                            <i class="bi bi-box-arrow-right me-1"></i> Clock Out Now
                        </button>
                    </form>
                @else
                    <div class="text-md-end">
                        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 d-block mb-1">
                            <i class="bi bi-clock-fill me-1"></i> Shift Completed
                        </span>
                        <small class="text-muted">Worked: {{ $todayRecord->formatted_total_hours }} ({{ \Carbon\Carbon::parse($todayRecord->clock_in)->format(\App\Support\CompanyTime::pattern()) }} - {{ \Carbon\Carbon::parse($todayRecord->clock_out)->format(\App\Support\CompanyTime::pattern()) }})</small>
                    </div>
                    <button class="btn btn-secondary px-3 py-2 disabled" disabled>
                        <i class="bi bi-check2-all me-1"></i> Completed Today
                    </button>
                @endif
            </div>
        </div>
    </div>
</div>
@endif

@if($isSelfServiceAttendance)
    @include('tenant.attendance.partials.personal-summary')
@else
<!-- Daily Summary KPI Cards -->
<div id="dailyAttendanceSummary" class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card-custom text-center p-3 h-100">
            <span class="text-secondary small fw-semibold">Active Staff</span>
            <h3 class="fw-bold text-dark mb-0 mt-1" data-summary-field="total-active">{{ $stats['total_active'] }}</h3>
            <span class="text-muted small">Total</span>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card-custom text-center p-3 h-100 border-start border-success border-3">
            <span class="text-success small fw-semibold">Present</span>
            <h3 class="fw-bold text-success mb-0 mt-1" data-summary-field="present">{{ $stats['present'] }}</h3>
            <span class="text-muted small">Excludes late arrivals and half-days</span>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card-custom text-center p-3 h-100 border-start border-warning border-3">
            <span class="text-warning small fw-semibold">Late Arrivals</span>
            <h3 class="fw-bold text-warning mb-0 mt-1" data-summary-field="late">{{ $stats['late'] }}</h3>
            <span class="text-muted small">After schedule grace period</span>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card-custom text-center p-3 h-100 border-start border-info border-3">
            <span class="text-info small fw-semibold">Half Day</span>
            <h3 class="fw-bold text-info mb-0 mt-1" data-summary-field="half-day">{{ $stats['half_day'] }}</h3>
            <span class="text-muted small">Based on work schedule</span>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card-custom text-center p-3 h-100 border-start border-danger border-3">
            <span class="text-danger small fw-semibold">Absent</span>
            <h3 class="fw-bold text-danger mb-0 mt-1" data-summary-field="absent">{{ $stats['absent'] }}</h3>
            <span class="text-muted small">Marked absent or no record</span>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card-custom text-center p-3 h-100 border-start border-primary border-3">
            <span class="text-primary small fw-semibold">On Leave</span>
            <h3 class="fw-bold text-primary mb-0 mt-1" data-summary-field="on-leave">{{ $stats['on_leave'] }}</h3>
            <span class="text-muted small">Approved</span>
        </div>
    </div>
    @if($stats['holiday'] > 0)
    <div class="col-12 small text-muted">
        Recorded as holiday: <strong data-summary-field="holiday">{{ $stats['holiday'] }}</strong>
    </div>
    @endif
</div>
@endif

<!-- Filters & Date Navigation -->
<div class="card-custom mb-4">
    <form method="GET" action="{{ route('tenant.attendance.index') }}" class="row g-3 align-items-center">
        <!-- Date Selector with Prev / Next -->
        <div class="col-md-4">
            <div class="d-flex align-items-center justify-content-between mb-1">
                <label for="attendance-filter-date" class="form-label small text-muted mb-0">Select Date</label>
                <span class="small fw-semibold text-primary">{{ \Carbon\Carbon::parse($date)->format('l') }}</span>
            </div>
            <div class="input-group">
                @php
                    $prevDate = \Carbon\Carbon::parse($date)->subDay()->toDateString();
                    $nextDate = \Carbon\Carbon::parse($date)->addDay()->toDateString();
                @endphp
                <a href="{{ route('tenant.attendance.index', array_merge(request()->query(), ['date' => $prevDate])) }}" class="btn btn-outline-secondary" title="Previous Day">
                    <i class="bi bi-chevron-left"></i>
                </a>
                <input type="date" id="attendance-filter-date" name="date" class="form-control text-center fw-semibold" value="{{ $date }}" onchange="this.form.submit()">
                <a href="{{ route('tenant.attendance.index', array_merge(request()->query(), ['date' => $nextDate])) }}" class="btn btn-outline-secondary" title="Next Day">
                    <i class="bi bi-chevron-right"></i>
                </a>
            </div>
        </div>

        <div class="col-md-2">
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

        <div class="col-md-2">
            <label class="form-label small text-muted mb-1">Status</label>
            <select name="status" class="form-select">
                <option value="">All Statuses</option>
                <option value="present" {{ request('status') === 'present' ? 'selected' : '' }}>Present Only</option>
                <option value="late" {{ request('status') === 'late' ? 'selected' : '' }}>Late Arrival</option>
                <option value="half_day" {{ request('status') === 'half_day' ? 'selected' : '' }}>Half Day</option>
                <option value="absent" {{ request('status') === 'absent' ? 'selected' : '' }}>Absent Only</option>
                <option value="on_leave" {{ request('status') === 'on_leave' ? 'selected' : '' }}>On Leave</option>
                <option value="holiday" {{ request('status') === 'holiday' ? 'selected' : '' }}>Holiday</option>
            </select>
        </div>

        <div class="col-md-2 d-flex gap-2 align-self-end">
            <button type="submit" class="btn btn-dark w-100" title="Apply Filter">
                <i class="bi bi-filter me-1"></i> Filter
            </button>
            @if(request()->hasAny(['branch_id', 'department_id', 'status', 'search']) || (request('date') && request('date') !== now()->toDateString()))
                <a href="{{ route('tenant.attendance.index') }}" class="btn btn-light border" title="Reset Filters">
                    <i class="bi bi-x-circle"></i>
                </a>
            @endif
        </div>
    </form>
</div>

<!-- Daily Attendance Table -->
<div class="card-custom">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Branch / Dept</th>
                    <th>Clock In</th>
                    <th>Clock Out</th>
                    <th>Total Hours</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($employees as $employee)
                @php
                    $att = $employee->attendances->first();
                @endphp
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            @if($employee->avatar_path)
                                <img src="{{ Storage::disk('public')->url($employee->avatar_path) }}" alt="{{ $employee->full_name }}" class="rounded-circle flex-shrink-0" style="width: 36px; height: 36px; object-fit: cover;">
                            @else
                                <div class="avatar-placeholder avatar-sm flex-shrink-0" style="width: 36px; height: 36px;">
                                    {{ strtoupper(substr($employee->first_name, 0, 1)) }}{{ strtoupper(substr($employee->last_name ?? '', 0, 1)) }}
                                </div>
                            @endif
                            <div>
                                @if(auth()->user()->hasPermission('view_employees'))
                                    <a href="{{ route('tenant.employees.show', $employee) }}" class="fw-semibold text-dark text-decoration-none">
                                        {{ $employee->full_name }}
                                    </a>
                                @elseif(auth()->user()->employee_id === $employee->id)
                                    <a href="{{ route('tenant.profile.show') }}" class="fw-semibold text-dark text-decoration-none">
                                        {{ $employee->full_name }}
                                    </a>
                                @else
                                    <span class="fw-semibold text-dark">{{ $employee->full_name }}</span>
                                @endif
                                <small class="text-muted d-block font-monospace">{{ $employee->employee_code }}</small>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span class="d-block text-dark fw-medium small">{{ $employee->branch?->name ?? '—' }}</span>
                        <span class="text-secondary small">{{ $employee->department?->name ?? '—' }}</span>
                    </td>
                    <td>
                        @if($att && $att->clock_in)
                            <div class="fw-semibold text-dark">
                                {{ \Carbon\Carbon::parse($att->clock_in)->format(\App\Support\CompanyTime::pattern()) }}
                            </div>
                            @if($att->clock_in_ip)
                                <small class="text-muted d-block font-monospace" style="font-size: 0.75rem;">
                                    <i class="bi bi-geo-alt"></i> {{ $att->clock_in_ip }}
                                </small>
                            @endif
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td>
                        @if($att && $att->clock_out)
                            <div class="fw-semibold text-dark">
                                {{ \Carbon\Carbon::parse($att->clock_out)->format(\App\Support\CompanyTime::pattern()) }}
                                @if($att->clock_out_date && !$att->clock_out_date->isSameDay($att->date))<small class="d-block text-muted">{{ $att->clock_out_date->format('d M') }} · next day</small>@endif
                            </div>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td>
                        @if($att && $att->total_hours !== null)
                            <span class="badge bg-light text-dark border font-monospace">
                                {{ $att->formatted_total_hours }}
                            </span>
                            <small class="d-block text-muted">Break deducted: {{ $att->break_minutes ?? 0 }} min</small>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td>
                        @if($att)
                            <span class="badge {{ $att->status_badge_class }}">
                                {{ $att->status_label }}
                            </span>
                            @if($att->notes)
                                <i class="bi bi-info-circle ms-1 text-muted" title="{{ $att->notes }}"></i>
                            @endif
                        @elseif($isSelfServiceAttendance)
                            <span class="badge bg-light text-secondary border">No record</span>
                        @else
                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">
                                Absent
                            </span>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="btn-group">
                            @if($att && (auth()->user()->hasPermission('manage_attendance') || (auth()->user()->hasPermission('view_own_attendance') && auth()->user()->employee_id === $att->employee_id)))
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('tenant.attendance.verification', $att) }}" aria-label="View attendance verification" title="Attendance verification"><i class="bi bi-shield-check"></i></a>
                            @endif
                            @if($att && auth()->user()->hasPermission('view_own_attendance') && auth()->user()->employee_id === $att->employee_id && $att->clock_in && $att->clock_out && ($att->break_minutes ?? 0) > 0 && !$att->is_finalized && in_array($att->status, ['present', 'late', 'half_day'], true))
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#requestBreakModal"
                                    data-url="{{ route('tenant.attendance.breakRequests.store', $att) }}" data-attendance-id="{{ $att->id }}"
                                    data-date="{{ $att->date->format('d M Y') }}" data-break="{{ $att->break_minutes }}"
                                    data-max-break="{{ max(0, min($att->scheduled_break_minutes ?? $att->break_minutes, $att->recorded_minutes ?? 0, $att->break_minutes - 1)) }}">
                                    Request Break Time Correction
                                </button>
                            @endif
                            @if($att && auth()->user()->hasPermission('manage_attendance'))
                                <button type="button" class="btn btn-sm btn-light border" 
                                    data-bs-toggle="modal" 
                                    data-bs-target="#editAttendanceModal"
                                    data-id="{{ $att->id }}"
                                    data-employee="{{ $employee->full_name }}"
                                    data-employee-id="{{ $employee->id }}"
                                    data-date="{{ $date }}"
                                    data-in="{{ $att->clock_in ? \Carbon\Carbon::parse($att->clock_in)->format('H:i') : '' }}"
                                    data-out-date="{{ $att->clock_out_date?->toDateString() ?? $att->date->toDateString() }}"
                                    data-out="{{ $att->clock_out ? \Carbon\Carbon::parse($att->clock_out)->format('H:i') : '' }}"
                                    data-status="{{ $att->status }}"
                                    data-notes="{{ $att->notes }}"
                                    data-break-minutes="{{ $att->break_minutes }}"
                                    data-exception-reason="{{ $savedExceptionReasons[$att->id] ?? '' }}"
                                    title="Edit Attendance Record">
                                    <i class="bi bi-pencil"></i>
                                </button>
                            @endif
                            @if($att && auth()->user()->hasPermission('manage_attendance'))
                                <form method="POST" action="{{ route('tenant.attendance.destroy', $att) }}" class="d-inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="button" class="btn btn-sm btn-light border text-danger confirm-action"
                                        data-confirm-title="Remove Attendance Record?"
                                        data-confirm-text="Are you sure you want to remove this attendance entry for [{{ $employee->full_name }}]? It will be soft-deleted."
                                        data-confirm-icon="warning"
                                        data-confirm-btn="Yes, Remove"
                                        data-confirm-color="#ef4444"
                                        title="Delete">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            @endif
                            @if(!$att && auth()->user()->hasPermission('manage_attendance'))
                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#manualAttendanceModal" data-employee-id="{{ $employee->id }}" title="Log attendance"><i class="bi bi-plus-lg"></i> Log</button>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center py-5 text-secondary">
                        <i class="bi bi-clock fs-1 text-muted d-block mb-3"></i>
                        No attendance records found matching your filters.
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

@if(auth()->user()->hasPermission('manage_attendance'))
<!-- Modal: Edit Attendance Record -->
<div class="modal fade" id="editAttendanceModal" tabindex="-1" aria-labelledby="editAttendanceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <form method="POST" id="editAttendanceForm" action="{{ $retryAttendance ? route('tenant.attendance.update', $retryAttendance) : '' }}" class="modal-content manual-attendance-form" data-review-url="{{ route('tenant.attendance.manualReview') }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="attendance_form" value="edit">
            <input type="hidden" name="attendance_id" value="{{ $retryAttendance?->id }}">
            <input type="hidden" name="employee_id" value="{{ $retryAttendance?->employee_id }}">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="editAttendanceModalLabel">Edit Attendance Record</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label text-muted small mb-0">Employee</label>
                    <div class="fw-bold fs-6 text-dark" id="editEmployeeName">{{ $retryAttendance?->employee->full_name ?? '—' }}</div>
                </div>
                <div class="row g-2 mb-3 align-items-end">
                    <div class="col-6">
                        <label for="editClockInDate" class="form-label fw-semibold">Clock-in date</label>
                        <input type="date" name="date" id="editClockInDate" class="form-control" value="{{ $retryAttendance?->date->toDateString() }}" readonly>
                    </div>
                    <div class="col-6">
                        <label for="editClockIn-display" class="form-label fw-semibold">{{ \App\Support\CompanyTime::inputLabel('Clock in') }}</label>
                        @include('tenant.partials.time-input', ['id' => 'editClockIn', 'name' => 'clock_in', 'label' => 'Clock in', 'value' => $retryAttendance ? old('clock_in') : '', 'retainInput' => (bool) $retryAttendance])
                    </div>
                </div>
                <div class="row g-2 mb-3 align-items-end">
                    <div class="col-6">
                        <label for="editClockOutDate" class="form-label fw-semibold">Clock-out date</label>
                        <input type="date" name="clock_out_date" id="editClockOutDate" class="form-control" value="{{ $retryAttendance ? old('clock_out_date', $retryAttendance->clock_out_date?->toDateString() ?? $retryAttendance->date->toDateString()) : '' }}">
                    </div>
                    <div class="col-6">
                        <label for="editClockOut-display" class="form-label fw-semibold">{{ \App\Support\CompanyTime::inputLabel('Clock out') }}</label>
                        @include('tenant.partials.time-input', ['id' => 'editClockOut', 'name' => 'clock_out', 'label' => 'Clock out', 'value' => $retryAttendance ? old('clock_out') : '', 'retainInput' => (bool) $retryAttendance])
                    </div>
                    <div class="col-12">
                        <div class="form-text mt-0">Same date or next day. Attendance belongs to the starting date.</div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Status <span class="required-field-marker" aria-hidden="true">*</span></label>
                    <select name="status" id="editStatus" class="form-select" required>
                        @foreach(['present' => 'Present', 'late' => 'Late Arrival', 'half_day' => 'Half Day', 'on_leave' => 'On Leave', 'absent' => 'Absent', 'holiday' => 'Holiday'] as $status => $label)
                            <option value="{{ $status }}" @selected(($retryAttendance ? old('status', 'present') : 'present') === $status)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Notes / Remarks</label>
                    <textarea name="notes" id="editNotes" class="form-control" rows="2" maxlength="500">{{ $retryAttendance ? old('notes') : '' }}</textarea>
                </div>
                @include('tenant.attendance.partials.break-fields', ['breakKey' => 'edit', 'retainBreakInput' => (bool) $retryAttendance])
                @include('tenant.attendance.partials.manual-review', ['reviewKey' => 'edit', 'retainInput' => (bool) $retryAttendance, 'savedReason' => $savedExceptionReasons[$retryAttendance?->id] ?? ''])
            </div>
            <div class="modal-footer">
                @include('tenant.attendance.partials.manual-time-summary')
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Record</button>
            </div>
        </form>
    </div>
</div>

@endif
@if(auth()->user()->hasPermission('view_own_attendance'))
<div class="modal fade" id="requestBreakModal" tabindex="-1" aria-labelledby="requestBreakTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content" id="requestBreakForm" action="{{ $retryBreakAttendance ? route('tenant.attendance.breakRequests.store', $retryBreakAttendance) : '' }}">
            @csrf
            <input type="hidden" name="break_attendance_id" value="{{ $retryBreakAttendance?->id }}">
            <div class="modal-header"><h5 class="modal-title" id="requestBreakTitle">Request Break Time Correction</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <p class="request-break-summary text-secondary">{{ $retryBreakAttendance ? $retryBreakAttendance->date->format('d M Y').' · Current break: '.$retryBreakAttendance->break_minutes.' min' : '' }}</p>
                <label for="requested-break-minutes" class="form-label">Requested unpaid break (minutes) <span class="required-field-marker">*</span></label>
                <input id="requested-break-minutes" name="requested_break_minutes" type="number" min="0" max="{{ $retryBreakAttendance ? max(0, min($retryBreakAttendance->scheduled_break_minutes ?? $retryBreakAttendance->break_minutes, $retryBreakAttendance->recorded_minutes ?? 0, $retryBreakAttendance->break_minutes - 1)) : 1440 }}" step="1" class="form-control mb-3" required value="{{ $retryBreakAttendance ? old('requested_break_minutes') : '' }}">
                <label for="requested-break-reason" class="form-label">Reason <span class="required-field-marker">*</span></label>
                <textarea id="requested-break-reason" name="reason" class="form-control" rows="3" maxlength="500" required>{{ $retryBreakAttendance ? old('reason') : '' }}</textarea>
                <p class="form-text">Enter a smaller break, or 0 if no break was taken. HR must approve before attendance changes.</p>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Send request</button></div>
        </form>
    </div>
</div>
@endif
@include('tenant.attendance.partials.manual-modal')
@endsection

@push('scripts')
@include('tenant.attendance.partials.manual-modal-script')
<script>
    $(document).ready(function() {
        // 1. Live Digital Clock
        function updateDigitalClock() {
            $('#liveDigitalClock').text(CompanyClock.live(new Date(), @json(\App\Support\CompanyTime::mode()), @json(request()->attributes->get('tenant')?->timezone ?? config('app.timezone'))));
        }
        setInterval(updateDigitalClock, 1000);
        updateDigitalClock();

        // 2. Cascading Branch -> Department Filter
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

        // 3. Edit Attendance Modal Population
        $('#editAttendanceModal').on('show.bs.modal', function (event) {
            if (!event.relatedTarget) return;
            const button = $(event.relatedTarget);
            const id = button.data('id');
            const employee = button.data('employee');
            const clockIn = button.data('in');
            const clockOut = button.data('out');
            const status = button.data('status');
            const notes = button.data('notes');

            const modal = $(this);
            modal.find('#editEmployeeName').text(employee);
            modal.find('#editClockIn').val(clockIn);
            modal.find('#editClockOut').val(clockOut);
            modal.find('#editClockOutDate').val(button.attr('data-out-date'));
            modal.find('#editStatus').val(status);
            modal.find('#editNotes').val(notes);
            modal.find('[name="break_minutes"]').val(button.attr('data-break-minutes'));
            modal.find('[name="attendance_id"]').val(id);
            modal.find('[name="employee_id"]').val(button.data('employee-id'));
            modal.find('[name="date"]').val(button.data('date'));
            modal.find('[name="override_confirmed"][type="checkbox"]').prop('checked', false);
            const savedReason = button.attr('data-exception-reason') || '';
            modal.find('[name="override_reason"]').val(savedReason);
            modal.find('.attendance-review').attr('data-saved-reason', savedReason);
            modal.find('#editAttendanceForm').attr('action', `/attendance/${id}`);
        });


        $('#requestBreakModal').on('show.bs.modal', function (event) {
            if (!event.relatedTarget) return;
            const $button = $(event.relatedTarget);
            const $modal = $(this);
            $modal.find('form').attr('action', $button.attr('data-url'));
            $modal.find('[name="break_attendance_id"]').val($button.attr('data-attendance-id'));
            $modal.find('.request-break-summary').text($button.attr('data-date') + ' · Current break: ' + $button.attr('data-break') + ' min');
            $modal.find('[name="requested_break_minutes"]').attr('max', $button.attr('data-max-break')).val('');
            $modal.find('[name="reason"]').val('');
        });
        @if($retryBreakAttendance)
            bootstrap.Modal.getOrCreateInstance(document.getElementById('requestBreakModal')).show();
        @endif

        @if($retryAttendance)
            bootstrap.Modal.getOrCreateInstance(document.getElementById('editAttendanceModal')).show();
        @endif
    });
</script>
@include('tenant.attendance.partials.manual-review-script')
@endpush
