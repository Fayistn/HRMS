<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TenantAuthorize
{
    /**
     * Handle an incoming request and check tenant permissions.
     *
     * @param Request $request
     * @param Closure $next
     * @param string ...$permissions
     * @return Response
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        if ($permissions === [] || !$user->hasAnyPermission($permissions)) {
            abort(403, 'Unauthorized. You do not have any of the required permissions: ' . implode(', ', $permissions));
        }

        return $next($request);
    }
}
