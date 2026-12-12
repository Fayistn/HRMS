# Subscription billing validation

Validation recorded on 17 October 2026. The implementation and additive migrations are installed locally. Real payments remain disabled; commercial setup and a controlled receiving-account pilot are separate release gates.

## Automated coverage

`tests/Unit/BillingMoneyTest.php` and `tests/Feature/SubscriptionBillingTest.php` cover INR/BHD precision, inclusive tax, one user, rates, saved prices, actual-period proration, early renewal, month-end anchors, licence counting/linking/unlinking, capacity, payment approval/rejection/retries, stale agreements, mismatches, receipts, isolation, expiry/grace, cancellation, support extensions, scheduler retries, legacy access and non-employee operational actors.

Relevant existing landlord, employee, leave, payroll, overtime and salary explanation suites were included in the regression runs. After resolving two old overtime actor expectations to use the authenticated user, the latest result for every distinct test is passing: **187 tests, 1,819 assertions, no remaining failures or skipped tests**. Repeated tests across runs are counted once. The final provisioning run passed 23 tests, including the new one-licence administration owner without a fabricated employee. The full overtime run passed 44 tests and 523 assertions.

JUnit evidence is in `storage/framework/testing/subscription-regression.xml`, `subscription-final.xml`, `subscription-acceptance.xml`, `subscription-overtime.xml` and `subscription-provisioning.xml`. Later runs supersede earlier results for the same test. These PHPUnit runs used guarded isolated SQLite databases.

## MySQL and concurrent actions

`scripts/validate-subscription-mysql.php` passed **nine checks** in two randomly named disposable MySQL databases. These cover migrations, fictional catalogue setup, three-place BHD storage, aggregate proration, allocation, UTC timestamps and three real multi-process races:

- Two approvals of the same payment apply the purchase once.
- Competing account activations cannot exceed purchased capacity.
- A paid licence reduction competing with account activation retains the capacity invariant.

The helper removed only its two explicitly named disposable databases. Results are saved in `storage/framework/testing/subscription-mysql.json`. This is correctness testing, not a production load benchmark.

## Installed migration and historical data

The release helper backed up the landlord database and 13 provisioned, non-pending workspaces before migration, then applied the additive landlord and tenant migrations. It verified original central values, including existing monetary values, and original employee, user, attendance, payroll, payslip and leave-request rows. Result: **historical records verified unchanged**.

Backup manifest and dumps: `storage/backups/subscription-billing-20261017-122049`. No past payments were invented, no commercial rates or allocations were changed, and no actual payroll was recalculated. No country receiving/readiness configuration was created by migration.

## Interface checks

Actual Blade views were rendered with clearly fictional isolated test data and inspected in the browser: company billing, payment request/review, country settings, platform overview, company subscription, administration accounts and non-employee profile. Desktop and 390-pixel mobile billing/review layouts had no page-width overflow. Print media hides navigation, payment submission and review controls. The non-employee profile exposes account/security controls without personal employee attendance panels.

PHP formatting checks, Blade view compilation and `git diff --check` passed.

The final live check used the user's existing signed-in Chrome session. Aipsoft's billing page showed its preserved trial/agreement, four used places, unconfigured agreed rates and disabled real payments. Administration accounts and its blank creation form rendered successfully, and Company settings linked to both new modules. The Super Admin billing overview and India/Bahrain country settings rendered successfully; both countries remained test-only with readiness and pilot switches off. No payments, accounts or settings were submitted or changed during these checks.

The live billing page measured 1,351 content pixels within a 1,366-pixel desktop viewport, and 375 content pixels within a 390-pixel mobile viewport: no horizontal page overflow. The temporary mobile viewport was reset. Desktop/mobile screenshots are saved with the workspace delivery evidence as `subscription-billing-live.png` and `subscription-billing-live-mobile.png`.

## Release gates

Country prices, actual receiving information, reviewed applicable tax treatment, refund policy and a controlled receiving-account pilot still need commercial/operational decisions. Real payments remain disabled until country readiness is explicitly completed. Automatic collection and payment gateways are not enabled.

The production scheduler must run Laravel's scheduler every minute; the retry-safe billing maintenance command is scheduled hourly and writes in-app reminders without collecting payments. Backup restoration and receiving-account reconciliation remain pilot checks. Bahrain subscription precision is supported; Bahrain payroll is outside this release.
