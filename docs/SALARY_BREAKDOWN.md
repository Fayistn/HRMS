# Salary calculation breakdown

The read-only page at `GET /payroll/slips/{slip}/breakdown` explains a saved payslip for HR, Accounts and eligible ESS users.

## Page layout

- The employee, payroll month, approval/payment status, Back and Print payslip actions appear first.
- Salary summary shows earnings minus attendance deductions minus other deductions equals net payable. All four figures come from the saved payslip.
- **Unmarked attendance** appears immediately after the salary summary when saved working days have no attendance or approved leave. Its visible date/weekday list has a count, day type, Unmarked status and permission-controlled **Log attendance** links. Zero missing days and legacy unavailable snapshots do not display an invented list.
- Itemised earnings and deductions follow. Zero-value optional rows are omitted; basic salary and overtime remain visible. One-time adjustments include their saved reasons and are already included in the totals.
- Overtime shows the saved hourly rate, confirmed payable duration (with exact minutes), and earning at each rate. For example, INR 150/hour × (90 minutes ÷ 60) = INR 225. Percentage-based rates also explain basic hourly pay and the saved percentage.
- A count of dates whose saved OT inputs required review remains visible outside the collapsed attendance table. It comes from the saved snapshot, not today's confirmation state.
- Attendance deduction shows included days, full unpaid days, half-days and combined unpaid days, followed by two steps: find the daily salary, then apply unpaid days. Each salary rate has its own contribution.
- Salary changes / joining / leaving calculations and daily attendance are Bootstrap collapse sections, closed initially. Missing attendance warnings remain visible before expanding them.
- Tables scroll inside their cards on narrow screens; summary metrics and OT information stack responsively.

## Pending attendance in draft payroll

Batch draft review and printable drafts show **Attendance is incomplete. This salary amount is provisional and cannot be approved yet.** when saved working-day inputs have neither attendance nor approved leave. Employee review rows show the pending-day count and mark their net amount **Provisional**. The individual calculation has a separate **Unmarked attendance** card, a **Provisional salary** badge and a short note beside its saved net amount. Missing dates/counts are separated from unpaid-day calculations; included calendar days describe the employment period, not confirmed attendance.

The card's dates come from `SalaryBreakdownService.unmarked_days`, collected from the same saved daily inputs used for the complete monthly attendance disclosure. On draft slips, eligible attendance managers can open the existing combined attendance page at `GET /attendance?date=YYYY-MM-DD&employee_id=ID&log=1`; the existing manual form preselects that date/employee. Links require an active, non-archived employee and the same company/team/self visibility plus management permissions as the attendance screen. Server authorization and closed-period guards remain authoritative. Payroll readers without attendance management see the list without editing links. Published slips, including ESS, display missing saved dates as **Saved calculation**, without draft-blocking instructions or editing links. The complete month remains in its existing collapsed disclosure.

`PayrollAttendanceSummary` reads only `calculation_snapshot.daily_inputs`; holidays, days off and approved paid/unpaid leave are excluded. It does not infer an absence or change money. Missing or incomplete legacy inputs return an unavailable count rather than a misleading zero. Dates absent from the snapshot retain **Not included in the saved calculation**.

HR records attendance or approves leave, recalculates the draft and reviews it before approval. Merely fixing current attendance does not change the saved draft warning. Existing server-side approval checks recalculate completeness and reject unresolved working days, including direct approval requests; ESS still excludes drafts. Published totals and histories remain unchanged. No migration, deduction-rule change or live payroll regeneration is part of this UI change.

## Calculation and safety

The layout does not calculate new payroll, change deduction rules, or update records. `SalaryBreakdownService` reads saved earnings, deductions, daily inputs and policy snapshots. It does not fetch today's salary, attendance, schedule or OT rate to explain a historical month.

Displayed daily rates and per-rate contributions are rounded for readability. The engine aggregates unrounded contributions before final rounding. Each formula shows its computed contribution; the saved total is displayed separately, so a discrepancy is not disguised as a matching calculation. Existing reconciliation warnings remain visible.

OT is already part of earnings and is not prorated or added a second time. Percentage-based OT uses the saved full-precision basic hourly basis. Dates without snapshot inputs say **Not included in the saved calculation**. Missing working-day records require review rather than an assumed absence. Older slips show available saved amounts and explain which calculation details are unavailable.

Shared print/breakdown authorization remains unchanged: payroll readers can view company slips, while ESS users can view only their own approved or paid slips. Missing or archived parent payroll returns 404. Tenant isolation is enforced.

## Verification

Regression coverage includes saved totals, default collapse state, OT rate/minute/contribution display, basic/gross deduction bases, calendar/fixed divisors, rate changes, joining/leaving, adjustments, rounding, incomplete attendance, break corrections, approval locks, legacy slips, immutable history and access restrictions.

