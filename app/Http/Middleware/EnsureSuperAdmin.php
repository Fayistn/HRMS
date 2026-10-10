<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth('landlord')->user();

        abort_unless($user && $user->is_active && $user->role === 'super_admin', 403);

        return $next($request);
    }
}
