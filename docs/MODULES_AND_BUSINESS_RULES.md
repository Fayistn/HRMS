## Verified ESS attendance — 17 October 2026

Companies may enable office location, office public network, or both-required verification after an admin office test. Dated admin-only remote/field arrangements support authorised offsite work. Restricted clock-in/out checks are enforced server-side, with immutable policy snapshots for checkout of open sessions. Failed punches create no attendance; employee Attendance Corrections need HR review and cannot be self-approved. Pending requests block payroll approval; approved changes use shared attendance/OT calculations and stale existing drafts without changing published payroll. Legacy workspaces stay explicitly unrestricted until configured. See [Verified attendance rules and rollout](VERIFIED_ATTENDANCE.md).

## V1 rules — 18 September 2026

[V1 operating rules](V1.md) supersede older payroll descriptions below. Payroll supports India/INR salary preparation with reviewed manual statutory inputs, dated revisions, integer-paise calculations, draft review, immutable approved batches, published payslips and separately recorded payment. Cross-year leave and opening balances are supported. Gulf-specific calculations and statutory filing are excluded.

For India workspaces, employee screens hide Gulf-specific identification and visa fields. Passport and general government-ID documents remain available. The data model retains country-specific fields so a later Gulf version can expose them through its own reviewed workflow.

# Modules & Business Logic Specifications

## Plan availability — 18 October 2026

Super Admin can disable a plan for new subscriptions and switches into that plan. Existing subscribers keep saved access, rates, licences, renewal/addition/reduction workflows and already-paid future periods. Availability uses `plans.is_active` and does not suspend companies or modify historical records. New assignments and unpaid target-plan payments are rechecked server-side under a plan lock. See [Plan availability](PLAN_AVAILABILITY.md).

## 1. Super Admin Platform Module (Landlord)

### A. Tenant Management
* **Registration & Approval**:
  - Prospective clients register via the landing page or are manually created by the Super Admin.
  - New tenants start with status `pending`.
  - When Super Admin clicks **"Approve & Provision"**, the system triggers a background job that:
    1. Creates a dedicated database (e.g. `hrms_tenant_{id}`).
    2. Runs all tenant migrations and default seeders (default roles, leave types).
    3. Generates the default Company Admin account and emails setup credentials.
    4. Sets tenant status to `active` and initiates the subscription.
* **Tenant Lifecycle Actions**:
  - `Suspend`: Temporarily locks tenant access (e.g., pending payment or terms violation).
  - `Activate`: Re-enables access.
  - `Terminate`: Archives tenant database and revokes all domain access.

### B. Plans & Subscription Management
* Super Admin defines pricing packages (`Starter`, `Professional`, `Enterprise`) with max employee caps and enabled feature flags.
* Super Admin can override subscription validity, extend trial periods, or issue discounts.

### C. Employee capacity enforcement

The selected subscription plan's `max_employees` value is enforced when an employee is created, imported, or returned from `resigned`/`terminated` to `active`/`on_leave`. Active and on-leave employees consume capacity. Resigned, terminated, and soft-deleted employees remain available for history but do not consume capacity. A value of `-1` means unlimited. When the limit is reached, the write is rejected and the company is told to archive a former employee or upgrade its plan.

---

## 2. Subscription Verification & Grace Period Rules

Every request to a tenant domain passes through `VerifyTenantSubscription` middleware:
1. **Active / Trial**: Full system access.
2. **Expired**:
   - Access to operational features (creating employees, editing payroll) is locked.
   - Company Admin is redirected to a friendly **"Subscription Expired"** page with instructions to contact Super Admin / renew.
   - Regular employees see a polite maintenance notice.
3. **Suspended**: System displays an administrative lock screen.

---

## 3. Tenant HRMS Core Modules

