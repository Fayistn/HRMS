<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Workspace Pending Approval</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <main class="container min-vh-100 d-flex align-items-center justify-content-center py-5">
        <section class="card border-0 shadow-sm rounded-4 text-center" style="max-width: 560px;">
            <div class="card-body p-5">
                <div class="fs-1 text-warning mb-3" aria-hidden="true">&#9203;</div>
                <h1 class="h3 fw-bold">Workspace awaiting approval</h1>
                <p class="text-muted mb-0">
                    {{ $tenant->company_name }} has been registered, but its isolated workspace is not active yet.
                    Please contact the platform administrator.
                </p>
            </div>
        </section>
    </main>
</body>
</html>
