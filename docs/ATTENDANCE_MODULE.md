# Attendance Module

## Current release status

Attendance hardening is in progress. The module is suitable for controlled development and QA, but it must not yet be used as a universal statutory time-and-pay engine.

## Implemented controls

- Employee self-service uses `view_own_attendance` and `clock_own_attendance`.
- Direct managers may receive `view_team_attendance`; company-wide access remains separate.
- Manual creation, correction, and deletion require `manage_attendance`.
- Clock-out without clock-in and repeated clock-out are rejected.
- Configurable schedules store optional IANA time zones, working weekdays, shift times, grace, standard-day, half-day, break, and overtime thresholds.
- Standard-day minutes are calculated on the server as the same-day shift duration minus the configured unpaid break; the schedule form previews this value as times or break minutes change. The break must be shorter than the shift, and the half-day threshold cannot exceed the resulting standard day.
- The half-day limit defaults to half of the standard day, rounded up to the next whole minute. The form recalculates it when shift times or break length change unless the administrator selects a custom limit. The server computes automatic values again on save and stores the resulting limit in the schedule. A custom limit must be shorter than the standard day so a complete shift cannot become a half day. Existing valid custom limits are preserved; invalid stored limits are shown in automatic mode for correction on save. Existing records are not reclassified.
- The overtime limit defaults to the calculated standard day and follows shift/break changes in the form. Administrators can select a custom limit. Automatic limits are recomputed on the server before storing `overtime_after_minutes`; submitted preview values are not trusted. Saved limits differing from the stored standard day are displayed as custom, preserving existing policies. As with half-day limits, a custom value equal to the automatic value is displayed as automatic on subsequent edits. Older callers submitting a limit without a mode retain that explicit limit.
- Self-service clock-out, manual creation/re-entry, and corrections share a duration calculation. The schedule's fixed unpaid break is deducted once per completed record, capped at elapsed whole minutes; it is not inferred from break punches or prorated for short attendance. Worked/payable minutes and total hours exclude that break. Overtime is `max(0, worked_minutes - overtime_after_minutes)`. Incomplete records have no calculated duration/break/overtime; corrections recalculate from the original times rather than deducting the break a second time.
- At self-service clock-out, net worked minutes at or below the schedule's half-day limit are classified as `half_day`, including zero net minutes after a capped break deduction. A duration above that limit retains its present/late status. Manual attendance remains an explicit HR decision. Payroll uses a half-day status as half a day of unpaid absence under the configured deduction policy. This release does not introduce automatic overtime pay.
- Manual entries retain the record's linked schedule or resolve its effective assignment/default schedule when none is linked. Calculations are included in the attendance audit snapshot. Existing stored attendance is not bulk-recalculated; changes apply to new completions and explicit manual corrections. Finalized attendance and locked payroll periods remain protected.
- Employee schedule assignments are effective-dated, with an inherited default schedule.
- Administrators with `manage_attendance` can edit individual assignments from Recent assignments using a Bootstrap modal. The employee is fixed; the schedule and effective dates can change. Errors retain inputs and reopen the relevant editor. Inactive schedules cannot be newly selected, but an existing inactive assignment can retain its schedule while its dates are corrected.
- Assignment creation and editing serialize through the payroll-period lock, reject overlapping inclusive date ranges for an employee, and reject changes affecting approved/paid payroll or finalized attendance (including soft-deleted finalized records). Date-only edits check the dates added or removed; unchanged historical dates do not block a future end-date change. Changing the schedule checks both the old and new periods. Existing attendance/punches are not rewritten. No-op edits create no additional audit entry; successful changes log old/new values and the actor under `attendance.schedule_assignment_update`.
- Recent assignments offers Remove only when the start date is later than the company's current local date. The existing styled confirmation identifies the employee, schedule and start date. The `manage_attendance` DELETE route repeats the start-date check under the payroll-period and assignment row locks, rejects approved/paid payroll and finalized attendance, and rejects any attendance for that employee in the inclusive assignment dates (including soft-deleted records). Started assignments must be ended through Edit instead.
- Removal soft-deletes only the assignment and logs its original/new values and actor as `attendance.schedule_assignment_remove`; saved schedules, attendance and punches remain intact. Schedule resolution, overlap checks and listing exclude removed assignments. Subsequent dates use another applicable assignment or the active default. The employee/schedule/start lookup index is non-unique so a new assignment can replace a removed one without overwriting its history; active duplicates and overlaps remain blocked by the serialized service checks.
- HR administrators can create, update, and assign schedules from the Attendance interface.
- Schedule time inputs use minute precision (`HH:MM`) and a 60-second step. Saved MySQL `TIME` values with zero seconds are rendered without seconds; submission validation also normalizes valid `HH:MM:00` values to `HH:MM` before validating and saving. Nonzero seconds and invalid times are rejected rather than silently truncated. This normalization applies to both creation and editing, including retained input after other validation errors.
- Self-service clock-in and clock-out generate immutable UTC punch events with local date and time-zone evidence.
- Daily summaries include worked, payable, break, and overtime minutes plus finalization metadata.
- Attendance writes use transactions and row locking.
- Clock-in, clock-out, manual creation, correction, and deletion create audit-log entries.
- Tenant requests use the tenant's valid IANA timezone and restore the original application timezone afterward.
- Leave approval cannot overwrite an existing worked attendance record.
- Dates and report filters are validated, and employee visibility is record-scoped.
- The daily attendance date selector shows the selected date's full weekday name. It updates with date selection and previous/next navigation; the weekday alone does not designate a holiday or rest day, which remain governed by company holidays and employee work schedules.

