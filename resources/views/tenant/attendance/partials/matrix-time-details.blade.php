<aside id="attendanceTimeDetails" class="attendance-time-details" role="dialog" aria-modal="false" aria-labelledby="attendanceDetailsEmployee" aria-describedby="attendanceDetailsDate" hidden>
    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
        <div class="overflow-hidden">
            <h2 id="attendanceDetailsEmployee" class="fs-6 fw-semibold mb-1"></h2>
            <div id="attendanceDetailsDate" class="small text-muted"></div>
            <div class="small text-muted" data-detail="status"></div>
        </div>
        <button type="button" class="btn btn-sm btn-light attendance-details-close flex-shrink-0" aria-label="Close time breakdown"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </div>
    <div class="row g-2 mb-3">
        <div class="col-6"><div class="attendance-details-punch"><small class="d-block text-muted">Clock in (24-hour)</small><strong data-detail="clock-in"></strong></div></div>
        <div class="col-6"><div class="attendance-details-punch"><small class="d-block text-muted">Clock out (24-hour)</small><strong data-detail="clock-out"></strong></div></div>
    </div>
    <dl class="attendance-details-durations mb-0">
        <div><dt>Time between punches</dt><dd data-detail="recorded"></dd></div>
        <div><dt>Unpaid break deducted</dt><dd data-detail="break"></dd></div>
        <div class="attendance-details-working"><dt>Working time</dt><dd data-detail="working"></dd></div>
        <div class="attendance-details-overtime"><dt>Overtime <small>(included above)</small></dt><dd data-detail="overtime"></dd></div>
    </dl>
</aside>
