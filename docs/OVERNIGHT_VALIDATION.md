# Overnight attendance validation

Validated on 11 October 2026.

## Automated regression

Result: **186 tests passed, 2,298 assertions, no failures or errors** using isolated SQLite databases. Existing demonstration payroll was not regenerated.

Suites: OvernightAttendanceTest, AttendanceIntervalTest, TenantAttendanceTest, OvertimePayrollTest, SalaryBreakdownTest, V1PayrollTest, TenantPayrollTest, SameDateSalaryRevisionTest, SalaryPackagePreviewTest and TenantRolePermissionMatrixTest.

Coverage includes planned overnight schedules, normal shifts extended into the next day, month/year/leap-day boundaries, actual UTC punches during daylight-saving changes, one recorded break deduction, break corrections, OT confirmation invalidation, salary and OT rate snapshots, payroll reconciliation, overlapping sessions, long-session reasons, closed periods, permissions and published historical explanations.

The OT example verifies that 09:00 to 01:00 next day, less a 60-minute break, leaves 900 working minutes. A 480-minute threshold produces 420 eligible OT minutes. HR confirming all minutes at INR 150/hour produces INR 1,050 OT pay.

Machine-readable evidence is stored in the task workspace:

- `outputs/overnight-regression.log`
- `outputs/overnight-regression.xml`

Final PHP formatting checks and Blade template compilation passed. No payroll rules were changed after the successful regression run; the final test-file changes were formatting only.

## Database rollout

The nullable additive migration `2026_10_11_120000_add_overnight_attendance_fields` was applied using the existing `v1:upgrade` process to **aipsoft, v1india, tcs and test-a**. Tcs remains suspended; migration does not grant access.

For each workspace, SHA-256 hashes and row counts were captured before and after for attendances, work_schedules, payrolls and salary_slips, excluding only the newly added columns. All sixteen table comparisons matched; all new columns were present. Evidence: `outputs/overnight-before.json` and `outputs/overnight-after.json`.

Older demonstration workspaces with unrelated earlier migrations pending were not upgraded as part of this rollout. Unprovisioned demonstration workspaces were also left unchanged. New companies receive the new fields through normal provisioning.

MySQL was restarted normally without deleting or repairing data files. The application server responds on port 8000. Existing browser sessions may require signing in again after the service restart.

## Interface checks and limits

The new schedule form was checked with 20:00 start, 04:00 end and **Shift ends the next day** selected: standard minutes 420, half-day minutes 210 and automatic OT threshold 420 with the default 60-minute break. The form was checked at desktop size and at 390-pixel mobile width; controls stack without page overflow.

Manual attendance has a separate **Clock-out date**, preserving the starting attendance date. Daily attendance, ESS and monthly detail displays show the next-day end date. Automated HTTP and render tests exercise creating and editing these records and the saved payroll explanation.

Continuous sessions are limited to 24 elapsed hours. Sessions over 16 elapsed hours require HR exception confirmation and a reason; ESS asks HR to record the exceptional clock-out. A continuous session uses its starting date for calendar classification, salary rate and payroll month. It is not split into a second attendance day at midnight.

Manual repeated local times during a daylight-saving fall-back cannot be disambiguated in the form; actual ESS UTC punches retain their precise elapsed time. Multiple independent sessions per attendance date and biometric-device integration remain outside this change.
