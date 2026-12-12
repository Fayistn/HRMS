# Multiple salary changes on one effective date

Implemented 11 October 2026. The existing Salary & Benefits modal and history are retained. HR can save salary, recurring-component and OT changes more than once for the same employee and effective date.

## Selection and safeguards

Each successful save appends a complete compensation package, rather than changing or adding money to an earlier package. Earlier entries retain their IDs, values, reasons, creators and timestamps. The package with the greatest effective date not after the calculation date applies; ties use the greatest revision ID. IDs reflect save order under the existing company payroll lock. The same model query scopes enforce this order in current salary/OT displays, history, daily OT review and payroll snapshots. A later-created backdated entry never overrides a package with a later effective date.

The latest saved entry for a shared effective date is shown first in history. History now shows change types and before/after values rather than treating each complete package as an independently active event. An OT-only revision that retains an increased basic salary does not label the preceding salary hike as Replaced. Current basic salary and OT appear together above the history. The modal explains the full-package selection rule. HR uses the real effective date, not a fabricated later date to bypass an error. Existing validation, tenant/session permissions, payroll currency and calculation rules are unchanged. See SALARY_CHANGE_HISTORY.md.

Each event is audited with its new revision ID, components, OT rule and reason; same-date saves include the preceding entry as old values and its ID as supersedes_revision_id. Existing approved/paid payroll protection (including archived batches) rejects writes affecting locked periods before a new entry is created. Existing OT confirmations become stale when their applicable revision changes, even if the effective date matches. HR must review/reconfirm affected OT and regenerate stale drafts before approval. Published explanations and payslips continue to use saved snapshots.

## Schema and rollout

Tenant migration `2026_10_11_000001_allow_same_date_salary_revisions` adds a non-unique `(employee_id, effective_from, id)` lookup before dropping the old `(employee_id, effective_from)` unique index. It changes indexes only; no salary rows, schema columns or payroll values are rewritten. The employee foreign key retains an employee-leading index. Rollback refuses to restore date uniqueness if multiple saved entries exist; it never deletes history to make rollback possible.

Applied through `v1:upgrade` to the fully provisioned local MySQL tenants `tcs`, `v1india`, `aipsoft` and `test-a` on 11 October 2026 after the seven isolated same-date tests passed. Only the target migration was pending in each database. Existing salary revisions, salary slips, salary structures, employee and payroll rows were hash-compared before/after and remained unchanged; the non-unique lookup and unchanged foreign keys were verified. Other demo entries without provisioned databases or prerequisite tables were skipped. New tenant provisioning automatically runs the migration. Inspect pending migrations before upgrading an existing workspace so unrelated schema changes are not applied inadvertently.

## Verification

The isolated targeted run passed **7 tests / 151 assertions**. Coverage checks several same-date salary/OT saves, immutable earlier rows, audit data, consistent salary/OT display and payroll selection, actual-calendar proration, future and backdated events, stale review/draft protection, locked/paid/archived payroll, employee permissions, tenant sessions and safe index migration/rollback. The combined regression run passed **97 tests / 1,122 assertions** in approximately 384 seconds, covering `SameDateSalaryRevisionTest`, `V1PayrollTest`, `OvertimePayrollTest`, `SalaryBreakdownTest` and `TenantPayrollTest`. Test databases were isolated SQLite tenant databases, separate from the local MySQL demo databases. The seven targeted cases are included in the combined total, not additional to it.

Pint passed on all seven changed PHP files. Browser verification confirmed the updated help text in the existing modal and history; at 390 px the page had no horizontal overflow and the modal fit within the viewport. No live compensation package was saved for UI verification. The MySQL rollout verified the actual non-unique index, foreign keys and unchanged existing rows separately from the isolated tests.
