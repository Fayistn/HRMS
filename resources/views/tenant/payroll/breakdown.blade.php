@extends('tenant.layouts.app')
@section('title', 'Salary calculation breakdown')
@section('content')
@php
    $currency = $breakdown['currency'];
    $money = static function ($value) use ($currency): string {
        if ($value === null) { return '—'; }
        $parts = explode('.', (string) $value);
        return trim($currency.' '.preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $parts[0]).'.'.str_pad($parts[1] ?? '', 2, '0'));
    };
    $person = $slip->employee_snapshot ?? [];
    $canViewPayroll = auth()->user()->hasPermission('view_payroll');
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Salary calculation breakdown</h3>
        <p class="text-secondary mb-2">{{ $person['name'] ?? $slip->employee?->full_name }} · {{ $person['code'] ?? $slip->employee?->employee_code }} · {{ $slip->payroll->formatted_period }}</p>
        <span class="badge {{ $slip->payroll->status_badge_class }}">{{ $slip->payroll->status_label }}</span>
        <span class="badge {{ $slip->status_badge_class }} ms-1">{{ $slip->status_label }}</span>
        <span class="small text-secondary ms-2">{{ $currency }}</span>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ $canViewPayroll ? route('tenant.payroll.show', $slip->payroll) : route('tenant.payroll.my_slips') }}" class="btn btn-light border"><i class="bi bi-arrow-left me-1"></i>Back</a>
        <a href="{{ route('tenant.payroll.print_slip', $slip) }}" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="bi bi-printer me-1"></i>Print payslip</a>
    </div>
</div>
@if($slip->payroll->status === 'draft')
    <div class="alert alert-warning">Draft calculation. Review attendance and salary inputs before approval. Changes made after this calculation require the draft to be recalculated.</div>
@endif
@foreach($breakdown['warnings'] as $warning)
    <div class="alert alert-warning">{{ $warning }}</div>
@endforeach
<section class="card-custom mb-4" aria-labelledby="salaryEquationHeading">
    <h2 class="h6 fw-semibold mb-3" id="salaryEquationHeading">How the final salary was reached</h2>
    <div class="row g-3" id="salaryEquation">
        @foreach(['gross' => 'Earnings', 'attendance_deduction' => 'Less: attendance deductions', 'other_deductions' => 'Less: other deductions', 'net' => 'Net payable'] as $key => $label)
            <div class="col-6 col-xl-3"><span class="small text-secondary d-block mb-1">{{ $label }}</span><strong class="fs-5 {{ $key === 'net' ? 'text-success' : '' }}" data-total="{{ $key }}">{{ $money($breakdown[$key]) }}</strong></div>
        @endforeach
    </div>
    @if($breakdown['attendance_deduction'] === null)
        <p class="small text-secondary mt-3 mb-0">Total deductions: {{ $money($breakdown['deductions']) }}. The saved record does not separate attendance deductions from other deductions.</p>
    @endif
</section>
<div class="row g-4 mb-4">
    @foreach(['earnings' => ['Earnings', 'gross', 'Total earnings'], 'deduction_lines' => ['Deductions', 'deductions', 'Total deductions']] as $list => [$heading, $total, $totalLabel])
        <section class="col-lg-6">
            <div class="card-custom h-100">
                <h2 class="h6 fw-semibold mb-3">{{ $heading }}</h2>
                <table class="table table-sm mb-0"><tbody>
                    @foreach($breakdown[$list] as $line)
                        <tr><td>{{ $line['label'] }}</td><td class="text-end text-nowrap">{{ $money($line['amount']) }}</td></tr>
                    @endforeach
                    <tr><th>{{ $totalLabel }}</th><th class="text-end text-nowrap">{{ $money($breakdown[$total]) }}</th></tr>
                </tbody></table>
            </div>
        </section>
    @endforeach
</div>
@if($breakdown['adjustments'])
    <section class="card-custom mb-4"><h2 class="h6 fw-semibold mb-3">One-time adjustments included above</h2>
        @foreach($breakdown['adjustments'] as $adjustment)
            <div class="d-flex flex-wrap justify-content-between gap-2 py-2 border-bottom"><div><span class="fw-medium">{{ $adjustment['kind'] === 'earning' ? 'Extra earning' : 'Extra deduction' }}</span><p class="small text-secondary mb-0 text-break">{{ $adjustment['reason'] }}</p></div><span class="text-nowrap">{{ $money($adjustment['amount']) }}</span></div>
        @endforeach
    </section>
