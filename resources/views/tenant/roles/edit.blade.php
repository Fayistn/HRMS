@extends('tenant.layouts.app')

@section('title', "Permissions Matrix: {$role->name} - HRMS")

@section('content')
<div class="container-fluid px-0">
    <!-- Breadcrumb & Back -->
    <div class="d-flex align-items-center gap-2 mb-3">
        <a href="{{ route('tenant.roles.index') }}" class="btn btn-sm btn-light border text-muted d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i> Back to Roles
        </a>
        <span class="text-muted small">/</span>
        <span class="text-dark small fw-semibold">Role Permissions Matrix</span>
    </div>

    <!-- Role Header Card -->
    <div class="card-custom mb-4 border-start border-4 border-primary">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <h3 class="fw-bold text-dark mb-0">{{ $role->name }}</h3>
                    @if($role->is_system)
                        <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2 py-1">
                            <i class="bi bi-lock-fill me-1"></i> System Role
                        </span>
                    @else
                        <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 px-2 py-1">
                            <i class="bi bi-pencil-square me-1"></i> Custom Role
                        </span>
                    @endif
                </div>
                <p class="text-muted mb-0 small">{{ $role->description ?? 'Configure granular access to operational modules below.' }}</p>
            </div>

            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light text-dark border px-3 py-2">
                    <i class="bi bi-people-fill text-primary me-1"></i> {{ $role->users->count() }} Assigned Employee(s)
                </span>
                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-2" id="activePermissionCounter">
                    <i class="bi bi-check-circle-fill me-1"></i> {{ count($assignedPermissionIds) }} Permissions Granted
                </span>
            </div>
        </div>
    </div>

    @if($role->name === 'Company Admin')
        <div class="alert alert-warning border-0 bg-warning bg-opacity-10 p-3 rounded-3 mb-4 d-flex align-items-center gap-3">
            <i class="bi bi-shield-lock-fill fs-3 text-warning"></i>
            <div>
                <div class="fw-bold text-dark">Platform Superuser Protection Active</div>
                <div class="small text-muted">The <strong>Company Admin</strong> role possesses unrestricted inherent access across all tenant modules, operations, and system settings. All capabilities are locked on to prevent accidental organization lockout.</div>
            </div>
        </div>
    @endif

    <!-- Form: Permissions Matrix -->
    <form action="{{ route('tenant.roles.update', $role) }}" method="POST" id="permissionsMatrixForm">
        @csrf
        @method('PUT')

        <!-- Role Metadata Section -->
        <div class="card-custom mb-4">
            <h5 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                <i class="bi bi-info-circle-fill text-primary"></i> Role Description & Notes
            </h5>
            <div class="row g-3">
                <div class="col-md-12">
                    <label class="form-label fw-semibold">Role Description</label>
                    <input type="text" name="description" class="form-control" value="{{ old('description', $role->description) }}" placeholder="e.g. Oversees departmental leaves and team timesheets...">
                    <div class="form-text small text-muted">Provides helpful context for administrators when assigning roles to employees.</div>
                </div>
            </div>
        </div>

        <!-- Global Quick Action Toolbar -->
        <div class="card-custom mb-4 bg-light bg-opacity-50 py-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-bold text-dark small text-uppercase letter-spacing-1">
                        <i class="bi bi-toggles me-1 text-primary"></i> Bulk Actions:
                    </span>
                    @if($role->name !== 'Company Admin')
                        <button type="button" class="btn btn-sm btn-outline-primary fw-semibold" id="btnSelectAllGlobal">
                            <i class="bi bi-check-all me-1"></i> Grant Full Access (Check All)
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary fw-semibold" id="btnDeselectAllGlobal">
                            <i class="bi bi-x-circle me-1"></i> Revoke All
                        </button>
                    @endif
                </div>

                <div class="text-muted small">
                    Legend: 
                    <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 ms-1">View</span>
                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 ms-1">Save / Create</span>
                    <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 ms-1">Edit</span>
                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 ms-1">Delete</span>
                    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 ms-1">Special Action</span>
                </div>
            </div>
        </div>

        <!-- Modules Permissions Grid -->
        @foreach($modules as $moduleKey => $module)
        <div class="card-custom mb-4 module-card" data-module="{{ $moduleKey }}">
            <div class="d-flex flex-wrap justify-content-between align-items-center pb-3 mb-3 border-bottom gap-2">
                <div class="d-flex align-items-center gap-2">
                    <div class="p-2 bg-primary bg-opacity-10 text-primary rounded-3 fs-5">
                        <i class="bi {{ $module['icon'] }}"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold text-dark mb-0">{{ $module['name'] }}</h5>
                        <small class="text-muted">{{ $module['description'] }}</small>
                    </div>
                </div>

                @if($role->name !== 'Company Admin')
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-xs btn-sm btn-light border fw-semibold text-primary btn-select-module" data-module="{{ $moduleKey }}">
                        <i class="bi bi-check2-all me-1"></i> Select Module
                    </button>
                    <button type="button" class="btn btn-xs btn-sm btn-light border fw-semibold text-muted btn-deselect-module" data-module="{{ $moduleKey }}">
                        <i class="bi bi-dash-circle me-1"></i> Deselect
                    </button>
                </div>
                @endif
            </div>

            <!-- Granular Permissions in Module -->
            <div class="row g-3">
                @foreach($module['permissions'] as $permKey => $permMeta)
                    @php
                        $dbPerm = $dbPermissions->get($permKey);
                        $permId = $dbPerm ? $dbPerm->id : null;
                        $isGranted = $permId && in_array($permId, $assignedPermissionIds);
                        $badge = \App\Services\Tenant\PermissionCatalog::getActionBadge($permMeta['action']);
                        $isLockedAdmin = ($role->name === 'Company Admin');
                    @endphp

                    @if($permId)
                    <div class="col-md-6 col-xl-4">
                        <div class="p-3 border rounded-3 h-100 bg-white shadow-xs permission-box {{ $isGranted ? 'border-primary bg-primary bg-opacity-10' : '' }}" style="transition: all 0.2s ease;">
                            <div class="form-check d-flex align-items-start gap-2 mb-0">
                                <input class="form-check-input mt-1 permission-checkbox" 
                                       type="checkbox" 
                                       name="permissions[]" 
                                       value="{{ $permId }}" 
                                       id="perm_{{ $permId }}"
                                       data-module="{{ $moduleKey }}"
                                       {{ $isGranted || $isLockedAdmin ? 'checked' : '' }}
                                       {{ $isLockedAdmin ? 'disabled' : '' }}>
                                <label class="form-check-label w-100 cursor-pointer" for="perm_{{ $permId }}">
                                    <div class="d-flex align-items-center justify-content-between mb-1 gap-2">
                                        <span class="fw-bold text-dark small">{{ $permMeta['label'] }}</span>
                                        <span class="badge {{ $badge['badge'] }} small" style="font-size: 0.65rem;">
                                            <i class="bi {{ $badge['icon'] }} me-1"></i> {{ $badge['label'] }}
                                        </span>
                                    </div>
                                    <div class="text-muted small mb-2" style="font-size: 0.78rem; line-height: 1.35;">
                                        {{ $permMeta['description'] }}
                                    </div>
                                    <div class="small">
                                        <code class="text-secondary" style="font-size: 0.72rem;">{{ $permKey }}</code>
                                    </div>
                                </label>
                            </div>
                        </div>
                    </div>
                    @endif
                @endforeach
            </div>
        </div>
        @endforeach

        <!-- Bottom Action Bar -->
        <div class="card-custom mb-5 bg-white border border-primary border-opacity-25 shadow-sm p-3 sticky-bottom" style="bottom: 1rem; z-index: 1000;">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="small text-muted">
                    <i class="bi bi-shield-check text-success me-1"></i> Permissions are synced immediately into active user sessions.
                </div>

                <div class="d-flex align-items-center gap-3">
                    <a href="{{ route('tenant.roles.index') }}" class="btn btn-light border px-4 py-2 fw-semibold">Cancel</a>
                    @if($role->name !== 'Company Admin')
                        <button type="submit" class="btn btn-primary px-5 py-2 fw-semibold shadow-sm">
                            <i class="bi bi-check-circle me-1"></i> Save Permissions Matrix
                        </button>
                    @else
                        <button type="button" class="btn btn-secondary px-5 py-2 fw-semibold" disabled>
                            <i class="bi bi-lock-fill me-1"></i> Superuser Inherent
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        function updateCounter() {
            const count = $('.permission-checkbox:checked').length;
            $('#activePermissionCounter').html('<i class="bi bi-check-circle-fill me-1"></i> ' + count + ' Permissions Granted');
        }

        // Highlight box when checked
        $(document).on('change', '.permission-checkbox', function() {
            const $box = $(this).closest('.permission-box');
            if ($(this).is(':checked')) {
                $box.addClass('border-primary bg-primary bg-opacity-10');
            } else {
                $box.removeClass('border-primary bg-primary bg-opacity-10');
            }
            updateCounter();
        });

        // Global Select All
        $('#btnSelectAllGlobal').on('click', function() {
            $('.permission-checkbox:not(:disabled)').prop('checked', true).trigger('change');
        });

        // Global Deselect All
        $('#btnDeselectAllGlobal').on('click', function() {
            $('.permission-checkbox:not(:disabled)').prop('checked', false).trigger('change');
        });

        // Select Module All
        $('.btn-select-module').on('click', function() {
            const module = $(this).data('module');
            $('.permission-checkbox[data-module="' + module + '"]:not(:disabled)').prop('checked', true).trigger('change');
        });

        // Deselect Module All
        $('.btn-deselect-module').on('click', function() {
            const module = $(this).data('module');
            $('.permission-checkbox[data-module="' + module + '"]:not(:disabled)').prop('checked', false).trigger('change');
        });
    });
</script>
@endpush
