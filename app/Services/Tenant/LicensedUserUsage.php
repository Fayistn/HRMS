<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Landlord\Tenant;
use App\Models\Tenant\Employee;
use App\Services\TenantService;
use RuntimeException;
use Throwable;

class LicensedUserUsage
{
    private const STATUSES = ['active', 'on_leave'];

    public function __construct(private readonly TenantService $tenantService) {}

    public function current(): int
    {
        return Employee::query()->whereIn('employment_status', self::STATUSES)->count();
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
