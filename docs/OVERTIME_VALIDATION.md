# Overtime implementation verification — 11 October 2026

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
