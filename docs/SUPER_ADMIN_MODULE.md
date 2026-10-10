# Super Admin Platform

The landlord panel manages platform administrators, tenants, subscription plans, subscription validity, and tenant lifecycle state. All landlord models use the dedicated `landlord` connection and protected routes require an active user with the `super_admin` role.

## Tenant lifecycle

1. A new tenant is stored as `pending` with a selected subscription plan.
2. Trial dates do not start while approval is pending.
3. Approval provisions the isolated tenant database, runs migrations and seeders, and creates the first Company Admin.
4. Only after provisioning succeeds does the central tenant become `active`; its trial duration is read from the selected `plan_prices.trial_days` row and starts at that point.
5. If provisioning fails, the tenant remains `pending` and can be retried safely. The database connection is always restored to `landlord`.
6. An active tenant can be suspended only after the Super Admin provides a reason. The reason and administrator are preserved in the company lifecycle log. A suspended tenant can be reactivated only when its subscription is valid.

The `terminated` state is reserved internally as a terminal state. V1 does not show it in the Companies filter, and the generic status endpoint cannot place a tenant into or recover one from termination. A future archival workflow must define retention, authorization, and audit requirements before exposing termination in the interface.

## Subscription validity

- `trialing`: valid only before `trial_ends_at` and after `starts_at`.
- `active`: valid after `starts_at` and until `expires_at`; a null expiry represents an explicitly open-ended subscription.
- `past_due`: valid only until its non-null `expires_at`, which acts as the payment grace deadline.
- `expired` and `cancelled`: invalid.

The tenant detail screen lets the Super Admin change the plan and billing market, status, start date, trial end, and expiry. Renew an expired subscription before reactivating a suspended workspace.

Changing a subscription to `cancelled` requires a cancellation reason. The reason, status transition, and responsible Super Admin are preserved in the company lifecycle log. A specific lifecycle event replaces the generic `subscription_updated` entry when a plan change, trial adjustment, activation, renewal, or cancellation already explains the update.

Each company detail screen also shows a newest-first lifecycle timeline. It records company creation, workspace activation, trial start and end, profile changes, suspension/reactivation, plan changes, subscription-period start/end, renewal, cancellation, and subscription edits. Administrator actions identify the Super Admin; date-triggered entries identify `System`. Date-triggered events use unique keys, so the hourly `subscriptions:record-lifecycle-events` schedule and the company-page safety check can run repeatedly without duplicating entries. This timeline is central platform history and is separate from each tenant's HR audit log.

The lifecycle log does not claim that money was collected. Subscription payment events are deferred until a payment transaction ledger and payment workflow exist.

The Trials & subscriptions page provides All companies, Active trials, Ending within 14 days, and Needs attention views. The Ending within 14 days view sorts by Access ends with earliest first by default and also supports latest first or company name A–Z. The selected filter and sort are retained across pagination.

## Plan rules

- Prices cannot be negative.
- Currency must be a three-letter uppercase ISO-style code.
- Employee capacity must be at least 1, or exactly `-1` for unlimited.
- Inactive plans cannot be assigned to a different subscription, but an existing tenant may remain on its inactive legacy plan.
- Each Country + Plan combination may have exactly one price row, enforced by `UNIQUE(plan_id, country_id)`.
- There is no global or fallback price. Missing country pricing makes that plan unavailable for registration and renewal in that country.
- The tenant operating currency and the subscription billing currency are separate concepts. Billing uses the selected market price currency.
- Registration and subscription changes copy the selected catalog price into `subscriptions`. Later catalog edits never rewrite existing commercial agreements.
- Country prices are soft-deleted. Historical subscriptions retain their snapshot and can still resolve the archived catalog relationship.

Countries are maintained in the landlord `countries` table. Add an active country there before offering it in registration; the Super Admin pricing screen can then set a price for that country on each commercial plan.

Employee capacity is enforced inside tenant employee creation, CSV import, and reactivation flows. Active and on-leave employees consume capacity; resigned, terminated, and archived employees do not. Plan feature flags remain configuration data until their commercial packaging is approved.

## Security and operations

- The public root redirects to the landlord login and does not expose database errors or versions.
- Landlord login is rate-limited and accepts only active `super_admin` accounts.
- Pending, suspended, and terminated tenants are blocked before the application attempts a tenant-database connection.
- Set `TENANT_BASE_DOMAIN` for the deployment's wildcard tenant domain. Custom per-tenant domains require proxy/DNS routing and are not enabled merely by filling the `domain` field.
- Provisioning is intentionally retryable and checks migration and seeder exit codes.

