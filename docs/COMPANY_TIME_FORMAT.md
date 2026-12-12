# Company time format

Company settings → Display preferences → Time format selects **12-hour (AM/PM)** or **24-hour**. New and upgraded companies default to AM/PM. The preference is stored in that tenant's `company_settings.time_format`; null or a legacy missing field uses the same AM/PM display default. A company's administrator needs `manage_settings` to change it. Employees inherit their company's preference.

## Scope

Manual attendance add/edit and Work Schedules use a shared clock-entry component. AM/PM has a time text field and explicit AM/PM selector; 24-hour mode has an HH:mm field. Native browser time pickers are avoided because their displayed format depends on device settings. Clock-in date/time and clock-out date/time remain paired. Changing the format requires refreshing an already-open page.

The preference applies to daily attendance, ESS personal summaries, monthly sheet details, schedule cards, manual review messages, live clocks, OT review timestamps, salary history timestamps, payroll review, saved salary explanations, printed-slip timestamps and company audit/settings timestamps. Live clocks use the company's time zone. Duration values such as `8h 30m` and the maximum 24-hour session length are durations, and remain unchanged. Super-admin lifecycle timestamps already use AM/PM independently of a tenant preference.

## Validation and compatibility

`App\Support\CompanyTime` supplies the common server formatter and normalizer; `public/js/company-time.js` supplies matching browser conversion. AM/PM inputs normalize to the existing canonical HH:mm fields. Noon is 12:00 PM, midnight is 12:00 AM. Invalid time, invalid mode and missing/invalid AM/PM are rejected on the server as well as in the browser; a stale hidden value cannot override the visible input. Raw invalid text is retained on validation retries. An open form continues to use its posted format if another administrator changes the company preference meanwhile. Existing canonical API submissions remain supported.

## Calculation safety

PUT `/settings/company/display`, named `tenant.settings.display.update`, updates only the display preference inside a tenant transaction and records old/new values under `settings.time_format_updated`. Identical saves do not add another audit event. This form is separate from payroll-policy review: changing display does not clear policy review, invalidate OT confirmation, change a draft fingerprint or require payroll regeneration.

Storage remains canonical, with existing clock dates, time zones and UTC instants unchanged. Attendance intervals, unpaid breaks, overtime minutes/rates, closed-period locks, employment eligibility and payroll calculations retain their existing rules. Historical explanations continue reading saved calculation snapshots; only the visible clock formatting changes. Opening a page does not rewrite a payslip or attendance record.

## Migration and validation

Nullable additive tenant migration `2026_10_11_160000_add_company_time_format` adds a two-character field with default `12`. It uses the existing tenant migration/provisioning process. It was applied to Aipsoft, v1india, tcs and test-a on 11 October 2026. Before/after row hashes confirmed all existing columns in company settings, attendance, schedules, payrolls, salary slips and salary revisions were unchanged. Legacy tenants with unrelated pending upgrades were not migrated.

Automated checks are in `CompanyTimeFormatTest`, `CompanyTimeTest` and `tests/Frontend/company-time.test.cjs`. Coverage includes both formats, midnight/noon, overnight attendance and OT, stale hidden values, invalid inputs, schedule thresholds, company isolation, permission checks, unchanged policy review, unchanged OT confirmation/draft fingerprints and unchanged published salary totals. See [validation results](COMPANY_TIME_FORMAT_VALIDATION.md) for final results.
