<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landlord;

use App\Http\Controllers\Controller;
use App\Models\Landlord\BillingCountrySetting;
use App\Models\Landlord\Country;
use App\Models\Landlord\Invoice;
use App\Models\Landlord\Subscription;
use App\Models\Landlord\SubscriptionPayment;
use App\Models\Landlord\SubscriptionPaymentSubmission;
use App\Models\Landlord\SubscriptionPeriod;
use App\Models\Landlord\Tenant;
use App\Services\Landlord\BillingAudit;
use App\Services\Landlord\BillingSettingsService;
use App\Services\Landlord\PlanAvailabilityService;
use App\Services\Landlord\SubscriptionBillingService;
use App\Services\Tenant\LicensedUserUsage;
use App\Services\Tenant\PrivateDocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class BillingController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->validate(['status' => 'nullable|in:pending,approved,rejected,all'])['status'] ?? 'pending';
        $submissions = SubscriptionPaymentSubmission::when($status !== 'all', fn ($query) => $query->where('status', $status))->latest()->paginate(20)->withQueryString();
        $invoices = Invoice::whereIn('id', $submissions->pluck('invoice_id'))->get()->keyBy('id');

        return view('landlord.billing.index', [
            'submissions' => $submissions, 'invoices' => $invoices, 'status' => $status,
            'companies' => Tenant::whereIn('id', $submissions->pluck('tenant_id'))->get()->keyBy('id'),
            'totals' => SubscriptionPayment::whereHas('invoice', fn ($query) => $query->where('is_test', false))->selectRaw('currency, sum(amount) as total')->groupBy('currency')->get(),
            'attention' => Subscription::with('tenant')->whereNotNull('billing_managed_at')->where('expires_at', '<=', now()->addDays(14))->get(),
            'legacyReview' => Subscription::with('tenant')->whereNull('billing_managed_at')->whereHas('tenant', fn ($query) => $query->where('status', '!=', 'pending'))->get(),
        ]);
    }

    public function settings(): View
    {
        return view('landlord.billing.settings', ['countries' => Country::whereIn('code', ['IN', 'BH'])->orderBy('code')->get(),
            'settings' => BillingCountrySetting::get()->keyBy('country_id')]);
    }

    public function saveSettings(Request $request, Country $country, BillingSettingsService $service): RedirectResponse
    {
        $data = $request->validate(['live_enabled' => 'nullable|boolean', 'prices_confirmed' => 'nullable|boolean', 'pilot_confirmed' => 'nullable|boolean',
            'beneficiary' => 'nullable|string|max:200', 'bank' => 'nullable|string|max:200', 'account' => 'nullable|string|max:100', 'routing' => 'nullable|string|max:100',
            'qr_instructions' => 'nullable|string|max:1000', 'qr' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
            'tax_name' => 'nullable|string|max:100', 'tax_rate' => 'nullable|numeric|decimal:0,2|between:0,100',
            'seller_name' => 'nullable|string|max:200', 'tax_registration' => 'nullable|string|max:100']);
        $path = null;
        try {
            if ($request->hasFile('qr')) {
                $path = resolve(PrivateDocumentStorage::class)->store($request->file('qr'), 'billing/countries/'.$country->id, 'receiving-qr');
            }
            $service->save($country, $data, $path);
        } catch (Throwable $exception) {
            resolve(PrivateDocumentStorage::class)->deleteIfExists($path);
            throw $exception;
        }

        return back()->with('success', 'Country billing settings saved. Automatic renewal remains off.');
    }

    public function qr(Country $country): BinaryFileResponse
    {
        $path = resolve(BillingSettingsService::class)->settings($country)->qr_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, no-store']);
    }

    public function invoice(Invoice $invoice): View
    {
        return view('billing.invoice', ['invoice' => $invoice, 'landlord' => true,
            'planUnavailable' => ! resolve(PlanAvailabilityService::class)->invoiceAvailable($invoice),
            'appliedPeriod' => SubscriptionPeriod::where('invoice_id', $invoice->id)->first(),
            'activationPreview' => $invoice->billing_snapshot && $invoice->billing_state === 'awaiting_payment'
                ? resolve(SubscriptionBillingService::class)->activationPeriod(Subscription::findOrFail($invoice->subscription_id), $invoice->billing_snapshot) : null,
            'submissions' => SubscriptionPaymentSubmission::where('invoice_id', $invoice->id)->latest()->get()]);
    }

    public function review(Request $request, SubscriptionPaymentSubmission $submission, SubscriptionBillingService $service): RedirectResponse
    {
        $data = $request->validate(['decision' => 'required|in:approved,rejected', 'review_notes' => 'nullable|required_if:decision,rejected|string|max:1000',
            'funds_verified' => 'accepted_if:decision,approved']);
        try {
            $service->review($submission, $data['decision'] === 'approved', $data['review_notes'] ?? null, auth('landlord')->id());

            return back()->with('success', 'Payment review saved. Test approvals never change real access.');
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function receipt(SubscriptionPaymentSubmission $submission): BinaryFileResponse
    {
        abort_unless($submission->receipt_path && Storage::disk('local')->exists($submission->receipt_path), 404);

        return response()->file(Storage::disk('local')->path($submission->receipt_path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function extend(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate(['until' => 'required|date|after:now', 'reason' => 'required|string|min:5|max:1000']);
        resolve(LicensedUserUsage::class)->withLockedTenant($tenant, fn () => DB::connection('landlord')->transaction(function () use ($tenant, $data): void {
            $subscription = $tenant->subscription()->lockForUpdate()->firstOrFail();
            $subscription->update(($subscription->status === 'trialing' ? ['trial_ends_at' => $data['until']] : ['access_extended_until' => $data['until']])
                + ['extension_reason' => $data['reason']]);
            BillingAudit::record($tenant, 'access_extended', $data);
        }));

        return back()->with('success', 'Support access extension recorded. No payment was created.');
    }
}
