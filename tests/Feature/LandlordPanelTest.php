<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\LeadSource;
use App\Models\Landlord\BillingEvent;
use App\Models\Landlord\Country;
use App\Models\Landlord\LandlordUser;
use App\Models\Landlord\Plan;
use App\Models\Landlord\PlanPrice;
use App\Models\Landlord\Subscription;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Employee;
use App\Services\Landlord\PlanAvailabilityService;
use App\Services\Landlord\TenantLifecycleService;
use App\Services\TenantService;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LandlordPanelTest extends TestCase
{
    private LandlordUser $administrator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->administrator = LandlordUser::on('landlord')
            ->where('email', 'admin@hrms.test')
            ->firstOrFail();

        $uae = Country::on('landlord')->where('code', 'AE')->firstOrFail();
        $india = Country::on('landlord')->where('code', 'IN')->firstOrFail();
        $amounts = [
            'starter' => [29, 290, 10, 999, 9990, 14],
            'professional' => [79, 790, 21, 1999, 19990, 14],
            'enterprise' => [199, 1990, 30, 3999, 39990, 14],
        ];

        foreach (Plan::on('landlord')->get() as $plan) {
            [$uaeMonthly, $uaeYearly, $uaeTrialDays, $indiaMonthly, $indiaYearly, $indiaTrialDays] = $amounts[$plan->slug];
            $this->configurePrice($plan, $uae, 'USD', $uaeMonthly, $uaeYearly, $uaeTrialDays);
            $this->configurePrice($plan, $india, 'INR', $indiaMonthly, $indiaYearly, $indiaTrialDays);
        }
    }

    public function test_public_home_redirects_without_exposing_database_diagnostics(): void
    {
        $this->get('http://127.0.0.1:8000/')
            ->assertRedirect(route('landlord.login'));

        $this->get('http://127.0.0.1:8000/landlord/dashboard')
            ->assertRedirect(route('landlord.login'));
    }

    public function test_only_active_super_admin_accounts_can_sign_in(): void
    {
        $this->get('http://127.0.0.1:8000/landlord/login')
            ->assertOk()
            ->assertSeeText('Show password')
            ->assertSee('id="showPassword"', false);

        LandlordUser::on('landlord')->create([
            'name' => 'Support Operator',
            'email' => 'support@hrms.test',
            'password' => 'StrongPass@123',
            'role' => 'support',
            'is_active' => true,
        ]);

        $this->post('http://127.0.0.1:8000/landlord/login', [
            'email' => 'support@hrms.test',
            'password' => 'StrongPass@123',
        ])->assertSessionHasErrors('email');

        $this->assertFalse(Auth::guard('landlord')->check());
    }

    public function test_super_admin_pages_render_and_non_admin_role_is_forbidden(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $tenant = $this->createTenantWithSubscription('screens-co', 'active');

        $this->get('http://127.0.0.1:8000/landlord/dashboard')
            ->assertOk()
            ->assertSee('Platform Overview');
        $this->get('http://127.0.0.1:8000/landlord/tenants')
            ->assertOk()
            ->assertDontSee('option value="terminated"', false);
        $this->get('http://127.0.0.1:8000/landlord/tenants/create')
            ->assertOk()
            ->assertSeeText('Primary contact person')
            ->assertSeeText('Designation')
            ->assertSeeText('Additional trial days')
            ->assertSee('name="additional_trial_days"', false)
            ->assertSeeText('Contact number')
            ->assertSeeText('Customer acquisition')
            ->assertSeeText('Digital marketing')
            ->assertSeeText('Referral')
            ->assertSeeText('Sales executive')
            ->assertSeeText('Company country')
            ->assertSeeText('Country-specific plan')
            ->assertSeeText('Automatically created from the company name.')
            ->assertSee('generateSubdomain', false)
            ->assertSeeText('Confirm company setup')
            ->assertSeeText('Review the protected workspace details carefully.')
            ->assertSee('id="confirmCompanyModal"', false)
            ->assertSee('id="confirmCreateCompanyButton"', false)
            ->assertSee('data-required-field-standard', false)
            ->assertSee('required-field-marker', false);
        $this->get("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}")
            ->assertOk()
            ->assertSee('Manage Subscription')
            ->assertSeeText('Reason for suspension')
            ->assertSee('name="suspension_reason"', false)
            ->assertSeeText('Cancellation reason')
            ->assertSee('name="cancellation_reason"', false)
            ->assertSeeText('Company domain')
            ->assertSeeText('screens-co.localhost')
            ->assertSeeText('Edit company details')
            ->assertSeeText('Company lifecycle log');
        $this->get("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}/edit")
            ->assertOk()
            ->assertSeeText('Protected workspace settings')
            ->assertSeeText('Reset Company Admin password')
            ->assertSee('name="admin_password"', false)
            ->assertSeeText('Company and Admin email')
            ->assertSee('name="company_name"', false)
            ->assertDontSee('name="slug"', false)
            ->assertDontSee('name="country"', false)
            ->assertDontSee('name="status"', false);
        $this->get('http://127.0.0.1:8000/landlord/plans')
            ->assertOk()
            ->assertSeeText('Plans & country pricing');

        $supportUser = LandlordUser::on('landlord')->create([
            'name' => 'Support Operator',
            'email' => 'operator@hrms.test',
            'password' => 'StrongPass@123',
            'role' => 'support',
            'is_active' => true,
        ]);
        Auth::guard('landlord')->logout();
        $this->actingAs($supportUser, 'landlord');

        $this->get('http://127.0.0.1:8000/landlord/dashboard')->assertForbidden();
    }

    public function test_pending_registration_does_not_start_trial_before_approval(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::on('landlord')->where('slug', 'starter')->firstOrFail();

        $response = $this->post('http://127.0.0.1:8000/landlord/tenants', $this->tenantPayload($plan));

        $tenant = Tenant::on('landlord')->where('slug', 'quality-co')->firstOrFail();
        $subscription = $tenant->subscription;

        $response->assertRedirect(route('landlord.tenants.show', $tenant));
        $response->assertSessionHas('success');
        $this->assertSame('pending', $tenant->status);
        $this->assertSame('trialing', $subscription->status);
        $this->assertNull($subscription->starts_at);
        $this->assertNull($subscription->trial_ends_at);
        $this->assertNull($subscription->expires_at);
        $this->assertSame(0, $subscription->additional_trial_days);
        $this->assertNotNull($subscription->plan_price_id);
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->assertSame('USD', $subscription->billing_currency);
        $this->assertSame(1, $subscription->allocated_users);
        $this->assertSame('29.00', $subscription->per_user_monthly);
        $this->assertSame('29.00', $subscription->price_monthly);
        $this->assertSame('United Arab Emirates', $tenant->country);
        $this->assertSame('Asia/Dubai', $tenant->timezone);
        $this->assertSame('AED', $tenant->currency);
        $this->assertSame('Nadia Rahman', $tenant->contact_name);
        $this->assertSame('HR Manager', $tenant->contact_designation);
        $this->assertSame('+971 50 123 4567', $tenant->contact_phone);
        $this->assertSame(LeadSource::Referral, $tenant->lead_source);
        $this->assertSame('Existing customer referral', $tenant->lead_source_details);
        $this->assertSame(
            ['company_created'],
            $tenant->activityLogs()->orderBy('id')->pluck('event_type')->all()
        );

        $this->get('http://quality-co.localhost:8000/login')
            ->assertStatus(423)
            ->assertSee('Workspace awaiting approval');
    }

    public function test_company_filter_uses_bootstrap_pagination_without_oversized_svg_arrows(): void
    {
        $this->actingAs($this->administrator, 'landlord');

        foreach (range(1, 11) as $number) {
            $this->createTenantWithSubscription("active-filter-{$number}", 'active');
        }

        $this->get('http://127.0.0.1:8000/landlord/tenants?status=active')
            ->assertOk()
            ->assertSee('class="pagination"', false)
            ->assertDontSee('<svg', false);
    }

    public function test_auto_approval_provisions_database_and_starts_exact_trial_window(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::on('landlord')->where('slug', 'professional')->firstOrFail();

        $response = $this->post('http://127.0.0.1:8000/landlord/tenants', array_merge(
            $this->tenantPayload($plan, 'auto-co'),
            [
                'auto_approve' => '1',
                'additional_trial_days' => '9',
                'initial_admin_password' => 'StrongPass@123',
                'initial_admin_password_confirmation' => 'StrongPass@123',
            ]
        ));

        DB::setDefaultConnection('landlord');
        $tenant = Tenant::on('landlord')->where('slug', 'auto-co')->firstOrFail();
        $subscription = $tenant->subscription;

        $response->assertRedirect(route('landlord.tenants.show', $tenant));
        $this->assertSame('active', $tenant->status);
        $this->assertNotNull($tenant->approved_at);
        $this->assertSame('trialing', $subscription->status);
        $this->assertTrue($subscription->isValid());
        $this->assertSame(9, $subscription->additional_trial_days);
        $this->assertEquals(30, $subscription->starts_at->startOfDay()->diffInDays($subscription->trial_ends_at->startOfDay()));
        $this->assertEqualsCanonicalizing(
            ['company_created', 'workspace_activated', 'trial_started'],
            $tenant->activityLogs()->pluck('event_type')->all()
        );
        $this->assertTrue(File::exists(storage_path('framework/testing/tenants/hrms_tenant_auto_co.sqlite')));
        $this->assertSame('landlord', DB::getDefaultConnection());

        $tenantService = resolve(TenantService::class);
        $tenantService->switchToTenant($tenant);
        $this->assertSame('Nadia Rahman', DB::connection('tenant')->table('users')->where('email', 'admin@auto-co.test')->value('name'));
        $this->assertSame('Nadia', DB::connection('tenant')->table('employees')->where('email', 'admin@auto-co.test')->value('first_name'));
        $this->assertSame('Rahman', DB::connection('tenant')->table('employees')->where('email', 'admin@auto-co.test')->value('last_name'));
        $tenantService->switchToLandlord();

        $this->put("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}/admin-password", [
            'admin_password' => 'NewStrong@456',
            'admin_password_confirmation' => 'NewStrong@456',
        ])->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertSame('landlord', DB::getDefaultConnection());

        $tenantService->switchToTenant($tenant);
        $passwordHash = DB::connection('tenant')->table('users')->where('email', 'admin@auto-co.test')->value('password');
        $this->assertTrue(Hash::check('NewStrong@456', $passwordHash));
        $tenantService->switchToLandlord();
        $this->assertSame(1, $tenant->activityLogs()->where('event_type', 'company_admin_password_reset')->count());
    }

    public function test_additional_trial_days_must_be_a_valid_optional_whole_number(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::on('landlord')->where('slug', 'starter')->firstOrFail();

        $this->post('http://127.0.0.1:8000/landlord/tenants', array_merge(
            $this->tenantPayload($plan, 'invalid-extra-trial'),
            ['additional_trial_days' => '1.5']
        ))->assertSessionHasErrors('additional_trial_days');

        $this->assertFalse(Tenant::on('landlord')->where('slug', 'invalid-extra-trial')->exists());
    }

    public function test_failed_auto_provisioning_leaves_retryable_pending_record(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::on('landlord')->where('slug', 'starter')->firstOrFail();

        $tenantService = $this->mock(TenantService::class);
        $tenantService->shouldReceive('provisionTenant')
            ->once()
            ->andThrow(new \RuntimeException('Simulated provisioning failure'));
        $tenantService->shouldReceive('switchToLandlord')
            ->once();

        $response = $this->post('http://127.0.0.1:8000/landlord/tenants', array_merge(
            $this->tenantPayload($plan, 'failed-co'),
            [
                'auto_approve' => '1',
                'initial_admin_password' => 'StrongPass@123',
                'initial_admin_password_confirmation' => 'StrongPass@123',
            ]
        ));

        $tenant = Tenant::on('landlord')->where('slug', 'failed-co')->firstOrFail();
        $response->assertRedirect(route('landlord.tenants.show', $tenant));
        $response->assertSessionHas('error');
        $this->assertSame('pending', $tenant->status);
        $this->assertNull($tenant->approved_at);
        $this->assertNull($tenant->subscription->starts_at);
    }

    public function test_plan_metadata_is_read_only_in_v1(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::on('landlord')->where('slug', 'starter')->firstOrFail();
        $originalLimit = $plan->max_employees;

        $this->get('http://127.0.0.1:8000/landlord/plans')
            ->assertOk()
            ->assertDontSeeText('Edit plan details')
            ->assertSeeText('Edit pricing & trial');

        $this->put("http://127.0.0.1:8000/landlord/plans/{$plan->id}", [
            'max_employees' => -1,
        ])->assertNotFound();

        $this->assertSame($originalLimit, $plan->fresh()->max_employees);
    }

    public function test_expired_subscription_must_be_renewed_before_reactivation(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $tenant = $this->createTenantWithSubscription('renew-co', 'active');
        $tenantService = resolve(TenantService::class);
        $tenantService->provisionTenant($tenant, 'StrongPass@123');

        $this->post("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}/status", [
            'status' => 'suspended',
        ])->assertSessionHasErrors('suspension_reason');
        $this->assertSame('active', $tenant->fresh()->status);

        $this->post("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}/status", [
            'status' => 'suspended',
            'suspension_reason' => 'The customer requested a temporary access hold.',
        ])->assertSessionHasNoErrors();

        $tenant->subscription->update([
            'status' => 'expired',
            'expires_at' => now()->subDay(),
        ]);

        $this->post("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}/status", [
            'status' => 'active',
        ])->assertSessionHas('error');
        $this->assertSame('suspended', $tenant->fresh()->status);

        $plan = Plan::on('landlord')->where('slug', 'professional')->firstOrFail();
        $planPrice = $plan->prices()->whereHas('country', fn ($query) => $query->where('code', 'AE'))->firstOrFail();
        $this->put("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}/subscription", [
            'plan_price_id' => $planPrice->id,
            'status' => 'active',
            'starts_at' => now()->toDateString(),
            'expires_at' => now()->addYear()->toDateString(),
            'administrative_reason' => 'Fictional administrative extension for test',
        ])->assertSessionHasNoErrors();

        $this->post("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}/status", [
            'status' => 'active',
        ])->assertSessionHasNoErrors();

        $this->assertSame('active', $tenant->fresh()->status);
        $this->assertSame($plan->id, $tenant->subscription->fresh()->plan_id);
        $this->assertSame($planPrice->id, $tenant->subscription->fresh()->plan_price_id);
        $this->assertSame($planPrice->currency, $tenant->subscription->fresh()->billing_currency);
        $this->assertSame($planPrice->per_user_monthly, $tenant->subscription->fresh()->price_monthly);
        $this->assertSame(
            'Reason: The customer requested a temporary access hold.',
            $tenant->activityLogs()->where('event_type', 'company_suspended')->firstOrFail()->description
        );
        $this->get("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}")
            ->assertOk()
            ->assertSee('aria-label="Status changed from expired to active"', false)
            ->assertSeeText('Expired')
            ->assertSeeText('Active');
        $this->assertEqualsCanonicalizing(
            [
                'company_suspended',
                'subscription_period_ended',
                'plan_changed',
                'subscription_renewed',
                'company_reactivated',
            ],
            $tenant->activityLogs()->pluck('event_type')->all()
        );
        $tenantService->deleteTestingTenantDatabase($tenant);
        $tenantService->switchToLandlord();
    }

    public function test_cancelling_a_subscription_requires_and_records_a_reason(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $tenant = $this->createTenantWithSubscription('cancel-reason-co', 'active');
        $subscription = $tenant->subscription;
        $payload = [
            'plan_price_id' => $subscription->plan_price_id,
            'status' => 'cancelled',
            'starts_at' => $subscription->starts_at?->toDateString(),
            'expires_at' => $subscription->expires_at?->toDateString(),
        ];

        $this->put("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}/subscription", $payload)
            ->assertSessionHasErrors('cancellation_reason');
        $this->assertSame('active', $subscription->fresh()->status);

        $this->put("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}/subscription", $payload + [
            'cancellation_reason' => 'The customer requested permanent service closure.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $subscription->fresh()->status);
        $cancellation = $tenant->activityLogs()->where('event_type', 'subscription_cancelled')->firstOrFail();
        $this->assertSame('Reason: The customer requested permanent service closure.', $cancellation->description);
        $this->assertSame('The customer requested permanent service closure.', $cancellation->metadata['cancellation_reason']);
        $this->assertSame(0, $tenant->activityLogs()->where('event_type', 'subscription_updated')->count());
    }

    public function test_expired_workspace_shows_active_plans_with_their_single_catalogue_price(): void
    {
        $tenant = $this->createTenantWithSubscription('expired-plans-co', 'active');
        $tenant->update(['country' => 'India', 'currency' => 'INR']);
        $tenant->subscription->update([
            'status' => 'expired',
            'expires_at' => now()->subDay(),
        ]);

        $tenantService = resolve(TenantService::class);
        $tenantService->createDatabaseIfNotExists($tenant->database_name);

        try {
            $this->get('http://expired-plans-co.localhost:8000/workspace/expired')
                ->assertOk()
                ->assertSee('Choose a plan to continue')
                ->assertSee('Starter Plan')
                ->assertSee('Professional Plan')
                ->assertSee('Enterprise Plan')
                ->assertSee('INR 999.00')
                ->assertSee('Current plan')
                ->assertSee('This page does not collect payment.');
        } finally {
            $tenantService->deleteTestingTenantDatabase($tenant);
            $tenantService->switchToLandlord();
        }
    }

    public function test_expired_trial_redirects_tenant_routes_to_plan_selection(): void
    {
        $tenant = $this->createTenantWithSubscription('expired-trial-co', 'active');
        $tenant->subscription->update([
            'status' => 'trialing',
            'starts_at' => now()->subDays(15),
            'trial_ends_at' => now()->subMinute(),
            'expires_at' => null,
        ]);

        $tenantService = resolve(TenantService::class);
        $tenantService->createDatabaseIfNotExists($tenant->database_name);

        try {
            $this->get('http://expired-trial-co.localhost:8000/login')->assertOk()->assertSee('name="email"', false);

            $this->get('http://expired-trial-co.localhost:8000/workspace/expired')
                ->assertOk()
                ->assertSee('Choose a plan to continue');
        } finally {
            $tenantService->deleteTestingTenantDatabase($tenant);
            $tenantService->switchToLandlord();
        }
    }

    public function test_tenant_registration_saves_the_plan_price_snapshot(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::on('landlord')->where('slug', 'starter')->firstOrFail();
        $uae = Country::on('landlord')->where('code', 'AE')->firstOrFail();
        $planPrice = $this->configurePrice($plan, $uae, 'AED', 109, 1090, 17);

        $this->post('http://127.0.0.1:8000/landlord/tenants', $this->tenantPayload($plan, 'snapshot-co'))
            ->assertSessionHasNoErrors();

        $subscription = Tenant::on('landlord')->where('slug', 'snapshot-co')->firstOrFail()->subscription;
        $this->assertSame($planPrice->id, $subscription->plan_price_id);
        $this->assertSame('AED', $subscription->billing_currency);
        $this->assertSame('109.00', $subscription->price_monthly);

        $planPrice->update(['per_user_monthly' => 149]);
        $this->assertSame('109.00', $subscription->fresh()->price_monthly);
    }

    public function test_allocated_users_determine_totals_and_cannot_drop_below_active_employees(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::on('landlord')->where('slug', 'starter')->firstOrFail();
        $payload = $this->tenantPayload($plan, 'seat-billing-co') + [
            'auto_approve' => '1',
            'initial_admin_password' => 'StrongPass@123',
            'initial_admin_password_confirmation' => 'StrongPass@123',
        ];
        $payload['allocated_users'] = 7;

        $this->post('http://127.0.0.1:8000/landlord/tenants', $payload)->assertSessionHasNoErrors();
        $tenant = Tenant::on('landlord')->where('slug', 'seat-billing-co')->firstOrFail();
        $subscription = $tenant->subscription;
        $this->assertSame(7, $subscription->allocated_users);
        $this->assertSame('29.00', $subscription->per_user_monthly);
        $this->assertSame('203.00', $subscription->price_monthly);
        $this->assertSame('2030.00', $subscription->price_yearly);
        $subscription->planPrice->update(['per_user_monthly' => 49, 'per_user_yearly' => 490]);

        $tenantService = resolve(TenantService::class);
        $tenantService->switchToTenant($tenant);
        Employee::create([
            'employee_code' => 'EMP-0002',
            'first_name' => 'Another',
            'email' => 'another@seat-billing-co.test',
            'joining_date' => '2026-01-01',
            'employment_type' => 'full_time',
            'employment_status' => 'on_leave',
        ]);
        $tenantService->switchToLandlord();

        $subscriptionUpdate = [
            'plan_price_id' => $subscription->plan_price_id,
            'status' => 'active',
            'starts_at' => now()->toDateString(),
            'expires_at' => now()->addYear()->toDateString(),
            'administrative_reason' => 'Fictional administrative extension for test',
        ];
        $this->put("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}/subscription", $subscriptionUpdate + ['allocated_users' => 1])
            ->assertSessionHas('error');
        $this->assertSame(7, $subscription->fresh()->allocated_users);

        $this->put("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}/subscription", $subscriptionUpdate + ['allocated_users' => 3])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, $subscription->fresh()->allocated_users);
        $this->assertSame('29.00', $subscription->fresh()->per_user_monthly);
        $this->assertSame('87.00', $subscription->fresh()->price_monthly);
        $this->assertSame('870.00', $subscription->fresh()->price_yearly);
        $this->get("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}")
            ->assertOk()
            ->assertSeeText('Allocated users')
            ->assertSeeText('Available to create');

        $tenantService->deleteTestingTenantDatabase($tenant);
        $tenantService->switchToLandlord();
    }

    public function test_super_admin_maintains_one_price_per_country_and_plan(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::on('landlord')->where('slug', 'professional')->firstOrFail();
        $india = Country::on('landlord')->where('code', 'IN')->firstOrFail();

        $this->put("http://127.0.0.1:8000/landlord/plans/{$plan->id}/countries/{$india->id}/price", [
            'currency' => 'inr',
            'per_user_monthly' => 2499,
            'per_user_yearly' => 24990,
            'trial_days' => 45,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, PlanPrice::on('landlord')->where('plan_id', $plan->id)->where('country_id', $india->id)->count());
        $price = PlanPrice::on('landlord')->where('plan_id', $plan->id)->where('country_id', $india->id)->firstOrFail();
        $this->assertSame('INR', $price->currency);
        $this->assertSame('2499.00', $price->per_user_monthly);
        $this->assertSame(45, $price->trial_days);
    }

    public function test_company_creation_rejects_a_plan_price_from_another_country(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::on('landlord')->where('slug', 'starter')->firstOrFail();
        $india = Country::on('landlord')->where('code', 'IN')->firstOrFail();
        $payload = $this->tenantPayload($plan, 'mismatched-country');
        $payload['country_id'] = $india->id;

        $this->post('http://127.0.0.1:8000/landlord/tenants', $payload)
            ->assertSessionHasErrors('plan_price_id');

        $this->assertFalse(Tenant::on('landlord')->where('slug', 'mismatched-country')->exists());
    }

    public function test_company_logo_is_validated_and_stored(): void
    {
        Storage::fake('public');
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::on('landlord')->where('slug', 'starter')->firstOrFail();
        $payload = $this->tenantPayload($plan, 'logo-company');
        $payload['logo'] = UploadedFile::fake()->image('company-logo.png', 400, 400)->size(100);

        $this->post('http://127.0.0.1:8000/landlord/tenants', $payload)
            ->assertSessionHasNoErrors();

        $tenant = Tenant::on('landlord')->where('slug', 'logo-company')->firstOrFail();
        $this->assertNotNull($tenant->logo_path);
        Storage::disk('public')->assertExists($tenant->logo_path);

        $invalidPayload = $this->tenantPayload($plan, 'invalid-logo-company');
        $invalidPayload['logo'] = UploadedFile::fake()->create('company-logo.pdf', 100, 'application/pdf');

        $this->post('http://127.0.0.1:8000/landlord/tenants', $invalidPayload)
            ->assertSessionHasErrors('logo');
        $this->assertFalse(Tenant::on('landlord')->where('slug', 'invalid-logo-company')->exists());
    }

    public function test_controlled_company_edit_updates_safe_fields_and_protects_business_settings(): void
    {
        Storage::fake('public');
        $this->actingAs($this->administrator, 'landlord');
        $tenant = $this->createTenantWithSubscription('controlled-edit-co', 'active');
        $tenantService = resolve(TenantService::class);
        $tenantService->provisionTenant($tenant, 'StrongPass@123');
        $subscriptionId = $tenant->subscription->id;
        $originalDatabase = $tenant->database_name;
        $originalCountry = $tenant->country;
        $originalTimezone = $tenant->timezone;
        $originalCurrency = $tenant->currency;

        $this->put("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}", [
            'company_name' => 'Updated Company Name',
            'contact_name' => 'Anjali Nair',
            'contact_designation' => 'People Manager',
            'contact_email' => 'anjali@example.test',
            'contact_phone' => '+91 98765 43210',
            'lead_source' => LeadSource::DigitalMarketing->value,
            'lead_source_details' => 'Google Ads Kerala campaign',
            'logo' => UploadedFile::fake()->image('updated-logo.png', 600, 300)->size(100),
            'slug' => 'attempted-workspace-change',
            'database_name' => 'attempted_database_change',
            'country' => 'India',
            'timezone' => 'UTC',
            'currency' => 'INR',
            'status' => 'terminated',
            'plan_id' => 999,
        ])->assertRedirect(route('landlord.tenants.show', $tenant))
            ->assertSessionHas('success');

        $tenant->refresh();
        $this->assertSame('Updated Company Name', $tenant->company_name);
        $this->assertSame('Anjali Nair', $tenant->contact_name);
        $this->assertSame('People Manager', $tenant->contact_designation);
        $this->assertSame('anjali@example.test', $tenant->contact_email);
        $this->assertSame('+91 98765 43210', $tenant->contact_phone);
        $this->assertSame(LeadSource::DigitalMarketing, $tenant->lead_source);
        $this->assertSame('Google Ads Kerala campaign', $tenant->lead_source_details);
        $this->assertSame('controlled-edit-co', $tenant->slug);
        $this->assertSame($originalDatabase, $tenant->database_name);
        $this->assertSame($originalCountry, $tenant->country);
        $this->assertSame($originalTimezone, $tenant->timezone);
        $this->assertSame($originalCurrency, $tenant->currency);
        $this->assertSame('active', $tenant->status);
        $this->assertSame($subscriptionId, $tenant->subscription->id);
        $this->assertNotNull($tenant->logo_path);
        Storage::disk('public')->assertExists($tenant->logo_path);

        $tenantService->switchToTenant($tenant);
        $this->assertFalse(DB::connection('tenant')->table('users')->where('email', 'admin@controlled-edit-co.test')->exists());
        $this->assertSame(1, DB::connection('tenant')->table('users')->where('email', 'anjali@example.test')->count());
        $this->assertSame(1, DB::connection('tenant')->table('employees')->where('email', 'anjali@example.test')->count());
        $tenantService->switchToLandlord();
        $this->assertSame(1, $tenant->activityLogs()->where('event_type', 'company_admin_login_email_updated')->count());

        $storedLogo = $tenant->logo_path;
        $this->put("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}", [
            'company_name' => $tenant->company_name,
            'contact_name' => $tenant->contact_name,
            'contact_designation' => $tenant->contact_designation,
            'contact_email' => $tenant->contact_email,
            'contact_phone' => $tenant->contact_phone,
            'lead_source' => $tenant->lead_source->value,
            'lead_source_details' => $tenant->lead_source_details,
            'remove_logo' => '1',
        ])->assertRedirect(route('landlord.tenants.show', $tenant));

        $this->assertNull($tenant->fresh()->logo_path);
        Storage::disk('public')->assertMissing($storedLogo);
        $this->assertSame(2, $tenant->activityLogs()->where('event_type', 'company_details_updated')->count());
    }

    public function test_customer_source_details_are_required_for_attributed_leads(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::on('landlord')->where('slug', 'starter')->firstOrFail();
        $payload = $this->tenantPayload($plan, 'missing-source-details');
        $payload['lead_source'] = LeadSource::SalesExecutive->value;
        $payload['lead_source_details'] = '';

        $this->post('http://127.0.0.1:8000/landlord/tenants', $payload)
            ->assertSessionHasErrors('lead_source_details');

        $this->assertFalse(Tenant::on('landlord')->where('slug', 'missing-source-details')->exists());
    }

    public function test_subscription_validity_respects_trials_dates_and_past_due_grace(): void
    {
        $tenant = $this->createTenantWithSubscription('validity-co', 'active');
        $subscription = $tenant->subscription;

        $subscription->update([
            'status' => 'trialing',
            'trial_ends_at' => now()->subMinute(),
            'expires_at' => now()->addMonth(),
        ]);
        $this->assertFalse($subscription->fresh()->isValid());

        $subscription->update([
            'status' => 'past_due',
            'trial_ends_at' => null,
            'expires_at' => now()->addDay(),
        ]);
        $this->assertTrue($subscription->fresh()->isValid());
        $this->assertTrue(Subscription::on('landlord')->currentlyValid()->whereKey($subscription->id)->exists());

        $subscription->update(['expires_at' => now()->subMinute()]);
        $this->assertFalse($subscription->fresh()->isValid());
        $this->assertFalse(Subscription::on('landlord')->currentlyValid()->whereKey($subscription->id)->exists());
    }

    public function test_due_trial_end_is_recorded_once_by_command_and_company_page(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $tenant = $this->createTenantWithSubscription('trial-log-co', 'active');
        $tenant->subscription->update([
            'status' => 'trialing',
            'starts_at' => now()->subDays(5),
            'trial_ends_at' => now()->subMinute(),
            'expires_at' => null,
        ]);

        $this->artisan('subscriptions:record-lifecycle-events')->assertSuccessful();
        $this->get("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}")
            ->assertOk()
            ->assertSeeText('Trial ended');

        $this->assertSame(1, $tenant->activityLogs()->where('event_type', 'trial_ended')->count());
        $this->assertNull($tenant->activityLogs()->where('event_type', 'trial_ended')->firstOrFail()->actor_landlord_user_id);
    }

    /** @return array<string, mixed> */
    private function tenantPayload(Plan $plan, string $slug = 'quality-co'): array
    {
        $country = Country::on('landlord')->where('code', 'AE')->firstOrFail();
        $planPrice = PlanPrice::on('landlord')
            ->where('country_id', $country->id)
            ->where('plan_id', $plan->id)
            ->firstOrFail();

        return [
            'company_name' => 'Quality Company',
            'slug' => $slug,
            'contact_name' => 'Nadia Rahman',
            'contact_designation' => 'HR Manager',
            'contact_email' => "admin@{$slug}.test",
            'contact_phone' => '+971 50 123 4567',
            'lead_source' => LeadSource::Referral->value,
            'lead_source_details' => 'Existing customer referral',
            'country_id' => $country->id,
            'plan_price_id' => $planPrice->id,
            'allocated_users' => 1,
        ];
    }

    public function test_plan_availability_controls_preserve_existing_records_and_audit_once(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $tenant = $this->createTenantWithSubscription('protected-agreement', 'active');
        $plan = $tenant->subscription->plan;
        $subscriptionBefore = $tenant->subscription->getAttributes();
        $tenantBefore = $tenant->getAttributes();
        $pricesBefore = $plan->prices()->get()->map->getAttributes()->all();
        $country = Country::where('code', 'IN')->firstOrFail();
        $url = "http://127.0.0.1:8000/landlord/plans/{$plan->id}/availability";

        $this->put($url, ['is_active' => 0, 'country' => $country->id])
            ->assertRedirect(route('landlord.plans.index', ['country' => $country->id]))
            ->assertSessionHas('success');
        $this->put($url, ['is_active' => 0])->assertSessionHas('success');
        $this->assertFalse($plan->fresh()->is_active);
        $this->assertTrue($tenant->subscription->fresh()->isValid());
        $this->assertSame($subscriptionBefore, $tenant->subscription->fresh()->getAttributes());
        $this->assertSame($tenantBefore, $tenant->fresh()->getAttributes());
        $this->assertSame($pricesBefore, $plan->prices()->get()->map->getAttributes()->all());
        $event = BillingEvent::where('kind', 'plan_availability_changed')->sole();
        $this->assertSame($this->administrator->id, $event->details['landlord_user_id']);
        $this->assertSame($plan->id, $event->details['plan_id']);
        $this->assertFalse($event->details['is_active']);

        $this->get(route('landlord.plans.index', ['country' => $country->id]))->assertOk()
            ->assertSeeText('Disabled for new subscriptions')->assertSee('aria-checked="false"', false)
            ->assertSee('title="Enable '.$plan->name.'"', false)
            ->assertSeeText('Existing companies keep their access, agreed prices, licences and renewals.');
        $this->put($url, ['is_active' => 1])->assertSessionHas('success');
        $this->assertTrue($plan->fresh()->is_active);
        $this->assertSame(2, BillingEvent::where('kind', 'plan_availability_changed')->count());
    }

    public function test_plan_availability_requires_active_super_admin_and_valid_input(): void
    {
        $plan = Plan::firstOrFail();
        $url = "http://127.0.0.1:8000/landlord/plans/{$plan->id}/availability";
        $this->put($url, ['is_active' => 0])->assertRedirect(route('landlord.login'));
        $support = LandlordUser::create(['name' => 'Fictional Support', 'email' => 'availability-support@test.invalid',
            'password' => 'Test-password-123', 'role' => 'support', 'is_active' => true]);
        $this->actingAs($support, 'landlord')->put($url, ['is_active' => 0])->assertForbidden();
        $this->actingAs($this->administrator, 'landlord');
        $this->put($url, [])->assertSessionHasErrors('is_active');
        $this->put($url, ['is_active' => 'disabled'])->assertSessionHasErrors('is_active');
        $this->put($url, ['is_active' => 0, 'country' => 999999])->assertSessionHasErrors('country');
        $this->put('http://127.0.0.1:8000/landlord/plans/999999/availability', ['is_active' => 0])->assertNotFound();
        $this->administrator->update(['is_active' => false]);
        $this->put($url, ['is_active' => 0])->assertForbidden();
        $this->assertTrue($plan->fresh()->is_active);
        $this->assertSame(0, BillingEvent::where('kind', 'plan_availability_changed')->count());
    }

    public function test_failed_plan_availability_audit_rolls_back_the_state(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::firstOrFail();
        DB::connection('landlord')->statement("CREATE TRIGGER reject_availability_audit BEFORE INSERT ON billing_events BEGIN SELECT RAISE(FAIL, 'Isolated audit failure'); END");
        try {
            resolve(PlanAvailabilityService::class)->setAvailability($plan, false);
            $this->fail('Expected the isolated audit failure');
        } catch (QueryException) {
            $this->assertTrue($plan->fresh()->is_active);
            $this->assertSame(0, BillingEvent::where('kind', 'plan_availability_changed')->count());
        } finally {
            DB::connection('landlord')->statement('DROP TRIGGER reject_availability_audit');
        }
    }

    public function test_disabled_plan_cannot_be_used_for_new_company_even_with_direct_id(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::where('slug', 'starter')->firstOrFail();
        $payload = $this->tenantPayload($plan, 'disabled-new-company');
        resolve(PlanAvailabilityService::class)->setAvailability($plan, false);
        $this->post('http://127.0.0.1:8000/landlord/tenants', $payload)->assertSessionHasErrors('plan_price_id');
        $this->assertFalse(Tenant::where('slug', 'disabled-new-company')->exists());
        $this->expectException(\InvalidArgumentException::class);
        resolve(TenantLifecycleService::class)->register($payload, $this->administrator);
    }

    public function test_legacy_current_disabled_plan_can_renew_and_change_allocation_at_saved_rate(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $tenant = $this->createTenantWithSubscription('legacy-disabled-renewal', 'pending');
        $subscription = $tenant->subscription;
        resolve(PlanAvailabilityService::class)->setAvailability($subscription->plan, false);
        $subscription->planPrice->update(['per_user_monthly' => 999, 'per_user_yearly' => 9990]);
        $this->put("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}/subscription", [
            'plan_price_id' => $subscription->plan_price_id, 'allocated_users' => 2,
            'status' => 'active', 'starts_at' => $subscription->starts_at->toDateString(),
            'expires_at' => now()->addYear()->toDateString(), 'administrative_reason' => 'Fictional legacy renewal',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $subscription->refresh();
        $this->assertSame('29.00', $subscription->per_user_monthly);
        $this->assertSame('58.00', $subscription->price_monthly);
        $this->assertSame(2, $subscription->allocated_users);
        $this->assertFalse($subscription->plan->fresh()->is_active);
    }

    public function test_legacy_switch_into_disabled_plan_is_rejected(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $tenant = $this->createTenantWithSubscription('legacy-disabled-switch', 'pending');
        $target = Plan::where('slug', 'enterprise')->firstOrFail();
        $targetPrice = $target->prices()->whereHas('country', fn ($query) => $query->where('code', 'AE'))->firstOrFail();
        resolve(PlanAvailabilityService::class)->setAvailability($target, false);
        $before = $tenant->subscription->getAttributes();
        $this->put("http://127.0.0.1:8000/landlord/tenants/{$tenant->id}/subscription", [
            'plan_price_id' => $targetPrice->id, 'allocated_users' => 1, 'status' => 'active',
            'starts_at' => $tenant->subscription->starts_at->toDateString(),
            'expires_at' => $tenant->subscription->expires_at->toDateString(),
        ])->assertSessionHas('error');
        $this->assertSame($before, $tenant->subscription->fresh()->getAttributes());
    }

    public function test_disabled_plan_pricing_stays_editable_without_enabling_it(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::firstOrFail();
        $country = Country::where('code', 'IN')->firstOrFail();
        resolve(PlanAvailabilityService::class)->setAvailability($plan, false);
        $this->put(route('landlord.plans.country-price.update', [$plan, $country]), [
            'currency' => 'INR', 'per_user_monthly' => '82.00', 'per_user_yearly' => '820.00', 'trial_days' => 14,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertFalse($plan->fresh()->is_active);
        $this->assertSame('82.00', $plan->priceForCountry($country)->per_user_monthly);
    }

    public function test_all_disabled_plans_block_new_registration_but_show_existing_expired_plan(): void
    {
        $tenant = $this->createTenantWithSubscription('disabled-expired-company', 'active');
        $tenant->subscription->update(['status' => 'expired', 'expires_at' => now()->subDay()]);
        Plan::query()->update(['is_active' => false]);
        $this->actingAs($this->administrator, 'landlord')->get('http://127.0.0.1:8000/landlord/tenants/create')
            ->assertRedirect(route('landlord.plans.index'))->assertSessionHas('error');
        resolve(TenantService::class)->createDatabaseIfNotExists($tenant->database_name);
        $this->get('http://disabled-expired-company.localhost:8000/workspace/expired')->assertOk()
            ->assertSeeText('Starter Plan')->assertSeeText('Your existing agreement can still be renewed.')
            ->assertDontSeeText('Professional Plan')->assertDontSeeText('Enterprise Plan');
    }

    public function test_render_plan_availability_for_visual_qa(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $this->createTenantWithSubscription('fictional-plan-style', 'active');
        Plan::whereIn('slug', ['starter', 'enterprise'])->update(['is_active' => false]);
        $country = Country::where('code', 'AE')->firstOrFail();
        $response = $this->get(route('landlord.plans.index', ['country' => $country->id]))->assertOk()
            ->assertSeeText('Disabled for new subscriptions')->assertSee('role="switch"', false)
            ->assertSee('aria-checked="false"', false)->assertSee('aria-checked="true"', false)
            ->assertDontSeeText('Disable plan')->assertDontSeeText('Enable plan');
        $directory = storage_path('framework/testing/plan-availability-previews');
        File::ensureDirectoryExists($directory);
        $html = preg_replace('/action="[^"]*"/', 'action="#"', $response->getContent());
        $html = preg_replace('/href="http:\/\/[^\"]*"/', 'href="#"', $html);
        $html = str_replace('<body>', '<body><div class="alert alert-warning rounded-0 text-center mb-0">Visual QA — fictional isolated data. Submissions are disabled.</div>', $html);
        $html = str_replace('</body>', '<script>document.addEventListener("submit", function(event) { event.preventDefault(); });</script></body>', $html);
        file_put_contents($directory.'/plans.html', $html);
    }

    public function test_new_company_freezes_plan_features_at_registration(): void
    {
        $this->actingAs($this->administrator, 'landlord');
        $plan = Plan::where('slug', 'starter')->firstOrFail();
        $this->post('http://127.0.0.1:8000/landlord/tenants', $this->tenantPayload($plan, 'new-feature-agreement'))->assertSessionHas('success');
        $tenant = Tenant::where('slug', 'new-feature-agreement')->firstOrFail();
        $saved = $tenant->subscription->feature_snapshot;
        $this->assertTrue($saved['employee_management']);
        $this->assertFalse($saved['payroll_processing']);
        $plan->update(['features' => ['employee_management' => false, 'payroll_processing' => true]]);
        $this->assertSame($saved, $tenant->subscription->fresh()->feature_snapshot);
    }

    private function createTenantWithSubscription(string $slug, string $status): Tenant
    {
        $plan = Plan::on('landlord')->where('slug', 'starter')->firstOrFail();
        $planPrice = $plan->prices()->whereHas('country', fn ($query) => $query->where('code', 'AE'))->firstOrFail();
        $tenant = Tenant::on('landlord')->create([
            'company_name' => 'Renew Company',
            'slug' => $slug,
            'database_name' => 'hrms_tenant_'.str_replace('-', '_', $slug),
            'contact_email' => "admin@{$slug}.test",
            'country' => 'United Arab Emirates',
            'timezone' => 'Asia/Dubai',
            'currency' => 'AED',
            'status' => $status,
            'approved_by' => $this->administrator->id,
            'approved_at' => now(),
        ]);

        Subscription::on('landlord')->create([
            'tenant_id' => $tenant->id,
            'plan_id' => $plan->id,
            'plan_price_id' => $planPrice->id,
            'billing_currency' => $planPrice->currency,
            'allocated_users' => 1,
            'per_user_monthly' => $planPrice->per_user_monthly,
            'per_user_yearly' => $planPrice->per_user_yearly,
            'price_monthly' => $planPrice->per_user_monthly,
            'price_yearly' => $planPrice->per_user_yearly,
            'status' => 'active',
            'starts_at' => now()->subMonth(),
            'expires_at' => now()->addMonth(),
        ]);

        return $tenant->fresh('subscription');
    }

    private function configurePrice(Plan $plan, Country $country, string $currency, float|int $monthly, float|int $yearly, int $trialDays): PlanPrice
    {
        return PlanPrice::on('landlord')->updateOrCreate(
            ['plan_id' => $plan->id, 'country_id' => $country->id],
            [
                'currency' => $currency,
                'price_monthly' => $monthly,
                'price_yearly' => $yearly,
                'per_user_monthly' => $monthly,
                'per_user_yearly' => $yearly,
                'trial_days' => $trialDays,
                'is_active' => true,
            ]
        );
    }
}
