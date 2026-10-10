@extends('tenant.layouts.app')

@section('title', 'Company Assets')

@section('content')
@php
    $canCreateAssets = auth()->user()->hasPermission('create_assets');
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold mb-1">Company Asset Inventory</h3>
        <p class="text-secondary mb-0">Track hardware, laptops, vehicles, and equipment allocation across staff.</p>
    </div>
    @if($canCreateAssets)
    <div>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createAssetModal">
            <i class="bi bi-plus-lg me-1"></i> Register New Asset
        </button>
    </div>
    @endif
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card-custom h-100 p-3 shadow-sm border">
            <span class="text-secondary small fw-semibold text-uppercase tracking-wide">Total Inventory</span>
            <h3 class="fw-bold text-dark mb-0 mt-2">{{ $totalAssets }}</h3>
            <span class="text-muted small">Registered hardware items</span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card-custom h-100 p-3 shadow-sm border bg-primary bg-opacity-10 border-primary border-opacity-25">
            <span class="text-primary small fw-semibold text-uppercase tracking-wide">Assigned to Staff</span>
            <h3 class="fw-bold text-primary mb-0 mt-2">{{ $assignedCount }}</h3>
            <span class="text-primary small opacity-75">Currently in active use</span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card-custom h-100 p-3 shadow-sm border bg-success bg-opacity-10 border-success border-opacity-25">
            <span class="text-success small fw-semibold text-uppercase tracking-wide">Available in Stock</span>
            <h3 class="fw-bold text-success mb-0 mt-2">{{ $availableCount }}</h3>
            <span class="text-success small opacity-75">Ready for deployment</span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card-custom h-100 p-3 shadow-sm border bg-warning bg-opacity-10 border-warning border-opacity-25">
            <span class="text-warning small fw-semibold text-uppercase tracking-wide">Under Maintenance</span>
            <h3 class="fw-bold text-warning mb-0 mt-2">{{ $maintenanceCount }}</h3>
            <span class="text-warning small opacity-75">Repairing or servicing</span>
        </div>
    </div>
</div>

<!-- Filter Bar -->
<div class="card-custom p-3 mb-4 shadow-sm">
    <form method="GET" action="{{ route('tenant.assets.index') }}" class="row g-2 align-items-center">
        <div class="col-12 col-md-4">
            <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search name, code, brand, serial...">
        </div>
        <div class="col-12 col-md-3">
            <select name="category" class="form-select">
                <option value="">All Categories</option>
                <option value="laptop" {{ request('category') == 'laptop' ? 'selected' : '' }}>Laptop</option>
                <option value="desktop" {{ request('category') == 'desktop' ? 'selected' : '' }}>Desktop PC</option>
                <option value="mobile" {{ request('category') == 'mobile' ? 'selected' : '' }}>Mobile Phone</option>
                <option value="tablet" {{ request('category') == 'tablet' ? 'selected' : '' }}>Tablet</option>
                <option value="vehicle" {{ request('category') == 'vehicle' ? 'selected' : '' }}>Vehicle</option>
                <option value="furniture" {{ request('category') == 'furniture' ? 'selected' : '' }}>Furniture</option>
                <option value="equipment" {{ request('category') == 'equipment' ? 'selected' : '' }}>Equipment</option>
                <option value="access_card" {{ request('category') == 'access_card' ? 'selected' : '' }}>Security Card / Key</option>
                <option value="other" {{ request('category') == 'other' ? 'selected' : '' }}>Other</option>
            </select>
        </div>
        <div class="col-12 col-md-3">
            <select name="status" class="form-select">
                <option value="">All Statuses</option>
                <option value="available" {{ request('status') == 'available' ? 'selected' : '' }}>Available in Stock</option>
                <option value="assigned" {{ request('status') == 'assigned' ? 'selected' : '' }}>Assigned</option>
                <option value="under_maintenance" {{ request('status') == 'under_maintenance' ? 'selected' : '' }}>Under Maintenance</option>
                <option value="retired" {{ request('status') == 'retired' ? 'selected' : '' }}>Retired</option>
            </select>
        </div>
        <div class="col-12 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary w-100">Filter</button>
            @if(request()->anyFilled(['search', 'category', 'status']))
                <a href="{{ route('tenant.assets.index') }}" class="btn btn-light border" title="Reset Filters"><i class="bi bi-x-lg"></i></a>
            @endif
        </div>
    </form>
</div>

