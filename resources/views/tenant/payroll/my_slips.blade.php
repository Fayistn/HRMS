@extends('tenant.layouts.app')

@section('title', 'My Payslips')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold mb-1">My Salary Slips</h3>
        <p class="text-secondary mb-0">Review your monthly compensation breakdowns and download official payslips.</p>
    </div>
    @if(auth()->user()->hasPermission('view_payroll'))
    <div>
        <a href="{{ route('tenant.payroll.index') }}" class="btn btn-light border">
            <i class="bi bi-arrow-left me-1"></i> Payroll Hub
        </a>
    </div>
    @endif
</div>

<!-- Personal Payslips Table -->
<div class="card-custom p-0 overflow-hidden shadow-sm">
    <div class="card-header bg-white border-bottom p-3">
        <h5 class="fw-bold mb-0">Salary Slip Archive</h5>
    </div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Payroll Month</th>
                    <th>Basic Salary</th>
                    <th>Other earnings</th><th>OT pay</th>
                    <th>Deductions</th>
                    <th>Net payable</th>
                    <th>Status</th>
                    <th class="text-end">Details</th>
                </tr>
            </thead>
            <tbody>
                @forelse($slips as $slip)
                <tr>
                    <td>
                        <span class="fw-bold text-dark d-block">{{ $slip->payroll->formatted_period }}</span>
                        <small class="text-muted font-monospace">Batch #{{ $slip->payroll_id }}</small>
                    </td>
                    <td class="fw-semibold text-dark">{{ number_format((float) $slip->basic_salary, 2) }}</td>
                    <td class="text-success fw-semibold">+{{ number_format((float) $slip->total_allowances - (float) ($slip->earnings_breakdown['overtime_pay'] ?? 0), 2) }}</td>
                    <td class="text-success">{{ $slip->earnings_breakdown['overtime_pay'] ?? '—' }}</td>
                    <td class="text-danger fw-semibold">-{{ number_format((float) $slip->total_deductions, 2) }}</td>
                    <td class="fw-bold text-success fs-6">{{ number_format((float) $slip->net_salary, 2) }}</td>
                    <td>
                        <span class="badge {{ $slip->status_badge_class }}">
                            {{ $slip->status_label }}
                        </span>
                        @if($slip->payment_date)
                            <small class="text-muted d-block font-monospace" style="font-size: 0.7rem;">{{ $slip->payment_date->format('d M Y') }}</small>
                        @endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route('tenant.payroll.breakdown', $slip) }}" class="btn btn-sm btn-outline-primary mb-1">View calculation</a>
                        <a href="{{ route('tenant.payroll.print_slip', $slip) }}" target="_blank" class="btn btn-sm btn-primary">
                            <i class="bi bi-printer me-1"></i> View & Print
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-5 text-secondary">
                        <i class="bi bi-file-earmark-text fs-1 text-muted d-block mb-3"></i>
                        No published salary slips found yet. Slips will appear here once approved by company HR.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