### Module 1: Employee Management & Profiles
* **Employee portal privacy**: The default Employee and Department Lead roles do not receive `view_employees`. They use My Profile for their own record. The Employees list and full private profiles remain protected by server-side permission checks, including direct URLs; Company Admin, HR Manager and Accountant retain their authorised access. The permission matrix labels `view_employees` as View All Employee Profiles and explicitly describes its salary/bank/personal-data access. A permission data migration removes the legacy grant from existing system Employee/Department Lead roles and audits each correction without changing unrelated permissions or custom roles.
* **Own document downloads**: An authenticated employee can download documents linked to their own employee ID from My Profile without needing company-wide profile access. The download controller checks both the signed-in owner's ID and the document's employee ID; another employee's document and mismatched employee/document URLs are rejected. Upload, deletion and credential administration remain separately permission-protected. Attendance links lead self-service users to their own My Profile and do not link team names to restricted private profiles.
* **Employee Code Generator**: Auto-generates unique sequential codes per company (e.g., `EMP-0001`, `EMP-0002`).
* **Document Vault**: Upload and manage employee identity proofs, passports, visas, contracts, and educational certificates.
* **Employee Status Transition**:
  - `Probation` $\rightarrow$ `Permanent` $\rightarrow$ `Resigned` / `Terminated`.
  - Terminating an employee automatically revokes their user login access and removes them from upcoming payroll runs.

### Module 2: Department, Designation & Branch Hierarchy
* Multi-branch support (e.g., Head Office, Regional Branches with distinct country/state locations and timezones).
* Department Heads can be assigned to oversee team leaves and attendance approvals.

### Module 3: Attendance & Time Tracking
* **Daily status totals (13 October 2026)**: The Present card counts only saved `present` records. Late Arrivals and Half Day are separate status groups, so an employee appears in only one of these cards. The internal `present_total` remains the inclusive on-duty count for other consumers; it is no longer displayed as Present Total. Absent includes explicitly marked absences and missing records, without creating attendance or payroll deductions. Recorded `holiday` entries appear in a separate summary note when present. Counts retain existing active-employee, team, branch and department scopes. ESS retains its own personal summary. For four staff with two half-days and two missing records, the cards show Present 0, Half Day 2 and Absent 2.
* **Daily Web Clock-in / Clock-out**:
  - Records precise timestamp, IP address, and optional browser geolocation.
  - Prevents duplicate clock-ins on the same calendar day.
* **Late Clock-in Calculation**:
  - Configurable company shift hours (e.g. 09:00 AM - 05:00 PM with a 15-minute grace window).
  - Clock-ins after 09:15 AM are automatically flagged with status `late`.
* **Half-Day & Overtime Detection**:
  - Confirmed worked minutes at or below the schedule's half-day threshold suggest `half_day`.
  - Minutes above the schedule's overtime threshold are recorded for review; this does not automatically pay overtime.

**Attendance navigation (4 October 2026, corrected):** The sidebar has three Attendance submodules: Attendance records, Work Schedules and Break Time Corrections. Attendance records opens `/attendance`; Daily Attendance Log and Monthly Sheet Matrix are views within this same page, with `view=monthly` selecting the matrix. Log Attendance (Manual) uses the original modal on either view. Row Log buttons preselect the employee. Old `/attendance/sheet` and `/attendance/manual` bookmarks redirect to the combined page; there is no standalone manual page. Monthly filters keep the monthly view, and failed manual submissions reopen the modal with recorded input. Manual logging and schedules remain manager-only; employees see their own daily/monthly records and My Break Time Corrections. Existing calculations, approvals, payroll locks, entry editing and request actions are unchanged. No database migration is needed.

**Daily unpaid breaks (4 October 2026, simplified):** Attendance uses clock-in/out with one optional admin field, **Unpaid break (minutes)**. Blank uses the scheduled break capped at elapsed attendance. An admin may reduce it to zero; custom values cannot exceed the captured scheduled break or elapsed attendance. Working/payable minutes are elapsed minutes minus the saved daily deduction, and overtime uses the resulting working minutes. Short attendance can therefore default to zero net working minutes until the admin reduces its break.

The schedule default is captured per day. Later schedule edits do not replace saved deductions or the daily limit. Ordinary updates that omit the field preserve the saved break, capped if times shorten; an explicitly blank field resets to the default. Employee punch routes ignore custom break values. Only attendance managers may edit daily breaks. Old/new deductions are audited; Notes can explain the change without a mandatory break-specific reason. Manual previews still enforce all six status rules, approved leave and holidays.

