<?php

$rawProxies = trim((string) env('TRUSTED_PROXIES', ''));

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Reverse Proxies
    |--------------------------------------------------------------------------
    |
    | Leave empty when the application is directly exposed to prevent clients
    | from spoofing X-Forwarded-* headers. Set to "*" or a comma-separated list
    | of proxy IPs/CIDRs when running behind a reverse proxy, CDN, or load
    | balancer (e.g., Cloudflare, Render, Koyeb, Nginx).
    |
    */
    'proxies' => $rawProxies === '' ? null : $rawProxies,
];
