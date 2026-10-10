<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Workspace Suspended - {{ $tenant->company_name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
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
            border-radius: 1.5rem;
            max-width: 560px;
            width: 100%;
        }
    </style>
</head>
<body>
    <div class="card shadow-lg p-5 text-center">
        <div class="rounded-circle bg-danger bg-opacity-10 text-danger d-inline-flex align-items-center justify-content-center mx-auto mb-4" style="width: 72px; height: 72px;">
            <i class="bi bi-slash-circle-fill fs-1"></i>
        </div>
        <h3 class="fw-bold text-white mb-2">Workspace Suspended</h3>
        <p class="text-secondary small mb-3">
            The workspace for <strong class="text-white">{{ $tenant->company_name }}</strong> has been temporarily suspended by the platform administrator.
        </p>
        <div class="alert alert-danger bg-danger bg-opacity-10 text-start border-0 text-danger-emphasis rounded-3 mb-4 small">
            <i class="bi bi-exclamation-triangle me-1"></i> Operational features and employee access have been locked. Please contact your system administrator to resolve this issue.
        </div>
        <div class="d-flex justify-content-center gap-2">
            <a href="mailto:admin@hrms.test" class="btn btn-outline-danger px-4 fw-semibold border rounded-3">
                <i class="bi bi-envelope me-1"></i> Contact Administrator
            </a>
        </div>
    </div>
</body>
</html>
