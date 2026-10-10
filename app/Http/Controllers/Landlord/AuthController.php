<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landlord;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    /**
     * Show Super Admin Login Form.
     */
    public function showLoginForm(): View|RedirectResponse
    {
        if (Auth::guard('landlord')->check()) {
            return redirect()->route('landlord.dashboard');
        }

        return view('landlord.auth.login');
    }

    /**
     * Handle Super Admin Login Request.
     */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $remember = $request->boolean('remember');

        if (Auth::guard('landlord')->attempt(array_merge($credentials, [
            'is_active' => true,
            'role' => 'super_admin',
        ]), $remember)) {
            $request->session()->regenerate();

            return redirect()->intended(route('landlord.dashboard'))
                ->with('success', 'Welcome back, Super Admin!');
        }

        return back()->withErrors([
            'email' => 'Invalid Super Admin credentials or account is inactive.',
        ])->onlyInput('email');
    }

    /**
     * Handle Super Admin Logout.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('landlord')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('landlord.login')
            ->with('info', 'You have been securely logged out.');
    }
}