Employees can optionally request a smaller daily break with a reason, including 0 for no break. Their own request list shows pending/approved/rejected outcomes; attendance managers can approve or reject (rejection requires an HR response). Submission leaves attendance unchanged; approval recalculates minutes, overtime and the suggested status through the shared attendance service. Ownership, duplicate pending requests and snapshot staleness are checked under tenant locks. Finalized attendance and approved/paid periods reject corrections. Daily changes invalidate draft payroll inputs and require regeneration before approval. Reports and sheets count ordinary attendance directly. The simplification migration preserves existing totals, clears old review flags, and calculates only previously uncalculated open completed records. The existing request table and routes are active again; history is preserved. Pending employee requests block approval of the relevant payroll month, and stale or locked requests can be rejected without changing attendance. See `DAILY_ATTENDANCE_BREAKS.md` for examples.

### Module 4: Leave Management & Approval Engine
* **Leave Balances**:
  - Automatically allocated at the beginning of the calendar year according to `leave_types` configuration.
  - When an employee applies for leave:
    1. System checks if `requested_days <= available_balance`.
    2. Request is created with status `pending`.
    3. Department Head or HR receives an in-app notification.
* **Approval / Rejection Action**:
  - Approving decrements `available_balance` and increments `used_days`.
  - Rejecting returns the reserved days back to the employee's balance with mandatory admin remarks.
* **Supporting documents (13 October 2026)**:
  - Application attachments are optional for every leave type. The existing `leave_types.requires_proof` flag now requests an advisory reminder, rather than blocking approval.
  - Company settings shows **Optional (no reminder)** or **Recommended (show reminder)**. Existing flags and documents are preserved; there is no schema migration.
  - A recommended type without a selected file shows a warning in the application form. Missing files also show **Document recommended** in pending request/approval lists. HR's existing approval modal warns and labels its action **Approve without document**. A document is not required to submit or approve.
  - Uploading an actual attachment still validates its type/size and private storage permissions. The separate Attach Document action still requires selecting a file, because that action explicitly uploads one.
  - Authorization, pending-state checks, balances, overlap/finalized-attendance checks and approved/paid payroll locks remain unchanged. Approving a document-free leave follows the same attendance and ledger transaction as any approved leave.
  - Isolated verification passed 12 tests / 77 assertions across TenantLeaveTest, TenantPrivacyAuthorizationTest and selected V1PayrollTest cases for unpaid leave, closed periods and working-day counting. Browser checks verified the missing-document HR warning, optional file input, selected-type reminder visibility and phone layout. No live leave request was submitted or approved during verification.

### Module 5: Payroll & Compensation (Multi-Country Ready)
* **Salary Structure Components**:
  - **Earnings**: Basic Salary, House Rent Allowance (HRA), Transport Allowance, Medical Allowance, Performance Bonuses.
  - **Deductions**: Income Tax / TDS, Provident Fund / Pension, Health Insurance, Unpaid Leave Deductions.
* **Monthly Payroll Processing Flow**:
  1. HR selects Month and Year $\rightarrow$ clicks **"Generate Draft Payroll"**.
  2. System calculates unpaid leave days from the Attendance module and applies automatic salary deductions.
  3. HR reviews earnings, deductions, and net payouts.
  4. Once approved, system generates printable PDF-ready **Salary Slips** and notifies employees.

### Module 6: Dedicated Role-Based Access Control (RBAC) & Permissions Management
* **Dedicated Admin Menu**:
  - Accessible via **Settings & Security $\rightarrow$ Roles & Permissions** (`/roles`).
  - Restricted to administrators with `manage_permissions` (or `Company Admin`).
* **Granular Module Permissions Architecture**:
  - Each system module is organized with fine-grained action permissions:
    - **View**: Read/browse listings, registries, and detailed profiles.
    - **Save / Create**: Add, submit, and persist new operational records.
    - **Edit**: Update existing details, configurations, or timestamps.
    - **Delete**: Remove, decommission, or soft delete records.
    - **Workflow Actions**: Module-specific functions (e.g. *Approve/Reject* for Leaves, *Process/Approve/Mark Paid* for Payroll, *Assign/Return* for Assets, *Manage Credentials* for Employees, *Export* for Reports/Audit Logs).
* **Matrix Interface (`/roles/{role}/permissions`)**:
  - Module-by-module cards with quick **"Select Module"** / **"Deselect"** bulk toggles.
  - Global **"Grant Full Access"** / **"Revoke All"** actions.
  - Protected Company Admin superuser status prevents accidental system lockouts.
  - Custom Role creation & management with assignment validation.

