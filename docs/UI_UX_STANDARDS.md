# UI/UX & Frontend Standards (Bootstrap 5 + jQuery)

## Verified attendance (17 October 2026)

Attendance settings uses responsive policy/office/arrangement cards and a no-attendance Test verification action. All ESS punch forms share the Verifying state and duplicate-click protection; failures offer Retry and Request correction through Bootstrap UI. Attendance Corrections separates claimed punch times from submission timestamps, reuses the company AM/PM input and presents HR calculation warnings before approval. Owning employees and attendance managers can view read-only verification details through shield actions. No continuous tracking. See [Verified attendance](VERIFIED_ATTENDANCE.md).

## 1. Design System & Style Guide

To maintain an industrial, modern, and user-friendly interface throughout the application:

* **CSS Framework**: **Bootstrap 5.3** (via CDN or local compiled assets).
* **Scripting**: **jQuery 3.7+** for dynamic AJAX interactions, DOM events, and modal handlers.
* **Icons**: **Bootstrap Icons (v1.11+)** or **FontAwesome 6**.
* **Typography**: **Plus Jakarta Sans** or **Inter** for clean readability.
* **Data Visualization**: **Chart.js** or **ApexCharts** for HR analytics and attendance charts.

---

## 2. Color Palette Tokens

```css
:root {
    --hrms-primary: #4f46e5;       /* Modern Indigo */
    --hrms-primary-hover: #4338ca;
    --hrms-secondary: #64748b;     /* Slate */
    --hrms-success: #10b981;       /* Emerald */
    --hrms-danger: #ef4444;        /* Crimson */
    --hrms-warning: #f59e0b;       /* Amber */
    --hrms-info: #0ea5e9;          /* Sky Blue */
    --hrms-dark-bg: #0f172a;       /* Dark Base */
    --hrms-card-bg: #ffffff;
    --hrms-card-border: #e2e8f0;
}
```

---

## 3. Layout Structure & Navigation

### A. Two-Tier Layout Architecture
1. **Landlord Layout** (`resources/views/layouts/landlord.blade.php`):
   - Dedicated Super Admin navbar, tenant switcher, plan monitor, and platform health stats.
2. **Tenant Layout** (`resources/views/layouts/tenant.blade.php`):
   - Collapsible modern sidebar navigation.
   - Top navbar with current Company Name, Branch Selector, Notification Bell, and User Avatar with dropdown.
   - Main container with breadcrumb navigation and action toolbar.

### B. Responsive Grid Rules
- **Mobile First**: All forms and data cards stack smoothly on `< 768px` viewports.
- **Sidebar Collapse**: On mobile screens (`< 992px`), the sidebar collapses into a drawer triggered by a burger toggle button.
- **Responsive Tables**: All data tables wrapped inside `<div class="table-responsive">` with pagination and search filter.

---

## 4. UI Component Patterns

### A. Stat / Metric Cards
```html
<div class="card shadow-sm border-0 rounded-3">
    <div class="card-body d-flex align-items-center justify-content-between">
        <div>
            <span class="text-muted small fw-semibold text-uppercase">Total Active Employees</span>
            <h3 class="fw-bold mb-0 text-dark mt-1">128</h3>
        </div>
        <div class="rounded-3 p-3 bg-primary-subtle text-primary">
            <i class="bi bi-people-fill fs-4"></i>
        </div>
    </div>
</div>
```

### B. Status Badges
* `Active` / `Approved` / `Paid`: `<span class="badge bg-success-subtle text-success border border-success-subtle">Active</span>`
* `Pending` / `Draft`: `<span class="badge bg-warning-subtle text-warning border border-warning-subtle">Pending</span>`
* `Rejected` / `Expired` / `Terminated`: `<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Terminated</span>`

### C. Forms & Modals
* Floating labels or crisp top labels with clear placeholder helpers.
* Every control with the HTML `required` attribute is marked with a subtle red asterisk `*` on its associated label. The shared `partials.required-field-markers` component enforces this across landlord, tenant, modal, and login forms and responds when a field becomes conditionally required.
* Modals triggered via standard Bootstrap 5 API `data-bs-toggle="modal"` with AJAX form submission via jQuery.

