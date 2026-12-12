# Plan availability validation — 18 October 2026

## Automated results

**88 distinct tests passed, 546 assertions, no failures or skipped tests.** The latest result for each test is counted once across these isolated PHPUnit reports:

- `storage/framework/testing/plan-availability-regression.xml`: 86 tests, 540 assertions; landlord management, subscription billing and billing money regression suites.
- `storage/framework/testing/plan-availability-visual.xml`: one additional actual-view rendering test, three assertions.
- `storage/framework/testing/plan-availability-final.xml`: two tests, 15 assertions; adds transaction rollback when audit storage fails and strengthens active Super Admin authorization. One authorization test repeats a regression case.

The initial targeted run had 13/14 passing. Its single failure compared a newly inserted in-memory invoice with a reloaded row, including database defaults/types. The test now compares two database-loaded snapshots. The complete subsequent regression passed, including that historical read-only assertion.

All PHPUnit database work used the guarded disposable SQLite environment. No production company, payment or plan availability was modified by tests.

## MySQL results

The extended `scripts/validate-subscription-mysql.php` passed **12 isolated MySQL checks**, recorded in `storage/framework/testing/plan-availability-mysql.json`. It validates three-decimal BHD amounts, proration, subscription/tenant schema, UTC, repeat-safe plan closure without agreement changes, renewal on a disabled current plan, and refusal of stale disabled-target payment approval.

Three multi-process checks cover competing payment approvals, competing account activations, and paid reduction versus activation. The helper created and removed only its two validated randomly named disposable databases. It used fictional companies, references, tax data and receiving information. This is correctness testing, not a production load benchmark.

## Functional protection covered

- Enable/disable, explicit state, retry idempotence, country-selection redirect and actor audit.
- Guest, support-role, inactive Super Admin, malformed state/country and missing plan denial.
- Unchanged existing subscription/company/country-price rows and subscription validity on closure.
- Pricing edits remain available without re-enabling the plan.
- New company registration and direct disabled-target IDs are blocked; all-disabled catalogue prevents new registration.
- Existing legacy renewal/allocation uses saved rates; current disabled plans remain visible to expired companies.
- Managed additions, monthly/yearly renewals, trial migration, reductions, grace renewal and post-grace restart retain normal rules.
- Existing access and INR/BHD precision remain correct.
- Unrelated disabled plans are hidden; pending requests and unpaid scheduled switches cannot bypass new availability.
- Already-paid future changes still apply; repeated settled approval and saved invoice/period history remain unchanged.
- Audit failure rolls back the availability update.

## Browser and static checks

The installed live Super Admin Plans & pricing page loaded in the existing Chrome session. The Starter disable confirmation was opened and cancelled; no live availability update was submitted. The message explicitly preserves access, prices, licences and renewals, with no automatic company migration.

At a 390-pixel viewport the live page had 390-pixel document width. The confirmation occupied x=20 to x=370 (350 pixels), fitting the viewport. The viewport was restored.

Actual Blade output with fictional isolated data demonstrated disabled Starter/Enterprise and active Professional cards. The disabled pricing modal opened correctly. At 390 pixels the disabled-card page also had no horizontal document overflow. All submissions on this visual QA page were disabled. Screenshots were saved in the conversation workspace outputs:

- `plan-availability-live-confirmation.png`
- `plan-availability-live-mobile.png`
- `plan-availability-disabled-cards.png`
- `plan-availability-disabled-mobile.png`

Blade compilation and scoped whitespace checks passed. PHP style checks are run on the changed PHP files. No schema migration or live data conversion is required.

No live plan was disabled or enabled during verification. Real-payment readiness and subscription prices remain governed by the existing billing rollout settings.

## Compact toggle follow-up — 18 October 2026

Replaced the full-width availability actions with a compact switch at the top-right of every plan card. Subscriber counts now sit below the status badge. No backend or database changes were required.

The four targeted availability tests passed with **42 assertions**, recorded in `storage/framework/testing/plan-toggle.xml`: preservation/idempotence/audit, authorization/input validation, transaction rollback, and rendering both switch states. Blade compilation and scoped whitespace checks passed. The earlier full regression and MySQL results above were not rerun for this presentation-only follow-up.

Chrome verification confirmed the live switches are on, keyboard Space opens the Bootstrap disable confirmation, and cancelling leaves all three switches on without submitting an update. Active live cards and disabled fictional Blade output fit a 390-pixel viewport without horizontal overflow; toggle targets remain 44 × 44 pixels. The disabled fixture's submissions were blocked. The viewport was restored and the temporary fixture server stopped. No live plan availability changed. The updated desktop screenshot is `outputs/plan-availability-toggle.png` in the conversation workspace.
