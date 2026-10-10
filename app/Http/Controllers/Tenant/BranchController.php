<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BranchController extends Controller
{
    /**
     * Display a listing of the branches.
     */
    public function index(): View
    {
        $branches = Branch::all();

        return view('tenant.branches.index', [
            'branches' => $branches,
        ]);
    }

    /**
     * Show the form for creating a new branch.
     */
    public function create(): View
    {
        return view('tenant.branches.create');
    }

    /**
     * Store a newly created branch in database.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('tenant.branches', 'code')->whereNull('deleted_at'),
            ],
            'country' => ['required', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string'],
            'timezone' => ['required', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->has('is_active');

        // Check if an existing soft-deleted branch has this code
        $existingTrashed = Branch::onlyTrashed()->where('code', $validated['code'])->first();
        if ($existingTrashed) {
            $existingTrashed->restore();
            $existingTrashed->update($validated);
        } else {
            Branch::create($validated);
        }

        return redirect()->route('tenant.branches.index')
            ->with('success', "Branch [{$request->name}] created successfully!");
    }

    /**
     * Show the form for editing the specified branch.
     */
    public function edit(Branch $branch): View
    {
        return view('tenant.branches.edit', [
            'branch' => $branch,
        ]);
    }

    /**
     * Update the specified branch in database.
     */
    public function update(Request $request, Branch $branch): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('tenant.branches', 'code')->whereNull('deleted_at')->ignore($branch->id),
            ],
            'country' => ['required', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string'],
            'timezone' => ['required', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = $request->has('is_active');

        $branch->update($validated);

        return redirect()->route('tenant.branches.index')
            ->with('success', "Branch [{$request->name}] updated successfully!");
    }

    /**
     * Remove the specified branch from database (Soft Delete).
     */
    public function destroy(Branch $branch): RedirectResponse
    {
        // Check if branch has departments or employees before deleting
        if ($branch->departments()->exists() || $branch->employees()->exists()) {
            return back()->with('error', 'Cannot delete branch. It has active departments or employees.');
        }

        $branch->delete();

        return redirect()->route('tenant.branches.index')
            ->with('success', "Branch [{$branch->name}] deleted successfully!");
    }
}
