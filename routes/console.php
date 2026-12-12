<?php

use App\Models\Landlord\Tenant;
use App\Services\Landlord\BillingMaintenanceService;
use App\Services\Landlord\CompanyActivityLogger;
use App\Services\TenantService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('v1:status', function (): void {
    foreach (Tenant::all() as $tenant) {
        $this->line($tenant->slug.' | '.$tenant->country.' | '.$tenant->currency.' | '.$tenant->status);
    }
})->purpose('List workspace readiness identifiers without credentials or employee data');

Artisan::command('v1:upgrade {slug}', function (string $slug, TenantService $service): int {
    $tenant = Tenant::where('slug', $slug)->firstOrFail();
    if (! $tenant->database_name) {
        $this->error('Workspace has not been provisioned.');

        return 1;
    }
    try {
        $code = $service->runTenantMigrations($tenant);
        $this->line(Artisan::output());
        if ($code !== 0) {
            $this->error('Migration failed. Do not open the workspace until resolved.');

            return $code;
        }
        $this->info('V1 schema ready. Existing data preserved; review company settings before payroll.');

        return 0;
    } finally {
        $service->switchToLandlord();
    }
})->purpose('Apply additive V1 migrations to one explicitly selected workspace');

Artisan::command('tenants:migrate', function (TenantService $service) {
    $tenants = Tenant::all();
    $this->info("Found {$tenants->count()} tenants.");
    foreach ($tenants as $tenant) {
        $this->line("Migrating tenant: {$tenant->slug} ({$tenant->database_name})...");
        $service->runTenantMigrations($tenant);
    }
    $service->switchToLandlord();
    $this->info('All tenants migrated successfully.');
})->purpose('Run tenant migrations across all tenant databases');

Artisan::command('subscriptions:record-lifecycle-events', function (CompanyActivityLogger $logger): int {
    $count = $logger->recordDueEvents();
    $this->info("Recorded {$count} due subscription lifecycle event(s).");

    return 0;
})->purpose('Record idempotent trial and subscription period end events');

Schedule::command('subscriptions:record-lifecycle-events')->hourly()->withoutOverlapping();

Artisan::command('billing:maintain', function (BillingMaintenanceService $service): void {
    $this->info('Reviewed '.$service->run().' managed subscription(s). No payment collection was performed.');
})->purpose('Apply paid billing periods and cancellation, update expiry, and record renewal reminders');

Schedule::command('billing:maintain')->hourly()->withoutOverlapping();
