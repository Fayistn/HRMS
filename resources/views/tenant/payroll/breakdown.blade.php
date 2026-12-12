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
    $amount = static fn ($value): string => $value === null ? '—' : trim(substr($money($value), strlen($currency)));
    $person = $slip->employee_snapshot ?? [];
    $canViewPayroll = auth()->user()->hasPermission('view_payroll');
    $isDraft = $slip->payroll->status === 'draft';
    $attendanceUser = auth()->user();
    $canLogUnmarkedAttendance = $isDraft && $slip->employee && !$slip->employee->trashed()
        && $slip->employee->employment_status === 'active' && $attendanceUser->hasPermission('manage_attendance')
        && $attendanceUser->hasAnyPermission(['view_own_attendance', 'view_team_attendance', 'view_attendance'])
        && ($attendanceUser->hasPermission('view_attendance')
            || ($attendanceUser->employee_id !== null && ($attendanceUser->employee_id === $slip->employee_id
                || ($attendanceUser->hasPermission('view_team_attendance') && $slip->employee->reporting_manager_id === $attendanceUser->employee_id))));
@endphp
@push('styles')
<style>
    .salary-breakdown { max-width: 1200px; margin-inline: auto; }
    .salary-breakdown .card-custom { padding: 1.25rem; }
    .salary-breakdown .salary-step { display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; border-radius: 50%; background: var(--bs-primary-bg-subtle, #e8efff); color: var(--bs-primary); font-size: .75rem; margin-right: .5rem; }
    .salary-breakdown .salary-amount { font-variant-numeric: tabular-nums; }
    .salary-breakdown .salary-formula { background: var(--bs-tertiary-bg, #f8f9fa); border-radius: .5rem; padding: 1rem; }
    .salary-breakdown .table td, .salary-breakdown .table th { padding-block: .6rem; }
    .salary-breakdown .salary-collapse[aria-expanded="true"] .bi-chevron-down { transform: rotate(180deg); }
    .salary-breakdown .salary-unmarked { border-color: #e9d49e; }
    .salary-breakdown .salary-unmarked-note { padding: .85rem 1rem; border-radius: .4rem; background: #fffaf0; color: #775914; }
    .salary-breakdown .salary-attendance-table { min-width: 850px; font-size: .8rem; }
    .salary-breakdown .salary-attendance-table th { font-size: .7rem; }
    .salary-breakdown .salary-attendance-table td { padding-block: .85rem; }
    .salary-breakdown .salary-indicator { display: inline-flex; align-items: center; gap: .35rem; cursor: help; white-space: nowrap; font-variant-numeric: tabular-nums; border-radius: .2rem; }
    .salary-breakdown .salary-indicator:focus-visible { outline: 2px solid var(--bs-primary); outline-offset: 3px; }
    .salary-breakdown .salary-time-indicators { display: flex; gap: .8rem; margin-top: .3rem; font-size: .72rem; }
    .salary-breakdown .salary-day-earnings .salary-indicator { display: flex; width: max-content; margin-block: .15rem; font-weight: 600; }
    .salary-breakdown .salary-review-icon { font-size: .7rem; }
    .salary-breakdown .salary-earnings-legend { display: flex; flex-wrap: wrap; gap: 1rem; font-size: .75rem; }
    .salary-breakdown .salary-earnings-legend span { display: inline-flex; gap: .35rem; align-items: center; }
    @media (max-width: 575.98px) {
        .salary-breakdown .card-custom { padding: 1rem; }
        .salary-breakdown .salary-amount { font-size: 1rem !important; }
        .salary-breakdown .salary-unmarked-table thead { display: none; }
        .salary-breakdown .salary-unmarked-table tr { display: grid; grid-template-columns: 1fr auto; align-items: center; padding-block: .85rem; border-top: 1px solid var(--bs-border-color); }
        .salary-breakdown .salary-unmarked-table td { border: 0; padding: 0; }
        .salary-breakdown .salary-unmarked-table .unmarked-kind { display: none; }
        .salary-breakdown .unmarked-weekday { display: block; }
        .salary-breakdown .unmarked-status { grid-column: 1; grid-row: 2; margin-top: .25rem; }
        .salary-breakdown .unmarked-action { grid-column: 2; grid-row: 1 / 3; margin-left: .5rem; }
    }
</style>
@endpush
<div class="salary-breakdown">
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Salary calculation breakdown</h3>
        <p class="text-secondary mb-2">{{ $person['name'] ?? $slip->employee?->full_name }} · {{ $person['code'] ?? $slip->employee?->employee_code }} · {{ $slip->payroll->formatted_period }}</p>
        <span class="badge {{ $slip->payroll->status_badge_class }}">{{ $slip->payroll->status_label }}</span>
        @if($isDraft && $breakdown['pending_days'] > 0)<span class="badge bg-warning-subtle text-warning-emphasis ms-1">Provisional salary</span>@endif
        <span class="badge {{ $slip->status_badge_class }} ms-1">{{ $slip->status_label }}</span>
        <span class="small text-secondary ms-2">{{ $currency }}</span>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ $canViewPayroll ? route('tenant.payroll.show', $slip->payroll) : route('tenant.payroll.my_slips') }}" class="btn btn-light border"><i class="bi bi-arrow-left me-1"></i>Back</a>
        <a href="{{ route('tenant.payroll.print_slip', $slip) }}" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="bi bi-printer me-1"></i>Print payslip</a>
    </div>
</div>
@if($slip->payroll->status === 'draft')
    @if(!($breakdown['pending_days'] > 0))
    <div class="alert alert-warning">Draft calculation. Review attendance and salary inputs before approval. Changes made after this calculation require the draft to be recalculated.</div>
    @endif
@endif
@foreach($breakdown['warnings'] as $warning)
    <div class="alert alert-warning">{{ $warning }}</div>
@endforeach
<section class="card-custom mb-4" aria-labelledby="salaryEquationHeading">
    <h2 class="h6 fw-semibold mb-1" id="salaryEquationHeading">Salary summary</h2>
    <p class="small text-secondary mb-3">Earnings − attendance deductions − other deductions = net payable</p>
    <div class="row g-3" id="salaryEquation">
        @foreach(['gross' => 'Earnings', 'attendance_deduction' => 'Less: attendance deductions', 'other_deductions' => 'Less: other deductions', 'net' => 'Net payable'] as $key => $label)
            <div class="col-6 col-xl-3"><span class="small text-secondary d-block mb-1">{{ $label }}</span><strong class="fs-5 salary-amount {{ $key === 'net' ? 'text-success' : '' }}" data-total="{{ $key }}">{{ $money($breakdown[$key]) }}</strong></div>
        @endforeach
    </div>
    @if($slip->payroll->status === 'draft' && $breakdown['pending_days'] > 0)
        <p class="small text-warning-emphasis mt-3 mb-0">Net payable is provisional. Review the unmarked attendance below and recalculate this draft.</p>
    @endif
    @if($breakdown['attendance_deduction'] === null)
        <p class="small text-secondary mt-3 mb-0">Total deductions: {{ $money($breakdown['deductions']) }}. The saved record does not separate attendance deductions from other deductions.</p>
    @endif
</section>
@include('tenant.payroll.partials.unmarked-attendance')
<div class="row g-4 mb-4">
    @foreach(['earnings' => ['Earnings', 'gross', 'Total earnings'], 'deduction_lines' => ['Deductions', 'deductions', 'Total deductions']] as $list => [$heading, $total, $totalLabel])
        <section class="col-lg-6">
            <div class="card-custom h-100">
                <h2 class="h6 fw-semibold mb-3"><span class="salary-step" aria-hidden="true">{{ $list === 'earnings' ? '1' : '2' }}</span>{{ $heading }}</h2>
                <table class="table table-sm mb-0"><tbody>
                    @foreach($breakdown[$list] as $line)
                        @if(\App\Services\Tenant\Money::minor($line['amount']) !== 0 || in_array($line['label'], ['Basic salary', 'Overtime pay'], true))
                            <tr><td>{{ $line['label'] }}</td><td class="text-end text-nowrap salary-amount">{{ $money($line['amount']) }}</td></tr>
                        @endif
                    @endforeach
                    <tr class="table-light"><th>{{ $totalLabel }}</th><th class="text-end text-nowrap salary-amount">{{ $money($breakdown[$total]) }}</th></tr>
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
<section class="card-custom mb-4" id="salaryOvertime" aria-labelledby="salaryOvertimeHeading">
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <h2 class="h6 fw-semibold mb-0" id="salaryOvertimeHeading">Overtime pay calculation</h2>
        @if($breakdown['ot_pay'] !== null)<strong class="text-success salary-amount" data-ot-total>{{ $money($breakdown['ot_pay']) }}</strong>@endif
    </div>
    @if(!$breakdown['has_ot_details'])
        <p class="small text-secondary mb-0">OT calculation details unavailable for this older payslip. Available saved earnings remain unchanged.</p>
    @else
        <p class="small text-secondary mb-3">Only HR-confirmed overtime is paid. This amount is already included in earnings above.</p>
        @if(($breakdown['ot_review_days'] ?? 0) > 0)
            <div class="alert alert-warning small">{{ $breakdown['ot_review_days'] }} attendance date(s) had OT requiring review when this calculation was saved. Unconfirmed OT is not included in pay. For a draft, HR must confirm it and recalculate before approval. See the attendance details below.</div>
        @endif
        @forelse($breakdown['ot_groups'] as $group)
            <div class="salary-formula mb-3" data-ot-group>
                <div class="row g-3 mb-3">
                    <div class="col-6 col-md-4"><span class="small text-secondary d-block">OT rate per hour</span><strong data-ot-rate>{{ $money($group['rate']) }}</strong></div>
                    <div class="col-6 col-md-4"><span class="small text-secondary d-block">Confirmed payable time</span><strong data-ot-minutes>{{ \App\Support\DurationFormatter::compact($group['minutes']) }}</strong><span class="small text-secondary d-block">{{ $group['minutes'] }} minutes</span></div>
                    <div class="col-12 col-md-4"><span class="small text-secondary d-block">OT earning at this rate</span><strong data-ot-contribution>{{ $money($group['contribution']) }}</strong></div>
                </div>
                <p class="mb-1 fw-medium">{{ $money($group['rate']) }}/hour × ({{ $group['minutes'] }} minutes ÷ 60) = {{ $money($group['contribution']) }}</p>
                <p class="small text-secondary mb-0">Confirmed work: {{ $group['date_ranges'] }}</p>
                @if(($group['rate_details']['rate_method'] ?? null) === 'percentage')
                    @php
                        $rateDetails = $group['rate_details'];
                    @endphp
                    <div class="border-top mt-3 pt-3 small">
                    <p class="fw-semibold mb-2">How the {{ $rateDetails['percentage'] }}% OT rate was set</p>
                    @if(($rateDetails['rate_basis'] ?? null) === 'calendar_schedule')
                        <p class="mb-1">{{ $money($rateDetails['basic_monthly_salary']) }} basic salary ÷ ({{ $rateDetails['calendar_days'] }} calendar days × {{ \App\Support\DurationFormatter::compact($rateDetails['standard_day_minutes']) }} scheduled work per day) = {{ $money($rateDetails['basic_hourly_rate']) }} basic pay per hour.</p>
                    @else
                        <p class="mb-1">{{ $money($rateDetails['basic_monthly_salary']) }} basic salary ÷ {{ $rateDetails['base_monthly_hours'] }} monthly hours = {{ $money($rateDetails['basic_hourly_rate']) }} basic pay per hour.</p>
                    @endif
                    <p class="mb-1">Basic pay per hour × {{ $rateDetails['percentage'] }}% = {{ $money($group['rate']) }} OT rate per hour.</p>
                    <span class="text-secondary">Basic hourly pay is rounded for display; the OT rate uses its full precision.</span>
                    </div>
                @endif
            </div>
        @empty<p class="mb-0">No confirmed payable OT was included.</p>@endforelse
        @if($breakdown['ot_groups'])
            <p class="small text-secondary mb-0">All rate contributions are added before rounding the final OT pay. Rounded rows may differ slightly from the saved total.</p>
        @endif
    @endif
</section>
@if(! $breakdown['has_details'])
    <div class="alert alert-info">Attendance calculation details are unavailable for this older payslip. The available saved salary amounts are shown above.</div>
@else
    <section class="card-custom mb-4" aria-labelledby="attendanceDeductionHeading">
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
            <h2 class="h6 fw-semibold mb-0" id="attendanceDeductionHeading">Attendance deduction calculation</h2>
            <strong class="salary-amount">{{ $money($breakdown['attendance_deduction']) }}</strong>
        </div>
        <div class="row g-3">
            @foreach(['included_days' => 'Included calendar days', 'full_unpaid_days' => 'Full unpaid days', 'half_unpaid_days' => 'Unpaid half-days', 'unpaid_days' => 'Combined unpaid days'] as $key => $label)
                <div class="col-6 col-md-3"><span class="small text-secondary d-block">{{ $label }}</span><strong data-count="{{ $key }}">{{ $breakdown[$key] }}{{ $key === 'included_days' ? ' / '.$breakdown['calendar_days'] : '' }}</strong></div>
            @endforeach
        </div>
        <p class="small text-secondary mt-2 mb-0">Included calendar days show the employment period, not confirmed attendance.</p>
        <p class="small text-secondary mt-3 mb-3">{{ $breakdown['full_unpaid_days'] }} full unpaid days + {{ $breakdown['half_unpaid_days'] }} half-days × 0.5 = {{ $breakdown['unpaid_days'] }} unpaid days. Paid leave is not deducted; overlapping leave and attendance are counted once.</p>
        <p class="small text-secondary mt-3">Based on {{ strtolower($breakdown['basis_label']) }} · {{ $breakdown['divisor_label'] }}: {{ $breakdown['divisor'] }}</p>
        @foreach($breakdown['rate_groups'] as $group)
            <div class="salary-formula mb-2" data-deduction-group>
                <div class="fw-medium text-break">
                    <span class="text-secondary small d-block mb-1">1. Find the daily salary</span>
                    {{ $money($group['basis']) }} {{ strtolower($breakdown['basis_label']) }} ÷ {{ $breakdown['divisor'] }} {{ strtolower($breakdown['divisor_label']) }}
                    = {{ $group['daily_rate_rounded'] ? 'approximately ' : '' }}{{ $money($group['daily_rate']) }} per day
                    <div class="mt-3">
                        <span class="text-secondary small d-block mb-1">2. Apply unpaid days</span>
                        @if($group['daily_rate_rounded'])
                            {{ $group['unpaid_days'] }} unpaid days at the unrounded daily rate
                        @else
                            {{ $money($group['daily_rate']) }} per day × {{ $group['unpaid_days'] }} unpaid days
                        @endif
                        = {{ $money($group['contribution']) }} deduction{{ count($breakdown['rate_groups']) > 1 ? ' (contribution)' : '' }}
                    </div>
                </div>
                <div class="small text-secondary mt-1">Salary rate used on: {{ $group['date_ranges'] }}</div>
            </div>
        @endforeach
        @if(count($breakdown['rate_groups']) > 1)
            <p class="small text-secondary">Each salary rate contributes separately. The final deduction combines the unrounded contributions.</p>
        @endif
        <p class="small text-secondary mt-3 mb-0">Daily rates are rounded for display. The final deduction uses full precision and is rounded once. Saved payslip totals remain the amounts payable.</p>
    </section>
    <section class="card-custom mb-4 p-0 overflow-hidden">
        <h2 class="h6 mb-0"><button class="btn w-100 text-start p-3 fw-semibold d-flex justify-content-between align-items-center salary-collapse" type="button" data-bs-toggle="collapse" data-bs-target="#salaryProrationDetails" aria-expanded="false" aria-controls="salaryProrationDetails">Salary changes and joining / leaving calculation<i class="bi bi-chevron-down ms-2" aria-hidden="true"></i></button></h2>
        <div class="collapse p-3" id="salaryProrationDetails">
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
        </div>
    </section>
    <section class="card-custom mb-4 p-0 overflow-hidden">
        <h2 class="h6 mb-0"><button class="btn w-100 text-start p-3 fw-semibold d-flex justify-content-between align-items-center salary-collapse" type="button" data-bs-toggle="collapse" data-bs-target="#salaryAttendanceDetails" aria-expanded="false" aria-controls="salaryAttendanceDetails">Attendance used for this calculation<i class="bi bi-chevron-down ms-2" aria-hidden="true"></i></button></h2>
        <div class="collapse" id="salaryAttendanceDetails">
            <div class="px-3 pb-3">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                    <div class="salary-earnings-legend text-secondary">
                        <span><i class="bi bi-briefcase" aria-hidden="true"></i>Basic salary</span>
                        <span class="text-success"><i class="bi bi-lightning-charge" aria-hidden="true"></i>Confirmed OT pay</span>
                        <span class="text-warning-emphasis"><i class="bi bi-exclamation-circle" aria-hidden="true"></i>Review pending</span>
                    </div>
                    <span class="badge bg-light text-secondary border">Amounts in {{ $currency }}</span>
                </div>
                <p class="small text-secondary mb-1">Each day shows basic salary after its unpaid deduction, plus confirmed OT pay. Monthly allowances are shown separately below. Paid leave and days off can still earn basic salary. Hover or tap an icon for details.</p>
                <p class="small text-secondary mb-0">Saved attendance used when this payroll was prepared. Times follow the company time format; eligible OT is part of total worked time.</p>
            </div>
            <div class="table-responsive"><table class="table align-middle mb-0 salary-attendance-table" id="salaryAttendanceTable"><thead><tr><th scope="col">Date</th><th scope="col">Day type</th><th scope="col">Attendance</th><th scope="col">Time breakdown</th><th scope="col">Earnings</th><th scope="col">Salary effect</th></tr></thead><tbody>
                @foreach($breakdown['days'] as $day)
                    <tr data-date="{{ $day['date'] }}">
                        <td class="text-nowrap">{{ $day['label'] }}</td><td>{{ $day['day_type'] }}</td><td>{{ $day['attendance'] }}</td>
                        <td class="small text-nowrap">
                            <div class="text-secondary">In {{ \App\Support\CompanyTime::clockLabel($day['clock_in']) }} · Out {{ \App\Support\CompanyTime::clockLabel($day['clock_out']) }}</div>
                            <div class="salary-time-indicators text-secondary">
                                @include('tenant.payroll.partials.breakdown-indicator', ['icon' => 'bi-clock', 'value' => $day['working'], 'hint' => 'Total worked: '.$day['working'].'. Includes eligible overtime.'])
                                @include('tenant.payroll.partials.breakdown-indicator', ['icon' => 'bi-cup-hot', 'value' => $day['break'], 'hint' => 'Recorded unpaid break: '.$day['break'].'. Already deducted from worked time.'])
                                @include('tenant.payroll.partials.breakdown-indicator', ['icon' => 'bi-lightning-charge', 'value' => $day['overtime'], 'hint' => 'Eligible OT: '.$day['overtime'].'. Confirmed payable OT: '.$day['paid_ot'].'. Eligible OT is part of total worked time.'])
                            </div>
                        </td>
                        <td class="salary-day-earnings text-nowrap">
                            @php
                                $basicHint = $day['basic_earning'] === null ? 'Basic salary unavailable: not included in the saved calculation.'
                                    : 'Basic salary: '.$money($day['basic_earning']).'. '.$money($day['basic_monthly']).' monthly basic salary ÷ '.$breakdown['calendar_days'].' calendar days, less '.$money($day['daily_basic_deduction']).' basic portion of the unpaid deduction. Allowances are shown separately below; other deductions and one-time adjustments are not included here.';
                                if ($day['review'] && $day['basic_earning'] !== null) { $basicHint .= $isDraft ? ' Saved draft contribution requires review; it is not confirmed pay.' : ' Saved inputs require review; published salary remains unchanged.'; }
                                $otHint = $day['basic_earning'] === null ? 'OT amount unavailable: not included in the saved calculation.'
                                    : ($day['ot_earning'] === null ? 'OT calculation details unavailable for this saved date.'
                                        : 'OT pay: '.$money($day['ot_earning']).'. Confirmed payable OT: '.$day['paid_ot'].($day['ot_rate'] ? ' at '.$money($day['ot_rate']).'/hour.' : '. No payable overtime recorded.'));
                                if ($day['ot_review']) { $otHint .= ' HR review was pending when this calculation was saved. Eligible OT is not paid until confirmed.'; }
                            @endphp
                            <div data-daily-basic="{{ $day['basic_earning'] }}">
                                @include('tenant.payroll.partials.breakdown-indicator', ['icon' => 'bi-briefcase', 'value' => $amount($day['basic_earning']), 'hint' => $basicHint, 'indicatorClass' => 'text-secondary', 'pending' => $day['review'] && $day['basic_earning'] !== null])
                            </div>
                            <div data-daily-ot="{{ $day['ot_earning'] }}">
                                @include('tenant.payroll.partials.breakdown-indicator', ['icon' => 'bi-lightning-charge', 'value' => $amount($day['ot_earning']), 'hint' => $otHint, 'indicatorClass' => $day['ot_earning'] !== null && $day['ot_earning'] !== '0.00' ? 'text-success' : 'text-secondary', 'pending' => $day['ot_review']])
                            </div>
                        </td>
                        <td><span class="{{ $day['review'] ? 'text-danger' : '' }}">{{ $day['effect'] }}</span>
                            @if($day['unpaid_units'] > 0)<small class="d-block text-danger">−{{ $money($day['daily_attendance_deduction']) }}</small>@endif
                            @if($day['review'] && !str_starts_with($day['effect'], 'Missing attendance'))
                                <small class="d-block text-danger">Requires review</small>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody><tfoot><tr class="table-light"><th scope="row" colspan="4">Saved contributions</th><td class="salary-day-earnings">
                <div data-daily-basic-total="{{ $breakdown['daily_basic_total'] }}">
                    @include('tenant.payroll.partials.breakdown-indicator', ['icon' => 'bi-briefcase', 'value' => $amount($breakdown['daily_basic_total']), 'hint' => 'Basic salary after the basic portion of unpaid deductions, using aggregate rounding. Allowances are added separately below; this is not net payable.', 'indicatorClass' => 'text-secondary'])
                </div>
                @include('tenant.payroll.partials.breakdown-indicator', ['icon' => 'bi-lightning-charge', 'value' => $amount($breakdown['ot_pay']), 'hint' => 'Saved overtime pay, already included in the salary summary.', 'indicatorClass' => 'text-success'])
            </td><td class="small text-secondary">Basic salary and OT only</td></tr></tfoot></table></div>
            @include('tenant.payroll.partials.daily-salary-summary')
            <p class="small text-secondary px-3 pb-3 mb-0">Daily contributions are rounded for display and may differ slightly from the totals calculated before rounding. Draft amounts for unmarked attendance remain provisional. Saved payslip amounts remain authoritative.</p>
        </div>
    </section>
    <p class="small text-secondary">Late arrival and recorded hours do not independently create salary deductions. {{ $breakdown['working_day_deductions'] ? 'Half-day attendance counts as half an unpaid day only on working days.' : 'This older calculation used its saved half-day deduction policy.' }} Approved unpaid leave follows the saved leave policy. {{ $breakdown['has_ot_details'] ? 'Overtime pay uses the effective hourly rate and HR-confirmed minutes saved with this payroll.' : 'This older calculation has no saved automated OT pay details.' }}</p>
@endif
</div>
@endsection
@push('scripts')
<script>
    $(function () {
        const indicators = document.querySelectorAll('.salary-breakdown .salary-indicator');
        indicators.forEach(function (element) {
            const tooltip = new bootstrap.Tooltip(element, { container: 'body', trigger: 'hover focus click', html: false });
            $(element).on('keydown', function (event) {
                if (event.key === 'Escape') { tooltip.hide(); }
                if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); tooltip.toggle(); }
            });
        });
        $(document).on('click', function (event) {
            if (!$(event.target).closest('.salary-indicator').length) {
                indicators.forEach(function (element) { bootstrap.Tooltip.getInstance(element)?.hide(); });
            }
        });
        $('#salaryAttendanceDetails').on('hide.bs.collapse', function () {
            indicators.forEach(function (element) { bootstrap.Tooltip.getInstance(element)?.hide(); });
        });
    });
</script>
@endpush
