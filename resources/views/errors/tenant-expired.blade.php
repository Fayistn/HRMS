<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Choose a plan - {{ $tenant->company_name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --brand: #4f46e5;
            --ink: #172033;
            --muted: #667085;
            --page: #f7f8fc;
            --line: #e7e9f2;
        }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: var(--page);
            color: var(--ink);
            min-height: 100vh;
        }
        .brand-mark {
            width: 42px;
            height: 42px;
            background: var(--brand);
        }
        .plan-card {
            border: 1px solid var(--line);
            border-radius: 1.25rem;
            transition: transform .2s ease, box-shadow .2s ease;
        }
        .plan-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 1rem 2.5rem rgba(31, 41, 55, .08) !important;
        }
        .plan-card.current {
            border: 2px solid var(--brand);
        }
        .price {
            letter-spacing: -.04em;
        }
        .btn-brand {
            background: var(--brand);
            border-color: var(--brand);
            color: #fff;
        }
        .btn-brand:hover {
            background: #4338ca;
            border-color: #4338ca;
            color: #fff;
        }
        .text-muted-custom {
            color: var(--muted);
        }
    </style>
</head>
<body>
    <header class="bg-white border-bottom">
        <div class="container py-3 d-flex align-items-center gap-3">
            <div class="brand-mark rounded-3 text-white d-flex align-items-center justify-content-center">
                <i class="bi bi-people-fill fs-5"></i>
            </div>
            <div>
                <div class="fw-bold">HRMS</div>
                <div class="small text-muted-custom">{{ $tenant->company_name }}</div>
            </div>
        </div>
    </header>

    <main class="container py-5">
        <section class="text-center mx-auto mb-5" style="max-width: 720px;">
            <span class="badge rounded-pill text-bg-warning mb-3 px-3 py-2">Subscription expired</span>
            <h1 class="display-6 fw-bold mb-3">Choose a plan to continue</h1>
            <p class="text-muted-custom mb-0">
                Your company data remains safely stored. Review the available plans below and contact support to reactivate your workspace.
            </p>
        </section>

        @if($planPrices->isEmpty())
            <div class="alert alert-light border text-center rounded-4 mx-auto" style="max-width: 720px;">
                No subscription plans are available right now. Please contact support for assistance.
            </div>
        @else
            <div class="row g-4 justify-content-center">
                @foreach($planPrices as $planPrice)
                    @php($plan = $planPrice->plan)
                    @php($isCurrentPlan = $tenant->subscription?->plan_price_id === $planPrice->id || $tenant->subscription?->plan_id === $plan->id)
                    <div class="col-12 col-md-6 col-lg-4">
                        <article class="card plan-card {{ $isCurrentPlan ? 'current' : '' }} shadow-sm h-100 bg-white">
                            <div class="card-body p-4 p-xl-5 d-flex flex-column">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                                    <h2 class="h4 fw-bold mb-0">{{ $plan->name }}</h2>
                                    @if($isCurrentPlan)
                                        <span class="badge rounded-pill bg-primary-subtle text-primary">Current plan</span>
                                    @endif
                                </div>

                                <p class="text-muted-custom small mb-4">{{ $plan->description }}</p>
                                @if($isCurrentPlan && !$plan->is_active)<p class="small text-success">Closed to new subscriptions. Your existing agreement can still be renewed.</p>@endif

                                <div class="mb-4">
                                    <div class="d-flex align-items-end gap-2 flex-wrap">
                                        <span class="h2 price fw-bold mb-0">{{ $planPrice->currency }} {{ number_format((float) $planPrice->per_user_monthly, \App\Services\Landlord\BillingMoney::decimals($planPrice->currency)) }}</span>
                                        <span class="text-muted-custom mb-1">/ user / month</span>
                                    </div>
                                    <div class="small text-muted-custom mt-2">
                                        {{ $planPrice->currency }} {{ number_format((float) $planPrice->per_user_yearly, \App\Services\Landlord\BillingMoney::decimals($planPrice->currency)) }} per user when billed yearly
                                    </div>
                                </div>

                                <ul class="list-unstyled small mb-4">
                                    <li class="d-flex gap-2 align-items-center mb-2">
                                        <i class="bi bi-check-circle-fill text-success"></i>
                                        <span>Choose the number of active employees your company needs</span>
                                    </li>
                                    <li class="d-flex gap-2 align-items-center mb-2">
                                        <i class="bi bi-check-circle-fill text-success"></i>
                                        <span>Secure company workspace</span>
                                    </li>
                                    <li class="d-flex gap-2 align-items-center">
                                        <i class="bi bi-check-circle-fill text-success"></i>
                                        <span>Employee self-service access</span>
                                    </li>
                                </ul>

                                <a
                                    class="btn btn-brand rounded-3 fw-semibold mt-auto"
                                    href="mailto:support@hrms.test?subject={{ rawurlencode('Plan request for '.$tenant->company_name.' - '.$plan->name) }}"
                                >
                                    Contact support
                                </a>
                            </div>
                        </article>
                    </div>
                @endforeach
            </div>
        @endif

        <p class="text-center text-muted-custom small mt-4 mb-0">
            This page does not collect payment. Authorised billing users can <a href="{{ route('tenant.billing.index') }}">sign in to Subscription & Billing</a> to renew. Payments require Super Admin verification; company suspension remains separate.
        </p>
    </main>
</body>
</html>
