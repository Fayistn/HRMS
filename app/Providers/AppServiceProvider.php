<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\TenantService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantService::class, fn () => new TenantService);
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();
    }
}
