@extends('tenant.layouts.app')

@section('title', $employee->full_name . ' - Employee Profile')

@section('content')
@php($hasDocumentVault = \App\Support\PlanFeatures::allows('document_vault'))
@php($canUploadDocuments = $hasDocumentVault && (auth()->user()->employee_id === $employee->id || auth()->user()->hasPermission('edit_employees') || auth()->user()->hasPermission('manage_employees') || auth()->user()->hasRole('Company Admin')))
@php($canRecordLeaving = auth()->user()->hasAnyPermission(['edit_employees', 'manage_employees']))
<!-- Top Header & Breadcrumb -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h3 class="fw-bold text-dark mb-1">{{ $employee->full_name }}</h3>
        <p class="text-secondary mb-0">Employee Profile &bull; <span class="font-monospace fw-bold text-primary">{{ $employee->employee_code }}</span></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @if(auth()->user()->hasPermission('manage_employees') || auth()->user()->hasPermission('edit_employees'))
        <a href="{{ route('tenant.employees.edit', $employee) }}" class="btn btn-light border fw-semibold px-3 rounded-3 shadow-sm">
            <i class="bi bi-pencil me-1"></i> Edit Profile
        </a>
        <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#employeeLeavingModal">
            <i class="bi bi-person-dash me-1"></i>{{ $employee->leaving_date ? 'Edit leaving details' : 'Record employee leaving' }}
        </button>
        @endif
        @if(auth()->user()->hasAnyPermission(['manage_employee_credentials', 'manage_employees']))
        <a href="{{ route('tenant.employee_ess.show', $employee) }}" class="btn btn-light border"><i class="bi bi-shield-lock me-1"></i>ESS</a>
        @endif
        <a href="{{ route('tenant.employees.index') }}" class="btn btn-light border fw-semibold px-3 rounded-3 shadow-sm">
            <i class="bi bi-arrow-left me-1"></i> All Employees
        </a>
    </div>
</div>

@if((int) session('employee_setup_id') === $employee->id)
<div class="card-custom mb-4">
    <h5 class="fw-semibold mb-2">Next steps</h5>
    <p class="text-secondary mb-3">The employee profile is saved. Set up salary before processing payroll, and create an ESS account if this employee needs to sign in.</p>
    <div class="d-flex flex-wrap gap-2">
        @if(auth()->user()->hasPermission('view_payroll') && auth()->user()->hasAnyPermission(['manage_salary_structures', 'process_payroll']))
        <a href="{{ route('tenant.salary_structures.index', ['employee_id' => $employee->id]) }}" class="btn btn-outline-primary"><i class="bi bi-wallet2 me-1"></i>Set up Salary &amp; Benefits</a>
        @endif
        @if(auth()->user()->hasAnyPermission(['manage_employee_credentials', 'manage_employees']))
        <a href="{{ route('tenant.employee_ess.show', $employee) }}" class="btn btn-outline-primary"><i class="bi bi-shield-lock me-1"></i>Set up ESS</a>
        @endif
    </div>
    @if(!auth()->user()->hasPermission('view_payroll') || !auth()->user()->hasAnyPermission(['manage_salary_structures', 'process_payroll']) || !auth()->user()->hasAnyPermission(['manage_employee_credentials', 'manage_employees']))
    <p class="small text-secondary mt-3 mb-0">Ask an authorised administrator to complete any setup you cannot access.</p>
    @endif
</div>
@endif

