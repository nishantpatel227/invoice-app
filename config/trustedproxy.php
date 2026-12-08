<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Proxies allowed to tell the app the visitor's address and that the page
    | is on https (X-Forwarded-* headers): "*" for the one in front of the app,
    | or a comma-separated list of IPs or ranges. Needed behind a tunnel
    | (herd share, Tailscale Serve, Cloudflare Tunnel) or a load balancer.
    | Leave empty when visitors reach the app directly: trusting a proxy that
    | isn't there lets anyone fake their address and get round rate limits.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
