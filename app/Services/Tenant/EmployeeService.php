<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Employee;
use App\Models\Tenant\EmployeeDocument;
use App\Models\Tenant\Payroll;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Services\TenantService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Throwable;

class EmployeeService
{
    public function __construct(
        private readonly PrivateDocumentStorage $documentStorage,
        private readonly EmployeeCapacityService $employeeCapacityService
    ) {}

    /**
     * Generate the next sequential employee code for the current tenant.
     * Checks both active and soft-deleted records to prevent code reuse.
     */
    public function generateNextEmployeeCode(string $prefix = 'EMP', int $padding = 4): string
    {
        $lastEmployee = Employee::withTrashed()
            ->where('employee_code', 'LIKE', "{$prefix}-%")
            ->orderBy('id', 'desc')
            ->first();

        if (! $lastEmployee) {
            return sprintf('%s-%0'.$padding.'d', $prefix, 1);
        }

        // Extract numeric part from employee_code e.g. EMP-0001 -> 1
        $codeParts = explode('-', $lastEmployee->employee_code);
        $lastNumber = isset($codeParts[1]) ? (int) $codeParts[1] : 0;
        $nextNumber = $lastNumber + 1;

        // Double check uniqueness loop just in case
        do {
            $candidateCode = sprintf('%s-%0'.$padding.'d', $prefix, $nextNumber);
            $exists = Employee::withTrashed()->where('employee_code', $candidateCode)->exists();
            if ($exists) {
                $nextNumber++;
            }
        } while ($exists);

        return $candidateCode;
    }

    /**
     * Create a new employee along with optional avatar, user account, and documents.
     *
     * @param  array<string, mixed>  $employeeData
     * @param  array<string, mixed>|null  $userData
     */
    public function createEmployee(
        array $employeeData,
        ?UploadedFile $avatar = null,
        ?array $userData = null
    ): Employee {
        return DB::transaction(function () use ($employeeData, $avatar, $userData) {
            resolve(PayrollPeriodGuard::class)->lock();
            $this->employeeCapacityService->assertCanCreate(
                (string) ($employeeData['employment_status'] ?? 'active')
            );

            // 1. Generate code if not provided
            if (empty($employeeData['employee_code'])) {
                $employeeData['employee_code'] = $this->generateNextEmployeeCode();
            }

            // 2. Handle avatar upload if present
            if ($avatar) {
                $tenantSlug = request()->attributes->get('tenant')?->slug ?? session('active_tenant_slug', 'default');
                $avatarPath = $avatar->store("tenants/{$tenantSlug}/avatars", 'public');
                $employeeData['avatar_path'] = $avatarPath;
            }
            unset($employeeData['avatar']);

            // 3. Create employee record
            /** @var Employee $employee */
            $employee = Employee::create($employeeData);

            // 4. Optionally provision portal user account
            if ($userData && ! empty($userData['create_user_account'])) {
                $this->employeeCapacityService->assertCanActivateUser(null, $employee);
                User::create([
                    'employee_id' => $employee->id,
                    'name' => $employee->full_name,
                    'email' => $employee->email,
                    'password' => Hash::make($userData['password']),
                    'role_id' => $userData['role_id'] ?? null,
                    'is_active' => true,
                ]);
            }

            return $employee;
        });
    }

