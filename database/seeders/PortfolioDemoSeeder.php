<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Landlord\Plan;
use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Services\TenantService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PortfolioDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local') || ! config('portfolio.enabled')
            || config('database.connections.landlord.database') !== 'hrms_portfolio'
            || config('database.connections.tenant.driver') !== 'mysql'
            || ! in_array(config('database.connections.landlord.host'), ['127.0.0.1', 'localhost'], true)
            || ! in_array(config('database.connections.tenant.host'), ['127.0.0.1', 'localhost'], true)
            || config('database.connections.landlord.url')
            || config('database.connections.tenant.url')) {
            throw new RuntimeException('Use the dedicated local hrms_portfolio database and enable PORTFOLIO_DEMO.');
        }

        $password = config('portfolio.password');
        config(['demo.landlord_password' => $password]);
        $this->call(LandlordDatabaseSeeder::class);

        $tenant = DB::connection('landlord')->transaction(function (): Tenant {
            $plan = Plan::query()->where('slug', 'enterprise')->firstOrFail();
            $tenant = Tenant::query()->firstOrCreate(['slug' => 'demo'], [
                'company_name' => 'Northstar Demo Company',
                'domain' => 'demo.'.config('tenancy.base_domain'),
                'database_name' => 'hrms_portfolio_demo',
                'contact_name' => 'Demo Administrator',
                'contact_email' => 'company@example.test',
                'country' => 'United States',
                'currency' => 'USD',
                'timezone' => 'UTC',
                'status' => 'active',
                'approved_at' => now(),
            ]);

            if ($tenant->database_name !== 'hrms_portfolio_demo' || $tenant->contact_email !== 'company@example.test') {
                throw new RuntimeException('A different company is already using the demo workspace.');
            }

            Subscription::query()->firstOrCreate(['tenant_id' => $tenant->id], [
                'plan_id' => $plan->id,
                'status' => 'active',
                'starts_at' => now(),
                'allocated_users' => 10,
                'billing_currency' => 'USD',
                'feature_snapshot' => $plan->features,
            ]);

            return $tenant;
        });

        app(TenantService::class)->provisionTenant($tenant, $password);
    }
}
