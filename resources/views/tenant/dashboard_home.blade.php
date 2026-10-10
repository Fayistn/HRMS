@extends('tenant.layouts.app')

@section('title', 'Workspace Dashboard')

@section('content')

@if(!empty($essData) && $essData['employee'])
    @php
        $emp = $essData['employee'];
        $todayAtt = $essData['todayAttendance'];
    @endphp

    <!-- Employee Welcome & Profile Card -->
    <div class="card-custom p-4 mb-4 shadow-sm border bg-white">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="avatar-placeholder fs-4 fw-bold" style="width: 60px; height: 60px;">
                    {{ strtoupper(substr($emp->first_name, 0, 1)) }}
                </div>
                <div>
                    <h4 class="fw-bold text-dark mb-1">Welcome, {{ $emp->full_name }}! 👋</h4>
                    <div class="d-flex flex-wrap align-items-center gap-2 text-secondary small">
                        <span class="badge bg-light text-dark border font-monospace">{{ $emp->employee_code }}</span>
                        <span>•</span>
                        <span class="fw-semibold text-dark">{{ $emp->designation->title ?? 'Team Member' }}</span>
                        <span>•</span>
                        <span>{{ $emp->department->name ?? 'General Department' }}</span>
                        <span>•</span>
                        <span><i class="bi bi-geo-alt me-1"></i>{{ $emp->branch->name ?? 'Main Branch' }}</span>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#dashboardLeaveModal">
                    <i class="bi bi-calendar-plus me-1"></i> Apply for Leave
                </button>
                <a href="{{ route('tenant.payroll.my_slips') }}" class="btn btn-light border">
                    <i class="bi bi-receipt me-1"></i> My Payslips
                </a>
            </div>
        </div>
    </div>

    <!-- ESS Row 1: Attendance Punch Clock & Monthly Summary -->
    <div class="row g-4 mb-4">
        <!-- Live Clock In / Clock Out Card -->
        <div class="col-12 col-lg-5">
            <div class="card-custom h-100 p-4 shadow-sm border bg-white d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold text-dark mb-0">
                            <i class="bi bi-clock text-primary me-2"></i> Daily Check-In
                        </h5>
                        <span class="badge bg-light text-dark border font-monospace" id="liveDate">
                            {{ now()->format('D, d M Y') }}
                        </span>
                    </div>

                    <!-- Digital Clock Display -->
                    <div class="text-center py-3 my-2 rounded bg-light border">
                        <h2 class="fw-bold text-dark mb-0 font-monospace" id="liveClock" style="letter-spacing: 2px;">
                            {{ now()->format('h:i:s A') }}
                        </h2>
                        <small class="text-muted"><i class="bi bi-geo-alt me-1"></i>IP: {{ request()->ip() }} ({{ $emp->branch->name ?? 'Office' }})</small>
                    </div>

                    <!-- Punch State Indicator -->
                    <div class="text-center mb-3">
                        @if($todayAtt && $todayAtt->clock_in && !$todayAtt->clock_out)
                            <div class="alert alert-success py-2 px-3 mb-0 small d-inline-flex align-items-center gap-2">
                                <span class="spinner-grow spinner-grow-sm text-success" role="status"></span>
                                <span>Checked in at <strong>{{ $todayAtt->formatted_clock_in }}</strong></span>
                            </div>
                        @elseif($todayAtt && $todayAtt->clock_out)
                            <div class="alert alert-secondary py-2 px-3 mb-0 small d-inline-flex align-items-center gap-2">
                                <i class="bi bi-check-circle-fill text-success"></i>
                                <span>Shift completed:
                                    <strong>{{ $todayAtt->total_hours . ' hrs' }}</strong>
                                    ({{ $todayAtt->formatted_clock_in }} - {{ $todayAtt->formatted_clock_out }})</span>
                            </div>
                        @else
                            <div class="alert alert-light border py-2 px-3 mb-0 small text-muted d-inline-block">
                                <i class="bi bi-info-circle me-1"></i> You haven't checked in yet today.
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Clock In / Clock Out Action Form -->
                @if(auth()->user()->hasPermission('clock_own_attendance'))
                <div>
                    @if(!$todayAtt || !$todayAtt->clock_in)
                        <form method="POST" action="{{ route('tenant.attendance.clockIn') }}">
                            @csrf
                            <button type="submit" class="btn btn-success w-100 py-2 fw-semibold shadow-sm">
                                <i class="bi bi-box-arrow-in-right me-1"></i> Clock In Now
                            </button>
                        </form>
                    @elseif($todayAtt && !$todayAtt->clock_out)
                        <form method="POST" action="{{ route('tenant.attendance.clockOut') }}">
                            @csrf
                            <button type="submit" class="btn btn-danger w-100 py-2 fw-semibold shadow-sm">
                                <i class="bi bi-box-arrow-left me-1"></i> Clock Out for Today
                            </button>
                        </form>
                    @else
                        <button type="button" class="btn btn-light border w-100 py-2 text-muted" disabled>
                            <i class="bi bi-check2-all me-1 text-success"></i> Attendance Logged for Today
                        </button>
                    @endif
                </div>
                @endif
            </div>
        </div>

        <!-- Monthly Work Summary Tiles -->
        <div class="col-12 col-lg-7">
            <div class="card-custom h-100 p-4 shadow-sm border bg-white">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-dark mb-0">
                        <i class="bi bi-bar-chart-line text-primary me-2"></i> My Month at a Glance ({{ now()->format('F Y') }})
                    </h5>
                    <a href="{{ route('tenant.attendance.index') }}" class="small text-decoration-none fw-semibold">View Sheet <i class="bi bi-arrow-right"></i></a>
                </div>

                <div class="row g-3">
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded bg-light border text-center">
                            <span class="text-secondary small fw-semibold d-block">Days Present</span>
                            <h3 class="fw-bold text-success mb-0 mt-1">{{ $essData['monthPresent'] }}</h3>
                            <small class="text-muted">Workdays</small>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded bg-light border text-center">
                            <span class="text-secondary small fw-semibold d-block">Total Hours</span>
                            <h3 class="fw-bold text-primary mb-0 mt-1">{{ $essData['monthTotalHours'] }}</h3>
                            <small class="text-muted">Hours logged</small>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded bg-light border text-center">
                            <span class="text-secondary small fw-semibold d-block">Late Arrivals</span>
                            <h3 class="fw-bold text-warning mb-0 mt-1">{{ $essData['monthLate'] }}</h3>
                            <small class="text-muted">Grace period</small>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded bg-light border text-center">
                            <span class="text-secondary small fw-semibold d-block">Leave Taken</span>
                            <h3 class="fw-bold text-info mb-0 mt-1">{{ $essData['monthOnLeave'] }}</h3>
                            <small class="text-muted">Approved days</small>
                        </div>
                    </div>
                </div>

                <!-- Latest Salary Slip Banner -->
                @if($essData['latestSlip'])
                <div class="alert alert-light border mt-3 mb-0 p-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 small mb-1">Latest Salary Slip</span>
                        <div class="fw-bold text-dark">{{ $essData['latestSlip']->payroll->formatted_period }}</div>
                        <small class="text-muted">Net Disbursed: <strong class="text-success">{{ number_format((float) $essData['latestSlip']->net_salary, 2) }}</strong></small>
                    </div>
                    <div>
                        <a href="{{ route('tenant.payroll.print_slip', $essData['latestSlip']) }}" target="_blank" class="btn btn-sm btn-primary">
                            <i class="bi bi-printer me-1"></i> Print Payslip
                        </a>
                    </div>
                </div>
                @endif
            </div>
        </div>
    </div>

    <!-- ESS Row 2: Leave Quotas & Balances + Company Hardware -->
    <div class="row g-4 mb-4">
        <!-- Leave Balances -->
        <div class="col-12 col-lg-7">
            <div class="card-custom h-100 p-4 shadow-sm border bg-white">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-dark mb-0">
                        <i class="bi bi-calendar2-check text-primary me-2"></i> Leave Quotas & Balances ({{ now()->format('Y') }})
                    </h5>
                    <a href="{{ route('tenant.leaves.index') }}" class="small text-decoration-none fw-semibold">Leave Hub <i class="bi bi-arrow-right"></i></a>
                </div>

                <div class="row g-3">
                    @forelse($essData['leaveBalances'] as $bal)
                    @php
                        $allocated = $bal->allocated_days;
                        $remaining = $bal->remaining_days;
                        $percent = $allocated > 0 ? round(($remaining / $allocated) * 100) : 0;
                    @endphp
                    <div class="col-12 col-md-6">
                        <div class="p-3 rounded border bg-light">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <strong class="text-dark">{{ $bal->leaveType->name }}</strong>
                                <span class="badge bg-white text-dark border font-monospace">{{ $remaining }} / {{ $allocated }} days</span>
                            </div>
                            <div class="progress my-2" style="height: 6px;">
                                <div class="progress-bar {{ $percent > 50 ? 'bg-success' : ($percent > 20 ? 'bg-warning' : 'bg-danger') }}" style="width: {{ $percent }}%;"></div>
                            </div>
                            <div class="d-flex justify-content-between text-muted" style="font-size: 0.75rem;">
                                <span>Used: {{ $bal->used_days }}d</span>
                                <span>Pending: {{ $bal->pending_days }}d</span>
                                <span>Remaining: <strong class="text-success">{{ $remaining }}d</strong></span>
                            </div>
                        </div>
                    </div>
                    @empty
                    <div class="col-12 text-center py-3 text-muted">
                        No leave policies assigned yet.
                    </div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Assigned Company Assets -->
        <div class="col-12 col-lg-5">
            <div class="card-custom h-100 p-4 shadow-sm border bg-white">
                <h5 class="fw-bold text-dark mb-3">
                    <i class="bi bi-laptop text-primary me-2"></i> My Assigned Hardware & Assets
                </h5>

                @if($essData['assignedAssets']->isNotEmpty())
                    <div class="list-group list-group-flush">
                        @foreach($essData['assignedAssets'] as $asset)
                        <div class="list-group-item px-0 py-2 border-bottom d-flex align-items-center justify-content-between">
                            <div class="d-flex align-items-center gap-2">
                                <div class="avatar-placeholder avatar-sm text-primary" style="width: 32px; height: 32px;">
                                    <i class="bi {{ $asset->category_icon }}"></i>
                                </div>
                                <div>
                                    <strong class="text-dark d-block small">{{ $asset->name }}</strong>
                                    <small class="text-muted font-monospace" style="font-size: 0.7rem;">{{ $asset->asset_code }} • S/N: {{ $asset->serial_number ?? 'N/A' }}</small>
                                </div>
                            </div>
                            <span class="badge bg-light text-dark border small">Since {{ $asset->assigned_date?->format('d M Y') }}</span>
                        </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center py-4 text-secondary">
                        <i class="bi bi-box-seam fs-1 text-muted d-block mb-2"></i>
                        <p class="small mb-0">No company equipment or hardware currently allocated to your profile.</p>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endif

