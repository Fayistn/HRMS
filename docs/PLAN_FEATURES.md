# Plan features — 18 October 2026

## Where does Super Admin manage features?

Open **Plans & pricing → Manage features** on a plan card. Check the included modules and select **Save features**. This is global across countries; country prices and plan availability remain separate. Disabled plans can be edited without enabling them. Compact cards list each included module on a separate line, using the saved plan feature options. Empty plans show “No modules included.”

The editor supports employee records/ESS management, attendance, leave, employee documents, salary/payroll/payslips, assets, reports, roles/permissions and the security audit viewer. Feature descriptions explain the scope. Reports also require their source module under new agreements; executive analytics requires attendance, payroll and assets.

Company setup, branches, billing, administration accounts, profile/security and authentication remain available under normal permissions. The existing `multi_branch` and other unrecognised saved plan options are preserved, not presented as working feature switches. This release does not introduce branch-count limits or automatically edit plan descriptions/prices.

## Will existing companies lose features?

No. Editing the catalogue updates only `plans.features` and creates a central audit event. It does not change subscriptions, licence capacity, prices, invoices, payment requests, periods, operational data or plan availability.

New companies snapshot the freshly locked plan features at registration, including their trial. Future catalogue edits cannot change that snapshot. Existing registered/pending companies are not backfilled.

The existing payment workflow snapshots features for a newly requested different plan. That saved request remains authoritative if catalogue features change before payment verification. Already-paid future periods retain their agreement and activate normally. Same-plan renewals and licence additions keep the saved subscription features; existing legacy agreements keep their existing access. The legacy administrative subscription-maintenance workflow is unchanged.

Null snapshots and `legacy_access` agreements preserve prior unrestricted module access. Older explicit snapshots retain their prior defaults for the seven original gates. Assets and reports were previously unrestricted by plans: an omitted key continues that access on old snapshots. New snapshots explicitly save all nine editable booleans. Report source-module checks apply to snapshots that explicitly include the new reports key; old report access is preserved.

## How are restrictions enforced?

`App\Support\PlanFeatures` is the shared feature catalogue, agreement reader and route mapping. `VerifyPlanAgreement` checks the saved subscription rather than current catalogue values. Direct URLs, imports, document endpoints, ESS punches and write requests remain protected. Normal role/ownership permissions still apply; enabling a module does not grant permission to an employee.

Sidebar links, header punches and Home quick actions follow the saved agreement. The existing authorised payroll-export exception remains available for data access after expiry; normal export permissions, tenancy and expiry rules still apply. This is not a record-deletion mechanism. Audit recording continues when the audit viewer is excluded.

## Endpoints and safety

- `GET /landlord/plans/{plan}/features`, `landlord.plans.features`: read-only editor.
- `PUT /landlord/plans/{plan}/features`, `landlord.plans.features.update`: validates every known feature boolean, rejects unexpected keys and preserves country navigation.
- Both require an authenticated active Super Admin; web CSRF protection remains in force.
- `PlanFeatureService` locks the fresh central plan row, validates the form version and updates features/audit within one transaction. Stale conflicting editors must reload. Identical retries are idempotent. Unknown saved options are preserved.
- `plan_features_changed` billing events save the actor, plan, old features and new features. Audit failure rolls back the change.
- Registration and payment-request creation use the same plan lock so a feature save cannot provide a mixed catalogue snapshot.

No schema migration or current-customer conversion is required. The existing JSON `plans.features` and `subscriptions.feature_snapshot` fields are reused.

## Validation results

The guarded, isolated SQLite regression passed **97 tests / 652 assertions** across `PlanFeatureManagementTest`, `LandlordPanelTest` and `SubscriptionBillingTest`. A subsequent run passed **14 tests / 165 assertions** covering document/profile controls, source-module report checks and the employee regression suite. Three tests overlap the first run; the later results are authoritative for those cases. The combined result is **108 distinct tests / 777 assertions**, all passing. JUnit evidence is saved as `storage/framework/testing/plan-features-regression.xml` and `plan-features-followup.xml`.

Coverage includes active Super Admin access, invalid/unknown feature input, missing plans, stale forms, audit rollback, idempotent retries, unchanged agreements/prices/availability/invoices, frozen registration snapshots, paid/future/renewal snapshots, direct module requests, old snapshot compatibility and normal role restrictions. The initial targeted run exposed a missing required `trial_days` value in fictional test setup; it was corrected before the passing regression.

Chrome verified the installed plan-card links, module counts and all nine editor options. The 390-pixel responsive viewport had no overflowing module rows or horizontal document overflow. Unchecking Attendance and cancelling, then reopening, restored its saved checked state. No live feature save or plan-availability change was submitted. The viewport was restored and the editor was left open. Screenshot: conversation workspace `outputs/plan-features-desktop.png`.

Scoped PHP style checks, Blade compilation and changed-file whitespace checks passed. This validation does not include a production load benchmark or a new live payment transaction; country payment-readiness gates remain unchanged.

### Compact plan-card follow-up

Replaced the description/count line with a vertical list of included modules in catalogue order. Reduced padding, heading/pricing sizes and duplicated copy; placed management actions side by side and removed forced equal heights. At the same 1366-pixel desktop viewport, the previous 627-pixel cards became 395, 437 and 480 pixels for the current Starter, Professional and Enterprise data. The 390-pixel mobile check had no horizontal document or feature-list overflow. Toggle confirmation and pricing dialogs opened and cancelled without live changes. Three relevant existing tests passed with 44 assertions (`plan-card-compact.xml`); Blade compilation and scoped whitespace checks passed. Earlier backend suites were not rerun for this presentation change.
