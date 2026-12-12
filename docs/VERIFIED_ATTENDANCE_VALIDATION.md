# Verified attendance validation — 17 October 2026

## Follow-up verification before deployment

- Fresh run: **79/79 PHP cases passed, 1,271 assertions**, covering `VerifiedAttendanceTest` (23), `TenantAttendanceTest` (42) and `OvernightAttendanceTest` (14). All use guarded isolated SQLite tenant databases. JUnit evidence: `verified-attendance-predeployment.xml` in the Codex workspace outputs directory.
- **5/5 JavaScript location-capture checks passed** using `node tests/Frontend/verified-attendance.test.cjs`. JavaScript syntax, PHP syntax and Pint checks passed for the changed service/test files.
- Added explicit independent distance/accuracy cases for radius 150 m and accuracy limit 20 m: distances 0, 100, 120, 140 and 150 m accepted with acceptable accuracy; 150.01, 170 and 200 m rejected; accuracy 20.01 and 200 m rejected even inside the boundary. The rules use the reported point and reported accuracy separately, without adding uncertainty to the radius.
- Added HTTP checks that failed outside-area/inaccurate/permission-denied clock-outs preserve the open attendance unchanged; fresh duplicate clock-in/out requests cannot add punch events; valid retry can close the session. Added successful/failed simulated location tests through the admin endpoint, proving no attendance or punch records are created and failed tests do not mark an office tested.
- Reproduced an invalid-input defect: an accuracy value of `1e309` was rejected by verification but caused JSON encoding to fail when logging rejected evidence. Fixed evidence validation to exclude non-finite values, and reject non-finite capture timestamps explicitly. The regression now passes and the rejected attempt is recorded safely.
- No live branch policy, protection switch, attendance or payroll was changed by this follow-up. These results validate application logic and integration with simulated location inputs; the physical office/phone/network and production HTTPS/proxy checks below still require the deployed environment. The earlier results below are retained as historical validation evidence, not presented as a newly repeated full-suite run.

## Results

- **254 distinct PHP test cases, 2,659 assertions, zero remaining failures**, combining the scoped feature regression, affected-case rerun and Unit suite. Tests use guarded isolated SQLite landlord/tenant databases; no real employee attendance is used by the automated suites.
- Initial feature run: 174/184 passed. Corrected historical employee fixture join dates, expected sidebar link count, a missing paid-payroll fixture total and stale test-process class/view expectations. The final affected-case run passed **25/25**, including **19 verified-attendance cases** and all six affected existing attendance cases. The original run's other successful outcomes remain covered; the newly added stale-review scenario increases distinct feature cases to 185.
- Unit suite: **69/69 passed**. Includes attendance intervals, time formats, overtime rates, salary-change history and payroll attendance summaries.
- JavaScript: **27/27 passed**: 5 location-capture cases, 18 company-time cases and 4 OT review cases. Syntax checks passed. The new PHP files pass Pint; tracked changed-file whitespace checks pass.

## Behaviour exercised

Office location success/boundaries, denied/missing/inaccurate/stale coordinates, office-network rejection and spoofed forwarding headers, explicit trusted proxies, IPv4/IPv6 CIDRs/ranges, both-required checks against the same office, expiring/single-use/user/action/policy-bound challenges, unrestricted compatibility and protected direct POST rejection.

Dated remote permission, overnight checkout using its saved policy, expired arrangements returning to office rules, field-location capture, missing office configuration, settings permissions and a successful office-network administrator test without attendance/punch writes.

Correction creation/amendment/cancellation, duplicate pending prevention, HR approval/rejection, required rejection notes, employee ownership/privacy, identity and employee-based self-approval protection (including unlinking an account), stale attendance and stale HR review forms, approved-leave conflicts, future requested times, custom daily breaks, changed OT confirmation invalidation, pending correction payroll blocks, draft fingerprint invalidation, archived paid-payroll locks and cross-tenant session rejection. Existing attendance, overnight, payroll, salary-breakdown and permission regressions were included.

## Browser and database checks

- Inspected live Aipsoft settings and correction pages on desktop and a 390×844 mobile viewport. No document horizontal overflow; AM/PM inputs follow company preference.
- A browser API mock supplied fictional coordinates to the administrator Test verification action. The server rejected an unconfigured office as expected; the visible result confirmed the JavaScript/CSRF/server path worked. The mock was removed by reload, and browser location permission remained at its original prompt state. No real GPS coordinates were collected or real employee punches submitted.
- The shared punch script is loaded and the CSRF meta token is present. The saved live policy remains disabled: **Unrestricted—setup required**.
- Applied additive migrations through the existing tenant migration service to **15 provisioned local MySQL workspaces**, all successful. No policy was automatically enabled and no payroll regeneration was invoked.

## Operational limits

A physical office pilot is still required: verify inside/outside locations, indoor accuracy, phone permission behaviour, office/mobile internet and the deployed trusted-proxy path before enabling protection. Automated SQLite tests cover logical duplicate/replay/conflict prevention; they do not constitute a MySQL concurrency/load benchmark. Browser geolocation remains client-provided evidence, not tamper-proof identity verification. No biometric/kiosk/background tracking was added.

## Evidence

JUnit artifacts in the Codex workspace outputs directory:

- `verified-attendance-junit.xml` — original broad regression.
- `verified-attendance-recheck.xml` — final 25-case rerun.
- `verified-attendance-unit.xml` — final 69-case Unit suite.
- `verified-attendance-settings.png` — completed desktop screen.

See [Setup and operating rules](VERIFIED_ATTENDANCE.md).
