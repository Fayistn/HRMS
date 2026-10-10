# UI/UX & Frontend Standards (Bootstrap 5 + jQuery)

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
Payroll review and ESS payslip lists link to a dedicated Salary calculation breakdown page. It presents employee/month, approval/payment badges, Back and Print payslip, a four-value salary equation, itemised earnings/deductions and adjustment reasons. Counts explain included calendar days, full unpaid days, unpaid half-days and their combined total. Formula cards show the saved deduction basis/divisor, compact applicable date ranges and one combined result; different rates are aggregated before final rounding. Date-range salary rates and component calculations explain proration.

Attendance used for this calculation is a Bootstrap collapse, closed on every fresh page load. Its table includes all dates, weekday, saved day type, attendance/approved leave, 24-hour punch times, recorded work/break/overtime and salary effect. Review markers identify missing/incomplete/conflicting records or unpaid attendance on non-working days without changing recorded amounts. Tables scroll inside their containers on mobile; totals use two columns and itemised cards stack. Older slips have an explicit missing-details notice. Reasons and employee labels are escaped.

Verification: 53 distinct tests passed. The main payroll/privacy/money run passed 52 tests (521 assertions); five final targeted checks passed (105 assertions), rechecking four deduction-policy combinations and adding the non-working-day review case. Coverage includes basic/gross and calendar/fixed-30 deductions, 28/29/30/31-day months, aggregate rounding across salary changes, joining/leaving proration, paid/unpaid leave overlap, missing/zero/incomplete/overtime records, immutable historical explanations, older/partial snapshots, escaping, ownership/publication, archived parents and tenant sessions. Existing payroll generation/approval/payment/adjustment/print regressions passed. PHP formatting and Blade compilation passed. Actual Aipsoft payroll review, calculation and print views were inspected; desktop 1440×900 and mobile 390×844 layout checks confirmed the disclosure starts collapsed, all 30 September dates render and table overflow stays inside its container. No live payroll was generated, recalculated or approved for verification.

### Record employee leaving (10 October 2026)
Add New Employee no longer collects a last working date or offers Resigned/Terminated. Create the employee profile first. Its Record employee leaving button opens a small Bootstrap modal with leaving status and last working date. Existing departures show Edit leaving details and their saved date in Employment Details. The action requires view_employees plus edit_employees or manage_employees; both required fields are marked. Validation errors reopen the modal in a dedicated error bag. This action records completed departures only (joining date through tenant-local today), atomically sets Resigned/Terminated and disables ESS login without deleting employees, users, attendance, salary history or slips. Old/new status, date and login state are audited; identical submissions do not duplicate events. Existing profile edits retain their leaving-date field but use the same service protection against changes affecting approved/paid payroll, including archived batches. Open payroll uses the inclusive last working date for eligibility and proration; changed draft inputs require recalculation. No schema changes or migrations.

### Overtime confirmation and salary explanations

Salary & Benefits offers an OT enable checkbox and conditionally required hourly rate, effective with the dated revision. Attendance and draft payroll use a collapsed Over-time confirmation card with selected-entry review; ESS shows only personal information with no write controls. Required inputs carry an asterisk. Tables contain horizontal scrolling on mobile. Salary breakdown separates recorded eligible OT, confirmed payable OT and its earnings. Absence explanations show the daily rate and unpaid-day deduction in two steps, marking display rounding without changing monetary arithmetic. See OVERTIME_PAY.md.
