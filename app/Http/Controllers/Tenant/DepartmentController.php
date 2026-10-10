<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Department;
use App\Models\Tenant\Employee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    /**
     * Display a listing of the departments.
     */
    public function index(): View
    {
        $departments = Department::with(['branch', 'headOfDepartment'])->get();

        return view('tenant.departments.index', [
            'departments' => $departments,
        ]);
    }

    /**
     * Show the form for creating a new department.
     */
    public function create(): View
    {
        $branches = Branch::where('is_active', true)->get();
        $employees = Employee::all();

        return view('tenant.departments.create', [
            'branches' => $branches,
            'employees' => $employees,
        ]);
    }

    /**
     * Store a newly created department in database.
     */
    public function store(Request $request): RedirectResponse
    {
        $branchId = $request->input('branch_id');

        $validated = $request->validate([
            'branch_id' => ['required', 'exists:tenant.branches,id'],
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('tenant.departments', 'code')
                    ->where('branch_id', $branchId)
                    ->whereNull('deleted_at'),
            ],
            'head_employee_id' => ['nullable', 'exists:tenant.employees,id'],
        ]);

        $existingTrashed = Department::onlyTrashed()
            ->where('branch_id', $validated['branch_id'])
            ->where('code', $validated['code'])
            ->first();

        if ($existingTrashed) {
            $existingTrashed->restore();
            $existingTrashed->update($validated);
        } else {
            Department::create($validated);
        }

        return redirect()->route('tenant.departments.index')
            ->with('success', "Department [{$request->name}] created successfully!");
    }

    /**
     * Show the form for editing the specified department.
     */
    public function edit(Department $department): View
    {
        $branches = Branch::where('is_active', true)->get();
        $employees = Employee::all();

        return view('tenant.departments.edit', [
            'department' => $department,
            'branches' => $branches,
            'employees' => $employees,
        ]);
    }

    /**
     * Update the specified department in database.
     */
    public function update(Request $request, Department $department): RedirectResponse
    {
        $branchId = $request->input('branch_id');

        $validated = $request->validate([
            'branch_id' => ['required', 'exists:tenant.branches,id'],
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('tenant.departments', 'code')
                    ->where('branch_id', $branchId)
                    ->whereNull('deleted_at')
                    ->ignore($department->id),
            ],
            'head_employee_id' => ['nullable', 'exists:tenant.employees,id'],
        ]);

        $department->update($validated);

        return redirect()->route('tenant.departments.index')
            ->with('success', "Department [{$request->name}] updated successfully!");
    }

    /**
     * Remove the specified department from database.
     */
    public function destroy(Department $department): RedirectResponse
    {
        if ($department->employees()->exists() || $department->designations()->exists()) {
            return back()->with('error', 'Cannot delete department. It has active designations or employees.');
        }

        $department->delete();

        return redirect()->route('tenant.departments.index')
            ->with('success', "Department [{$department->name}] deleted successfully!");
    }
}
