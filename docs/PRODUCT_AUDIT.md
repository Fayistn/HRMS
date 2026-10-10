## Implementation follow-up — 18 September 2026

The V1 changes address the reviewed payroll workflow, historical salary calculation, published-slip access, tenant sessions, leave accounting and imports. See [current V1 scope and limitations](V1.md). Findings below describe the pre-V1 baseline; do not treat them as the current implementation status without rechecking.

# Product Readiness Audit

**Status:** remediation in progress. This application must not yet be sold or used with real employee data.

## What is already solid

- The codebase has a sensible Laravel separation between landlord and tenant models.
- Core modules exist for employee records, attendance, leave, payroll, assets, reporting, and RBAC.
- Tenant data is intended to live in separate databases, which is a good isolation baseline.
- The project now has an automated-test configuration that uses disposable SQLite tenant databases instead of the configured MySQL environment.
- Attendance self-service and administration permissions are now separated, sensitive views are record-scoped, punch corrections are audited, and invalid clock-out sequences are rejected. See [Attendance Module](ATTENDANCE_MODULE.md).
- The Super Admin panel now protects landlord routes by active role, rate-limits login, keeps failed provisioning retryable, starts trials only after successful approval, supports subscription renewal, and enforces lifecycle transitions. See [Super Admin Platform](SUPER_ADMIN_MODULE.md).

## Release blockers

1. **Credential safety:** a shared initial password is present in source code and user-facing pages. Production onboarding must use a one-time invitation or an administrator-supplied secret that is never displayed again or persisted in plain text.
2. **Authorization scope:** ordinary employees and department leads can be granted broad module-view permissions, but current routes do not consistently limit records to the person or team entitled to see them. Employee documents, leave documents, attendance, and payslips require explicit record-level authorization.
3. **Sensitive-data protection:** employee identity, passport, visa, bank, and insurance values are stored as plain database strings, despite the architecture document promising encryption at rest.
4. **Payroll correctness:** the present calculation assumes a universal 30-day month and static earnings/deductions. It does not yet implement configurable pay calendars, unpaid-leave rules, statutory rules, proration, approvals, or an immutable payroll snapshot suitable for a legal payroll product.
   Attendance-derived deductions are also blocked from release until attendance periods are schedule-aware and finalized.
5. **Leave correctness:** leave days include weekends and holidays, cross-year requests use only the start-year balance, required proof is not enforced, and approval state transitions are not protected against concurrent or repeated actions.
6. **Plan entitlements:** employee capacity is enforced for manual creation, CSV imports, and reactivation based on active/on-leave employees. Feature flags remain configuration data until their commercial packaging is approved.
7. **Deployment routing:** the wildcard tenant base domain is configurable, but custom per-tenant domains still require a documented DNS/proxy verification and routing workflow.
8. **Landlord recovery and audit:** central tenant, subscription, and invoice tables still need recoverable soft deletion and a dedicated Super Admin audit trail. These require an approved central schema migration.

## Product position for the first release

The first commercial release should be a **configurable core HR platform**, not a legal payroll engine for every country. Its supported scope should be:

- Employee directory and secure document vault
- Role-scoped HR and employee self-service
- Attendance recording and configurable working schedules
- Leave policies and approval workflows
- Assets, reporting, and auditable HR operations

Payroll should initially be labelled **salary preparation / payroll draft** unless each target country has validated statutory rules, a legal review, and country-specific automated tests.

## Engineering gates before real customer data

1. No known critical or high-severity security defect.
2. Passing automated test suite using only isolated test data.
3. Permission tests cover each sensitive route and record-level scope.
4. Backup, restore, monitoring, and deployment runbooks are documented and rehearsed.
5. Every country-specific payroll or leave policy is configuration-driven and has acceptance tests.
6. A non-developer can set up a company, create HR users, and complete core workflows from the product documentation.

## Human-maintainability standard

Future developers must be able to work without an AI by relying on:

- Explicit service-layer business rules and typed PHP code
- Database migrations that explain status values and preserve old data
- Tests that explain expected behaviour instead of relying on manual clicks
- A documented local setup and safe test command
- A truthful roadmap that distinguishes working features from release-ready features

