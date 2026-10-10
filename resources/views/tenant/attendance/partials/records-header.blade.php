<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold mb-1">Attendance &amp; Time Tracking</h3>
        <p class="text-secondary mb-0">Track attendance and working hours.</p>
    </div>
    @if(auth()->user()->hasPermission('manage_attendance'))
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#manualAttendanceModal"><i class="bi bi-plus-circle me-1"></i> Log Attendance (Manual)</button>
    @endif
</div>
<nav class="nav nav-pills gap-2 mb-4" aria-label="Attendance views">
    <a class="nav-link {{ request('view') !== 'monthly' ? 'active' : '' }}" href="{{ route('tenant.attendance.index', ['date' => $date]) }}" @if(request('view') !== 'monthly') aria-current="page" @endif>Daily Attendance Log</a>
    <a class="nav-link {{ request('view') === 'monthly' ? 'active' : '' }}" href="{{ route('tenant.attendance.index', ['view' => 'monthly', 'year' => $year ?? \Carbon\Carbon::parse($date)->year, 'month' => $month ?? \Carbon\Carbon::parse($date)->month]) }}" @if(request('view') === 'monthly') aria-current="page" @endif>Monthly Sheet Matrix</a>
</nav>