@endif
<section class="card-custom mb-4">
    <h2 class="h6 fw-semibold mb-2">Overtime pay calculation</h2>
    @if(!$breakdown['has_ot_details'])
        <p class="small text-secondary mb-0">OT calculation details unavailable for this older payslip. Available saved earnings remain unchanged.</p>
    @else
        <p class="small text-secondary">{{ $breakdown['ot_minutes'] }} confirmed minutes · Saved OT pay: <strong>{{ $money($breakdown['ot_pay']) }}</strong></p>
        @forelse($breakdown['ot_groups'] as $group)
            <div class="border rounded p-3 mb-2"><div class="fw-semibold">{{ $group['minutes'] }} minutes ÷ 60 × {{ $money($group['rate']) }} per hour = {{ $money(count($breakdown['ot_groups']) === 1 ? $breakdown['ot_pay'] : $group['contribution']) }}</div><small class="text-secondary">Confirmed work on: {{ $group['date_ranges'] }}</small></div>
        @empty<p class="small text-secondary">No confirmed payable OT was included.</p>@endforelse
        <p class="small text-secondary mb-0">OT is paid separately from the monthly salary. Contributions at all rates are added before the final OT amount is rounded; individual displayed contributions may differ by a cent from the combined amount.</p>
    @endif
</section>
@if(! $breakdown['has_details'])
    <div class="alert alert-info">Attendance calculation details are unavailable for this older payslip. The available saved salary amounts are shown above.</div>
