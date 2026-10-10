@php
    $canChangeAdjustments = $payroll->status === 'draft' && auth()->user()->hasPermission('process_payroll');
    $isAdjustmentEditInput = old('adjustment_form') === 'edit';
    $editingAdjustment = $isAdjustmentEditInput ? $payroll->adjustments->firstWhere('id', (int) old('adjustment_id')) : null;
@endphp

<section class="card-custom p-3 p-md-4 mb-4" aria-labelledby="savedAdjustmentsHeading">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <h5 id="savedAdjustmentsHeading" class="mb-0">One-time adjustments</h5>
        <span class="badge bg-light text-secondary border">{{ $payroll->adjustments->count() }} recorded</span>
    </div>
    <p class="small text-secondary">These amounts are included in this month's payroll. {{ $payroll->status === 'draft' ? 'Changes recalculate the draft and are recorded in the audit log.' : 'This payroll is locked. Recorded adjustments cannot be edited or removed.' }}</p>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Employee</th><th>Type</th><th class="text-end text-nowrap">Amount (INR)</th><th>Reason and reference period</th>@if($canChangeAdjustments)<th class="text-end">Actions</th>@endif</tr></thead>
            <tbody>
                @forelse($payroll->adjustments as $adjustment)
                    @php
                        $adjustmentEmployeeName = $payroll->salarySlips->firstWhere('employee_id', $adjustment->employee_id)?->employee_snapshot['name'] ?? $adjustment->employee?->full_name ?? 'Employee '.$adjustment->employee_id;
                    @endphp
                    <tr data-adjustment-id="{{ $adjustment->id }}">
                        <td class="text-nowrap">{{ $adjustmentEmployeeName }}</td>
                        <td class="text-nowrap"><span class="badge {{ $adjustment->kind === 'earning' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' }}">{{ $adjustment->kind === 'earning' ? 'Extra earning' : 'Extra deduction' }}</span></td>
                        <td class="text-end text-nowrap fw-semibold">{{ number_format((float) $adjustment->amount, 2) }}</td>
                        <td style="min-width: 200px; overflow-wrap: anywhere;">{{ $adjustment->reason }}</td>
                        @if($canChangeAdjustments)
                            <td>
                                <div class="d-flex justify-content-end gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editPayrollAdjustmentModal"
                                        aria-label="Edit adjustment for {{ $adjustmentEmployeeName }}"
                                        data-update-url="{{ route('tenant.payroll.adjustment.update', [$payroll, $adjustment]) }}"
                                        data-adjustment-id="{{ $adjustment->id }}" data-employee-id="{{ $adjustment->employee_id }}"
                                        data-kind="{{ $adjustment->kind }}" data-amount="{{ $adjustment->amount }}" data-reason="{{ $adjustment->reason }}">Edit</button>
                                    <form method="POST" action="{{ route('tenant.payroll.adjustment.destroy', [$payroll, $adjustment]) }}">
                                        @csrf @method('DELETE')
                                        <button type="button" class="btn btn-sm btn-outline-danger confirm-action"
                                            aria-label="Remove adjustment for {{ $adjustmentEmployeeName }}"
                                            data-confirm-title="Remove this adjustment?" data-confirm-btn="Remove and recalculate"
                                            data-confirm-text="Remove {{ $adjustmentEmployeeName }}'s {{ $adjustment->kind === 'earning' ? 'extra earning' : 'extra deduction' }} of INR {{ number_format((float) $adjustment->amount, 2) }}? The draft will be recalculated and the removal recorded in the audit log.">Remove</button>
                                    </form>
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $canChangeAdjustments ? 5 : 4 }}" class="text-secondary text-center py-4">No one-time adjustments recorded for this payroll.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@if($canChangeAdjustments)
    <section class="card-custom p-3 p-md-4" aria-labelledby="addAdjustmentHeading">
        <h5 id="addAdjustmentHeading">Record a one-time adjustment</h5>
        <p class="small text-secondary">Add an extra earning, deduction or correction for this month. Include the reason and the month it relates to. Approved payroll from earlier months stays unchanged.</p>
        <form action="{{ route('tenant.payroll.adjustment', $payroll) }}" method="POST" class="row g-3">
            @csrf
            <input type="hidden" name="adjustment_form" value="create">
            <div class="col-md-4">
                <label class="form-label" for="adjust-employee">Employee <span class="required-field-marker" aria-hidden="true">*</span></label>
                <select id="adjust-employee" name="employee_id" class="form-select" required>
                    <option value="">Select employee</option>
                    @foreach($payroll->salarySlips as $slip)
                        <option value="{{ $slip->employee_id }}" @selected(!$isAdjustmentEditInput && old('employee_id') == $slip->employee_id)>{{ $slip->employee_snapshot['name'] ?? $slip->employee?->full_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="adjust-kind">Type <span class="required-field-marker" aria-hidden="true">*</span></label>
                <select id="adjust-kind" name="kind" class="form-select" required>
                    <option value="earning" @selected($isAdjustmentEditInput || old('kind', 'earning') === 'earning')>Extra earning</option>
                    <option value="deduction" @selected(!$isAdjustmentEditInput && old('kind') === 'deduction')>Extra deduction</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="adjust-amount">Amount (INR) <span class="required-field-marker" aria-hidden="true">*</span></label>
                <input id="adjust-amount" name="amount" type="number" min="0.01" max="999999999.99" step="0.01" class="form-control" value="{{ !$isAdjustmentEditInput ? old('amount') : '' }}" required>
            </div>
            <div class="col-12">
                <label class="form-label" for="adjust-reason">Reason and reference period <span class="required-field-marker" aria-hidden="true">*</span></label>
                <input id="adjust-reason" name="reason" minlength="10" maxlength="500" class="form-control" value="{{ !$isAdjustmentEditInput ? old('reason') : '' }}" required>
            </div>
            <div class="col-12"><button type="submit" class="btn btn-outline-primary" @disabled($payroll->salarySlips->isEmpty())>Add adjustment and recalculate</button></div>
        </form>
    </section>

    <div class="modal fade" id="editPayrollAdjustmentModal" tabindex="-1" aria-labelledby="editPayrollAdjustmentHeading" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editPayrollAdjustmentHeading">Edit one-time adjustment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editPayrollAdjustmentForm" method="POST">
                    @csrf @method('PUT')
                    <input type="hidden" name="adjustment_form" value="edit">
                    <input type="hidden" id="edit-adjustment-id" name="adjustment_id">
                    <div class="modal-body">
                        <p class="small text-secondary">Saving recalculates this draft. The previous and new values are kept in the audit log.</p>
                        @if($editingAdjustment && ($errors->any() || session('error')))
                            <div class="alert alert-danger small" role="alert">{{ session('error') ?? 'Correct the highlighted details before saving.' }}
                                @if($errors->any())<ul class="mb-0">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>@endif
                            </div>
                        @endif
                        <div class="mb-3">
                            <label for="edit-adjust-employee" class="form-label">Employee <span class="required-field-marker" aria-hidden="true">*</span></label>
                            <select id="edit-adjust-employee" name="employee_id" class="form-select" required>
                                <option value="">Select employee</option>
                                @foreach($payroll->salarySlips as $slip)<option value="{{ $slip->employee_id }}">{{ $slip->employee_snapshot['name'] ?? $slip->employee?->full_name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <label for="edit-adjust-kind" class="form-label">Type <span class="required-field-marker" aria-hidden="true">*</span></label>
                                <select id="edit-adjust-kind" name="kind" class="form-select" required><option value="earning">Extra earning</option><option value="deduction">Extra deduction</option></select>
                            </div>
                            <div class="col-sm-6">
                                <label for="edit-adjust-amount" class="form-label">Amount (INR) <span class="required-field-marker" aria-hidden="true">*</span></label>
                                <input id="edit-adjust-amount" name="amount" type="number" min="0.01" max="999999999.99" step="0.01" class="form-control" required>
                            </div>
                        </div>
                        <label for="edit-adjust-reason" class="form-label">Reason and reference period <span class="required-field-marker" aria-hidden="true">*</span></label>
                        <input id="edit-adjust-reason" name="reason" minlength="10" maxlength="500" class="form-control" required>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save and recalculate</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        $(function () {
            function populateAdjustment(data) {
                $('#editPayrollAdjustmentForm').attr('action', data.url);
                $('#edit-adjustment-id').val(data.id);
                $('#edit-adjust-employee').val(data.employee);
                $('#edit-adjust-kind').val(data.kind);
                $('#edit-adjust-amount').val(data.amount);
                $('#edit-adjust-reason').val(data.reason);
            }
            $('#editPayrollAdjustmentModal').on('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                if (!button) return;
                populateAdjustment({
                    url: button.getAttribute('data-update-url'), id: button.getAttribute('data-adjustment-id'),
                    employee: button.getAttribute('data-employee-id'), kind: button.getAttribute('data-kind'),
                    amount: button.getAttribute('data-amount'), reason: button.getAttribute('data-reason')
                });
            });
            @if($editingAdjustment)
                populateAdjustment({{ \Illuminate\Support\Js::from([
                    'url' => route('tenant.payroll.adjustment.update', [$payroll, $editingAdjustment]),
                    'id' => $editingAdjustment->id, 'employee' => old('employee_id'),
                    'kind' => old('kind'), 'amount' => old('amount'), 'reason' => old('reason'),
                ]) }});
                bootstrap.Modal.getOrCreateInstance(document.getElementById('editPayrollAdjustmentModal')).show();
            @endif
        });
    </script>
    @endpush
@endif
