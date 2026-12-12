<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    /**
     * Show the tenant login form.
     */
    public function showLoginForm(): View
    {
        $tenant = request()->attributes->get('tenant');

        return view('tenant.auth.login', [
            'tenant' => $tenant,
        ]);
    }

    /**
     * Handle the tenant login attempt.
     */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (Auth::guard('web')->attempt($credentials, false)) {
            $user = Auth::guard('web')->user();

            // Check if user is active
            if (! $user->is_active) {
                Auth::guard('web')->logout();
                throw ValidationException::withMessages([
                    'email' => 'Your account has been deactivated. Please contact support.',
                ]);
            }

            // Update last login timestamp
            $user->update([
                'last_login_at' => now(),
            ]);

            $request->session()->regenerate();
            $request->session()->put('authenticated_tenant_id', $request->attributes->get('tenant')->id);

            $tenant = $request->attributes->get('tenant');
            if ((! $tenant->subscription?->isValid() || in_array($tenant->status, ['suspended', 'terminated'], true)) && $user->hasPermission('manage_billing')) {
                return redirect()->route('tenant.billing.index')->with('success', "Welcome back, {$user->name}!");
            }

            return redirect()->intended(route('tenant.dashboard'))
                ->with('success', "Welcome back, {$user->name}!");
        }

        throw ValidationException::withMessages([
            'email' => __('auth.failed'),
        ]);
    }

    /**
     * Log the user out of the tenant session.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('tenant.dashboard')
            ->with('success', 'Logged out successfully.');
    }
}
