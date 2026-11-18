<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Employee;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Services\Tenant\AdministrationAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use InvalidArgumentException;

class AdministrationAccountController extends Controller
{
    public function index(): View
    {
        return view('tenant.accounts.index', ['accounts' => User::with('role')->whereNull('employee_id')->orderBy('name')->paginate(15),
            'roles' => Role::where('name', '!=', 'Employee')->orderBy('name')->get(),
            'employees' => auth()->user()->hasPermission('manage_employee_credentials')
                ? Employee::select(['id', 'first_name', 'last_name', 'employee_code'])->whereDoesntHave('user')->orderBy('first_name')->get() : collect()]);
    }

    public function store(Request $request, AdministrationAccountService $service): RedirectResponse
    {
        return $this->save($request, $service);
    }

    public function update(Request $request, User $account, AdministrationAccountService $service): RedirectResponse
    {
        return $this->save($request, $service, $account);
    }

    public function detach(Request $request, User $account, AdministrationAccountService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:1000']);
        try {
            $service->detach($account, $data['reason']);

            return redirect()->route('tenant.accounts.index')->with('success', 'Account converted. Its employee record and historical approvals were preserved.');
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    private function save(Request $request, AdministrationAccountService $service, ?User $account = null): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:150',
            'email' => ['required', 'email', 'max:255', Rule::unique('tenant.users', 'email')->ignore($account?->id)],
            'role_id' => 'required|integer|exists:tenant.roles,id', 'is_active' => 'required|boolean',
            'password' => [$account ? 'nullable' : 'required', 'string', Password::min(12)->mixedCase()->numbers()->symbols(), 'confirmed'],
            'employee_id' => 'nullable|integer|exists:tenant.employees,id']);
        try {
            $service->save($data, $account);

            return back()->with('success', 'Administration account saved.');
        } catch (InvalidArgumentException $exception) {
            return back()->withInput($request->except(['password', 'password_confirmation']))->with('error', $exception->getMessage());
        }
    }
}
