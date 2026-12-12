@php
    $status = $dayData['status'];
    [$statusCode, $statusColor, $statusLabel] = match ($status) {
        'present' => ['P', 'success', 'Present'],
        'late' => ['L', 'warning', 'Late arrival'],
        'half_day' => ['HD', 'info', 'Half day'],
        'on_leave' => ['LV', 'primary', 'On leave'],
        'holiday' => ['H', 'secondary', 'Holiday'],
        'absent' => ['A', 'danger', 'Absent'],
        default => ['—', 'secondary', ucfirst($status)],
    };
    $workingTime = \App\Support\DurationFormatter::compact($dayData['worked_minutes']);
    $breakTime = \App\Support\DurationFormatter::compact($dayData['break_minutes']);
    $overtime = \App\Support\DurationFormatter::compact($dayData['overtime_minutes']);
@endphp
@if($dayData['clock_in'] || $dayData['clock_out'])
    <button type="button" class="attendance-day-details" aria-expanded="false" aria-controls="attendanceTimeDetails"
        aria-label="{{ $row['employee']->full_name }}, {{ $currentDayCarbon->format('d F Y') }}: {{ $statusLabel }}. Working time {{ $workingTime }}; unpaid break {{ $breakTime }}; overtime {{ $overtime }}. View time breakdown."
        data-employee-id="{{ $row['employee']->id }}" data-day="{{ $d }}"
        data-employee="{{ $row['employee']->full_name }}" data-date="{{ $currentDayCarbon->format('l, d F Y') }}"
        data-status="{{ $statusLabel }}"
        data-clock-in="{{ $dayData['clock_in'] ? \App\Support\CompanyTime::format($dayData['clock_in']) : '—' }}"
        data-clock-out="{{ $dayData['clock_out'] ? \App\Support\CompanyTime::format($dayData['clock_out']).(!empty($dayData['clock_out_date']) && $dayData['clock_out_date'] !== $dayData['date'] ? ' · '.\Carbon\Carbon::parse($dayData['clock_out_date'])->format('d M').' (next day)' : '') : 'Not clocked out' }}"
        data-recorded="{{ \App\Support\DurationFormatter::compact($dayData['recorded_minutes']) }}"
        data-working="{{ $workingTime }}" data-break="{{ $breakTime }}" data-overtime="{{ $overtime }}">
        <span class="attendance-cell-top">
            <span class="badge bg-{{ $statusColor }}-subtle text-{{ $statusColor }} attendance-cell-status" aria-hidden="true">{{ $statusCode }}</span>
            <strong>{{ $workingTime }}</strong><i class="bi bi-clock attendance-cell-clock" aria-hidden="true"></i>
        </span>
        <span class="attendance-cell-secondary" aria-hidden="true">
            <span title="Unpaid break deducted: {{ $breakTime }}"><i class="bi bi-pause-circle"></i>{{ $breakTime }}</span>
            <span class="attendance-cell-overtime" title="Overtime, included in working time: {{ $overtime }}"><i class="bi bi-plus-circle"></i>{{ $overtime }}</span>
        </span>
    </button>
@else
    <span class="badge bg-{{ $statusColor }}-subtle text-{{ $statusColor }}" title="{{ $statusLabel }}">{{ $statusCode }}</span>
@endif
