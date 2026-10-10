# HRMS: rebuild or improve?

Reviewed 16 September 2026. Source: `C:\HRMS`.

## Decision

Continue the existing Laravel project. Redesign the payroll domain and selected supporting workflows inside it; do not start the entire application from zero.

This is a substantial improvement project, not a cosmetic cleanup. The code has useful boundaries between controllers, validation requests, services, models and tenant/landlord data. The most serious verified problems are concentrated in business rules and state transitions that can be replaced without discarding unrelated modules.

## What was reviewed

Read project instructions, dependency declarations, routes, middleware, tenant provisioning, payroll and leave services, attendance/scheduling paths, salary schema, selected controllers/models/views, documentation and the existing tests. The source inventory contains 90 application files, 48 Blade views and 13 test files.

Testing is performed in an independent workspace copy with in-memory central SQLite and disposable tenant SQLite databases. The original environment file, credentials file, real databases and employee uploads were not copied or inspected. Application code and data under `C:\HRMS` were not changed.

This is a code and automated-workflow assessment, not a browser usability study, penetration test, MySQL concurrency test or statutory payroll certification. Existing documentation was treated as a set of claims to check, not proof of readiness.

## Automated evidence

All 56 original test cases passed in the isolated review copy. Five added regression checks all failed, reproducing the issues below. The combined run contains 66 cases because the review class also inherits five existing payroll tests: 61 passed and five failed, with 420 assertions. A separate targeted rerun of the five new checks produced five assertion failures and no test errors.

| Additional check | Observed result |
|---|---|
| Paid payroll must not return to approved | Status became `approved` |
| Approved payroll must not be deletable | Batch was soft-deleted |
| Regenerated batch total must equal slip totals | Batch 6,000; slips 7,000 |
| A September joiner must not receive August salary | August net pay was 6,000 |
| Approved unpaid leave must affect pay | Net pay remained 6,000 |

Amounts are synthetic fixtures, not customer data or assertions about legal deduction formulas. Original tests passing means their covered behaviours work; it does not establish payroll compliance or release readiness.

Companion deliverables: `ReviewRegressionTest.php`, `test-results.xml` (combined run), and `targeted-review-results.xml`. The regression class extends the existing `Tests\Feature\TenantPayrollTest`; it is intended for the isolated project test environment, not to run as a standalone PHP script.

The review copy uses a synthetic application key, `APP_ENV=testing`, SQLite for all database connections, an in-memory landlord database, no external database URL, and the project's test defaults for array mail/session and synchronous queues. Production MySQL behaviour was not tested.

## Useful foundations to retain

- Recognisable Laravel organisation: controllers, form requests, services and models.
- Separate central and company database connections, plus provisioning and subscription lifecycle code. This is a useful isolation foundation, not proof that all deployment/session configurations are safe.
- Employee, organisation, asset and document-management building blocks.
- Private document storage and explicit ownership checks in employee document downloads.
- Attendance scheduling foundations, dated schedule assignments, punch records, audit calls and some finalized-record guards.
- Feature tests covering several modules and selected employee privacy boundaries.
- Existing company country, currency and timezone fields. These support future localisation but do not implement country payroll laws.

Keep the current framework and database-per-company architecture for this repair. Neither has been demonstrated to require replacement.

## Priority findings

### 1. Approved unpaid leave does not reach payroll deductions — high

`C:\HRMS\app\Services\Tenant\LeaveService.php:210` and `:220` write `on_leave` attendance for approved leave, irrespective of whether the leave type is paid. `C:\HRMS\app\Services\Tenant\PayrollService.php:145`–`:157` only deduct absent and half-day attendance.

Consequence: approving an unpaid leave request does not, by itself, reduce net salary. Introduce an explicit approved payable/unpaid-day input to payroll, with protection against duplicate deductions.

### 2. Payroll approval is not a consistently enforced lock — high

`C:\HRMS\app\Services\Tenant\PayrollService.php:274` unconditionally changes a batch to approved; `:290` unconditionally marks it paid. `C:\HRMS\app\Http\Controllers\Tenant\PayrollController.php:124` only prevents deletion of paid batches, permitting deletion of approved ones. Regeneration restores soft-deleted batches as drafts.

Consequence: approved batches can be deleted and regenerated, and a paid batch can be changed back to approved through the approval endpoint. Enforce allowed transitions in transactionally locked service operations; preserve approved results through an explicit correction workflow. Hiding buttons is insufficient.

