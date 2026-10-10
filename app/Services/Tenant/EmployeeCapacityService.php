<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Employee;
use App\Services\TenantService;
use InvalidArgumentException;
use LogicException;

class EmployeeCapacityService
{
    private const CAPACITY_STATUSES = ['active', 'on_leave'];

    public function __construct(
        private readonly TenantService $tenantService,
        private readonly LicensedUserUsage $usage,
    ) {}

    /**
     * Ensure a newly created employee may consume an allocated user place.
     *
     * Call this method inside the tenant write transaction after acquiring the
     * shared CompanySetting row lock so concurrent requests cannot exceed the limit.
     */
    public function assertCanCreate(string $employmentStatus): void
    {
        if (! $this->consumesCapacity($employmentStatus)) {
            return;
        }

        $this->assertCapacityAvailable();
    }

    /**
     * Ensure a former employee may be returned to a capacity-consuming status.
     */
    public function assertCanUpdate(Employee $employee, string $newEmploymentStatus): void
    {
        if ($this->consumesCapacity((string) $employee->employment_status)
            || ! $this->consumesCapacity($newEmploymentStatus)) {
            return;
        }

        $this->assertCapacityAvailable();
    }

    private function assertCapacityAvailable(): void
    {
        $tenant = $this->tenantService->getTenant();
        if (! $tenant) {
            throw new LogicException('Employee capacity cannot be verified without an active tenant.');
        }

        $tenant->load('subscription.plan');
        $subscription = $tenant->subscription;
        if (! $subscription) {
            throw new LogicException('Employee capacity cannot be verified without a subscription.');
        }

        // Existing subscriptions retain their previous limit until the platform
        // administrator explicitly assigns a priced user allocation.
        $maximumEmployees = $subscription->allocated_users ?? (int) $subscription->plan?->max_employees;
        if ($maximumEmployees === -1) {
            return;
        }

        $licensedEmployees = $this->usage->current();

        if ($licensedEmployees >= $maximumEmployees) {
            throw new InvalidArgumentException(
                "All {$maximumEmployees} allocated user places are in use. "
                .'Archive a former employee or ask the platform administrator to increase the allocation.'
            );
        }
    }

    private function consumesCapacity(string $employmentStatus): bool
    {
        return in_array($employmentStatus, self::CAPACITY_STATUSES, true);
    }
}