## Manual status review

Both Log Manual Attendance and Edit Attendance show an inline review of the chosen date, effective work schedule, grace period, net worked minutes, company holidays and approved leave. The protected POST `attendance/manual-review` route only previews the result; it requires `manage_attendance` and does not create attendance or audit entries. Saving repeats the same service checks inside the payroll-guard transaction, so disabling JavaScript or submitting directly cannot bypass the rules.

| Status | Review rule |
| --- | --- |
| Present | With complete times, work above the half-day limit and arrival at or before shift start plus grace suggests Present. |
| Late Arrival | With complete times and work above the half-day limit, arrival after shift start plus grace suggests Late Arrival. A complete shift alone does not decide lateness. |
| Half Day | Positive net work at or below the schedule's half-day limit suggests Half Day, including the exact limit. Net work subtracts the configured fixed unpaid break once. |
| Absent | Clock times are forbidden. A holiday or scheduled day off warns HR because Absent may cause an unpaid deduction. |
| On Leave | Requires an approved leave request covering the employee and date. Recorded chargeable dates are authoritative when present. Clock times are forbidden. |
| Holiday | Clock times are forbidden. A scheduled working day not in company holidays requires HR review and a reason. Work actually performed on a holiday is recorded using a working status, with a reviewed exception. |

Ordinary inconsistencies (a different suggested status, work on a day off, missing times, or zero net minutes after the unpaid break) require an explicit HR exception checkbox and a nonblank reason up to 500 characters. Suggestions do not silently change the selected status; HR can use the suggested status or confirm an exception. Changing the employee, date, clock times or status clears the prior confirmation. Selecting Absent, On Leave or Holiday clears the form's clock times. Server validation still rejects times supplied directly for these statuses.

Approved leave cannot be replaced by another attendance status through an exception; HR must resolve it in Leave Requests first. Overlapping approved leaves, finalized attendance (including deleted finalized records), and approved/paid payroll periods also block saving. The preview checks locks and identifies existing active records that must be edited rather than created again. Restoring a nonfinalized deleted record retains its linked schedule. Validation failures retain the submitted fields and reopen the appropriate modal.

Manual audit entries retain the old and new status, calculated duration, review suggestion, warnings, schedule/leave context, exception confirmation and reason under `new_values.status_review`, along with the existing actor and timestamp. There is no schema change or automatic correction of historical records. Payroll behavior remains unchanged: Late does not itself deduct salary, Half Day can cause a half-day unpaid deduction, and missing clock-out remains flagged for payroll review.

Edit Attendance loads the exception reason from the latest manual/self-service write for that attendance ID, using a batched tenant-scoped audit query for the visible records. When warnings remain, the reason is prefilled for editing and HR must confirm again before saving. If policy changes remove the warning, the saved reason remains visible as previously recorded information. Validation failures retain the newly submitted reason. A later attendance correction without an exception clears the current reason instead of reviving an older one; earlier reasons remain in the immutable audit history. This also loads reasons saved before this UI fix without a database migration.

Attendance CSV imports keep their existing four columns. Since they have no clock times, working statuses show review warnings in the preview. Importing those rows requires explicit confirmation; the required notes become each row's audited exception reason. Hard conflicts remain blocked. Commit repeats the reviews under the payroll lock and refreshes session warnings if policies changed since preview. Employee CSV import is unaffected.

## Business invariants

1. A self-service user can punch only their own attendance.
2. Administrative changes must be attributable through the audit log.
3. A clock-out must follow a clock-in and cannot be replaced by a second self-service punch.
4. Worked time must not be erased by leave synchronization.
5. Payroll must eventually consume finalized attendance, not infer payable deductions from incomplete raw records.

## Remaining release blockers

- Branch holiday calendars, Ramadan variations, and country-specific rest-day exceptions
- Break punches, split shifts, overnight shifts, and multiple work sessions
- Actual break tracking and exceptions to the fixed-break deduction, including short shifts
- Overtime approval/pay, weekly limits, night work, advanced rounding rules, and country-policy versions
- Employee correction request and manager approval workflow
- Break and correction events must be added to the immutable punch stream; current self-service in/out punches are immutable
- Attendance-period finalization and payroll reconciliation
- Configurable IP/location collection, retention, consent, and privacy controls
- Tests for concurrency, daylight-saving transitions, future dates, joining/termination dates, and leave overlap

## Design direction

The architecture now separates immutable self-service punch events from daily attendance summaries and provides effective-dated schedules. The next layer is a versioned country-policy engine for breaks, lateness, overtime, holidays, and exceptions. Finalized periods must be locked and referenced by payroll snapshots.
