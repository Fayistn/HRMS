@extends('tenant.layouts.app')

@section('title', 'Annual Payroll Report - ' . $year)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold mb-1">Annual Payroll Expenditure Report</h3>
        <p class="text-secondary mb-0">Financial summary of compensation, taxes, and net disbursements for calendar year <strong>{{ $year }}</strong>.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('tenant.reports.analytics') }}" class="btn btn-light border">
            <i class="bi bi-arrow-left me-1"></i> Analytics Hub
        </a>
        <button onclick="window.print()" class="btn btn-primary">
            <i class="bi bi-printer me-1"></i> Print / Export Report
        </button>
    </div>
</div>

<!-- Year Filter Bar -->
<div class="card-custom p-3 mb-4 shadow-sm no-print">
    <form method="GET" action="{{ route('tenant.reports.payroll') }}" class="row g-2 align-items-center">
        <div class="col-12 col-md-4">
            <div class="input-group">
                <span class="input-group-text bg-light fw-semibold">Select Year:</span>
                <select name="year" class="form-select" onchange="this.form.submit()">
                    @for($y = (int) now()->format('Y') - 2; $y <= (int) now()->format('Y') + 1; $y++)
                        <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                    @endfor
                </select>
            </div>
        </div>
    </form>
</div>

<!-- Annual Financial KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="card-custom h-100 p-3 shadow-sm border">
            <span class="text-secondary small fw-semibold text-uppercase tracking-wide">Total Annual Gross</span>
            <h3 class="fw-bold text-dark mb-0 mt-2">{{ number_format((float) $report['annualGross'], 2) }}</h3>
            <span class="text-muted small">Total base salaries + allowances</span>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card-custom h-100 p-3 shadow-sm border">
            <span class="text-secondary small fw-semibold text-uppercase tracking-wide">Total Annual Deductions</span>
            <h3 class="fw-bold text-danger mb-0 mt-2">-{{ number_format((float) $report['annualDeductions'], 2) }}</h3>
            <span class="text-muted small">Taxes, pensions & unpaid absences</span>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card-custom h-100 p-3 shadow-sm border bg-success bg-opacity-10 border-success border-opacity-25">
            <span class="text-success small fw-semibold text-uppercase tracking-wide">Total Net Disbursed</span>
            <h3 class="fw-bold text-success mb-0 mt-2">{{ number_format((float) $report['annualNet'], 2) }}</h3>
            <span class="text-success small opacity-75">Net salaries paid out to employees</span>
        </div>
    </div>
</div>

<!-- 12-Month Breakdown Table -->
<div class="card-custom p-0 overflow-hidden shadow-sm">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Month</th>
                    <th>Staff Count</th>
                    <th>Gross Earnings</th>
                    <th>Deductions</th>
                    <th>Net Disbursed</th>
                    <th>Batch Status</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach($report['months'] as $m)
                <tr>
                    <td>
                        <strong class="text-dark">{{ $m['month_name'] }} {{ $year }}</strong>
                    </td>
                    <td>
                        @if($m['employees'] > 0)
                            <span class="badge bg-light text-dark border font-monospace">{{ $m['employees'] }} staff</span>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                    <td class="fw-semibold text-dark">{{ number_format((float) $m['gross'], 2) }}</td>
                    <td class="text-danger">
                        @if($m['deductions'] > 0)
                            -{{ number_format((float) $m['deductions'], 2) }}
                        @else
                            0.00
                        @endif
                    </td>
                    <td class="fw-bold text-success">{{ number_format((float) $m['net'], 2) }}</td>
                    <td>
                        <span class="badge {{ $m['badge_class'] }}">{{ $m['status'] }}</span>
                    </td>
                    <td class="text-end">
                        @if($m['payroll'])
                            <a href="{{ route('tenant.payroll.show', $m['payroll']) }}" class="btn btn-sm btn-light border text-primary">
                                <i class="bi bi-eye me-1"></i> View Batch
                            </a>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@endsection
