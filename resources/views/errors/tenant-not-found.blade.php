<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tenant Not Found - HRMS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #0f172a;
            color: #f8fafc;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }
        .card {
            background-color: #1e293b;
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 1.25rem;
        }
    </style>
</head>
<body>
    <div class="card shadow-lg p-5 text-center" style="max-width: 520px;">
        <div class="rounded-circle bg-danger bg-opacity-10 text-danger d-inline-flex align-items-center justify-content-center mx-auto mb-3" style="width: 64px; height: 64px;">
            <i class="bi bi-exclamation-triangle-fill fs-2"></i>
        </div>
        <h3 class="fw-bold text-white mb-2">Workspace Not Found</h3>
        <p class="text-secondary small mb-4">
            {{ $message ?? 'The tenant company workspace you are looking for does not exist or may have been suspended.' }}
        </p>
        <div>
            <a href="{{ route('landlord.login') }}" class="btn btn-primary px-4 fw-semibold">
                <i class="bi bi-shield-lock me-1"></i> Super Admin Console
            </a>
        </div>
    </div>
</body>
</html>