---

## 4. Multi-Country Localization Rules

**Asset module privacy (4 October 2026):** `view_own_assets` allows only equipment currently assigned to the signed-in employee. Default Employee and Department Lead roles receive this permission instead of `view_assets`. Their navigation and pages display My Assets, with name, code, category, brand, model, serial number and assignment date. Company totals, stock/maintenance counts, costs, purchasing details, internal notes, other employees and custody history are excluded from self-service views and queries. Direct URLs to unassigned, returned or another employee's equipment are denied; accounts without an employee profile see no assets. Home and My Profile already display only the employee's currently assigned equipment.

`view_assets` explicitly grants the full company inventory, including costs and history, to authorised staff. Register, edit, delete, assign and return routes require company inventory access plus their specific action permission. `create_assets`, `edit_assets` and `delete_assets` separately control registration, specification edits and deletion; `manage_assets` controls only assignment and return. General company settings permission grants no asset operations. Management forms are rendered only for users with the corresponding permission. Employee profile links appear only when the viewer also has employee profile permission. The audited, idempotent permission migration corrects existing self-service roles while preserving HR, finance and custom role permissions. No assets or custody history are deleted.

1. **Date & Time Formatting**:
   - Dates display according to company standard (`YYYY-MM-DD` or `DD/MM/YYYY`).
2. **Currency Formatting**:
   - Helper function `format_currency(amount, currency_code)` displays properly localized symbol and decimal points (e.g., `$ 1,500.00`, `₹ 1,50,000.00`, `AED 5,000.00`).
3. **Workweek Configuration**:
   - Default workweek configurable per branch (e.g. Mon-Fri or Sun-Thu for Middle East).


## Super Admin V1 — 19 September 2026

The main navigation is now Overview, Companies, and Trials & subscriptions. The overview shows company counts, valid access, active trials, subscription attention, pending setup and suspended companies. Subscription filters cover active trials, valid access ending within 14 days, and active companies with invalid or past-due subscriptions. These are central-database checks, not tenant database health checks.

Company creation selects an active country and then an exact active `plan_price_id` configured for that country. Country name, workspace currency, timezone and base `plan_id` are derived on the server rather than accepted as separate form values. A mismatched country and plan price is rejected. Optional immediate activation starts the trial read from that exact `plan_prices.trial_days` record; otherwise the company remains pending. No application-level fallback trial duration exists.

Each supported Country + Plan combination has one explicit `plan_prices` row and no fallback. Selecting it stores `plan_price_id` and copies its currency, monthly price, and yearly price into the tenant subscription snapshot; later catalogue changes do not rewrite the agreement. Status and date-only updates retain the existing plan and price. Updating a subscription does not charge or collect money and does not automatically reactivate a suspended company.

Plan metadata, features, employee limits, and plan availability are read-only in V1 because they are shared across countries and may already govern active subscriptions. Super Admin can edit only a country's currency, monthly price, and yearly price.

Advanced pricing pages and their protected routes remain available for maintenance, but are removed from the main navigation. Existing country and historical billing data remain unchanged. This change adds no migrations and resets no records.

Verification: 14 focused Super Admin tests passed with 99 assertions. Tests cover existing provisioning and access enforcement plus subscription filters and trial extensions preserving billing snapshots. Browser checks covered login, overview, company detail, subscription dialog/list, and the India company creation form. Company detail was inspected at 390px width and subscription listing at 1366px. No existing company subscription/status was changed during browser verification.

URLs (local server on port 8018):
- Overview: http://127.0.0.1:8018/landlord/dashboard
- Companies: http://127.0.0.1:8018/landlord/tenants
- Add company: http://127.0.0.1:8018/landlord/tenants/create
- Trials & subscriptions: http://127.0.0.1:8018/landlord/subscriptions


Employee portal password update (2026-09-20): creation, employee editing and administrator password resets require at least 8 characters. Create/edit forms use the same browser minimum. Existing credentials remain valid. Company provisioning password requirements are unchanged.


