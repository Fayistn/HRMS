@extends('tenant.layouts.app')

@section('title', 'Asset Details - ' . $asset->asset_code)

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div class="d-flex align-items-center gap-3">
        <a href="{{ route('tenant.assets.index') }}" class="btn btn-light border" title="Back to Inventory">
            <i class="bi bi-arrow-left"></i>
        </a>
        <div>
            <div class="d-flex align-items-center gap-2">
                <h3 class="fw-bold mb-0">{{ $asset->name }}</h3>
                <span class="badge {{ $asset->status_badge_class }}">{{ $asset->status_label }}</span>
            </div>
            <p class="text-secondary mb-0 font-monospace">{{ $asset->asset_code }} • {{ $asset->category_label }}</p>
        </div>
    </div>

    <div class="d-flex gap-2">
        @if(auth()->user()->hasPermission('manage_assets'))
            @if($asset->status === 'available')
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#assignModal">
                    <i class="bi bi-person-plus me-1"></i> Assign to Staff
                </button>
            @elseif($asset->status === 'assigned')
                <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#returnModal">
                    <i class="bi bi-arrow-return-left me-1"></i> Return Asset
                </button>
            @endif
        @endif

        @if(auth()->user()->hasPermission('edit_assets'))
            <button type="button" class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#editAssetModal">
                <i class="bi bi-pencil me-1"></i> Edit Specs
            </button>
        @endif
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Left Column: Specs -->
    <div class="col-12 col-lg-7">
        <div class="card-custom h-100 p-4 shadow-sm border">
            <h5 class="fw-bold text-dark border-bottom pb-3 mb-3">
                <i class="bi {{ $asset->category_icon }} text-primary me-2"></i> Technical Specifications
            </h5>
            <div class="row g-3">
                <div class="col-6">
                    <small class="text-muted d-block">Brand / Manufacturer:</small>
                    <strong class="text-dark">{{ $asset->brand ?? '—' }}</strong>
                </div>
                <div class="col-6">
                    <small class="text-muted d-block">Model / Configuration:</small>
                    <strong class="text-dark">{{ $asset->model ?? '—' }}</strong>
                </div>
                <div class="col-6">
                    <small class="text-muted d-block">Serial Number (S/N):</small>
                    <strong class="text-dark font-monospace">{{ $asset->serial_number ?? '—' }}</strong>
                </div>
                <div class="col-6">
                    <small class="text-muted d-block">Purchase Cost:</small>
                    <strong class="text-dark">{{ $asset->purchase_cost ? number_format((float) $asset->purchase_cost, 2) : '—' }}</strong>
                </div>
                <div class="col-6">
                    <small class="text-muted d-block">Purchase Date:</small>
                    <strong class="text-dark">{{ $asset->purchase_date ? $asset->purchase_date->format('d M Y') : '—' }}</strong>
                </div>
                <div class="col-6">
                    <small class="text-muted d-block">Warranty Expiry:</small>
                    <strong class="text-dark">{{ $asset->warranty_expiry ? $asset->warranty_expiry->format('d M Y') : '—' }}</strong>
                </div>
                @if($asset->notes)
                <div class="col-12 mt-3 pt-3 border-top">
                    <small class="text-muted d-block">Notes & Remarks:</small>
                    <p class="text-secondary small mb-0">{{ $asset->notes }}</p>
                </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Right Column: Current Custody Card -->
    <div class="col-12 col-lg-5">
        <div class="card-custom h-100 p-4 shadow-sm border">
            <h5 class="fw-bold text-dark border-bottom pb-3 mb-3">
                <i class="bi bi-person-badge text-primary me-2"></i> Current Custody
            </h5>

            @if($asset->employee)
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="avatar-placeholder" style="width: 50px; height: 50px; font-size: 1.25rem;">
                        {{ strtoupper(substr($asset->employee->first_name, 0, 1)) }}
                    </div>
                    <div>
                        @if(auth()->user()->hasPermission('view_employees'))
                        <a href="{{ route('tenant.employees.show', $asset->employee) }}" class="fw-bold text-dark text-decoration-none fs-5 d-block">
                            {{ $asset->employee->full_name }}
                        </a>
                        @else
                        <span class="fw-bold text-dark fs-5 d-block">{{ $asset->employee->full_name }}</span>
                        @endif
                        <span class="text-muted font-monospace small">{{ $asset->employee->employee_code }} • {{ $asset->employee->department?->name ?? '—' }}</span>
                    </div>
                </div>

                <div class="alert alert-light border small mb-0">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Handover Date:</span>
                        <strong class="text-dark">{{ $asset->assigned_date?->format('d M Y') }}</strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Branch Location:</span>
                        <strong class="text-dark">{{ $asset->employee->branch?->name ?? 'Headquarters' }}</strong>
                    </div>
                </div>
            @else
                <div class="text-center py-4 text-secondary">
                    <i class="bi bi-box-seam fs-1 text-muted d-block mb-2"></i>
                    <p class="mb-0">This asset is currently in the corporate storage stock and not allocated to any employee.</p>
                </div>
            @endif
        </div>
    </div>
