<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Asset;
use App\Models\Tenant\AssetAssignment;
use App\Models\Tenant\Employee;
use App\Models\Tenant\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AssetService
{
    public function __construct(
        protected AuditService $auditService
    ) {}

    /**
     * Self-service assets expose only equipment currently held by this employee.
     * A portal account without an employee profile must never match unassigned stock.
     */
    public function assetsAssignedTo(User $user): Builder
    {
        $employeeId = $user->employee?->id;
        $query = Asset::query()->select([
            'id', 'name', 'asset_code', 'category', 'brand', 'model',
            'serial_number', 'status', 'assigned_date',
        ])->where('status', 'assigned');

        if ($employeeId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('employee_id', $employeeId);
    }

    /**
     * Generate the next sequential Asset Code (e.g. AST-0001).
     */
    public function generateAssetCode(): string
    {
        $lastAsset = Asset::withTrashed()->orderBy('id', 'desc')->first();
        $nextNum = $lastAsset ? ($lastAsset->id + 1) : 1;

        return sprintf('AST-%04d', $nextNum);
    }

    /**
     * Register a new company asset in the inventory.
     *
     * @param  array<string, mixed>  $data
     */
    public function createAsset(array $data): Asset
    {
        return DB::transaction(function () use ($data) {
            if (empty($data['asset_code'])) {
                $data['asset_code'] = $this->generateAssetCode();
            }

            $asset = Asset::create([
                'name' => $data['name'],
                'asset_code' => $data['asset_code'],
                'category' => $data['category'] ?? 'laptop',
                'brand' => $data['brand'] ?? null,
                'model' => $data['model'] ?? null,
                'serial_number' => $data['serial_number'] ?? null,
                'purchase_date' => $data['purchase_date'] ?? null,
                'purchase_cost' => ! empty($data['purchase_cost']) ? (float) $data['purchase_cost'] : null,
                'warranty_expiry' => $data['warranty_expiry'] ?? null,
                'status' => $data['status'] ?? 'available',
                'notes' => $data['notes'] ?? null,
            ]);

            $this->auditService->log('asset.created', null, $asset->toArray());

            return $asset;
        });
    }

    /**
     * Update asset specification details.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateAsset(Asset $asset, array $data): Asset
    {
        return DB::transaction(function () use ($asset, $data) {
            $oldValues = $asset->toArray();

            $asset->update([
                'name' => $data['name'] ?? $asset->name,
                'category' => $data['category'] ?? $asset->category,
                'brand' => $data['brand'] ?? $asset->brand,
                'model' => $data['model'] ?? $asset->model,
                'serial_number' => $data['serial_number'] ?? $asset->serial_number,
                'purchase_date' => $data['purchase_date'] ?? $asset->purchase_date,
                'purchase_cost' => isset($data['purchase_cost']) ? (float) $data['purchase_cost'] : $asset->purchase_cost,
                'warranty_expiry' => $data['warranty_expiry'] ?? $asset->warranty_expiry,
                'status' => $data['status'] ?? $asset->status,
                'notes' => $data['notes'] ?? $asset->notes,
            ]);

            $this->auditService->log('asset.updated', $oldValues, $asset->fresh()->toArray());

            return $asset->fresh();
        });
    }

    /**
     * Assign / Allocate an asset to an employee.
     */
    public function assignAsset(
        Asset $asset,
        Employee $employee,
        string $assignedDate,
        ?string $condition = 'Good',
        ?string $notes = null,
        ?Employee $assignedBy = null
    ): Asset {
        return DB::transaction(function () use ($asset, $employee, $assignedDate, $condition, $notes, $assignedBy) {
            if ($asset->status === 'assigned' && $asset->employee_id) {
                throw new InvalidArgumentException("Asset {$asset->asset_code} is already assigned to an employee. Return it first.");
            }

            $oldValues = $asset->toArray();

            // 1. Update Asset Status & Holder
            $asset->update([
                'status' => 'assigned',
                'employee_id' => $employee->id,
                'assigned_date' => $assignedDate,
            ]);

            // 2. Create Assignment Historical Log
            AssetAssignment::create([
                'asset_id' => $asset->id,
                'employee_id' => $employee->id,
                'assigned_date' => $assignedDate,
                'condition_on_assignment' => $condition ?? 'Good',
                'assigned_by' => $assignedBy?->id,
                'notes' => $notes,
            ]);

            $this->auditService->log('asset.assigned', $oldValues, [
                'asset_id' => $asset->id,
                'asset_code' => $asset->asset_code,
                'employee_id' => $employee->id,
                'employee_name' => $employee->full_name,
                'assigned_date' => $assignedDate,
            ]);

            return $asset->fresh(['employee', 'assignments']);
        });
    }

    /**
     * Return an assigned asset back to the available inventory.
     */
    public function returnAsset(
        Asset $asset,
        string $returnedDate,
        ?string $condition = 'Good',
        ?string $notes = null,
        ?Employee $returnedBy = null
    ): Asset {
        return DB::transaction(function () use ($asset, $returnedDate, $condition, $notes, $returnedBy) {
            $prevEmployee = $asset->employee;
            $oldValues = $asset->toArray();

            // 1. Close open assignment record
            $activeAssignment = AssetAssignment::where('asset_id', $asset->id)
                ->whereNull('returned_date')
                ->orderBy('id', 'desc')
                ->first();

            if ($activeAssignment) {
                $activeAssignment->update([
                    'returned_date' => $returnedDate,
                    'condition_on_return' => $condition ?? 'Good',
                    'returned_by' => $returnedBy?->id,
                    'notes' => $notes ? ($activeAssignment->notes."\nReturn Note: ".$notes) : $activeAssignment->notes,
                ]);
            }

            // 2. Reset Asset Status
            $newStatus = ($condition === 'Damaged' || $condition === 'Needs Repair') ? 'under_maintenance' : 'available';

            $asset->update([
                'status' => $newStatus,
                'employee_id' => null,
                'assigned_date' => null,
            ]);

            $this->auditService->log('asset.returned', $oldValues, [
                'asset_id' => $asset->id,
                'asset_code' => $asset->asset_code,
                'returned_from' => $prevEmployee?->full_name,
                'returned_date' => $returnedDate,
                'condition_on_return' => $condition,
            ]);

            return $asset->fresh(['employee', 'assignments']);
        });
    }

    /**
     * Soft delete an asset from inventory.
     */
    public function deleteAsset(Asset $asset): bool
    {
        return DB::transaction(function () use ($asset) {
            if ($asset->status === 'assigned') {
                throw new InvalidArgumentException("Cannot delete an asset that is currently assigned to {$asset->employee?->full_name}. Please return it first.");
            }

            $oldValues = $asset->toArray();
            $deleted = (bool) $asset->delete();

            $this->auditService->log('asset.deleted', $oldValues, null);

            return $deleted;
        });
    }
}
