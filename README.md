# HRMS portfolio demo

[Run the project locally with a fresh database and demo accounts](INSTALL.md).

# Enterprise Multi-Tenant SaaS HRMS

A professional, enterprise-grade **Human Resource Management System (HRMS)** built as a **Multi-Tenant SaaS application** with dedicated database-per-tenant isolation, multi-country localization, role-based access control (RBAC), and full HR lifecycle automation.

---

## 🛠 Tech Stack

* **Backend**: Laravel 13.x (PHP 8.3.8 via Laravel Herd)
* **Database Architecture**: MySQL 8.x (Multi-Database: `hrms_central` for platform + `hrms_tenant_{id}` per client)
* **Frontend**: Bootstrap 5.3 + jQuery 3.7+
* **Icons & Fonts**: Bootstrap Icons + Plus Jakarta Sans

## Local Windows startup

Use the maintained startup script so PHP has a writable temporary directory for document uploads:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\start-local.ps1
```

---

## 📁 Architecture & Documentation Index

All architectural guidelines, schemas, business logic, and roadmaps are documented in the [`docs/`](./docs/) directory:

1. [**`AGENTS.md`**](./AGENTS.md) - Master AI agent rules, coding standards, database safety guidelines, and execution environment rules.
2. [**`docs/ARCHITECTURE.md`**](./docs/ARCHITECTURE.md) - SaaS multi-database architecture, request lifecycle, tenant switching, multi-country localization, and security model.
3. [**`docs/DATABASE_SCHEMA.md`**](./docs/DATABASE_SCHEMA.md) - Complete data dictionary for Landlord and Tenant databases with nullability rules and indexes.
4. [**`docs/MODULES_AND_BUSINESS_RULES.md`**](./docs/MODULES_AND_BUSINESS_RULES.md) - Deep dive into core HR modules (Employee lifecycle, Attendance, Leaves, Multi-Country Payroll, RBAC matrix, and Subscription enforcement).
5. [**`docs/UI_UX_STANDARDS.md`**](./docs/UI_UX_STANDARDS.md) - Bootstrap 5 + jQuery UI component patterns, responsive grid rules, and design tokens.
6. [**`docs/ROADMAP.md`**](./docs/ROADMAP.md) - Phased implementation milestones and progress tracker.
7. [**`docs/PRODUCT_AUDIT.md`**](./docs/PRODUCT_AUDIT.md) - Current release-readiness assessment, known blockers, and engineering gates.
8. [**`docs/FILE_UPLOADS.md`**](./docs/FILE_UPLOADS.md) - Private document storage, supported formats, limits, permissions, and deployment checks.
9. [**`docs/SUPER_ADMIN_MODULE.md`**](./docs/SUPER_ADMIN_MODULE.md) - Tenant provisioning, subscription validity, plan rules, lifecycle transitions, and landlord security.
10. [**`docs/COUNTRY_PRICING_MIGRATION.md`**](./docs/COUNTRY_PRICING_MIGRATION.md) - Exact Country + Plan pricing architecture, migration behavior, and configuration steps.

---

## 🚀 Quick Start (Development)

Copy `.env.example` to `.env`, configure the landlord MySQL connection, and set a unique `LANDLORD_ADMIN_INITIAL_PASSWORD` before running the landlord seeder. Never commit the populated `.env` file.

### 1. Ensure Environment Path
```powershell
$env:PATH = "C:\Users\DELL\.config\herd\bin;" + $env:PATH
```

### 2. Start Development Server
```powershell
php artisan serve
```
Access the application at [http://127.0.0.1:8000](http://127.0.0.1:8000).

### 3. Run the isolated automated tests

```powershell
php artisan test
```

The test configuration uses an in-memory landlord database and disposable tenant SQLite files under `storage/framework/testing/tenants`. It does not create or drop MySQL tenant databases.