### D. AJAX Action & Alert Standard
* All delete and destructive operations must trigger a confirmation dialog (e.g. SweetAlert2 or Bootstrap confirmation modal).
* Successful actions display toast notifications in the top-right corner.

### Attendance submodule navigation (4 October 2026)
OT confirmation has separate **Confirmation** and **Employee** dropdowns. Employee shows names from the already authorized OT rows; choosing a name filters by employee ID, and All employees restores the full selection. Matching names receive an ID suffix so the choices are distinguishable. Employee order, general sorting and all three aggregate minute cards were removed at the user's request on 13 October 2026. Per-entry eligible/payable values remain in the table. Both filters apply together and clear hidden selections; rows are grouped by name/ID and chronological date. Invalid selected minutes are highlighted and keep confirmation disabled. The approval review uses one compact card per employee with badges and Bootstrap-collapse details instead of a long expanded issue list. All original saved messages and approval restrictions remain. See OVERTIME_PAY.md for transactional automatic draft recalculation.

The attendance footer also shows **Status**, reflecting the current dropdown selection immediately, including all six status options and the Use suggested status action. It remains the selected value when server review suggests a different status; the existing warning/exception workflow stays in the form. All three footer items wrap on small screens. This addition only displays the choice and does not change status validation or attendance calculations.

The manual Add/Edit Attendance modal footer shows **Working time** (after the unpaid break) and **Break time**, using compact hour/minute values above the action buttons. One shared partial serves both forms, including manual logging from the monthly matrix. Totals come from the existing server review duration, so scheduled/default breaks, custom breaks, overnight dates and time zones use the same calculation as saving. Values clear during changes, missing/invalid inputs and failed checks; completed zero-minute values display `0m`. The footer remains visible while the body scrolls and wraps on phones. Duplicate worked/break text is removed from the schedule review context. This display introduces no calculation, schema or permission changes.

Verification (13 October 2026): 65 tests / 1,135 assertions passed across TenantAttendanceTest, OvernightAttendanceTest and CompanyTimeFormatTest on isolated SQLite databases. Live UI checks covered the saved 4h58m/1h example, zero and default breaks, invalid excessive breaks, incomplete punches, next-day 8h/1h, a short entry with 0m/30m then 30m/0m, and switching employees without stale values. The footer was checked on a 375px phone and desktop/laptop widths. Changes made during browser checks were cancelled; no live attendance was saved. JUnit results: storage/framework/testing/attendance-modal-footer-results.xml.

Daily management cards use distinct saved status counts: Present excludes Late Arrivals and Half Day. Its helper text makes this explicit. The Absent helper says "Marked absent or no record"; it does not imply missing entries are confirmed absences for payroll. A conditional "Recorded as holiday" note accounts for saved holiday entries. The existing responsive six-card grid and ESS personal summary remain in use.

Verification (13 October 2026): all 42 TenantAttendanceTest cases passed with 897 assertions in isolated SQLite databases; formatting passed. Coverage includes the four-person/two-half-day example, distinct present/late/absent/leave/holiday counts, scoped totals, read-only viewing, ESS privacy and existing attendance/break workflows. The live Aipsoft 23 September page shows 4 total, 0 present, 2 half-days and 2 absent/no-record entries. The card grid was checked at desktop width and 375px; no live attendance was changed.

The Attendance group contains Attendance records, Work Schedules and Break Time Corrections. Attendance records keeps the previous daily attendance layout and monthly matrix in one page, with two view buttons. Manual logging opens its original modal on either view, with the same preview, daily break input and HR exception validation. Schedules and break request lists remain separate submodules. No separate Daily Attendance or Manual logging sidebar item is displayed. The modal is hidden from employees, and monthly data is scoped by existing attendance permissions. Mobile users can dismiss the sidebar by tapping outside it. No database changes are required.

Verification: attendance regression checks passed, including daily/monthly manual saving, preserved values after validation errors, employee page/route restrictions and old URL redirects. Popup and page layouts checked at 390px and 1280px. Blade compilation and PHP formatting checks passed.



