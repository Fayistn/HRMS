# Verified ESS attendance

## Setup and rollout

Attendance → Attendance settings requires `manage_settings`. Existing workspaces remain **Unrestricted—setup required**: no historical records are backfilled or claimed to be verified.

1. Save the policy with protection off: Office location, Office network, or Location and network. The latter requires both checks to match the **same** office.
2. Configure each branch's coordinates/radius and/or trusted public IP addresses. Addresses, CIDR blocks and inclusive start-end ranges support IPv4 and IPv6. Use stable office public IPs; private Wi-Fi addresses and IP-to-city lookup are not proof of presence.
3. At the actual office, click **Test verification**. This checks the saved configuration and records an admin test without creating attendance/punches. Unsaved form changes are not tested. The proposed radius is 150 m and maximum location uncertainty 50 m; tune at the site. Distance must be within the radius and reported uncertainty within the configured maximum; uncertainty never enlarges the radius.
4. Enable protection. Changes to office configuration or the relevant policy invalidate its test. Untested/missing branch configuration blocks punches for affected staff. Test all branches before enabling for a company.
5. Pilot on actual phones and office internet. Existing open sessions retain their original policy through checkout. Enabling protection does not retroactively change an unrestricted open session.

The web application needs HTTPS and browser permission for location. Capture uses high accuracy, maximumAge 0 and a 15-second timeout. No continuous tracking, background checkout, native app, biometric integration, kiosk or face recognition is introduced.

### Distance and reported accuracy

The browser supplies separate latitude, longitude and accuracy values. The server uses latitude/longitude to calculate the distance from saved branch coordinates, then compares that distance with the branch radius. Separately, it compares the browser's reported accuracy with the company maximum uncertainty. Both limits are inclusive. With radius 150 m and maximum uncertainty 20 m, a reported distance of 140 m with accuracy 20 m passes; 170 m with accuracy 20 m fails distance; 100 m with accuracy 21 m fails accuracy. Accuracy never extends or shrinks the office radius. A passed reading is still an estimate, not a guarantee that the actual device position is within the boundary.

Invalid/non-finite coordinate, accuracy and capture-time inputs are rejected. Rejected-attempt evidence excludes non-finite values so malformed input cannot break JSON logging or create attendance. Test verification exercises the same server evaluator with saved office settings, including while protection is off; successful tests update only office-test metadata and audit records.

## Employee arrangements and punches

Employees use their assigned active branch; an administrator can grant additional branch IDs through a dated Office arrangement. Dated arrangements cannot overlap. Remote permits offsite work without collecting home coordinates; Field requires a location at each punch without a boundary. Employees cannot grant exemptions. Removing/expiry of an arrangement returns future sessions to office rules; saved open-session policy still applies to checkout. Older open sessions without verification snapshots use the current policy; no historical policy is invented.

All header, dashboard and Attendance records forms use `public/js/verified-attendance.js`. Both existing punch routes call `AttendanceVerificationService` from the shared attendance service. A restricted direct POST with no proof fails. Server identity, IP and accepted time are authoritative. A random 60-second single-use challenge is employee/user/action/policy-bound in the tenant database. Policy changes require retry. Coordinate timestamps are freshness signals, not cryptographic location proof. Browser coordinates can be falsified and network egress may be shared or reached by VPN: this is practical verification, not guaranteed identity or fraud prevention.

Punch/challenge routes are throttled. Challenge protocol rows whose expiry is more than five minutes old are pruned when issuing challenges. Failed verification is saved separately in `attendance_verification_attempts`; it does not create/close attendance or invent an absence deduction. Retry or Request correction is offered. Double clicks are disabled client-side; payroll/employee row locks serialize accepted writes. Existing overlap, overnight, 16-hour, closed-period and OT rules remain in force.

## HR corrections

Correction reviews display working and unpaid-break durations in compact hours/minutes (for example, 7h30m and 1h). Blank clock-out inputs default to PM in the 12-hour display; saved times, including overnight AM clock-outs, retain their actual period. This presentation does not change recorded minutes or attendance calculations.

Attendance → Attendance Corrections uses own-attendance permissions for employee requests and `manage_attendance` for HR reviews. One pending request per employee/starting date is enforced under a transaction and employee row lock. Employees can amend/cancel their pending request; clock-in-only requests can later include clock-out. Missing clock-out can also be requested against a saved clock-in. Requested times are separate from server submission/review timestamps. Requests cannot include future punches or dates outside employment. Next-day checkout stays against the starting date.

Review shows the existing record, request, verification failure and shared calculation preview/warnings. Attendance must still match the submission snapshot. The review form includes a request/calculation fingerprint; an employee amendment or calculation-context change requires HR to reload and review before approving/rejecting. HR cannot approve their own request, checked by both employee ownership and original requesting user ID; relinking an account does not bypass this check. Rejection requires notes. Approval is explicit acceptance of the displayed exceptions and uses existing manual attendance services. Archived employees, approved leave, overlap, finalization and payroll-lock errors cannot be bypassed. Corrected punch events use existing `manual` source with verification result `approved_correction`, never office_verified. Their approved punch time and server approval time are distinct. Failed/rejected/cancelled requests do not modify attendance.

Pending requests block payroll approval for the employee's starting month. Submission/amendment/approval/rejection/cancellation marks affected existing draft fingerprints stale. Approved corrections refresh daily calculations and invalidate changed OT reviews through the existing shared engine. Drafts must be regenerated and changed OT reconfirmed. Approved/paid payroll, including archived parent payroll, remains locked. Break Time Corrections remains independent.

## Evidence and security

GET attendance/{attendance}/verification is read-only and available only to the owning employee with own-attendance permission or HR with manage_attendance. Records show source, server recorded time, result, applicable office/distance, captured coordinates/uncertainty and IP. Legacy missing proof is explicitly unavailable. Normal audit messages do not duplicate precise coordinates; settings and decisions are audited. Tenant databases isolate proof, arrangements, challenges and requests.

Set `ATTENDANCE_TRUSTED_PROXIES` to comma-separated **controlled ingress proxy** addresses/CIDRs in deployment. Default is no trusted proxies. The custom proxy middleware never infers trust from request host or arbitrary forwarded headers; only configured proxies can supply forwarded client IP/protocol/port. Do not configure wildcard/universal proxy trust. Office test must use the deployed ingress path; test localhost/loopback values are not production office settings.

Precise evidence is retained with operational attendance records; this release does not silently purge historical evidence. Restrict database access and apply the organisation's documented retention requirements before production rollout.

## Tenant migration and validation

`2026_10_17_000001_add_verified_attendance` is additive: nullable policy JSON on company_settings, office JSON on branches, proof JSON on attendance_punches, plus arrangements, challenges, failed attempts and correction tables. Operational arrangements/corrections use soft deletes. Protocol challenge records are explicitly ephemeral. Existing enum punch sources/types are reused.

Run isolated tests before `php artisan v1:upgrade <slug>` via the existing tenant migration service. No company policy is automatically enabled, no payroll is recalculated and no user is auto-exempted by migration. Confirm production HTTPS, trusted ingress addresses, office boundaries/public IPs and an alternate authorised reviewer for HR's own requests. A physical site pilot remains required to validate real GPS/network accuracy.
