<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - {{ $tenant->company_name }} Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --hrms-primary: #4f46e5;
            --hrms-primary-hover: #4338ca;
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
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1.5rem;
        }

        .login-card {
            background-color: var(--hrms-card-bg);
            border: 1px solid var(--hrms-border);
            border-radius: 1.5rem;
            max-width: 480px;
            width: 100%;
            padding: 3rem 2.5rem;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.3), 0 10px 10px -5px rgba(0, 0, 0, 0.2);
        }

        .form-control {
            background-color: rgba(0, 0, 0, 0.2);
            border: 1px solid var(--hrms-border);
            color: var(--hrms-text-primary);
            border-radius: 0.75rem;
            padding: 0.75rem 1rem;
        }

        .form-control:focus {
            background-color: rgba(0, 0, 0, 0.3);
            border-color: var(--hrms-primary);
            color: var(--hrms-text-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.15);
        }

        .btn-primary {
            background-color: var(--hrms-primary);
            border-color: var(--hrms-primary);
            border-radius: 0.75rem;
            padding: 0.75rem 1.5rem;
            font-weight: 600;
        }

        .btn-primary:hover {
            background-color: var(--hrms-primary-hover);
            border-color: var(--hrms-primary-hover);
        }

        .logo-badge {
            background-color: rgba(79, 70, 229, 0.1);
            border: 1px solid rgba(79, 70, 229, 0.2);
            color: #818cf8;
            border-radius: 1rem;
            width: 56px;
            height: 56px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
        }
        .logo-badge img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: inherit;
        }
    </style>
</head>
<body>

    <div class="login-card shadow-lg">
        <div class="text-center mb-4">
            <div class="logo-badge mb-3">
                @if($tenant->logo_url)
                    <img src="{{ $tenant->logo_url }}" alt="{{ $tenant->company_name }} logo">
                @else
                    <i class="bi bi-briefcase-fill"></i>
                @endif
            </div>
            <h3 class="fw-bold text-white mb-1">{{ $tenant->company_name }}</h3>
            <p class="text-secondary small">HRMS Portal Log In</p>
        </div>

        @if(session('success'))
            <div class="alert alert-success bg-success bg-opacity-10 text-success border-0 rounded-3 mb-3 small d-flex align-items-center gap-2">
                <i class="bi bi-check-circle-fill"></i>
                {{ session('success') }}
            </div>
        @endif

        <form method="POST" action="{{ route('tenant.login.post') }}">
            @csrf

            <div class="mb-3">
                <label for="email" class="form-label fw-semibold text-secondary small">Email Address</label>
                <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email') }}" required autofocus placeholder="name@company.com">
                @error('email')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="mb-4">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label for="password" class="form-label fw-semibold text-secondary small mb-0">Password</label>
                    <span class="text-secondary small">For access help, contact your company administrator.</span>
                </div>
                <input type="password" class="form-control @error('password') is-invalid @enderror" id="password" name="password" required placeholder="••••••••">
                @error('password')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
                <div class="form-check mt-2">
                    <input type="checkbox" class="form-check-input" id="showPassword">
                    <label class="form-check-label text-secondary small" for="showPassword">Show password</label>
                </div>
            </div>

            

            <button type="submit" class="btn btn-primary w-100 fw-bold py-3 shadow-sm">
                Sign In to Workspace
            </button>
        </form>
    </div>

    <!-- jQuery 3.7.1 & Bootstrap 5.3.3 JS Bundle -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('showPassword')?.addEventListener('change', function () {
            const password = document.getElementById('password');
            password.type = this.checked ? 'text' : 'password';
        });
    </script>
    @include('partials.required-field-markers')
</body>
</html>