### Monthly matrix time cells (10 October 2026)
Recorded day cells use a status badge and bold working duration on the first line, followed by compact pause/break and plus/overtime indications without labels inside the cells. A shared legend explains these values. A single keyboard-accessible popup opens on click or tap, closes with Escape, its close button or outside interaction, and returns focus when closed by keyboard/button. Employee names are escaped in attributes and inserted as text. The matrix scrolls within its container; employee names stay visible on desktop and the popup becomes a bottom panel on mobile. No separate popup is generated for every cell.

Verification: 38 attendance tests passed (807 assertions), including saved daily values after schedule changes, zero/pending/legacy records, escaped employee names and employee-only data. PHP formatting and Blade compilation passed. The actual demo page was checked at 1280×900 and 390×844, including popup values, Escape/focus return, mobile close and contained horizontal table overflow. No browser console errors were observed. Screenshots are saved in the task's outputs directory.

### Payroll adjustment maintenance (10 October 2026)
Saved adjustments appear in a responsive table above the existing add form on payroll review. Drafts show Edit and Remove only to users with processing permission. Edit uses one shared Bootstrap modal prefilled from escaped data attributes; validation/business-rule failures retain input and reopen the relevant modal. The add form retains its own input separately. Required controls have one required-field-marker asterisk per label. Removal uses the shared SweetAlert confirmation with employee, type and amount before submission. Locked batches retain the read-only list and explain that changes are unavailable.

Verification: 30 payroll tests verified across the main run and targeted reruns. Coverage includes earning/deduction edits, employee reassignment, reconciled totals/slips, before/after audit records, soft removal, rollback on failed recalculation, input retention, unchanged-value recalculation, parent-payroll binding, reader/employee restrictions and approved/paid protection. PHP formatting and Blade compilation passed. The real Aipsoft draft was checked at 1280×900 and 390×844 for list controls, prefilled editing, one asterisk per required field and contained width; removal confirmation was opened and cancelled. Its existing adjustment and payroll totals were preserved during browser inspection. Screenshots are saved in the task outputs directory.


### Monthly attendance compact and detailed views (10 October 2026)
The monthly sheet opens in compact mode with the original status-only day cells. An icon above the table expands the sheet to show the existing working time, daily unpaid break and included overtime; the minimise icon returns to compact mode. The shared duration legend is shown only in detailed mode. Recorded days open the same full time breakdown in either mode. The toggle supports keyboard use, announces its expanded state, closes any open detail popup and resets horizontal scrolling. Each page load starts compact. The table scroll remains contained on smaller screens; filtering, permissions, attendance calculations and monthly totals are unchanged. This is a view change only, with no database migration or data writes.


### Employee submodules: Salary & Benefits and ESS (10 October 2026)
Employees now groups Employee records, Salary & Benefits and ESS (Employee Self-Service). ESS is the administrator's account-management page, not a new employee role or a replacement for the employee dashboard. Its employee list supports search and login-status filters; dedicated account pages reuse the existing reset/provision and access-toggle services. These routes require view_employees plus manage_employee_credentials or manage_employees. Employee profile and edit screens link to ESS rather than duplicate its credential form. Profile updates without credential fields preserve active status, role and password while continuing to synchronise work/login email. Legacy credential submissions remain restricted to credential managers. Add New Employee saves the profile and job details only; salary and ESS credentials are configured after saving through their dedicated submodules. The creation endpoint rejects salary/account setup fields, so it cannot bypass the salary or ESS permissions. The saved profile shows permission-controlled next-step links. A new profile has no login account or salary revision until explicitly configured. Payroll review continues to block approval of employees with missing salary. Bank and insurance details remain part of the employee profile.

Salary & Benefits owns the existing compensation package and dated revision form. Payroll links to this same page. Its canonical GET URL is /employees/salary-benefits; /salary-structures redirects there with filters preserved. Existing PUT salary endpoints, permissions (view_payroll plus manage_salary_structures or process_payroll), effective-date rules, history and payroll locks remain unchanged. Current package display and prefill read the latest effective revision, falling back to existing initial salary data for employees without revisions. Future revisions appear in history without taking effect early. General profile editing cannot change basic salary directly. No tables or migrations are added, and ordinary employees cannot access these administration submodules.

