@extends('tenant.layouts.app')

@section('title', 'Edit Employee - ' . $employee->full_name)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1">Edit Employee Profile</h3>
        <p class="text-secondary mb-0">Update information for {{ $employee->full_name }} ({{ $employee->employee_code }}).</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('tenant.employees.show', $employee) }}" class="btn btn-light border fw-semibold px-3 rounded-3 shadow-sm">
            <i class="bi bi-eye me-1"></i> View Profile
        </a>
        <a href="{{ route('tenant.employees.index') }}" class="btn btn-light border fw-semibold px-3 rounded-3 shadow-sm">
            <i class="bi bi-arrow-left me-1"></i> Directory
        </a>
    </div>
</div>

<form method="POST" action="{{ route('tenant.employees.update', $employee) }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')

    <!-- 1. Personal & Contact Information -->
    <div class="card-custom mb-4">
        <h5 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
            <span class="badge bg-primary rounded-circle p-2" style="width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center;">1</span>
            Personal & Contact Information
        </h5>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label fw-semibold">First Name <span class="text-danger">*</span></label>
                <input type="text" name="first_name" class="form-control @error('first_name') is-invalid @enderror" value="{{ old('first_name', $employee->first_name) }}" required>
                @error('first_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold">Last Name</label>
                <input type="text" name="last_name" class="form-control @error('last_name') is-invalid @enderror" value="{{ old('last_name', $employee->last_name) }}">
                @error('last_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold">Official Work Email <span class="text-danger">*</span></label>
                <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $employee->email) }}" required>
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold">Personal Email</label>
                <input type="email" name="personal_email" class="form-control @error('personal_email') is-invalid @enderror" value="{{ old('personal_email', $employee->personal_email) }}">
                @error('personal_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold">Mobile Phone Number</label>
                <input type="text" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $employee->phone) }}">
                @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-2">
                <label class="form-label fw-semibold">Gender</label>
                <select name="gender" class="form-select @error('gender') is-invalid @enderror">
                    <option value="">Select Gender</option>
                    <option value="male" {{ old('gender', $employee->gender) === 'male' ? 'selected' : '' }}>Male</option>
                    <option value="female" {{ old('gender', $employee->gender) === 'female' ? 'selected' : '' }}>Female</option>
                    <option value="other" {{ old('gender', $employee->gender) === 'other' ? 'selected' : '' }}>Other</option>
                </select>
                @error('gender') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-2">
                <label class="form-label fw-semibold">Date of Birth</label>
                <input type="date" name="date_of_birth" class="form-control @error('date_of_birth') is-invalid @enderror" value="{{ old('date_of_birth', $employee->date_of_birth?->format('Y-m-d')) }}">
                @error('date_of_birth') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold">Nationality</label>
                <input type="text" name="nationality" class="form-control @error('nationality') is-invalid @enderror" value="{{ old('nationality', $employee->nationality) }}">
                @error('nationality') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-8">
                <label class="form-label fw-semibold">Change Avatar (Image)</label>
                <input type="file" name="avatar" class="form-control @error('avatar') is-invalid @enderror" accept="image/*">
                @if($employee->avatar_path)
                    <div class="form-text small text-success">
                        <i class="bi bi-image me-1"></i> Current avatar is active.
                    </div>
                @endif
                @error('avatar') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>
    </div>

    <!-- 2. Job Assignment & Organizational Structure -->
    <div class="card-custom mb-4">
        <h5 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
            <span class="badge bg-primary rounded-circle p-2" style="width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center;">2</span>
            Job Assignment & Hierarchy
        </h5>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label fw-semibold">Employee Code <span class="text-danger">*</span></label>
                <input type="text" name="employee_code" class="form-control font-monospace bg-light @error('employee_code') is-invalid @enderror" value="{{ old('employee_code', $employee->employee_code) }}" readonly required>
                <div class="form-text small text-muted"><i class="bi bi-lock-fill me-1"></i>Sequential code cannot be changed.</div>
                @error('employee_code') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-3">
                <label class="form-label fw-semibold">Branch Location <span class="text-danger">*</span></label>
                <select name="branch_id" id="branch_id" class="form-select @error('branch_id') is-invalid @enderror" required>
                    <option value="">Select Branch</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}" {{ old('branch_id', $employee->branch_id) == $branch->id ? 'selected' : '' }}>
                            {{ $branch->name }} ({{ $branch->country }})
                        </option>
                    @endforeach
                </select>
                @error('branch_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-3">
                <label class="form-label fw-semibold">Department <span class="text-danger">*</span></label>
                <select name="department_id" id="department_id" class="form-select @error('department_id') is-invalid @enderror" required>
                    <option value="">Select Department</option>
                    @foreach($departments as $department)
                        <option value="{{ $department->id }}" data-branch-id="{{ $department->branch_id }}" {{ old('department_id', $employee->department_id) == $department->id ? 'selected' : '' }}>
                            {{ $department->name }} ({{ $department->branch->name ?? 'N/A' }})
                        </option>
                    @endforeach
                </select>
                @error('department_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-3">
                <label class="form-label fw-semibold">Designation / Job Title <span class="text-danger">*</span></label>
                <select name="designation_id" id="designation_id" class="form-select @error('designation_id') is-invalid @enderror" required>
                    <option value="">Select Designation</option>
                    @foreach($designations as $designation)
                        <option value="{{ $designation->id }}" data-department-id="{{ $designation->department_id }}" {{ old('designation_id', $employee->designation_id) == $designation->id ? 'selected' : '' }}>
                            {{ $designation->title }} ({{ $designation->department->name ?? 'N/A' }})
                        </option>
                    @endforeach
                </select>
                @error('designation_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-3">
                <label class="form-label fw-semibold">Reporting Manager / Lead</label>
                <select name="reporting_manager_id" class="form-select @error('reporting_manager_id') is-invalid @enderror">
                    <option value="">Select Supervisor (Optional)</option>
                    @foreach($managers as $mgr)
                        <option value="{{ $mgr->id }}" {{ old('reporting_manager_id', $employee->reporting_manager_id) == $mgr->id ? 'selected' : '' }}>
                            {{ $mgr->full_name }} ({{ $mgr->employee_code }})
                        </option>
                    @endforeach
                </select>
                @error('reporting_manager_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-3">
                <label class="form-label fw-semibold">Employment Type <span class="text-danger">*</span></label>
                <select name="employment_type" class="form-select @error('employment_type') is-invalid @enderror" required>
                    <option value="full_time" {{ old('employment_type', $employee->employment_type) === 'full_time' ? 'selected' : '' }}>Full-Time Regular</option>
                    <option value="part_time" {{ old('employment_type', $employee->employment_type) === 'part_time' ? 'selected' : '' }}>Part-Time</option>
                    <option value="contract" {{ old('employment_type', $employee->employment_type) === 'contract' ? 'selected' : '' }}>Contractor / Consultant</option>
                    <option value="intern" {{ old('employment_type', $employee->employment_type) === 'intern' ? 'selected' : '' }}>Intern</option>
                </select>
                @error('employment_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-3">
                <label class="form-label fw-semibold">Joining Date <span class="text-danger">*</span></label>
                <input type="date" name="joining_date" class="form-control @error('joining_date') is-invalid @enderror" value="{{ old('joining_date', $employee->joining_date?->format('Y-m-d')) }}" required>
                @error('joining_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-3">
                <label class="form-label fw-semibold">Probation End Date</label>
                <input type="date" name="probation_end_date" class="form-control @error('probation_end_date') is-invalid @enderror" value="{{ old('probation_end_date', $employee->probation_end_date?->format('Y-m-d')) }}">
                @error('probation_end_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-3">
                <label class="form-label fw-semibold">Employment Status <span class="text-danger">*</span></label>
                <select name="employment_status" class="form-select @error('employment_status') is-invalid @enderror" required>
                    <option value="active" {{ old('employment_status', $employee->employment_status) === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="on_leave" {{ old('employment_status', $employee->employment_status) === 'on_leave' ? 'selected' : '' }}>On Leave</option>
                    <option value="resigned" {{ old('employment_status', $employee->employment_status) === 'resigned' ? 'selected' : '' }}>Resigned</option>
                    <option value="terminated" {{ old('employment_status', $employee->employment_status) === 'terminated' ? 'selected' : '' }}>Terminated</option>
                </select>
                @error('employment_status') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>
    </div>

    <div class="card-custom p-3 mb-4"><label for="leaving_date" class="form-label">Last working date (only when leaving)</label><input id="leaving_date" name="leaving_date" type="date" class="form-control" value="{{ old('leaving_date', isset($employee) ? $employee->leaving_date?->toDateString() : '') }}"><p class="small text-secondary mt-2 mb-0">Required for resigned or terminated employees. Historical payroll is retained.</p></div>
    <div class="form-check mb-4"><input type="hidden" name="payroll_enabled" value="0"><input id="payroll_enabled" name="payroll_enabled" value="1" type="checkbox" class="form-check-input" @checked(old('payroll_enabled', isset($employee) ? $employee->payroll_enabled : true))><label for="payroll_enabled" class="form-check-label">Include this employee in payroll</label><div class="small text-secondary">Leave off for administrative-only accounts.</div></div>
@if(!in_array(request()->attributes->get('tenant')?->country, ['India','IN'], true))
    <!-- 3. Identification & Gulf Compliance -->
    <div class="card-custom mb-4">
        <h5 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
            <span class="badge bg-primary rounded-circle p-2" style="width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center;">3</span>
            National Identification & Visa Compliance
        </h5>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label fw-semibold">Civil / National / Emirates ID</label>
                <input type="text" name="national_id_number" class="form-control @error('national_id_number') is-invalid @enderror" value="{{ old('national_id_number', $employee->national_id_number) }}">
                @error('national_id_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold">Passport Number</label>
                <input type="text" name="passport_number" class="form-control @error('passport_number') is-invalid @enderror" value="{{ old('passport_number', $employee->passport_number) }}">
                @error('passport_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold">Passport Expiry Date</label>
                <input type="date" name="passport_expiry_date" class="form-control @error('passport_expiry_date') is-invalid @enderror" value="{{ old('passport_expiry_date', $employee->passport_expiry_date?->format('Y-m-d')) }}">
                @error('passport_expiry_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold">Visa / Residence File Number</label>
                <input type="text" name="visa_number" class="form-control @error('visa_number') is-invalid @enderror" value="{{ old('visa_number', $employee->visa_number) }}">
                @error('visa_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold">Visa Expiration Date</label>
                <input type="date" name="visa_expiry_date" class="form-control @error('visa_expiry_date') is-invalid @enderror" value="{{ old('visa_expiry_date', $employee->visa_expiry_date?->format('Y-m-d')) }}">
                @error('visa_expiry_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>
    </div>

@endif
    <!-- 4. Emergency Contacts & Addresses -->
    <div class="card-custom mb-4">
        <h5 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
            <span class="badge bg-primary rounded-circle p-2" style="width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center;">4</span>
            Emergency Contact & Addresses
        </h5>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label fw-semibold">Emergency Contact Person</label>
                <input type="text" name="emergency_contact_name" class="form-control @error('emergency_contact_name') is-invalid @enderror" value="{{ old('emergency_contact_name', $employee->emergency_contact_name) }}">
                @error('emergency_contact_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold">Emergency Phone Number</label>
                <input type="text" name="emergency_contact_phone" class="form-control @error('emergency_contact_phone') is-invalid @enderror" value="{{ old('emergency_contact_phone', $employee->emergency_contact_phone) }}">
                @error('emergency_contact_phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold">Relationship</label>
                <input type="text" name="emergency_contact_relation" class="form-control @error('emergency_contact_relation') is-invalid @enderror" value="{{ old('emergency_contact_relation', $employee->emergency_contact_relation) }}">
                @error('emergency_contact_relation') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold">Current Residential Address</label>
                <textarea name="current_address" class="form-control @error('current_address') is-invalid @enderror" rows="2">{{ old('current_address', $employee->current_address) }}</textarea>
                @error('current_address') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold">Permanent Home Country Address</label>
                <textarea name="permanent_address" class="form-control @error('permanent_address') is-invalid @enderror" rows="2">{{ old('permanent_address', $employee->permanent_address) }}</textarea>
                @error('permanent_address') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>
    </div>

    <p class="small text-secondary">Use Employees → Salary &amp; Benefits for dated salary changes.</p><!-- 5. Financial & Banking Information -->
    <div class="card-custom mb-4">
        <h5 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
            <span class="badge bg-primary rounded-circle p-2" style="width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center;">5</span>
            Financial & Compensation Details
        </h5>
        <div class="row g-3">
            <div class="col-12">
                @if(auth()->user()->hasPermission('view_payroll') && auth()->user()->hasAnyPermission(['manage_salary_structures', 'process_payroll']))
                    <a href="{{ route('tenant.salary_structures.index', ['employee_id' => $employee->id]) }}" class="btn btn-sm btn-light border">Manage Salary &amp; Benefits</a>
                @endif
            </div>

            <div class="col-md-3">
                <label class="form-label fw-semibold">Bank Name</label>
                <input type="text" name="bank_name" class="form-control @error('bank_name') is-invalid @enderror" value="{{ old('bank_name', $employee->bank_name) }}">
                @error('bank_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-3">
                <label class="form-label fw-semibold">Bank Account Number</label>
                <input type="text" name="bank_account_number" class="form-control @error('bank_account_number') is-invalid @enderror" value="{{ old('bank_account_number', $employee->bank_account_number) }}">
                @error('bank_account_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-3">
                <label class="form-label fw-semibold">IBAN / SWIFT Code</label>
                <input type="text" name="bank_swift_iban" class="form-control @error('bank_swift_iban') is-invalid @enderror" value="{{ old('bank_swift_iban', $employee->bank_swift_iban) }}">
                @error('bank_swift_iban') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>
    </div>

    <!-- 6. Health & Medical Insurance Details -->
    <div class="card-custom mb-4">
        <h5 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
            <span class="badge bg-primary rounded-circle p-2" style="width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center;">6</span>
            Health & Medical Insurance Details
        </h5>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label fw-semibold">Insurance Provider</label>
                <input type="text" name="insurance_provider" class="form-control @error('insurance_provider') is-invalid @enderror" value="{{ old('insurance_provider', $employee->insurance_provider) }}" placeholder="e.g. Daman, AXA / GIG, Sukoon">
                @error('insurance_provider') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-3">
                <label class="form-label fw-semibold">Policy / Contract Number</label>
                <input type="text" name="insurance_policy_number" class="form-control @error('insurance_policy_number') is-invalid @enderror" value="{{ old('insurance_policy_number', $employee->insurance_policy_number) }}" placeholder="e.g. POL-987654">
                @error('insurance_policy_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-2">
                <label class="form-label fw-semibold">Card / Member ID</label>
                <input type="text" name="insurance_card_number" class="form-control @error('insurance_card_number') is-invalid @enderror" value="{{ old('insurance_card_number', $employee->insurance_card_number) }}" placeholder="e.g. MEM-123456">
                @error('insurance_card_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-2">
                <label class="form-label fw-semibold">Coverage Category</label>
                <input type="text" name="insurance_coverage_category" class="form-control @error('insurance_coverage_category') is-invalid @enderror" value="{{ old('insurance_coverage_category', $employee->insurance_coverage_category) }}" placeholder="e.g. VIP, Category A, Basic">
                @error('insurance_coverage_category') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-2">
                <label class="form-label fw-semibold">Insurance Expiry Date</label>
                <input type="date" name="insurance_expiry_date" class="form-control @error('insurance_expiry_date') is-invalid @enderror" value="{{ old('insurance_expiry_date', $employee->insurance_expiry_date?->format('Y-m-d')) }}">
                @error('insurance_expiry_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>
    </div>

    @if(auth()->user()->hasAnyPermission(['manage_employee_credentials', 'manage_employees']))
    <div class="card-custom mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div><h5 class="mb-1">ESS (Employee Self-Service)</h5><p class="small text-secondary mb-0">Manage login access, roles and passwords in ESS.</p></div>
        <a href="{{ route('tenant.employee_ess.show', $employee) }}" class="btn btn-light border">Manage ESS account</a>
    </div>
    @endif

    <div class="d-flex justify-content-end gap-3 mb-5">
        <a href="{{ route('tenant.employees.show', $employee) }}" class="btn btn-light border px-4 py-2 fw-semibold">Cancel</a>
        <button type="submit" class="btn btn-primary px-5 py-2 fw-semibold shadow-sm">
            <i class="bi bi-check-circle me-1"></i> Save Changes
        </button>
    </div>
</form>
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        function filterDepartments() {
            const selectedBranch = $('#branch_id').val();
            let currentDept = $('#department_id').val();
            let validCurrentDept = false;

            $('#department_id option').each(function() {
                const branchId = $(this).data('branch-id');
                if (!branchId || branchId == selectedBranch || !selectedBranch) {
                    $(this).show().prop('disabled', false);
                    if ($(this).val() == currentDept) {
                        validCurrentDept = true;
                    }
                } else {
                    $(this).hide().prop('disabled', true);
                }
            });

            if (!validCurrentDept && currentDept) {
                $('#department_id').val('');
            }

            filterDesignations();
        }

        function filterDesignations() {
            const selectedDept = $('#department_id').val();
            let currentDesig = $('#designation_id').val();
            let validCurrentDesig = false;

            $('#designation_id option').each(function() {
                const deptId = $(this).data('department-id');
                if (!deptId || deptId == selectedDept || !selectedDept) {
                    $(this).show().prop('disabled', false);
                    if ($(this).val() == currentDesig) {
                        validCurrentDesig = true;
                    }
                } else {
                    $(this).hide().prop('disabled', true);
                }
            });

            if (!validCurrentDesig && currentDesig) {
                $('#designation_id').val('');
            }
        }

        $('#branch_id').on('change', filterDepartments);
        $('#department_id').on('change', filterDesignations);
        filterDepartments();
    });
</script>
@endpush
