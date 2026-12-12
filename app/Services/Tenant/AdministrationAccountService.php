<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Employee;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AdministrationAccountService
{
    public function detach(User $account, string $reason): void
    {
        DB::connection('tenant')->transaction(function () use ($account, $reason): void {
            resolve(PayrollPeriodGuard::class)->lock();
            abort_unless(auth()->user()?->hasRole('Company Admin'), 403);
            $account = User::with('employee')->whereKey($account->id)->lockForUpdate()->firstOrFail();
            if (! $account->employee_id || $account->hasRole('Employee')) {
                throw new InvalidArgumentException('Only an employee-linked administration account can be converted. Assign its administration role through ESS first.');
            }
            if ($account->is_active && in_array($account->employee?->employment_status, ['active', 'on_leave'], true)) {
                resolve(EmployeeCapacityService::class)->assertCanCreate('active');
            }
            $previousEmployeeId = $account->employee_id;
            $account->update(['employee_id' => null]);
            resolve(AuditService::class)->log('administration_account.detached', ['employee_id' => $previousEmployeeId], ['user_id' => $account->id, 'reason' => $reason]);
        });
    }

    public function save(array $data, ?User $account = null): User
    {
        return DB::connection('tenant')->transaction(function () use ($data, $account): User {
            resolve(PayrollPeriodGuard::class)->lock();
            $actor = auth()->user();
            abort_unless($actor?->hasPermission('manage_administration_accounts'), 403);
            $role = Role::with('permissions')->findOrFail($data['role_id']);
            if (! $actor->hasRole('Company Admin') && ($role->name === 'Company Admin' || $role->permissions->contains(fn ($permission) => ! $actor->hasPermission($permission->name)))) {
                abort(403, 'You cannot grant permissions beyond your own access.');
            }
            if ($role->name === 'Employee') {
                throw new InvalidArgumentException('Choose an administration role. Employee ESS accounts are managed under Employees.');
            }
            $account = $account ? User::whereKey($account->id)->lockForUpdate()->firstOrFail() : null;
            if ($account && ! $actor->hasRole('Company Admin') && ($account->hasRole('Company Admin')
                || $account->role?->permissions->contains(fn ($permission) => ! $actor->hasPermission($permission->name)))) {
                abort(403, 'You cannot change an account with permissions beyond your own access.');
            }
            if ($account?->employee_id) {
                throw new InvalidArgumentException('Use Employees → ESS to manage an employee-linked account.');
            }
            $active = (bool) ($data['is_active'] ?? false);
            $employee = ! empty($data['employee_id']) ? Employee::findOrFail($data['employee_id']) : null;
            if ($employee) {
                abort_unless($actor->hasPermission('manage_employee_credentials'), 403, 'Employee account linking requires ESS credential-management permission.');
            }
            if ($employee && User::where('employee_id', $employee->id)->when($account, fn ($query) => $query->whereKeyNot($account->id))->exists()) {
                throw new InvalidArgumentException('That employee already has a login account.');
            }
            $capacity = resolve(EmployeeCapacityService::class);
            if ($account) {
                $capacity->assertKeepsCompanyAdmin($account, $active, $role->id);
            }
            if ($active) {
                $capacity->assertCanActivateUser($account, $employee);
            }
            $before = $account?->only(['id', 'name', 'email', 'role_id', 'is_active', 'employee_id']);
            $account ??= new User;
            $account->fill(['name' => $data['name'], 'email' => $data['email'], 'role_id' => $role->id,
                'is_active' => $active, 'employee_id' => $employee?->id]);
            if (! empty($data['password'])) {
                $account->password = $data['password'];
            }
            $account->save();
            resolve(AuditService::class)->log('administration_account.saved', $before, $account->only(['id', 'name', 'email', 'role_id', 'is_active', 'employee_id']));

            return $account;
        });
    }
}
