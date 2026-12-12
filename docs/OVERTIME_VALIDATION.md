# Overtime implementation verification — 11 October 2026

## Employee dropdown filter — 13 October 2026

Employee order was replaced with an Employee dropdown built from the already permission-scoped OT entries. The selected employee ID and confirmation filter apply together; All employees restores the authorized list. Same-name employees remain distinct, hidden checked entries are deselected/disabled, and no aggregate cards or sorting controls remain.

Four frontend checks passed for chronological grouping, combined employee/confirmation filters and empty results, same-name employee IDs, and selected-minute bounds. Live checks showed Samyukth P's seven entries without another employee's data, Basheer's four unconfirmed entries under the combined filters, cleared hidden selections, and all 18 entries restored by All employees + All entries. Desktop and 375px mobile layouts passed; no OT confirmation or payroll write was submitted. This is a view/filter change with no calculation, endpoint, permission or schema change.


## Simplified OT controls — 13 October 2026

At the user's request, all three aggregate minute cards and the general Sort by control were removed. Confirmation filtering remains, with Employee order A–Z / Z–A and chronological dates within each name. The unused aggregate calculations and other comparator branches were removed. Individual eligible/payable minutes, selected-entry validation, hidden-selection clearing and automatic draft recalculation remain.

Three frontend cases passed for both name directions/date ties and valid-zero/invalid minute handling. Live desktop and 375px mobile checks verified the removed cards, both name orders, confirmed/pending filtering, excessive-minute highlighting/disabled confirmation, hidden inputs remaining disabled, and contained table scrolling. Browser changes were cleared without submitting OT. Payroll calculation and transaction services were not changed by this simplification; the broader financial validation below records the preceding implementation run.


## Sorting, minute totals and automatic draft refresh — 13 October 2026

- Final coverage: **104 unique PHP cases passed** across OvertimePayrollTest, OvernightAttendanceTest, SalaryBreakdownTest and V1PayrollTest, plus **11 frontend sorting/minute validation cases passed**. PHP formatting and diff whitespace checks passed. PHP cases use isolated SQLite databases.
- The initial 103-case run had 99 passes, two expectations of the former manual-recalculation workflow, and two new fixture import errors. After correcting the imports and expectations, seven targeted cases passed (94 assertions), including the new attendance-only reviewer case. A direct service approval in one test used a different time zone from web confirmation; it now verifies approval through the actual tenant HTTP middleware. No approval/fingerprint guard was removed. The combined latest-case report has no remaining failures.
- Reports: `storage/framework/testing/ot-review-improvements-results.xml`, `ot-review-followup-results.xml`, and `ot-review-final-results.json`. A renamed legacy manual-recalculation case is superseded by the automatic-refresh/history case.
- New checks cover partial/zero confirmation updating current drafts and fingerprints, multiple dates/months recalculating each affected draft once, preserved unrelated months, missing and archived batches remaining untouched, full transaction rollback when the second generation fails, attendance-only permissions with the existing processor fallback, percentage rate reconfirmation after schedule changes, approval, and immutable published/archived history. Existing amount/rounding, deduction, leave/break, overnight, ESS and isolation cases were included.
- Live browser verification checked all ten sort orders, confirmed/pending filtering, displayed eligible/confirmed totals, customized selected minutes, invalid input, reduction-reason markers, clearing hidden selections and aggregate selection. The observed sample had 3,100 eligible minutes, 2,234 confirmed payable minutes, and 2,507 selected minutes when all displayed rows were checked; unconfirmed filtering showed 273 eligible minutes. All test selections were cleared without submitting live OT or payroll actions.
- Desktop and 375px mobile layouts were checked; the table scrolls within its container rather than widening the page. Original review messages remain readable under per-employee details. Review overtime opens and scrolls to its section. No schema change or tenant migration is required. Existing MySQL lock patterns are reused; isolated SQLite checks do not simulate MySQL concurrency/load.


## Automatic calendar/schedule percentage OT — 11 October 2026

New percentage revisions derive the hourly rate from actual payroll-month calendar days and the employee's applicable standard working minutes, excluding unpaid breaks. HR no longer enters monthly hours. The percentage rule is stored in the revision; derived rates and their basis are saved with daily OT confirmations and payroll snapshots. Fixed rates and legacy explicit-hours revisions retain their original behavior. This section supersedes the manual company-hours setup below.

