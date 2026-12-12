<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Landlord\Tenant;
use App\Services\TenantService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

class IdentifyTenant
{
    /**
     * TenantService instance.
     */
    protected TenantService $tenantService;

    /**
     * Constructor.
     */
    public function __construct(TenantService $tenantService)
    {
        $this->tenantService = $tenantService;
    }

    /**
     * Handle an incoming request and switch to the tenant database.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $slug = $this->resolveTenantSlug($request);

        if (! $slug) {
            return response()->view('errors.tenant-not-found', [
                'message' => 'No tenant identifier was provided in the request.',
            ], 404);
        }

        // Search tenant in Landlord database
        /** @var Tenant|null $tenant */
        $tenant = Tenant::on('landlord')->where('slug', $slug)->first();

        if (! $tenant) {
            return response()->view('errors.tenant-not-found', [
                'message' => "Client workspace '{$slug}' does not exist or has been removed.",
            ], 404);
        }

        if ($tenant->status === 'pending') {
            return response()->view('errors.tenant-pending', ['tenant' => $tenant], 423);
        }

        $billingAccess = in_array($request->path(), ['login', 'logout', 'billing'], true) || str_starts_with($request->path(), 'billing/');
        if (in_array($tenant->status, ['suspended', 'terminated'], true) && ! $billingAccess) {
            return response()->view('errors.tenant-suspended', ['tenant' => $tenant], 423);
        }

        // Switch to the client's isolated database
        $this->tenantService->switchToTenant($tenant);

        // Set default route parameter for dynamic subdomain routing
        URL::defaults(['tenant_slug' => $tenant->slug]);

        // Remove tenant_slug from route parameters so controller actions don't need to accept it
        if ($request->route()) {
            $request->route()->forgetParameter('tenant_slug');
        }

        // Share with request and views
        $request->attributes->set('tenant', $tenant);
        view()->share('currentTenant', $tenant);
        view()->share('tenant', $tenant);

        $originalTimezone = (string) config('app.timezone', 'UTC');
        $tenantTimezone = in_array($tenant->timezone, timezone_identifiers_list(), true)
            ? $tenant->timezone
            : $originalTimezone;

        config(['app.timezone' => $tenantTimezone]);
        date_default_timezone_set($tenantTimezone);

        try {
            return $next($request);
        } finally {
            config(['app.timezone' => $originalTimezone]);
            date_default_timezone_set($originalTimezone);
        }
    }

    /**
     * Resolve the tenant slug from subdomain, route parameter, or session.
     */
    protected function resolveTenantSlug(Request $request): ?string
    {
        // 1. Check from route parameter (e.g. /company/{tenant_slug}/...)
        if ($request->route('tenant_slug')) {
            return (string) $request->route('tenant_slug');
        }

        // 2. Check from header (e.g. for APIs)
        if ($request->header('X-Tenant-Slug')) {
            return (string) $request->header('X-Tenant-Slug');
        }

        // 3. Check from session
        if (session()->has('active_tenant_slug')) {
            return (string) session()->get('active_tenant_slug');
        }

        // 4. Check from Subdomain (e.g. acme.hrms.test or acme.localhost)
        $host = $request->getHost();
        $parts = explode('.', $host);

        if (count($parts) >= 2 && $parts[0] !== 'www' && $parts[0] !== 'superadmin' && $parts[0] !== 'localhost' && $parts[0] !== '127') {
            return $parts[0];
        }

        return null;
    }
}