    /**
     * Update an existing employee profile and replace avatar if provided.
     *
     * @param  array<string, mixed>  $employeeData
     * @param  array<string, mixed>|null  $userData
     */
    public function updateEmployee(
        Employee $employee,
        array $employeeData,
        ?UploadedFile $avatar = null,
        ?array $userData = null
    ): Employee {
        return DB::transaction(function () use ($employee, $employeeData, $avatar, $userData) {
            resolve(PayrollPeriodGuard::class)->lock();
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            if (array_key_exists('leaving_date', $employeeData)) {
                $this->assertLeavingDateChangeAllowed($employee->leaving_date?->toDateString(), $employeeData['leaving_date']);
            }
            $this->employeeCapacityService->assertCanUpdate(
                $employee,
                (string) ($employeeData['employment_status'] ?? $employee->employment_status)
            );

            if (array_key_exists('basic_salary', $employeeData) && Money::minor($employeeData['basic_salary']) !== Money::minor($employee->basic_salary)) {
                throw new \InvalidArgumentException('Change compensation through Employees → Salary & Benefits so its effective date is preserved.');
            }
            if ($avatar) {
                // Delete previous avatar file if exists
                if ($employee->avatar_path && Storage::disk('public')->exists($employee->avatar_path)) {
                    Storage::disk('public')->delete($employee->avatar_path);
                }

                $tenantSlug = request()->attributes->get('tenant')?->slug ?? session('active_tenant_slug', 'default');
                $avatarPath = $avatar->store("tenants/{$tenantSlug}/avatars", 'public');
                $employeeData['avatar_path'] = $avatarPath;
            }
            unset($employeeData['avatar']);

            // Remove portal credential fields from employee table attributes
            unset($employeeData['portal_access'], $employeeData['user_role_id'], $employeeData['user_password']);

            $employee->update($employeeData);

            // Sync or update portal user account
            if ($userData) {
                $user = $employee->user;

                if ($user) {
                    $userUpdates = [
                        'name' => $employee->full_name,
                        'email' => $employee->email,
                        'is_active' => ! empty($userData['portal_access']),
                    ];
                    $this->employeeCapacityService->assertKeepsCompanyAdmin($user, $userUpdates['is_active'], (int) ($userData['role_id'] ?? $user->role_id));
                    if ($userUpdates['is_active']) {
                        $this->employeeCapacityService->assertCanActivateUser($user, $employee);
                    }

                    if (! empty($userData['role_id'])) {
                        $userUpdates['role_id'] = $userData['role_id'];
                    }

                    if (! empty($userData['password'])) {
                        $userUpdates['password'] = Hash::make($userData['password']);
                        resolve(AuditService::class)->log('user.password_reset', null, [
                            'employee_id' => $employee->id,
                            'user_id' => $user->id,
                            'email' => $user->email,
                        ]);
                    }

                    $user->update($userUpdates);
                } elseif (! empty($userData['portal_access']) && ! empty($userData['password'])) {
                    $this->employeeCapacityService->assertCanActivateUser(null, $employee);
                    // Provision a new user account if none existed yet
                    $defaultRole = Role::where('name', 'Employee')->first();
                    $newUser = User::create([
                        'employee_id' => $employee->id,
                        'name' => $employee->full_name,
                        'email' => $employee->email,
                        'password' => Hash::make($userData['password']),
                        'role_id' => $userData['role_id'] ?? $defaultRole?->id,
                        'is_active' => true,
                    ]);

                    resolve(AuditService::class)->log('user.account_created', null, [
                        'employee_id' => $employee->id,
                        'user_id' => $newUser->id,
                        'email' => $newUser->email,
                    ]);
                } elseif (! empty($userData['portal_access'])) {
                    throw new \InvalidArgumentException('Set a secure password before enabling portal access for a new employee.');
                }
            } elseif ($employee->user) {
                $employee->user->update([
                    'name' => $employee->full_name,
                    'email' => $employee->email,
                ]);
            }

            return $employee->fresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function recordLeaving(Employee $employee, array $data): Employee
    {
        return DB::connection('tenant')->transaction(function () use ($employee, $data): Employee {
            resolve(PayrollPeriodGuard::class)->lock();
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $before = [
                'employee_id' => $employee->id,
                'employment_status' => $employee->employment_status,
                'leaving_date' => $employee->leaving_date?->toDateString(),
                'ess_login_enabled' => (bool) $employee->user?->is_active,
            ];
            $employee = $this->updateEmployee($employee, $data);
            if ($employee->user) {
                $this->employeeCapacityService->assertKeepsCompanyAdmin($employee->user, false, (int) $employee->user->role_id);
            }
            $employee->user?->update(['is_active' => false]);
            $after = [
                'employee_id' => $employee->id,
                'employment_status' => $employee->employment_status,
                'leaving_date' => $employee->leaving_date?->toDateString(),
                'ess_login_enabled' => false,
            ];
            if ($before !== $after) {
                resolve(AuditService::class)->log('employee.leaving_recorded', $before, $after);
            }

            return $employee;
        });
    }

    private function assertLeavingDateChangeAllowed(?string $before, ?string $after): void
    {
        if ($before === $after) {
            return;
        }

        $changedFrom = Carbon::parse($before === null ? $after : ($after === null ? $before : min($before, $after)))->addDay()->toDateString();
        $changedUntil = $before !== null && $after !== null ? max($before, $after) : null;
        foreach (Payroll::withTrashed()->whereIn('status', ['approved', 'paid'])->get(['month', 'year']) as $payroll) {
            $period = Carbon::create($payroll->year, $payroll->month, 1)->startOfMonth();
            if ($period->copy()->endOfMonth()->toDateString() >= $changedFrom && ($changedUntil === null || $period->toDateString() <= $changedUntil)) {
                throw new \InvalidArgumentException('This leaving date would change locked payroll for '.$payroll->formatted_period.'. Previous approved or paid payroll must stay unchanged.');
            }
        }
    }

    /**
     * Upload and store a document securely in the tenant's isolated storage directory.
     *
     * @param  array<string, mixed>  $meta
     */
    public function uploadDocument(
        Employee $employee,
        UploadedFile $file,
        array $meta
    ): EmployeeDocument {
        $tenantSlug = request()->attributes->get('tenant')?->slug
            ?? resolve(TenantService::class)->getTenant()?->slug
            ?? session('active_tenant_slug', 'tenant_'.$employee->id);
        $originalName = $file->getClientOriginalName();
        $filePath = $this->documentStorage->store(
            $file,
            "tenants/{$tenantSlug}/employees/{$employee->id}/documents",
            (string) ($meta['title'] ?? 'document')
        );

        try {
            return DB::transaction(fn (): EmployeeDocument => EmployeeDocument::create([
                'employee_id' => $employee->id,
                'document_type' => $meta['document_type'] ?? 'other',
                'title' => $meta['title'] ?? $originalName,
                'file_name' => $originalName,
                'file_path' => $filePath,
                'file_size' => $file->getSize() ?: 0,
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'expiry_date' => $meta['expiry_date'] ?? null,
            ]));
        } catch (Throwable $exception) {
            $this->documentStorage->deleteIfExists($filePath);
            throw $exception;
        }
    }

    /**
     * Reset or provision portal login credentials for an employee.
     */
    public function resetPassword(Employee $employee, string $newPassword, ?int $roleId = null): User
    {
        return DB::transaction(function () use ($employee, $newPassword, $roleId) {
            resolve(PayrollPeriodGuard::class)->lock();
            $user = $employee->user;
            $this->employeeCapacityService->assertCanActivateUser($user, $employee);
            if ($user) {
                $this->employeeCapacityService->assertKeepsCompanyAdmin($user, true, $roleId ?? (int) $user->role_id);
            }

            if ($user) {
                $user->update([
                    'password' => Hash::make($newPassword),
                    'is_active' => true,
                    'role_id' => $roleId ?? $user->role_id,
                ]);

                resolve(AuditService::class)->log('user.password_reset', null, [
                    'employee_id' => $employee->id,
                    'user_id' => $user->id,
                    'email' => $user->email,
                ]);
            } else {
                // If user didn't exist yet, provision one
                $defaultRole = Role::where('name', 'Employee')->first();
                $user = User::create([
                    'employee_id' => $employee->id,
                    'name' => $employee->full_name,
                    'email' => $employee->email,
                    'password' => Hash::make($newPassword),
                    'role_id' => $roleId ?? $defaultRole?->id,
                    'is_active' => true,
                ]);

                resolve(AuditService::class)->log('user.account_created', null, [
                    'employee_id' => $employee->id,
                    'user_id' => $user->id,
                    'email' => $user->email,
                ]);
            }

            return $user;
        });
    }

    /**
     * Toggle active portal login access for an employee.
     */
    public function togglePortalAccess(Employee $employee): User
    {
        return DB::transaction(function () use ($employee) {
            resolve(PayrollPeriodGuard::class)->lock();
            $user = $employee->user;

            if (! $user) {
                throw new \LogicException('Portal access cannot be enabled until an administrator creates the employee account with a secure password.');
            }

            $this->employeeCapacityService->assertKeepsCompanyAdmin($user, ! $user->is_active, (int) $user->role_id);
            if (! $user->is_active) {
                $this->employeeCapacityService->assertCanActivateUser($user, $employee);
            }
            $user->update(['is_active' => ! $user->is_active]);

            resolve(AuditService::class)->log('user.access_toggled', null, [
                'employee_id' => $employee->id,
                'user_id' => $user->id,
                'is_active' => $user->is_active,
            ]);

            return $user;
        });
    }

    /**
     * Soft delete an employee, release their email for reuse, and deactivate portal account.
     */
    public function deleteEmployee(Employee $employee): bool
    {
        return DB::transaction(function () use ($employee) {
            resolve(PayrollPeriodGuard::class)->lock();
            $timestamp = time();
            if ($employee->salarySlips()->whereHas('payroll', fn ($q) => $q->whereIn('status', ['approved', 'paid']))->exists()) {
                throw new \InvalidArgumentException('Employees with approved payroll must be retained. Set their leaving date and employment status instead.');
            }
            $originalEmail = $employee->email;

            // Release employee email so it can be re-registered immediately
            $employee->update([
                'email' => "deleted_{$timestamp}_{$originalEmail}",
                'employment_status' => 'terminated',
            ]);

            // Deactivate portal user if active and release user email
            if ($employee->user) {
                $this->employeeCapacityService->assertKeepsCompanyAdmin($employee->user, false, (int) $employee->user->role_id);
                $employee->user->update([
                    'is_active' => false,
                    'email' => "deleted_{$timestamp}_{$employee->user->email}",
                ]);
                $employee->user->delete();
            }

            return (bool) $employee->delete();
        });
    }
}
