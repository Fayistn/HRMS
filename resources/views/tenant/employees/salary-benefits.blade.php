@extends('tenant.layouts.app')

@section('title', 'Salary & Benefits')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div class="d-flex align-items-center gap-3">
        @if(auth()->user()->hasPermission('view_employees'))
        <a href="{{ route('tenant.employees.index') }}" class="btn btn-light border" title="Back to Employees">
            <i class="bi bi-arrow-left"></i>
        </a>
        @endif
        <div>
            <h3 class="fw-bold mb-1">Salary &amp; Benefits</h3>
            <p class="text-secondary mb-0">Record dated salary revisions. Tax and pension amounts must be supplied by your payroll reviewer.</p>
        </div>
    </div>
</div>

@if(request()->filled('employee_id'))
    <div class="mb-3"><a href="{{ route('tenant.salary_structures.index') }}" class="btn btn-sm btn-light border">Show all employee packages</a></div>
@endif
<!-- Filters Card -->
<div class="card-custom p-3 mb-4 shadow-sm">
    <form method="GET" action="{{ route('tenant.salary_structures.index') }}" class="row g-2 align-items-center">
        @if(request()->filled('employee_id'))<input type="hidden" name="employee_id" value="{{ request('employee_id') }}">@endif
        <div class="col-12 col-md-4">
            <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search employee name or code...">
        </div>
        <div class="col-12 col-md-3">
            <select name="branch_id" class="form-select">
                <option value="">All Branches</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" {{ request('branch_id') == $branch->id ? 'selected' : '' }}>
                        {{ $branch->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-3">
            <select name="department_id" class="form-select">
                <option value="">All Departments</option>
                @foreach($departments as $dept)
                    <option value="{{ $dept->id }}" {{ request('department_id') == $dept->id ? 'selected' : '' }}>
                        {{ $dept->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary w-100">Filter</button>
            @if(request()->anyFilled(['search', 'branch_id', 'department_id']))
                <a href="{{ route('tenant.salary_structures.index') }}" class="btn btn-light border" title="Reset Filters"><i class="bi bi-x-lg"></i></a>
            @endif
        </div>
    </form>
</div>

<!-- Salary Matrix Table -->
<div class="card-custom p-0 overflow-hidden shadow-sm">
    <div class="p-3 border-bottom">
        <h5 class="mb-1">Current salary &amp; benefits</h5>
        <p class="small text-secondary mb-0">Salary and OT settings in use on {{ now()->format('d M Y') }}. Each row includes both.</p>
    </div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Basic Salary</th>
                    <th>Monthly Allowances</th>
                    <th>Gross Salary</th>
                    <th>Regular Deductions</th>
                    <th>Net Base Salary</th>
                    <th>Current OT / hour</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($employees as $emp)
                @php
                    $package = $currentPackages[$emp->id];
                    $basic = (float) $package['basic_salary'];
                    $allowances = array_sum(array_map(fn ($key) => (float) $package[$key], ['housing_allowance', 'transport_allowance', 'medical_allowance', 'other_allowances']));
                    $gross = $basic + $allowances;
                    $deductions = array_sum(array_map(fn ($key) => (float) $package[$key], \App\Services\Tenant\SalaryHistoryService::DEDUCTIONS));
                    $net = max(0, $gross - $deductions);
                @endphp
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="avatar-placeholder avatar-sm">
                                {{ strtoupper(substr($emp->first_name, 0, 1)) }}
                            </div>
                            <div>
                                @if(auth()->user()->hasPermission('view_employees'))
                                <a href="{{ route('tenant.employees.show', $emp) }}" class="fw-semibold text-dark text-decoration-none">
                                    {{ $emp->full_name }}
                                </a>
                                @else
                                    <span class="fw-semibold">{{ $emp->full_name }}</span>
                                @endif
                                <small class="text-muted d-block font-monospace">{{ $emp->employee_code }} • {{ $emp->department?->name ?? '—' }}</small>
                            </div>
                        </div>
                    </td>
                    <td class="fw-semibold text-dark">{{ number_format($basic, 2) }}</td>
                    <td class="text-success fw-semibold">+{{ number_format($allowances, 2) }}</td>
                    <td class="fw-semibold text-dark">{{ number_format($gross, 2) }}</td>
                    <td class="text-danger fw-semibold">-{{ number_format($deductions, 2) }}</td>
                    <td class="fw-bold text-success fs-6">{{ number_format($net, 2) }}</td>
                    <td>{{ ($currentOvertime[$emp->id]['enabled'] ?? false) ? (($currentOvertime[$emp->id]['error'] ?? null) ? 'Schedule required' : (request()->attributes->get('tenant')?->currency.' '.$currentOvertime[$emp->id]['hourly_rate'])) : 'Disabled' }}@include('tenant.employees._overtime_rate_details', ['overtimePolicy' => $currentOvertime[$emp->id]])
                        @if($period = $currentPeriods[$emp->id])
                            <small class="text-secondary d-block">From {{ \Carbon\Carbon::parse($period['from'])->format('d M Y') }}@if($period['to'])<br>Until {{ \Carbon\Carbon::parse($period['to'])->format('d M Y') }}@endif</small>
                        @else
                            <small class="text-secondary d-block">No current dated package</small>
                        @endif
                        @if(($currentOvertime[$emp->id]['rate_basis'] ?? null) === 'calendar_schedule')<small class="text-secondary d-block">Preview for {{ now()->format('M Y') }}</small>@endif
                    </td>
                    <td class="text-end">
                        <button type="button" class="btn btn-sm btn-light border edit-salary-btn"
                            data-bs-toggle="modal"
                            data-bs-target="#editSalaryModal"
                            data-employee-id="{{ $emp->id }}"
                            data-employee-name="{{ $emp->full_name }}"
                            data-package-url="{{ route('tenant.salary_structures.package', $emp) }}"
                            data-ot-schedule-url="{{ route('tenant.salary_structures.overtime_schedule', $emp) }}">
                            <i class="bi bi-pencil me-1"></i> Revise Package
                        </button>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-5 text-secondary">
                        No active employees found matching criteria.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($employees->hasPages())
    <div class="p-3 d-flex justify-content-center border-top">
        {{ $employees->links() }}
    </div>
    @endif
</div>

<!-- Modal: Edit Salary Structure -->
<div class="modal fade" id="editSalaryModal" tabindex="-1" aria-labelledby="editSalaryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" id="salaryStructureForm" action="" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="editSalaryModalLabel">Compensation Package - <span id="modalEmpName" class="text-primary">—</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label for="salary-month" class="form-label">Salary month <span class="required-field-marker" aria-hidden="true">*</span></label>
                        <input id="salary-month" type="month" class="form-control" value="{{ now()->format('Y-m') }}" required>
                        <small class="text-secondary">Choosing a month sets the effective date to its first day.</small>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="salary-effective" class="form-label">Effective from <span class="required-field-marker" aria-hidden="true">*</span></label>
                        <input id="salary-effective" type="date" name="effective_from" class="form-control" value="{{ now()->startOfMonth()->toDateString() }}" required>
                        <small class="text-secondary">Choose another day if the change starts during the month.</small>
                    </div>
                    <div class="col-12">
                        <label for="salary-reason" class="form-label">Reason for revision <span class="required-field-marker" aria-hidden="true">*</span></label>
                        <input id="salary-reason" name="reason" class="form-control" maxlength="500" required>
                    </div>
                </div>
                <p class="small text-secondary">You can save multiple changes for the same effective date. The latest saved package applies from that date; earlier entries stay in history. Approved or paid payroll cannot be changed.</p>
                <div id="salary-package-notice" class="alert alert-light border small" role="status" aria-live="polite"></div>
                <div class="row g-3 mb-4">
                    <div class="col-12 col-md-6">
                        <label for="calc_basic" class="form-label fw-semibold">Base Monthly Salary <span class="required-field-marker" aria-hidden="true">*</span></label>
                        <input type="number" step="0.01" name="basic_salary" id="calc_basic" class="form-control form-control-lg fw-bold" required>
                    </div>
                </div>

                <h6 class="fw-bold text-dark border-bottom pb-2 mb-3"><i class="bi bi-plus-circle text-success me-1"></i> Recurring Monthly Allowances (Earnings)</h6>
                <div class="row g-3 mb-4">
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Housing (HRA)</label>
                        <input type="number" step="0.01" name="housing_allowance" id="calc_housing" class="form-control calc-allowance" value="0.00">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Transport</label>
                        <input type="number" step="0.01" name="transport_allowance" id="calc_transport" class="form-control calc-allowance" value="0.00">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Medical</label>
                        <input type="number" step="0.01" name="medical_allowance" id="calc_medical" class="form-control calc-allowance" value="0.00">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold">Other Allowances</label>
                        <input type="number" step="0.01" name="other_allowances" id="calc_other_allow" class="form-control calc-allowance" value="0.00">
                    </div>
                </div>

                <h6 class="fw-bold text-dark border-bottom pb-2 mb-3"><i class="bi bi-dash-circle text-danger me-1"></i> Fixed Monthly Deductions</h6>
                <div class="row g-3 mb-4">
                    <div class="col-6 col-md-4">
                        <label class="form-label small fw-semibold">Income Tax / TDS</label>
                        <input type="number" step="0.01" name="tax_deduction" id="calc_tax" class="form-control calc-deduction" value="0.00">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label small fw-semibold">Pension / Social Security</label>
                        <input type="number" step="0.01" name="provident_fund_pension" id="calc_pension" class="form-control calc-deduction" value="0.00">
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label small fw-semibold">Other Deductions</label>
                        <input type="number" step="0.01" name="other_deductions" id="calc_other_ded" class="form-control calc-deduction" value="0.00">
                    </div>
                </div>

                <h6 class="fw-bold border-bottom pb-2">Overtime pay</h6>
                <input type="hidden" name="overtime_enabled" value="0">
                <div class="form-check mb-3"><input id="calc_ot_enabled" class="form-check-input" type="checkbox" name="overtime_enabled" value="1"><label for="calc_ot_enabled" class="form-check-label">OT pay enabled</label></div>
                <div class="mb-3"><label for="calc_ot_method" class="form-label">OT calculation method <span class="required-field-marker ot-required" hidden>*</span></label><select id="calc_ot_method" name="overtime_rate_method" class="form-select" disabled><option value="fixed">Fixed hourly rate</option><option value="percentage">Percentage of basic hourly pay</option></select></div>
                <div id="ot-fixed-fields" class="mb-3"><label for="calc_ot_rate" class="form-label">OT rate per hour ({{ request()->attributes->get('tenant')?->currency }}) <span class="required-field-marker ot-required" hidden>*</span></label><input id="calc_ot_rate" name="overtime_hourly_rate" type="number" step="0.01" min="0.01" max="999999999.99" class="form-control" disabled></div>
                <div id="ot-percentage-fields" hidden>
                    <input id="calc_ot_schedule_token" type="hidden" name="overtime_schedule_token" disabled>
                    <div id="ot-schedule-notice" class="alert alert-light border small" role="status"></div>
                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6"><label for="calc_ot_percentage" class="form-label">OT percentage <span class="required-field-marker">*</span></label><div class="input-group"><input id="calc_ot_percentage" name="overtime_percentage" type="number" step="0.01" min="0.01" max="1000" class="form-control" disabled><span class="input-group-text">%</span></div><small class="text-secondary">150% pays 1.5 times basic hourly pay.</small></div>
                        <div class="col-12 col-md-6"><label for="calc_ot_basic_hourly" class="form-label">Basic hourly pay — automatically calculated ({{ request()->attributes->get('tenant')?->currency }})</label><input id="calc_ot_basic_hourly" class="form-control" readonly placeholder="—"></div>
                        <div class="col-12 col-md-6"><label for="calc_ot_computed" class="form-label">Calculated OT rate per hour ({{ request()->attributes->get('tenant')?->currency }})</label><input id="calc_ot_computed" class="form-control fw-semibold" readonly placeholder="—"></div>
                    </div>
                    <p class="small text-secondary">Basic salary ÷ (calendar days in the payroll month × scheduled working hours per day) × OT percentage. The rate is calculated for each attendance month using the salary and schedule valid on that date. The hourly display is rounded; calculations use exact scheduled minutes.</p>
                </div>
                <p class="small text-secondary">Uses this revision’s effective date. OT is paid separately for HR-confirmed minutes; it is not included in the monthly base salary below.</p>
                <!-- Live Computed Summary Bar -->
                <div class="alert alert-light border d-flex justify-content-between align-items-center py-2 px-3 mb-0">
                    <div>
                        <small class="text-muted d-block">Gross Salary:</small>
                        <strong class="text-dark" id="calc_gross_preview">0.00</strong>
                    </div>
                    <div>
                        <small class="text-muted d-block">Total Deductions:</small>
                        <strong class="text-danger" id="calc_ded_preview">0.00</strong>
                    </div>
                    <div class="text-end">
                        <small class="text-muted d-block">Expected Net Monthly Pay:</small>
                        <h5 class="fw-bold text-success mb-0" id="calc_net_preview">0.00</h5>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Salary Revision</button>
            </div>
        </form>
    </div>
</div>

<div class="card-custom p-3 mt-4">
    <h5>Salary &amp; benefits change history</h5>
    <p class="small text-secondary">Shows what changed in each save. An OT-only change keeps the salary in that package. See the current salary and OT together above.</p>
    <div class="table-responsive"><table class="table align-middle" id="salary-change-history">
        <thead><tr><th>Employee</th><th>Effective from</th><th>Change type</th><th>What changed</th><th>Reason</th></tr></thead>
        <tbody>@forelse($revisions as $revision)
            @php($event = $revisionChanges[$revision->id])
            <tr>
                <td>{{ $revisionNames[$revision->employee_id] ?? $revision->employee_id }}</td>
                <td>
                    <span class="text-nowrap">{{ $revision->effective_from->format('d M Y') }}</span>
                    @if($revision->created_at)<small class="text-secondary d-block">Saved {{ $revision->created_at->copy()->timezone(request()->attributes->get('tenant')?->timezone ?? config('app.timezone'))->format('d M Y, '.\App\Support\CompanyTime::pattern()) }}</small>@endif
                </td>
                <td>@foreach($event['categories'] as $category)<span class="badge bg-light text-dark border mb-1">{{ $category }}</span> @endforeach</td>
                <td style="min-width: 240px;">
                    @forelse($event['changes'] as $change)
                        <div class="{{ !$loop->last ? 'mb-2' : '' }}">
                            <strong class="small d-block">{{ $change['label'] }}</strong>
                            <div class="small d-flex flex-wrap align-items-baseline gap-1 position-relative">
                                @if($change['before'] !== null)
                                    <span class="text-secondary">@include('tenant.employees._salary_change_value', ['changeValue' => $change['before'], 'changeKind' => $change['kind']])</span>
                                    <span aria-hidden="true">→</span><span class="visually-hidden">changed to</span>
                                @endif
                                <span>@include('tenant.employees._salary_change_value', ['changeValue' => $change['after'], 'changeKind' => $change['kind']])</span>
                            </div>
                        </div>
                    @empty
                        <span class="text-secondary small">Same salary amounts and OT rule saved again.</span>
                    @endforelse
                    @if($event['compared_with_id'] === null)<small class="text-secondary d-block mt-1">No earlier saved package for this date to compare.</small>@endif
                </td>
                <td>{{ $revision->reason }}</td>
            </tr>
        @empty<tr><td colspan="5">No dated revisions yet. Add the first salary revision above.</td></tr>@endforelse</tbody>
    </table></div>
</div>
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        function recalculatePackage() {
            recalculateOvertime();
            const basic = parseFloat($('#calc_basic').val()) || 0;
            const housing = parseFloat($('#calc_housing').val()) || 0;
            const transport = parseFloat($('#calc_transport').val()) || 0;
            const medical = parseFloat($('#calc_medical').val()) || 0;
            const otherAllow = parseFloat($('#calc_other_allow').val()) || 0;

            const tax = parseFloat($('#calc_tax').val()) || 0;
            const pension = parseFloat($('#calc_pension').val()) || 0;
            const otherDed = parseFloat($('#calc_other_ded').val()) || 0;

            const gross = basic + housing + transport + medical + otherAllow;
            const totalDed = tax + pension + otherDed;
            const net = Math.max(0, gross - totalDed);

            $('#calc_gross_preview').text(gross.toFixed(2));
            $('#calc_ded_preview').text('-' + totalDed.toFixed(2));
            $('#calc_net_preview').text(net.toFixed(2));
        }

        $('#calc_basic, .calc-allowance, .calc-deduction').on('input change', recalculatePackage);
        let overtimeSchedule = null;
        let overtimeScheduleUrl = '';
        let scheduleRequest = null;
        let scheduleRequestNumber = 0;
        let packageUrl = '';
        let packageRequest = null;
        let packageRequestNumber = 0;
        let packageReady = false;
        let packageDirty = false;
        let changingDate = false;
        let loadedDate = '';
        const componentFields = {
            basic_salary: '#calc_basic', housing_allowance: '#calc_housing',
            transport_allowance: '#calc_transport', medical_allowance: '#calc_medical',
            other_allowances: '#calc_other_allow', tax_deduction: '#calc_tax',
            provident_fund_pension: '#calc_pension', other_deductions: '#calc_other_ded'
        };
        const salaryFields = Object.values(componentFields).join(', ');
        function loadPackage() {
            const requestNumber = ++packageRequestNumber;
            if (packageRequest) packageRequest.abort();
            ++scheduleRequestNumber;
            if (scheduleRequest) scheduleRequest.abort();
            overtimeSchedule = null;
            packageReady = false;
            packageDirty = false;
            $(salaryFields).val('').prop('disabled', true);
            $('#calc_ot_enabled').prop('checked', false);
            $('#calc_ot_rate, #calc_ot_percentage, #calc_ot_schedule_token').val('');
            $('#calc_ot_method').val('fixed');
            $('#salary-package-notice').removeClass('alert-warning').addClass('alert-light').text('Loading saved settings for this date…');
            updateOvertimeFields();
            recalculatePackage();
            const date = $('#salary-effective').val();
            if (!date) {
                $('#salary-package-notice').text('Choose an effective date to load the salary and OT settings.');
                return;
            }
            packageRequest = $.getJSON(packageUrl, {date}).done(function (data) {
                if (requestNumber !== packageRequestNumber) return;
                Object.entries(componentFields).forEach(([key, field]) => $(field).val(data.components[key]));
                const policy = data.overtime_policy;
                $('#calc_ot_enabled').prop('checked', !!policy.enabled);
                $('#calc_ot_method').val(policy.rate_method || 'fixed');
                $('#calc_ot_rate').val(Number(policy.hourly_rate) > 0 ? policy.hourly_rate : '');
                $('#calc_ot_percentage').val(policy.percentage || '');
                const currency = @json(request()->attributes->get('tenant')?->currency);
                let notice;
                if (data.source === 'saved') {
                    const period = data.period.from + (data.period.to ? ' to ' + data.period.to : ' onward');
                    const ot = !policy.enabled ? 'OT disabled in this package.' :
                        (policy.rate_method === 'percentage' ? 'OT: ' + policy.percentage + '% of basic hourly pay. See the rate preview below.' : 'OT: ' + currency + ' ' + policy.hourly_rate + ' per hour.');
                    notice = 'Saved package: ' + period + ' · ' + ot;
                } else {
                    notice = data.source === 'starter' ? 'No dated salary package yet. Review these starter values; OT is disabled.' : 'No saved package covers this date. Enter the salary and OT settings for the new revision.';
                }
                $('#salary-package-notice').text(notice);
                loadedDate = date;
                packageReady = true;
                $(salaryFields).prop('disabled', false);
                updateOvertimeFields();
                loadOvertimeSchedule();
                recalculatePackage();
            }).fail(function (xhr, status) {
                if (requestNumber !== packageRequestNumber || status === 'abort') return;
                $('#salary-package-notice').removeClass('alert-light').addClass('alert-warning').text(xhr.responseJSON?.message || 'Unable to load saved settings. Close and reopen the form before saving.');
            });
        }
        // Match server rounding with integer hundredths. These values are previews only.
        function hundredths(value) {
            const match = String(value).match(/^(\d{1,9})(?:\.(\d{1,2}))?$/);
            return match ? BigInt(match[1]) * 100n + BigInt((match[2] || '').padEnd(2, '0')) : null;
        }
        function roundedDecimal(numerator, denominator) {
            const cents = (numerator + denominator / 2n) / denominator;
            return String(cents / 100n) + '.' + String(cents % 100n).padStart(2, '0');
        }
        function recalculateOvertime() {
            const basic = hundredths($('#calc_basic').val());
            const monthlyMinutes = overtimeSchedule ? BigInt(overtimeSchedule.calendar_days * overtimeSchedule.standard_day_minutes) : 0n;
            const percentage = hundredths($('#calc_ot_percentage').val());
            $('#calc_ot_basic_hourly').val(basic > 0n && monthlyMinutes > 0n ? roundedDecimal(basic * 60n, monthlyMinutes) : '');
            $('#calc_ot_computed').val(basic > 0n && monthlyMinutes > 0n && percentage > 0n ? roundedDecimal(basic * 60n * percentage, monthlyMinutes * 10000n) : '');
        }
        function loadOvertimeSchedule() {
            const requestNumber = ++scheduleRequestNumber;
            if (scheduleRequest) scheduleRequest.abort();
            overtimeSchedule = null;
            $('#calc_ot_schedule_token').val('');
            $('#ot-schedule-notice').removeClass('alert-warning').addClass('alert-light').text('Loading the schedule for the effective date…');
            updateOvertimeFields();
            const date = $('#salary-effective').val();
            if (!date || !overtimeScheduleUrl) {
                $('#ot-schedule-notice').text('Choose an effective date to preview the hourly rate.');
                return;
            }
            scheduleRequest = $.getJSON(overtimeScheduleUrl, {date}).done(function (data) {
                if (requestNumber !== scheduleRequestNumber) return;
                overtimeSchedule = data;
                $('#calc_ot_schedule_token').val(data.schedule_token);
                const minutes = data.standard_day_minutes;
                const hours = Math.floor(minutes / 60) + 'h' + (minutes % 60 ? ' ' + minutes % 60 + 'm' : '');
                $('#ot-schedule-notice').text('Preview for ' + data.month + ' · ' + data.calendar_days + ' calendar days · ' + hours + ' scheduled work per day (unpaid break excluded).');
                updateOvertimeFields();
            }).fail(function (xhr, status) {
                if (requestNumber !== scheduleRequestNumber || status === 'abort') return;
                $('#ot-schedule-notice').removeClass('alert-light').addClass('alert-warning').text(xhr.responseJSON?.message || 'Unable to load the schedule. Reload the form before saving percentage OT.');
                updateOvertimeFields();
            });
        }
        function updateOvertimeFields() {
            const enabled = $('#calc_ot_enabled').is(':checked');
            const percentage = $('#calc_ot_method').val() === 'percentage';
            $('#calc_ot_enabled').prop('disabled', !packageReady);
            $('#calc_ot_method').prop('disabled', !packageReady || !enabled).prop('required', enabled);
            $('#calc_ot_rate').prop('disabled', !packageReady || !enabled || percentage).prop('required', enabled && !percentage);
            $('#calc_ot_percentage').prop('disabled', !packageReady || !enabled || !percentage).prop('required', enabled && percentage);
            $('#calc_ot_schedule_token').prop('disabled', !packageReady || !enabled || !percentage);
            $('#salaryStructureForm button[type="submit"]').prop('disabled', changingDate || !packageReady || (enabled && percentage && !overtimeSchedule));
            $('#ot-fixed-fields').prop('hidden', percentage);
            $('#ot-percentage-fields').prop('hidden', !percentage);
            $('.ot-required').prop('hidden', !enabled);
            recalculateOvertime();
        }
        $('#calc_ot_enabled, #calc_ot_method').on('change', updateOvertimeFields);
        $('#calc_ot_percentage').on('input change', recalculateOvertime);
        $(salaryFields + ', #calc_ot_enabled, #calc_ot_method, #calc_ot_rate, #calc_ot_percentage').on('input change', function () {
            if (packageReady) packageDirty = true;
        });
        async function changePackageDate() {
            if (packageDirty) {
                changingDate = true;
                updateOvertimeFields();
                $('#salary-month, #salary-effective').prop('disabled', true);
                const employeeRequest = packageRequestNumber;
                const result = await Swal.fire({
                    title: 'Load settings for this date?',
                    text: 'This replaces the unsaved salary and OT values in this form.',
                    icon: 'question', showCancelButton: true,
                    confirmButtonText: 'Load saved settings', cancelButtonText: 'Keep my changes'
                });
                changingDate = false;
                $('#salary-month, #salary-effective').prop('disabled', false);
                if (employeeRequest !== packageRequestNumber || !$('#editSalaryModal').hasClass('show')) return;
                if (!result.isConfirmed) {
                    $('#salary-effective').val(loadedDate);
                    $('#salary-month').val(loadedDate.slice(0, 7));
                    updateOvertimeFields();
                    return;
                }
            }
            loadPackage();
        }
        $('#salary-month').on('change', function () {
            const month = $(this).val();
            if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(month)) {
                packageReady = false;
                updateOvertimeFields();
                return;
            }
            $('#salary-effective').val(month + '-01');
            changePackageDate();
        });
        $('#salary-effective').on('change', function () {
            $('#salary-month').val($(this).val().slice(0, 7));
            changePackageDate();
        });

        // Populate Modal on Edit click
        $('.edit-salary-btn').on('click', function() {
            const btn = $(this);
            const empId = btn.data('employee-id');
            const empName = btn.data('employee-name');

            $('#modalEmpName').text(empName);
            $('#salaryStructureForm').attr('action', `/salary-structures/${empId}`);
            overtimeScheduleUrl = btn.attr('data-ot-schedule-url');
            packageUrl = btn.attr('data-package-url');
            $('#salary-effective').val(@json(now()->startOfMonth()->toDateString())).prop('disabled', false);
            $('#salary-month').val(@json(now()->format('Y-m'))).prop('disabled', false);
            $('#salary-reason').val('');
            loadPackage();
        });
        $('#editSalaryModal').on('hidden.bs.modal', function () {
            ++packageRequestNumber;
            ++scheduleRequestNumber;
            if (packageRequest) packageRequest.abort();
            if (scheduleRequest) scheduleRequest.abort();
            packageReady = false;
        });
        $('#salaryStructureForm').on('submit', function (event) {
            if (changingDate || !packageReady || ($('#calc_ot_enabled').is(':checked') && $('#calc_ot_method').val() === 'percentage' && !overtimeSchedule)) event.preventDefault();
        });
    });
</script>
@endpush
