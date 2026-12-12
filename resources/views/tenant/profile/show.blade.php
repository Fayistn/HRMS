@extends('tenant.layouts.app')

@section('title', 'My Profile & Security')

@section('content')
<!-- Page Header -->
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold text-dark mb-1">My Profile & Account Security</h3>
        <p class="text-secondary mb-0">View your personal workforce details, organization hierarchy, and manage your portal security credentials.</p>
    </div>
    <div>
        <a href="{{ route('tenant.dashboard') }}" class="btn btn-light border">
            <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
        </a>
    </div>
</div>

<!-- Employee Header Card -->
<div class="card-custom mb-4 p-4 shadow-sm border bg-white">
    <div class="row align-items-center g-4">
        <div class="col-auto">
            @if($employee && $employee->avatar_path)
                <img src="{{ asset('storage/' . $employee->avatar_path) }}" 
                     alt="{{ $user->name }}" 
                     class="rounded-circle object-fit-cover border shadow-sm" 
                     width="90" height="90">
            @else
                <div class="rounded-circle bg-primary bg-opacity-10 text-primary fw-bold d-flex align-items-center justify-content-center border border-primary border-opacity-25 shadow-sm fs-2" 
                     style="width: 90px; height: 90px;">
                    {{ strtoupper(substr($user->name, 0, 2)) }}
                </div>
            @endif
        </div>
        <div class="col">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <h4 class="fw-bold text-dark mb-0">{{ $employee ? $employee->full_name : $user->name }}</h4>
                @if($employee)
                <span class="badge bg-light text-primary border border-primary border-opacity-25 px-3 py-1 font-monospace fw-bold">
                    {{ $employee->employee_code }}
                </span>
                @endif
                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-1 rounded-pill small fw-semibold">
                    <i class="bi bi-shield-check me-1"></i> {{ $user->role ? $user->role->name : 'Staff Member' }}
                </span>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-4 text-muted small">
                @if($employee)
                <div>
                    <i class="bi bi-briefcase me-1 text-secondary"></i>
                    <strong>{{ $employee->designation->title ?? 'Team Member' }}</strong> 
                    &bull; {{ $employee->department->name ?? 'General' }}
                </div>
                <div>
                    <i class="bi bi-geo-alt me-1 text-secondary"></i>
                    {{ $employee->branch->name ?? 'Main Office' }}
                </div>
                @endif
                <div>
                    <i class="bi bi-envelope me-1 text-secondary"></i>
                    {{ $user->email }}
                </div>
                @if($employee && $employee->phone)
                <div>
                    <i class="bi bi-telephone me-1 text-secondary"></i>
                    {{ $employee->phone }}
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

<!-- Tabs Navigation -->
<ul class="nav nav-tabs border-bottom mb-4" id="profileTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active fw-semibold text-dark" id="personal-tab" data-bs-toggle="tab" data-bs-target="#personal" type="button" role="tab">
            <i class="bi bi-person me-1"></i> Personal Information
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold text-dark" id="job-tab" data-bs-toggle="tab" data-bs-target="#job" type="button" role="tab">
            <i class="bi bi-briefcase me-1"></i> Job & Organization
        </button>
    </li>
    @if(\App\Support\PlanFeatures::allows('document_vault'))
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold text-dark d-flex align-items-center gap-2" id="docs-tab" data-bs-toggle="tab" data-bs-target="#docs" type="button" role="tab">
            <i class="bi bi-folder-fill text-warning"></i> My Documents
            @if($employee)
            <span class="badge bg-secondary rounded-pill px-2 py-0.5 small">{{ $employee->documents->count() }}</span>
            @endif
        </button>
    </li>
    @endif
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold text-dark d-flex align-items-center gap-2" id="security-tab" data-bs-toggle="tab" data-bs-target="#security" type="button" role="tab">
            <i class="bi bi-key-fill text-primary"></i> Account Security & Password
        </button>
    </li>
</ul>

