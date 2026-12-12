# Plan availability — 18 October 2026

## What does disabling a plan mean?

Super Admin opens **Plans & pricing** and uses the compact toggle at the top-right of each card. On means available; off means disabled for new subscriptions. Switching off opens the Bootstrap confirmation; availability changes only after submitting **Disable for new subscriptions**. Cancelling leaves the toggle on. The disabled card becomes muted and shows **Disabled for new subscriptions**. Switching on makes it selectable again, subject to normal country pricing and payment readiness. The toggle has a keyboard-accessible switch role, current state and plan-specific accessible name. Pricing remains the only full-width card action.

Availability applies to the plan across every country. Country price editing remains available while disabled and does not automatically enable the plan. No schema migration is required: this uses the existing `plans.is_active` field.

## Existing companies are protected

Disabling only updates that plan's availability and appends a central audit event. It does not suspend companies, modify subscriptions, reprice agreements, reduce licences, change saved feature entitlements, delete invoices or migrate companies to another plan.

Companies already assigned the plan may continue normal access, renew monthly/yearly, migrate an existing trial/legacy agreement through the normal payment workflow, purchase additional licences and schedule reductions. Their saved rates and existing date/grace/approval rules remain authoritative. An expired company can still see its own disabled plan as a renewal option. Expiry and company suspension are independent rules; disabling does not extend access or remove suspension.

Already-paid future plan changes still activate on their saved dates. Repeated approval of a settled payment remains repeat-safe. Published payroll and other operational records are untouched.

## What is blocked?

New company registrations and switches into a disabled plan are rejected on the server, including direct IDs and stale forms. Other companies do not see the disabled plan in billing choices. A current subscriber sees its own plan with an existing-subscriber label; it is omitted from the separate new-plan selector when disabled.

An unpaid request for a different plan that is subsequently disabled cannot accept a payment submission or approval. Its saved amount/history remains readable. The reviewer can reject it with notes; reconcile any money already received before issuing a corrected request. Unpaid scheduled switches must choose an available target. Paid future agreements remain protected.

Previously registered pending companies retain their assigned agreement and can finish provisioning. A new registration racing with a disable action is checked again under the shared plan lock before it is saved.

## Server implementation

- `PUT /landlord/plans/{plan}/availability`, named `landlord.plans.availability.update`, uses the existing active Super Admin middleware, CSRF protection and validated boolean `is_active`. The optional country ID preserves the pricing page selection.
- `PlanAvailabilityService` centralises current-subscriber exceptions, transactional availability updates and locked purchase/assignment checks. Explicit target state makes repeated requests idempotent; an unchanged state does not create another audit event.
- `plan_availability_changed` events include the actor, plan identity and old/new availability. Financial/agreement rows are not written by this action.
- New registrations, billing requests, submission/review, scheduled switches and legacy assignment changes validate fresh availability. Purchase/assignment transactions lock the plan row to serialize against changes.
- `PlanPrice::selectableFor` shares catalogue filtering for normal billing, landlord subscription maintenance and expired-workspace display.
- Country readiness can be configured for a priced plan that is still used by existing companies even if all plans are closed to new customers. Tax, receiving-detail, price-review and pilot requirements still apply.
- Access middleware uses the saved subscription agreement, not catalogue availability. No historical feature snapshot is rewritten.

## Verification

Isolated tests cover enable/disable, idempotence, actor auditing, authentication/authorization, malformed input, missing IDs, unchanged agreements/prices, editable prices, new registration, legacy changes, monthly/yearly billing, INR/BHD precision, additional licences, reductions, grace/late renewal, direct/stale target IDs, pending payments and paid future changes. Browser verification checks desktop/mobile cards and the confirmation modal without changing live plan availability. Final results are recorded in the implementation delivery.

The control changes catalogue availability only. It does not configure real subscription prices, enable country payments or start automatic collection. See [actual validation results](PLAN_AVAILABILITY_VALIDATION.md).