<!-- Admin / Management Overview Section -->
@if($isAdmin)
    <div class="d-flex justify-content-between align-items-center mb-3 mt-4">
        <div>
            <h5 class="fw-bold text-dark mb-0"><i class="bi bi-shield-lock-fill text-primary me-2"></i> Company Administration & Management</h5>
            <small class="text-secondary">Enterprise organization control and workforce overview.</small>
        </div>
        <div>
            @if(auth()->user()->hasPermission('manage_employees') || auth()->user()->hasPermission('create_employees'))
            <a href="{{ route('tenant.employees.create') }}" class="btn btn-sm btn-primary">
                <i class="bi bi-person-plus-fill me-1"></i> Add Employee
            </a>
            @endif
        </div>
    </div>

    <!-- Admin Stats Counters -->
    <div class="row g-4 mb-4">
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="{{ route('tenant.employees.index') }}" class="text-decoration-none">
                <div class="card-custom d-flex align-items-center gap-3 transition-hover p-3 border">
                    <div class="rounded-3 bg-primary bg-opacity-10 text-primary d-inline-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                        <i class="bi bi-people-fill fs-4"></i>
                    </div>
                    <div>
                        <div class="text-secondary small fw-semibold">Total Employees</div>
                        <h4 class="fw-bold text-dark mb-0">{{ $stats['employees'] }}</h4>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
            <a href="{{ route('tenant.branches.index') }}" class="text-decoration-none">
                <div class="card-custom d-flex align-items-center gap-3 transition-hover p-3 border">
                    <div class="rounded-3 bg-success bg-opacity-10 text-success d-inline-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                        <i class="bi bi-geo-alt-fill fs-4"></i>
                    </div>
                    <div>
                        <div class="text-secondary small fw-semibold">Branches</div>
                        <h4 class="fw-bold text-dark mb-0">{{ $stats['branches'] }}</h4>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
            <a href="{{ route('tenant.departments.index') }}" class="text-decoration-none">
                <div class="card-custom d-flex align-items-center gap-3 transition-hover p-3 border">
                    <div class="rounded-3 bg-warning bg-opacity-10 text-warning d-inline-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                        <i class="bi bi-diagram-3-fill fs-4"></i>
                    </div>
                    <div>
                        <div class="text-secondary small fw-semibold">Departments</div>
                        <h4 class="fw-bold text-dark mb-0">{{ $stats['departments'] }}</h4>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
            <a href="{{ route('tenant.designations.index') }}" class="text-decoration-none">
                <div class="card-custom d-flex align-items-center gap-3 transition-hover p-3 border">
                    <div class="rounded-3 bg-info bg-opacity-10 text-info d-inline-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                        <i class="bi bi-mortarboard-fill fs-4"></i>
                    </div>
                    <div>
                        <div class="text-secondary small fw-semibold">Designations</div>
                        <h4 class="fw-bold text-dark mb-0">{{ $stats['designations'] }}</h4>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <!-- Workforce Attendance Today -->
    @if(isset($todayWorkforceAttendance))
    <div class="card-custom mb-4 bg-white shadow-sm border p-3">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-clock-history text-primary fs-5"></i>
                <h6 class="fw-bold text-dark mb-0">Company Attendance Today ({{ now()->format('d M Y') }})</h6>
            </div>
            <a href="{{ route('tenant.attendance.index') }}" class="small text-decoration-none fw-semibold">Live Tracker <i class="bi bi-arrow-right"></i></a>
        </div>

        <div class="row g-2 text-center">
            <div class="col-4 col-md-2">
                <div class="p-2 rounded bg-light border">
                    <span class="text-muted small d-block">Active Total</span>
                    <span class="fs-5 fw-bold text-dark">{{ $todayWorkforceAttendance['total_active'] }}</span>
                </div>
            </div>
            <div class="col-4 col-md-2">
                <div class="p-2 rounded bg-success bg-opacity-10 border border-success border-opacity-25">
                    <span class="text-success small d-block">Present</span>
                    <span class="fs-5 fw-bold text-success">{{ $todayWorkforceAttendance['present'] }}</span>
                </div>
            </div>
            <div class="col-4 col-md-2">
                <div class="p-2 rounded bg-warning bg-opacity-10 border border-warning border-opacity-25">
                    <span class="text-warning small d-block">Late</span>
                    <span class="fs-5 fw-bold text-warning">{{ $todayWorkforceAttendance['late'] }}</span>
                </div>
            </div>
            <div class="col-4 col-md-2">
                <div class="p-2 rounded bg-info bg-opacity-10 border border-info border-opacity-25">
                    <span class="text-info small d-block">Half Day</span>
                    <span class="fs-5 fw-bold text-info">{{ $todayWorkforceAttendance['half_day'] }}</span>
                </div>
            </div>
            <div class="col-4 col-md-2">
                <div class="p-2 rounded bg-danger bg-opacity-10 border border-danger border-opacity-25">
                    <span class="text-danger small d-block">Absent</span>
                    <span class="fs-5 fw-bold text-danger">{{ $todayWorkforceAttendance['absent'] }}</span>
                </div>
            </div>
            <div class="col-4 col-md-2">
                <div class="p-2 rounded bg-primary bg-opacity-10 border border-primary border-opacity-25">
                    <span class="text-primary small d-block">On Leave</span>
                    <span class="fs-5 fw-bold text-primary">{{ $todayWorkforceAttendance['on_leave'] }}</span>
                </div>
            </div>
        </div>
    </div>
    @endif

    <!-- Document Expiry Compliance Warning -->
    @if(isset($expiringDocuments) && $expiringDocuments->count() > 0)
    <div class="alert alert-warning border-0 shadow-sm rounded-4 mb-4 p-4">
        <div class="d-flex align-items-center gap-2 mb-2">
            <i class="bi bi-exclamation-triangle-fill fs-5 text-warning"></i>
            <h6 class="fw-bold text-dark mb-0">Compliance Alert: Employee Documents Expiring Soon (Next 60 Days)</h6>
        </div>
        <p class="text-secondary small mb-3">Initiate renewals for the following employee records:</p>
        <div class="table-responsive bg-white rounded-3 border">
            <table class="table table-sm mb-0 align-middle">
                <thead>
                    <tr class="bg-light">
                        <th>Employee</th>
                        <th>Document</th>
                        <th>Expiry Date</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($expiringDocuments as $expDoc)
                    <tr>
                        <td class="fw-semibold">
                            <a href="{{ route('tenant.employees.show', $expDoc->employee) }}" class="text-dark text-decoration-none">
                                {{ $expDoc->employee->full_name }} ({{ $expDoc->employee->employee_code }})
                            </a>
                        </td>
                        <td>{{ $expDoc->title }} <span class="badge bg-light text-dark border ms-1">{{ strtoupper($expDoc->document_type) }}</span></td>
                        <td class="text-danger fw-bold">{{ $expDoc->expiry_date?->format('d M Y') }}</td>
                        <td class="text-end">
                            <a href="{{ route('tenant.employees.show', $expDoc->employee) }}" class="btn btn-sm btn-light border">
                                <i class="bi bi-eye"></i> View Profile
                            </a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
