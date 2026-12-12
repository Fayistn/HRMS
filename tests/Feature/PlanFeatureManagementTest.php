<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\BillingEvent;
use App\Models\Landlord\Country;
use App\Models\Landlord\Invoice;
use App\Models\Landlord\LandlordUser;
use App\Models\Landlord\Plan;
use App\Models\Landlord\PlanPrice;
use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Services\Landlord\PlanFeatureService;
use App\Support\PlanFeatures;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlanFeatureManagementTest extends TestCase
{
    private function administrator(): LandlordUser
    {
        return LandlordUser::where('email', 'admin@hrms.test')->firstOrFail();
    }

    private function payload(Plan $plan, array $overrides = []): array
    {
        return ['features' => array_replace(PlanFeatures::snapshot($plan->features), $overrides),
            'feature_version' => resolve(PlanFeatureService::class)->version($plan)];
    }

    public function test_editor_is_read_only_and_available_for_disabled_plans(): void
    {
        $this->actingAs($this->administrator(), 'landlord');
        $plan = Plan::where('slug', 'starter')->firstOrFail();
        $plan->update(['is_active' => false]);
        $before = $plan->fresh()->getAttributes();
        $country = Country::where('code', 'IN')->firstOrFail();

        $this->get(route('landlord.plans.index', ['country' => $country->id]))->assertOk()
            ->assertSeeText('Manage features');
        $response = $this->get(route('landlord.plans.features', [$plan, 'country' => $country->id]))->assertOk()
            ->assertSeeText('Existing subscribers keep their agreed features.')
            ->assertSeeText('This plan is disabled for new subscriptions.')
            ->assertSeeText('Save features');
        foreach (PlanFeatures::catalog() as $feature) {
            $response->assertSeeText($feature['label']);
        }
        $this->assertSame($before, $plan->fresh()->getAttributes());
        $this->assertSame(0, BillingEvent::count());
    }

    public function test_feature_updates_preserve_agreements_prices_availability_and_other_options(): void
    {
        $this->actingAs($this->administrator(), 'landlord');
        $plan = Plan::where('slug', 'starter')->firstOrFail();
        $plan->update(['is_active' => false, 'features' => $plan->features + ['future_saved_option' => true]]);
        $country = Country::where('code', 'IN')->firstOrFail();
        $price = PlanPrice::create(['plan_id' => $plan->id, 'country_id' => $country->id, 'currency' => 'INR',
            'per_user_monthly' => 100, 'per_user_yearly' => 1000, 'price_monthly' => 0, 'price_yearly' => 0, 'trial_days' => 14]);
        $tenant = Tenant::create(['company_name' => 'Fictional preserved company', 'slug' => 'feature-history',
            'database_name' => 'hrms_tenant_feature_history', 'contact_email' => 'admin@features.test', 'status' => 'active']);
        $subscription = Subscription::create(['tenant_id' => $tenant->id, 'plan_id' => $plan->id, 'plan_price_id' => $price->id,
            'status' => 'active', 'feature_snapshot' => ['employee_management' => true, 'payroll_processing' => true]]);
        $invoice = Invoice::create(['tenant_id' => $tenant->id, 'subscription_id' => $subscription->id,
            'invoice_number' => 'TEST-FEATURE-HISTORY', 'amount' => 100, 'currency' => 'INR', 'status' => 'unpaid',
            'billing_snapshot' => ['feature_snapshot' => ['payroll_processing' => true]]]);
        $before = [$subscription->fresh()->getAttributes(), $invoice->fresh()->getAttributes(), $price->fresh()->getAttributes()];
        $payload = $this->payload($plan, ['payroll_processing' => false, 'attendance_tracking' => false]);
        unset($payload['features']['future_saved_option']);
        $payload['country'] = $country->id;

        $this->put(route('landlord.plans.features.update', $plan), $payload)
            ->assertRedirect(route('landlord.plans.features', [$plan, 'country' => $country->id]))->assertSessionHas('success');
        $this->put(route('landlord.plans.features.update', $plan), $payload)->assertSessionHas('success');
        $saved = $plan->fresh();
        $this->assertFalse($saved->features['attendance_tracking']);
        $this->assertTrue($saved->features['future_saved_option']);
        $this->assertFalse($saved->is_active);
        $this->assertSame($before, [$subscription->fresh()->getAttributes(), $invoice->fresh()->getAttributes(), $price->fresh()->getAttributes()]);
        $event = BillingEvent::where('kind', 'plan_features_changed')->sole();
        $this->assertSame($this->administrator()->id, $event->details['landlord_user_id']);
        $this->assertSame($plan->id, $event->details['plan_id']);
        $this->assertTrue($event->details['previous_features']['attendance_tracking']);
        $this->assertFalse($event->details['features']['attendance_tracking']);
    }

    public function test_feature_editor_requires_active_super_admin(): void
    {
        $plan = Plan::firstOrFail();
        $url = route('landlord.plans.features', $plan);
        $this->get($url)->assertRedirect(route('landlord.login'));
        $this->put($url, $this->payload($plan))->assertRedirect(route('landlord.login'));
        $support = LandlordUser::create(['name' => 'Fictional support', 'email' => 'features-support@test.invalid',
            'password' => 'Fictional-password-123', 'role' => 'support', 'is_active' => true]);
        $this->actingAs($support, 'landlord')->get($url)->assertForbidden();
        $this->put($url, $this->payload($plan))->assertForbidden();
        $admin = $this->administrator();
        $admin->update(['is_active' => false]);
        $this->actingAs($admin, 'landlord')->get($url)->assertForbidden();
        $this->put($url, $this->payload($plan))->assertForbidden();
        $this->assertSame(0, BillingEvent::count());
    }

    public function test_unknown_missing_or_malformed_feature_values_are_rejected(): void
    {
        $this->actingAs($this->administrator(), 'landlord');
        $plan = Plan::firstOrFail();
        $url = route('landlord.plans.features.update', $plan);
        $before = $plan->features;
        $this->put($url, $this->payload($plan, ['legacy_access' => true]))->assertSessionHasErrors('features');
        $this->put($url, $this->payload($plan, ['payroll_processing' => 'yes']))->assertSessionHasErrors('features.payroll_processing');
        $this->put($url, ['features' => []])->assertSessionHasErrors(['features', 'feature_version']);
        $this->put($url, $this->payload($plan) + ['country' => 999999])->assertSessionHasErrors('country');
        $this->put('http://127.0.0.1:8000/landlord/plans/999999/features', $this->payload($plan))->assertNotFound();
        $this->assertSame($before, $plan->fresh()->features);
        $this->assertSame(0, BillingEvent::count());
    }

    public function test_stale_editor_does_not_overwrite_a_more_recent_change(): void
    {
        $this->actingAs($this->administrator(), 'landlord');
        $plan = Plan::firstOrFail();
        $oldPayload = $this->payload($plan, ['attendance_tracking' => false]);
        $this->put(route('landlord.plans.features.update', $plan), $this->payload($plan, ['payroll_processing' => true]))->assertSessionHas('success');
        $this->put(route('landlord.plans.features.update', $plan), $oldPayload)->assertSessionHasErrors('feature_version');
        $this->assertTrue($plan->fresh()->features['payroll_processing']);
        $this->assertTrue($plan->fresh()->features['attendance_tracking']);
        $this->assertSame(1, BillingEvent::count());
    }

    public function test_audit_failure_rolls_back_feature_changes(): void
    {
        $plan = Plan::firstOrFail();
        $before = $plan->features;
        DB::connection('landlord')->statement("CREATE TRIGGER reject_feature_audit BEFORE INSERT ON billing_events BEGIN SELECT RAISE(FAIL, 'Isolated audit failure'); END");
        try {
            resolve(PlanFeatureService::class)->update($plan, $this->payload($plan, ['payroll_processing' => true])['features'], resolve(PlanFeatureService::class)->version($plan));
            $this->fail('Expected the isolated audit failure');
        } catch (QueryException) {
            $this->assertSame($before, $plan->fresh()->features);
            $this->assertSame(0, BillingEvent::count());
        } finally {
            DB::connection('landlord')->statement('DROP TRIGGER reject_feature_audit');
        }
    }
}
