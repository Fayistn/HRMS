# Attendance across midnight

One continuous attendance session belongs to the local date on which the employee clocks in. A planned 20:00–04:00 shift and a normal 09:00 shift extended to 01:00 both use one attendance row, with an explicit next-day clock-out date.

## Using the screens

- **Work Schedules:** tick **Shift ends the next day** for a planned night shift. Standard day, automatic half-day limit and automatic OT threshold use the complete shift length minus the unpaid break.
- **Attendance records → Log Attendance / Edit:** choose the actual **Clock-out date**, either the starting date or the next date. Earlier clock-out times do not silently imply tomorrow. The review panel calculates the complete session.
- **ESS:** Clock Out closes the employee's open session, including a session started yesterday. Another clock-in is rejected while an earlier session remains open. Multiple open legacy sessions require HR correction.
- Daily records, ESS time summaries, monthly time details and saved salary breakdowns identify a next-day clock-out. The start-date cell contains the entire session; the following date does not receive an invented second entry.

## Calculations and payroll

Elapsed time comes from captured UTC instants and the attendance time-zone snapshot. The recorded daily unpaid break is deducted once. Break corrections continue through the existing employee request and HR approval workflow; changing the session invalidates a pending request's snapshot and any OT confirmation.

Working-day OT is working minutes above the applicable OT threshold. On a company holiday or scheduled day off, all working minutes qualify under the existing policy. Classification, employment eligibility, effective salary/OT rate and payroll month use the **starting date**. The system does not split a continuous shift into two premium classifications or two salary rates at midnight. HR must confirm payable OT before payroll approval.

Example: 09:00 on 10 August to 01:00 on 11 August is 960 recorded minutes. A 60-minute unpaid break leaves 900 working minutes. With a 480-minute OT threshold, eligible OT is 420 minutes. Confirming all 420 minutes at INR 150/hour adds INR 1,050 to August payroll.

Saved daily payroll inputs and OT contexts include the clock-out date, attendance time zone and UTC timestamps. Published payslip explanations use these saved inputs only. Old rows with null new fields retain their same-day interpretation and existing OT review fingerprints; no old dates or rates are inferred or backfilled.

## Controls and limits

- End must follow start; the local end date is the same date or next date, and elapsed time cannot exceed 24 hours.
- Sessions over 16 elapsed hours require HR's existing exception confirmation and reason. ESS asks HR to record the clock-out rather than silently accepting an unusually long session.
- Employee sessions cannot overlap. A completed session may end exactly when the next begins. Open sessions also prevent conflicting entries.
- Changes/deletions check the original date and both old/new clock-out dates against closed payroll periods. Approved/paid payroll remains locked.
- Actual ESS UTC punches preserve elapsed time through daylight-saving changes. Manual local times that do not exist are rejected. Ambiguous repeated local times cannot be disambiguated in the manual form; use captured ESS punches or correct the source record through a reviewed process.
- This adds continuous overnight sessions, not multiple independent sessions per attendance date or a biometric-device integration. CSV attendance import remains status-only.

## Schema and upgrade

Nullable additive migration `2026_10_11_120000_add_overnight_attendance_fields` adds `work_schedules.ends_next_day` and `attendances.clock_out_date`, `attendance_timezone`, `clock_in_at_utc`, `clock_out_at_utc`. UTC datetime strings are parsed explicitly as UTC rather than implicitly using the app time zone. No payroll recalculation or historical backfill runs during migration.

Validate with isolated SQLite tenant databases, then apply via `php artisan v1:upgrade <tenant-slug>` to provisioned workspaces. New companies receive the columns through the existing tenant provisioning migrations.

Automated coverage is in `OvernightAttendanceTest` and `AttendanceIntervalTest`, with existing attendance, overtime, salary-breakdown and payroll suites providing regression coverage. The final isolated regression passed 186 tests with 2,298 assertions. The migration was applied to Aipsoft, v1india, tcs and test-a on 11 October 2026; before-and-after hashes confirmed that existing attendance, schedules, payroll and salary-slip records were unchanged. See [validation results](OVERNIGHT_VALIDATION.md) for checks and rollout limits.


## Clock display preference

Clock fields and saved clock displays now follow the company's 12/24-hour preference (AM/PM by default). For example, 20:00–04:00 displays as 08:00 PM–04:00 AM. Explicit start/end dates, starting-date attribution, elapsed duration and overtime remain unchanged. See COMPANY_TIME_FORMAT.md.