## Automated coverage

`tests/Feature/LandlordPanelTest.php` covers authentication boundaries, page rendering, pending registration, successful and failed provisioning, trial dates, plan validation, subscription validity, renewal, suspension, reactivation, company lifecycle logging and idempotent date-triggered events, the single plan catalogue, and subscription price-snapshot immutability.

## Super Admin V1 — 19 September 2026

The main navigation is now Overview, Companies, and Trials & subscriptions. The overview shows company counts, valid access, active trials, subscription attention, pending setup and suspended companies. Subscription filters cover active trials, valid access ending within 14 days, and active companies with invalid or past-due subscriptions. These are central-database checks, not tenant database health checks.

Plans & country pricing is available from the Super Admin navigation. Select a country to see every plan and add or edit only that country's currency, monthly price, and yearly price. Plan metadata, employee capacity, features, and availability are read-only in V1 because changing them can affect active subscribers across every country.

When a tenant subscription is invalid or expired, the tenant window displays only active prices for the tenant's country. It marks the tenant's current plan and provides a contact-support action. The catalogue is informational and does not collect payment.

Company creation selects a country and then shows only active plans priced for that country. The form displays country currency/timezone, plan capacity, monthly/yearly pricing, and the configured trial duration. Submission uses `country_id` and the exact `plan_price_id`; the server derives the tenant fields and base plan and rejects mismatched combinations. Optional immediate activation starts the trial defined by that Country + Plan row; otherwise the company remains pending.

Before submission, a Bootstrap confirmation modal shows the company name, workspace URL, country, timezone, operating currency, initial plan, total trial period, and activation mode. It explicitly identifies workspace, country, timezone, and currency as protected details so the Super Admin can return to the form and correct them before creation.

`plan_prices.trial_days` is the source of truth for the standard initial trial duration. A company may also store an optional client-specific extension in `subscriptions.additional_trial_days`; activation adds that extension to the selected Country + Plan duration. Application code does not provide a fallback duration, and activation is blocked if the selected offering has no valid standard trial period.

Every newly created company requires a primary contact name, designation, administrator email, and contact number. These details are stored in the central company record, shown in company listing/detail screens, and are searchable. The contact name and email are used for the first Company Admin identity when the workspace is provisioned.

Every newly created company also records a customer acquisition source: digital marketing, referral, sales executive, organic/direct enquiry, business partner, or other. Referral, sales executive, partner, and other sources require identifying details; digital campaigns may optionally record their campaign or channel. Existing companies remain valid with a null source until their profile is edited.

The controlled company edit screen permits only company name, primary-contact details, and logo replacement or removal. Workspace slug, database name, country, timezone, currency, lifecycle status, and subscription fields are never accepted by this endpoint. For a provisioned workspace, changing the company contact email synchronizes the primary Company Admin login and its linked employee profile to the same value. Conflicting tenant user or employee emails are rejected, and a failed central update compensates the tenant-side change.

For active and suspended workspaces, the company edit screen provides a separate primary Company Admin password reset form. It requires a confirmed strong password, updates only the provisioned primary Company Admin inside that tenant database, always restores the landlord connection, and writes a lifecycle event containing the target account identity and acting Super Admin. Plaintext passwords are never stored in the central database or lifecycle log.

An optional company logo accepts PNG, JPG, or WebP images up to 2 MB and 2000 × 2000 pixels. It is stored on the public filesystem and appears in Super Admin company details, the tenant login page, and the tenant sidebar. A failed company transaction removes its newly uploaded logo.

Selecting `plan_price_id` in subscription management copies the exact Country + Plan price into the subscription snapshot. Status and date-only updates retain the existing plan and agreed price. Updating a subscription does not charge or collect money and does not automatically reactivate a suspended company.

Advanced pricing pages and their protected routes remain available for maintenance, but are removed from the main navigation. Existing country and historical billing data remain unchanged. This change adds no migrations and resets no records.

Verification: 14 focused Super Admin tests passed with 99 assertions. Tests cover existing provisioning and access enforcement plus subscription filters and trial extensions preserving billing snapshots. Browser checks covered login, overview, company detail, subscription dialog/list, and the India company creation form. Company detail was inspected at 390px width and subscription listing at 1366px. No existing company subscription/status was changed during browser verification.

URLs (local server on port 8018):
- Overview: http://127.0.0.1:8018/landlord/dashboard
- Companies: http://127.0.0.1:8018/landlord/tenants
- Add company: http://127.0.0.1:8018/landlord/tenants/create
- Trials & subscriptions: http://127.0.0.1:8018/landlord/subscriptions

