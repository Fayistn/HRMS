# Daily unpaid breaks

## Admin workflow

Attendance uses the existing clock-in and clock-out. In Log Attendance or Edit Attendance there is one optional **Unpaid break (minutes)** field. Leave it blank to use the scheduled break, capped at the recorded attendance duration. Enter a smaller number to reduce it, or **0** if no unpaid break was taken. The number must be a whole number, cannot be negative, and cannot exceed either the captured scheduled break or elapsed attendance.

Examples with a scheduled 60-minute break:

| Recorded time | Default break | Default working time | Admin enters | Updated working time |
| --- | --- | --- | --- | --- |
| 09:00–18:00 (540 min) | 60 min | 480 min | 20 min | 520 min |
| 11:30–12:00 (30 min) | 30 min | 0 min | 0 min | 30 min |
| 10:30–12:00 (90 min) | 60 min | 30 min | 10 min | 80 min |

This is a configured deduction, not a measurement of whether the employee actually took a break. Short entries may initially have zero working time. Admins should enter the actual break when it differs. The existing attendance status checks still flag contradictory statuses and zero working time; these are general attendance checks, not a break approval workflow.

## Records and permissions

- Each day captures the scheduled break and stores its actual daily deduction. Editing a schedule does not replace existing daily deductions or the captured limit.
- Ordinary updates that omit the field retain the saved deduction, capped if clock times are shortened. Explicitly leaving it blank resets it to the capped scheduled default.
- Employees continue to clock in/out and see their own recorded hours. Employee-submitted custom break values are ignored on punch routes. Only attendance managers can create or edit manual deductions.
- Admins retain one simple optional break field with no mandatory break-specific review or explanation. Employees can request a smaller break deduction with a reason; only an attendance manager can approve or reject it. Existing Notes remain available.
- Changes record old/new daily deductions and working minutes in the audit log.
- Finalized attendance and approved/paid payroll periods remain locked. An edited daily deduction invalidates a previously calculated draft, requiring regeneration before approval.
- Monthly sheets, summaries and reports include ordinary attendance directly.

## Existing data

Migration `2026_10_04_000004_simplify_daily_attendance_breaks.php` clears obsolete review flags. Existing deductions and financial totals stay unchanged. Previously uncalculated open completed entries receive the capped scheduled default and a system audit entry. Finalized rows and approved/paid payroll amounts, including archived periods, are preserved. Previously stored request rows and audit entries remain intact. The request controller, service, routes and UI have been restored as an optional employee workflow. The obsolete `break_review_required` flag stays inactive; ordinary attendance is calculated immediately.

## Employee requests and HR approval (restored 4 October 2026)

1. On their completed attendance entry, the employee clicks **Request Break Time Correction**, enters the smaller break duration (0 means no unpaid break) and a reason, then sends it. A reduction must stay within the captured schedule limit, elapsed attendance and current daily deduction. No-change/increase requests are rejected.
2. Employees see only their own requests in **My Break Time Corrections**, with Pending, Approved or Rejected status. They cannot change attendance or review requests directly.
3. Attendance managers open **Break Time Corrections**, which defaults to pending requests. They approve or reject; rejection requires an HR response. Approval applies the requested deduction and recalculates worked/payable minutes, overtime and the suggested attendance status through the shared attendance service.
4. Submission leaves recorded attendance unchanged. Duplicate pending requests are blocked. A changed attendance snapshot makes approval invalid; HR can reject it and the employee can submit a current request. Finalized attendance and approved/paid payroll periods cannot be changed. Rejection remains available to close obsolete requests after a period is locked.
5. Pending requests for payroll employees block payroll approval for that month. Approval of a correction changes the payroll input fingerprint, so an existing draft must be regenerated and checked. Requests and before/after attendance changes retain audit history.

Restoration uses the existing tenant table; no data reset or new schema migration is required. Historical requests remain available, but snapshots from an older or changed attendance state may require rejection and resubmission.

## Verification after restoration

59 attendance, payroll, salary preparation and report tests passed (888 assertions), including employee ownership/privacy, duplicate requests, approval/rejection, stale snapshots, locked payroll and draft recalculation. Blade compilation and PHP formatting checks passed. A MySQL request/approval check confirmed 90 recorded minutes with a requested 10-minute break becomes 80 working minutes; all verification writes were rolled back. The live Aipsoft request page loads successfully.