<!-- Tabs Content Panes -->
<div class="tab-content" id="profileTabsContent">
    <!-- 1. Personal Information Pane -->
    <div class="tab-pane fade show active" id="personal" role="tabpanel">
        <div class="row g-4">
            <div class="col-md-6">
                <div class="card-custom h-100 p-4 border bg-white">
                    <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">
                        <i class="bi bi-person-lines-fill text-primary me-2"></i>Personal Contact Info
                    </h6>
                    <div class="row g-3 small">
                        <div class="col-5 text-muted">Full Name:</div>
                        <div class="col-7 fw-semibold text-dark">{{ $employee ? $employee->full_name : $user->name }}</div>

                        <div class="col-5 text-muted">Work Login Email:</div>
                        <div class="col-7 fw-semibold text-dark font-monospace">{{ $user->email }}</div>

                        <div class="col-5 text-muted">Personal Email:</div>
                        <div class="col-7 text-dark">{{ $employee->personal_email ?? '—' }}</div>

                        <div class="col-5 text-muted">Mobile Phone:</div>
                        <div class="col-7 text-dark">{{ $employee->phone ?? '—' }}</div>

                        <div class="col-5 text-muted">Gender:</div>
                        <div class="col-7 text-capitalize text-dark">{{ $employee->gender ?? '—' }}</div>

                        <div class="col-5 text-muted">Nationality:</div>
                        <div class="col-7 text-dark">{{ $employee->nationality ?? '—' }}</div>

                        <div class="col-5 text-muted">Date of Birth:</div>
                        <div class="col-7 text-dark">{{ $employee && $employee->date_of_birth ? $employee->date_of_birth->format('d M Y') : '—' }}</div>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card-custom h-100 p-4 border bg-white">
                    <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">
                        <i class="bi bi-geo-alt-fill text-danger me-2"></i>Emergency Contact & Address
                    </h6>
                    <div class="row g-3 small">
                        <div class="col-5 text-muted">Emergency Person:</div>
                        <div class="col-7 fw-semibold text-dark">{{ $employee->emergency_contact_name ?? '—' }}</div>

                        <div class="col-5 text-muted">Emergency Phone:</div>
                        <div class="col-7 text-dark">{{ $employee->emergency_contact_phone ?? '—' }}</div>

                        <div class="col-5 text-muted">Relationship:</div>
                        <div class="col-7 text-dark">{{ $employee->emergency_contact_relation ?? '—' }}</div>

                        <div class="col-5 text-muted">Current Address:</div>
                        <div class="col-7 text-dark">{{ $employee->current_address ?? '—' }}</div>

                        <div class="col-5 text-muted">Permanent Address:</div>
                        <div class="col-7 text-dark">{{ $employee->permanent_address ?? '—' }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. Job & Organization Pane -->
    <div class="tab-pane fade" id="job" role="tabpanel">
        <div class="row g-4">
            <div class="col-md-6">
                <div class="card-custom h-100 p-4 border bg-white">
                    <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">
                        <i class="bi bi-diagram-3-fill text-primary me-2"></i>Organizational Placement
                    </h6>
                    <div class="row g-3 small">
                        <div class="col-5 text-muted">Department:</div>
                        <div class="col-7 fw-semibold text-dark">{{ $employee->department->name ?? 'General' }}</div>

                        <div class="col-5 text-muted">Designation:</div>
                        <div class="col-7 fw-semibold text-dark">{{ $employee->designation->title ?? 'Staff' }}</div>

                        <div class="col-5 text-muted">Office Branch:</div>
                        <div class="col-7 text-dark">{{ $employee->branch->name ?? 'Main Branch' }}</div>

                        <div class="col-5 text-muted">Reporting Manager:</div>
                        <div class="col-7 text-dark">{{ $employee->reportingManager ? $employee->reportingManager->full_name : 'Direct / Management' }}</div>

                        <div class="col-5 text-muted">Joining Date:</div>
                        <div class="col-7 text-dark">{{ $employee && $employee->joining_date ? $employee->joining_date->format('d M Y') : '—' }}</div>

                        <div class="col-5 text-muted">Employment Type:</div>
                        <div class="col-7 text-capitalize text-dark">{{ $employee ? str_replace('_', ' ', $employee->employment_type) : '—' }}</div>

                        <div class="col-5 text-muted">Probation Status:</div>
                        <div class="col-7 text-dark">
                            @if($employee && $employee->probation_end_date)
                                {{ $employee->probation_end_date > now() ? 'In Probation (until ' . $employee->probation_end_date->format('d M Y') . ')' : 'Completed' }}
                            @else
                                Confirmed
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <!-- Assigned Hardware Assets -->
            <div class="col-md-6">
                <div class="card-custom h-100 p-4 border bg-white">
                    <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">
                        <i class="bi bi-laptop text-success me-2"></i>Assigned Hardware & Assets
                    </h6>

                    @if($employee && $employee->assets->isNotEmpty())
                        <div class="list-group list-group-flush">
                            @foreach($employee->assets as $asset)
                            <div class="list-group-item px-0 py-2 border-bottom d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="avatar-placeholder avatar-sm text-primary" style="width: 32px; height: 32px;">
                                        <i class="bi {{ $asset->category_icon }}"></i>
                                    </div>
                                    <div>
                                        <strong class="text-dark d-block small">{{ $asset->name }}</strong>
                                        <small class="text-muted font-monospace" style="font-size: 0.7rem;">{{ $asset->asset_code }} • S/N: {{ $asset->serial_number ?? 'N/A' }}</small>
                                    </div>
                                </div>
                                <span class="badge bg-light text-dark border small">Since {{ $asset->assigned_date?->format('d M Y') }}</span>
                            </div>
                            @endforeach
                        </div>
                    @else
                        <div class="text-center py-4 text-secondary">
                            <i class="bi bi-box-seam fs-1 text-muted d-block mb-2"></i>
                            <p class="small mb-0">No company assets currently registered to your custody.</p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- 3. My Documents Pane -->
    @if(\App\Support\PlanFeatures::allows('document_vault'))
    <div class="tab-pane fade" id="docs" role="tabpanel">
        <div class="card-custom p-0 overflow-hidden shadow-sm border bg-white">
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Document Title</th>
                            <th>Category</th>
                            <th>Expiry Date</th>
                            <th>Upload Date</th>
                            <th class="text-end">Download</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if($employee && $employee->documents->isNotEmpty())
                            @foreach($employee->documents as $doc)
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="bi bi-file-earmark-pdf-fill fs-4 text-danger"></i>
                                        <div>
                                            <strong class="text-dark d-block small">{{ $doc->title }}</strong>
                                            <small class="text-muted font-monospace" style="font-size: 0.7rem;">{{ $doc->file_name }}</small>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border font-monospace small">
                                        {{ strtoupper(str_replace('_', ' ', $doc->document_type)) }}
                                    </span>
                                </td>
                                <td>
                                    @if($doc->expiry_date)
                                        <span class="small {{ $doc->expiry_date < now() ? 'text-danger fw-bold' : ($doc->expiry_date < now()->addDays(60) ? 'text-warning fw-bold' : 'text-dark') }}">
                                            {{ $doc->expiry_date->format('d M Y') }}
                                        </span>
                                    @else
                                        <span class="text-muted small">No Expiry</span>
                                    @endif
                                </td>
                                <td><small class="text-muted">{{ $doc->created_at->format('d M Y') }}</small></td>
                                <td class="text-end">
                                    <a href="{{ route('tenant.employees.documents.download', [$employee, $doc]) }}" class="btn btn-sm btn-light border text-primary">
                                        <i class="bi bi-download me-1"></i> Download
                                    </a>
                                </td>
                            </tr>
                            @endforeach
                        @else
                            <tr>
                                <td colspan="5" class="text-center py-4 text-secondary">
                                    <i class="bi bi-folder2-open fs-2 d-block mb-2 text-muted"></i>
                                    No compliance documents uploaded to your vault yet.
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 4. Account Security & Password Change Pane -->
    @endif
    <div class="tab-pane fade" id="security" role="tabpanel">
        <div class="row justify-content-center">
            <div class="col-12 col-lg-8">
                <div class="card-custom p-4 border bg-white shadow-sm">
                    <h5 class="fw-bold text-dark border-bottom pb-3 mb-4 d-flex align-items-center gap-2">
                        <i class="bi bi-shield-lock-fill text-primary"></i> Change Portal Password
                    </h5>

                    <form method="POST" action="{{ route('tenant.profile.password.update') }}">
                        @csrf
                        @method('PUT')

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Current Password <span class="text-danger">*</span></label>
                            <input type="password" name="current_password" class="form-control @error('current_password') is-invalid @enderror" required placeholder="Enter your current password">
                            @error('current_password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">New Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" name="password" id="selfNewPassword" class="form-control font-monospace @error('password') is-invalid @enderror" required minlength="8" placeholder="Minimum 8 characters">
                                    <button class="btn btn-outline-secondary" type="button" onclick="const p=document.getElementById('selfNewPassword'); p.type=p.type==='password'?'text':'password';">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                                @error('password')
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Confirm New Password <span class="text-danger">*</span></label>
                                <input type="password" name="password_confirmation" class="form-control font-monospace" required minlength="8" placeholder="Re-enter new password">
                            </div>
                        </div>

                        <div class="alert alert-light border p-3 rounded-3 mb-4 small text-secondary">
                            <h6 class="fw-bold text-dark mb-1"><i class="bi bi-shield-check text-success me-1"></i> Password Security Requirements:</h6>
                            <ul class="mb-0 ps-3">
                                <li>Must be at least 8 characters long.</li>
                                <li>Must be different from your current password.</li>
                                <li>Must match the confirmation password.</li>
                            </ul>
                        </div>

                        <div class="d-flex justify-content-end">
                            <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold shadow-sm">
                                <i class="bi bi-check-circle me-1"></i> Update My Password
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

@endsection
