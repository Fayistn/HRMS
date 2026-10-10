# Master Agent Instructions & Workspace Rules

> **Project**: Enterprise Multi-Tenant SaaS HRMS  
> **Framework**: Laravel 13.x | **Runtime**: PHP 8.3.8 (Laravel Herd) | **Database**: MySQL 8.x (Multi-Database Architecture)  
> **Frontend**: Bootstrap 5.3 + jQuery 3.7+

---

## 1. Core Operating Principles

### A. Code Readability & Explicit Logic (Non-Negotiable)
- **Prefer clarity over cleverness**: Write clean, multi-line, readable code with descriptive variable and method names rather than compressed, complex one-liners.
- **Strict Typing**: Use `declare(strict_types=1);` in all PHP classes. Use typed parameters and return types everywhere.
- **Service & Action Pattern**: Keep Controllers slim. Business logic must live in dedicated `Services` or `Actions` wrapped in database transactions (`DB::transaction()`).
- **DRY & Reusable Functionality**: Already created functions or methods must be designed and utilized as reusable types/components. Always check existing services, traits, and helper classes before creating duplicate logic. Extract common business calculations, formatting, and query scopes into modular, reusable utilities.

### B. Database Safety & Integrity Rules
- **Soft Deletes by Default (Strict Rule)**: Use soft deletes (`use Illuminate\Database\Eloquent\SoftDeletes;` and `$table->softDeletes();`) on all operational and core tables (**Attendances**, Employees, Branches, Departments, Designations, Leave Requests, Payrolls, Tenants) to prevent accidental and permanent data loss. Hard deletes should only be an explicit, deliberate exception.
- **Pragmatic Rules with Exceptions**: Avoid rigid, inflexible hard rules when practical business needs, multi-country differences, or performance optimizations require justified exceptions.
- **User Permission for Changes**: Always ask and obtain user approval before executing destructive database changes, altering existing working modules, or changing core table structures.
- **Field Defaults**: When adding new fields/columns to database tables, use `nullable()` (default `NULL`) wherever applicable to maintain backward compatibility.
- **Status Field Documentation**: When using `enum` or `status` fields, always add explicit `->comment('Values: state1, state2, ...')` to the migration column definition so any developer inspecting the database immediately understands the possible values.
- **Database Transactions**: All multi-step write operations (e.g. employee creation + user account + document creation, or payroll generation) must be wrapped in `DB::transaction()`.
- **Query Optimization**: Always use eager loading (`with()`) to prevent N+1 query performance problems. Index all foreign keys, tenant lookup keys, and date-range filters.

### C. Multi-Tenant SaaS Isolation & Multi-Database Rule
- **Strict Tenant Separation**: Central platform data (Landlord) lives in `hrms_central`. Each tenant company gets their own isolated database (`hrms_tenant_{id}`).
- **Cross-Tenant Prevention**: Never mix landlord queries with tenant queries. Always ensure the tenant database connection is dynamically configured and active during tenant-scoped requests.
- **Subscription Enforcement**: Always verify tenant subscription status (`active`, `trial`, `past_due`, `expired`, `suspended`) before granting access to tenant routes.

### D. Environment Execution Rules
- **Herd Environment Path**: Always execute PHP/Composer commands with the Herd binary path:
  ```powershell
  $env:PATH = "C:\Users\DELL\.config\herd\bin;" + $env:PATH
  ```

### E. Frontend Conventions & Alert Standards
- **Framework**: Bootstrap 5.3 for layout, styling, and grid.
- **Scripting**: jQuery 3.7+ for DOM manipulation, AJAX requests, and dynamic UI interactions.
- **Software Default Alerts Only (Strict Rule)**: **NEVER** use browser-native JavaScript dialogs (`alert()`, `confirm()`, or `onsubmit="return confirm(...)"`). **ALWAYS** use software-default UI alerts: Bootstrap 5 modals, SweetAlert2 confirmation dialogs (`class="confirm-action"` with `data-confirm-*` attributes), and styled Bootstrap session flash alerts.
- **Responsiveness**: All UI pages must be 100% responsive across mobile, tablet, laptop, and large screens.
- **User-Friendly UI**: Use clean cards, clear stat counters, responsive data tables, sweet alerts / toast notifications, and accessible forms.

### F. Mandatory Documentation Updates
- Whenever database schemas, controllers, actions, or new modules are created or altered, update the corresponding documentation files in the [`docs/`](file:///c:/HRMS/docs/) directory.

---

## 2. Directory Structure Conventions

```text
app/
├── Http/
│   ├── Controllers/
│   │   ├── Landlord/          <-- Super Admin Platform controllers
│   │   ├── Tenant/            <-- Company Admin, HR & Employee controllers
│   │   └── Auth/
│   ├── Middleware/
│   │   ├── IdentifyTenant.php
│   │   ├── VerifyTenantSubscription.php
│   │   └── CheckRolePermission.php
│   └── Requests/              <-- Form Request Validation classes
├── Models/
│   ├── Landlord/              <-- Tenant, Plan, Subscription, LandlordUser
│   └── Tenant/                <-- Employee, Department, Attendance, Leave, Payroll, etc.
├── Services/                  <-- Business Logic, Calculations, Multi-tenant Provisioning
└── Actions/                   <-- Single-purpose Action classes

docs/
├── ARCHITECTURE.md            <-- SaaS Multi-DB architecture & request lifecycle
├── DATABASE_SCHEMA.md         <-- Data dictionary for Landlord & Tenant DBs
├── MODULES_AND_BUSINESS_RULES.md <-- Detailed HRMS module rules & multi-country logic
├── UI_UX_STANDARDS.md         <-- Bootstrap 5 + jQuery UI guidelines
└── ROADMAP.md                 <-- Development phase checklist & progress
```