### 3. Payroll uses current active employment rather than period eligibility — high

`C:\HRMS\app\Services\Tenant\PayrollService.php:127` selects currently active employees without evaluating their joining date or employment interval for the requested month.

Consequence: a September joiner can receive an August payslip. Conversely, employees currently inactive can be omitted from periods in which they worked. Resolve eligibility against the pay period, and implement independently validated joiner/leaver proration.

### 4. Draft regeneration can leave stale salary slips — high

`C:\HRMS\app\Services\Tenant\PayrollService.php:208` recomputes batch totals from the selected employees. The loop at `:231` only inserts or updates their slips; it does not reconcile slips for employees no longer selected.

Consequence: the batch total can differ from the sum of its visible slips after an employee is removed from eligibility. Rebuild or reconcile the complete draft slip set atomically, preserving audit evidence where required.

### 5. Salary history and payroll rules need redesign

`C:\HRMS\database\migrations\tenant\2026_08_27_000007_create_tenant_payrolls_tables.php:23` allows one salary-structure row per employee. `C:\HRMS\app\Services\Tenant\PayrollService.php:54` overwrites that row. There is no effective-dated salary structure in this path.

The calculator uses basic salary divided by 30, floating-point arithmetic, fixed named components and manually supplied tax/pension amounts. It does not select a country rules package. A country selector and deduction labels are not statutory calculation support.

Retain the concept of saved payslip amounts and breakdowns, but add effective-dated salary revisions, explicit period inputs, decimal money handling, country-rule versions and complete immutable approved snapshots. Existing saved slip amounts are not automatically recalculated by a salary edit; the missing history primarily affects period-appropriate calculation/recalculation and traceability.

### 6. Leave policies are incomplete

`C:\HRMS\app\Services\Tenant\LeaveService.php:85`–`:94` counts calendar days and assigns the request to its start year. Approval at `:167` uses that same year. Cross-year requests therefore do not split balances; work schedules and holidays do not determine the count. Seeded entitlements in `C:\HRMS\database\seeders\TenantDatabaseSeeder.php:125` are shared defaults, not a validated country policy.

Define explicit counting policies, year allocation and overlap handling. Retain existing approval locking and document-proof checks: those safeguards are already present, despite some older audit notes claiming otherwise.

### 7. Payroll responsibility and publication need further hardening

`C:\HRMS\app\Http\Controllers\Tenant\PayrollController.php:50` and `:92` fall back to the first employee when the signed-in user has no employee profile. That can misattribute preparation or approval. Record the actual authenticated user and separate preparation/approval timestamps.

The printable-slip endpoint checks employee ownership but does not check payroll publication state. The self-service list does filter approved/paid batches, so endpoint-level enforcement needs alignment. This publication issue was identified by inspection, not an additional runtime test in this review.

Tenant authentication and session isolation deserve dedicated cross-company tests before release. Separate databases alone do not prove session isolation, especially if cookies are configured to span subdomains. No exploit is claimed here.

## Why the project can feel messy

The product scope combines platform pricing, multiple countries, assets, schedules, HR and payroll before one customer workflow has been validated. Some Blade screens also combine substantial presentation and interaction logic: employee details has 706 lines, leave has 550, and attendance has 535.

Large files are maintainability signals, not automatic defects. Simplify navigation around daily tasks and extract repeated form/table components gradually. Do not rewrite all screens or change frontend stacks merely to make the repository feel new.

## Recommended sequence

1. Preserve a recoverable baseline and establish version control if it is not already managed elsewhere. No `.git` directory was visible in the inspected project root.
2. Define the first Indian customer segment and supported payroll arrangements with a payroll reviewer.
3. Keep existing company, access, employee and document foundations; add cross-company and session-revocation checks.
4. Replace payroll internals: effective-dated compensation, period eligibility, verified calculation inputs, decimal amounts, immutable results and enforced transitions.
5. Correct leave/calendar integration and reconcile attendance before payroll approval.
6. Simplify the essential screens and defer further pricing/country/analytics expansion.
7. Validate on isolated MySQL as well as SQLite, including concurrent generation/approval, backup restoration and several reviewed payroll cycles.

A complete rewrite would recreate functioning infrastructure while leaving the same unanswered payroll-policy questions. Targeted replacement concentrates effort on the real product risks. This recommendation is based on the inspected code; no reliable completion percentage or delivery estimate can be inferred from file count or passing tests alone.
