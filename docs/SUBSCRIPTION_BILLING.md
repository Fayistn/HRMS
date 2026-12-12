# Subscription billing: India and Bahrain

## What is included?

Company Admins open **Settings & Security → Subscription & Billing**. Other users need `manage_billing`. Super Admin opens **Billing**, **Country payment settings**, and the company's billing agreement/history.

India uses INR (2 decimal places); Bahrain uses BHD (3). Bahrain payroll is not introduced. Existing payroll country rules remain unchanged.

Prices are per licensed user per month or year and include applicable configured tax. One licence is the smallest quantity. There are no employee bundles or additional minimum charge. Missing prices or tax treatment never become a free price or zero tax.

## Who uses a licence?

Count active/on-leave employee records, whether they have ESS or not. Add active login accounts that are not linked to those already-counted employees. A linked active employee and login count once. A former employee's historical record alone does not count, but an active login still counts.

`LicensedUserUsage` is shared by employee creation/status restoration, imports, ESS activation, administration accounts and billing approval. Capacity writes share the tenant's `CompanySetting` row lock. Billing takes that lock before its central subscription lock. Paid future reductions also constrain new activations, preventing a company from exceeding already-purchased future capacity.

## Can we open real payments now?

No country is enabled automatically. Super Admin must configure and review:

1. Positive monthly/yearly country plan prices.
2. Actual receiving bank information and/or a genuine receiving QR and instructions.
3. The applicable reviewed tax treatment and seller details. Unset tax is distinct from an explicitly reviewed zero rate.
4. A controlled payment-and-review pilot, confirmed by Super Admin.
5. The country's real-payment switch.

The readiness check runs on preparation, submission and approval. A method without receiving details is not offered. Changing receiving/tax details clears pilot confirmation and invalidates outstanding instructions. Catalogue price edits close new real-payment preparation until prices are reviewed again. Saved agreements and invoices are not repriced.

The tax profile currently stores a reviewed inclusive percentage and seller/registration information. Country-specific statutory invoice templates, legal tax interpretation, refund terms and gateway integration require the later tax/commercial setup; do not enable production collection before that review and the pilot. No statutory tax rate is assumed.

## How can we test without charging anyone?

Choose **Test — no money transfer**. Supply an explicitly fictional positive price when catalogue rates are unset. Test requests are marked **TEST — DO NOT PAY**. They show no real bank/QR destination. Submit fictional references, dates and amounts, then use Super Admin's payment review. Approval creates a clearly identified test payment record but never changes real access, licences or paid-through dates. Test records are excluded from revenue totals.

## How does manual payment work?

1. Prepare and review a saved payment request. It contains the plan, period, quantity, agreed unit rate, currency, tax profile, line item, total, receiving instructions and subscription context.
2. Pay outside the application using an offered QR/bank method.
3. Submit the transaction reference, payment date and amount. A private JPEG/PNG/PDF receipt up to 5 MB is optional.
4. The request says **Awaiting payment verification**. Submission does not activate access.
5. Super Admin checks the actual receiving account, amount, currency and reference, then explicitly confirms that verification. Rejection requires notes.
6. Approval records the verified payment and entitlement change in one central transaction. Retries do not apply twice.

Only one pending submission is accepted per invoice. Rejection permits corrected resubmission. Amount/currency mismatches cannot be approved. Verified references are unique within test/live and currency, including across companies and payment methods. If a legitimate separate transaction has a colliding reference, support must reconcile it with the bank; do not invent a replacement reference.

Private receipts are served through authenticated billing-permission routes with ownership checks and private/no-store headers. There are no public receipt URLs. Payment methods other than QR/bank are disabled as **Coming soon**. No automatic collection exists.

## How are additional licences charged?

Available purchased capacity needs no new payment. For extra licences:

`saved period price × extra licences × remaining seconds ÷ actual period seconds`

Use exact rational contributions and round once at the final currency amount. Monthly and yearly additions preserve the existing renewal date. An early renewal may have already purchased a future period: additions cover all remaining paid periods, using each period's saved price. Original invoice quantities/totals remain unchanged; the period allocation records track subsequent additions.

The saved request shows **Pay now**, the contributing periods, and the next full renewal amount. Additional capacity is available only after verification. A quote expires when its first covered billing period ends; a late submission/review needs a new request and reconciliation of money already received. A charge below the currency's smallest payable unit cannot create a fictitious zero payment; add those licences with renewal instead.

For a legacy agreement renewed in advance, the new paid period starts at the existing access end. Additions through the new workflow start once its first paid period begins; existing access is retained in the meantime.

## When do reductions, plan changes and cancellations apply?

Reduce licences or change plan for the next renewal. A reduction cannot be requested or paid below fresh usage. Resolve usage or revise the request; the application never archives employees automatically.

A paid future change is **funded** until its paid period begins. The scheduler then applies the saved agreement and marks it **applied**. Future paid periods remain visible. Unfunded pending changes can be cancelled. Funded changes require support review because money is already recorded.

Cancel renewal stops renewal reminders. Access ends after the seven-day paid-subscription grace period; cancellation does not remove that agreed grace. It does not refund a payment. Cancel the scheduled cancellation before preparing another renewal. Cancellation does not enable automatic renewal or debit a customer.

## What is the seven-day grace period?

A paid period ending at midnight on 1 May covers normal paid use through 30 April. Grace is 1–7 May; restrictions start at midnight on 8 May. Actual access end and grace timestamps are displayed in the company's timezone. Central billing dates are stored and interpreted in UTC, independently of tenant display timezones.