- Initial isolated acceptance run: **21 tests passed, 183 assertions**, zero failures/errors. Log: `storage/logs/automatic-ot-targeted.txt`.
- Wider isolated regression: **158 tests, 1,907 assertions; 157 passed and one existing same-day punch fixture failed** (`storage/logs/automatic-ot-regression.txt`). The fixture used the real Dubai clock and crossed midnight during its simulated five-minute shift. It now freezes a daytime timestamp; attendance business logic is unchanged.
- Final focused recheck: **8 tests passed, 53 assertions**, zero failures/errors (`storage/logs/automatic-ot-final.txt`), including that punch test, missing-clock-in protection, the read-only schedule endpoint/stale-token permissions and automatic-rate arithmetic. Across these runs, **158 distinct selected tests passed after the fixture fix**; this is not a claim that the entire repository suite passed in one invocation.
- Pint passed for the changed PHP files after formatting existing route imports/type references. Route PHP syntax validation passed. The wider suites cover OvertimePayrollTest, SalaryBreakdownTest, V1PayrollTest, TenantPayrollTest, TenantAttendanceTest, TenantRolePermissionMatrixTest and OvertimeRateTest.
- Actual MySQL salary form verified read-only: INR 18,000 / (30 × 8 hours) = INR 75 basic/hour, at 150% = INR 112.50 OT/hour. October's 31 days gives INR 72.58 basic/hour and INR 108.87 OT/hour. Changing basic salary to INR 24,000 and percentage to 200% gives INR 193.55 OT/hour in October.
- Fixed/percentage switching and OT-disabled required/disabled fields checked. Desktop 1280×900 and mobile 390×844 layouts have no page overflow; mobile fields stack. The rendered isolated salary calculation also displays its saved 31-day basis and INR 163.31 OT earning on desktop/mobile. Screenshot artifacts: `outputs/automatic-ot-desktop.png`, `automatic-ot-mobile.png`, `automatic-ot-live.png`, `automatic-ot-breakdown-desktop.png` and `automatic-ot-breakdown-mobile.png` in the task output workspace. Temporary viewport overrides were reset; live form edits were cancelled without saving.
- No live employee rate was saved, no payroll was recalculated and no schema change is required. The old company setting is ignored, then removed from its policy JSON on the next normal settings save. Legacy revisions retain their own saved basis independently.

Automated coverage includes 28/29/30/31-day months, exact scheduled-minute arithmetic, unrounded percentage conversion, aggregate pay rounding, mid-month salary changes, individual schedule assignments, invalid/missing schedules, stale confirmation and draft rejection, required regeneration, read-only preview, stale form tokens, permission restrictions, legacy rates and unchanged published explanations. Configuration is a company payroll policy, not a statutory rate default. Tests use isolated SQLite databases; MySQL browser checks do not replace production concurrency/load validation.

## Earlier explicit-monthly-hours percentage OT verification — 11 October 2026

Percentage OT is now connected to the actual Salary & Benefits form and payroll; the earlier helper-only preparation is superseded. Company settings stores an optional explicit monthly-hours basis, with no assumed number. Revision history, employee profile, attendance/payroll OT review and saved calculation explanations display the saved percentage basis.

- Isolated regression: **94 tests passed, 926 assertions**, across OvertimePayrollTest, SalaryBreakdownTest, V1PayrollTest, TenantPayrollTest and OvertimeRateTest. Log: `storage/logs/percentage-regression.txt`.
- Final targeted verification after the stale-company-hours safeguard: **6 tests passed, 112 assertions**, zero failures/errors. Log: `storage/logs/percentage-final.txt`. These recheck five cases in the regression and add one stale-form/permission case, for **95 distinct passing tests** in this percentage feature verification.
- Initial targeted run: four tests, 74 assertions, passed (`percentage-tests.txt`). Twelve unit cases cover explicit arithmetic, decimal inputs, unrounded intermediate handling and invalid bounds.
- Pint passed/fixed formatting for changed PHP files. No schema migration, live salary change or payroll recalculation was performed.

Confirmed examples: INR 18,000 / 240 hours × 150% yields INR 112.50/hour; 90 confirmed minutes adds INR 168.75 and reconciles net payable to INR 21,168.75. A mid-month basic salary change to INR 24,000 uses INR 150/hour thereafter; two 90-minute entries pay INR 393.75 total. A posted fake derived rate is ignored. Missing company hours, zero basic salary, invalid percentages/hours and stale displayed hours are rejected. Clearing/changing company defaults preserves existing revision rates and valid confirmations; published explanations remain unchanged and read-only. Employee roles cannot configure salaries or company hours.

Actual Aipsoft salary fields and Company settings were verified in the browser without saving demo employee rates. The configured isolated fixture showed basic hourly pay 75.00 and OT rate 112.50. Desktop and 390×844 mobile layouts were checked; mobile document width remained 390 pixels. Fixed/percentage switching and disabled-field requirements were verified. Screenshots: `outputs/percentage-ot-live.png`, `percentage-ot-desktop.png`, `percentage-ot-mobile.png` in the task output workspace.

