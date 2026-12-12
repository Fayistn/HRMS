<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

class TrustAttendanceProxies extends TrustProxies
{
    protected function setTrustedProxyIpAddresses(Request $request): void
    {
        // Read after configuration has booted. Never infer trust from a request host.
        $request->setTrustedProxies(config('attendance.trusted_proxies', []),
            Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT);
    }
}
