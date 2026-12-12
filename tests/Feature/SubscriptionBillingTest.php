<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Landlord\BillingCountrySetting;
use App\Models\Landlord\BillingEvent;
use App\Models\Landlord\Country;
use App\Models\Landlord\Invoice;
use App\Models\Landlord\LandlordUser;
use App\Models\Landlord\Plan;
use App\Models\Landlord\PlanPrice;
use App\Models\Landlord\Subscription;
use App\Models\Landlord\SubscriptionChange;
use App\Models\Landlord\SubscriptionPayment;
use App\Models\Landlord\SubscriptionPaymentSubmission;
use App\Models\Landlord\SubscriptionPeriod;
use App\Models\Landlord\Tenant;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveRequest;
use App\Models\Tenant\LeaveType;
use App\Models\Tenant\Permission;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Services\Landlord\BillingMaintenanceService;
use App\Services\Landlord\BillingSettingsService;
use App\Services\Landlord\PlanAvailabilityService;
use App\Services\Landlord\PlanFeatureService;
use App\Services\Landlord\SubscriptionBillingService;
use App\Services\Tenant\AdministrationAccountService;
use App\Services\Tenant\EmployeeCapacityService;
use App\Services\Tenant\EmployeeService;
use App\Services\Tenant\LeaveService;
use App\Services\Tenant\LicensedUserUsage;
use App\Services\Tenant\PayrollService;
use App\Services\TenantService;
use App\Support\PlanFeatures;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class SubscriptionBillingTest extends TestCase
{
    private Tenant $tenant;

    private User $admin;

    private PlanPrice $price;

    private Country $country;

    private SubscriptionBillingService $billing;

    private int $reviewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 1, 31)->startOfDay());
        $this->country = Country::where('code', 'IN')->firstOrFail();
        $this->tenant = Tenant::create(['slug' => 'billing-co', 'company_name' => 'Fictional Billing Company',
            'database_name' => 'hrms_tenant_billing_co', 'contact_email' => 'admin@billing.test',
            'status' => 'active', 'country' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata']);
        $this->price = PlanPrice::create(['plan_id' => 1, 'country_id' => $this->country->id, 'currency' => 'INR',
            'per_user_monthly' => '100.00', 'per_user_yearly' => '1000.00', 'price_monthly' => 0, 'price_yearly' => 0, 'trial_days' => 14, 'is_active' => true]);
        Subscription::create(['tenant_id' => $this->tenant->id, 'plan_id' => 1, 'plan_price_id' => $this->price->id,
            'billing_currency' => 'INR', 'per_user_monthly' => '100.00', 'per_user_yearly' => '1000.00', 'allocated_users' => 4,
            'status' => 'trialing', 'starts_at' => now(), 'trial_ends_at' => now()->addDays(14)]);
        resolve(TenantService::class)->provisionTenant($this->tenant);
        resolve(TenantService::class)->switchToTenant($this->tenant);
        $this->admin = User::firstOrFail();
        $this->reviewer = LandlordUser::where('email', 'admin@hrms.test')->value('id');
        $this->billing = resolve(SubscriptionBillingService::class);
        $this->actingAs($this->admin, 'web')->withSession(['authenticated_tenant_id' => $this->tenant->id]);
    }

    private function liveSettings(): BillingCountrySetting
    {
        return BillingCountrySetting::updateOrCreate(['country_id' => $this->country->id], [
            'live_enabled' => true, 'prices_confirmed' => true, 'pilot_verified_at' => now(),
            'bank_details' => ['beneficiary' => 'FICTIONAL TEST RECIPIENT', 'account' => 'TEST-NOT-A-REAL-ACCOUNT'],
            'tax_profile' => ['name' => 'Fictional test tax', 'seller_name' => 'TEST SELLER', 'rate_basis_points' => 1800],
        ]);
    }

    private function quote(array $overrides = []): Invoice
    {
        return $this->billing->prepare($this->tenant, array_replace(['request_key' => (string) Str::uuid(), 'purpose' => 'renew',
            'billing_cycle' => 'monthly', 'quantity' => 4, 'plan_price_id' => $this->price->id, 'is_test' => false], $overrides), $this->admin->id);
    }

    private function pay(Invoice $invoice, array $overrides = []): SubscriptionPaymentSubmission
    {
        return $this->billing->submit($invoice, array_replace(['method' => 'bank', 'reference' => 'FICTIONAL-'.Str::uuid(),
            'amount' => $invoice->amount, 'currency' => $invoice->currency, 'payment_date' => now()->toDateString()], $overrides), $this->admin->id, null);
    }

    private function activate(array $overrides = []): Invoice
    {
        $this->liveSettings();
        $invoice = $this->quote($overrides);
        $this->billing->review($this->pay($invoice), true, 'Isolated fictional verification', $this->reviewer);

        return $invoice->fresh();
    }

    public function test_test_requests_are_repeat_safe_and_never_change_entitlements(): void
    {
        $key = (string) Str::uuid();
        $before = $this->tenant->subscription->getAttributes();
        $invoice = $this->quote(['is_test' => true, 'request_key' => $key]);
        $this->assertSame($invoice->id, $this->quote(['is_test' => true, 'request_key' => $key])->id);
        $submission = $this->pay($invoice);
        $this->billing->review($submission, true, null, $this->reviewer);
        $this->billing->review($submission, true, null, $this->reviewer);
        $this->assertSame(1, SubscriptionPayment::count());
        $this->assertSame(0, SubscriptionPeriod::count());
        $this->assertSame($before, $this->tenant->subscription->fresh()->getAttributes());
        $this->assertNull($invoice->fresh()->applied_at);
    }

    public function test_missing_configuration_never_becomes_free_or_zero_tax(): void
    {
        $this->get('http://billing-co.localhost:8000/billing')->assertOk()->assertSeeText('Do not transfer money');
        $this->assertSame(0, BillingCountrySetting::count());
        try {
            $this->quote();
            $this->fail('Unconfigured live payment accepted');
        } catch (ValidationException) {
        }
        $this->price->update(['per_user_monthly' => null, 'per_user_yearly' => null]);
        $this->tenant->subscription()->update(['per_user_monthly' => null, 'per_user_yearly' => null]);
        $invoice = $this->quote(['is_test' => true, 'test_rate' => '1.00', 'quantity' => 1]);
        $this->assertSame('1.00', $invoice->amount);
        $this->assertNull($invoice->billing_snapshot['tax_amount']);
    }

    public function test_real_payment_reconciles_inclusive_tax_and_applies_once(): void
    {
        $invoice = $this->activate();
        $this->assertSame('400.00', $invoice->amount);
        $this->assertSame('338.98', $invoice->billing_snapshot['net_amount']);
        $this->assertSame('61.02', $invoice->billing_snapshot['tax_amount']);
        $subscription = $this->tenant->subscription->fresh();
        $this->assertSame(4, $subscription->allocated_users);
        $this->assertSame('2026-02-28', $subscription->expires_at->toDateString());
        $this->assertSame('2026-03-07', $subscription->grace_ends_at->toDateString());
        $this->assertTrue($subscription->isValid());
        $this->assertNotNull($invoice->applied_at);
        $this->get('http://billing-co.localhost:8000/billing/invoices/'.$invoice->id)->assertOk()->assertSeeText('Payment record');
    }

    public function test_bahrain_prices_keep_three_decimals_in_yearly_and_monthly_billing(): void
    {
        $this->country = Country::where('code', 'BH')->firstOrFail();
        $this->tenant->update(['country' => 'Bahrain', 'currency' => 'BHD', 'timezone' => 'Asia/Bahrain']);
        $this->price->update(['country_id' => $this->country->id, 'currency' => 'BHD', 'per_user_monthly' => '1.005', 'per_user_yearly' => '10.555']);
        $this->tenant->subscription()->update(['billing_currency' => 'BHD', 'per_user_monthly' => '1.005', 'per_user_yearly' => '10.555']);
        $invoice = $this->activate(['quantity' => 1, 'billing_cycle' => 'yearly']);
        $this->assertSame('10.555', $invoice->amount);
        $this->assertSame('1.005', $this->price->fresh()->per_user_monthly);
        $this->assertSame('2027-01-31', $this->tenant->subscription->fresh()->expires_at->toDateString());
        $this->assertSame('1.005', $this->tenant->subscription->fresh()->price_monthly);
    }

    public function test_proration_uses_actual_period_and_saved_rate(): void
    {
        $this->activate();
        $this->travelTo(now()->setDate(2026, 2, 14));
        $this->price->update(['per_user_monthly' => '999.00']);
        $invoice = $this->quote(['purpose' => 'add', 'quantity' => 1]);
        $this->assertSame('50.00', $invoice->amount);
        $expiry = $this->tenant->subscription->fresh()->expires_at->toISOString();
        $this->billing->review($this->pay($invoice), true, null, $this->reviewer);
        $this->assertSame(5, $this->tenant->subscription->fresh()->allocated_users);
        $this->assertSame($expiry, $this->tenant->subscription->fresh()->expires_at->toISOString());
        $this->assertSame('100.00', $invoice->billing_snapshot['monthly_rate']);
    }

    public function test_early_renewal_preserves_anchor_and_additions_cover_future_paid_period(): void
    {
        $original = $this->activate();
        $renewal = $this->quote();
        $this->assertSame('2026-03-31', substr($renewal->billing_snapshot['ends_at'], 0, 10));
        $this->billing->review($this->pay($renewal), true, null, $this->reviewer);
        $addition = $this->quote(['purpose' => 'add', 'quantity' => 1]);
        $this->assertSame('200.00', $addition->amount);
        $this->billing->review($this->pay($addition), true, null, $this->reviewer);
        $this->assertSame([5, 5], SubscriptionPeriod::orderBy('starts_at')->pluck('quantity')->all());
        $this->assertSame('400.00', $original->fresh()->amount);
        $this->assertSame('400.00', $renewal->fresh()->amount);
        $this->travelTo(now()->setDate(2026, 3, 1));
        resolve(BillingMaintenanceService::class)->run();
        $this->assertSame(5, $this->tenant->subscription->fresh()->allocated_users);
    }

    public function test_mismatched_payment_rolls_back_and_can_be_rejected_and_resubmitted(): void
    {
        $this->liveSettings();
        $invoice = $this->quote();
        $submission = $this->pay($invoice, ['amount' => '399.00']);
        try {
            $this->billing->review($submission, true, null, $this->reviewer);
            $this->fail('Mismatch accepted');
        } catch (InvalidArgumentException) {
        }
        $this->assertSame(0, SubscriptionPayment::count());
        $this->assertSame('pending', $submission->fresh()->status);
        $this->assertNull($this->tenant->subscription->fresh()->billing_managed_at);
        try {
            $this->billing->review($submission, false, '', $this->reviewer);
            $this->fail('Blank rejection accepted');
        } catch (InvalidArgumentException) {
        }
        $this->billing->review($submission, false, 'Amount mismatch', $this->reviewer);
        $this->billing->review($this->pay($invoice), true, null, $this->reviewer);
        $this->assertSame(1, SubscriptionPayment::count());
    }

    public function test_duplicate_references_cannot_be_reused_by_changing_payment_method(): void
    {
        $invoice = $this->activate();
        $reference = SubscriptionPaymentSubmission::where('invoice_id', $invoice->id)->value('reference');
        $next = $this->quote();
        $this->expectException(InvalidArgumentException::class);
        $this->pay($next, ['reference' => mb_strtolower($reference)]);
    }

    public function test_changed_agreement_invalidates_unpaid_request_without_allocating_licences(): void
    {
        $this->activate();
        $invoice = $this->quote(['purpose' => 'add', 'quantity' => 1]);
        $submission = $this->pay($invoice);
        $this->billing->schedule($this->tenant, ['kind' => 'cancel'], $this->admin->id);
        try {
            $this->billing->review($submission, true, null, $this->reviewer);
            $this->fail('Stale request accepted');
        } catch (InvalidArgumentException) {
        }
        $this->assertSame(4, $this->tenant->subscription->fresh()->allocated_users);
        $this->assertSame(1, SubscriptionPayment::count());
    }

    public function test_grace_boundaries_late_restart_and_trial_expiry(): void
    {
        $this->activate();
        $this->travelTo(now()->setDate(2026, 3, 6)->endOfDay());
        $this->assertTrue($this->tenant->subscription->fresh()->isValid());
        $this->assertSame(1, Subscription::currentlyValid()->count());
        $renewal = $this->quote();
        $this->assertSame('2026-02-28', substr($renewal->billing_snapshot['starts_at'], 0, 10));
        $this->travelTo(now()->setDate(2026, 3, 7)->startOfDay());
        $this->assertFalse($this->tenant->subscription->fresh()->isValid());
        $this->assertSame(0, Subscription::currentlyValid()->count());
        $this->billing->review($this->pay($renewal), true, null, $this->reviewer);
        $this->assertSame('2026-03-07', $this->tenant->subscription->fresh()->current_period_start->toDateString());
        $this->tenant->subscription()->update(['status' => 'trialing', 'trial_ends_at' => now()->subSecond()]);
        $this->assertFalse($this->tenant->subscription->fresh()->isValid());
    }

    public function test_reductions_require_usage_resolution_and_take_effect_after_paid_renewal(): void
    {
        $this->activate();
        $this->billing->schedule($this->tenant, ['kind' => 'reduce', 'quantity' => 1], $this->admin->id);
        $renewal = $this->quote(['quantity' => 1]);
        $this->billing->review($this->pay($renewal), true, null, $this->reviewer);
        $this->assertSame(4, $this->tenant->subscription->fresh()->allocated_users);
        try {
            resolve(EmployeeCapacityService::class)->assertCanCreate('active');
            $this->fail('Future paid reduction exceeded');
        } catch (InvalidArgumentException) {
        }
        $this->travelTo(now()->setDate(2026, 3, 1));
        resolve(BillingMaintenanceService::class)->run();
        $this->assertSame(1, $this->tenant->subscription->fresh()->allocated_users);
    }

    public function test_cancellation_and_maintenance_are_repeat_safe_without_automatic_collection(): void
    {
        $this->activate();
        $this->billing->schedule($this->tenant, ['kind' => 'cancel'], $this->admin->id);
        $this->travelTo(now()->setDate(2026, 2, 28));
        resolve(BillingMaintenanceService::class)->run();
        $this->assertTrue($this->tenant->subscription->fresh()->isValid());
        $this->assertSame('past_due', $this->tenant->subscription->fresh()->status);
        $this->travelTo(now()->setDate(2026, 3, 7));
        resolve(BillingMaintenanceService::class)->run();
        resolve(BillingMaintenanceService::class)->run();
        $this->assertSame('cancelled', $this->tenant->subscription->fresh()->status);
        $this->assertFalse($this->tenant->subscription->fresh()->isValid());
        $this->assertSame(1, SubscriptionPayment::count());
        $this->assertSame(1, SubscriptionChange::where('status', 'applied')->count());
    }

    public function test_usage_counts_employee_and_login_once_and_nonemployees_separately(): void
    {
        $usage = resolve(LicensedUserUsage::class);
        $this->assertSame(1, $usage->current());
        $role = Role::where('name', 'Company Admin')->firstOrFail();
        $account = resolve(AdministrationAccountService::class)->save(['name' => 'Named Accountant', 'email' => 'finance@billing.test', 'role_id' => $role->id, 'is_active' => true, 'password' => 'Fictional-password-123']);
        $this->assertNull($account->employee_id);
        $this->assertSame(1, Employee::count());
        $this->assertSame(2, $usage->current());
        $employee = Employee::create(['employee_code' => 'EMP-0002', 'first_name' => 'On leave', 'email' => 'leave@billing.test', 'joining_date' => '2026-01-01', 'employment_type' => 'full_time', 'employment_status' => 'on_leave']);
        $this->assertSame(3, $usage->current());
        resolve(AdministrationAccountService::class)->save(['name' => $account->name, 'email' => $account->email, 'role_id' => $role->id, 'is_active' => true, 'employee_id' => $employee->id], $account);
        $this->assertSame(2, $usage->current());
        $employee->update(['employment_status' => 'resigned']);
        $this->assertSame(2, $usage->current());
        $account->update(['is_active' => false]);
        $this->assertSame(1, $usage->current());
    }

    public function test_last_company_admin_cannot_be_deactivated(): void
    {
        $this->expectException(InvalidArgumentException::class);
        resolve(EmployeeCapacityService::class)->assertKeepsCompanyAdmin($this->admin, false, $this->admin->role_id);
    }

    public function test_billing_permissions_expiry_and_private_receipts(): void
    {
        Storage::fake('local');
        $invoice = $this->quote(['is_test' => true]);
        $this->tenant->subscription()->update(['trial_ends_at' => now()->subDay()]);
        $this->get('http://billing-co.localhost:8000/billing')->assertOk();
        $this->post('http://billing-co.localhost:8000/billing/invoices/'.$invoice->id.'/payments', ['method' => 'bank', 'reference' => 'FICTIONAL-PRIVATE', 'currency' => 'INR', 'amount' => '400.00', 'payment_date' => now()->toDateString(), 'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
        $submission = SubscriptionPaymentSubmission::firstOrFail();
        Storage::disk('local')->assertExists($submission->receipt_path);
        $this->get('http://billing-co.localhost:8000/billing/payments/'.$submission->id.'/receipt')->assertOk();
        $employeeRole = Role::where('name', 'Employee')->firstOrFail();
        $this->admin->update(['role_id' => $employeeRole->id]);
        $this->admin->unsetRelation('role');
        $this->get('http://billing-co.localhost:8000/billing')->assertForbidden();
    }

    public function test_landlord_pages_and_funds_confirmation_validation(): void
    {
        $invoice = $this->quote(['is_test' => true]);
        $submission = $this->pay($invoice);
        $this->actingAs(LandlordUser::findOrFail($this->reviewer), 'landlord');
        $this->get('http://localhost:8000/landlord/billing')->assertOk();
        $this->get('http://localhost:8000/landlord/billing/settings')->assertOk();
        $this->get('http://localhost:8000/landlord/billing/invoices/'.$invoice->id)->assertOk()->assertSeeText('TEST — DO NOT PAY');
        $this->post('http://localhost:8000/landlord/billing/payments/'.$submission->id.'/review', ['decision' => 'approved'])->assertSessionHasErrors('funds_verified');
        $this->assertSame('pending', $submission->fresh()->status);
        $this->get('http://localhost:8000/landlord/billing/invoices/'.$invoice->id)->assertOk();
        $this->post('http://localhost:8000/landlord/billing/payments/'.$submission->id.'/review', ['decision' => 'approved', 'funds_verified' => 1])->assertSessionHas('success');
        $this->assertSame('approved', $submission->fresh()->status);
        $this->assertNull($this->tenant->subscription->fresh()->billing_managed_at);
    }

    public function test_bahrain_proration_rounds_once_to_three_places(): void
    {
        $this->country = Country::where('code', 'BH')->firstOrFail();
        $this->tenant->update(['country' => 'Bahrain', 'currency' => 'BHD']);
        $this->price->update(['country_id' => $this->country->id, 'currency' => 'BHD', 'per_user_monthly' => '1.005', 'per_user_yearly' => '10.555']);
        $this->tenant->subscription()->update(['billing_currency' => 'BHD', 'per_user_monthly' => '1.005', 'per_user_yearly' => '10.555']);
        $this->activate();
        $this->travelTo(now()->setDate(2026, 2, 14));
        $invoice = $this->quote(['purpose' => 'add', 'quantity' => 1]);
        $this->assertSame('0.503', $invoice->amount);
        $this->billing->review($this->pay($invoice), true, null, $this->reviewer);
        $this->assertSame('0.503', SubscriptionPayment::latest('id')->firstOrFail()->amount);
    }

    public function test_one_licence_has_no_minimum_charge_and_zero_live_price_is_rejected(): void
    {
        $this->liveSettings();
        $invoice = $this->quote(['quantity' => 1]);
        $this->assertSame('100.00', $invoice->amount);
        $this->tenant->subscription()->update(['per_user_monthly' => '0.00']);
        $this->expectException(InvalidArgumentException::class);
        $this->quote(['quantity' => 1]);
    }

    public function test_receiving_details_changes_close_old_instructions_and_approval(): void
    {
        $settings = $this->liveSettings();
        $invoice = $this->quote();
        $submission = $this->pay($invoice);
        $settings->update(['bank_details' => ['beneficiary' => 'OTHER FICTIONAL RECIPIENT', 'account' => 'OTHER-TEST-ACCOUNT']]);
        $this->get('http://billing-co.localhost:8000/billing/invoices/'.$invoice->id)->assertOk()->assertSeeText('Do not transfer money using this request')->assertDontSeeText('TEST-NOT-A-REAL-ACCOUNT');
        try {
            $this->billing->review($submission, true, null, $this->reviewer);
            $this->fail('Changed receiving details accepted');
        } catch (InvalidArgumentException) {
        }
        $this->assertSame(0, SubscriptionPayment::count());
    }

    public function test_currency_mismatch_and_second_pending_submission_require_resolution(): void
    {
        $invoice = $this->quote(['is_test' => true]);
        $submission = $this->pay($invoice, ['currency' => 'BHD']);
        try {
            $this->pay($invoice);
            $this->fail('Second pending submission accepted');
        } catch (InvalidArgumentException) {
        }
        try {
            $this->billing->review($submission, true, null, $this->reviewer);
            $this->fail('Wrong currency accepted');
        } catch (InvalidArgumentException) {
        }
        $this->assertSame(0, SubscriptionPayment::count());
    }

    public function test_cross_tenant_invoices_receipts_and_guest_access_are_denied(): void
    {
        $other = Tenant::create(['slug' => 'other-billing', 'company_name' => 'Other Fictional Company', 'database_name' => 'hrms_tenant_other_billing', 'contact_email' => 'other@test.invalid', 'status' => 'pending', 'country' => 'India', 'currency' => 'INR']);
        $invoice = $this->quote(['is_test' => true]);
        $submission = $this->pay($invoice);
        $invoice->update(['tenant_id' => $other->id]);
        $submission->update(['tenant_id' => $other->id]);
        $this->get('http://billing-co.localhost:8000/billing/invoices/'.$invoice->id)->assertNotFound();
        $this->get('http://billing-co.localhost:8000/billing/payments/'.$submission->id.'/receipt')->assertNotFound();
        auth('web')->logout();
        $this->get('http://billing-co.localhost:8000/billing')->assertRedirect();
    }

    public function test_payment_does_not_remove_company_suspension(): void
    {
        $this->liveSettings();
        $invoice = $this->quote();
        $submission = $this->pay($invoice);
        $this->tenant->update(['status' => 'suspended']);
        $this->billing->review($submission, true, null, $this->reviewer);
        $this->assertSame('suspended', $this->tenant->fresh()->status);
        $this->get('http://billing-co.localhost:8000/billing')->assertOk();
        $this->get('http://billing-co.localhost:8000/attendance')->assertStatus(423);
    }

    public function test_receipt_upload_type_size_and_privacy_are_enforced(): void
    {
        Storage::fake('local');
        $invoice = $this->quote(['is_test' => true]);
        $url = 'http://billing-co.localhost:8000/billing/invoices/'.$invoice->id.'/payments';
        $data = ['method' => 'bank', 'reference' => 'FICTIONAL', 'currency' => 'INR', 'amount' => '400.00', 'payment_date' => now()->toDateString()];
        foreach ([UploadedFile::fake()->create('bad.exe', 10), UploadedFile::fake()->create('big.pdf', 5121, 'application/pdf')] as $file) {
            $this->post($url, $data + ['receipt' => $file])->assertSessionHasErrors('receipt');
        }
        $this->assertSame(0, SubscriptionPaymentSubmission::count());
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_administrative_extension_requires_reason_and_does_not_invent_payment(): void
    {
        $this->actingAs(LandlordUser::findOrFail($this->reviewer), 'landlord');
        $url = 'http://localhost:8000/landlord/tenants/'.$this->tenant->id.'/access-extension';
        $this->post($url, ['until' => '2026-03-01'])->assertSessionHasErrors('reason');
        $this->post($url, ['until' => '2026-03-01', 'reason' => 'Fictional support trial extension'])->assertSessionHas('success');
        $this->assertSame('2026-03-01', $this->tenant->subscription->fresh()->trial_ends_at->toDateString());
        $this->assertSame(0, SubscriptionPayment::count());
        $this->assertSame(1, BillingEvent::where('kind', 'access_extended')->count());
    }

    public function test_nonemployee_payroll_and_leave_reviews_record_the_authenticated_account(): void
    {
        $account = resolve(AdministrationAccountService::class)->save(['name' => 'Fictional Finance Admin', 'email' => 'finance@billing.test', 'role_id' => $this->admin->role_id, 'is_active' => true, 'password' => 'Fictional-password-123']);
        $this->actingAs($account, 'web');
        $employee = Employee::firstOrFail();
        $employee->update(['joining_date' => '2026-01-01', 'basic_salary' => '3100.00', 'payroll_enabled' => true]);
        CompanySetting::findOrFail(1)->update(['reviewed_at' => now(), 'reviewed_by' => $account->id]);
        foreach (CarbonPeriod::create('2026-01-01', '2026-01-31') as $day) {
            Attendance::create(['employee_id' => $employee->id, 'date' => $day->toDateString(), 'status' => 'present']);
        }
        $service = resolve(PayrollService::class);
        $payroll = $service->generateMonthlyPayroll(1, 2026, $account);
        $this->assertNull($payroll->processed_by);
        $this->assertSame($account->id, $payroll->prepared_by_user_id);
        $payroll = $service->approvePayroll($payroll, $account);
        $this->assertSame($account->id, $payroll->approved_by_user_id);
        $this->assertSame('3100.00', $payroll->total_net);
        $leave = LeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => LeaveType::firstOrFail()->id,
            'start_date' => '2026-02-02', 'end_date' => '2026-02-02', 'total_days' => 1, 'status' => 'pending', 'reason' => 'Fictional test leave']);
        resolve(LeaveService::class)->rejectLeave($leave, $account, 'Fictional rejection');
        $this->assertNull($leave->fresh()->approved_by);
        $this->assertSame($account->id, $leave->fresh()->reviewed_by_user_id);
        $this->get('http://billing-co.localhost:8000/my-profile')->assertOk()->assertDontSeeText('3100.00');
        $this->post('http://billing-co.localhost:8000/attendance/clock-in')->assertStatus(403);
        $this->assertNull($account->fresh()->employee_id);
    }

    public function test_account_activation_and_historical_employee_login_share_capacity_rule(): void
    {
        $this->tenant->subscription()->update(['allocated_users' => 1]);
        $inactive = resolve(AdministrationAccountService::class)->save(['name' => 'Inactive Finance', 'email' => 'inactive@billing.test', 'role_id' => $this->admin->role_id, 'is_active' => false, 'password' => 'Fictional-password-123']);
        $this->assertSame(1, resolve(LicensedUserUsage::class)->current());
        try {
            resolve(AdministrationAccountService::class)->save(['name' => $inactive->name, 'email' => $inactive->email, 'role_id' => $inactive->role_id, 'is_active' => true], $inactive);
            $this->fail('Activation exceeded capacity');
        } catch (InvalidArgumentException) {
        }
        $this->assertFalse($inactive->fresh()->is_active);
        try {
            resolve(EmployeeService::class)->createEmployee(['first_name' => 'Former worker', 'email' => 'former@billing.test', 'joining_date' => '2025-01-01', 'employment_type' => 'full_time', 'employment_status' => 'resigned'], null,
                ['create_user_account' => true, 'password' => 'Fictional-password-123', 'role_id' => $inactive->role_id]);
            $this->fail('Former employee login exceeded capacity');
        } catch (InvalidArgumentException) {
        }
        $this->assertSame(1, Employee::count());
    }

    public function test_only_explicit_plan_change_introduces_feature_restrictions(): void
    {
        $this->activate();
        $this->get('http://billing-co.localhost:8000/payroll')->assertOk();
        $this->tenant->subscription()->update(['feature_snapshot' => ['employee_management' => true, 'payroll_processing' => false]]);
        $this->get('http://billing-co.localhost:8000/payroll')->assertForbidden();
        $this->get('http://billing-co.localhost:8000/billing')->assertOk();
    }

    public function test_saved_exclusions_block_direct_module_routes_and_hide_navigation(): void
    {
        $this->tenant->subscription()->update(['feature_snapshot' => array_fill_keys(array_keys(PlanFeatures::catalog()), false)]);
        foreach (['employees', 'employees/salary-benefits', 'attendance', 'leaves', 'payroll', 'payroll/my-slips', 'assets',
            'reports/attendance', 'reports/payroll', 'reports/analytics', 'roles', 'audit-logs', 'imports/employees', 'imports/attendance'] as $path) {
            $this->get('http://billing-co.localhost:8000/'.$path)->assertForbidden();
        }
        $this->post('http://billing-co.localhost:8000/attendance/clock-in')->assertForbidden();
        $this->post('http://billing-co.localhost:8000/assets', [])->assertForbidden();
        $this->get('http://billing-co.localhost:8000/')->assertOk()
            ->assertDontSee('href="http://billing-co.localhost:8000/payroll"', false)
            ->assertDontSee('href="http://billing-co.localhost:8000/assets"', false)
            ->assertDontSeeText('Add employee')->assertDontSeeText('Clock In');
        $this->get('http://billing-co.localhost:8000/billing')->assertOk();
        $this->get('http://billing-co.localhost:8000/my-profile')->assertOk()->assertDontSeeText('My Documents');
        $this->get('http://billing-co.localhost:8000/settings/administration-accounts')->assertOk();
        $this->get('http://billing-co.localhost:8000/settings/company')->assertOk();
        $this->get('http://billing-co.localhost:8000/branches')->assertOk();
        $this->assertSame(0, Attendance::count());
    }

    public function test_old_feature_agreements_keep_previously_unrestricted_assets_and_reports(): void
    {
        foreach ([null, ['employee_management' => true, 'payroll_processing' => false], ['legacy_access' => true]] as $features) {
            $this->tenant->subscription()->update(['feature_snapshot' => $features]);
            $this->get('http://billing-co.localhost:8000/assets')->assertOk();
            $this->get('http://billing-co.localhost:8000/reports/attendance')->assertOk();
            $this->get('http://billing-co.localhost:8000/reports/payroll')->assertOk();
        }
    }

    public function test_plan_feature_edits_preserve_quoted_paid_and_renewed_agreements(): void
    {
        $this->activate();
        $plan = Plan::where('slug', 'professional')->firstOrFail();
        $price = PlanPrice::create(['plan_id' => $plan->id, 'country_id' => $this->country->id, 'currency' => 'INR',
            'per_user_monthly' => '200.00', 'per_user_yearly' => '2000.00', 'price_monthly' => 0, 'price_yearly' => 0, 'trial_days' => 14, 'is_active' => true]);
        $invoice = $this->quote(['plan_price_id' => $price->id]);
        $saved = $invoice->billing_snapshot['feature_snapshot'];
        $this->assertTrue($saved['payroll_processing']);
        $service = resolve(PlanFeatureService::class);
        $changed = array_intersect_key(PlanFeatures::snapshot($plan->features), PlanFeatures::catalog());
        $changed['payroll_processing'] = false;
        $service->update($plan, $changed, $service->version($plan));
        $this->assertSame($saved, $invoice->fresh()->billing_snapshot['feature_snapshot']);
        $this->billing->review($this->pay($invoice), true, null, $this->reviewer);
        $this->travelTo(Carbon::parse($invoice->billing_snapshot['starts_at'])->addSecond());
        resolve(BillingMaintenanceService::class)->run();
        $this->assertSame($saved, $this->tenant->subscription->fresh()->feature_snapshot);
        $renewal = $this->quote(['plan_price_id' => $price->id]);
        $this->assertSame($saved, $renewal->billing_snapshot['feature_snapshot']);
        $this->get('http://billing-co.localhost:8000/payroll')->assertOk();
        $this->assertFalse($plan->fresh()->features['payroll_processing']);
    }

    public function test_included_features_do_not_grant_extra_role_permissions(): void
    {
        $this->tenant->subscription()->update(['feature_snapshot' => array_fill_keys(array_keys(PlanFeatures::catalog()), true)]);
        $employeeRole = Role::where('name', 'Employee')->firstOrFail();
        $employee = User::create(['name' => 'Fictional employee', 'email' => 'limited@features.test', 'password' => 'Fictional-password-123',
            'role_id' => $employeeRole->id, 'employee_id' => $this->admin->employee_id, 'is_active' => true]);
        $this->actingAs($employee, 'web')->get('http://billing-co.localhost:8000/payroll')->assertForbidden();
        $this->post('http://billing-co.localhost:8000/assets', [])->assertForbidden();
        $this->get('http://billing-co.localhost:8000/roles')->assertForbidden();
    }

    public function test_report_access_requires_its_included_source_module_for_new_agreements(): void
    {
        $features = array_fill_keys(array_keys(PlanFeatures::catalog()), true);
        $features['attendance_tracking'] = false;
        $features['payroll_processing'] = false;
        $this->tenant->subscription()->update(['feature_snapshot' => $features]);
        foreach (['attendance', 'payroll', 'analytics'] as $report) {
            $this->get('http://billing-co.localhost:8000/reports/'.$report)->assertForbidden();
        }
        $features['payroll_processing'] = true;
        $this->tenant->subscription()->update(['feature_snapshot' => $features]);
        $this->get('http://billing-co.localhost:8000/reports/payroll')->assertOk();
        $features['attendance_tracking'] = true;
        $features['asset_management'] = false;
        $this->tenant->subscription()->update(['feature_snapshot' => $features]);
        $this->get('http://billing-co.localhost:8000/reports/analytics')->assertForbidden();
    }

    public function test_repeated_maintenance_does_not_duplicate_reminders(): void
    {
        $this->activate();
        $this->travelTo(now()->setDate(2026, 2, 20));
        resolve(BillingMaintenanceService::class)->run();
        resolve(BillingMaintenanceService::class)->run();
        $this->assertSame(1, BillingEvent::where('kind', 'renewal_reminder')->count());
        $this->assertSame(1, SubscriptionPayment::count());
    }

    public function test_account_unlinking_requires_an_extra_licence_and_preserves_history(): void
    {
        $this->tenant->subscription()->update(['allocated_users' => 1]);
        try {
            resolve(AdministrationAccountService::class)->detach($this->admin, 'Fictional account conversion');
            $this->fail('Unlink exceeded capacity');
        } catch (InvalidArgumentException) {
        }
        $this->assertNotNull($this->admin->fresh()->employee_id);
        $this->tenant->subscription()->update(['allocated_users' => 2]);
        resolve(AdministrationAccountService::class)->detach($this->admin, 'Fictional account conversion');
        $this->assertNull($this->admin->fresh()->employee_id);
        $this->assertSame(1, Employee::count());
        $this->assertSame(2, resolve(LicensedUserUsage::class)->current());
    }

    public function test_bulk_employee_import_cannot_exceed_licensed_capacity(): void
    {
        $this->tenant->subscription()->update(['allocated_users' => 2]);
        $rows = [
            ['employee_code' => 'IMPORTED-1', 'first_name' => 'First', 'last_name' => 'Test', 'email' => 'first@test.invalid', 'joining_date' => '2026-01-01', 'basic_salary' => '0'],
            ['employee_code' => 'IMPORTED-2', 'first_name' => 'Second', 'last_name' => 'Test', 'email' => 'second@test.invalid', 'joining_date' => '2026-01-01', 'basic_salary' => '0'],
        ];
        $this->withSession(['v1_import.employees' => ['rows' => $rows, 'reviews' => [], 'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id, 'expires_at' => now()->addMinutes(15)->timestamp]]);
        $this->post('http://billing-co.localhost:8000/imports/employees/commit')->assertSessionHasErrors();
        $this->assertSame(1, Employee::count());
    }

    public function test_bahrain_catalogue_form_accepts_three_decimal_prices_and_preserves_agreements(): void
    {
        $this->actingAs(LandlordUser::findOrFail($this->reviewer), 'landlord');
        $bahrain = Country::where('code', 'BH')->firstOrFail();
        $this->put('http://localhost:8000/landlord/plans/1/countries/'.$bahrain->id.'/price', ['currency' => 'BHD', 'per_user_monthly' => '1.005', 'per_user_yearly' => '10.555', 'trial_days' => 14])->assertSessionHasNoErrors();
        $price = PlanPrice::where('country_id', $bahrain->id)->firstOrFail();
        $this->assertSame('1.005', $price->per_user_monthly);
        $this->assertSame('100.00', $this->tenant->subscription->fresh()->per_user_monthly);
        $this->get('http://localhost:8000/landlord/plans?country='.$bahrain->id)->assertOk()->assertSeeText('1.005');
    }

    public function test_reading_invoices_does_not_modify_financial_records(): void
    {
        $invoice = $this->quote(['is_test' => true]);
        $submission = $this->pay($invoice);
        $before = [$invoice->fresh()->getAttributes(), $submission->fresh()->getAttributes(), BillingEvent::count()];
        $this->get('http://billing-co.localhost:8000/billing/invoices/'.$invoice->id)->assertOk();
        $this->get('http://billing-co.localhost:8000/billing')->assertOk();
        $this->assertSame($before, [$invoice->fresh()->getAttributes(), $submission->fresh()->getAttributes(), BillingEvent::count()]);
    }

    public function test_paid_plan_change_applies_at_renewal_without_rewriting_old_invoice(): void
    {
        $oldInvoice = $this->activate();
        $newPrice = PlanPrice::create(['plan_id' => 2, 'country_id' => $this->country->id, 'currency' => 'INR', 'per_user_monthly' => '250.00', 'per_user_yearly' => '2500.00', 'price_monthly' => 0, 'price_yearly' => 0, 'trial_days' => 14, 'is_active' => true]);
        $this->billing->schedule($this->tenant, ['kind' => 'plan', 'plan_price_id' => $newPrice->id], $this->admin->id);
        $invoice = $this->quote(['plan_price_id' => $newPrice->id]);
        $this->billing->review($this->pay($invoice), true, null, $this->reviewer);
        $this->assertSame(1, $this->tenant->subscription->fresh()->plan_id);
        $this->assertSame('funded', SubscriptionChange::firstOrFail()->status);
        $this->travelTo(now()->setDate(2026, 3, 1));
        resolve(BillingMaintenanceService::class)->run();
        $this->assertSame(2, $this->tenant->subscription->fresh()->plan_id);
        $this->assertSame('applied', SubscriptionChange::firstOrFail()->status);
        $this->assertSame('400.00', $oldInvoice->fresh()->amount);
        $this->assertSame('100.00', $oldInvoice->fresh()->billing_snapshot['monthly_rate']);
        $this->get('http://billing-co.localhost:8000/roles')->assertForbidden();
    }

    public function test_usage_increase_before_reduction_payment_blocks_approval(): void
    {
        $this->activate();
        $this->billing->schedule($this->tenant, ['kind' => 'reduce', 'quantity' => 1], $this->admin->id);
        $invoice = $this->quote(['quantity' => 1]);
        $submission = $this->pay($invoice);
        Employee::create(['employee_code' => 'NEW-JOINER', 'first_name' => 'New joiner', 'email' => 'new@test.invalid', 'joining_date' => '2026-01-31', 'employment_type' => 'full_time', 'employment_status' => 'active']);
        try {
            $this->billing->review($submission, true, null, $this->reviewer);
            $this->fail('Reduction below fresh usage accepted');
        } catch (InvalidArgumentException) {
        }
        $this->assertSame(1, SubscriptionPayment::count());
        $this->assertSame(4, $this->tenant->subscription->fresh()->allocated_users);
        $this->assertSame('pending', $submission->fresh()->status);
    }

    public function test_employees_cannot_manage_accounts_or_country_billing_settings(): void
    {
        $employeeRole = Role::where('name', 'Employee')->firstOrFail();
        $this->admin->update(['role_id' => $employeeRole->id]);
        $this->admin->unsetRelation('role');
        $this->get('http://billing-co.localhost:8000/settings/administration-accounts')->assertForbidden();
        $this->put('http://localhost:8000/landlord/billing/settings/'.$this->country->id, ['live_enabled' => 1])->assertRedirect();
        $this->assertSame(0, BillingCountrySetting::count());
    }

    public function test_unconfigured_country_cannot_be_opened_and_missing_methods_are_not_offered(): void
    {
        $this->actingAs(LandlordUser::findOrFail($this->reviewer), 'landlord');
        $this->put('http://localhost:8000/landlord/billing/settings/'.$this->country->id, ['live_enabled' => 1, 'prices_confirmed' => 1, 'pilot_confirmed' => 1])->assertSessionHasErrors('billing');
        $this->assertSame(0, BillingCountrySetting::count());
        $this->assertSame([], resolve(BillingSettingsService::class)->methods(new BillingCountrySetting));
    }

    public function test_tenant_timezone_does_not_shorten_proration_or_grace(): void
    {
        $this->activate();
        $this->travelTo(Carbon::parse('2026-02-27 23:00:00', 'UTC'));
        $this->post('http://billing-co.localhost:8000/billing/requests', ['request_key' => (string) Str::uuid(), 'purpose' => 'add', 'quantity' => 1,
            'billing_cycle' => 'monthly', 'plan_price_id' => $this->price->id, 'is_test' => 0])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('0.15', Invoice::latest('id')->firstOrFail()->amount);
        $this->travelTo(Carbon::parse('2026-03-06 23:00:00', 'UTC'));
        $this->get('http://billing-co.localhost:8000/employees')->assertOk();
        $this->travelTo(Carbon::parse('2026-03-07 00:00:00', 'UTC'));
        $this->get('http://billing-co.localhost:8000/employees')->assertRedirect();
    }

    public function test_switching_to_yearly_billing_uses_the_new_period_month(): void
    {
        $this->activate();
        $next = $this->quote();
        $this->billing->review($this->pay($next), true, null, $this->reviewer);
        $yearly = $this->quote(['billing_cycle' => 'yearly']);
        $this->assertSame('2026-03-31', substr($yearly->billing_snapshot['starts_at'], 0, 10));
        $this->assertSame('2027-03-31', substr($yearly->billing_snapshot['ends_at'], 0, 10));
        $this->assertSame('4000.00', $yearly->amount);
    }

    public function test_ended_proration_cannot_allocate_expired_licences(): void
    {
        $this->activate();
        $addition = $this->quote(['purpose' => 'add', 'quantity' => 1]);
        $submission = $this->pay($addition);
        $this->travelTo(Carbon::parse('2026-02-28 00:00:00', 'UTC'));
        try {
            $this->billing->review($submission, true, null, $this->reviewer);
            $this->fail('Expired addition accepted');
        } catch (InvalidArgumentException) {
        }
        $this->assertSame(4, $this->tenant->subscription->fresh()->allocated_users);
        $this->assertSame(1, SubscriptionPayment::count());
    }

    private function otherPrice(): PlanPrice
    {
        return PlanPrice::updateOrCreate(['plan_id' => 2, 'country_id' => $this->country->id], [
            'currency' => 'INR', 'per_user_monthly' => '250.00', 'per_user_yearly' => '2500.00',
            'price_monthly' => 0, 'price_yearly' => 0, 'trial_days' => 14, 'is_active' => true,
        ]);
    }

    public function test_disabled_current_plan_preserves_bhd_three_place_rates(): void
    {
        $this->country = Country::where('code', 'BH')->firstOrFail();
        $this->tenant->update(['country' => $this->country->name, 'currency' => 'BHD']);
        $this->price->update(['country_id' => $this->country->id, 'currency' => 'BHD', 'per_user_monthly' => '1.235', 'per_user_yearly' => '12.345']);
        $this->tenant->subscription()->update(['billing_currency' => 'BHD', 'per_user_monthly' => '1.235', 'per_user_yearly' => '12.345']);
        resolve(PlanAvailabilityService::class)->setAvailability($this->price->plan, false);
        $invoice = $this->activate();
        $this->assertSame('4.940', $invoice->amount);
        $this->assertSame('1.235', $this->tenant->subscription->fresh()->per_user_monthly);
        $this->assertSame('4.940', SubscriptionPayment::sole()->amount);
    }

    public function test_disabled_current_plan_renews_during_grace_and_after_expiry(): void
    {
        $this->activate();
        resolve(PlanAvailabilityService::class)->setAvailability($this->price->plan, false);
        $this->travelTo(now('UTC')->setDate(2026, 3, 3));
        $graceRenewal = $this->quote();
        $this->assertSame('2026-02-28', substr($graceRenewal->billing_snapshot['starts_at'], 0, 10));
        $this->billing->review($this->pay($graceRenewal), true, null, $this->reviewer);
        $this->assertSame('2026-03-31', $this->tenant->subscription->fresh()->expires_at->toDateString());
        $this->travelTo(now('UTC')->setDate(2026, 4, 8));
        $lateRenewal = $this->quote();
        $this->assertSame('2026-04-08', substr($lateRenewal->billing_snapshot['starts_at'], 0, 10));
        $this->billing->review($this->pay($lateRenewal), true, null, $this->reviewer);
        $this->assertTrue($this->tenant->subscription->fresh()->isValid());
        $this->assertSame('100.00', $this->tenant->subscription->fresh()->per_user_monthly);
    }

    public function test_country_payment_setup_can_serve_existing_subscribers_when_all_plans_are_disabled(): void
    {
        Plan::query()->update(['is_active' => false]);
        $settings = resolve(BillingSettingsService::class)->save($this->country, [
            'live_enabled' => true, 'prices_confirmed' => true, 'pilot_confirmed' => true,
            'beneficiary' => 'FICTIONAL RECIPIENT', 'account' => 'TEST-NO-REAL-ACCOUNT',
            'tax_name' => 'Fictional tax', 'tax_rate' => '18.00', 'seller_name' => 'Fictional Seller',
        ], null);
        $this->assertTrue($settings->live_enabled);
        $this->assertSame('400.00', $this->quote()->amount);
    }

    public function test_disabled_current_plan_keeps_access_and_saved_rates_for_renewal_and_addition(): void
    {
        $original = $this->activate();
        $before = $this->tenant->subscription->fresh()->getAttributes();
        Plan::query()->update(['is_active' => false]);
        $this->price->update(['per_user_monthly' => '999.00', 'per_user_yearly' => '9999.00']);
        $this->assertSame($before, $this->tenant->subscription->fresh()->getAttributes());
        $this->get('http://billing-co.localhost:8000/')->assertOk();
        $this->get('http://billing-co.localhost:8000/billing')->assertOk()
            ->assertSeeText('Your plan is closed to new subscriptions.')
            ->assertSeeText('current plan — existing subscribers');
        $this->travelTo(now('UTC')->setDate(2026, 2, 14));
        $addition = $this->quote(['purpose' => 'add', 'quantity' => 1]);
        $this->assertSame('50.00', $addition->amount);
        $this->billing->review($this->pay($addition), true, null, $this->reviewer);
        $this->assertSame(5, $this->tenant->subscription->fresh()->allocated_users);
        $renewal = $this->quote(['quantity' => 5]);
        $this->assertSame('500.00', $renewal->amount);
        $this->billing->review($this->pay($renewal), true, null, $this->reviewer);
        $this->assertSame('100.00', $this->tenant->subscription->fresh()->per_user_monthly);
        $this->assertSame('400.00', $original->fresh()->amount);
        $this->assertTrue($this->tenant->subscription->fresh()->isValid());
    }

    public function test_disabled_current_plan_accepts_trial_migration_and_yearly_renewal(): void
    {
        $this->liveSettings();
        resolve(PlanAvailabilityService::class)->setAvailability($this->price->plan, false);
        $invoice = $this->quote(['billing_cycle' => 'yearly']);
        $this->assertSame('4000.00', $invoice->amount);
        $this->billing->review($this->pay($invoice), true, null, $this->reviewer);
        $this->assertSame('yearly', $this->tenant->subscription->fresh()->billing_cycle);
        $this->assertTrue($this->tenant->subscription->fresh()->isValid());
    }

    public function test_other_disabled_plans_are_hidden_and_direct_purchases_rejected(): void
    {
        $target = $this->otherPrice();
        resolve(PlanAvailabilityService::class)->setAvailability($target->plan, false);
        $response = $this->get('http://billing-co.localhost:8000/billing')->assertOk();
        $this->assertStringNotContainsString('<option value="'.$target->id.'"', $response->getContent());
        $this->post('http://billing-co.localhost:8000/billing/requests', [
            'request_key' => (string) Str::uuid(), 'purpose' => 'renew', 'billing_cycle' => 'monthly',
            'quantity' => 4, 'plan_price_id' => $target->id, 'is_test' => 1,
        ])->assertSessionHas('error');
        $this->assertSame(0, Invoice::count());
        resolve(PlanAvailabilityService::class)->setAvailability($target->plan, true);
        $this->assertSame($target->id, $this->quote(['plan_price_id' => $target->id, 'is_test' => true])->billing_snapshot['plan_price_id']);
    }

    public function test_existing_payment_request_is_rechecked_when_switch_target_is_disabled(): void
    {
        $this->liveSettings();
        $target = $this->otherPrice();
        $invoice = $this->quote(['plan_price_id' => $target->id]);
        resolve(PlanAvailabilityService::class)->setAvailability($target->plan, false);
        $saved = $invoice->fresh()->getAttributes();
        $this->get('http://billing-co.localhost:8000/billing/invoices/'.$invoice->id)->assertOk()
            ->assertSeeText('This plan is now disabled')->assertDontSee('id="payment-method"', false);
        $this->assertSame($saved, $invoice->fresh()->getAttributes());
        $this->expectException(InvalidArgumentException::class);
        $this->pay($invoice);
    }

    public function test_pending_payment_cannot_approve_new_disabled_plan_but_can_be_rejected(): void
    {
        $this->liveSettings();
        $target = $this->otherPrice();
        $invoice = $this->quote(['plan_price_id' => $target->id]);
        $submission = $this->pay($invoice);
        $before = $this->tenant->subscription->fresh()->getAttributes();
        resolve(PlanAvailabilityService::class)->setAvailability($target->plan, false);
        $this->actingAs(LandlordUser::findOrFail($this->reviewer), 'landlord');
        $this->get('http://localhost:8000/landlord/billing/invoices/'.$invoice->id)->assertOk()->assertSeeText('This plan is now disabled');
        $this->post(route('landlord.billing.review', $submission), ['decision' => 'approved', 'funds_verified' => 1])->assertSessionHas('error');
        $this->assertSame('pending', $submission->fresh()->status);
        $this->assertSame(0, SubscriptionPayment::count());
        $this->assertSame($before, $this->tenant->subscription->fresh()->getAttributes());
        $this->post(route('landlord.billing.review', $submission), ['decision' => 'rejected', 'review_notes' => 'Target closed. Reconcile fictional payment.'])->assertSessionHas('success');
        $this->assertSame('rejected', $submission->fresh()->status);
    }

    public function test_disabled_plan_cannot_be_scheduled_but_existing_plan_reductions_work(): void
    {
        $this->activate();
        $target = $this->otherPrice();
        resolve(PlanAvailabilityService::class)->setAvailability($target->plan, false);
        $this->post('http://billing-co.localhost:8000/billing/changes', ['kind' => 'plan', 'plan_price_id' => $target->id])->assertSessionHas('error');
        $this->assertSame(0, SubscriptionChange::count());
        resolve(PlanAvailabilityService::class)->setAvailability($this->price->plan, false);
        $this->billing->schedule($this->tenant, ['kind' => 'reduce', 'quantity' => 2], $this->admin->id);
        $invoice = $this->quote(['quantity' => 2]);
        $this->billing->review($this->pay($invoice), true, null, $this->reviewer);
        $this->assertSame('funded', SubscriptionChange::sole()->status);
    }

    public function test_unpaid_scheduled_target_is_rechecked_after_disable(): void
    {
        $this->activate();
        $target = $this->otherPrice();
        $this->billing->schedule($this->tenant, ['kind' => 'plan', 'plan_price_id' => $target->id], $this->admin->id);
        resolve(PlanAvailabilityService::class)->setAvailability($target->plan, false);
        $this->expectException(InvalidArgumentException::class);
        $this->quote(['plan_price_id' => $target->id]);
    }

    public function test_paid_future_plan_still_takes_effect_after_disable_and_history_stays_unchanged(): void
    {
        $this->activate();
        $target = $this->otherPrice();
        $this->billing->schedule($this->tenant, ['kind' => 'plan', 'plan_price_id' => $target->id], $this->admin->id);
        $invoice = $this->quote(['plan_price_id' => $target->id]);
        $submission = $this->pay($invoice);
        $this->billing->review($submission, true, null, $this->reviewer);
        $saved = $invoice->fresh()->getAttributes();
        $periods = SubscriptionPeriod::get()->map->getAttributes()->all();
        resolve(PlanAvailabilityService::class)->setAvailability($target->plan, false);
        $this->billing->review($submission, true, null, $this->reviewer);
        $this->assertSame($saved, $invoice->fresh()->getAttributes());
        $this->assertSame($periods, SubscriptionPeriod::get()->map->getAttributes()->all());
        $this->travelTo(now('UTC')->setDate(2026, 2, 28));
        resolve(BillingMaintenanceService::class)->run();
        $this->assertSame(2, $this->tenant->subscription->fresh()->plan_id);
        $this->get('http://billing-co.localhost:8000/billing/invoices/'.$invoice->id)->assertOk();
        $this->assertSame($saved, $invoice->fresh()->getAttributes());
    }

    public function test_render_interfaces_with_fictional_data_for_visual_qa(): void
    {
        $directory = storage_path('framework/testing/billing-previews');
        File::ensureDirectoryExists($directory);
        $save = function (string $file, string $url) use ($directory): void {
            $response = $this->get($url)->assertOk();
            $html = preg_replace('/action="[^"]*"/', 'action="#"', $response->getContent());
            $html = preg_replace('/href="http:\/\/[^\"]*"/', 'href="#"', $html);
            $html = str_replace('<body>', '<body><div class="alert alert-warning rounded-0 mb-0 text-center small">Visual QA — fictional data. Form submissions are disabled.</div>', $html);
            file_put_contents($directory.'/'.$file.'.html', $html);
        };
        $save('tenant-billing', 'http://billing-co.localhost:8000/billing');
        $account = resolve(AdministrationAccountService::class)->save(['name' => 'Fictional Finance User', 'email' => 'finance@test.invalid', 'role_id' => $this->admin->role_id, 'is_active' => true, 'password' => 'Fictional-password-123']);
        $save('administration-accounts', 'http://billing-co.localhost:8000/settings/administration-accounts');
        $invoice = $this->quote(['is_test' => true]);
        $this->pay($invoice);
        $save('tenant-request', 'http://billing-co.localhost:8000/billing/invoices/'.$invoice->id);
        $this->actingAs($account, 'web');
        $save('account-profile', 'http://billing-co.localhost:8000/my-profile');
        $this->actingAs(LandlordUser::findOrFail($this->reviewer), 'landlord');
        $save('payment-review', 'http://localhost:8000/landlord/billing/invoices/'.$invoice->id);
        $save('country-settings', 'http://localhost:8000/landlord/billing/settings');
        $save('billing-overview', 'http://localhost:8000/landlord/billing');
        $save('company-subscription', 'http://localhost:8000/landlord/tenants/'.$this->tenant->id);
    }

    public function test_account_managers_cannot_link_employee_identity_without_ess_permission(): void
    {
        $permission = Permission::where('name', 'manage_administration_accounts')->firstOrFail();
        $role = Role::create(['name' => 'Accounts management only', 'is_system' => false]);
        $role->permissions()->sync([$permission->id]);
        $manager = resolve(AdministrationAccountService::class)->save(['name' => 'Fictional Accounts Manager', 'email' => 'manager@test.invalid', 'role_id' => $role->id, 'is_active' => true, 'password' => 'Fictional-password-123']);
        $worker = Employee::create(['employee_code' => 'PRIVATE-WORKER', 'first_name' => 'Private worker', 'email' => 'private@test.invalid', 'joining_date' => '2026-01-01', 'employment_type' => 'full_time', 'employment_status' => 'active']);
        $this->actingAs($manager, 'web');
        $this->put('http://billing-co.localhost:8000/settings/administration-accounts/'.$manager->id, ['name' => $manager->name, 'email' => $manager->email,
            'role_id' => $role->id, 'is_active' => 1, 'employee_id' => $worker->id])->assertForbidden();
        $this->assertNull($manager->fresh()->employee_id);
    }

    public function test_nonemployee_without_leave_approval_permission_cannot_read_the_queue(): void
    {
        $legacy = Permission::firstOrCreate(['name' => 'manage_employees'], ['group' => 'employees']);
        $role = Role::create(['name' => 'Employee records only', 'is_system' => false]);
        $role->permissions()->sync(Permission::whereIn('name', ['view_leaves', 'manage_employees'])->pluck('id'));
        $manager = resolve(AdministrationAccountService::class)->save(['name' => 'Fictional Record Manager', 'email' => 'records@test.invalid', 'role_id' => $role->id, 'is_active' => true, 'password' => 'Fictional-password-123']);
        LeaveRequest::create(['employee_id' => Employee::firstOrFail()->id, 'leave_type_id' => LeaveType::firstOrFail()->id,
            'start_date' => '2026-02-02', 'end_date' => '2026-02-02', 'total_days' => 1, 'status' => 'pending', 'reason' => 'PRIVATE TEST LEAVE REASON']);
        $this->actingAs($manager, 'web');
        $this->get('http://billing-co.localhost:8000/leaves')->assertOk()->assertDontSeeText('PRIVATE TEST LEAVE REASON')->assertDontSeeText('Approval Queue');
    }

    public function test_new_company_owner_can_start_with_one_licence_without_a_fabricated_employee(): void
    {
        $ownerTenant = Tenant::create(['slug' => 'owner-only', 'company_name' => 'Fictional Owner Company', 'database_name' => 'hrms_tenant_owner_only',
            'contact_name' => 'Fictional Owner', 'contact_email' => 'owner@test.invalid', 'status' => 'pending', 'country' => 'India', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata']);
        Subscription::create(['tenant_id' => $ownerTenant->id, 'plan_id' => 1, 'plan_price_id' => $this->price->id,
            'allocated_users' => 1, 'billing_currency' => 'INR', 'per_user_monthly' => '100.00', 'per_user_yearly' => '1000.00', 'status' => 'trialing']);
        $this->actingAs(LandlordUser::findOrFail($this->reviewer), 'landlord');
        $this->post('http://localhost:8000/landlord/tenants/'.$ownerTenant->id.'/approve', ['admin_account_type' => 'administration',
            'initial_admin_password' => 'Fictional-owner-123', 'initial_admin_password_confirmation' => 'Fictional-owner-123'])->assertSessionHas('success');
        resolve(TenantService::class)->switchToTenant($ownerTenant);
        $this->assertSame(0, Employee::count());
        $this->assertSame(1, User::count());
        $this->assertNull(User::firstOrFail()->employee_id);
        $this->assertSame(1, resolve(LicensedUserUsage::class)->current());
        $this->post('http://owner-only.localhost:8000/login', ['email' => 'owner@test.invalid', 'password' => 'Fictional-owner-123'])->assertSessionHasNoErrors();
        $this->get('http://owner-only.localhost:8000/my-profile')->assertOk()->assertSeeText('My account & security')->assertDontSeeText('Clock In');
        $this->assertSame(0, SubscriptionPayment::count());
    }
}
