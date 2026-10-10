@extends('tenant.layouts.app')

@section('title', 'Add New Department')

@section('content')
<div class="mb-4">
    <a href="{{ route('tenant.departments.index') }}" class="text-decoration-none text-primary small fw-semibold">
        <i class="bi bi-arrow-left"></i> Back to Departments List
    </a>
    <h3 class="fw-bold text-dark mt-2">Add New Department</h3>
    <p class="text-secondary mb-0">Create a new organizational department linked to a branch office.</p>
</div>

<div class="row">
    <div class="col-12 col-lg-8">
        <div class="card-custom">
            <form method="POST" action="{{ route('tenant.departments.store') }}">
                @csrf

                <div class="mb-3">
                    <label for="branch_id" class="form-label fw-semibold text-secondary small">Branch Office <span class="text-danger">*</span></label>
                    <select class="form-select @error('branch_id') is-invalid @enderror" id="branch_id" name="branch_id" required>
                        <option value="" disabled selected>-- Select Branch --</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}" {{ old('branch_id') == $branch->id ? 'selected' : '' }}>
                                {{ $branch->name }} ({{ $branch->code }})
                            </option>
                        @endforeach
                    </select>
                    @error('branch_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label for="name" class="form-label fw-semibold text-secondary small">Department Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name') }}" required placeholder="e.g. Human Resources">
                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="code" class="form-label fw-semibold text-secondary small">Department Code <span class="text-danger">*</span></label>
                        <input type="text" class="form-control @error('code') is-invalid @enderror" id="code" name="code" value="{{ old('code') }}" required placeholder="e.g. DEPT-HR">
                        @error('code')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="mb-4">
                    <label for="head_employee_id" class="form-label fw-semibold text-secondary small">Department Supervisor / Manager</label>
                    <select class="form-select @error('head_employee_id') is-invalid @enderror" id="head_employee_id" name="head_employee_id">
                        <option value="" selected>-- Not Assigned (Select Supervisor) --</option>
                        @foreach($employees as $employee)
                            <option value="{{ $employee->id }}" {{ old('head_employee_id') == $employee->id ? 'selected' : '' }}>
                                {{ $employee->full_name }} ({{ $employee->employee_code }})
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text text-muted small">You can assign a supervisor now, or assign one later.</div>
                    @error('head_employee_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('tenant.departments.index') }}" class="btn btn-light border px-4">Cancel</a>
                    <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm">
                        Create Department
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
