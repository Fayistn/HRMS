@extends('tenant.layouts.app')

@section('title', 'Add New Designation')

@section('content')
<div class="mb-4">
    <a href="{{ route('tenant.designations.index') }}" class="text-decoration-none text-primary small fw-semibold">
        <i class="bi bi-arrow-left"></i> Back to Designations List
    </a>
    <h3 class="fw-bold text-dark mt-2">Add New Designation</h3>
    <p class="text-secondary mb-0">Create a job title/role linked to a functional department.</p>
</div>

<div class="row">
    <div class="col-12 col-lg-8">
        <div class="card-custom">
            <form method="POST" action="{{ route('tenant.designations.store') }}">
                @csrf

                <div class="mb-3">
                    <label for="department_id" class="form-label fw-semibold text-secondary small">Department <span class="text-danger">*</span></label>
                    <select class="form-select @error('department_id') is-invalid @enderror" id="department_id" name="department_id" required>
                        <option value="" disabled selected>-- Select Department --</option>
                        @foreach($departments as $dept)
                            <option value="{{ $dept->id }}" {{ old('department_id') == $dept->id ? 'selected' : '' }}>
                                {{ $dept->name }} ({{ $dept->branch->name ?? 'N/A' }})
                            </option>
                        @endforeach
                    </select>
                    @error('department_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label for="title" class="form-label fw-semibold text-secondary small">Designation / Job Title <span class="text-danger">*</span></label>
                    <input type="text" class="form-control @error('title') is-invalid @enderror" id="title" name="title" value="{{ old('title') }}" required placeholder="e.g. Senior Software Engineer">
                    @error('title')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="description" class="form-label fw-semibold text-secondary small">Job Description</label>
                    <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="4" placeholder="Brief details about the role, duties, and qualifications...">{{ old('description') }}</textarea>
                    @error('description')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('tenant.designations.index') }}" class="btn btn-light border px-4">Cancel</a>
                    <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm">
                        Create Designation
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