<!-- Employee Header Card -->
<div class="card-custom mb-4">
    <div class="row align-items-center g-4">
        <div class="col-auto">
            @if($employee->avatar_path)
                <img src="{{ asset('storage/' . $employee->avatar_path) }}" 
                     alt="{{ $employee->full_name }}" 
                     class="rounded-circle object-fit-cover border shadow-sm" 
                     width="96" height="96">
            @else
                <div class="rounded-circle bg-primary bg-opacity-10 text-primary fw-bold d-flex align-items-center justify-content-center border border-primary border-opacity-25 shadow-sm" 
                     style="width: 96px; height: 96px; font-size: 2.2rem;">
                    {{ strtoupper(substr($employee->first_name, 0, 1) . substr($employee->last_name ?? '', 0, 1)) }}
                </div>
            @endif
        </div>
        <div class="col">
            <div class="d-flex flex-wrap align-items-center gap-3 mb-2">
                <h4 class="fw-bold text-dark mb-0">{{ $employee->full_name }}</h4>
                <span class="badge bg-light text-primary border border-primary border-opacity-25 px-3 py-1 font-monospace fw-bold">
                    {{ $employee->employee_code }}
                </span>
                @if($employee->employment_status === 'active')
                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-3 py-1 rounded-pill small fw-semibold">
                        <i class="bi bi-check-circle me-1"></i> Active
                    </span>
                @elseif($employee->employment_status === 'on_leave')
                    <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 px-3 py-1 rounded-pill small fw-semibold">
                        <i class="bi bi-clock me-1"></i> On Leave
                    </span>
                @elseif($employee->employment_status === 'resigned')
                    <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-3 py-1 rounded-pill small fw-semibold">
                        Resigned
                    </span>
                @else
                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-3 py-1 rounded-pill small fw-semibold">
                        Terminated
                    </span>
                @endif
            </div>

            <div class="d-flex flex-wrap align-items-center gap-4 text-muted small">
                <div>
                    <i class="bi bi-briefcase me-1 text-secondary"></i>
                    <strong>{{ $employee->designation->title ?? 'No Designation' }}</strong> 
                    &bull; {{ $employee->department->name ?? 'General' }}
                </div>
                <div>
                    <i class="bi bi-geo-alt me-1 text-secondary"></i>
                    {{ $employee->branch->name ?? 'Main Branch' }} ({{ $employee->branch->country ?? '' }})
                </div>
                <div>
                    <i class="bi bi-envelope me-1 text-secondary"></i>
                    {{ $employee->email }}
                </div>
                @if($employee->phone)
                <div>
                    <i class="bi bi-telephone me-1 text-secondary"></i>
                    {{ $employee->phone }}
                </div>
                @endif
            </div>
        </div>
        @if($canUploadDocuments)
        <div class="col-12 col-md-auto text-md-end">
            <button type="button" class="btn btn-primary fw-semibold px-3 py-2 shadow-sm rounded-3" data-bs-toggle="modal" data-bs-target="#uploadDocModal">
                <i class="bi bi-cloud-arrow-up me-1"></i> Upload Document
            </button>
        </div>
        @endif
    </div>
</div>

<!-- Tabs Navigation -->
<ul class="nav nav-tabs border-bottom mb-4" id="employeeTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active fw-semibold text-dark" id="overview-tab" data-bs-toggle="tab" data-bs-target="#overview" type="button" role="tab">
            <i class="bi bi-person me-1"></i> Profile & Organization
        </button>
    </li>
    @if(!in_array(request()->attributes->get('tenant')?->country, ['India', 'IN'], true))
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold text-dark" id="compliance-tab" data-bs-toggle="tab" data-bs-target="#compliance" type="button" role="tab">
                <i class="bi bi-shield-check me-1"></i> ID & Visa
            </button>
        </li>
    @endif
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold text-dark" id="financial-tab" data-bs-toggle="tab" data-bs-target="#financial" type="button" role="tab">
            <i class="bi bi-cash-stack me-1"></i> Compensation & Bank
        </button>
    </li>
    @if($hasDocumentVault)
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold text-dark d-flex align-items-center gap-2" id="documents-tab" data-bs-toggle="tab" data-bs-target="#documents" type="button" role="tab">
            <i class="bi bi-folder-fill text-warning"></i> Document Vault
            <span class="badge bg-secondary rounded-pill px-2 py-0.5 small">{{ $employee->documents->count() }}</span>
        </button>
    </li>

    @endif
</ul>