Validation on 11 October 2026:

- The broad isolated SQLite run selected 150 tests across SalaryBreakdownTest, OvertimePayrollTest, V1PayrollTest, TenantPayrollTest, TenantAttendanceTest and OvertimeRateTest. It initially passed 149, with one stale assertion expecting the former **Salary history** heading from an earlier UI change.
- That assertion now expects **Salary & benefits change history**. The final run passed all 60 selected tests covering salary breakdowns, OT and the corrected V1 rendering case (696 assertions). Across the runs, all 150 selected cases were verified successfully. The final run includes the new saved OT review count, its persistence after current confirmations change, zero confirmation, visible rate/time/pay metrics and default collapse state.
- Pint passed for the service and three changed test files.
- The actual Aipsoft September slip was inspected at desktop and phone widths. Its saved INR 18,810 net payable, four missing-attendance days and six OT-review dates remain unchanged. Both disclosures open/close correctly; attendance rows and proration tables scroll within cards without page overflow.
- Isolated rendered fixtures verified fixed OT (90 minutes at INR 150/hour = INR 225) and percentage OT (150%, using the saved 31-day month and 8-hour schedule), including 390px and 320px phone layouts. The printed fixture shows the same INR 225 OT and INR 19,425 net payable. The final normal browser viewport was restored and no browser errors were recorded.

No live payroll regeneration, schema change, migration or financial record update was performed. Legacy missing-detail notices and saved-input discrepancies remain visible; the redesign does not fill in unavailable historical data.

## Daily basic salary and OT earnings (updated 13 October 2026)

The collapsed **Attendance used for this calculation** table includes an **Earnings** column. A briefcase icon identifies basic salary only; a lightning icon identifies confirmed OT pay. Allowances are kept outside the daily cells. Values have no repeated labels or currency prefix in each cell; the legend and currency badge explain them. Bootstrap tooltips support hover, keyboard focus and tapping, with accessible descriptions. Clock, cup and lightning icons identify total worked time, recorded unpaid break and eligible OT. Eligible OT remains part of total worked time, not additional hours. Its tooltip also shows confirmed payable time.

Daily basic earnings use the date's saved monthly basic salary divided by the saved calendar-day count, minus the basic portion of the date's unpaid deduction. The basic loss uses the saved calendar/fixed-30 divisor and unpaid half-day units. Both supported deduction bases include basic salary; in gross mode the allowance portion is shown separately below the table. The two daily fractions are combined before display rounding. A fixed-30 deduction can exceed a calendar-day share; a signed negative basic contribution is retained instead of clamping it to zero. Paid leave, holidays and days off retain their saved salary treatment; missing working-day records retain provisional contributions and review indicators, without inventing an absence.

OT money uses only the saved hourly rate and confirmed payable minutes, divided by 60. Review pending entries show zero payable money and a review icon. Missing date inputs show dashes, not zero earnings; older records without OT details also show unavailable daily OT, without reading current rates or confirmations.

The footer shows aggregate-rounded basic earnings after basic unpaid deductions and saved OT pay. **Add allowances and other amounts** below it shows monthly allowances, any allowance unpaid deduction, OT, one-time extra earnings, other deductions and saved net payable. Basic-only deduction policies leave allowances unchanged. Gross policies retain their allowance loss: the aggregate-rounded basic loss is separated from the authoritative saved total loss, with the remainder assigned to allowances so a cent is not lost or deducted twice. Attendance losses are already included in these adjusted contributions; they are not subtracted again. Other deductions include regular and one-time deductions. One-time earnings are not assigned arbitrary dates.

The split is offered only when the saved basic amount, unpaid loss and included-day count reconcile with daily inputs and all recurring earning components are available. Incomplete/inconsistent legacy data shows an unavailable split and retains the original saved totals. The net equation also requires available OT/adjustment amounts and reconciled saved totals. Daily display rows need not sum exactly to aggregate-rounded amounts. Existing discrepancy warnings remain visible. Viewing remains read-only; no engine, approval, print, ESS access, schema or historical result changes are introduced.

Earlier combined basic/allowance display validation (11 October 2026): the isolated SQLite regression ran 63 cases across SalaryBreakdownTest, PayrollAttendanceSummaryTest and OvertimePayrollTest. It passed 62, with one percentage-OT case encountering a duplicate fixture during setup. That case passed independently on rerun (25 assertions), verifying all 63 distinct selected cases. The regression includes daily amount/icon assertions for basic/gross deductions and calendar/fixed-30 divisors, paid leave/holidays/days off, signed fixed-divisor contributions, salary changes, joining/leaving, missing dates, confirmed/pending OT, aggregate rounding, legacy unavailable OT, unchanged historical inputs and permission restrictions. Pint and PHP syntax checks passed.