### ESS personal attendance summary (10 October 2026)
Employee daily attendance uses one compact My attendance card with the selected weekday/date and six labelled values: Status, Clock in, Clock out, Working time, Unpaid break and Overtime. Values use two columns on mobile, three on tablet and six on desktop. Status retains its existing badge style; missing records use a neutral No record badge in both summary and list. A short helper explains that overtime is included in working time, or that durations are available after clock-out. Today's punch controls remain separate from the selected-date summary. The punch card no longer states a fixed 09:00 AM shift start.

Verification: six targeted attendance tests passed (113 assertions), covering selected-date ownership, saved values after schedule changes, missing/pending/zero/legacy durations, employee access restrictions, management and team scopes, monthly privacy and existing manual logging. PHP formatting and Blade compilation passed. The actual ESS view was rendered through an isolated SQLite test request and inspected at 1440×900 and 390×844; all six values fit the responsive card without page overflow. This visual check used a test employee, without logging into or changing a live demo employee account.

### Salary calculation breakdown (10 October 2026)

The 11 October redesign presents a compact salary summary, itemised earnings/deductions, explicit OT rate/time/earning metrics, and two numbered daily-deduction steps. Optional zero rows are hidden, while basic salary and OT stay visible. Salary proration and attendance details start collapsed. OT that required review in the saved calculation has a visible notice, distinct from confirmed payable OT. Percentage OT explains its saved basic-hourly basis and percentage without treating rounded display values as calculation inputs. See SALARY_BREAKDOWN.md for layout, historical safety and validation.
Payroll review and ESS payslip lists link to a dedicated Salary calculation breakdown page. It presents employee/month, approval/payment badges, Back and Print payslip, a four-value salary equation, itemised earnings/deductions and adjustment reasons. Counts explain included calendar days, full unpaid days, unpaid half-days and their combined total. Formula cards show the saved deduction basis/divisor, compact applicable date ranges and one combined result; different rates are aggregated before final rounding. Date-range salary rates and component calculations explain proration.

Attendance used for this calculation is a Bootstrap collapse, closed on every fresh page load. Its table includes all dates, weekday, saved day type, attendance/approved leave, punch times in the company time format, recorded work/break/overtime and salary effect. Review markers identify missing/incomplete/conflicting records or unpaid attendance on non-working days without changing recorded amounts. Tables scroll inside their containers on mobile; totals use two columns and itemised cards stack. Older slips have an explicit missing-details notice. Reasons and employee labels are escaped.

Verification: 53 distinct tests passed. The main payroll/privacy/money run passed 52 tests (521 assertions); five final targeted checks passed (105 assertions), rechecking four deduction-policy combinations and adding the non-working-day review case. Coverage includes basic/gross and calendar/fixed-30 deductions, 28/29/30/31-day months, aggregate rounding across salary changes, joining/leaving proration, paid/unpaid leave overlap, missing/zero/incomplete/overtime records, immutable historical explanations, older/partial snapshots, escaping, ownership/publication, archived parents and tenant sessions. Existing payroll generation/approval/payment/adjustment/print regressions passed. PHP formatting and Blade compilation passed. Actual Aipsoft payroll review, calculation and print views were inspected; desktop 1440×900 and mobile 390×844 layout checks confirmed the disclosure starts collapsed, all 30 September dates render and table overflow stays inside its container. No live payroll was generated, recalculated or approved for verification.

### Record employee leaving (10 October 2026)
Add New Employee no longer collects a last working date or offers Resigned/Terminated. Create the employee profile first. Its Record employee leaving button opens a small Bootstrap modal with leaving status and last working date. Existing departures show Edit leaving details and their saved date in Employment Details. The action requires view_employees plus edit_employees or manage_employees; both required fields are marked. Validation errors reopen the modal in a dedicated error bag. This action records completed departures only (joining date through tenant-local today), atomically sets Resigned/Terminated and disables ESS login without deleting employees, users, attendance, salary history or slips. Old/new status, date and login state are audited; identical submissions do not duplicate events. Existing profile edits retain their leaving-date field but use the same service protection against changes affecting approved/paid payroll, including archived batches. Open payroll uses the inclusive last working date for eligibility and proration; changed draft inputs require recalculation. No schema changes or migrations.

### Overtime confirmation and salary explanations

