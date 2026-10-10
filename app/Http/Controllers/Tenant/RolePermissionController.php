<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Permission;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Services\Tenant\AuditService;
use App\Services\Tenant\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RolePermissionController extends Controller
{
    /**
     * Display a listing of all system and custom roles with user & permission counts.
     */
    public function index(): View
    {
        $roles = Role::withCount(['users', 'permissions'])->orderBy('is_system', 'desc')->orderBy('name')->get();
        $totalUsers = User::count();
        $totalPermissions = Permission::count();

        return view('tenant.roles.index', [
            'roles'            => $roles,
            'totalUsers'       => $totalUsers,
            'totalPermissions' => $totalPermissions,
            'modules'          => PermissionCatalog::getModules(),
        ]);
    }

    /**
     * Store a newly created custom role.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'        => [
                'required',
                'string',
                'max:100',
                Rule::unique('tenant.roles', 'name'),
            ],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $role = DB::transaction(function () use ($validated) {
            $role = Role::create([
                'name'        => trim($validated['name']),
                'description' => $validated['description'] ?? null,
                'is_system'   => false,
            ]);

            resolve(AuditService::class)->log('role.created', null, [
                'role_id'   => $role->id,
                'role_name' => $role->name,
            ]);

            return $role;
        });

        return redirect()->route('tenant.roles.edit', $role)
            ->with('success', "Role [{$role->name}] created successfully! Now configure its granular permissions below.");
    }

    /**
     * Show the module-by-module granular permissions matrix for the specified role.
     */
    public function edit(Role $role): View
    {
        $role->load(['permissions', 'users.employee']);
        
        $modules = PermissionCatalog::getModules();
        $dbPermissions = Permission::all()->keyBy('name');
        $assignedPermissionIds = $role->permissions->pluck('id')->toArray();

        return view('tenant.roles.edit', [
            'role'                  => $role,
            'modules'               => $modules,
            'dbPermissions'         => $dbPermissions,
            'assignedPermissionIds' => $assignedPermissionIds,
        ]);
    }

    /**
     * Update the assigned permissions for the specified role.
     */
    public function update(Request $request, Role $role): RedirectResponse
    {
        $validated = $request->validate([
            'description'   => ['nullable', 'string', 'max:255'],
            'permissions'   => ['nullable', 'array'],
            'permissions.*' => ['exists:tenant.permissions,id'],
        ]);

        DB::transaction(function () use ($request, $role, $validated) {
            // Update description if provided
            if (isset($validated['description'])) {
                $role->update(['description' => $validated['description']]);
            }

            // For Company Admin, keep all permissions active to prevent accidental system lockouts
            if ($role->name === 'Company Admin') {
                $allPermIds = Permission::pluck('id')->toArray();
                $role->permissions()->sync($allPermIds);
            } else {
                $selectedPermissions = $request->input('permissions', []);
                $role->permissions()->sync($selectedPermissions);
            }

            resolve(AuditService::class)->log('role.permissions_updated', null, [
                'role_id'          => $role->id,
                'role_name'        => $role->name,
                'permission_count' => count($request->input('permissions', [])),
            ]);
        });

        return redirect()->route('tenant.roles.edit', $role)
            ->with('success', "Permissions matrix for role [{$role->name}] updated successfully!");
    }

    /**
     * Remove the specified custom role (system roles are protected).
     */
    public function destroy(Role $role): RedirectResponse
    {
        if ($role->is_system) {
            return redirect()->route('tenant.roles.index')
                ->with('error', "System role [{$role->name}] is core to platform operations and cannot be deleted.");
        }

        $assignedUsersCount = $role->users()->count();
        if ($assignedUsersCount > 0) {
            return redirect()->route('tenant.roles.index')
                ->with('error', "Cannot delete role [{$role->name}] because {$assignedUsersCount} active employee user(s) are assigned to it. Please reassign their roles first.");
        }

        $roleName = $role->name;

        DB::transaction(function () use ($role, $roleName) {
            $role->permissions()->detach();
            $role->delete();

            resolve(AuditService::class)->log('role.deleted', null, [
                'role_id'   => $role->id,
                'role_name' => $roleName,
            ]);
        });

        return redirect()->route('tenant.roles.index')
            ->with('success', "Custom role [{$roleName}] was removed successfully.");
    }
}
