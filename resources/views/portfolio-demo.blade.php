<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>HRMS demo accounts</title>
    <style>
        body { margin: 3rem auto; padding: 0 1rem; max-width: 48rem; color: #172433;
            background: #f7f9fc; font: 1rem/1.6 system-ui, sans-serif; }
        main { background: white; padding: 1.5rem; border: 1px solid #dce4ed; border-radius: .75rem; }
        a { color: #184e9e; } code { overflow-wrap: anywhere; }
    </style>
</head>
<body>
<main>
    <h1>HRMS demo accounts</h1>
    <p>These fictional accounts are for a local portfolio demonstration.</p>
    <p>Password for all demo accounts: <code>{{ config('portfolio.password') }}</code></p>
    <ul>
        <li><a href="{{ route('landlord.login') }}">Platform administrator</a> — <code>admin@hrms.test</code></li>
        <li><a href="{{ request()->getScheme() }}://demo.{{ config('tenancy.base_domain') }}:{{ request()->getPort() }}/login">Company administrator</a> — <code>company@example.test</code></li>
    </ul>
</main>
</body>
</html>