@else
    <section class="card-custom mb-4" aria-labelledby="salaryAttendanceSummaryHeading">
        <h2 class="h6 fw-semibold mb-3" id="salaryAttendanceSummaryHeading">Attendance counted for salary</h2>
        <div class="row g-3">
            @foreach(['included_days' => 'Included calendar days', 'full_unpaid_days' => 'Full unpaid days', 'half_unpaid_days' => 'Unpaid half-days', 'unpaid_days' => 'Combined unpaid days'] as $key => $label)
                <div class="col-6 col-md-3"><span class="small text-secondary d-block">{{ $label }}</span><strong data-count="{{ $key }}">{{ $breakdown[$key] }}{{ $key === 'included_days' ? ' / '.$breakdown['calendar_days'] : '' }}</strong></div>
            @endforeach
        </div>
        <p class="small text-secondary mt-3 mb-0">Each unpaid half-day counts as 0.5 day. Paid leave has no unpaid-day deduction. Attendance and approved leave on the same date are counted once.</p>
        @if($breakdown['missing_days'] > 0)<p class="text-danger small mt-2 mb-0">{{ $breakdown['missing_days'] }} working day(s) have no attendance or approved leave and require review. They have not been assumed absent.</p>@endif
    </section>
    <section class="card-custom mb-4" aria-labelledby="attendanceDeductionHeading">
        <h2 class="h6 fw-semibold mb-2" id="attendanceDeductionHeading">How the attendance deduction was calculated</h2>
        <p class="small text-secondary">Salary used: <strong>{{ $breakdown['basis_label'] }}</strong> · Daily divisor: <strong>{{ $breakdown['divisor_label'] }} ({{ $breakdown['divisor'] }})</strong></p>
        @foreach($breakdown['rate_groups'] as $group)
            <div class="border rounded p-3 mb-2">
                <div class="fw-semibold text-break">
                    {{ $money($group['basis']) }} ({{ strtolower($breakdown['basis_label']) }}) ÷ {{ $breakdown['divisor'] }} ({{ strtolower($breakdown['divisor_label']) }})
                    = {{ $group['daily_rate_rounded'] ? 'approximately ' : '' }}{{ $money($group['daily_rate']) }} per day
                    <div class="mt-1">
                        @if($group['daily_rate_rounded'])
                            {{ $group['unpaid_days'] }} unpaid days at the unrounded daily rate
                        @else
                            {{ $money($group['daily_rate']) }} per day × {{ $group['unpaid_days'] }} unpaid days
                        @endif
                        = {{ $money(count($breakdown['rate_groups']) === 1 ? $breakdown['attendance_deduction'] : $group['contribution']) }} deduction{{ count($breakdown['rate_groups']) > 1 ? ' (contribution)' : '' }}
                    </div>
                </div>
                <div class="small text-secondary mt-1">Salary rate used on: {{ $group['date_ranges'] }}</div>
            </div>
        @endforeach
        @if(count($breakdown['rate_groups']) > 1)
            <p class="small text-secondary">Each salary rate contributes separately. The final deduction combines the unrounded contributions.</p>
        @endif
        <p class="fw-semibold mb-1">{{ count($breakdown['rate_groups']) > 1 ? 'Combined' : 'Total' }} attendance deduction: {{ $money($breakdown['attendance_deduction']) }}</p>
        <p class="small text-secondary mb-0">Daily rates and contributions are rounded for display only. The system uses full precision and rounds the combined deduction once. The saved deduction is the amount used in this payroll.</p>
    </section>
    <section class="card-custom mb-4">
        <h2 class="h6 fw-semibold mb-2">Salary rates and calendar-day calculation</h2>
        <p class="small text-secondary">Salary and regular deductions use the calendar days included in the saved calculation. Days before joining or after leaving are excluded when payroll is prepared. Salary changes use the rate applicable to each included date.</p>
        <div class="table-responsive mb-3"><table class="table table-sm"><caption class="caption-top small">Monthly salary rates used for each date range</caption><thead><tr><th>Included dates</th><th>Days</th><th class="text-end">Basic salary</th><th class="text-end">Allowances</th><th class="text-end">Regular deductions</th></tr></thead><tbody>
            @foreach($breakdown['rate_periods'] as $period)
                <tr><td class="text-nowrap">{{ \Carbon\Carbon::parse($period['from'])->format('d M') }} – {{ \Carbon\Carbon::parse($period['to'])->format('d M') }}</td><td>{{ $period['days'] }}</td><td class="text-end text-nowrap">{{ $money($period['basic']) }}</td><td class="text-end text-nowrap">{{ $money($period['allowances']) }}</td><td class="text-end text-nowrap">{{ $money($period['deductions']) }}</td></tr>
            @endforeach
        </tbody></table></div>
        <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Component</th><th>Calculation</th><th class="text-end">Saved amount</th></tr></thead><tbody>
            @foreach($breakdown['proration'] as $line)
                <tr><td>{{ $line['label'] }}</td><td class="small">({{ $line['terms'] }}) ÷ {{ $breakdown['calendar_days'] }}</td><td class="text-end text-nowrap">{{ $money($line['amount']) }}</td></tr>
            @endforeach
        </tbody></table></div>
    </section>
    <section class="card-custom mb-4 p-0 overflow-hidden">
        <h2 class="h6 mb-0"><button class="btn w-100 text-start p-3 fw-semibold d-flex justify-content-between align-items-center" type="button" data-bs-toggle="collapse" data-bs-target="#salaryAttendanceDetails" aria-expanded="false" aria-controls="salaryAttendanceDetails">Attendance used for this calculation<i class="bi bi-chevron-down ms-2"></i></button></h2>
        <div class="collapse" id="salaryAttendanceDetails">
            <p class="small text-secondary px-3 mb-3">Saved attendance used when this payroll was prepared. Times use the 24-hour format; overtime is included in working time.</p>
            <div class="table-responsive"><table class="table align-middle mb-0" id="salaryAttendanceTable"><thead><tr><th>Date</th><th>Day type</th><th>Attendance</th><th>Times</th><th>Salary effect</th></tr></thead><tbody>
                @foreach($breakdown['days'] as $day)
                    <tr data-date="{{ $day['date'] }}">
                        <td class="text-nowrap">{{ $day['label'] }}</td><td>{{ $day['day_type'] }}</td><td>{{ $day['attendance'] }}</td>
                        <td class="small text-nowrap">
                            <div>In {{ $day['clock_in'] }} · Out {{ $day['clock_out'] }}</div>
                            <div class="text-secondary">Work {{ $day['working'] }} · Break {{ $day['break'] }} · Eligible OT {{ $day['overtime'] }}</div>
                            @if($breakdown['has_ot_details'])
                                <div class="text-secondary">Payable OT {{ $day['paid_ot'] }}
                                    @if($day['ot_rate'])
                                        · {{ $money($day['ot_rate']) }}/hour
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td><span class="{{ $day['review'] ? 'text-danger' : '' }}">{{ $day['effect'] }}</span>
                            @if($day['review'] && !str_starts_with($day['effect'], 'Missing attendance'))
                                <small class="d-block text-danger">Requires review</small>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody></table></div>
        </div>
    </section>
    <p class="small text-secondary">Late arrival and recorded hours do not independently create salary deductions. {{ $breakdown['working_day_deductions'] ? 'Half-day attendance counts as half an unpaid day only on working days.' : 'This older calculation used its saved half-day deduction policy.' }} Approved unpaid leave follows the saved leave policy. {{ $breakdown['has_ot_details'] ? 'Overtime pay uses the effective hourly rate and HR-confirmed minutes saved with this payroll.' : 'This older calculation has no saved automated OT pay details.' }}</p>
@endif
@endsection