### Monthly attendance time breakdown (10 October 2026)
Each recorded day in the monthly matrix shows net working time, the saved daily unpaid break and overtime. Overtime is already included in working time; it is not added twice. These are read-only projections of recorded minutes, never recalculations using a later schedule. Completed zero-minute entries display 0m; missing values display a dash. Incomplete punches have no completed duration. Legacy records with total_hours but no worked_minutes use rounded total_hours × 60 for display only. No attendance or payroll records are changed by opening the sheet.

One shared detail popup shows employee, date, status, clock times in the company time format, elapsed time, deducted break, net working time and included overtime. It uses only the same permission-scoped matrix records: employees see their own records, permitted team viewers see their team, and administrators retain their existing access. No new endpoint, permission or migration is introduced. Daily logging and monthly totals retain their existing behavior.

### One-time payroll adjustment maintenance (10 October 2026)
Payroll review lists its saved one-time extra earnings and deductions with employee, amount and reason/reference period. Users who can view company payroll may read this list. Users with process_payroll may add, edit or remove adjustments only while the batch is Draft. Edit and removal routes bind the adjustment under its parent payroll in the current tenant database. Employees and users without processing permission cannot mutate adjustments, and employees cannot access the company payroll review page.

Creation, editing and soft removal use PayrollAdjustmentService, the same tenant transaction and settings lock as payroll generation/approval, and a locked fresh payroll status check. Values are normalized with the existing Money utility; the employee must be included in the draft and remain eligible after recalculation. Removal remains possible for an employee no longer eligible, so invalid inputs can be corrected. Any failed recalculation rolls back the adjustment, totals, slips and audit logs together. Approved, paid and archived payroll are protected; removed adjustments are preserved in the database and no longer contribute to payroll calculations. No schema change is required.

Audit events payroll.adjustment_added, payroll.adjustment_updated and payroll.adjustment_removed record the actor and full adjustment values. Updates/removals preserve before and after snapshots, including employee, type, amount, reason and deletion time. Original creator is retained on editing. Re-saving identical values recalculates the draft without changing the adjustment or creating a duplicate adjustment audit event. Draft recalculation continues to produce its existing payroll.generated event.


### Monthly attendance compact and detailed views (10 October 2026)
The monthly sheet opens in compact mode with the original status-only day cells. An icon above the table expands the sheet to show the existing working time, daily unpaid break and included overtime; the minimise icon returns to compact mode. The shared duration legend is shown only in detailed mode. Recorded days open the same full time breakdown in either mode. The toggle supports keyboard use, announces its expanded state, closes any open detail popup and resets horizontal scrolling. Each page load starts compact. The table scroll remains contained on smaller screens; filtering, permissions, attendance calculations and monthly totals are unchanged. This is a view change only, with no database migration or data writes.


### Employee submodules: Salary & Benefits and ESS (10 October 2026)
Employees now groups Employee records, Salary & Benefits and ESS (Employee Self-Service). ESS is the administrator's account-management page, not a new employee role or a replacement for the employee dashboard. Its employee list supports search and login-status filters; dedicated account pages reuse the existing reset/provision and access-toggle services. These routes require view_employees plus manage_employee_credentials or manage_employees. Employee profile and edit screens link to ESS rather than duplicate its credential form. Profile updates without credential fields preserve active status, role and password while continuing to synchronise work/login email. Legacy credential submissions remain restricted to credential managers. Add New Employee saves the profile and job details only; salary and ESS credentials are configured after saving through their dedicated submodules. The creation endpoint rejects salary/account setup fields, so it cannot bypass the salary or ESS permissions. The saved profile shows permission-controlled next-step links. A new profile has no login account or salary revision until explicitly configured. Payroll review continues to block approval of employees with missing salary. Bank and insurance details remain part of the employee profile.

Salary & Benefits owns the existing compensation package and dated revision form. Payroll links to this same page. Its canonical GET URL is /employees/salary-benefits; /salary-structures redirects there with filters preserved. Existing PUT salary endpoints, permissions (view_payroll plus manage_salary_structures or process_payroll), effective-date rules, history and payroll locks remain unchanged. Current package display and prefill read the latest effective revision, falling back to existing initial salary data for employees without revisions. Future revisions appear in history without taking effect early. General profile editing cannot change basic salary directly. No tables or migrations are added, and ordinary employees cannot access these administration submodules.