The existing compensation modal permits multiple changes with one effective date. Its helper explains that the latest saved complete package is used and earlier entries are preserved. The history explains each save's changes, ordered by effective date descending, then revision ID descending. See SAME_DATE_SALARY_CHANGES.md and SALARY_CHANGE_HISTORY.md.

Salary & Benefits offers an OT enable checkbox and conditionally required hourly rate, effective with the dated revision. Attendance and draft payroll use a collapsed Over-time confirmation card with selected-entry review; ESS shows only personal information with no write controls. Required inputs carry an asterisk. Tables contain horizontal scrolling on mobile. Salary breakdown separates recorded eligible OT, confirmed payable OT and its earnings. Absence explanations show the daily rate and unpaid-day deduction in two steps, marking display rounding without changing monetary arithmetic. See OVERTIME_PAY.md.

Automatic percentage OT extends the salary modal with a calculation-method selector. Fixed mode exposes its editable hourly rate; percentage mode exposes a required percentage, read-only basic hourly pay and calculated OT rate. A read-only schedule endpoint provides the effective date's calendar-day count and net standard working minutes; a caption identifies the preview month and scheduled daily duration. Date changes cancel stale requests and refresh the preview. Missing schedules show an actionable notice and disable percentage saving without preventing fixed-rate or OT-disabled revisions. A schedule token rejects a changed schedule at save. Preview arithmetic uses integers, and required markers follow enabled inputs; fields stack on mobile. Salary history identifies automatic rules, while published calculations display their saved derived rates and basis. The manual Monthly hours for OT field is removed from Company settings.

Salary & Benefits identifies the current salary and OT together in a separate Current salary & benefits section. History has Employee, Effective from, Change type, What changed and Reason columns. Saved times accompany effective dates. Changes show field labels and before/after values; no Current/Replaced event badges or dedicated Basic salary/OT rate columns are used in history. Unchanged values are not repeated. Initial packages and identical saves are labelled explicitly. The modal loads saved salary and OT settings for the selected effective date with an accessible source notice. A SweetAlert2 warning protects unsaved fields before loading another date. Loading/failure blocks saving stale values; changing employees resets date/reason and cancels old requests. Details remain in the existing responsive tables and modal. See OVERTIME_PERCENTAGE.md and SALARY_CHANGE_HISTORY.md.

The compensation modal also offers **Salary month** for month-wise navigation. Selecting a month sets **Effective from** to its first day and loads the applicable saved package. The exact effective date remains editable for changes within that month; changing it synchronizes the month selector and loads that date's package. Cancelling the unsaved-edits warning restores both controls. The month selector is a UI control without a posted field name: saving still uses only the exact effective date. No salary calculations or revision rules change.
# Overnight attendance controls (11 October 2026)

Attendance add and edit forms pair **Clock-in date + Clock in** in the first row and **Clock-out date + Clock out** in the second row. Each pair uses Bootstrap half-width columns on desktop and mobile, with inputs aligned along the bottom of the row. The saved starting date is visible but read-only when editing; existing submission names and date validation remain unchanged.

### Optional leave documents (13 October 2026)

Apply for Leave labels the supporting document **Optional**, with no required asterisk or browser required attribute. The warning appears only when the selected database-configured type recommends proof and no file is selected; changing to a type without a reminder hides it. Pending request lists mark missing recommended documents. The existing HR Bootstrap approval modal displays a warning and **Approve without document** action for those entries, reverting to **Confirm Approval** for attached documents or other leave types. It adds no mandatory checkbox or second popup. Company settings uses **Optional (no reminder)** / **Recommended (show reminder)**. The separate explicit Upload Document form still marks its file input required. Existing permission and server business checks remain authoritative.

Work Schedules has an optional **Shift ends the next day** checkbox. The saved schedule card marks **Next day**, and automatic daily thresholds account for the entire shift. Manual create/edit has an optional **Clock-out date** input, defaulting to the starting date and restricted to it or the following date. Selecting a new starting date resets that default. The helper explains that attendance stays under its starting date. Daily rows and ESS summaries identify next-day clock-out dates; monthly detail popovers and historical salary breakdowns show the actual saved end date. ESS's active punch state displays the shift's starting date and offers Clock Out after midnight. All existing Bootstrap modal, review, break-request and OT confirmation controls remain in use.


