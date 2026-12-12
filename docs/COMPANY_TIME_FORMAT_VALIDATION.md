# Time-format validation — 11 October 2026

## Automated results

- Existing attendance, overnight/DST intervals, break corrections, overtime, payroll, salary-breakdown, salary revisions/previews and role-permission regressions plus initial time-format checks: **217 tests passed, 2,422 assertions**.
- Final focused acceptance after adding stale-open-form and malformed/retry-input cases: **33 tests passed, 146 assertions**. These overlap 31 tests in the regression run; combined coverage is **219 distinct PHP test cases**.
- Browser conversion/live-clock/manual-review formatter: **18 JavaScript tests passed**.
- PHP formatting and syntax checks, and Blade compilation completed successfully.

All feature tests used isolated SQLite landlord/tenant databases. No live attendance was created/updated/deleted and no live payroll was generated, recalculated, approved or paid for these checks.

## Checked behavior

AM/PM and 24-hour forms render consistently. Midnight/noon, PM conversion, blank values and invalid hours/minutes/periods are covered. Visible inputs take precedence over stale hidden values. Both formats save the same canonical clock values even if the company preference changes while a form is open. Invalid visible input survives validation retry; malformed arrays are rejected without crashing the reopened form.

Overnight 09:00–01:00 next day retains 900 working minutes and 420 eligible OT minutes after a 60-minute break. An 08:00 PM–04:00 AM schedule retains 420 standard minutes, 210 automatic half-day minutes and a 420-minute OT threshold. A format change preserves policy review, OT confirmation and the payroll input fingerprint. The verified published example retains INR 1,050 OT pay and INR 22,050 net salary; historical explanations and print amounts remain unchanged.

Permission checks reject employee attempts to change the company preference. Company connection switches do not leak another tenant's preference. Existing employee-ownership, payroll publication, closed-period, break-correction and tenant-session regressions passed.

## Browser inspection

Actual Aipsoft Chrome pages were inspected on desktop and in Chrome's 375 × 667 mobile emulation. The manual attendance form retains paired dates/times and shows distinct AM/PM selectors without overflowing. Selecting 08:00 PM with a same-day 06:00 PM end produces the existing interval error. Saved attendance reopens as 10:30 AM–12:00 PM, preserving its 80 working minutes and 10-minute break; manual review correctly displays a 09:00 AM schedule start.

Company settings saves the format independently of payroll settings. Switching to 24-hour displays the saved evening schedule as 13:00–20:30 and prefills its edit fields with those values. AM/PM was restored afterward. The two display changes add their normal audit events; no attendance or schedule form was saved during browser inspection. Mobile emulation is a layout check, not a physical-device test.

## Local migration/data verification

The new field is installed in Aipsoft, v1india, tcs and test-a; all four finish with `time_format = 12`. Migration before/after hashes matched every pre-existing column in company settings, attendance, schedules, payrolls, salary slips and salary revisions. A final comparison after browser inspection again confirmed attendance, schedules and all checked salary/payroll records were unchanged. Only the explicitly saved display preference, its update timestamp and its audit events changed during the browser format toggle.

Legacy workspaces with unrelated pending schema upgrades were not upgraded by this feature. Internal HH:mm/HH:mm:ss and UTC serialization remain intentional; these are calculation/storage values, rather than the user-facing clock format.