<!-- Assets Table -->
<div class="card-custom p-0 overflow-hidden shadow-sm">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Asset Details</th>
                    <th>Category</th>
                    <th>Serial / Model</th>
                    <th>Status</th>
                    <th>Current Holder</th>
                    <th>Cost</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($assets as $asset)
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="avatar-placeholder avatar-sm text-primary">
                                <i class="bi {{ $asset->category_icon }} fs-5"></i>
                            </div>
                            <div>
                                <a href="{{ route('tenant.assets.show', $asset) }}" class="fw-bold text-dark text-decoration-none">
                                    {{ $asset->name }}
                                </a>
                                <small class="text-muted d-block font-monospace">{{ $asset->asset_code }}</small>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span class="badge bg-light text-dark border">
                            <i class="bi {{ $asset->category_icon }} me-1"></i> {{ $asset->category_label }}
                        </span>
                    </td>
                    <td>
                        <div class="small">
                            <span class="fw-semibold text-dark">{{ $asset->brand }} {{ $asset->model }}</span>
                            @if($asset->serial_number)
                                <small class="text-muted d-block font-monospace">SN: {{ $asset->serial_number }}</small>
                            @endif
                        </div>
                    </td>
                    <td>
                        <span class="badge {{ $asset->status_badge_class }}">
                            {{ $asset->status_label }}
                        </span>
                    </td>
                    <td>
                        @if($asset->employee)
                            <div class="d-flex align-items-center gap-2">
                                <div class="avatar-placeholder avatar-sm" style="width: 28px; height: 28px; font-size: 0.75rem;">
                                    {{ strtoupper(substr($asset->employee->first_name, 0, 1)) }}
                                </div>
                                <div>
                                    @if(auth()->user()->hasPermission('view_employees'))
                                    <a href="{{ route('tenant.employees.show', $asset->employee) }}" class="text-dark fw-semibold text-decoration-none small">
                                        {{ $asset->employee->full_name }}
                                    </a>
                                    @else
                                    <span class="text-dark fw-semibold small">{{ $asset->employee->full_name }}</span>
                                    @endif
                                    <small class="text-muted d-block" style="font-size: 0.7rem;">Since {{ $asset->assigned_date?->format('d M Y') }}</small>
                                </div>
                            </div>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                    <td>
                        @if($asset->purchase_cost)
                            <span class="fw-semibold text-dark">{{ number_format((float) $asset->purchase_cost, 2) }}</span>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="btn-group">
                            <a href="{{ route('tenant.assets.show', $asset) }}" class="btn btn-sm btn-light border" title="View Details & History">
                                <i class="bi bi-eye text-primary"></i>
                            </a>
                            @if(auth()->user()->hasPermission('manage_assets'))
                                @if($asset->status === 'available')
                                <button type="button" class="btn btn-sm btn-light border text-success assign-btn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#assignModal"
                                    data-asset-id="{{ $asset->id }}"
                                    data-asset-name="{{ $asset->name }} ({{ $asset->asset_code }})"
                                    title="Assign to Employee">
                                    <i class="bi bi-person-plus"></i> Assign
                                </button>
                                @elseif($asset->status === 'assigned')
                                <button type="button" class="btn btn-sm btn-light border text-warning return-btn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#returnModal"
                                    data-asset-id="{{ $asset->id }}"
                                    data-asset-name="{{ $asset->name }} ({{ $asset->asset_code }})"
                                    data-employee-name="{{ $asset->employee?->full_name }}"
                                    title="Return to Inventory">
                                    <i class="bi bi-arrow-return-left"></i> Return
                                </button>
                                @endif
                            @endif

                            @if(auth()->user()->hasPermission('delete_assets') && $asset->status !== 'assigned')
                            <form method="POST" action="{{ route('tenant.assets.destroy', $asset) }}" class="d-inline">
                                @csrf
                                @method('DELETE')
                                <button type="button" class="btn btn-sm btn-light border text-danger confirm-action"
                                    data-confirm-title="Delete Asset?"
                                    data-confirm-text="Are you sure you want to remove {{ $asset->asset_code }} from inventory?"
                                    data-confirm-icon="warning"
                                    data-confirm-btn="Yes, Delete"
                                    data-confirm-color="#ef4444"
                                    title="Delete Asset">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center py-5 text-secondary">
                        <i class="bi bi-laptop fs-1 text-muted d-block mb-3"></i>
                        @if(request()->anyFilled(['search', 'category', 'status']))
                            No assets match your filters.
                        @elseif($canCreateAssets)
                            No assets found. Click <strong>"Register New Asset"</strong> to add company hardware.
                        @else
                            No company assets have been registered yet.
                        @endif
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($assets->hasPages())
    <div class="p-3 d-flex justify-content-center border-top">
        {{ $assets->links() }}
    </div>
    @endif
