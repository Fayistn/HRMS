<?php

declare(strict_types=1);

use App\Models\Landlord\Tenant;
use App\Services\TenantService;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (app()->environment('testing') || config('database.connections.landlord.driver') !== 'mysql') {
    throw new RuntimeException('This deployment helper requires the configured MySQL landlord connection.');
}
$tenants = Tenant::where('status', '!=', 'pending')->whereNotNull('database_name')->get();
$apply = in_array('--apply', $argv, true);
if (! $apply) {
    echo json_encode(['mode' => 'read-only preview', 'landlord' => DB::connection('landlord')->getDatabaseName(), 'provisioned_workspaces' => $tenants->count(), 'live_payments_will_remain_disabled' => true], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

$dump = 'C:/xampp/mysql/bin/mysqldump.exe';
if (! is_file($dump)) {
    throw new RuntimeException('A local mysqldump client is required before applying billing migrations.');
}
$directory = storage_path('backups/subscription-billing-'.now()->format('Ymd-His'));
File::ensureDirectoryExists($directory);
$service = resolve(TenantService::class);
$manifest = ['created_at' => now()->toISOString(), 'backups' => [], 'tenant_evidence' => []];

// Take every backup successfully before changing any schema. Credentials never enter command output.
$targets = [['connection' => 'landlord', 'database' => DB::connection('landlord')->getDatabaseName()]];
foreach ($tenants as $tenant) {
    $targets[] = ['connection' => 'tenant', 'database' => $tenant->database_name];
}
foreach ($targets as $target) {
    if (! preg_match('/^[a-zA-Z0-9_]+$/D', $target['database'])) {
        throw new RuntimeException('Unexpected database identifier. No migration was executed.');
    }
    $config = config('database.connections.'.$target['connection']);
    $path = $directory.'/'.$target['database'].'.sql';
    $process = new Process([$dump, '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'],
        '--single-transaction', '--routines', '--events', '--triggers', '--default-character-set=utf8mb4', '--result-file='.$path, $target['database']],
        base_path(), ['MYSQL_PWD' => (string) $config['password']], timeout: 120);
    $process->run();
    if (! $process->isSuccessful() || ! is_file($path) || filesize($path) === 0) {
        throw new RuntimeException('A database backup failed. No migration was executed. Inspect local database client access.');
    }
    $manifest['backups'][] = ['database' => $target['database'], 'bytes' => filesize($path), 'sha256' => hash_file('sha256', $path)];
}

foreach ($tenants as $tenant) {
    $service->switchToTenant($tenant);
    foreach (['employees', 'users', 'attendances', 'payrolls', 'salary_slips', 'leave_requests'] as $table) {
        $columns = DB::connection('tenant')->getSchemaBuilder()->getColumnListing($table);
        $rows = DB::connection('tenant')->table($table)->select($columns)->orderBy('id')->get();
        $manifest['tenant_evidence'][$tenant->id][$table] = ['columns' => $columns, 'count' => $rows->count(), 'sha256' => hash('sha256', $rows->toJson())];
    }
}
$service->switchToLandlord();
$centralBefore = [];
foreach (['subscriptions', 'plan_prices', 'invoices'] as $table) {
    $centralBefore[$table] = DB::connection('landlord')->table($table)->get()->map(fn ($row) => (array) $row)->all();
}
File::put($directory.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
if (Artisan::call('migrate', ['--database' => 'landlord', '--path' => 'database/migrations/landlord/2026_10_17_120000_add_manual_subscription_billing.php', '--force' => true]) !== 0) {
    throw new RuntimeException('Landlord migration failed. Backups and manifest were preserved.');
}
foreach ($centralBefore as $table => $rows) {
    foreach ($rows as $row) {
        $after = (array) DB::connection('landlord')->table($table)->where('id', $row['id'])->first();
        foreach ($row as $column => $value) {
            $moneyColumn = in_array($column, ['price_monthly', 'price_yearly', 'per_user_monthly', 'per_user_yearly', 'amount'], true);
            $equal = $moneyColumn && $value !== null ? BigDecimal::of((string) $value)->isEqualTo((string) $after[$column]) : $value === $after[$column];
            if (! $equal) {
                throw new RuntimeException('Central historical record mismatch after migration. Inspect the saved backups.');
            }
        }
    }
}
$migrated = [];
try {
    foreach ($tenants as $tenant) {
        if ($service->runTenantMigrations($tenant) !== 0) {
            throw new RuntimeException('A tenant migration failed. Backups were preserved.');
        }
        foreach ($manifest['tenant_evidence'][$tenant->id] as $table => $before) {
            $rows = DB::connection('tenant')->table($table)->select($before['columns'])->orderBy('id')->get();
            if ($rows->count() !== $before['count'] || hash('sha256', $rows->toJson()) !== $before['sha256']) {
                throw new RuntimeException('Tenant historical record mismatch. Inspect the saved backups.');
            }
        }
        $migrated[] = $tenant->slug;
    }
} finally {
    $service->switchToLandlord();
}
$manifest['migrated_workspaces'] = $migrated;
$manifest['historical_records_verified'] = true;
File::put($directory.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode(['result' => 'migrated', 'workspaces' => count($migrated), 'historical_records_verified' => true, 'backup_directory' => $directory,
    'country_settings_count' => DB::connection('landlord')->table('billing_country_settings')->count()], JSON_THROW_ON_ERROR).PHP_EOL;