### ESS personal attendance summary (10 October 2026)
Daily attendance readers without view_attendance or view_team_attendance see My attendance instead of company totals. The summary reads only the signed-in employee's saved record for the selected date, independently of list filters. It shows status, clock-in, clock-out, working time, unpaid break and included overtime. It never recalculates durations using a changed work schedule. Missing or incomplete durations remain a dash; completed zero durations show 0m. Legacy completed records may use total_hours for the working-time display when worked_minutes is missing. No record is a neutral label, not an automatic absence decision. Administrators retain company totals and permitted team readers retain their scoped totals. Monthly views, attendance calculations, correction requests and payroll remain unchanged. No migrations or attendance writes are introduced.

### Attendance-based salary explanation (10 October 2026)
GET /payroll/slips/{slip}/breakdown provides a read-only explanation for HR/Accounts and employee ESS. It uses saved earnings/deductions, employee_snapshot, calculation_snapshot.daily_inputs and the parent payroll policy_snapshot. It never reads current attendance, salary revisions, schedules or company settings to explain a historical calculation. Saved totals remain authoritative; mismatches with the saved inputs or itemised totals are flagged for review rather than overwritten. No migrations or payroll calculation rules change.

The view shows the earnings-minus-attendance-minus-other-deductions equation, itemised components, saved one-time adjustment amounts/reasons, included calendar days, full and half unpaid days, combined unpaid days and a complete month of daily salary effects. Approved leave takes precedence through the recorded unpaid_half_days, preventing duplicate counting. Missing attendance on recorded working days is flagged without inventing absence; incomplete punches and conflicting leave/attendance are marked for review. Unpaid attendance recorded on non-working days is also marked for review while retaining the actual saved deduction. For slips prepared before OT support, late arrivals and worked/overtime minutes were informational and did not independently produce additional deductions or overtime earnings. New payroll uses the OT confirmation policy documented below. Salary effects follow the stored attendance/leave decisions, not a new hourly-pay policy.

Deduction explanations group the saved basic/gross monthly rate and unpaid units, use the saved calendar/fixed-30 divisor, aggregate contributions before half-up rounding and reconcile with the stored attendance deduction. Salary-rate periods and component formulas explain actual-calendar-day proration, including joining/leaving and mid-month revisions. Missing dates are labelled Not included in the saved calculation without inferring the reason from current employee dates. Older/partial snapshots show available amounts and an unavailable-details notice; historical deduction day counts are not money lines.

Breakdown and printing share ownership/publication authorization. view_payroll readers can review company slips including drafts; view_own_payslips readers can access only their own approved/paid slips. Missing or soft-deleted parent payroll returns 404. Tenant routing, session checks and tenant database binding remain in force. Employee lists show View calculation and Net payable; existing print views remain available.

### Record employee leaving (10 October 2026)
Add New Employee no longer collects a last working date or offers Resigned/Terminated. Create the employee profile first. Its Record employee leaving button opens a small Bootstrap modal with leaving status and last working date. Existing departures show Edit leaving details and their saved date in Employment Details. The action requires view_employees plus edit_employees or manage_employees; both required fields are marked. Validation errors reopen the modal in a dedicated error bag. This action records completed departures only (joining date through tenant-local today), atomically sets Resigned/Terminated and disables ESS login without deleting employees, users, attendance, salary history or slips. Old/new status, date and login state are audited; identical submissions do not duplicate events. Existing profile edits retain their leaving-date field but use the same service protection against changes affecting approved/paid payroll, including archived batches. Open payroll uses the inclusive last working date for eligibility and proration; changed draft inputs require recalculation. No schema changes or migrations.

### Overtime pay and working-day deductions (10 October 2026)

Same-date salary events (11 October 2026): the existing salary modal accepts multiple saves for the same effective date. Every save preserves a complete package in history; the latest revision ID wins when effective dates match. Date precedence, current/future displays, OT reviews and payroll all use the same ordering. Existing closed-period, audit, tenant/session and stale-draft safeguards remain active. See SAME_DATE_SALARY_CHANGES.md.