Remaining scope: the monthly-hours basis is explicitly configured by the company; schedule-derived monthly hours and different holiday rate tiers are not implemented. Hourly configured rates use two currency decimals. Automated arithmetic/workflow verification used isolated SQLite databases; the actual MySQL app was checked read-only for this extension. See OVERTIME_PERCENTAGE.md for operation and rounding.

## Automated results

All tests used isolated SQLite landlord/tenant databases. The test bootstrap refuses live/non-SQLite databases.

- Initial broad payroll, breakdown, attendance, privacy and Money regression run: 116 tests, 1,574 assertions, 111 passed and five failures. The failures identified an informational-attendance OT regression, a compact-duration expectation and an SQLite raw-value comparison. These were fixed and rechecked.
- Expanded breakdown/attendance/OT run: 85 tests, 1,312 assertions, 82 passed. Three new month-length fixtures did not explicitly configure an applicable OT revision; the fixtures were corrected without changing the effective-date/no-backfill rule.
- Final OT acceptance and previously failing attendance/history checks: **31 tests passed, 362 assertions, zero failures/errors**. This includes all 27 OT cases and the four attendance/history regression cases. An earlier final pass rejected one fixture attempting to reuse an existing revision date; the 31-day fixture now uses July.
- Across these runs, **121 distinct tests passed after fixes**. This is the union of the selected regression/acceptance tests, not a claim that the entire repository test suite was run in one invocation.
- Pint passed for all 18 changed/new PHP classes, models, migration and test files. All compiled Blade views passed PHP syntax validation.

Actual JSON reports are in `storage/logs/ot-regression-results.txt`, `ot-final-regression.txt` and `ot-acceptance-results.txt`.

Coverage includes integer minute/rate arithmetic, aggregate rounding, multiple effective rates, 28/29/30/31-day months, basic/gross and calendar/fixed-30 absence deductions, bonuses/other adjustments, joining/leaving, paid/unpaid leave overlaps, holidays/days off, breaks and their approval workflow, missing/conflicting punches, missing schedules, partial/zero confirmation and required reasons, invalid bounds, atomic bulk confirmation, stale forms/contexts, regeneration, finalized and archived periods, immutable published explanations, legacy slips, ESS ownership, team-rate privacy and tenant sessions. CSV exports and printed slips include saved OT earnings.

## Interface checks

Rendered pages from isolated fixtures were inspected in the browser, alongside the actual Aipsoft salary settings and its historical breakdown. Desktop and 390×844 mobile checks covered the salary form, confirmation controls, calculation page and printed-payslip view. Tables scroll within their containers; the page itself does not overflow. Attendance details start collapsed. Selecting an OT entry enables its fields; reducing minutes makes the reason required and shows its asterisk. The reviewed time uses the tenant time zone.

The fixture calculation reconciles INR 21,225 earnings − INR 1,800 attendance deductions = INR 19,425 net payable. It separately shows 90 confirmed minutes at INR 150/hour = INR 225 OT, and the two-step INR 18,000 ÷ fixed 30 = INR 600/day; INR 600 × 3 = INR 1,800 deduction.

## Database rollout

Applied only `2026_10_10_000001_add_overtime_pay` through the existing `v1:upgrade` process to **tcs, v1india, aipsoft and test-a**. Every new OT column was verified. SHA-256 comparisons of complete saved payslip rows before/after matched for all four tenants. No live payroll was regenerated, approved or paid, and no employee OT rate was automatically configured.

Other existing demo tenant entries lack a provisioned database or the prerequisite attendance/salary-revision tables. They were skipped, without provisioning, resetting or upgrading unrelated schemas. The rollout report is saved in the task output directory as `ot-tenant-upgrade-results.json`.

## Practical limits

- Existing salary revisions remain OT-disabled until HR creates an explicit dated revision.
- Open drafts require regeneration under the new policy. Published payroll remains authoritative.
- Existing payroll country/currency restrictions are unchanged (current salary engine: India/INR). This work adds no statutory rate defaults or new country support.
- One hourly rate applies to all qualifying dates; no holiday rate tiers, weekly limits, overnight attendance or payment transfer is introduced.
- Arithmetic/workflow tests ran on SQLite; MySQL verification covered additive migration, preserved payslips and live read-only screens. No concurrency/load benchmark or physical punch-device integration was performed.

Setup and business rules: [OVERTIME_PAY.md](OVERTIME_PAY.md).
