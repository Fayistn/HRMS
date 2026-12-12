<?php

use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\TenantAuthorize;
use App\Http\Middleware\VerifyTenantSubscription;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only explicitly configured ingress proxies may supply the client IP.
        $middleware->replace(\Illuminate\Http\Middleware\TrustProxies::class, \App\Http\Middleware\TrustAttendanceProxies::class);
        // Resolve the workspace before authentication or model binding reads tenant data.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, IdentifyTenant::class);
        $middleware->alias([
            'identify-tenant' => IdentifyTenant::class,
            'verify-subscription' => VerifyTenantSubscription::class,
            'tenant.auth' => TenantAuthorize::class,
            'landlord.super_admin' => EnsureSuperAdmin::class,
        ]);

        $middleware->redirectTo(function (Request $request) {
            $host = $request->getHost();
            $baseDomain = (string) config('tenancy.base_domain', 'localhost');

            if ($host !== $baseDomain && str_ends_with($host, '.'.$baseDomain)) {
                $parts = explode('.', $host);
                $slug = $parts[0];

                return route('tenant.login', ['tenant_slug' => $slug]);
            }

            return route('landlord.login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (PostTooLargeException $exception, Request $request) {
            $message = 'The uploaded document is larger than the server allows. The application limit is 25 MB.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 413);
            }

            return back()->withInput()->withErrors(['document_file' => $message]);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