Renewals paid before expiry or during grace continue from the previous paid-through boundary. After grace, the restart begins when payment is verified. The reviewer sees the proposed activation dates before approval; the actual activated period is shown alongside the immutable original request dates.

There is no automatic grace for a trial. Super Admin can explicitly extend a trial with a reason. Monthly billing retains its original day anchor through short months; yearly leap-day periods return to 29 February in leap years. Changing the billing cycle establishes the appropriate new anchor.

After expiry, authentication, permission-protected billing and the existing authorised payroll export remain available. Company suspension/termination remains separate. Billing remains reachable, but payment does not reactivate a suspended company. Other operational access stays blocked.

## How do non-employee accounts work?

During new-company workspace setup, Super Admin chooses **Administration account — no employee record** (the default in the setup form), or explicitly chooses **Employee with ESS account**. Either uses one licence. Existing employee-linked administrators remain unchanged.

Open **Company settings → Administration accounts** (shown under Settings & Security), requiring `manage_administration_accounts`. Use a named person, unique company email, explicit non-Employee role, and secure initial password. The account has a separate account/security profile, with no fabricated employee record and no personal attendance, leave, salary package or payslip.

Active administration accounts consume licences. Deactivation releases their place. Account managers cannot grant or modify permissions beyond their own; only Company Admin may manage Company Admin accounts. The last active Company Admin cannot be deactivated, demoted, deleted through employee management, or disabled by leaving/ESS controls.

Link an administration account to an existing employee without another login through its edit form. The employee and login then count once. Linking requires ESS credential-management permission as well as account-management permission. Company Admin can convert an employee-linked administrative login back to an administration account from Employees → ESS; a reason and any extra capacity are required. Employee-role accounts cannot be detached as administration accounts.

Initial password setup uses the existing administrator/password workflow. Administration-account passwords require 12 characters, mixed case, numbers and a symbol. Users can change them in My Account. No invitation email is sent automatically. Existing employee-linked administrators are preserved.

Payroll generation, adjustments, OT-triggered draft recalculation and approval use the authenticated user. Leave approval/rejection saves `reviewed_by_user_id` and retains the legacy employee approver only when available. There is no fallback to an unrelated employee. Old actor references remain readable.

## What is stored centrally?

- Country receiving/readiness/tax settings.
- Subscription agreed quantity/rates, cycle, paid-through/grace dates and support extensions.
- Immutable invoice/payment-request snapshots and original line items/totals.
- Submission/review history, verified payments and paid subscription periods.
- Pending/funded/applied/cancelled commercial changes.
- Billing audit/reminder events with tenant identity and appropriately scoped acting user identity.

Tenant databases hold accounts, permissions and operational approval attribution. Currency-aware `BillingMoney` is separate from the INR payroll money helper. Amounts use integer minor units and rational proration; landlord monetary columns have 3-place storage. Model casts preserve BHD precision even after hydration.

Financial payments, paid periods and billing events are deliberately append-only, without soft deletion. Submissions and scheduled changes retain soft-delete support, but no removal action is exposed. Rollback of these migrations is deliberately refused; use an approved backup/restoration procedure rather than dropping financial history.

## What happens to existing companies?

Schema migration does not activate real billing, create historical payments, reprice agreements, change allocations or recalculate payroll. Super Admin sees **Existing agreements to review**. Licence discrepancies are reported in company details.

Existing module access is grandfathered through `legacy_access`. A reviewed plan change saves its feature snapshot and applies it only when that paid period begins, alongside role permissions. Current plan catalogue edits cannot retroactively rewrite that agreement. Existing countries outside IN/BH retain their operational access; this new purchase workflow is limited to India/Bahrain.

## How is it deployed and operated?

1. Run isolated automated tests and review the release evidence.
2. Run `php scripts/apply-subscription-billing.php` for a read-only target preview.
3. Run the same helper with `--apply` after release approval. It backs up landlord and all provisioned non-pending workspaces before any schema changes, applies the landlord migration and existing tenant migration process, then compares old central values and original tenant operational rows. Backups/manifest stay under private `storage/backups/subscription-billing-*`.
4. Keep country real-payment switches off while commercial/tax setup is incomplete.
5. Configure the production scheduler (`php artisan schedule:run` every minute). `billing:maintain` is scheduled hourly with overlap protection. It applies funded periods/cancellations, updates expiry status and writes daily in-app renewal reminders. It never collects money. Retry-safe event keys prevent duplicate reminders. It does not send email.
6. Pilot with actual receiving details and a controlled payment, review its receipt/reference/amount, confirm dates/capacity and reconcile the receiving account before wider release.

SQLite tests exercise retry/rollback/ownership logic. A separate disposable MySQL validation passed nine checks, including simultaneous approval, account activation and licence reduction races. This is not a production load benchmark. Verify the production scheduler, backup restore and receiving-account operations during the controlled pilot.

See [validation evidence](SUBSCRIPTION_BILLING_VALIDATION.md).

## What if Super Admin disables my plan?

Disabling closes a plan to new subscriptions and switches into it. Existing companies keep their saved agreement, access, renewal dates/rates and licence workflows. Already-paid future changes still take effect. New and unpaid switches are checked again when payment is submitted and approved, so a stale request cannot bypass closure. The catalogue remains editable without enabling the plan. See [Plan availability](PLAN_AVAILABILITY.md).

## Plan feature management

Super Admin can edit the nine supported module options under Plans & pricing → Manage features. Existing agreements and saved payment requests remain unchanged; new company agreements freeze features at registration. See [Plan features](PLAN_FEATURES.md).
