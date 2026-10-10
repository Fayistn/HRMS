<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\LandlordUser;
use App\Models\Landlord\Plan;
use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use Tests\TestCase;

class V1SuperAdminTest extends TestCase
{
    public function test_trial_extension_preserves_billing_snapshot_and_filters_follow_access_dates(): void
    {
        $this->actingAs(LandlordUser::firstOrFail(), 'landlord');
        $tenant = Tenant::create(['company_name' => 'Trial Example', 'slug' => 'trial-example', 'database_name' => 'hrms_tenant_trial_example', 'country' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata', 'status' => 'active', 'contact_email' => 'trial@example.test']);
        $plan = Plan::firstOrFail();
        $subscription = Subscription::create(['tenant_id' => $tenant->id, 'plan_id' => $plan->id, 'status' => 'trialing', 'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(2), 'billing_currency' => 'INR', 'price_monthly' => '1234.56', 'price_yearly' => '12345.60']);
        $this->get('/landlord/subscriptions?filter=expiring')->assertOk()->assertSee('Trial Example');
        $this->put('/landlord/tenants/'.$tenant->id.'/subscription', ['status' => 'trialing', 'starts_at' => now()->subDay()->toDateString(), 'trial_ends_at' => now()->addDays(40)->toDateString()])->assertSessionHas('success');
        $subscription->refresh();
        $this->assertSame(now()->addDays(40)->toDateString(), $subscription->trial_ends_at->toDateString());
        $this->assertSame('1234.56', $subscription->price_monthly);
        $this->assertSame('INR', $subscription->billing_currency);
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->get('/landlord/subscriptions?filter=expiring')->assertOk()->assertViewHas('tenants', fn ($tenants) => $tenants->isEmpty());
        $this->get('/landlord/subscriptions?filter=trialing')->assertOk()->assertSee('Trial Example');
        $subscription->update(['trial_ends_at' => now()->subHour()]);
        $this->get('/landlord/subscriptions?filter=needs_attention')->assertOk()->assertSee('Trial Example');
        $this->get('/landlord/dashboard')->assertOk()->assertSee('Companies')->assertDontSee('Pricing Plans');
    }

    public function test_subscription_list_is_not_public_and_rejects_support_role(): void
    {
        $this->get('/landlord/subscriptions')->assertRedirect();
        $admin = LandlordUser::firstOrFail();
        $admin->update(['role' => 'support']);
        $this->actingAs($admin, 'landlord')->get('/landlord/subscriptions')->assertForbidden();
    }

    public function test_expiring_subscriptions_can_be_sorted_by_access_end_date(): void
    {
        $this->actingAs(LandlordUser::firstOrFail(), 'landlord');
        $plan = Plan::firstOrFail();

        $laterTenant = Tenant::create([
            'company_name' => 'Later Trial Company',
            'slug' => 'later-trial-company',
            'database_name' => 'hrms_tenant_later_trial_company',
            'country' => 'India',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'status' => 'active',
            'contact_email' => 'later@example.test',
        ]);
        $earlierTenant = Tenant::create([
            'company_name' => 'Earlier Trial Company',
            'slug' => 'earlier-trial-company',
            'database_name' => 'hrms_tenant_earlier_trial_company',
            'country' => 'India',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'status' => 'active',
            'contact_email' => 'earlier@example.test',
        ]);

        Subscription::create([
            'tenant_id' => $laterTenant->id,
            'plan_id' => $plan->id,
            'status' => 'trialing',
            'starts_at' => now()->subDay(),
            'trial_ends_at' => now()->addDays(10),
        ]);
        Subscription::create([
            'tenant_id' => $earlierTenant->id,
            'plan_id' => $plan->id,
            'status' => 'trialing',
            'starts_at' => now()->subDay(),
            'trial_ends_at' => now()->addDays(2),
        ]);

        $this->get('/landlord/subscriptions?filter=expiring')
            ->assertOk()
            ->assertSeeText('Sort by Access ends')
            ->assertViewHas('sort', 'access_ends_asc')
            ->assertViewHas('tenants', function ($tenants): bool {
                $names = $tenants->getCollection()->pluck('company_name');

                return $names->search('Earlier Trial Company') < $names->search('Later Trial Company');
            });

        $this->get('/landlord/subscriptions?filter=expiring&sort=access_ends_desc')
            ->assertOk()
            ->assertViewHas('sort', 'access_ends_desc')
            ->assertViewHas('tenants', function ($tenants): bool {
                $names = $tenants->getCollection()->pluck('company_name');

                return $names->search('Later Trial Company') < $names->search('Earlier Trial Company');
            });
    }
}
