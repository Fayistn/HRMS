<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Super Admin') - HRMS V1</title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">

    <!-- Bootstrap 5.3.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        :root {
            --hrms-primary: #4f46e5;
            --hrms-primary-hover: #4338ca;
            --hrms-dark-bg: #0f172a;
            --hrms-navbar-bg: #1e293b;
            --hrms-body-bg: #f8fafc;
            --hrms-card-border: #e2e8f0;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--hrms-body-bg);
            color: #1e293b;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .navbar-landlord {
            background-color: var(--hrms-navbar-bg);
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .navbar-brand {
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #ffffff !important;
        }

        .navbar-brand span {
            color: #818cf8;
        }

        .nav-link {
            color: #94a3b8 !important;
            font-weight: 500;
            font-size: 0.925rem;
            padding: 0.5rem 1rem !important;
            border-radius: 0.5rem;
            transition: all 0.2s ease;
        }

        .nav-link:hover, .nav-link.active {
            color: #ffffff !important;
            background-color: rgba(255, 255, 255, 0.08);
        }

        .main-content {
            flex: 1;
            padding: 2rem 0;
        }

        .card {
            border: 1px solid var(--hrms-card-border);
            border-radius: 1rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .card-header {
            background-color: #ffffff;
            border-bottom: 1px solid var(--hrms-card-border);
            padding: 1.25rem 1.5rem;
            border-top-left-radius: 1rem !important;
            border-top-right-radius: 1rem !important;
        }

        .stat-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px -5px rgba(0, 0, 0, 0.08);
        }

        .btn-primary {
            background-color: var(--hrms-primary);
            border-color: var(--hrms-primary);
            font-weight: 600;
            border-radius: 0.5rem;
            padding: 0.5rem 1.25rem;
        }

        .btn-primary:hover {
            background-color: var(--hrms-primary-hover);
            border-color: var(--hrms-primary-hover);
        }

        .badge-subtle-success {
            background-color: #dcfce7;
            color: #15803d;
            border: 1px solid #bbf7d0;
        }

        .badge-subtle-warning {
            background-color: #fef3c7;
            color: #b45309;
            border: 1px solid #fde68a;
        }

        .badge-subtle-danger {
            background-color: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .badge-subtle-primary {
            background-color: #e0e7ff;
            color: #4338ca;
            border: 1px solid #c7d2fe;
        }

        .table > :not(caption) > * > * {
            padding: 0.875rem 1rem;
            vertical-align: middle;
        }

        .footer-landlord {
            background-color: #ffffff;
            border-top: 1px solid var(--hrms-card-border);
            padding: 1.25rem 0;
            color: #64748b;
            font-size: 0.875rem;
        }
    </style>
    @stack('styles')
</head>
<body>
    @auth('landlord')
    <!-- Landlord Top Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-landlord sticky-top">
        <div class="container-fluid px-4">
            <a class="navbar-brand d-flex align-items-center gap-2" href="{{ route('landlord.dashboard') }}">
                <i class="bi bi-shield-lock-fill text-primary fs-4"></i>
                <span>HRMS</span> V1 Admin
            </a>
            
            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#landlordNav" aria-controls="landlordNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="landlordNav">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-3">
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('landlord.dashboard') ? 'active' : '' }}" href="{{ route('landlord.dashboard') }}">
                            <i class="bi bi-speedometer2 me-1"></i> Overview
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('landlord.tenants.*') ? 'active' : '' }}" href="{{ route('landlord.tenants.index') }}">
                            <i class="bi bi-buildings me-1"></i> Companies
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('landlord.subscriptions.*') ? 'active' : '' }}" href="{{ route('landlord.subscriptions.index') }}">
                            <i class="bi bi-credit-card me-1"></i> Trials & subscriptions
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('landlord.plans.*') ? 'active' : '' }}" href="{{ route('landlord.plans.index') }}">
                            <i class="bi bi-tags me-1"></i> Plans & pricing
                        </a>
                    </li>
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('landlord.billing.*') ? 'active' : '' }}" href="{{ route('landlord.billing.index') }}"><i class="bi bi-receipt me-1"></i> Billing</a></li>
                </ul>

                <ul class="navbar-nav align-items-lg-center">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center gap-2 text-white" href="#" data-bs-toggle="dropdown">
                            <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center" style="width: 32px; height: 32px; font-weight: 700; font-size: 0.85rem;">
                                {{ substr(Auth::guard('landlord')->user()->name, 0, 1) }}
                            </div>
                            <span>{{ Auth::guard('landlord')->user()->name }}</span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 mt-2">
                            <li class="px-3 py-1 text-muted small">Signed in as Super Admin</li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="POST" action="{{ route('landlord.logout') }}">
                                    @csrf
                                    <button type="submit" class="dropdown-item text-danger d-flex align-items-center gap-2">
                                        <i class="bi bi-box-arrow-right"></i> Sign Out
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    @endauth

    <!-- Main Content Container -->
    <main class="main-content">
        <div class="container-fluid px-4">
            <!-- Flash Notifications -->
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 border-0 shadow-sm rounded-3 mb-4" role="alert">
                    <i class="bi bi-check-circle-fill fs-5 text-success"></i>
                    <div>{{ session('success') }}</div>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @if(session('error'))
                <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
            @endif
            @if(session('info'))
                <div class="alert alert-info alert-dismissible fade show d-flex align-items-center gap-2 border-0 shadow-sm rounded-3 mb-4" role="alert">
                    <i class="bi bi-info-circle-fill fs-5 text-info"></i>
                    <div>{{ session('info') }}</div>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-3 mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <i class="bi bi-exclamation-triangle-fill fs-5 text-danger"></i>
                        <strong>Please resolve the following errors:</strong>
                    </div>
                    <ul class="mb-0 ps-3">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @yield('content')
        </div>
    </main>

    <!-- Footer -->
    <footer class="footer-landlord text-center">
        <div class="container-fluid px-4">
            <span class="fw-semibold">HRMS V1</span> &bull; Company administration
        </div>
    </footer>

    <!-- jQuery 3.7.1 & Bootstrap 5.3.3 JS Bundle -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        $(document).ready(function() {
            // Global SweetAlert2 Confirmation for forms and buttons
            $(document).on('click', '.confirm-action, [data-confirm]', function(e) {
                e.preventDefault();
                const $target = $(this);
                const title = $target.data('confirm-title') || 'Are you sure?';
                const text = $target.data('confirm-text') || 'Do you want to proceed with this action?';
                const icon = $target.data('confirm-icon') || 'warning';
                const confirmBtnText = $target.data('confirm-btn') || 'Yes, proceed';
                const confirmBtnColor = $target.data('confirm-color') || '#4f46e5';

                Swal.fire({
                    title: title,
                    text: text,
                    icon: icon,
                    showCancelButton: true,
                    confirmButtonColor: confirmBtnColor,
                    cancelButtonColor: '#64748b',
                    confirmButtonText: confirmBtnText,
                    cancelButtonText: 'Cancel',
                    reverseButtons: true,
                    customClass: {
                        popup: 'rounded-4 border-0 shadow-lg'
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        if ($target.is('a')) {
                            window.location.href = $target.attr('href');
                        } else if ($target.is('button') || $target.is('input[type="submit"]')) {
                            $target.closest('form').submit();
                        } else if ($target.closest('form').length) {
                            $target.closest('form').submit();
                        }
                    }
                });
            });
        });
    </script>
    @include('partials.required-field-markers')
    @stack('scripts')
</body>
</html>
