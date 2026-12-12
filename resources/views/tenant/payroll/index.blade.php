@extends('tenant.layouts.app')

@section('title', 'Payroll Management')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold mb-1">Payroll & Compensation</h3>
        <p class="text-secondary mb-0">Prepare and review monthly salaries, publish payslips, and record payments made outside this application.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('tenant.payroll.my_slips') }}" class="btn btn-light border">
            <i class="bi bi-file-earmark-text me-1"></i> My Payslips
        </a>
        @if(auth()->user()->hasAnyPermission(['manage_salary_structures', 'process_payroll']))
        <a href="{{ route('tenant.salary_structures.index') }}" class="btn btn-light border">
            <i class="bi bi-sliders me-1"></i> Salary &amp; Benefits
        </a>
        @endif
        @if(auth()->user()->hasPermission('process_payroll'))
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#runPayrollModal">
            <i class="bi bi-play-circle me-1"></i> Run Monthly Payroll
        </button>
        @endif
    </div>
</div>

<!-- Payroll KPI Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-4">
        <div class="card-custom h-100 p-3 shadow-sm border">
            <span class="text-secondary small fw-semibold text-uppercase tracking-wide">Recorded payments to date</span>
            <h3 class="fw-bold text-success mb-1 mt-2">{{ number_format((float) $totalDisbursed, 2) }}</h3>
            <span class="text-muted small">Net salaries in batches marked as paid</span>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-4">
        <div class="card-custom h-100 p-3 shadow-sm border">
            <span class="text-secondary small fw-semibold text-uppercase tracking-wide">Pending Review Batches</span>
            <h3 class="fw-bold text-warning mb-1 mt-2">{{ $draftBatchesCount }}</h3>
            <span class="text-muted small">Draft payroll calculations awaiting approval</span>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-4">
        <div class="card-custom h-100 p-3 shadow-sm border">
            <span class="text-secondary small fw-semibold text-uppercase tracking-wide">Active Payroll Staff</span>
            <h3 class="fw-bold text-primary mb-1 mt-2">{{ $activeEmployeesCount }}</h3>
            <span class="text-muted small">Active profiles enabled for payroll; each month uses employment dates</span>
        </div>
    </div>
</div>

<!-- Historical Payroll Batches Table -->
<div class="card-custom p-0 overflow-hidden shadow-sm">
    <div class="card-header bg-white border-bottom p-3 d-flex justify-content-between align-items-center">
        <h5 class="fw-bold mb-0">Monthly Payroll Batches</h5>
    </div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Payroll Period</th>
                    <th>Staff Count</th>
                    <th>Total Gross</th>
                    <th>Deductions</th>
                    <th>Net Payout</th>
                    <th>Status</th>
                    <th>Processed By</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payrolls as $batch)
                <tr>
                    <td>
                        <a href="{{ route('tenant.payroll.show', $batch) }}" class="fw-bold text-dark text-decoration-none">
                            <i class="bi bi-calendar3 me-1 text-primary"></i> {{ $batch->formatted_period }}
                        </a>
                    </td>
                    <td>
                        <span class="badge bg-light text-dark border font-monospace">
                            {{ $batch->total_employees }} staff
                        </span>
                    </td>
                    <td class="fw-semibold text-dark">{{ number_format((float) $batch->total_gross, 2) }}</td>
                    <td class="text-danger">-{{ number_format((float) $batch->total_deductions, 2) }}</td>
                    <td class="fw-bold text-success">{{ number_format((float) $batch->total_net, 2) }}</td>
                    <td>
                        <span class="badge {{ $batch->status_badge_class }}">
                            {{ $batch->status_label }}
                        </span>
                    </td>
                    <td>
                        @if($batch->preparedBy || $batch->processor)
                            <small class="text-dark d-block fw-semibold">{{ $batch->preparedBy?->name ?? $batch->processor?->full_name }}</small>
                            <small class="text-muted" style="font-size: 0.75rem;">{{ $batch->processed_at?->format('d M Y, '.\App\Support\CompanyTime::pattern()) }}</small>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="btn-group">
                            <a href="{{ route('tenant.payroll.show', $batch) }}" class="btn btn-sm btn-light border" title="View Batch Breakdown">
                                <i class="bi bi-eye text-primary"></i> View
                            </a>
                            @if((auth()->user()->hasPermission('delete_payroll') || auth()->user()->hasPermission('process_payroll')) && $batch->status === 'draft')
                            <form method="POST" action="{{ route('tenant.payroll.destroy', $batch) }}" class="d-inline">
                                @csrf
                                @method('DELETE')
                                <button type="button" class="btn btn-sm btn-light border text-danger confirm-action"
                                    data-confirm-title="Delete Draft Payroll?"
                                    data-confirm-text="Are you sure you want to remove the draft calculations for {{ $batch->formatted_period }}?"
                                    data-confirm-icon="warning"
                                    data-confirm-btn="Yes, Delete"
                                    data-confirm-color="#ef4444"
                                    title="Delete Draft">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-5 text-secondary">
                        <i class="bi bi-cash-stack fs-1 text-muted d-block mb-3"></i>
                        No payroll batches generated yet. Click <strong>"Run Monthly Payroll"</strong> to calculate your first month.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($payrolls->hasPages())
    <div class="p-3 d-flex justify-content-center border-top">
        {{ $payrolls->links() }}
    </div>
    @endif
</div>

<!-- Modal: Run Monthly Payroll -->
<div class="modal fade" id="runPayrollModal" tabindex="-1" aria-labelledby="runPayrollModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('tenant.payroll.generate') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="runPayrollModalLabel"><i class="bi bi-cpu me-1 text-primary"></i> Run Monthly Payroll Batch</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info border-0 py-2 small mb-3">
                    <i class="bi bi-info-circle me-1"></i> Running payroll will calculate basic compensation, allowances, statutory deductions, and <strong>automatically deduct unexcused absences and half-days</strong> from the Attendance module.
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Month <span class="text-danger">*</span></label>
                        <select name="month" class="form-select" required>
                            @for($m = 1; $m <= 12; $m++)
                                <option value="{{ $m }}" {{ $m == (int) now()->format('n') ? 'selected' : '' }}>
                                    {{ \Carbon\Carbon::create(null, $m, 1)->format('F') }}
                                </option>
                            @endfor
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Year <span class="text-danger">*</span></label>
                        <select name="year" class="form-select" required>
                            @for($y = (int) now()->format('Y') - 1; $y <= (int) now()->format('Y') + 1; $y++)
                                <option value="{{ $y }}" {{ $y == (int) now()->format('Y') ? 'selected' : '' }}>
                                    {{ $y }}
                                </option>
                            @endfor
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-play-circle me-1"></i> Calculate & Generate Payroll
                </button>
            </div>
        </form>
    </div>
</div>

@endsection
