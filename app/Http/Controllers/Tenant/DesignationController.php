<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Department;
use App\Models\Tenant\Designation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DesignationController extends Controller
{
    /**
     * Display a listing of the designations.
     */
    public function index(): View
    {
        $designations = Designation::with('department.branch')->get();

        return view('tenant.designations.index', [
            'designations' => $designations,
        ]);
    }

    /**
     * Show the form for creating a new designation.
     */
    public function create(): View
    {
        $departments = Department::with('branch')->get();

        return view('tenant.designations.create', [
            'departments' => $departments,
        ]);
    }

    /**
     * Store a newly created designation in database.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'department_id' => ['required', 'exists:tenant.departments,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        Designation::create($validated);

        return redirect()->route('tenant.designations.index')
            ->with('success', "Designation [{$request->title}] created successfully!");
    }

    /**
     * Show the form for editing the specified designation.
     */
    public function edit(Designation $designation): View
    {
        $departments = Department::with('branch')->get();

        return view('tenant.designations.edit', [
            'designation' => $designation,
            'departments' => $departments,
        ]);
    }

    /**
     * Update the specified designation in database.
     */
    public function update(Request $request, Designation $designation): RedirectResponse
    {
        $validated = $request->validate([
            'department_id' => ['required', 'exists:tenant.departments,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $designation->update($validated);

        return redirect()->route('tenant.designations.index')
            ->with('success', "Designation [{$request->title}] updated successfully!");
    }

    /**
     * Remove the specified designation from database.
     */
    public function destroy(Designation $designation): RedirectResponse
    {
        // Check if designation has employees before deleting
        if ($designation->employees()->exists()) {
            return back()->with('error', 'Cannot delete designation. It has active employees assigned to it.');
        }

        $designation->delete();

        return redirect()->route('tenant.designations.index')
            ->with('success', 'Designation deleted successfully.');
    }
}