<!-- Tabs Content Panes -->
<div class="tab-content" id="employeeTabsContent">
    <!-- 1. Profile & Organization Pane -->
    <div class="tab-pane fade show active" id="overview" role="tabpanel">
        <div class="row g-4">
            <div class="col-md-6">
                <div class="card-custom h-100">
                    <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">Employment Details</h6>
                    <div class="row g-2 small">
                        <div class="col-5 text-muted">Employment Type:</div>
                        <div class="col-7 fw-semibold text-capitalize text-dark">{{ str_replace('_', ' ', $employee->employment_type) }}</div>

                        <div class="col-5 text-muted">Joining Date:</div>
                        <div class="col-7 fw-semibold text-dark">{{ $employee->joining_date?->format('d M Y') ?? 'N/A' }}</div>

                        @if($employee->leaving_date)
                        <div class="col-5 text-muted">Last Working Date:</div>
                        <div class="col-7 fw-semibold text-dark">{{ $employee->leaving_date->format('d M Y') }}</div>
                        @endif

                        <div class="col-5 text-muted">Probation End Date:</div>
                        <div class="col-7 fw-semibold text-dark">{{ $employee->probation_end_date?->format('d M Y') ?? 'Not Set' }}</div>

                        <div class="col-5 text-muted">Reporting Manager:</div>
                        <div class="col-7 fw-semibold text-dark">
                            @if($employee->reportingManager)
                                <a href="{{ route('tenant.employees.show', $employee->reportingManager) }}" class="text-decoration-none">
                                    {{ $employee->reportingManager->full_name }} ({{ $employee->reportingManager->employee_code }})
                                </a>
                            @else
                                <span class="text-muted">None Assigned</span>
                            @endif
                        </div>

                        <div class="col-5 text-muted">Subordinates:</div>
                        <div class="col-7 fw-semibold text-dark">{{ $employee->subordinates->count() }} Team Member(s)</div>

                        <div class="col-5 text-muted">Portal Login:</div>
                        <div class="col-7">
                            @if($employee->user && $employee->user->is_active)
                                <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1 small">
                                    Enabled ({{ $employee->user->role->name ?? 'Standard Role' }})
                                </span>
                            @else
                                <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2 py-1 small">
                                    {{ $employee->user ? 'Disabled' : 'No Account' }}
                                </span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card-custom h-100">
                    <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">Personal & Emergency Contact</h6>
                    <div class="row g-2 small">
                        <div class="col-5 text-muted">Date of Birth:</div>
                        <div class="col-7 fw-semibold text-dark">{{ $employee->date_of_birth?->format('d M Y') ?? 'N/A' }}</div>

                        <div class="col-5 text-muted">Gender:</div>
                        <div class="col-7 fw-semibold text-capitalize text-dark">{{ $employee->gender ?? 'N/A' }}</div>

                        <div class="col-5 text-muted">Nationality:</div>
                        <div class="col-7 fw-semibold text-dark">{{ $employee->nationality ?? 'N/A' }}</div>

                        <div class="col-5 text-muted">Personal Email:</div>
                        <div class="col-7 fw-semibold text-dark">{{ $employee->personal_email ?? 'N/A' }}</div>

                        <div class="col-5 text-muted">Emergency Contact:</div>
                        <div class="col-7 fw-semibold text-dark">
                            @if($employee->emergency_contact_name)
                                {{ $employee->emergency_contact_name }}
                                @if($employee->emergency_contact_relation)
                                    <span class="text-muted">({{ $employee->emergency_contact_relation }})</span>
                                @endif
                                @if($employee->emergency_contact_phone)
                                    <div class="text-muted small"><i class="bi bi-telephone me-1"></i>{{ $employee->emergency_contact_phone }}</div>
                                @endif
                            @else
                                <span class="text-muted">N/A</span>
                            @endif
                        </div>

                        <div class="col-5 text-muted">Residential Address:</div>
                        <div class="col-7 text-dark">{{ $employee->current_address ?? 'N/A' }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if(!in_array(request()->attributes->get('tenant')?->country, ['India', 'IN'], true))
    <!-- Identification and visa details for workspaces that require them. -->
    <div class="tab-pane fade" id="compliance" role="tabpanel">
        <div class="card-custom">
            <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">Government Identification & Visa Details</h6>
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="p-3 bg-light rounded-3 border">
                        <div class="text-muted small mb-1">National / Civil / Emirates ID</div>
                        <div class="fw-bold fs-6 text-dark font-monospace">{{ $employee->national_id_number ?? 'Not Recorded' }}</div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="p-3 bg-light rounded-3 border">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-muted small">Passport Details</span>
                            @if($employee->passport_expiry_date)
                                @if($employee->passport_expiry_date->isPast())
                                    <span class="badge bg-danger">Expired</span>
                                @elseif($employee->passport_expiry_date->diffInDays(now()) <= 60)
                                    <span class="badge bg-warning text-dark">Expiring Soon</span>
                                @else
                                    <span class="badge bg-success">Valid</span>
                                @endif
                            @endif
                        </div>
                        <div class="fw-bold fs-6 text-dark font-monospace">{{ $employee->passport_number ?? 'Not Recorded' }}</div>
                        <div class="text-muted small mt-1">
                            Expiry: {{ $employee->passport_expiry_date?->format('d M Y') ?? 'N/A' }}
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="p-3 bg-light rounded-3 border">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-muted small">Visa / Residence File</span>
                            @if($employee->visa_expiry_date)
                                @if($employee->visa_expiry_date->isPast())
                                    <span class="badge bg-danger">Expired</span>
                                @elseif($employee->visa_expiry_date->diffInDays(now()) <= 60)
                                    <span class="badge bg-warning text-dark">Expiring Soon</span>
                                @else
                                    <span class="badge bg-success">Valid</span>
                                @endif
                            @endif
                        </div>
                        <div class="fw-bold fs-6 text-dark font-monospace">{{ $employee->visa_number ?? 'Not Recorded' }}</div>
                        <div class="text-muted small mt-1">
                            Expiry: {{ $employee->visa_expiry_date?->format('d M Y') ?? 'N/A' }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif

    <!-- 3. Financial & Compensation Pane -->
    <div class="tab-pane fade" id="financial" role="tabpanel">
        <div class="card-custom mb-4">
            <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">Salary & Bank Account Information</h6>
            @if(auth()->user()->hasPermission('view_payroll') && auth()->user()->hasAnyPermission(['manage_salary_structures', 'process_payroll']))
                <p><a href="{{ route('tenant.salary_structures.index', ['employee_id' => $employee->id]) }}" class="btn btn-sm btn-light border">Manage Salary &amp; Benefits</a></p>
            @endif
            <div class="row g-4">
                <div class="col-md-3">
                    <div class="p-3 bg-light rounded-3 border">
                        <div class="text-muted small mb-1">Basic Monthly Salary</div>
                        <div class="small text-secondary mb-1">OT pay: {{ ($currentOvertime['enabled'] ?? false) ? (($currentOvertime['error'] ?? null) ? 'Schedule required' : (($tenant->currency ?? '').' '.$currentOvertime['hourly_rate'].' / hour')) : 'Disabled' }}</div>
                        @include('tenant.employees._overtime_rate_details', ['overtimePolicy' => $currentOvertime])
                        <div class="fw-bold fs-4 text-primary">
                            {{ number_format((float) ($currentSalary['basic_salary'] ?? $employee->basic_salary ?? 0), 2) }}
                            <small class="fs-6 text-muted">{{ $tenant->currency ?? 'USD' }}</small>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="p-3 bg-light rounded-3 border">
                        <div class="text-muted small mb-1">Bank Name</div>
                        <div class="fw-bold text-dark fs-6">{{ $employee->bank_name ?? 'N/A' }}</div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="p-3 bg-light rounded-3 border">
                        <div class="text-muted small mb-1">Account Number</div>
                        <div class="fw-bold text-dark fs-6 font-monospace">{{ $employee->bank_account_number ?? 'N/A' }}</div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="p-3 bg-light rounded-3 border">
                        <div class="text-muted small mb-1">IBAN / SWIFT</div>
                        <div class="fw-bold text-dark fs-6 font-monospace">{{ $employee->bank_swift_iban ?? 'N/A' }}</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Health & Medical Insurance Card -->
        <div class="card-custom">
            <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">
                <i class="bi bi-shield-check text-primary me-2"></i>Health & Medical Insurance Details
            </h6>
            <div class="row g-4">
                <div class="col-md-3">
                    <div class="p-3 bg-light rounded-3 border">
                        <div class="text-muted small mb-1">Insurance Provider</div>
                        <div class="fw-bold text-dark fs-6">{{ $employee->insurance_provider ?? 'Not Provided' }}</div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="p-3 bg-light rounded-3 border">
                        <div class="text-muted small mb-1">Policy / Contract Number</div>
                        <div class="fw-bold text-dark fs-6 font-monospace">{{ $employee->insurance_policy_number ?? 'N/A' }}</div>
                    </div>
                </div>

                <div class="col-md-2">
                    <div class="p-3 bg-light rounded-3 border">
                        <div class="text-muted small mb-1">Card / Member ID</div>
                        <div class="fw-bold text-dark fs-6 font-monospace">{{ $employee->insurance_card_number ?? 'N/A' }}</div>
                    </div>
                </div>

                <div class="col-md-2">
                    <div class="p-3 bg-light rounded-3 border">
                        <div class="text-muted small mb-1">Coverage Category</div>
                        <div class="fw-bold text-dark fs-6">{{ $employee->insurance_coverage_category ?? 'N/A' }}</div>
                    </div>
                </div>

                <div class="col-md-2">
                    <div class="p-3 bg-light rounded-3 border">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-muted small">Expiry Date</span>
                            @if($employee->insurance_expiry_date)
                                @if($employee->insurance_expiry_date->isPast())
                                    <span class="badge bg-danger">Expired</span>
                                @elseif($employee->insurance_expiry_date->diffInDays(now()) <= 60)
                                    <span class="badge bg-warning text-dark">Expiring</span>
                                @else
                                    <span class="badge bg-success">Active</span>
                                @endif
                            @endif
                        </div>
                        <div class="fw-bold text-dark fs-6">
                            {{ $employee->insurance_expiry_date?->format('d M Y') ?? 'No Expiry' }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 4. Document Vault Pane -->
    @if($hasDocumentVault)
    <div class="tab-pane fade" id="documents" role="tabpanel">
        <div class="card-custom">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold text-dark mb-0">Employee Document Vault</h6>
                @if($canUploadDocuments)
                <button type="button" class="btn btn-sm btn-primary fw-semibold" data-bs-toggle="modal" data-bs-target="#uploadDocModal">
                    <i class="bi bi-plus-circle me-1"></i> Upload Document
                </button>
                @endif
            </div>

            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Document Title</th>
                            <th>File Name / Size</th>
                            <th>Expiry Date</th>
                            <th>Uploaded On</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($employee->documents as $doc)
                        <tr>
                            <td>
                                <span class="badge bg-light text-dark border px-2.5 py-1 text-capitalize fw-semibold">
                                    {{ str_replace('_', ' ', $doc->document_type) }}
                                </span>
                            </td>
                            <td>
                                <div class="fw-bold text-dark">{{ $doc->title }}</div>
                            </td>
                            <td>
                                <div class="text-dark small">{{ $doc->file_name }}</div>
                                <div class="text-muted small">{{ $doc->formatted_size }}</div>
                            </td>
                            <td>
                                @if($doc->expiry_date)
                                    @if($doc->expiry_status === 'expired')
                                        <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2 py-1 small fw-semibold">
                                            Expired ({{ $doc->expiry_date->format('d M Y') }})
                                        </span>
                                    @elseif($doc->expiry_status === 'expiring_soon')
                                        <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 px-2 py-1 small fw-semibold">
                                            Expiring ({{ $doc->expiry_date->format('d M Y') }})
                                        </span>
                                    @else
                                        <span class="text-dark small">{{ $doc->expiry_date->format('d M Y') }}</span>
                                    @endif
                                @else
                                    <span class="text-muted small">No Expiry</span>
                                @endif
                            </td>
                            <td>
                                <span class="text-muted small">{{ $doc->created_at->format('d M Y') }}</span>
                            </td>
                            <td class="text-end">
                                <div class="d-flex justify-content-end gap-1">
                                    <a href="{{ route('tenant.employees.documents.download', [$employee, $doc]) }}" 
                                       class="btn btn-sm btn-light border" 
                                       title="Download File">
                                        <i class="bi bi-download text-primary"></i>
                                    </a>
                                    @if(auth()->user()->hasPermission('manage_employees') || auth()->user()->hasPermission('delete_employees'))
                                    <form method="POST" action="{{ route('tenant.employees.documents.destroy', [$employee, $doc]) }}" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="button" class="btn btn-sm btn-light border confirm-action"
                                            data-confirm-title="Delete Document?"
                                            data-confirm-text="Are you sure you want to delete this document [{{ $doc->title }}]?"
                                            data-confirm-icon="warning"
                                            data-confirm-btn="Yes, Delete"
                                            data-confirm-color="#ef4444"
                                            title="Delete">
                                            <i class="bi bi-trash-fill text-danger"></i>
                                        </button>
                                    </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">
                                <i class="bi bi-folder2-open fs-2 d-block mb-2 text-secondary"></i>
                                No documents uploaded to this employee's vault yet.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @endif
</div>

<!-- Upload Document Modal -->
@if($canUploadDocuments)
<div class="modal fade" id="uploadDocModal" tabindex="-1" aria-labelledby="uploadDocModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <form method="POST" action="{{ route('tenant.employees.documents.store', $employee) }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold text-dark" id="uploadDocModalLabel">
                        <i class="bi bi-cloud-arrow-up text-primary me-2"></i>Upload to Document Vault
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Document Category <span class="text-danger">*</span></label>
                        <select name="document_type" class="form-select @error('document_type') is-invalid @enderror" required>
                            <option value="passport" {{ old('document_type') === 'passport' ? 'selected' : '' }}>Passport Copy</option>
                            <option value="national_id" {{ old('document_type') === 'national_id' ? 'selected' : '' }}>Government ID</option>
                            @if(!in_array(request()->attributes->get('tenant')?->country, ['India', 'IN'], true))
                                <option value="visa" {{ old('document_type') === 'visa' ? 'selected' : '' }}>Residence Visa / Work Permit</option>
                            @endif
                            <option value="contract" {{ old('document_type') === 'contract' ? 'selected' : '' }}>Employment Contract / Offer Letter</option>
                            <option value="insurance" {{ old('document_type') === 'insurance' ? 'selected' : '' }}>Health / Medical Insurance Card</option>
                            <option value="certificate" {{ old('document_type') === 'certificate' ? 'selected' : '' }}>Degree / Academic Certificate</option>
                            <option value="driving_license" {{ old('document_type') === 'driving_license' ? 'selected' : '' }}>Driving License</option>
                            <option value="resume" {{ old('document_type') === 'resume' ? 'selected' : '' }}>Resume / CV</option>
                            <option value="experience_letter" {{ old('document_type') === 'experience_letter' ? 'selected' : '' }}>Experience / Relieving Letter</option>
                            <option value="other" {{ old('document_type', 'other') === 'other' ? 'selected' : '' }}>Other Document</option>
                        </select>
                        @error('document_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Document Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control @error('title') is-invalid @enderror" placeholder="e.g. Valid Passport 2026-2036" value="{{ old('title') }}" required>
                        @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Select File <span class="text-danger">*</span></label>
                        <input type="file" name="document_file" class="form-control @error('document_file') is-invalid @enderror" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt" required>
                        <div class="form-text small">Accepted formats: PDF, Images (JPG, PNG, WebP), Word (DOC, DOCX), Excel (XLS, XLSX), CSV, TXT (Max: {{ number_format((int) config('document_uploads.max_kilobytes') / 1024, 0) }}MB).</div>
                        @error('document_file') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Document Expiration Date (Optional)</label>
                        <input type="date" name="expiry_date" class="form-control @error('expiry_date') is-invalid @enderror" value="{{ old('expiry_date') }}">
                        <div class="form-text small">Set expiry date to receive automatic alerts prior to expiration.</div>
                        @error('expiry_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light border px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4 fw-semibold shadow-sm">Upload File</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@if($canRecordLeaving)
    @include('tenant.employees.partials.leaving-modal')
@endif
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        @if($canRecordLeaving && $errors->getBag('employeeLeaving')->any())
            bootstrap.Modal.getOrCreateInstance(document.getElementById('employeeLeavingModal')).show();
        @endif
        // Automatically switch to tab based on URL hash if provided
        let hash = window.location.hash;
        @if(auth()->user()->hasAnyPermission(['manage_employee_credentials', 'manage_employees']))
            if (hash === '#credentials') {
                window.location.replace(@json(route('tenant.employee_ess.show', $employee)));
                return;
            }
        @endif
        if (hash) {
            let triggerEl = document.querySelector('button[data-bs-target="' + hash + '"]');
            if (triggerEl) {
                bootstrap.Tab.getOrCreateInstance(triggerEl).show();
            }
        }

        // Keep active tab in URL hash on click
        $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function(e) {
            let target = $(e.target).data('bs-target');
            if (history.pushState) {
                history.pushState(null, null, target);
            } else {
                location.hash = target;
            }
        });

        // Automatically show modal and focus if validation failed
        @if($canUploadDocuments && $errors->hasAny(['document_file', 'title', 'document_type', 'expiry_date']))
            const uploadModalEl = document.getElementById('uploadDocModal');
            if (uploadModalEl) {
                const uploadModal = new bootstrap.Modal(uploadModalEl);
                uploadModal.show();
            }
        @endif
    });
</script>
@endpush
