<?php

declare(strict_types=1);

use App\Models\Landlord\BillingCountrySetting;
use App\Models\Landlord\BillingEvent;
use App\Models\Landlord\Country;
use App\Models\Landlord\LandlordUser;
use App\Models\Landlord\Plan;
use App\Models\Landlord\PlanPrice;
use App\Models\Landlord\Subscription;
use App\Models\Landlord\SubscriptionChange;
use App\Models\Landlord\SubscriptionPayment;
use App\Models\Landlord\SubscriptionPaymentSubmission;
use App\Models\Landlord\SubscriptionPeriod;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\User;
use App\Services\Landlord\PlanAvailabilityService;
use App\Services\Landlord\SubscriptionBillingService;
use App\Services\Tenant\AdministrationAccountService;
use App\Services\Tenant\LicensedUserUsage;
use App\Services\TenantService;
use Carbon\Carbon;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.landlord.driver') !== 'mysql' || config('database.connections.tenant.driver') !== 'mysql') {
    throw new RuntimeException('This isolated integration validation requires the configured MySQL client.');
}
$options = getopt('', ['worker:', 'central:', 'tenant:', 'submission:', 'name:', 'now:']);
$worker = $options['worker'] ?? null;
$token = strtolower(bin2hex(random_bytes(4)));
$central = $options['central'] ?? 'hrms_billing_validation_central_'.$token;
$tenantDatabase = $options['tenant'] ?? 'hrms_billing_validation_tenant_'.$token;
foreach ([$central, $tenantDatabase] as $database) {
    if (! preg_match('/^hrms_billing_validation_(central|tenant)_[a-f0-9]{8}$/D', $database)) {
        throw new RuntimeException('Refusing a database outside the explicitly disposable billing validation namespace.');
    }
}
$server = DB::connection('landlord')->getPdo();
$created = [];
if (! $worker) {
    $server->exec('CREATE DATABASE `'.$central.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $created[] = $central;
}
config(['database.connections.landlord.database' => $central]);
DB::purge('landlord');
DB::setDefaultConnection('landlord');
$app['env'] = 'testing';
Carbon::setTestNow(Carbon::parse($options['now'] ?? '2026-01-31 00:00:00', 'UTC'));

if ($worker) {
    try {
        $tenant = Tenant::where('database_name', $tenantDatabase)->firstOrFail();
        resolve(TenantService::class)->switchToTenant($tenant);
        $admin = User::whereHas('role', fn ($q) => $q->where('name', 'Company Admin'))->firstOrFail();
        auth('web')->setUser($admin);
        if ($worker === 'create') {
            resolve(AdministrationAccountService::class)->save(['name' => 'Fictional '.$options['name'], 'email' => $options['name'].'@isolated.test', 'role_id' => $admin->role_id,
                'is_active' => true, 'password' => 'Fictional-password-123']);
        } elseif ($worker === 'review') {
            resolve(SubscriptionBillingService::class)->review(SubscriptionPaymentSubmission::findOrFail($options['submission']), true, 'Isolated MySQL review', LandlordUser::firstOrFail()->id);
        } else {
            throw new RuntimeException('Unknown isolated worker.');
        }
        echo json_encode(['result' => 'accepted']).PHP_EOL;
    } catch (InvalidArgumentException $exception) {
        echo json_encode(['result' => 'denied', 'reason' => $exception->getMessage()]).PHP_EOL;
    }
    exit(0);
}

$checks = [];
$check = function (bool $condition, string $name) use (&$checks): void {
    if (! $condition) {
        throw new RuntimeException('Failed isolated MySQL check: '.$name);
    }
    $checks[] = $name;
};
$race = function (array $actions) use ($central, $tenantDatabase): array {
    $processes = [];
    foreach ($actions as $action) {
        $arguments = [PHP_BINARY, __FILE__, '--central='.$central, '--tenant='.$tenantDatabase, '--now='.now('UTC')->toISOString()];
        foreach ($action as $key => $value) {
            $arguments[] = '--'.$key.'='.$value;
        }
        $process = new Process($arguments, base_path(), timeout: 60);
        $process->start();
        $processes[] = $process;
    }
    $results = [];
    foreach ($processes as $process) {
        $process->wait();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('Isolated concurrency worker failed: '.$process->getErrorOutput());
        }
        $results[] = json_decode(trim($process->getOutput()), true, flags: JSON_THROW_ON_ERROR);
    }

    return $results;
};
try {
    $check(Artisan::call('migrate', ['--database' => 'landlord', '--path' => 'database/migrations/landlord', '--force' => true]) === 0, 'landlord MySQL migrations');
    $check(Artisan::call('db:seed', ['--database' => 'landlord', '--class' => 'Database\\Seeders\\LandlordDatabaseSeeder', '--force' => true]) === 0, 'isolated catalogue seed');
    $country = Country::where('code', 'BH')->firstOrFail();
    $price = PlanPrice::create(['plan_id' => 1, 'country_id' => $country->id, 'currency' => 'BHD', 'per_user_monthly' => '1.005', 'per_user_yearly' => '10.555', 'price_monthly' => 0, 'price_yearly' => 0, 'trial_days' => 14, 'is_active' => true]);
    $tenant = Tenant::create(['company_name' => 'ISOLATED FICTIONAL BILLING TEST', 'slug' => 'isolated-billing-test', 'database_name' => $tenantDatabase,
        'contact_email' => 'admin@isolated.test', 'country' => 'Bahrain', 'currency' => 'BHD', 'timezone' => 'Asia/Bahrain', 'status' => 'active']);
    Subscription::create(['tenant_id' => $tenant->id, 'plan_id' => 1, 'plan_price_id' => $price->id, 'allocated_users' => 2, 'billing_currency' => 'BHD',
        'per_user_monthly' => '1.005', 'per_user_yearly' => '10.555', 'status' => 'trialing', 'starts_at' => now(), 'trial_ends_at' => now()->addDays(14)]);
    // This name was checked above and is new in this isolated run.
    $server->exec('CREATE DATABASE `'.$tenantDatabase.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $created[] = $tenantDatabase;
    resolve(TenantService::class)->provisionTenant($tenant);
    resolve(TenantService::class)->switchToTenant($tenant);
    $admin = User::firstOrFail();
    auth('web')->setUser($admin);
    BillingCountrySetting::create(['country_id' => $country->id, 'live_enabled' => true, 'prices_confirmed' => true, 'pilot_verified_at' => now(),
        'bank_details' => ['beneficiary' => 'FICTIONAL NEVER PAY', 'account' => 'NO-REAL-ACCOUNT'],
        'tax_profile' => ['name' => 'FICTIONAL TEST TAX', 'seller_name' => 'FICTIONAL TEST SELLER', 'rate_basis_points' => 1000]]);
    $billing = resolve(SubscriptionBillingService::class);
    $quote = fn (array $data = []) => $billing->prepare($tenant, array_replace(['request_key' => (string) Str::uuid(), 'purpose' => 'renew', 'quantity' => 2,
        'billing_cycle' => 'monthly', 'plan_price_id' => $price->id, 'is_test' => false], $data), $admin->id);
    $pay = fn ($invoice) => $billing->submit($invoice, ['method' => 'bank', 'reference' => 'FICTIONAL-'.Str::uuid(), 'amount' => $invoice->amount,
        'currency' => 'BHD', 'payment_date' => now()->toDateString()], $admin->id, null);
    $invoice = $quote();
    $submission = $pay($invoice);
    $check($invoice->fresh()->amount === '2.010', 'MySQL preserves BHD three-place totals');
    $race([['worker' => 'review', 'submission' => $submission->id], ['worker' => 'review', 'submission' => $submission->id]]);
    $check(SubscriptionPayment::count() === 1 && SubscriptionPeriod::count() === 1, 'concurrent approval applies once');
    $results = $race([['worker' => 'create', 'name' => 'capacity-one'], ['worker' => 'create', 'name' => 'capacity-two']]);
    $check(count(array_filter($results, fn ($result) => $result['result'] === 'accepted')) === 1 && resolve(LicensedUserUsage::class)->current() === 2, 'concurrent account activation cannot exceed capacity');
    Carbon::setTestNow(Carbon::parse('2026-02-14 00:00:00', 'UTC'));
    $addition = $quote(['purpose' => 'add', 'quantity' => 1]);
    $check($addition->fresh()->amount === '0.503', 'BHD proration rounds once in MySQL');
    $billing->review($pay($addition), true, 'Isolated proration verification', LandlordUser::firstOrFail()->id);
    $check($tenant->subscription->fresh()->allocated_users === 3, 'verified addition updates allocation');
    $billing->schedule($tenant, ['kind' => 'reduce', 'quantity' => 2], $admin->id);
    $reduction = $quote(['quantity' => 2]);
    $reductionSubmission = $pay($reduction);
    $race([['worker' => 'review', 'submission' => $reductionSubmission->id], ['worker' => 'create', 'name' => 'capacity-reduction-race']]);
    $usage = resolve(LicensedUserUsage::class)->current();
    $futureCapacity = SubscriptionPeriod::where('subscription_id', $tenant->subscription->id)->min('quantity');
    $check($usage <= $futureCapacity, 'concurrent paid reduction and activation retain capacity invariant');
    foreach (SubscriptionChange::where('status', 'pending')->get() as $change) {
        $billing->cancelChange($tenant, $change);
    }
    $availability = resolve(PlanAvailabilityService::class);
    $subscriptionBefore = $tenant->subscription->fresh()->getAttributes();
    $availability->setAvailability(Plan::findOrFail(1), false);
    $availability->setAvailability(Plan::findOrFail(1), false);
    $check($tenant->subscription->fresh()->getAttributes() === $subscriptionBefore
        && BillingEvent::where('kind', 'plan_availability_changed')->count() === 1, 'disabling is idempotent and preserves existing MySQL agreement');
    $quantity = $tenant->subscription->fresh()->allocated_users;
    $renewal = $quote(['quantity' => $quantity]);
    $check($renewal->billing_snapshot['unit_minor'] === 1005, 'disabled current plan can renew at saved BHD rate');
    $target = PlanPrice::create(['plan_id' => 2, 'country_id' => $country->id, 'currency' => 'BHD',
        'per_user_monthly' => '2.005', 'per_user_yearly' => '20.555', 'price_monthly' => 0, 'price_yearly' => 0,
        'trial_days' => 14, 'is_active' => true]);
    $targetInvoice = $quote(['quantity' => $quantity, 'plan_price_id' => $target->id]);
    $targetSubmission = $pay($targetInvoice);
    $availability->setAvailability(Plan::findOrFail(2), false);
    $denied = false;
    try {
        $billing->review($targetSubmission, true, 'Fictional stale target', LandlordUser::firstOrFail()->id);
    } catch (InvalidArgumentException) {
        $denied = true;
    }
    $check($denied && $targetSubmission->fresh()->status === 'pending'
        && $tenant->subscription->fresh()->getAttributes() === $subscriptionBefore, 'disabled target blocks stale MySQL payment approval without entitlement changes');
    config(['app.timezone' => 'Asia/Bahrain']);
    date_default_timezone_set('Asia/Bahrain');
    $check($tenant->subscription->fresh()->expires_at->timezoneName === 'UTC', 'central billing timestamps retain UTC across tenant timezone');
    echo json_encode(['result' => 'passed', 'checks' => $checks, 'disposable_databases' => $created], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    DB::purge('tenant');
    DB::purge('landlord');
    foreach (array_reverse($created) as $database) {
        // Drop only the two exact, validated names created by this invocation.
        $server->exec('DROP DATABASE `'.$database.'`');
    }
}
