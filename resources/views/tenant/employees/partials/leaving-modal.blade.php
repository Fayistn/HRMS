<div class="modal fade" id="employeeLeavingModal" tabindex="-1" aria-labelledby="employeeLeavingTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4">
            <form method="POST" action="{{ route('tenant.employees.record_leaving', $employee) }}">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title" id="employeeLeavingTitle">{{ $employee->leaving_date ? 'Edit leaving details' : 'Record employee leaving' }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="fw-semibold mb-1">{{ $employee->full_name }}</p>
                    <p class="text-secondary small mb-4">{{ $employee->employee_code }} &middot; Joined {{ $employee->joining_date->format('d M Y') }}</p>
                    <div class="mb-3">
                        <label for="leaving_status" class="form-label">Leaving status <span class="text-danger required-field-marker" aria-hidden="true">*</span></label>
                        <select id="leaving_status" name="employment_status" class="form-select @error('employment_status', 'employeeLeaving') is-invalid @enderror" required>
                            <option value="resigned" @selected(old('employment_status', $employee->employment_status) !== 'terminated')>Resigned</option>
                            <option value="terminated" @selected(old('employment_status', $employee->employment_status) === 'terminated')>Terminated</option>
                        </select>
                        @error('employment_status', 'employeeLeaving')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="employee_leaving_date" class="form-label">Last working date <span class="text-danger required-field-marker" aria-hidden="true">*</span></label>
                        <input id="employee_leaving_date" name="leaving_date" type="date" class="form-control @error('leaving_date', 'employeeLeaving') is-invalid @enderror" value="{{ old('leaving_date', $employee->leaving_date?->toDateString()) }}" min="{{ $employee->joining_date->toDateString() }}" max="{{ now()->toDateString() }}" required>
                        @error('leaving_date', 'employeeLeaving')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Record a completed departure. The date must be between joining and today.</div>
                    </div>
                    <p class="small text-secondary mb-0">Employee records are retained. Salary is calculated up to the last working date, and ESS login will be disabled. Changes affecting approved or paid payroll are blocked.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save leaving details</button>
                </div>
            </form>
        </div>
    </div>
</div>
