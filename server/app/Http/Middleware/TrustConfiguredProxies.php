<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\ProxyAddresses;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

final class TrustConfiguredProxies extends TrustProxies
{
    // The trusted edge must overwrite these headers. Forwarded Host/Prefix are deliberately ignored.
    protected $headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT;

    protected function setTrustedProxyIpAddresses(Request $request): void
    {
        $configured = config('deployment.trusted_proxies', []);
        // Invalid configuration fails closed, and readiness reports it. No cloud/provider catch-all.
        $valid = is_array($configured) && array_all($configured, ProxyAddresses::valid(...));
        $this->setTrustedProxyIpAddressesToSpecificIps($request, $valid ? $configured : []);
    }
}
