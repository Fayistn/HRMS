<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tenant Dashboard - {{ $tenant->company_name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --hrms-primary: #6366f1;
            --hrms-bg: #090d16;
            --hrms-card-bg: #111827;
            --hrms-border: rgba(255, 255, 255, 0.08);
            --hrms-text-primary: #f9fafb;
            --hrms-text-secondary: #9ca3af;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--hrms-bg);
            color: var(--hrms-text-primary);
            min-height: 100vh;
            padding: 3rem 1.5rem;
        }

        .card {
            background-color: var(--hrms-card-bg);
            border: 1px solid var(--hrms-border);
            border-radius: 1.25rem;
        }

        .code-block {
            background-color: rgba(0, 0, 0, 0.4);
            border: 1px solid var(--hrms-border);
            border-radius: 0.75rem;
            padding: 1rem;
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.85rem;
            color: #38bdf8;
        }

        .stat-badge {
            background-color: rgba(99, 102, 241, 0.1);
            border: 1px solid rgba(99, 102, 241, 0.2);
            color: #818cf8;
            border-radius: 9999px;
            padding: 0.35rem 1rem;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
            background-color: #10b981;
            box-shadow: 0 0 8px #10b981;
        }
    </style>
</head>
<body>
    <div class="container" style="max-width: 900px;">
        <!-- Header -->
        <header class="text-center mb-5">
            <span class="stat-badge d-inline-flex align-items-center gap-2 mb-3">
                <span class="status-dot"></span>
                Active Operational Tenant
            </span>
            <h1 class="fw-extrabold text-white mb-2">{{ $tenant->company_name }} Workspace</h1>
            <p class="text-secondary">Dedicated isolated database environment & HRMS core tables provisioned</p>
        </header>

        <div class="row g-4">
            <!-- Left Panel: DB & Plan Configurations -->
            <div class="col-12 col-md-6">
                <div class="card shadow-sm h-100 p-4">
                    <h5 class="fw-bold text-white mb-3 d-flex align-items-center gap-2">
                        <i class="bi bi-database text-primary"></i> Isolation & Database Config
                    </h5>

                    <ul class="list-group list-group-flush bg-transparent mb-4">
                        <li class="list-group-item bg-transparent text-secondary border-secondary border-opacity-10 d-flex justify-content-between px-0">
                            <span>Database:</span>
                            <code class="text-info">{{ $dbName }}</code>
                        </li>
                        <li class="list-group-item bg-transparent text-secondary border-secondary border-opacity-10 d-flex justify-content-between px-0">
                            <span>SaaS Plan:</span>
                            <strong class="text-white">{{ $planName }}</strong>
                        </li>
                        <li class="list-group-item bg-transparent text-secondary border-secondary border-opacity-10 d-flex justify-content-between px-0">
                            <span>Operating Country:</span>
                            <span class="text-white">{{ $tenant->country }}</span>
                        </li>
                        <li class="list-group-item bg-transparent text-secondary border-0 d-flex justify-content-between px-0">
                            <span>Currency / Timezone:</span>
                            <span class="text-white">{{ $tenant->currency }} / {{ $tenant->timezone }}</span>
                        </li>
                    </ul>

                    <h5 class="fw-bold text-white mb-2 d-flex align-items-center gap-2">
                        <i class="bi bi-person-badge text-primary"></i> Company Admin Account
                    </h5>
                    <p class="text-secondary small mb-3">This account has complete system admin permissions. Its password is set securely during provisioning and is never displayed by the application.</p>

                    <div class="code-block">
                        <span class="text-muted">// Company Admin Account</span><br>
                        Email: <span class="text-white">{{ $tenant->contact_email }}</span><br>
                        Password: <span class="text-white">Set securely during provisioning</span>
                    </div>
                </div>
            </div>

            <!-- Right Panel: Auto-Seeded Core Settings -->
            <div class="col-12 col-md-6">
                <div class="card shadow-sm h-100 p-4">
                    <h5 class="fw-bold text-white mb-3 d-flex align-items-center gap-2">
                        <i class="bi bi-shield-check text-success"></i> Auto-Seeded Core Roles
                    </h5>
                    <p class="text-secondary small mb-3">The database seeder has initialized standard company hierarchy roles:</p>
                    <div class="d-flex flex-wrap gap-2 mb-4">
                        <span class="badge bg-secondary bg-opacity-25 border border-secondary border-opacity-25 px-3 py-2">Company Admin</span>
                        <span class="badge bg-secondary bg-opacity-25 border border-secondary border-opacity-25 px-3 py-2">HR Manager</span>
                        <span class="badge bg-secondary bg-opacity-25 border border-secondary border-opacity-25 px-3 py-2">Department Lead</span>
                        <span class="badge bg-secondary bg-opacity-25 border border-secondary border-opacity-25 px-3 py-2">Employee</span>
                        <span class="badge bg-secondary bg-opacity-25 border border-secondary border-opacity-25 px-3 py-2">Accountant</span>
                    </div>

                    <h5 class="fw-bold text-white mb-3 d-flex align-items-center gap-2">
                        <i class="bi bi-calendar-check text-success"></i> Default Leave Policies
                    </h5>
                    <ul class="list-group list-group-flush bg-transparent">
                        <li class="list-group-item bg-transparent text-secondary border-secondary border-opacity-10 d-flex justify-content-between px-0 py-2">
                            <span>Annual Leave</span>
                            <span class="text-white small fw-bold">30 Days (Paid)</span>
                        </li>
                        <li class="list-group-item bg-transparent text-secondary border-secondary border-opacity-10 d-flex justify-content-between px-0 py-2">
                            <span>Sick Leave</span>
                            <span class="text-white small fw-bold">15 Days (Paid)</span>
                        </li>
                        <li class="list-group-item bg-transparent text-secondary border-secondary border-opacity-10 d-flex justify-content-between px-0 py-2">
                            <span>Casual Leave</span>
                            <span class="text-white small fw-bold">7 Days (Paid)</span>
                        </li>
                        <li class="list-group-item bg-transparent text-secondary border-0 d-flex justify-content-between px-0 py-2">
                            <span>Maternity Leave</span>
                            <span class="text-white small fw-bold">90 Days (Paid)</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <footer class="text-center mt-5 text-secondary small">
            HRMS Multi-Tenant SaaS platform &bull; Powered by Laravel & MySQL
        </footer>
    </div>
</body>
</html>