The actual tenant page was checked at 1280px desktop and 375px phone widths. Icon tooltips open by tapping, including the saved 19 September INR 787.50 OT earning; the table scrolls inside its card without page overflow. Collapse hides tooltips and the page starts collapsed on reload. Saved totals stayed identical across the final viewing checks (INR 22,750 earnings, INR 1,500 attendance loss, INR 150 other deductions, INR 21,100 net). The temporary viewport was reset. No live attendance edits, OT confirmations or payroll recalculation were performed.

### Basic-only daily earnings validation (13 October 2026)

The isolated SQLite regression passed **63 tests / 855 assertions** across SalaryBreakdownTest, PayrollAttendanceSummaryTest and OvertimePayrollTest. Updated assertions verify daily basic earnings without allowances, full/half unpaid days, unchanged paid leave/day-off/holiday/late treatment, both deduction bases/divisors, salary changes, joining/leaving, missing saved dates, provisional inputs and unavailable legacy/inconsistent splits. Each policy case reconciles adjusted basic plus adjusted allowances plus OT/extra earnings minus other deductions to the saved net amount. Gross/fixed-30 coverage retains the saved allowance deduction including its aggregate rounding remainder. Existing OT, immutable-history, read-only and access cases also passed. Pint and PHP syntax checks passed.

Live desktop/375px phone checks show INR 600 paid-day basic, INR 300 half-day basic and INR 0 full unpaid-day basic for the saved INR 18,000/30-day example. Its monthly explanation shows INR 16,500 adjusted basic + INR 2,000 allowances + INR 2,250 OT + INR 500 bonus − INR 150 other deductions = the unchanged saved INR 21,100 provisional net. Tooltips explain basic-only amounts, tables scroll within their card, the summary has no page overflow, collapse works and the disclosure starts collapsed on reload. The temporary viewport was reset. Viewing did not edit live attendance, salary revisions, OT confirmations or payroll records; no recalculation, migrations or new deduction rules were applied.

### Attendance-pending validation (11 October 2026)

- The isolated SQLite regression selected 105 cases across PayrollAttendanceSummaryTest, SalaryBreakdownTest, V1PayrollTest, OvertimePayrollTest and OvertimeRateTest. The first run passed 104 cases (999 assertions total) and exposed a fixture issue in the new empty-attendance test. Soft-deleted attendance must be restored rather than inserted again. The test also now recalculates through the tenant HTTP endpoint, preserving the same tenant timezone context as approval instead of mixing direct service generation with HTTP approval.
- The final follow-up passed all five selected cases (68 assertions): empty attendance to resolved/approved flow, joining/leaving pending days, legacy unavailable counts and both summary unit cases. Across the regression and follow-up runs, all 105 distinct selected cases passed.
- The empty-attendance test verifies 21 pending working days, zero invented absence deductions, the unchanged INR 33,690 provisional salary, disabled approval, direct approval rejection, read-only viewing, saved warning persistence after attendance restoration, warning removal after recalculation and successful approval. Existing suites cover OT amounts, rounding, basic/gross divisors, leave, holidays, days off, stale inputs, access and immutable history.
- Pint passed for all changed PHP/test files. The actual Aipsoft draft batch, individual breakdown and printable draft were inspected at desktop and 375px phone widths. Warnings/counts are visible, approval remains disabled and page width stays within the viewport. The printable warning is outside the hidden print controls. Temporary viewport overrides were reset.

Validation did not regenerate, approve or alter any live attendance or payroll records. Only the isolated test fixtures perform those writes.

### Separate unmarked-attendance card validation (11 October 2026)

The final isolated SQLite run passed **63 tests / 757 assertions** across SalaryBreakdownTest, PayrollAttendanceSummaryTest and OvertimePayrollTest. Coverage includes card placement after the summary, all 21 pending weekdays for an empty month, date/employee prefill through the existing attendance route, payroll-reader restrictions, read-only ESS/published slips, joining/leaving, exclusion of holidays/days off/approved leave, legacy unavailable inputs, immutable saved dates and money, blocked approval, recalculation, OT rates/rounding and locked periods. Pint passed for the changed service and test file.

The live Aipsoft breakdown was checked at 1280px desktop and 375px phone widths. Dates/actions remain readable, with no page overflow. Opening **Log attendance** for 10 September selects Samyukth and that date in the existing manual modal. The modal was closed without saving, and the browser returned to the breakdown. The complete month stays collapsed by default, while the separate unmarked card remains visible. Temporary viewport overrides were reset. No live payroll recalculation or attendance edit was performed.
