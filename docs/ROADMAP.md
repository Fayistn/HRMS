## Current release: V1 India pilot

Implemented: simpler home, company policy review, salary history, draft/approve/payment workflow, payroll locks and snapshots, leave balances, CSV import/export and tenant-session protection. See [V1 guide](V1.md). Pending release gates: MySQL staging upgrade, accountant reconciliation, backup restoration and pilot feedback. Historical checkboxes below are not proof of customer readiness.

# HRMS Phased Implementation Roadmap

> **Status Tracking**: [x] Completed | [/] In Progress | [ ] Pending

---

## Phase 1: Multi-Database Architecture & Super Admin Foundation
- [x] **Landlord Database Setup**:
  - [x] Configure multi-database connections in `config/database.php` (`landlord` & `tenant`).
  - [x] Create Landlord migrations (`landlord_users`, `plans`, `tenants`, `subscriptions`, `invoices`).
  - [x] Create Landlord Models & Seed default Super Admin account.
- [x] **Tenant Routing & Identification Middleware**:
  - [x] Subdomain / Path tenant resolver (`IdentifyTenant.php`).
  - [x] Dynamic database switcher service (`TenantService.php`).
- [x] **Super Admin Dashboard (Bootstrap 5.3 + jQuery)**:
  - [x] Super Admin authentication & login.
  - [x] Tenant management CRUD (list, review, approve, suspend, activate).
  - [x] Subscription Plans manager.

---

## Phase 2: Tenant Automated Provisioning & Subscription Enforcer
- [x] **Automated Tenant Provisioning**:
  - [x] Automatic tenant database creation (`CREATE DATABASE hrms_tenant_{id}`).
  - [x] Automatic execution of tenant migrations on the newly created database.
  - [x] Default Tenant seeders (Default Roles, Permissions, Leave Types, Company Admin user).
- [x] **Subscription Enforcement**:
  - [x] `VerifyTenantSubscription.php` middleware.
  - [x] Friendly Subscription Expired / Suspended warning views.

---

## Phase 3: Tenant Client Portal, RBAC & Organization Structure
- [x] **Tenant Auth & Dynamic Layout**:
  - [x] Company Admin & Employee login with Bootstrap 5 + jQuery responsive sidebar.
- [x] **Role-Based Access Control (RBAC)**:
  - [x] Pre-seeded roles: `Company Admin`, `HR Manager`, `Department Lead`, `Employee`, `Accountant`.
  - [x] Permissions engine & middleware (`TenantAuthorize.php`).
  - [x] Dedicated **Admin Roles & Permissions Management Center** (`/roles`, `/roles/{role}/permissions`).
  - [x] **Granular Module Permissions Matrix** (View, Save/Create, Edit, Delete, Workflow Actions) across all 10 system modules.
  - [x] Custom role creation with automatic redirects to permission matrix, and safe deletion protections.
- [x] **Organization Setup**:
  - [x] Branches / Multi-location management (with country & timezone settings).
  - [x] Departments & Designations management with Department Heads.

---

## Phase 4: Employee Lifecycle & Document Vault
- [x] **Employee Profile Management**:
  - [x] Sequential employee code generator (`EMP-0001`, `EMP-0002`).
  - [x] Personal details, contact info, Gulf Civil / Emirates ID, Passport & Visa details with expiry.
  - [x] Employment contract, joining date, probation period tracking.
  - [x] Bank Account details & currency compensation.
- [x] **Document Vault**:
  - [x] Employee document upload (Passport, Visa, ID, contract, certificates) with tenant storage isolation.
  - [x] Secure streaming downloads and expiry status tracking.

---

## Phase 5: Attendance & Time Tracking
- [x] **Daily Clock-in / Clock-out**:
  - [x] Employee self check-in widget with live digital clock.
  - [x] IP address capture and optional GPS location capture.
- [x] **Shift & Overtime Automation**:
  - [x] Shift timing configuration with grace period (late arrival detection).
  - [x] Half-day & total hours auto-calculation.
  - [x] Monthly attendance sheet / matrix calendar grid view for HR.

---

## Phase 6: Leave Management & Approval Engine
- [x] **Leave Type & Balance Configuration**:
  - [x] Paid / Unpaid leave policies (Annual, Sick, Casual, Maternity, Unpaid).
  - [x] Automated annual balance assignment & real-time quota tracking.
- [x] **Leave Application & Multi-Tier Approval**:
  - [x] Employee self-service leave request form with dynamic duration calculator & medical certificate upload.
  - [x] Department Lead / HR approval interface with real-time balance checks.
  - [x] Automatic attendance synchronization (`status = 'on_leave'`).

---

## Phase 7: Multi-Country Payroll & Salary Slips
- [x] **Salary Structures**:
  - [x] Configurable earnings (Basic, HRA, Transport, Medical, Other Allowances).
  - [x] Configurable statutory deductions (Tax/TDS, Pension/Social Security, Custom Deductions).
- [x] **Monthly Payroll Processing**:
  - [x] Batch payroll calculation factoring in unpaid absence and half-day wage deductions from Attendance.
  - [x] Review & approval workflow (`Draft` -> `Approved` -> `Paid`).
- [x] **Payslip Generator**:
  - [x] Professional printable & downloadable A4 salary slip with company branding.
  - [x] Employee self-service payslip archive.

---

## Phase 8: Reports, Company Assets & Audit Trail
- [x] **Company Asset Management**:
  - [x] Inventory of laptops, equipment, and company property assigned to staff with serial numbers.
  - [x] Handover and return tracking with condition audit logs.
- [x] **Audit Trail & Activity Log**:
  - [x] Tamper-evident forensic logging of all critical actions (salary changes, asset assignments, payroll approvals).
  - [x] Forensic before/after JSON diff snapshot modal.
- [x] **HR Executive Analytics & Reports**:
  - [x] Interactive headcount, department distribution, 6-month payroll spend, and attendance rate charts (Chart.js).
  - [x] Comprehensive Attendance Summary Report & Annual Payroll Expenditure Report with print/export support.


Super Admin V1 simplification is implemented and verified (19 September 2026): Overview, Companies, Trials & subscriptions; 14 tests / 99 assertions. See SUPER_ADMIN_MODULE.md.

## Deferred: subscription payments and payment history

- [ ] Add a central payment transaction ledger with provider reference, amount, currency, status, billing period, timestamps, and tenant/subscription links.
- [ ] Implement the subscription checkout or manually recorded payment workflow before changing access from payment results.
- [ ] Add lifecycle events for payment initiated, received, failed, refunded, and reversed, linked to the immutable payment transaction ID.
- [ ] Keep payment records separate from subscription status history; never infer that a payment occurred only because a subscription became active or was renewed.