</div>

<!-- Assignment & Custody History Timeline Table -->
<div class="card-custom p-0 overflow-hidden shadow-sm">
    <div class="card-header bg-white border-bottom p-3">
        <h5 class="fw-bold mb-0"><i class="bi bi-clock-history me-1 text-primary"></i> Assignment & Custody History</h5>
    </div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Assigned To</th>
                    <th>Handover Date</th>
                    <th>Returned Date</th>
                    <th>Handover Condition</th>
                    <th>Return Condition</th>
                    <th>Assigned By</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                @forelse($asset->assignments as $assignment)
                <tr>
                    <td>
                        @if(auth()->user()->hasPermission('view_employees'))
                        <a href="{{ route('tenant.employees.show', $assignment->employee) }}" class="fw-semibold text-dark text-decoration-none">
                            {{ $assignment->employee->full_name }}
                        </a>
                        @else
                        <span class="fw-semibold text-dark">{{ $assignment->employee->full_name }}</span>
                        @endif
                        <small class="text-muted d-block font-monospace">{{ $assignment->employee->employee_code }}</small>
                    </td>
                    <td class="fw-semibold text-dark">{{ $assignment->assigned_date->format('d M Y') }}</td>
                    <td>
                        @if($assignment->returned_date)
                            <span class="text-success fw-semibold">{{ $assignment->returned_date->format('d M Y') }}</span>
                        @else
                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">Currently Active</span>
                        @endif
                    </td>
                    <td><span class="badge bg-light text-dark border">{{ $assignment->condition_on_assignment }}</span></td>
                    <td>
                        @if($assignment->condition_on_return)
                            <span class="badge bg-light text-dark border">{{ $assignment->condition_on_return }}</span>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                    <td>
                        <small class="text-dark fw-semibold d-block">{{ $assignment->assigner?->full_name ?? 'Admin' }}</small>
                    </td>
                    <td>
                        <small class="text-muted">{{ $assignment->notes ?? '—' }}</small>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center py-4 text-secondary">
                        No historical assignments recorded yet for this asset.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Edit Specs -->
