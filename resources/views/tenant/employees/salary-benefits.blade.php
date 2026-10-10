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
                    <th>OT rate / hour</th>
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
                    <td>{{ ($currentOvertime[$emp->id]['enabled'] ?? false) ? (request()->attributes->get('tenant')?->currency.' '.$currentOvertime[$emp->id]['hourly_rate']) : 'Disabled' }}</td>
                    <td class="text-end">
                        <button type="button" class="btn btn-sm btn-light border edit-salary-btn"
                            data-bs-toggle="modal"
                            data-bs-target="#editSalaryModal"
                            data-employee-id="{{ $emp->id }}"
                            data-employee-name="{{ $emp->full_name }}"
                            data-basic="{{ $basic }}"
                            data-housing="{{ $package['housing_allowance'] }}"
                            data-transport="{{ $package['transport_allowance'] }}"
                            data-medical="{{ $package['medical_allowance'] }}"
                            data-other-allow="{{ $package['other_allowances'] }}"
                            data-tax="{{ $package['tax_deduction'] }}"
                            data-pension="{{ $package['provident_fund_pension'] }}"
                            data-other-ded="{{ $package['other_deductions'] }}"
                            data-ot-enabled="{{ ($currentOvertime[$emp->id]['enabled'] ?? false) ? '1' : '0' }}"
                            data-ot-rate="{{ $currentOvertime[$emp->id]['hourly_rate'] ?? '0.00' }}">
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
                <div class="row g-3 mb-3"><div class="col-md-4"><label for="salary-effective" class="form-label">Effective from</label><input id="salary-effective" type="date" name="effective_from" class="form-control" value="{{ now()->startOfMonth()->toDateString() }}" required></div><div class="col-md-8"><label for="salary-reason" class="form-label">Reason for revision</label><input id="salary-reason" name="reason" class="form-control" maxlength="500" required></div></div>
                <p class="small text-secondary">Saved revisions are preserved. Use a new effective date for subsequent changes; locked payroll cannot be rewritten.</p>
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
                <div class="mb-3"><label for="calc_ot_rate" class="form-label">OT rate per hour ({{ request()->attributes->get('tenant')?->currency }}) <span class="required-field-marker ot-required" hidden>*</span></label><input id="calc_ot_rate" name="overtime_hourly_rate" type="number" step="0.01" min="0.01" max="999999999.99" class="form-control" disabled><p class="small text-secondary mt-1">Uses this revision’s effective date. OT is paid separately for HR-confirmed minutes; it is not included in the monthly base salary below.</p></div>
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

<div class="card-custom p-3 mt-4"><h5>Salary history</h5><div class="table-responsive"><table class="table"><thead><tr><th>Employee</th><th>Effective from</th><th>Basic salary</th><th>OT rate / hour</th><th>Reason</th></tr></thead><tbody>@forelse($revisions as $revision)<tr><td>{{ $revisionNames[$revision->employee_id] ?? $revision->employee_id }}</td><td>{{ $revision->effective_from->format('d M Y') }}</td><td>{{ $revision->components['basic_salary'] }}</td><td>{{ ($revision->overtime_policy['enabled'] ?? false) ? $revision->overtime_policy['hourly_rate'] : 'Disabled' }}</td><td>{{ $revision->reason }}</td></tr>@empty<tr><td colspan="5">No dated revisions yet. Add the first salary revision above.</td></tr>@endforelse</tbody></table></div></div>
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        function recalculatePackage() {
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
        $('#calc_ot_enabled').on('change', function () {
            $('#calc_ot_rate').prop('disabled', !this.checked).prop('required', this.checked);
            $('.ot-required').prop('hidden', !this.checked);
        });

        // Populate Modal on Edit click
        $('.edit-salary-btn').on('click', function() {
            const btn = $(this);
            const empId = btn.data('employee-id');
            const empName = btn.data('employee-name');

            $('#modalEmpName').text(empName);
            $('#salaryStructureForm').attr('action', `/salary-structures/${empId}`);

            $('#calc_basic').val(btn.data('basic'));
            $('#calc_housing').val(btn.data('housing'));
            $('#calc_transport').val(btn.data('transport'));
            $('#calc_medical').val(btn.data('medical'));
            $('#calc_other_allow').val(btn.data('other-allow'));

            $('#calc_tax').val(btn.data('tax'));
            $('#calc_pension').val(btn.data('pension'));
            $('#calc_other_ded').val(btn.data('other-ded'));
            $('#calc_ot_enabled').prop('checked', String(btn.data('ot-enabled')) === '1').trigger('change');
            $('#calc_ot_rate').val(Number(btn.data('ot-rate')) > 0 ? btn.data('ot-rate') : '');

            recalculatePackage();
        });
    });
</script>
@endpush
