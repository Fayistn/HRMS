@extends('tenant.layouts.app')

@section('title', 'Roles & Permissions Matrix - HRMS')

@section('content')
<div class="container-fluid px-0">
    <!-- Header with Quick Action -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h3 class="fw-bold text-dark mb-1">
                <i class="bi bi-shield-lock-fill text-primary me-2"></i> Roles & Permissions Management
            </h3>
            <p class="text-muted mb-0 small">Configure role-based access control (RBAC) and granular module permissions across your company portal.</p>
        </div>
        <div>
            <button type="button" class="btn btn-primary px-4 py-2 fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#createRoleModal">
                <i class="bi bi-plus-circle me-1"></i> Add Custom Role
            </button>
        </div>
    </div>

    <!-- Stat Highlights -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card-custom h-100 p-3">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small fw-semibold">Defined Roles</div>
                        <div class="fs-4 fw-bold text-dark mt-1">{{ $roles->count() }}</div>
                    </div>
                    <div class="p-3 bg-primary bg-opacity-10 rounded-circle text-primary fs-4">
                        <i class="bi bi-person-badge"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card-custom h-100 p-3">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small fw-semibold">Standard System Roles</div>
                        <div class="fs-4 fw-bold text-dark mt-1">{{ $roles->where('is_system', true)->count() }}</div>
                    </div>
                    <div class="p-3 bg-success bg-opacity-10 rounded-circle text-success fs-4">
                        <i class="bi bi-shield-check"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card-custom h-100 p-3">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small fw-semibold">Custom Defined Roles</div>
                        <div class="fs-4 fw-bold text-dark mt-1">{{ $roles->where('is_system', false)->count() }}</div>
                    </div>
                    <div class="p-3 bg-info bg-opacity-10 rounded-circle text-info fs-4">
                        <i class="bi bi-sliders"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card-custom h-100 p-3">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-muted small fw-semibold">Available Module Actions</div>
                        <div class="fs-4 fw-bold text-dark mt-1">{{ $totalPermissions }}</div>
                    </div>
                    <div class="p-3 bg-warning bg-opacity-10 rounded-circle text-warning fs-4">
                        <i class="bi bi-key-fill"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Roles Grid & Permissions Overview -->
    <div class="card-custom mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold text-dark mb-0">System & Custom Roles</h5>
            <span class="text-muted small">Select any role to configure its granular module permissions matrix.</span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Role Name</th>
                        <th>Scope & Description</th>
                        <th>Role Classification</th>
                        <th class="text-center">Assigned Users</th>
                        <th class="text-center">Active Permissions</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($roles as $role)
                    <tr>
                        <td class="ps-3 fw-bold text-dark">
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-primary bg-opacity-10 text-primary p-2 rounded-circle">
                                    <i class="bi {{ $role->name === 'Company Admin' ? 'bi-shield-shaded' : ($role->name === 'HR Manager' ? 'bi-people-fill' : 'bi-person') }}"></i>
                                </span>
                                <div>
                                    <div class="fs-6">{{ $role->name }}</div>
                                    @if($role->name === 'Company Admin')
                                        <span class="badge bg-primary text-white small" style="font-size: 0.7rem;">Full Superuser</span>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="text-muted small" style="max-width: 320px;">
                            {{ $role->description ?? 'Standard operational role without custom description.' }}
                        </td>
                        <td>
                            @if($role->is_system)
                                <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2 py-1">
                                    <i class="bi bi-lock-fill me-1"></i> System Protected
                                </span>
                            @else
                                <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 px-2 py-1">
                                    <i class="bi bi-pencil-square me-1"></i> Custom Role
                                </span>
                            @endif
                        </td>
                        <td class="text-center">
                            <span class="badge bg-light text-dark border px-3 py-1">
                                <i class="bi bi-person-fill text-muted me-1"></i> {{ $role->users_count }}
                            </span>
                        </td>
                        <td class="text-center">
                            @if($role->name === 'Company Admin')
                                <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-3 py-1">
                                    <i class="bi bi-check-all me-1"></i> All Modules (100%)
                                </span>
                            @else
                                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-1">
                                    {{ $role->permissions_count }} / {{ $totalPermissions }} Active
                                </span>
                            @endif
                        </td>
                        <td class="text-end pe-3">
                            <div class="d-inline-flex align-items-center gap-1">
                                <a href="{{ route('tenant.roles.edit', $role) }}" class="btn btn-sm btn-outline-primary fw-semibold d-inline-flex align-items-center gap-1">
                                    <i class="bi bi-sliders"></i> Configure Permissions
                                </a>

                                @if(!$role->is_system)
                                    <form action="{{ route('tenant.roles.destroy', $role) }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" 
                                                class="btn btn-sm btn-outline-danger confirm-action" 
                                                data-confirm-title="Delete Custom Role?" 
                                                data-confirm-text="Are you sure you want to delete role [{{ $role->name }}]? This action cannot be undone."
                                                title="Delete Custom Role">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">No roles found.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Module Coverage Reference Card -->
    <div class="card-custom">
        <h5 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
            <i class="bi bi-collection-fill text-primary"></i> Granular Module Permissions Architecture
        </h5>
        <p class="text-muted small mb-4">The system provides fine-grained control across all core operations. Each module supports standard CRUD actions (View, Save/Create, Edit, Delete) plus dedicated administrative workflow actions.</p>

        <div class="row g-3">
            @foreach($modules as $moduleKey => $module)
            <div class="col-md-6 col-xl-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="bi {{ $module['icon'] }} text-primary fs-5"></i>
                        <h6 class="fw-bold text-dark mb-0">{{ $module['name'] }}</h6>
                    </div>
                    <p class="text-muted small mb-2" style="min-height: 38px;">{{ $module['description'] }}</p>
                    <div class="d-flex flex-wrap gap-1">
                        @foreach($module['permissions'] as $permKey => $permMeta)
                            @php
                                $badge = \App\Services\Tenant\PermissionCatalog::getActionBadge($permMeta['action']);
                            @endphp
                            <span class="badge {{ $badge['badge'] }} small" title="{{ $permMeta['description'] }}">
                                <i class="bi {{ $badge['icon'] }} me-1"></i> {{ $permMeta['label'] }}
                            </span>
                        @endforeach
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    </div>
</div>

<!-- Modal: Create Custom Role -->
<div class="modal fade" id="createRoleModal" tabindex="-1" aria-labelledby="createRoleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom px-4 py-3">
                <h5 class="modal-title fw-bold text-dark" id="createRoleModalLabel">
                    <i class="bi bi-shield-plus text-primary me-2"></i> Create Custom Role
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="{{ route('tenant.roles.store') }}" method="POST">
                @csrf
                <div class="modal-body px-4 py-3">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Role Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" placeholder="e.g. Operations Supervisor, Project Lead, Recruiter" required value="{{ old('name') }}">
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Role Description</label>
                        <textarea name="description" class="form-control @error('description') is-invalid @enderror" rows="3" placeholder="Describe the responsibilities and scope of this role...">{{ old('description') }}</textarea>
                        @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div class="form-text small text-muted">You will be taken directly to the permission matrix to toggle specific module actions.</div>
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light border px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4 fw-semibold shadow-sm">
                        <i class="bi bi-check-circle me-1"></i> Create & Configure Matrix
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
