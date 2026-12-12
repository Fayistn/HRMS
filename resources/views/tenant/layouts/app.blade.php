<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Workspace') - {{ $tenant->company_name ?? $currentTenant->company_name ?? 'Workspace' }} HRMS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --sidebar-width: 260px;
            --sidebar-bg: #0f172a;
            --sidebar-active-bg: rgba(99, 102, 241, 0.1);
            --sidebar-active-text: #818cf8;
            --header-bg: #ffffff;
            --body-bg: #f8fafc;
            --card-bg: #ffffff;
            --text-main: #1e293b;
            --text-muted: #64748b;
            --border-color: #e2e8f0;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--body-bg);
            color: var(--text-main);
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* Sidebar styling */
        .sidebar {
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            width: var(--sidebar-width);
            background-color: var(--sidebar-bg);
            color: #94a3b8;
            z-index: 1030;
            transition: all 0.3s ease;
            border-right: 1px solid rgba(255, 255, 255, 0.05);
        }

        .sidebar-brand {
            height: 70px;
            display: flex;
            align-items: center;
            padding: 0 1.5rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            font-weight: 800;
            font-size: 1.15rem;
            color: #ffffff;
            letter-spacing: -0.5px;
        }

        .sidebar-brand-logo {
            width: 34px;
            height: 34px;
            object-fit: contain;
            border-radius: .5rem;
            background: #fff;
            padding: 2px;
        }

        .sidebar-menu {
            padding: 1.5rem 0.75rem;
            height: calc(100vh - 70px);
            overflow-y: auto;
        }

        .menu-title {
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #475569;
            padding: 0.75rem 1rem 0.35rem 1rem;
        }

        .menu-link {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.65rem 1rem;
            color: #94a3b8;
            text-decoration: none;
            border-radius: 0.5rem;
            font-size: 0.9rem;
            font-weight: 500;
            transition: all 0.2s ease;
            margin-bottom: 0.15rem;
        }

        .menu-link:hover {
            color: #ffffff;
            background-color: rgba(255, 255, 255, 0.03);
        }

        .menu-link.active {
            color: var(--sidebar-active-text);
            background-color: var(--sidebar-active-bg);
            font-weight: 600;
        }

        .menu-link i {
            font-size: 1.1rem;
        }

        .menu-group-toggle {
            width: 100%;
            border: 0;
            background: transparent;
            text-align: left;
        }
        .menu-group-toggle .menu-chevron {
            margin-left: auto;
            font-size: .75rem;
            transition: transform .2s ease;
        }
        .menu-group-toggle[aria-expanded="true"] .menu-chevron {
            transform: rotate(180deg);
        }
        .menu-sublink {
            display: block;
            margin: .15rem .25rem .15rem 1.5rem;
            padding: .55rem .65rem;
            border-left: 2px solid #334155;
            border-radius: 0 .4rem .4rem 0;
            color: #94a3b8;
            font-size: .85rem;
            text-decoration: none;
        }
        .menu-sublink:hover, .menu-sublink:focus-visible {
            color: #ffffff;
            background-color: rgba(255, 255, 255, .03);
        }
        .menu-sublink.active {
            color: var(--sidebar-active-text);
            background-color: var(--sidebar-active-bg);
            border-left-color: var(--sidebar-active-text);
            font-weight: 600;
        }

        /* Main Content wrapper */
        .wrapper {
            margin-left: var(--sidebar-width);
            transition: all 0.3s ease;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Top Header styling */
        .top-header {
            height: 70px;
            background-color: var(--header-bg);
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 2rem;
            position: sticky;
            top: 0;
            z-index: 1020;
        }

        .main-content {
            padding: 2rem;
            flex: 1;
        }

        .footer {
            height: 60px;
            border-top: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: var(--header-bg);
            color: var(--text-muted);
            font-size: 0.85rem;
        }

        /* Card and components */
        .card-custom {
            background-color: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 1rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
            padding: 1.75rem;
            margin-bottom: 1.5rem;
        }

        .table-responsive {
            border: 1px solid var(--border-color);
            border-radius: 0.75rem;
            background-color: #ffffff;
        }

        .table thead th {
            background-color: #f8fafc;
            color: var(--text-muted);
            font-weight: 700;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 1rem;
            border-bottom: 1px solid var(--border-color);
        }

        .table tbody td {
            padding: 1rem;
            vertical-align: middle;
            border-bottom: 1px solid var(--border-color);
        }

        /* Responsive design rules */
        @media (max-width: 991.98px) {
            .sidebar {
                left: calc(-1 * var(--sidebar-width));
            }
            .sidebar.active {
                left: 0;
            }
            .wrapper {
                margin-left: 0;
            }
            .top-header {
                padding: 0 1rem;
            }
        }
    </style>
    @stack('styles')
</head>
<body>

    <!-- Dynamic Tenant Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            @if($tenant->logo_url ?? $currentTenant->logo_url ?? null)
                <img src="{{ $tenant->logo_url ?? $currentTenant->logo_url }}" alt="Company logo" class="sidebar-brand-logo me-2">
            @else
                <i class="bi bi-briefcase-fill me-2 text-primary"></i>
            @endif
            {{ Str::limit($tenant->company_name ?? $currentTenant->company_name ?? 'Company Workspace', 18) }}
        </div>
        <div class="sidebar-menu">
            <a href="{{ route('tenant.dashboard') }}" class="menu-link {{ request()->routeIs('tenant.dashboard') ? 'active' : '' }}">
                <i class="bi bi-grid-fill"></i> Home
            </a>

            <a href="{{ route('tenant.profile.show') }}" class="menu-link {{ request()->routeIs('tenant.profile.*') ? 'active' : '' }}">
                <i class="bi bi-person-bounding-box"></i> My Profile
            </a>

            <!-- Core Operations Group -->
            <div class="menu-title">HR Operations</div>
            
            @php
                $planAllows = fn (string $feature): bool => \App\Support\PlanFeatures::allows($feature);
                $canViewEmployees = $planAllows('employee_management') && auth()->user()->hasPermission('view_employees');
                $canManageEss = $canViewEmployees && auth()->user()->hasAnyPermission(['manage_employee_credentials', 'manage_employees']);
                $canManageSalary = $planAllows('payroll_processing') && auth()->user()->hasPermission('view_payroll') && auth()->user()->hasAnyPermission(['manage_salary_structures', 'process_payroll']);
                $employeesOpen = request()->routeIs('tenant.employees.*', 'tenant.employee_ess.*', 'tenant.salary_structures.*');
            @endphp
            @if($canViewEmployees || $canManageSalary)
            <button type="button" class="menu-link menu-group-toggle {{ $employeesOpen ? 'active' : '' }}" data-bs-toggle="collapse" data-bs-target="#employeeSubmenu" aria-controls="employeeSubmenu" aria-expanded="{{ $employeesOpen ? 'true' : 'false' }}">
                <i class="bi bi-people-fill"></i> Employees <i class="bi bi-chevron-down menu-chevron" aria-hidden="true"></i>
            </button>
            <nav id="employeeSubmenu" class="collapse {{ $employeesOpen ? 'show' : '' }}" aria-label="Employee submodules">
                @if($canViewEmployees)
                    <a href="{{ route('tenant.employees.index') }}" class="menu-sublink {{ request()->routeIs('tenant.employees.*') ? 'active' : '' }}" @if(request()->routeIs('tenant.employees.*')) aria-current="page" @endif>Employee records</a>
                @endif
                @if($canManageSalary)
                    <a href="{{ route('tenant.salary_structures.index') }}" class="menu-sublink {{ request()->routeIs('tenant.salary_structures.*') ? 'active' : '' }}" @if(request()->routeIs('tenant.salary_structures.*')) aria-current="page" @endif>Salary &amp; Benefits</a>
                @endif
                @if($canManageEss)
                    <a href="{{ route('tenant.employee_ess.index') }}" class="menu-sublink {{ request()->routeIs('tenant.employee_ess.*') ? 'active' : '' }}" @if(request()->routeIs('tenant.employee_ess.*')) aria-current="page" @endif>ESS</a>
                @endif
            </nav>
            @endif

            @php
                $canViewAttendance = auth()->user()->hasAnyPermission(['view_own_attendance', 'view_team_attendance', 'view_attendance']);
                $canManageAttendance = auth()->user()->hasPermission('manage_attendance');
                $attendanceOpen = request()->routeIs('tenant.attendance.*');
            @endphp
            @if($planAllows('attendance_tracking') && ($canViewAttendance || $canManageAttendance || auth()->user()->hasPermission('manage_settings')))
            <button type="button" class="menu-link menu-group-toggle {{ $attendanceOpen ? 'active' : '' }}" data-bs-toggle="collapse" data-bs-target="#attendanceSubmenu" aria-controls="attendanceSubmenu" aria-expanded="{{ $attendanceOpen ? 'true' : 'false' }}">
                <i class="bi bi-clock-history"></i> Attendance <i class="bi bi-chevron-down menu-chevron" aria-hidden="true"></i>
            </button>
            <nav id="attendanceSubmenu" class="collapse {{ $attendanceOpen ? 'show' : '' }}" aria-label="Attendance submodules">
                @if($canViewAttendance)
                    <a href="{{ route('tenant.attendance.index') }}" class="menu-sublink {{ request()->routeIs('tenant.attendance.index', 'tenant.attendance.sheet', 'tenant.attendance.manual') ? 'active' : '' }}" @if(request()->routeIs('tenant.attendance.index', 'tenant.attendance.sheet', 'tenant.attendance.manual')) aria-current="page" @endif>Attendance records</a>
                    @if($canManageAttendance)
                        <a href="{{ route('tenant.attendance.schedules.index') }}" class="menu-sublink {{ request()->routeIs('tenant.attendance.schedules.*') ? 'active' : '' }}" @if(request()->routeIs('tenant.attendance.schedules.*')) aria-current="page" @endif>Work Schedules</a>
                    @endif
                @endif
                @if(auth()->user()->hasPermission('view_own_attendance') || $canManageAttendance)
                    <a href="{{ route('tenant.attendance.breakRequests.index') }}" class="menu-sublink {{ request()->routeIs('tenant.attendance.breakRequests.*') ? 'active' : '' }}" @if(request()->routeIs('tenant.attendance.breakRequests.*')) aria-current="page" @endif>{{ $canManageAttendance ? 'Break Time Corrections' : 'My Break Time Corrections' }}</a>
                    <a href="{{ route('tenant.attendance.corrections.index') }}" class="menu-sublink {{ request()->routeIs('tenant.attendance.corrections.*') ? 'active' : '' }}">Attendance Corrections</a>
                @endif
                @if(auth()->user()->hasPermission('manage_settings'))
                    <a href="{{ route('tenant.attendance.settings') }}" class="menu-sublink {{ request()->routeIs('tenant.attendance.settings*') ? 'active' : '' }}">Attendance settings</a>
                @endif
            </nav>
            @endif

            @if($planAllows('leave_management') && auth()->user()->hasPermission('view_leaves'))
            <a href="{{ route('tenant.leaves.index') }}" class="menu-link {{ request()->routeIs('tenant.leaves.*') ? 'active' : '' }}">
                <i class="bi bi-calendar2-check-fill"></i> Leave Requests
            </a>
            @endif

            @if($planAllows('payroll_processing') && auth()->user()->hasPermission('view_payroll'))
            <a href="{{ route('tenant.payroll.index') }}" class="menu-link {{ request()->routeIs('tenant.payroll.*') ? 'active' : '' }}">
                <i class="bi bi-credit-card-fill"></i> Payroll & Slips
            </a>
            @elseif($planAllows('payroll_processing') && auth()->user()->employee_id && auth()->user()->hasPermission('view_own_payslips'))
            <a href="{{ route('tenant.payroll.my_slips') }}" class="menu-link {{ request()->routeIs('tenant.payroll.*') ? 'active' : '' }}">
                <i class="bi bi-receipt"></i> My Payslips
            </a>
            @endif

            @if($planAllows('asset_management') && auth()->user()->hasAnyPermission(['view_assets', 'view_own_assets']))
            <a href="{{ route('tenant.assets.index') }}" class="menu-link {{ request()->routeIs('tenant.assets.*') ? 'active' : '' }}">
                <i class="bi bi-laptop-fill"></i> {{ auth()->user()->hasPermission('view_assets') ? 'Company Assets' : 'My Assets' }}
            </a>
            @endif

            @if($planAllows('monthly_reports') && ($planAllows('attendance_tracking') || $planAllows('payroll_processing')) && auth()->user()->hasPermission('view_reports'))
            <a href="{{ route($planAllows('attendance_tracking') ? 'tenant.reports.attendance' : 'tenant.reports.payroll') }}" class="menu-link {{ request()->routeIs('tenant.reports.*') ? 'active' : '' }}">
                <i class="bi bi-table"></i> Monthly reports
            </a>
            @endif

            @if($planAllows('audit_logs') && auth()->user()->hasPermission('view_audit_logs'))
            <a href="{{ route('tenant.audit_logs.index') }}" class="menu-link {{ request()->routeIs('tenant.audit_logs.*') ? 'active' : '' }}">
                <i class="bi bi-shield-lock-fill"></i> Security Audit Trail
            </a>
            @endif

            <!-- Organization Configuration (Admin / Settings Access) -->
            @if(auth()->user()->hasPermission('manage_settings') || auth()->user()->hasPermission('view_organization') || auth()->user()->hasPermission('manage_permissions') || auth()->user()->hasPermission('manage_billing') || auth()->user()->hasPermission('manage_administration_accounts'))
            <div class="menu-title">Settings & Security</div>
            @if(auth()->user()->hasPermission('manage_settings'))
            <a href="{{ route('tenant.settings.index') }}" class="menu-link {{ request()->routeIs('tenant.settings.*') ? 'active' : '' }}"><i class="bi bi-gear"></i> Company settings</a>
            @endif

            @if(auth()->user()->hasPermission('manage_settings') || auth()->user()->hasPermission('view_organization'))
            <a href="{{ route('tenant.branches.index') }}" class="menu-link {{ request()->routeIs('tenant.branches.*') ? 'active' : '' }}">
                <i class="bi bi-geo-alt-fill"></i> Branches
            </a>
            <a href="{{ route('tenant.departments.index') }}" class="menu-link {{ request()->routeIs('tenant.departments.*') ? 'active' : '' }}">
                <i class="bi bi-diagram-3-fill"></i> Departments
            </a>
            <a href="{{ route('tenant.designations.index') }}" class="menu-link {{ request()->routeIs('tenant.designations.*') ? 'active' : '' }}">
                <i class="bi bi-person-badge-fill"></i> Designations
            </a>
            @endif

            @if(auth()->user()->hasPermission('manage_billing'))
            <a href="{{ route('tenant.billing.index') }}" class="menu-link {{ request()->routeIs('tenant.billing.*') ? 'active' : '' }}"><i class="bi bi-receipt"></i> Subscription & Billing</a>
            @endif
            @if(auth()->user()->hasPermission('manage_administration_accounts'))
            <a href="{{ route('tenant.accounts.index') }}" class="menu-link {{ request()->routeIs('tenant.accounts.*') ? 'active' : '' }}"><i class="bi bi-person-gear"></i> Administration accounts</a>
            @endif
            @if($planAllows('custom_roles') && auth()->user()->hasPermission('manage_permissions'))
            <a href="{{ route('tenant.roles.index') }}" class="menu-link {{ request()->routeIs('tenant.roles.*') ? 'active' : '' }}">
                <i class="bi bi-key-fill text-warning"></i> Roles & Permissions
            </a>
            @endif
            @endif
        </div>
    </aside>

    <!-- Main Content Wrapper -->
    <div class="wrapper">
        <!-- Top Sticky Header -->
        <header class="top-header">
            <button type="button" class="btn btn-light d-lg-none border" id="sidebarToggle" aria-label="Toggle navigation" aria-controls="sidebar" aria-expanded="false">
                <i class="bi bi-list"></i>
            </button>
            <div class="d-none d-lg-flex align-items-center gap-2">
                <span class="badge bg-light text-dark border px-3 py-2 small fw-semibold">
                    <i class="bi bi-building me-1"></i> {{ $tenant->country ?? $currentTenant->country ?? 'Global' }} ({{ $tenant->currency ?? $currentTenant->currency ?? 'USD' }})
                </span>
            </div>

            <div class="d-flex align-items-center gap-3 ms-auto">
                @if($planAllows('attendance_tracking') && auth()->user()->employee && auth()->user()->hasPermission('clock_own_attendance'))
                    @php
                        $headerTodayAtt = auth()->user()->employee->current_shift_attendance;
                    @endphp
                    <div class="d-none d-sm-flex align-items-center gap-2">
                        @if(!$headerTodayAtt || !$headerTodayAtt->clock_in)
                            <form method="POST" action="{{ route('tenant.attendance.clockIn') }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-success d-flex align-items-center gap-1 shadow-sm">
                                    <i class="bi bi-box-arrow-in-right"></i> Clock In
                                </button>
                            </form>
                        @elseif(!$headerTodayAtt->clock_out)
                            <form method="POST" action="{{ route('tenant.attendance.clockOut') }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-danger d-flex align-items-center gap-1 shadow-sm" title="Clocked in at {{ \Carbon\Carbon::parse($headerTodayAtt->clock_in)->format(\App\Support\CompanyTime::pattern()) }}">
                                    <i class="bi bi-box-arrow-right"></i> Clock Out
                                </button>
                            </form>
                        @else
                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 small px-2 py-1">
                                <i class="bi bi-check2-circle me-1"></i> Shift Done ({{ $headerTodayAtt->formatted_total_hours }})
                            </span>
                        @endif
                    </div>
                @endif

                <!-- User Auth Dropdown -->
                <div class="dropdown">
                <button class="btn btn-light border dropdown-toggle d-flex align-items-center gap-2 fw-semibold" type="button" data-bs-toggle="dropdown">
                    <i class="bi bi-person-circle text-primary fs-5"></i>
                    {{ auth()->user()->name }}
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-2">
                    <li class="px-3 py-2 border-bottom">
                        <div class="fw-bold text-dark">{{ auth()->user()->name }}</div>
                        <div class="text-muted small">{{ auth()->user()->role->name ?? 'User' }}</div>
                    </li>
                    <li>
                        <a href="{{ route('tenant.profile.show') }}" class="dropdown-item d-flex align-items-center gap-2 py-2">
                            <i class="bi bi-person-gear text-primary"></i> My Profile
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('tenant.profile.show') }}#security" class="dropdown-item d-flex align-items-center gap-2 py-2">
                            <i class="bi bi-shield-lock text-warning"></i> Change Password
                        </a>
                    </li>
                    <li><hr class="dropdown-divider my-1"></li>
                    <li>
                        <form method="POST" action="{{ route('tenant.logout') }}">
                            @csrf
                            <button type="submit" class="dropdown-item d-flex align-items-center gap-2 text-danger py-2">
                                <i class="bi bi-box-arrow-right"></i> Log Out
                            </button>
                        </form>
                    </li>
                </ul>
            </div>
        </header>

        <!-- Main Body Content -->
        <main class="main-content">
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm rounded-3 d-flex align-items-center gap-2 mb-4" role="alert">
                    <i class="bi bi-check-circle-fill fs-5 text-success"></i>
                    <div>{{ session('success') }}</div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @if(session('error'))
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-3 d-flex align-items-center gap-2 mb-4" role="alert">
                    <i class="bi bi-exclamation-triangle-fill fs-5 text-danger"></i>
                    <div>{{ session('error') }}</div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-3 mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="bi bi-exclamation-octagon-fill fs-5 text-danger"></i>
                        <strong class="text-dark">Please correct the following errors:</strong>
                    </div>
                    <ul class="mb-0 ps-3 small text-danger">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @yield('content')
        </main>

        <!-- Footer -->
        <footer class="footer">
            <div>
                <strong>{{ $tenant->company_name ?? $currentTenant->company_name ?? 'HRMS' }}</strong> &bull; HRMS System Portal
            </div>
        </footer>
    </div>

    <!-- jQuery 3.7.1 & Bootstrap 5.3.3 JS Bundle -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        $(document).ready(function() {
            // Mobile Sidebar toggle logic
            $('#sidebarToggle').on('click', function() {
                $('#sidebar').toggleClass('active');
                $(this).attr('aria-expanded', $('#sidebar').hasClass('active') ? 'true' : 'false');
            });

            $(document).on('click', function(event) {
                if (window.matchMedia('(max-width: 991.98px)').matches &&
                    !$(event.target).closest('#sidebar, #sidebarToggle').length) {
                    $('#sidebar').removeClass('active');
                    $('#sidebarToggle').attr('aria-expanded', 'false');
                }
            });

            // Global Confirmation alerts
            $(document).on('click', '.confirm-action, [data-confirm]', function(e) {
                e.preventDefault();
                const $target = $(this);
                const title = $target.data('confirm-title') || 'Are you sure?';
                const text = $target.data('confirm-text') || 'Do you want to proceed with this action?';
                const icon = $target.data('confirm-icon') || 'warning';
                const confirmBtnText = $target.data('confirm-btn') || 'Yes, proceed';
                const confirmBtnColor = $target.data('confirm-color') || '#6366f1';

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
    <script src="{{ asset('js/company-time.js') }}"></script>
    @include('tenant.attendance.partials.verified-punch')
    @stack('scripts')
</body>
</html>
