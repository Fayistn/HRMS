# Overtime pay and attendance deductions

## Setup and use

1. In Employees → Salary & Benefits, save a dated revision with **OT pay enabled** and a positive **OT rate per hour** in the payroll currency. Existing revisions remain disabled; no rates are inferred from basic salary.
2. Set an active work schedule and its overtime threshold. Attendance subtracts the saved daily unpaid break first. On working days, only minutes above the OT threshold qualify; on company holidays or scheduled days off, all working minutes qualify. A date that is both a holiday and a day off is counted once.
3. Open **Overtime confirmation** in daily/monthly attendance or the draft payroll review. Select entries and confirm the payable minutes. HR can reduce the number to zero with a reason. Estimates show eligible time; only confirmed time is paid. Bulk submissions support up to 200 entries and are atomic.
4. Recalculate the draft, review the salary calculation and publish after completeness checks pass. Unconfirmed or stale OT, missing punches, conflicting leave and missing required schedule details prevent payroll approval for OT-enabled employees.

Employees can read their own OT information but cannot confirm it. Team attendance access does not expose colleagues' OT pay rates. Attendance managers and payroll processors can confirm. Published employee payslips retain their existing ownership and approved/paid restrictions.

## Money rules

OT pay is `sum(hourly_rate_in_minor_units × confirmed_minutes) / 60`, rounded half-up **once per employee after aggregation**. Rates are resolved by attendance date, not the current date. Salary changes, joining and leaving do not prorate OT a second time. OT is a separate earning and is excluded from the recurring gross/basic basis used for unpaid-day deductions. One-time adjustments remain separately itemised.

Example: 90 confirmed minutes at INR 150/hour = INR 225.00 extra earnings. Reducing confirmation to 60 minutes pays INR 150.00; confirmed zero pays nothing and records the HR reason. No unconfirmed minutes are silently paid.

Absent and Half Day attendance deduct salary only on **working days**. Approved unpaid leave retains its existing saved leave treatment. Missing working-day attendance still requires review and does not invent an absence deduction. Late arrival does not independently deduct pay.

The absence explanation uses two steps: monthly basis ÷ saved divisor = daily rate, followed by daily rate × unpaid days = deduction. The divisor is labelled calendar days in that month or fixed 30. Where the daily rate is rounded for display, the second line explicitly uses the **unrounded** daily rate. Contributions at different salary rates are combined before final rounding.

## Integrity and compatibility

`salary_revisions.overtime_policy` is the sole effective-dated rate source and is separate from recurring components. Nullable attendance fields save the OT context, confirmed minutes and review metadata. The shared CompanyCalendar resolver applies active assignments/default schedules consistently and supports batch preloading.

`PUT /attendance/{attendance}/overtime` (`tenant.attendance.overtime.update`) accepts whole-number `minutes`, optional `reason` (required when reduced), and `context_token`. `POST /attendance/overtime/confirm` (`tenant.attendance.overtime.bulk`) accepts selected `entries` with attendance IDs and the same values. A stale form is rejected; unauthorized employees, invalid minute bounds and closed periods are rejected. Tenant transactions and payroll locks serialize all review writes. Reviews are audited with before/after details.

Relevant clock/break/status/calendar/schedule/rate/employment changes invalidate OT confirmations. Attendance writes clear confirmations; changes elsewhere are detected by comparing the current context. Payroll approval also checks its complete input fingerprint. Viewing pages does not update records. Approved/paid and archived approved/paid periods remain locked.

Payslips save per-date OT rates, eligible/payable minutes and reviewer context. Breakdown, ESS and print read the saved results only, without recalculating historical attendance or rates. Old payslips show available earnings and **OT calculation details unavailable**. Migration `2026_10_10_000001_add_overtime_pay` adds nullable columns only; it does not backfill rates, recalculate payroll or overwrite published results.

Existing payroll country/currency restrictions remain in place. Rates are configured by HR; no statutory rate defaults, weekly limits, extended/double OT tiers, overnight punch support or payment transfers are added.

## Upgrade and verification

Run the isolated SQLite suite before upgrading existing tenants. Apply the additive migration through `php artisan v1:upgrade <tenant-slug>` for each provisioned tenant. Review open drafts and explicitly configure OT rates for employees who should receive OT pay. Existing drafts require regeneration because the calculation policy version and working-day deduction rule have changed; published payroll remains authoritative.

Automated acceptance coverage is in OvertimePayrollTest, SalaryBreakdownTest, V1PayrollTest, TenantPayrollTest and TenantAttendanceTest. It exercises rate dates, minute fractions, rounding, confirmation reductions and staleness, holiday/day-off work, employment dates, settings/divisors, adjustments, locks, legacy history and permission isolation.

Implemented and verified on 11 October 2026. See [OVERTIME_VALIDATION.md](OVERTIME_VALIDATION.md) for actual test results, database rollout, interface checks and practical limits.
