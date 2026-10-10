<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Employee;
use App\Models\Tenant\Role;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmployeeEssController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'access' => ['nullable', Rule::in(['enabled', 'disabled', 'no_account'])],
        ]);

        $query = Employee::with(['department', 'user.role']);
        if ($request->filled('search')) {
            $search = '%'.trim((string) $request->input('search')).'%';
            $query->where(function ($query) use ($search): void {
                $query->where('first_name', 'like', $search)
                    ->orWhere('last_name', 'like', $search)
                    ->orWhere('employee_code', 'like', $search)
                    ->orWhere('email', 'like', $search)
                    ->orWhereHas('user', fn ($user) => $user->where('email', 'like', $search));
            });
        }

        if ($request->input('access') === 'no_account') {
            $query->whereDoesntHave('user');
        } elseif ($request->filled('access')) {
            $enabled = $request->input('access') === 'enabled';
            $query->whereHas('user', fn ($user) => $user->where('is_active', $enabled));
        }

        return view('tenant.employees.ess.index', [
            'employees' => $query->orderBy('first_name')->paginate(15)->withQueryString(),
        ]);
    }

    public function show(Employee $employee): View
    {
        $employee->load('user.role');

        return view('tenant.employees.ess.show', [
            'employee' => $employee,
            'roles' => Role::orderBy('name')->get(),
        ]);
    }
}
