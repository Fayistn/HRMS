## V1 additions — 18 September 2026

The additive V1 migration adds company_settings, salary_revisions and payroll_adjustments; extends employees, payrolls, salary_slips, leave_requests and leave_balances. See [V1 schema and upgrade guide](V1.md#database-additions). Original databases have not yet been migrated. The older schema inventory below is historical where it differs.

# Database Schema & Data Dictionary

## Schedule assignment removal — 30 September 2026

`employee_work_schedules` now includes nullable `deleted_at` (`TIMESTAMP`) and uses the `SoftDeletes` model trait. Two additive tenant migrations add this column and replace `employee_schedule_effective_unique` with the non-unique `employee_schedule_effective_lookup` index on `(employee_id, work_schedule_id, effective_from)`. Removed rows keep their identity and full history when a replacement is created. Active date-range overlap protection remains in `WorkScheduleService`, serialized through the company payroll-period lock for creation, editing and removal. See [Attendance controls](ATTENDANCE_MODULE.md).

Reverting the lookup-index migration requires resolving duplicate historical keys first; retaining soft-deleted history is the normal upgrade path.

> **Rules**: 
> 1. All new fields must default to `NULL` (`$table->...->nullable()`) wherever applicable to ensure zero breaking changes and maximum extensibility.
> 2. All `enum` and `status` fields must include explicit SQL column comments (`->comment('Values: ...')`) explaining all state transitions for developers.
> 3. Use Soft Deletes (`$table->softDeletes()` / `SoftDeletes` trait) on almost all core tables (Tenants, Employees, Branches, Departments, Designations, Leaves, Payrolls) to prevent permanent loss of business data.
> 4. Avoid rigid, inflexible hard rules; practical and justified exceptions are permitted when required by business or localized logic.

---

## Part 1: Central (Landlord) Database (`hrms_central`)

### 1. `landlord_users` (Platform Super Admins)
| Column | Type | Nullable | Description |
| :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment ID |
| `name` | VARCHAR(255) | No | Super Admin Name |
| `email` | VARCHAR(255) | No | Unique login email |
| `password` | VARCHAR(255) | No | Bcrypt hashed password |
| `phone` | VARCHAR(50) | Yes | Contact phone number |
| `role` | VARCHAR(50) | No | Default: `super_admin` |
| `is_active` | BOOLEAN | No | Default: `true` |
| `remember_token` | VARCHAR(100) | Yes | Remember token |
| `created_at` / `updated_at` | TIMESTAMP | Yes | Timestamps |

### 2. `plans` (Subscription Packages)
| Column | Type | Nullable | Description |
| :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment ID |
| `name` | VARCHAR(100) | No | E.g., Starter, Pro, Enterprise |
| `slug` | VARCHAR(100) | No | Unique slug |
| `description` | TEXT | Yes | Plan features overview |
| `max_employees` | INT | No | Employee limit (-1 for unlimited) |
| `features` | JSON | Yes | Enabled module flags |
| `is_active` | BOOLEAN | No | Default: `true` |
| `created_at` / `updated_at` | TIMESTAMP | Yes | Timestamps |

### 3. `plan_prices` (Country + Plan Catalogue)
| Column | Type | Nullable | Description |
| :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment ID |
| `plan_id` | BIGINT UNSIGNED | No | FK -> `plans.id`; unique together with `country_id` |
| `country_id` | BIGINT UNSIGNED | No | FK -> `countries.id`; unique together with `plan_id` |
| `currency` | VARCHAR(3) | No | Uppercase ISO 4217 billing currency code |
| `price_monthly` | DECIMAL(10,2) | No | Current monthly catalog price |
| `price_yearly` | DECIMAL(10,2) | No | Current yearly catalog price |
| `trial_days` | SMALLINT UNSIGNED | No | Trial duration for this exact Country + Plan offering |
| `is_active` | BOOLEAN | No | Available for new subscriptions |
| `deleted_at` | TIMESTAMP | Yes | Soft-delete timestamp; historical subscriptions remain readable |
| `created_at` / `updated_at` | TIMESTAMP | Yes | Timestamps |

### 4. `tenants` (Client Companies / Subscribers)
| Column | Type | Nullable | Description |
| :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment ID |
| `company_name` | VARCHAR(255) | No | Company legal name |
| `slug` | VARCHAR(100) | No | Unique subdomain identifier |
| `domain` | VARCHAR(255) | Yes | Custom domain if applicable |
| `database_name` | VARCHAR(100) | No | Name of tenant MySQL DB (e.g. `hrms_tenant_1`) |
| `contact_name` | VARCHAR(150) | Yes | Primary contact person; required for newly created companies |
| `contact_designation` | VARCHAR(100) | Yes | Primary contact person's job title; required for newly created companies |
| `contact_email` | VARCHAR(255) | No | Primary owner email |
| `contact_phone` | VARCHAR(50) | Yes | Primary contact phone; required for newly created companies |
| `lead_source` | VARCHAR(40), indexed | Yes | Acquisition source; required for newly created companies |
| `lead_source_details` | VARCHAR(255) | Yes | Campaign, referrer, sales executive, partner, or other source details |
| `country` | VARCHAR(100) | Yes | Operating country |
| `timezone` | VARCHAR(100) | Yes | Default: `UTC` |
| `currency` | VARCHAR(10) | Yes | Default: `USD` |
| `logo_path` | VARCHAR(255) | Yes | Path to company logo |
| `status` | ENUM | No | `pending`, `active`, `suspended`, `terminated` |
| `approved_by` | BIGINT UNSIGNED | Yes | FK -> `landlord_users.id` |
| `approved_at` | TIMESTAMP | Yes | Date of approval |
| `created_at` / `updated_at` | TIMESTAMP | Yes | Timestamps |

### 5. `subscriptions` (Tenant Subscription Lifecycle)
| Column | Type | Nullable | Description |
| :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment ID |
| `tenant_id` | BIGINT UNSIGNED | No | FK -> `tenants.id` (Indexed) |
| `plan_id` | BIGINT UNSIGNED | No | FK -> `plans.id` (Indexed) |
| `plan_price_id` | BIGINT UNSIGNED | Yes | FK -> exact `plan_prices` country + plan offering |
| `billing_currency` | VARCHAR(3) | Yes | Immutable billing currency snapshot for the current agreement |
| `price_monthly` | DECIMAL(10,2) | Yes | Monthly price snapshot for the current agreement |
| `price_yearly` | DECIMAL(10,2) | Yes | Yearly price snapshot for the current agreement |
| `status` | ENUM | No | `trialing`, `active`, `past_due`, `expired`, `cancelled` |
| `trial_ends_at` | TIMESTAMP | Yes | Trial period expiration |
| `starts_at` | TIMESTAMP | No | Subscription start date |
| `expires_at` | TIMESTAMP | No | Subscription expiration date |
| `cancelled_at` | TIMESTAMP | Yes | Cancellation date |
| `created_at` / `updated_at` | TIMESTAMP | Yes | Timestamps |

### 6. `tenant_activity_logs` (Company Lifecycle Timeline)
| Column | Type | Nullable | Description |
| :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment ID |
| `tenant_id` | BIGINT UNSIGNED | No | FK -> `tenants.id`; company whose lifecycle changed |
| `actor_landlord_user_id` | BIGINT UNSIGNED | Yes | FK -> `landlord_users.id`; null for scheduled/system events |
| `event_type` | VARCHAR(80), indexed | No | Stable machine name such as `company_created`, `trial_started`, or `subscription_renewed` |
| `event_key` | VARCHAR(191), unique | Yes | Idempotency key for date-triggered and reconstructed events |
| `title` | VARCHAR(255) | No | Human-readable timeline title |
| `description` | TEXT | Yes | Human-readable explanation |
| `metadata` | JSON | Yes | Relevant subscription IDs, before/after state, plan IDs, and dates |
| `occurred_at` | TIMESTAMP, indexed | No | Business event time, which may differ from insertion time |
| `created_at` / `updated_at` | TIMESTAMP | Yes | Record timestamps |

The table is the central, append-only company lifecycle history. The installation migration reconstructs creation and known access-start events for existing companies from stored dates. Subscription payment transactions will use a separate payment ledger later; payment success, failure, refund, and charge identifiers must not be inferred from subscription status.

---

## Part 2: Tenant Database (`hrms_tenant_{id}`)

### 1. `users` (Company Staff & Admin Logins)
| Column | Type | Nullable | Description |
| :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment ID |
| `name` | VARCHAR(255) | No | Full Name |
| `email` | VARCHAR(255) | No | Unique login email |
| `password` | VARCHAR(255) | No | Hashed password |
| `role_id` | BIGINT UNSIGNED | Yes | FK -> `roles.id` |
| `employee_id` | BIGINT UNSIGNED | Yes | FK -> `employees.id` |
| `is_active` | BOOLEAN | No | Default: `true` |
| `last_login_at` | TIMESTAMP | Yes | Login tracking |
| `remember_token` | VARCHAR(100) | Yes | Token |
| `created_at` / `updated_at` | TIMESTAMP | Yes | Timestamps |

### 2. `roles` & `permissions` (Tenant RBAC)
* `roles`: `id`, `name` (`Company Admin`, `HR Manager`, `Department Lead`, `Employee`, `Accountant`), `description` (nullable), `is_system`, `created_at`, `updated_at`.
* `permissions`: `id`, `name`, `group` (`employees`, `attendance`, `leaves`, `payroll`, `assets`, `organization`, `reports`, `audit_logs`, `settings`, `permissions`), `created_at`, `updated_at`.
* `role_has_permissions`: `role_id`, `permission_id` (Composite PK).

### 3. `departments`, `designations`, & `branches`
* `branches`: `id`, `name`, `code`, `country`, `state`, `city`, `address`, `timezone`, `is_active`.
* `departments`: `id`, `branch_id`, `name`, `code`, `head_employee_id`, `created_at`, `updated_at`.
* `designations`: `id`, `department_id`, `title`, `description`, `created_at`, `updated_at`.

### 4. `employees` (Core Master Profile)
| Column | Type | Nullable | Description |
| :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment ID |
| `employee_code` | VARCHAR(50) | No | Unique Company Employee Code (e.g. `EMP-001`) |
| `first_name` | VARCHAR(100) | No | First Name |
| `last_name` | VARCHAR(100) | Yes | Last Name |
| `email` | VARCHAR(255) | No | Official Company Email |
| `personal_email` | VARCHAR(255) | Yes | Personal Email |
| `phone` | VARCHAR(50) | Yes | Contact Phone |
| `gender` | ENUM | Yes | `male`, `female`, `other` |
| `nationality` | VARCHAR(100) | Yes | Country of Origin |
| `date_of_birth` | DATE | Yes | DOB |
| `national_id_number` | VARCHAR(100) | Yes | Civil ID / Emirates ID / National ID |
| `passport_number` | VARCHAR(100) | Yes | Passport Document Number |
| `passport_expiry_date` | DATE | Yes | Passport expiration date |
| `visa_number` | VARCHAR(100) | Yes | Visa / Residence Permit Number |
| `visa_expiry_date` | DATE | Yes | Visa expiration date |
| `emergency_contact_name` | VARCHAR(150) | Yes | Emergency Contact Person |
| `emergency_contact_phone` | VARCHAR(50) | Yes | Emergency Contact Number |
| `emergency_contact_relation` | VARCHAR(50) | Yes | Relationship |
| `joining_date` | DATE | No | Date Joined |
| `probation_end_date` | DATE | Yes | Probation End Date |
| `employment_type` | ENUM | No | `full_time`, `part_time`, `contract`, `intern` |
| `employment_status` | ENUM | No | `active`, `on_leave`, `resigned`, `terminated` |
| `branch_id` | BIGINT UNSIGNED | Yes | FK -> `branches.id` |
| `department_id` | BIGINT UNSIGNED | Yes | FK -> `departments.id` |
| `designation_id` | BIGINT UNSIGNED | Yes | FK -> `designations.id` |
| `reporting_manager_id`| BIGINT UNSIGNED | Yes | FK -> `employees.id` |
| `avatar_path` | VARCHAR(255) | Yes | Profile Image |
| `current_address` | TEXT | Yes | Current Residential Address |
| `permanent_address` | TEXT | Yes | Permanent Country Address |
| `bank_name` | VARCHAR(100) | Yes | Bank Name |
| `bank_account_number` | VARCHAR(255) | Yes | Bank Account Number |
| `bank_swift_iban` | VARCHAR(100) | Yes | SWIFT / IBAN / IFSC |
| `basic_salary` | DECIMAL(12,2) | Yes | Base compensation amount |
| `insurance_provider` | VARCHAR(150) | Yes | Health Insurance Provider (e.g. Daman, AXA) |
| `insurance_policy_number` | VARCHAR(100) | Yes | Insurance Policy / Contract Number |
| `insurance_card_number` | VARCHAR(100) | Yes | Member / Insurance Card Number |
| `insurance_coverage_category` | VARCHAR(50) | Yes | Coverage Category (e.g. VIP, Category A) |
| `insurance_expiry_date` | DATE | Yes | Insurance Expiry Date |
| `created_at` / `updated_at` | TIMESTAMP | Yes | Timestamps |
| `deleted_at` | TIMESTAMP | Yes | Soft Delete Timestamp |

### 5. `employee_documents` (Document Vault)
| Column | Type | Nullable | Description |
| :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment ID |
| `employee_id` | BIGINT UNSIGNED | No | FK -> `employees.id` (Cascades on delete) |
| `document_type` | ENUM | No | `passport`, `national_id`, `visa`, `contract`, `certificate`, `other` |
| `title` | VARCHAR(255) | No | Document Display Name |
| `file_name` | VARCHAR(255) | No | Original File Name |
| `file_path` | VARCHAR(255) | No | Isolated Storage Path |
| `file_size` | BIGINT UNSIGNED | No | Size in bytes |
| `mime_type` | VARCHAR(100) | Yes | File MIME Type |
| `expiry_date` | DATE | Yes | Expiry date for alerts |
| `created_at` / `updated_at` | TIMESTAMP | Yes | Timestamps |
| `deleted_at` | TIMESTAMP | Yes | Soft Delete Timestamp |

### 5. `attendances` (Clock-in / Clock-out & Shifts)
| Column | Type | Nullable | Description |
| :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment ID |
| `employee_id` | BIGINT UNSIGNED | No | FK -> `employees.id` (Indexed) |
| `date` | DATE | No | Attendance Date (Indexed) |
| `clock_in` | TIME | Yes | Clock-in time |
| `clock_out` | TIME | Yes | Clock-out time |
| `scheduled_break_minutes` | SMALLINT UNSIGNED | Yes | Planned unpaid break captured for this attendance day |
| `scheduled_shift_minutes` | SMALLINT UNSIGNED | Yes | Planned elapsed shift, including the break, captured for this day |
| `break_minutes` | SMALLINT UNSIGNED | Yes | Daily unpaid break deduction; capped at captured scheduled break and elapsed attendance for new writes; zero means none |
| `break_review_required` | BOOLEAN | Yes | Legacy column retained for migration compatibility; cleared and ignored by the simplified workflow |
| `worked_minutes` / `payable_minutes` | INTEGER | Yes | Recorded elapsed minutes minus this day's confirmed break |
| `overtime_minutes` | INTEGER | Yes | Worked minutes above the schedule threshold; does not automatically create overtime pay |
| `total_hours` | DECIMAL(5,2) | Yes | Total hours worked |
| `status` | ENUM | No | `present`, `absent`, `half_day`, `late`, `holiday`, `on_leave` |
| `clock_in_ip` | VARCHAR(50) | Yes | IP Address verification |
| `clock_in_location` | VARCHAR(255) | Yes | Geolocation GPS coordinates if enabled |
| `notes` | TEXT | Yes | Remarks |
| `created_at` / `updated_at` | TIMESTAMP | Yes | Timestamps |
| `deleted_at` | TIMESTAMP | Yes | Soft Delete Timestamp |

#### `attendance_break_requests` (optional employee corrections, restored 4 October 2026)

Tenant-scoped soft-deleted request table: foreign keys `attendance_id`, `employee_id`, nullable `requested_by`/`reviewed_by`; original/requested break minutes; reason; status (`pending`, `approved`, `rejected`); attendance snapshot; review timestamp/notes; timestamps and `deleted_at`. Compound indexes cover attendance + status and employee + status. Existing data and schema are reused; there is no reset.

The employee submits a reduction for their own completed, open working attendance. Attendance remains unchanged until an attendance manager approves. Approval validates the saved snapshot under a row lock, enforces the daily limit and payroll locks, and uses the attendance service to recalculate minutes and status. Rejection retains the reason and leaves attendance unchanged. Both outcomes retain audit entries; pending requests block approval of the affected payroll month. Request lists are restricted to the employee's own records unless the viewer can manage attendance.

The simplification migration still clears obsolete `break_review_required` flags without overwriting recorded financial totals. The flag is inactive; the optional employee request lifecycle uses the request table's status instead.

### 6. `leave_types`, `leave_balances`, & `leave_requests`
* `leave_types`: `id`, `name` (Annual, Sick, Casual, Maternity, Paternity, Unpaid), `days_per_year`, `is_paid`, `requires_proof`.
* `leave_balances`: `id`, `employee_id`, `leave_type_id`, `year`, `allocated_days`, `used_days`, `pending_days`.
* `leave_requests`: `id`, `employee_id`, `leave_type_id`, `start_date`, `end_date`, `total_days`, `reason`, `document_path`, `status` (`pending`, `approved`, `rejected`, `cancelled`), `approved_by`, `actioned_at`, `admin_remarks`.

### 7. `payrolls` & `salary_slips`
* `salary_structures`: `id`, `employee_id`, `basic_salary`, `housing_allowance`, `transport_allowance`, `medical_allowance`, `other_allowances`, `tax_deduction`, `provident_fund_pension`, `other_deductions`, `net_salary`.
* `payrolls`: `id`, `month`, `year`, `total_employees`, `total_gross`, `total_deductions`, `total_net`, `status` (`draft`, `approved`, `paid`), `processed_by`, `processed_at`.
* `salary_slips`: `id`, `payroll_id`, `employee_id`, `basic_salary`, `total_allowances`, `total_deductions`, `net_salary`, `earnings_breakdown` (JSON), `deductions_breakdown` (JSON), `payment_status` (`unpaid`, `paid`), `payment_date`.

### 8. `audit_logs` (Security & Audit Trail)
| Column | Type | Nullable | Description |
| :--- | :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED (PK) | No | Auto-increment ID |
| `user_id` | BIGINT UNSIGNED | Yes | FK -> `users.id` |
| `action` | VARCHAR(100) | No | E.g. `employee.created`, `salary.updated`, `leave.approved` |
| `ip_address` | VARCHAR(50) | Yes | User IP |
| `user_agent` | TEXT | Yes | Browser details |
| `old_values` | JSON | Yes | State before change |
| `new_values` | JSON | Yes | State after change |
| `created_at` | TIMESTAMP | Yes | Timestamp |


## Central runtime storage — V1 follow-up, 19 September 2026

Landlord now has platform_cache (key/value/expiration), platform_cache_locks (key/owner/expiration), and platform_sessions (id/user_id/ip/user_agent/payload/last_activity). Cache, lock and database-session configuration explicitly defaults to the landlord connection so tenant switching cannot redirect framework storage. These are ephemeral infrastructure tables. See V1.md for upgrade instructions.

## Overtime pay — 10 October 2026

Nullable `salary_revisions.overtime_policy` JSON stores `{enabled, hourly_rate}` independently of monthly components. Attendance adds nullable `overtime_context` JSON, `confirmed_overtime_minutes` unsigned integer, `overtime_review_context` JSON, `overtime_reviewed_by` user foreign key, `overtime_reviewed_at` timestamp and `overtime_review_reason` (500 characters). NULL confirmed minutes means unreviewed; zero is an explicit HR decision. Payroll daily inputs include OT contexts, rate/minutes/reviewer data; earnings_breakdown contains `overtime_pay`. No old slip totals or salary rates are backfilled. See OVERTIME_PAY.md.
