<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Landlord\Tenant;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\User;
use App\Services\TenantService;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class LicensedUserUsage
{
    private const STATUSES = ['active', 'on_leave'];

    public function __construct(private readonly TenantService $tenantService) {}

    public function current(): int
    {
        $employees = Employee::query()->whereIn('employment_status', self::STATUSES);

        return (clone $employees)->count() + User::where('is_active', true)
            ->where(fn ($query) => $query->whereNull('employee_id')->orWhereNotIn('employee_id', $employees->select('id')))->count();
    }

    /** Lock the same tenant row used by employee/account writes before changing central capacity. */
    public function withLockedTenant(Tenant $tenant, Closure $callback): mixed
    {
        $previous = $this->tenantService->getTenant();
        $switched = $previous?->id !== $tenant->id;
        if ($switched) {
            $this->tenantService->switchToTenant($tenant);
        }
        try {
            return DB::connection('tenant')->transaction(function () use ($callback): mixed {
                CompanySetting::whereKey(1)->lockForUpdate()->firstOrFail();

                return $callback();
            });
        } finally {
            if ($switched) {
                $previous ? $this->tenantService->switchToTenant($previous) : $this->tenantService->switchToLandlord();
            }
        }
    }

    public function forTenant(Tenant $tenant): int
    {
        if ($tenant->status === 'pending') {
            return 0;
        }

        try {
            $this->tenantService->switchToTenant($tenant);

            return $this->current();
        } catch (Throwable $exception) {
            throw new RuntimeException('The workspace employee count could not be read. Check the tenant database before changing its allocation.', previous: $exception);
        } finally {
            $this->tenantService->switchToLandlord();
        }
    }
}
