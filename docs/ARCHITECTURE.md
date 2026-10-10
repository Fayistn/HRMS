## V1 request-order correction

IdentifyTenant is explicitly prioritized before authentication. The database is selected through TenantService, scoped per request; the provider no longer performs a second raw database-name assignment. EnsureTenantSession checks tenant binding and disabled users after authentication. See [V1 guide](V1.md).

# Enterprise Multi-Tenant SaaS HRMS Architecture

## 1. High-Level Architectural Overview

This system is built as a **Multi-Tenant SaaS Application with Database-per-Tenant Isolation**. 
Each subscriber (client company) receives its own dedicated database instance. This guarantees maximum security, complete data privacy, and zero risk of cross-company data leakage.

```
                               ┌────────────────────────┐
                               │     Web Requests       │
                               └───────────┬────────────┘
                                           │
                       ┌───────────────────┴───────────────────┐
                       ▼                                       ▼
        ┌─────────────────────────────┐         ┌─────────────────────────────┐
        │  Landlord Subdomain / Path  │         │   Tenant Subdomain / Path   │
        │   (superadmin.domain.com)   │         │     (client.domain.com)     │
        └──────────────┬──────────────┘         └──────────────┬──────────────┘
                       │                                       │
                       ▼                                       ▼
        ┌─────────────────────────────┐         ┌─────────────────────────────┐
        │  Landlord Controller & Auth │         │  Tenant Identification MW   │
        └──────────────┬──────────────┘         │  Subscription Validator MW  │
                       │                        └──────────────┬──────────────┘
                       ▼                                       ▼
        ┌─────────────────────────────┐         ┌─────────────────────────────┐
        │     Landlord Database       │         │       Dynamic Tenant        │
        │      (hrms_central)         │         │     Database Switcher       │
        │  - Tenants & Subscriptions  │         └──────────────┬──────────────┘
        │  - Pricing Plans & Invoices │                        ▼
        │  - Super Admin Users        │         ┌─────────────────────────────┐
        └─────────────────────────────┘         │       Tenant Database       │
                                                │     (hrms_tenant_{id})      │
                                                │  - Employees & Depts        │
                                                │  - Attendance & Leaves      │
                                                │  - Payroll & Slips          │
                                                │  - Client Admin & RBAC      │
                                                └─────────────────────────────┘
```

---

## 2. Multi-Database Architecture

### A. Central (Landlord) Database: `hrms_central`
* **Purpose**: Manages the platform, global subscriptions, tenant registration, licensing, and payment history.
* **Access**: Restricted exclusively to **Super Admin** users.
* **Key Tables**:
  - `landlord_users`: Super admins managing the SaaS platform.
  - `tenants`: Client company registration records (name, slug, domain/subdomain, database name, country, status).
  - `plans`: Subscription plans (e.g., Starter, Professional, Enterprise) with employee limits and feature flags.
  - `subscriptions`: Client subscription state (`trial`, `active`, `past_due`, `expired`, `suspended`), billing intervals, expiry dates.
  - `invoices`: Payment receipts and billing history.
  - `activity_logs`: Global audit trails.

### B. Tenant Databases: `hrms_tenant_{id}` or `hrms_{slug}`
* **Purpose**: Houses all operational HR data for an individual company.
* **Access**: Restricted to the employees, HR managers, and client admins of that specific company.
* **Provisioning**: Automatically generated via a provisioning service upon Super Admin approval or self-service signup.

---

## 3. Multi-Country & Globalization Architecture

To support international companies operating across multiple regions:
1. **Timezone & Locale Handling**:
   - Each company specifies its `default_timezone` (e.g., `Asia/Kolkata`, `America/New_York`, `Asia/Dubai`, `Europe/London`).
   - All timestamps in the database are stored in `UTC` and converted to the company's local timezone for UI display and attendance calculations.
2. **Multi-Currency System**:
   - Company specifies its base currency code (e.g., `USD`, `INR`, `EUR`, `AED`, `GBP`) and symbol.
   - Payroll amounts and salary structures format dynamically according to local currency formatting standards.
3. **Statutory & Regional Payroll Rules**:
   - Configurable salary components, tax deduction brackets, and social security/pension rules configurable per company/country.
4. **Holiday & Workweek Profiles**:
   - Support different weekend configurations (e.g., Saturday-Sunday or Friday-Saturday) and regional national holiday calendars.

---

## 4. Request Lifecycle & Middleware Pipeline

```
1. Request arrives (e.g. https://acme.hrms.test/dashboard)
   │
2. IdentifyTenant Middleware:
   - Extracts subdomain 'acme'
   - Finds tenant in 'hrms_central.tenants'
   - Dynamically configures 'database.connections.tenant'
   - Purges old tenant connection & sets default DB to 'tenant'
   │
3. VerifyTenantSubscription Middleware:
   - Checks if tenant status is 'active' or valid 'trial'
   - Checks if expiration_date >= now()
   - If expired, redirects to friendly subscription-expired renewal screen
   │
4. CheckRolePermission Middleware:
   - Checks user authentication within tenant DB
   - Validates user role and granular permissions for the requested route
   │
5. Controller Execution -> Service Layer -> DB Transaction -> Bootstrap 5 UI Response
```

---

## 5. Security & Isolation Strategy

1. **Strict Data Isolation**: No tenant can ever view another tenant's data because they physically reside in separate MySQL databases.
2. **SQL Injection Protection**: Strict PDO parameter binding across all Eloquent queries and DB operations.
3. **XSS & CSRF Defense**: Blade auto-escaping `{{ }}`, strict CSRF tokens on all POST/PUT/DELETE forms and AJAX jQuery requests.
4. **Sensitive Data Encryption**: Sensitive fields (e.g., bank account numbers, tax identification/social security numbers) are encrypted at rest using Laravel's `Crypt` / Eloquent encrypted casts.
5. **Secure Authentication**: Bcrypt password hashing with high cost factor, rate limiting on login attempts (brute-force protection).
6. **Audit Trail**: Every critical action (salary update, role modification, employee deletion) is recorded in an `audit_logs` table with actor ID, IP address, old values, and new values.

---

## 6. Performance & Query Optimization Guidelines

1. **Database Transactions**: All multi-step write operations must be wrapped in `DB::transaction()`. If any step fails, the entire transaction is rolled back cleanly.
2. **Eager Loading**: Prevent N+1 queries by always using `with(['department', 'designation', 'user'])`.
3. **Index Optimization**: All foreign keys (`employee_id`, `department_id`), status columns (`status`), and date columns (`date`, `created_at`) must have database indexes.
4. **Background Jobs & Queues**: Long-running processes (generating 1000+ payslips, sending bulk email notifications) run asynchronously via Laravel Queues.


Runtime cache/locks and database sessions are pinned to landlord by default. Apply the new landlord runtime-table migration before login. This prevents tenant database switching from redirecting rate limiting or session storage. See V1.md (19 September 2026 follow-up).
