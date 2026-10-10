<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\AssignAssetRequest;
use App\Http\Requests\Tenant\ReturnAssetRequest;
use App\Http\Requests\Tenant\StoreAssetRequest;
use App\Http\Requests\Tenant\UpdateAssetRequest;
use App\Models\Tenant\Asset;
use App\Models\Tenant\Employee;
use App\Services\Tenant\AssetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AssetController extends Controller
{
    public function __construct(
        protected AssetService $assetService
    ) {}

    /**
     * Display company assets inventory hub.
     */
    public function index(Request $request): View
    {
        $canViewInventory = $request->user()->hasPermission('view_assets');
        $query = $canViewInventory
            ? Asset::with(['employee.department'])
            : $this->assetService->assetsAssignedTo($request->user());

        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = '%'.$request->input('search').'%';
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', $search)
                    ->orWhere('asset_code', 'like', $search)
                    ->orWhere('serial_number', 'like', $search)
                    ->orWhere('brand', 'like', $search);
            });
        }

        $assets = $query->orderBy('id', 'desc')->paginate(15)->withQueryString();

        if (! $canViewInventory) {
            return view('tenant.assets.employee-index', ['assets' => $assets]);
        }

        // Stats Counters
        $totalAssets = Asset::count();
        $assignedCount = Asset::where('status', 'assigned')->count();
        $availableCount = Asset::where('status', 'available')->count();
        $maintenanceCount = Asset::where('status', 'under_maintenance')->count();

        $activeEmployees = auth()->user()->hasPermission('manage_assets')
            ? Employee::where('employment_status', 'active')
                ->orderBy('first_name', 'asc')
                ->get()
            : collect();

        return view('tenant.assets.index', [
            'assets' => $assets,
            'totalAssets' => $totalAssets,
            'assignedCount' => $assignedCount,
            'availableCount' => $availableCount,
            'maintenanceCount' => $maintenanceCount,
            'activeEmployees' => $activeEmployees,
            'nextAssetCode' => auth()->user()->hasPermission('create_assets')
                ? $this->assetService->generateAssetCode() : null,
        ]);
    }

    /**
     * Store a newly created asset in inventory.
     */
    public function store(StoreAssetRequest $request): RedirectResponse
    {
        try {
            $asset = $this->assetService->createAsset($request->validated());

            return back()->with('success', "Asset {$asset->name} ({$asset->asset_code}) registered successfully.");
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Display the specified asset and its assignment history timeline.
     */
    public function show(Asset $asset): View
    {
        if (! auth()->user()->hasPermission('view_assets')) {
            $ownAsset = $this->assetService->assetsAssignedTo(auth()->user())
                ->whereKey($asset->id)->first();
            abort_unless($ownAsset, 403, 'You can only view assets currently assigned to you.');

            return view('tenant.assets.employee-show', ['asset' => $ownAsset]);
        }

        $asset->load([
            'employee.department',
            'employee.branch',
            'assignments.employee.department',
            'assignments.assigner',
            'assignments.returnReceiver',
        ]);

        $activeEmployees = auth()->user()->hasPermission('manage_assets')
            ? Employee::where('employment_status', 'active')
                ->orderBy('first_name', 'asc')
                ->get()
            : collect();

        return view('tenant.assets.show', [
            'asset' => $asset,
            'activeEmployees' => $activeEmployees,
        ]);
    }

    /**
     * Update asset specifications.
     */
    public function update(UpdateAssetRequest $request, Asset $asset): RedirectResponse
    {
        try {
            $this->assetService->updateAsset($asset, $request->validated());

            return back()->with('success', "Asset {$asset->asset_code} updated successfully.");
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Assign asset to an employee.
     */
    public function assign(AssignAssetRequest $request, Asset $asset): RedirectResponse
    {
        $employee = Employee::findOrFail($request->input('employee_id'));
        $assignedBy = auth()->user()->employee;

        try {
            $this->assetService->assignAsset(
                $asset,
                $employee,
                $request->input('assigned_date'),
                $request->input('condition_on_assignment'),
                $request->input('notes'),
                $assignedBy
            );

            return back()->with('success', "Asset {$asset->asset_code} assigned to {$employee->full_name}.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Return assigned asset back to inventory.
     */
    public function returnAsset(ReturnAssetRequest $request, Asset $asset): RedirectResponse
    {
        $returnedBy = auth()->user()->employee;

        try {
            $this->assetService->returnAsset(
                $asset,
                $request->input('returned_date'),
                $request->input('condition_on_return'),
                $request->input('notes'),
                $returnedBy
            );

            return back()->with('success', "Asset {$asset->asset_code} successfully returned to inventory.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Soft delete an asset from inventory.
     */
    public function destroy(Asset $asset): RedirectResponse
    {
        try {
            $code = $asset->asset_code;
            $this->assetService->deleteAsset($asset);

            return redirect()->route('tenant.assets.index')
                ->with('success', "Asset {$code} was removed from active inventory.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
