@php
    $hasCompletedTimes = $personalAttendance?->clock_in && $personalAttendance?->clock_out;
    $workingMinutes = $hasCompletedTimes ? $personalAttendance->worked_minutes : null;
    if ($hasCompletedTimes && $workingMinutes === null && $personalAttendance->total_hours !== null) {
        $workingMinutes = (int) round((float) $personalAttendance->total_hours * 60);
    }
    $summaryFields = [
        'status' => ['Status', $personalAttendance?->status_label ?? 'No record'],
        'clock-in' => ['Clock in', $personalAttendance?->clock_in ? \Carbon\Carbon::parse($personalAttendance->clock_in)->format(\App\Support\CompanyTime::pattern()) : '—'],
        'clock-out' => ['Clock out', $personalAttendance?->clock_out ? \Carbon\Carbon::parse($personalAttendance->clock_out)->format(\App\Support\CompanyTime::pattern()).($personalAttendance->clock_out_date && !$personalAttendance->clock_out_date->isSameDay($personalAttendance->date) ? ' · '.$personalAttendance->clock_out_date->format('d M') : '') : '—'],
        'working' => ['Working time', \App\Support\DurationFormatter::compact($workingMinutes)],
        'break' => ['Unpaid break', \App\Support\DurationFormatter::compact($hasCompletedTimes ? $personalAttendance->break_minutes : null)],
        'overtime' => ['Overtime', \App\Support\DurationFormatter::compact($hasCompletedTimes ? $personalAttendance->overtime_minutes : null)],
    ];
@endphp
<section class="card-custom mb-4" id="personalAttendanceSummary" aria-labelledby="personalAttendanceHeading">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 class="h6 fw-semibold mb-0" id="personalAttendanceHeading">My attendance</h2>
        <span class="small text-muted">{{ \Carbon\Carbon::parse($date)->format('l, d M Y') }}</span>
    </div>
    <dl class="row g-3 mb-0">
        @foreach($summaryFields as $key => [$label, $value])
            <div class="col-6 col-md-4 col-xl-2">
                <dt class="small text-secondary fw-normal mb-2">{{ $label }}</dt>
                <dd class="mb-0 fw-semibold" data-summary-field="{{ $key }}">
                    @if($key === 'status')
                        <span class="badge {{ $personalAttendance?->status_badge_class ?? 'bg-light text-secondary border' }}">{{ $value }}</span>
                    @else
                        {{ $value }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
    @if($personalAttendance)
        <a class="btn btn-sm btn-outline-secondary mt-3" href="{{ route('tenant.attendance.verification', $personalAttendance) }}"><i class="bi bi-shield-check me-1"></i>Verification details</a>
    @endif
    @if($hasCompletedTimes)
        <p class="small text-muted mt-3 mb-0">Working time excludes the unpaid break and includes overtime.</p>
    @elseif($personalAttendance?->clock_in && ! $personalAttendance?->clock_out)
        <p class="small text-muted mt-3 mb-0">Working time, break and overtime are available after clock-out.</p>
    @elseif(! $personalAttendance)
        <p class="small text-muted mt-3 mb-0">No attendance has been recorded for this date.</p>
    @endif
</section>
