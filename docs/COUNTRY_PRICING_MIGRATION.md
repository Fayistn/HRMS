# Country + Plan Pricing Migration

V1 stores plan definitions and country prices separately:

- `plans` owns the plan name, description, features, employee capacity, and active status.
- `plan_prices` owns one explicit currency, monthly price, yearly price, and trial duration for each `country_id` + `plan_id` combination.
- `UNIQUE(plan_id, country_id)` prevents duplicate prices for the same offering.
- There is no global or fallback price.

The migration maps existing country-code price rows to `countries.id`, removes legacy global rows, clears their historical foreign keys while retaining subscription price snapshots, removes price columns from `plans`, and removes `market_code`, `market_name`, and `is_default` from `plan_prices`.

After deployment, open **Plans & country pricing** and manually configure every plan that will be sold in each active country. Company registration is blocked when the selected country and plan do not have an active price.

Subscriptions keep both `plan_id` and `plan_price_id`. They also copy `billing_currency`, `price_monthly`, and `price_yearly` so later catalogue changes do not silently rewrite an existing customer agreement.
