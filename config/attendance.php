<?php

declare(strict_types=1);

return [
    // Comma-separated addresses/CIDRs for infrastructure controlled by the operator.
    // Empty means forwarded client-IP headers from callers are not trusted.
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('ATTENDANCE_TRUSTED_PROXIES', ''))))),
];
