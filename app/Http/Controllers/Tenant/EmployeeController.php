<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\RecordEmployeeLeavingRequest;
use App\Http\Requests\Tenant\StoreEmployeeRequest;
use App\Http\Requests\Tenant\UpdateEmployeeRequest;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Department;
use App\Models\Tenant\Designation;
use App\Models\Tenant\Employee;
use App\Models\Tenant\Role;
use App\Services\Tenant\EmployeeService;
use App\Services\Tenant\LicensedUserUsage;
use App\Services\Tenant\SalaryHistoryService;
use App\Services\TenantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function __construct(
        protected EmployeeService $employeeService
    ) {}

    /**
     * Display a listing of employees with search and filters.
     */
    public function index(Request $request): View
    {
        $query = Employee::with(['branch', 'department', 'designation', 'user.role']);

        // Search by name, employee code, or email
        if ($request->filled('search')) {
            $search = trim((string) $request->get('search'));
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'LIKE', "%{$search}%")
                    ->orWhere('last_name', 'LIKE', "%{$search}%")
                    ->orWhere('employee_code', 'LIKE', "%{$search}%")
                    ->orWhere('email', 'LIKE', "%{$search}%");
            });
        }

        // Filter by branch
        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->get('branch_id'));
        }

        // Filter by department
        if ($request->filled('department_id')) {
            $query->where('department_id', $request->get('department_id'));
        }

        // Filter by employment status
        if ($request->filled('status')) {
            $query->where('employment_status', $request->get('status'));
        }

        $employees = $query->orderBy('id', 'desc')->paginate(15)->withQueryString();

        $branches = Branch::where('is_active', true)->orderBy('name')->get();
        $departments = Department::orderBy('name')->get();
        $subscription = auth()->user()->hasRole('Company Admin') ? resolve(TenantService::class)->getTenant()?->subscription : null;

        return view('tenant.employees.index', [
            'employees' => $employees,
            'branches' => $branches,
            'departments' => $departments,
            'allocatedUsers' => $subscription?->allocated_users,
            'usedUsers' => $subscription ? resolve(LicensedUserUsage::class)->current() : null,
        ]);
    }

    /**
     * Show the form for creating a new employee.
     */
    public function create(): View
    {
        abort_if(! auth()->user()->hasPermission('create_employees') && ! auth()->user()->hasPermission('manage_employees'), 403, 'Unauthorized action.');

        $nextCode = $this->employeeService->generateNextEmployeeCode();
        $branches = Branch::where('is_active', true)->orderBy('name')->get();
        $departments = Department::with('branch')->orderBy('name')->get();
        $designations = Designation::with('department')->orderBy('title')->get();
        $managers = Employee::where('employment_status', 'active')->orderBy('first_name')->get();

        return view('tenant.employees.create', [
            'nextCode' => $nextCode,
            'branches' => $branches,
            'departments' => $departments,
            'designations' => $designations,
            'managers' => $managers,
        ]);
    }

    /**
     * Store a newly created employee in database.
     */
    public function store(StoreEmployeeRequest $request): RedirectResponse
    {
        $validated = $request->safe()->except(['basic_salary', 'create_user_account', 'user_role_id', 'user_password', 'leaving_date']);
        $avatar = $request->file('avatar');

        try {
            $employee = $this->employeeService->createEmployee($validated, $avatar);
        } catch (\InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('tenant.employees.show', $employee)
            ->with('employee_setup_id', $employee->id)
            ->with('success', "Employee [{$employee->full_name}] created successfully!");
    }

    /**
     * Display the specified employee profile and document vault.
     */
    public function show(Employee $employee): View
    {
        $employee->load([
            'branch',
            'department',
            'designation',
            'reportingManager',
            'subordinates',
            'user.role',
            'documents' => function ($q) {
                $q->orderBy('created_at', 'desc');
            },
        ]);

        return view('tenant.employees.show', [
            'employee' => $employee,
            'currentSalary' => resolve(SalaryHistoryService::class)->currentComponents($employee),
            'currentOvertime' => resolve(SalaryHistoryService::class)->currentOvertime($employee),
        ]);
    }

    /**
     * Show the form for editing the specified employee.
     */
    public function edit(Employee $employee): View
    {
        abort_if(! auth()->user()->hasPermission('edit_employees') && ! auth()->user()->hasPermission('manage_employees'), 403, 'Unauthorized action.');

        $employee->load('user.role');
        $branches = Branch::where('is_active', true)->orderBy('name')->get();
        $departments = Department::with('branch')->orderBy('name')->get();
        $designations = Designation::with('department')->orderBy('title')->get();
        $managers = Employee::where('employment_status', 'active')
            ->where('id', '!=', $employee->id)
            ->orderBy('first_name')
            ->get();
        $roles = Role::orderBy('name')->get();

        return view('tenant.employees.edit', [
            'employee' => $employee,
            'branches' => $branches,
            'departments' => $departments,
            'designations' => $designations,
            'managers' => $managers,
            'roles' => $roles,
        ]);
    }

    /**
     * Update the specified employee in database.
     */
    public function update(UpdateEmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $validated = $request->validated();
        $avatar = $request->file('avatar');

        $userData = null;
        if ($request->hasAny(['portal_access', 'user_role_id', 'user_password'])) {
            abort_unless(auth()->user()->hasAnyPermission(['manage_employee_credentials', 'manage_employees']), 403);
            $userData = [
                'portal_access' => $request->has('portal_access') ? $request->boolean('portal_access') : (bool) $employee->user?->is_active,
                'role_id' => $request->input('user_role_id'),
                'password' => $request->input('user_password'),
            ];
        }

        try {
            $this->employeeService->updateEmployee($employee, $validated, $avatar, $userData);
        } catch (\InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('tenant.employees.show', $employee)
            ->with('success', "Employee profile for [{$employee->full_name}] updated successfully!");
    }

    public function recordLeaving(RecordEmployeeLeavingRequest $request, Employee $employee): RedirectResponse
    {
        try {
            $this->employeeService->recordLeaving($employee, $request->validated());
        } catch (\InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['leaving_date' => $exception->getMessage()], 'employeeLeaving');
        }

        return redirect()->route('tenant.employees.show', $employee)
            ->with('success', 'Employee leaving details saved. Previous records are retained and ESS login is disabled.');
    }

    /**
     * Remove the specified employee from database (Soft Delete).
     */
    public function destroy(Employee $employee): RedirectResponse
    {
        abort_if(! auth()->user()->hasPermission('delete_employees') && ! auth()->user()->hasPermission('manage_employees'), 403, 'Unauthorized action.');

        $name = $employee->full_name;
        try {
            $this->employeeService->deleteEmployee($employee);
        } catch (\InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('tenant.employees.index')
            ->with('success', "Employee [{$name}] has been archived successfully!");
    }

    /**
     * Reset or provision portal login credentials for the employee.
     */
    public function resetPassword(Request $request, Employee $employee): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role_id' => ['nullable', 'exists:tenant.roles,id'],
        ]);

        $this->employeeService->resetPassword(
            $employee,
            $request->input('password'),
            $request->filled('role_id') ? (int) $request->input('role_id') : null
        );

        return back()->with('success', "Portal login credentials for {$employee->full_name} updated successfully!");
    }

    /**
     * Toggle active portal login status for the employee.
     */
    public function toggleAccess(Employee $employee): RedirectResponse
    {
        try {
            $user = $this->employeeService->togglePortalAccess($employee);
            $status = $user->is_active ? 'enabled' : 'disabled';

            return back()->with('success', "Portal access has been {$status} for {$employee->full_name}.");
        } catch (\LogicException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }
}