@if(auth()->user()->hasPermission('edit_assets'))
<div class="modal fade" id="editAssetModal" tabindex="-1" aria-labelledby="editAssetModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="{{ route('tenant.assets.update', $asset) }}" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="editAssetModalLabel">Edit Asset Specifications</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-8">
                        <label class="form-label fw-semibold">Asset Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" value="{{ $asset->name }}" required>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold">Category <span class="text-danger">*</span></label>
                        <select name="category" class="form-select" required>
                            <option value="laptop" {{ $asset->category === 'laptop' ? 'selected' : '' }}>Laptop</option>
                            <option value="desktop" {{ $asset->category === 'desktop' ? 'selected' : '' }}>Desktop PC</option>
                            <option value="mobile" {{ $asset->category === 'mobile' ? 'selected' : '' }}>Mobile Phone</option>
                            <option value="tablet" {{ $asset->category === 'tablet' ? 'selected' : '' }}>Tablet</option>
                            <option value="vehicle" {{ $asset->category === 'vehicle' ? 'selected' : '' }}>Vehicle</option>
                            <option value="furniture" {{ $asset->category === 'furniture' ? 'selected' : '' }}>Furniture</option>
                            <option value="equipment" {{ $asset->category === 'equipment' ? 'selected' : '' }}>Equipment</option>
                            <option value="access_card" {{ $asset->category === 'access_card' ? 'selected' : '' }}>Access Card / Key</option>
                            <option value="other" {{ $asset->category === 'other' ? 'selected' : '' }}>Other</option>
                        </select>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-semibold">Brand</label>
                        <input type="text" name="brand" class="form-control" value="{{ $asset->brand }}">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-semibold">Model / Specs</label>
                        <input type="text" name="model" class="form-control" value="{{ $asset->model }}">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold">Serial Number</label>
                        <input type="text" name="serial_number" class="form-control font-monospace" value="{{ $asset->serial_number }}">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold">Purchase Date</label>
                        <input type="date" name="purchase_date" class="form-control" value="{{ $asset->purchase_date?->toDateString() }}">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold">Purchase Cost</label>
                        <input type="number" step="0.01" name="purchase_cost" class="form-control" value="{{ $asset->purchase_cost }}">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-semibold">Warranty Expiry Date</label>
                        <input type="date" name="warranty_expiry" class="form-control" value="{{ $asset->warranty_expiry?->toDateString() }}">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-semibold">Status</label>
                        <select name="status" class="form-select" required>
                            <option value="available" {{ $asset->status === 'available' ? 'selected' : '' }}>Available in Stock</option>
                            <option value="assigned" {{ $asset->status === 'assigned' ? 'selected' : '' }}>Assigned</option>
                            <option value="under_maintenance" {{ $asset->status === 'under_maintenance' ? 'selected' : '' }}>Under Maintenance</option>
                            <option value="retired" {{ $asset->status === 'retired' ? 'selected' : '' }}>Retired</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Notes</label>
                    <textarea name="notes" class="form-control" rows="2">{{ $asset->notes }}</textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Asset</button>
            </div>
        </form>
    </div>
</div>

@endif

<!-- Modal: Assign Asset -->
@if(auth()->user()->hasPermission('manage_assets'))
<div class="modal fade" id="assignModal" tabindex="-1" aria-labelledby="assignModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('tenant.assets.assign', $asset) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="assignModalLabel"><i class="bi bi-person-plus text-primary me-1"></i> Handover Asset to Staff</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Select Employee <span class="text-danger">*</span></label>
                    <select name="employee_id" class="form-select" required>
                        <option value="">-- Choose Employee --</option>
                        @foreach($activeEmployees as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->full_name }} ({{ $emp->employee_code }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Handover Date <span class="text-danger">*</span></label>
                        <input type="date" name="assigned_date" class="form-control" value="{{ now()->toDateString() }}" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Condition</label>
                        <select name="condition_on_assignment" class="form-select">
                            <option value="Brand New">Brand New</option>
                            <option value="Good" selected>Good Condition</option>
                            <option value="Fair">Fair / Minor Wear</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Handover Remarks</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="Included accessories (charger, bag)..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Confirm Handover</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Return Asset -->
<div class="modal fade" id="returnModal" tabindex="-1" aria-labelledby="returnModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('tenant.assets.return', $asset) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="returnModalLabel"><i class="bi bi-arrow-return-left text-warning me-1"></i> Return Asset to Stock</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Return Date <span class="text-danger">*</span></label>
                        <input type="date" name="returned_date" class="form-control" value="{{ now()->toDateString() }}" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Return Condition <span class="text-danger">*</span></label>
                        <select name="condition_on_return" class="form-select" required>
                            <option value="Good" selected>Good Condition</option>
                            <option value="Fair">Fair / Minor Wear</option>
                            <option value="Needs Repair">Needs Repair / Maintenance</option>
                            <option value="Damaged">Damaged / Non-Functional</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Return Notes</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="Inspection remarks..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning">Confirm Return</button>
            </div>
        </form>
    </div>
</div>

@endif

@endsection
