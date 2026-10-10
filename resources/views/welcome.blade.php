<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>HRMS - Hello World</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-base: #0a0e1a;
            --bg-card: rgba(18, 24, 38, 0.75);
            --bg-card-hover: rgba(28, 36, 56, 0.85);
            --border-color: rgba(255, 255, 255, 0.08);
            --border-hover: rgba(99, 102, 241, 0.4);
            --text-primary: #f8fafc;
            --text-secondary: #94a3b8;
            --text-muted: #64748b;
            --primary: #6366f1;
            --primary-gradient: linear-gradient(135deg, #6366f1 0%, #a855f7 50%, #ec4899 100%);
            --emerald-gradient: linear-gradient(135deg, #10b981 0%, #059669 100%);
            --blue-gradient: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
            --amber-gradient: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            --success-badge-bg: rgba(16, 185, 129, 0.12);
            --success-badge-border: rgba(16, 185, 129, 0.3);
            --success-badge-text: #34d399;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--bg-base);
            color: var(--text-primary);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 2rem 1.5rem;
            position: relative;
            overflow-x: hidden;
        }

        /* Ambient Glow Backgrounds */
        .ambient-glow-1 {
            position: absolute;
            top: -150px;
            left: 20%;
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, rgba(99, 102, 241, 0.15) 0%, rgba(0,0,0,0) 70%);
            pointer-events: none;
            z-index: 0;
        }

        .ambient-glow-2 {
            position: absolute;
            bottom: -150px;
            right: 20%;
            width: 550px;
            height: 550px;
            background: radial-gradient(circle, rgba(236, 72, 153, 0.12) 0%, rgba(0,0,0,0) 70%);
            pointer-events: none;
            z-index: 0;
        }

        .container {
            width: 100%;
            max-width: 900px;
            position: relative;
            z-index: 1;
            display: flex;
            flex-direction: column;
            gap: 2rem;
        }

        /* Header / Brand */
        .header {
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 1rem;
        }

        .brand-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: rgba(99, 102, 241, 0.1);
            border: 1px solid rgba(99, 102, 241, 0.3);
            border-radius: 9999px;
            padding: 0.4rem 1rem;
            font-size: 0.825rem;
            font-weight: 600;
            color: #a5b4fc;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            backdrop-filter: blur(8px);
        }

        .brand-badge .dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #6366f1;
            box-shadow: 0 0 10px #6366f1;
            animation: pulse 2s infinite ease-in-out;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.4; transform: scale(0.85); }
        }

        .title {
            font-size: clamp(2.2rem, 5vw, 3.5rem);
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: -0.02em;
        }

        .title-gradient {
            background: var(--primary-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .subtitle {
            font-size: 1.1rem;
            color: var(--text-secondary);
            max-width: 580px;
            line-height: 1.6;
        }

        /* Grid */
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 1.25rem;
        }

        /* Cards */
        .card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 1.25rem;
            padding: 1.5rem;
            backdrop-filter: blur(16px);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .card:hover {
            transform: translateY(-4px);
            border-color: var(--border-hover);
            background: var(--bg-card-hover);
            box-shadow: 0 12px 30px -10px rgba(0, 0, 0, 0.5);
        }

        .card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1rem;
        }

        .card-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
        }

        .icon-db {
            background: rgba(59, 130, 246, 0.15);
            color: #60a5fa;
            border: 1px solid rgba(59, 130, 246, 0.3);
        }

        .icon-laravel {
            background: rgba(239, 68, 68, 0.15);
            color: #f87171;
            border: 1px solid rgba(239, 68, 68, 0.3);
        }

        .icon-php {
            background: rgba(139, 92, 246, 0.15);
            color: #c084fc;
            border: 1px solid rgba(139, 92, 246, 0.3);
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .status-pill.success {
            background: var(--success-badge-bg);
            border: 1px solid var(--success-badge-border);
            color: var(--success-badge-text);
        }

        .status-pill.error {
            background: rgba(239, 68, 68, 0.12);
            border: 1px solid rgba(239, 68, 68, 0.3);
            color: #f87171;
        }

        .status-pill .indicator {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .card-title {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 0.35rem;
        }

        .card-value {
            font-size: 1.35rem;
            font-weight: 700;
            color: var(--text-primary);
            font-family: 'JetBrains Mono', monospace;
            letter-spacing: -0.02em;
        }

        .card-desc {
            font-size: 0.825rem;
            color: var(--text-muted);
            margin-top: 0.5rem;
        }

        /* Main Action / Info Banner */
        .info-banner {
            background: linear-gradient(135deg, rgba(99, 102, 241, 0.08) 0%, rgba(168, 85, 247, 0.04) 100%);
            border: 1px solid rgba(99, 102, 241, 0.2);
            border-radius: 1.25rem;
            padding: 1.75rem;
            display: flex;
            flex-direction: column;
            gap: 1rem;
            backdrop-filter: blur(16px);
        }

        .banner-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .banner-heading {
            font-size: 1.15rem;
            font-weight: 700;
            color: #e2e8f0;
            display: flex;
            align-items: center;
            gap: 0.6rem;
        }

        .code-box {
            background: rgba(10, 14, 26, 0.7);
            border: 1px solid var(--border-color);
            border-radius: 0.75rem;
            padding: 1rem 1.25rem;
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.875rem;
            color: #38bdf8;
            overflow-x: auto;
        }

        .footer {
            text-align: center;
            font-size: 0.825rem;
            color: var(--text-muted);
            margin-top: 1rem;
        }

        .footer a {
            color: #818cf8;
            text-decoration: none;
            transition: color 0.2s;
        }

        .footer a:hover {
            color: #c7d2fe;
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="ambient-glow-1"></div>
    <div class="ambient-glow-2"></div>

    <main class="container">
        <!-- Header -->
        <header class="header">
            <div class="brand-badge">
                <span class="dot"></span>
                <span>HRMS Development Workspace</span>
            </div>
            <h1 class="title">
                Hello <span class="title-gradient">World!</span>
            </h1>
            <p class="subtitle">
                Your modern Laravel application has been successfully configured and linked to your local MySQL database.
            </p>
        </header>

        <!-- System Diagnostic Cards -->
        <div class="grid">
            <!-- MySQL Card -->
            <div class="card">
                <div class="card-top">
                    <div class="card-icon icon-db">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <ellipse cx="12" cy="5" rx="9" ry="3"></ellipse>
                            <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"></path>
                            <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"></path>
                        </svg>
                    </div>
                    @if($dbConnected)
                        <span class="status-pill success">
                            <span class="indicator"></span> Connected
                        </span>
                    @else
                        <span class="status-pill error">
                            <span class="indicator"></span> Disconnected
                        </span>
                    @endif
                </div>
                <div>
                    <div class="card-title">MySQL Database</div>
                    <div class="card-value">{{ $dbName }}</div>
                    <div class="card-desc">
                        @if($dbConnected)
                            Port 3306 &bull; {{ $tablesCount }} tables migrated
                        @else
                            {{ $dbError ?? 'Check database credentials' }}
                        @endif
                    </div>
                </div>
            </div>

            <!-- Laravel Framework Card -->
            <div class="card">
                <div class="card-top">
                    <div class="card-icon icon-laravel">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="12 2 2 7 12 12 22 7 12 2"></polygon>
                            <polyline points="2 17 12 22 22 17"></polyline>
                            <polyline points="2 12 12 17 22 12"></polyline>
                        </svg>
                    </div>
                    <span class="status-pill success">
                        <span class="indicator"></span> Ready
                    </span>
                </div>
                <div>
                    <div class="card-title">Framework</div>
                    <div class="card-value">Laravel {{ $laravelVersion }}</div>
                    <div class="card-desc">Environment: {{ app()->environment() }}</div>
                </div>
            </div>

            <!-- PHP Runtime Card -->
            <div class="card">
                <div class="card-top">
                    <div class="card-icon icon-php">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="16 18 22 12 16 6"></polyline>
                            <polyline points="8 6 2 12 8 18"></polyline>
                        </svg>
                    </div>
                    <span class="status-pill success">
                        <span class="indicator"></span> Active
                    </span>
                </div>
                <div>
                    <div class="card-title">PHP Runtime</div>
                    <div class="card-value">PHP {{ $phpVersion }}</div>
                    <div class="card-desc">Laravel Herd (x64 NTS)</div>
                </div>
            </div>
        </div>

        <!-- System Info & Next Steps -->
        <section class="info-banner">
            <div class="banner-header">
                <div class="banner-heading">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#818cf8" stroke-width="2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="16" x2="12" y2="12"></line>
                        <line x1="12" y1="8" x2="12.01" y2="8"></line>
                    </svg>
                    <span>HRMS Foundation Initialized</span>
                </div>
                <span style="font-size: 0.8rem; color: #94a3b8;">Database: <strong style="color: #f1f5f9;">hrms_db</strong> on 127.0.0.1:3306</span>
            </div>

            <div class="d-flex flex-wrap gap-2 mt-2">
                <a href="{{ route('landlord.login') }}" style="display: inline-flex; align-items: center; gap: 0.5rem; background: #6366f1; color: #ffffff; text-decoration: none; padding: 0.65rem 1.25rem; border-radius: 0.75rem; font-weight: 700; font-size: 0.9rem; box-shadow: 0 4px 14px rgba(99, 102, 241, 0.4);">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    Open Super Admin Console
                </a>
            </div>
        </section>

        <!-- Footer -->
        <footer class="footer">
            HRMS Application &bull; Powered by Laravel & MySQL
        </footer>
    </main>
</body>
</html>
