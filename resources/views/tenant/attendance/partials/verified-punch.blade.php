<div id="attendance-verification-config" data-challenge-url="{{ route('tenant.attendance.challenge') }}" data-in-url="{{ route('tenant.attendance.clockIn') }}" data-out-url="{{ route('tenant.attendance.clockOut') }}" data-corrections-url="{{ route('tenant.attendance.corrections.index') }}" class="d-none"></div>
@if(session('attendance_verification_attempt'))
<div class="modal fade" id="attendance-verification-failure" tabindex="-1" aria-labelledby="verification-failure-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 id="verification-failure-title" class="modal-title">Punch could not be verified</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">{{ session('error') }}<p class="text-secondary small mt-3 mb-0">Attendance has not changed. Retry verification or ask HR to approve a correction.</p></div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Retry</button><a class="btn btn-primary" href="{{ route('tenant.attendance.corrections.index', ['attempt' => session('attendance_verification_attempt')]) }}">Request correction</a></div>
</div></div></div>
@endif
<script src="{{ asset('js/verified-attendance.js') }}"></script>