</div>

<!-- Modal: Create Asset -->
@if($canCreateAssets)
<div class="modal fade" id="createAssetModal" tabindex="-1" aria-labelledby="createAssetModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="{{ route('tenant.assets.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="createAssetModalLabel"><i class="bi bi-box-seam me-1 text-primary"></i> Register New Company Asset</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-8">
                        <label class="form-label fw-semibold">Asset Name / Title <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. MacBook Pro 16 M3, Dell Latitude 5420" required>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold">Asset Code</label>
                        <input type="text" name="asset_code" class="form-control font-monospace" placeholder="{{ $nextAssetCode }}" value="{{ $nextAssetCode }}">
                        <small class="text-muted">Auto-generated code</small>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold">Category <span class="text-danger">*</span></label>
                        <select name="category" class="form-select" required>
                            <option value="laptop">Laptop</option>
                            <option value="desktop">Desktop PC</option>
                            <option value="mobile">Mobile Phone</option>
                            <option value="tablet">Tablet</option>
                            <option value="vehicle">Company Vehicle</option>
                            <option value="furniture">Office Furniture</option>
                            <option value="equipment">Office Equipment</option>
                            <option value="access_card">Security / Access Card</option>
                            <option value="other">Other Asset</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold">Brand / Manufacturer</label>
                        <input type="text" name="brand" class="form-control" placeholder="e.g. Apple, Dell, Lenovo, Toyota">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold">Model / Specs</label>
                        <input type="text" name="model" class="form-control" placeholder="e.g. 16GB RAM, 512GB SSD">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold">Serial Number (S/N)</label>
                        <input type="text" name="serial_number" class="form-control font-monospace" placeholder="e.g. C02G1234MD6R">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold">Purchase Date</label>
                        <input type="date" name="purchase_date" class="form-control">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold">Purchase Cost</label>
                        <input type="number" step="0.01" name="purchase_cost" class="form-control" placeholder="0.00">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-semibold">Warranty Expiry Date</label>
                        <input type="date" name="warranty_expiry" class="form-control">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label fw-semibold">Initial Status</label>
                        <select name="status" class="form-select">
                            <option value="available">Available in Stock</option>
                            <option value="under_maintenance">Under Maintenance</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Notes / Additional Specs</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="Any additional warranty terms or accessory details..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save & Register Asset</button>
            </div>
        </form>
    </div>
</div>
@endif

<!-- Modal: Assign Asset -->
@if(auth()->user()->hasPermission('manage_assets'))
<div class="modal fade" id="assignModal" tabindex="-1" aria-labelledby="assignModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" id="assignForm" action="" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="assignModalLabel"><i class="bi bi-person-plus text-primary me-1"></i> Handover Asset to Staff</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-secondary small mb-3">Allocating: <strong id="assignAssetName" class="text-dark">—</strong></p>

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
                    <textarea name="notes" class="form-control" rows="2" placeholder="Included accessories (charger, bag, mouse)..."></textarea>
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
        <form method="POST" id="returnForm" action="" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="returnModalLabel"><i class="bi bi-arrow-return-left text-warning me-1"></i> Return Asset to Inventory</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-secondary small mb-3">Returning: <strong id="returnAssetName" class="text-dark">—</strong> currently held by <strong id="returnEmpName" class="text-dark">—</strong></p>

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
                    <label class="form-label fw-semibold">Return Notes / Inspection</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="Inspection remarks, charger returned, password removed..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning">Confirm Asset Return</button>
            </div>
        </form>
    </div>
</div>

@endif

@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        // Populate Assign Modal
        $('.assign-btn').on('click', function() {
            const assetId = $(this).data('asset-id');
            const assetName = $(this).data('asset-name');
            $('#assignAssetName').text(assetName);
            $('#assignForm').attr('action', `/assets/${assetId}/assign`);
        });

        // Populate Return Modal
        $('.return-btn').on('click', function() {
            const assetId = $(this).data('asset-id');
            const assetName = $(this).data('asset-name');
            const empName = $(this).data('employee-name');
            $('#returnAssetName').text(assetName);
            $('#returnEmpName').text(empName);
            $('#returnForm').attr('action', `/assets/${assetId}/return`);
        });
    });
</script>
@endpush