Effective-dated fixed hourly OT rates are configured in Employee Salary & Benefits. Daily eligible OT is net work above the schedule threshold on working days, and all net work on holidays/days off. HR confirms payable minutes before payroll approval, with reasons for reductions. The calculator adds separate overtime earnings using integer money and aggregate rounding. Absent/Half Day attendance deducts only on working days; approved unpaid leave retains its policy. Prior published calculation snapshots retain their original rules and totals. Shared calendar resolution, stale confirmations, approval fingerprint checks, tenant authorization and finalized-period locks protect payroll. See OVERTIME_PAY.md for setup, APIs, formulas and migration compatibility.

Automatic percentage OT (11 October 2026): A new dated salary revision can choose fixed hourly pay or a positive percentage of basic hourly pay. Percentage mode stores its percentage and calendar/schedule rule. For each attendance date, derive the hourly rate from that date's basic salary / (calendar days in its payroll month × applicable standard daily working minutes / 60) × percentage. Apply the percentage before rounding the configured hourly rate. Missing or invalid schedules block percentage setup and confirmation. Schedule or salary changes invalidate affected reviews and stale drafts; published snapshots remain unchanged. Legacy percentage revisions retain their saved explicit basis and fixed rate until HR creates a new revision. The manual monthly-hours field has been removed. Existing HR confirmation, approval fingerprints and aggregate pay rounding remain in force. See OVERTIME_PERCENTAGE.md.
# Continuous sessions across midnight (11 October 2026)

Attendance now supports a planned night shift or a daytime shift extended into the following date. Manual logging requires an explicit next-day clock-out date; ESS closes the employee's one open session regardless of its starting date. UTC instants and the captured time zone determine elapsed minutes, with the recorded unpaid break deducted once. The starting date determines day classification, salary/OT rate, employment eligibility and payroll month. Payable OT still requires HR confirmation. Overlapping entries, ambiguous open sessions and elapsed durations above 24 hours are rejected. Sessions over 16 elapsed hours require HR's exception and reason. Approved/paid periods and both endpoint dates are protected. Saved payroll explanations retain dates and timestamps without reading current attendance. See [OVERNIGHT_ATTENDANCE.md](OVERNIGHT_ATTENDANCE.md) for examples and limits.


### Company time format (11 October 2026)

A database-backed 12/24-hour preference applies across tenant and ESS clock entry/displays. Default: 12-hour AM/PM. This is presentation only: saved attendance dates, UTC instants, durations, break/OT calculations, salary snapshots, policy review and payroll fingerprints are unchanged. The display update requires manage_settings and is independently audited. See COMPANY_TIME_FORMAT.md.


### Draft attendance completeness (11 October 2026)

Missing working-day attendance or approved leave does not automatically create an absence deduction. A generated draft can therefore retain provisional earnings; it cannot be approved or published while completeness issues remain. Batch review and printable drafts show **Attendance pending**; individual saved breakdowns group those dates in a separate **Unmarked attendance** card, outside the unpaid-day calculation. Authorized attendance managers can open the existing date/employee-prefilled manual form for draft slips. Published and read-only views have no editing actions. HR resolves the records, recalculates and reviews before approval. Snapshot-derived counts and dates never fetch current attendance and legacy unavailable data is not invented. Existing server-side checks, OT confirmation, deduction rules and ESS publication restrictions are unchanged. See SALARY_BREAKDOWN.md.

## Subscription billing and non-employee administration

Subscription & Billing implements per-user, inclusive-price monthly/yearly purchases for India (INR) and Bahrain (BHD). Manual QR/bank submissions require Super Admin verification; test approvals never grant entitlements. Real payment readiness is country-specific and off until price, receiving, tax and pilot setup are reviewed. Shared usage counts active/on-leave employees plus active otherwise-uncounted logins. Company settings hosts named Administration accounts without fabricated employees; operational approvals use the authenticated user and protect the last active Company Admin. Existing company agreements/modules remain grandfathered until reviewed migration/change. Paid grace is seven days; trial grace is not automatic. See SUBSCRIPTION_BILLING.md for calculations, locks, schedules and operating rules.

## Configurable plan features (18 October 2026)

Super Admin manages nine supported module options from each plan card. Catalogue edits apply to new agreements without rewriting existing subscriptions or billing history. Saved agreements and normal role permissions jointly determine module access. See [Plan features](PLAN_FEATURES.md).