@endif

<!-- Modal: Quick Apply for Leave from Dashboard -->
@if(!empty($essData) && !empty($essData['leaveTypes']))
<div class="modal fade" id="dashboardLeaveModal" tabindex="-1" aria-labelledby="dashboardLeaveModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('tenant.leaves.store') }}" class="modal-content" enctype="multipart/form-data">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="dashboardLeaveModalLabel"><i class="bi bi-calendar-plus text-primary me-1"></i> Submit Leave Application</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Leave Type <span class="text-danger">*</span></label>
                    <select name="leave_type_id" class="form-select" required>
                        <option value="">-- Select Leave Category --</option>
                        @foreach($essData['leaveTypes'] as $lt)
                            <option value="{{ $lt->id }}">{{ $lt->name }} ({{ $lt->is_paid ? 'Paid' : 'Unpaid' }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Start Date <span class="text-danger">*</span></label>
                        <input type="date" name="start_date" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">End Date <span class="text-danger">*</span></label>
                        <input type="date" name="end_date" class="form-control" required>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Reason / Justification <span class="text-danger">*</span></label>
                    <textarea name="reason" class="form-control" rows="3" placeholder="Briefly describe the reason for your leave..." required></textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Supporting Certificate / Document <span class="text-danger">*</span></label>
                    <input type="file" name="document_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt">
                    <div class="form-text text-muted"><span class="text-danger">*</span> Medical note / certificate recommended for official verification (Max: 25MB).</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Submit Application</button>
            </div>
        </form>
    </div>
</div>
@endif

@endsection

@push('scripts')
<script>
    // Live Digital Clock
    function updateClock() {
        const now = new Date();
        let hours = now.getHours();
        let minutes = now.getMinutes();
        let seconds = now.getSeconds();
        const ampm = hours >= 12 ? 'PM' : 'AM';

        hours = hours % 12;
        hours = hours ? hours : 12; // 0 becomes 12
        hours = hours < 10 ? '0' + hours : hours;
        minutes = minutes < 10 ? '0' + minutes : minutes;
        seconds = seconds < 10 ? '0' + seconds : seconds;

        const timeStr = `${hours}:${minutes}:${seconds} ${ampm}`;
        const clockEl = document.getElementById('liveClock');
        if (clockEl) {
            clockEl.innerText = timeStr;
        }
    }
    setInterval(updateClock, 1000);
</script>
@endpush
