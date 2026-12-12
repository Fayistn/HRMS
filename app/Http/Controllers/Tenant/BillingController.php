<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Landlord\BillingEvent;
use App\Models\Landlord\Invoice;
use App\Models\Landlord\PlanPrice;
use App\Models\Landlord\SubscriptionChange;
use App\Models\Landlord\SubscriptionPaymentSubmission;
use App\Models\Landlord\SubscriptionPeriod;
use App\Services\Landlord\BillingSettingsService;
use App\Services\Landlord\PlanAvailabilityService;
use App\Services\Landlord\SubscriptionBillingService;
use App\Services\Tenant\LicensedUserUsage;
use App\Services\Tenant\PrivateDocumentStorage;
use App\Services\TenantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class BillingController extends Controller
{
    public function index(): View
    {
        $tenant = resolve(TenantService::class)->getTenant();
        $subscription = $tenant->subscription;
        $country = resolve(SubscriptionBillingService::class)->country($tenant);

        return view('tenant.billing.index', [
            'tenant' => $tenant, 'subscription' => $subscription, 'usage' => resolve(LicensedUserUsage::class)->current(),
            'settings' => resolve(BillingSettingsService::class)->settings($country),
            'prices' => PlanPrice::with('plan')->where('country_id', $country->id)->where('is_active', true)
                ->selectableFor($subscription)
                ->get(),
            'invoices' => Invoice::where('tenant_id', $tenant->id)->latest()->paginate(15),
            'changes' => SubscriptionChange::where('subscription_id', $subscription->id)->whereIn('status', ['pending', 'funded'])->get(),
            'reminders' => BillingEvent::where('tenant_id', $tenant->id)->where('kind', 'renewal_reminder')->latest()->limit(3)->get(),
            'futurePeriods' => SubscriptionPeriod::where('subscription_id', $subscription->id)->where('starts_at', '>', now('UTC'))->orderBy('starts_at')->get(),
        ]);
    }

    public function prepare(Request $request, SubscriptionBillingService $service): RedirectResponse
    {
        $data = $request->validate(['request_key' => 'required|uuid', 'purpose' => 'required|in:renew,add', 'billing_cycle' => 'required|in:monthly,yearly',
            'quantity' => 'required|integer|between:1,100000', 'plan_price_id' => 'required|integer', 'is_test' => 'required|boolean', 'test_rate' => 'nullable|regex:/^\d{1,9}(\.\d{1,3})?$/']);
        try {
            $invoice = $service->prepare(resolve(TenantService::class)->getTenant(), $data, auth()->id());

            return redirect()->route('tenant.billing.invoice', $invoice);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }
    }

    public function invoice(Invoice $invoice): View
    {
        $this->own($invoice);

        return view('billing.invoice', ['invoice' => $invoice, 'landlord' => false,
            'planUnavailable' => ! resolve(PlanAvailabilityService::class)->invoiceAvailable($invoice),
            'paymentOpen' => $this->paymentOpen($invoice),
            'appliedPeriod' => SubscriptionPeriod::where('invoice_id', $invoice->id)->first(),
            'submissions' => SubscriptionPaymentSubmission::where('invoice_id', $invoice->id)->latest()->get()]);
    }

    public function submit(Request $request, Invoice $invoice, SubscriptionBillingService $service): RedirectResponse
    {
        $this->own($invoice);
        $data = $request->validate(['method' => 'required|in:qr,bank', 'reference' => 'required|string|max:200',
            'amount' => 'required|regex:/^\d{1,10}(\.\d{1,3})?$/', 'currency' => 'required|in:INR,BHD',
            'payment_date' => 'required|date_format:Y-m-d|before_or_equal:today', 'receipt' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120']);
        $storage = resolve(PrivateDocumentStorage::class);
        $path = null;
        try {
            if ($request->hasFile('receipt')) {
                $path = $storage->store($request->file('receipt'), 'billing/tenants/'.$invoice->tenant_id.'/receipts', 'receipt');
            }
            $service->submit($invoice, $data, auth()->id(), $path);

            return back()->with('success', 'Awaiting payment verification. Access and licences change only after Super Admin verifies payment.');
        } catch (Throwable $exception) {
            $storage->deleteIfExists($path);
            if (! $exception instanceof InvalidArgumentException) {
                throw $exception;
            }

            return back()->withInput()->with('error', $exception->getMessage());
        }
    }

    public function schedule(Request $request, SubscriptionBillingService $service): RedirectResponse
    {
        $data = $request->validate(['kind' => 'required|in:reduce,plan,cancel', 'quantity' => 'nullable|required_if:kind,reduce|integer|between:1,100000',
            'plan_price_id' => 'nullable|required_if:kind,plan|integer']);
        try {
            $service->schedule(resolve(TenantService::class)->getTenant(), $data, auth()->id());

            return back()->with('success', 'Change scheduled. Reductions and plan changes require the corresponding renewal payment.');
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function cancel(SubscriptionChange $change, SubscriptionBillingService $service): RedirectResponse
    {
        try {
            $service->cancelChange(resolve(TenantService::class)->getTenant(), $change);
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Scheduled change cancelled.');
    }

    public function receipt(SubscriptionPaymentSubmission $submission): BinaryFileResponse
    {
        abort_unless($submission->tenant_id === resolve(TenantService::class)->getTenant()->id, 404);
        abort_unless($submission->receipt_path && Storage::disk('local')->exists($submission->receipt_path), 404);

        return response()->file(Storage::disk('local')->path($submission->receipt_path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function qr(Invoice $invoice): BinaryFileResponse
    {
        $this->own($invoice);
        $path = $invoice->billing_snapshot['receiving_snapshot']['qr_path'] ?? null;
        abort_unless(! $invoice->is_test && $this->paymentOpen($invoice) && $path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function own(Invoice $invoice): void
    {
        abort_unless($invoice->tenant_id === resolve(TenantService::class)->getTenant()->id, 404);
    }

    private function paymentOpen(Invoice $invoice): bool
    {
        if (! resolve(PlanAvailabilityService::class)->invoiceAvailable($invoice)) {
            return false;
        }
        if ($invoice->is_test) {
            return true;
        }
        try {
            $country = resolve(SubscriptionBillingService::class)->country(resolve(TenantService::class)->getTenant());
            $service = resolve(BillingSettingsService::class);
            $settings = $service->settings($country);
            $service->assertLive($country, $settings);

            return hash_equals($invoice->billing_snapshot['settings_signature'] ?? '', $service->signature($settings))
                && ($invoice->billing_snapshot['methods'] ?? []) === $service->methods($settings);
        } catch (ValidationException) {
            return false;
        }
    }
}
