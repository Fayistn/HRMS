<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\Tenant\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(
        protected AuditService $auditService
    ) {}

    /**
     * Display the employee self-service profile page.
     */
    public function show(): View
    {
        $user = auth()->user();
        $employee = $user->employee;

        if (! $employee) {
            return view('tenant.profile.account', ['user' => $user]);
        }

        if ($employee) {
            $employee->load([
                'branch',
                'department',
                'designation',
                'reportingManager',
                'documents' => fn ($q) => $q->orderBy('created_at', 'desc'),
                'assets' => fn ($q) => $q->where('status', 'assigned'),
            ]);
        }

        return view('tenant.profile.show', [
            'user' => $user,
            'employee' => $employee,
        ]);
    }

    /**
     * Update the logged-in user's portal password.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', auth()->user()->employee_id ? 'min:8' : Password::min(12)->mixedCase()->numbers()->symbols(), 'confirmed', 'different:current_password'],
        ]);

        $user = auth()->user();

        $user->update([
            'password' => Hash::make($request->input('password')),
        ]);

        $this->auditService->log('user.self_password_changed', null, [
            'user_id' => $user->id,
            'email' => $user->email,
        ]);

        return back()->with('success', 'Your password has been changed successfully.');
    }
}