### Company time format (11 October 2026)

Time entry and clock displays follow Company settings → Display preferences → Time format. AM/PM is the default, with a 24-hour option. Shared text/AM-PM controls avoid browser locale-dependent time pickers; paired date/time rows remain. Visible input is normalized and validated on both client and server. Display settings save separately from payroll policy. See COMPANY_TIME_FORMAT.md.

### Payroll attendance pending (11 October 2026)

Incomplete working-day records show **Attendance pending** in per-employee batch review rows and a separate **Unmarked attendance** card on individual salary breakdowns. That card follows the salary summary and shows dates, weekdays, day types and Unmarked status. Draft attendance managers get **Log attendance** links with employee/date prefilled. On phones the rows become compact date/status cards with the action alongside; published and read-only views omit actions. A **Provisional salary** badge and net amount note explain draft status. Batch warnings and printable drafts retain their completeness warning. Batch counts describe working-day records across employees. Unmarked attendance stays separate from unpaid-day metrics; included calendar days describe the employment period. Legacy missing details show **Unavailable**, without invented dates or zero counts. The full monthly attendance disclosure and approval protections remain in use. See SALARY_BREAKDOWN.md.

### Daily earnings indicators (11 October 2026)

The saved attendance table shows basic salary only and confirmed OT as stacked icon/amount values in one Earnings column (updated 13 October 2026). A briefcase/lightning/review legend appears once above the table, alongside the currency. Clock, cup and lightning indicators make the time breakdown compact. Every indicator has an accessible description and a Bootstrap tooltip available by hover, focus or tap; Escape and clicks elsewhere dismiss tooltips. The table remains collapsed initially and scrolls inside its card on phones. Aggregate-rounded basic/OT contributions appear in the footer. A compact **Add allowances and other amounts** summary then adds monthly allowances and any extra earnings, retains allowance unpaid deductions in gross mode, subtracts other deductions and shows saved net payable where inputs reconcile. Daily-rounded figures are informational and are not summed to recalculate payroll. Unavailable inputs show a dash rather than an invented zero; inconsistent historical inputs omit the basic/allowance split. The separate unmarked-attendance section remains visible. See SALARY_BREAKDOWN.md.

## Subscription billing interfaces

Tenant Settings & Security links Subscription & Billing and Administration accounts by permission. Billing uses responsive capacity/status cards, saved payment requests with Pay now/next-renewal totals, private receipts, clear TEST—DO NOT PAY warnings and disabled Coming soon gateway controls. Super Admin has currency-separated verified totals, payment review, country readiness and legacy agreement review. Paid-period/grace dates are shown in the tenant timezone; request/reviewer periods explicitly identify UTC. New non-employee accounts use an account/security page, without employee-only personal panels. Printable payment records hide navigation and action forms. See SUBSCRIPTION_BILLING.md.
# Plan availability controls — 18 October 2026

Plans & pricing uses a compact top-right availability toggle with a 44-pixel target, keyboard focus indicator, accessible switch state and plan-specific name. Subscriber counts sit below the status badge; pricing is the only full-width card action. Disabled cards remain muted with an amber **Disabled for new subscriptions** badge and an existing-subscriber protection note. Switching off opens a Bootstrap confirmation; cancellation leaves the saved state unchanged. Access, agreed prices, licences and renewals continue and no company is moved. Availability is global across countries. Existing subscribers see their closed current plan in renewal choices; unrelated disabled plans are hidden. No browser-native confirmation is used. See [Plan availability](PLAN_AVAILABILITY.md).

## Plan feature editor (18 October 2026)

Each compact plan card lists included features one per line with check icons, in catalogue order. Cards use natural height, smaller padding/pricing text and wrapping side-by-side management actions. Availability stays at the top-right; the page-level notice explains existing-subscriber protection. The dedicated responsive editor uses labelled checkboxes, module descriptions and a clear existing-subscriber protection notice. Disabled plans remain editable. Sidebar links, Home actions and header punches follow saved agreement features alongside role permissions. See [Plan features](PLAN_FEATURES.md).
