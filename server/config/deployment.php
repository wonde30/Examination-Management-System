<?php

return [
    // IP addresses/CIDRs of actual controlled TLS proxies only. Empty for direct TLS/FastCGI.
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', env('TRUSTED_PROXIES', ''))), fn ($ip) => $ip !== '')),
];
