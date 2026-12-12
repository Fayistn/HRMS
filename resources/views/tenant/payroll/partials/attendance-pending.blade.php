@if($pendingDays > 0)
    <div class="{{ $noticeClass ?? 'alert alert-warning' }}" role="status">
        <strong>Attendance is incomplete. This salary amount is provisional and cannot be approved yet.</strong>
        <p class="mb-0 small">Attendance pending: {{ $pendingDays }} {{ ($batchNotice ?? false) ? 'working-day records across employees' : 'working day(s)' }}. HR must record attendance or approve leave, then recalculate the draft. Missing records are not confirmed paid days and have not been assumed absent.</p>
    </div>
@endif
