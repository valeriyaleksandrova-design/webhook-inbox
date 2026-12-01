<?php

return [
    // Protects the dashboard with HTTP basic auth when a password is set.
    // Webhook receive URLs (/hooks/*) stay public so senders can reach them.
    'dashboard_user' => env('DASHBOARD_USER', 'admin'),
    'dashboard_password' => env('DASHBOARD_PASSWORD'),

    // Seconds to wait before each retry of a failed forward (attempt 2, 3, 4...).
    'backoff' => [10, 30, 90],

    // Per-attempt HTTP timeout when forwarding, in seconds.
    'forward_timeout' => 15,

    // Incoming headers that are never stored.
    'redacted_headers' => ['authorization', 'cookie', 'x-signature', 'proxy-authorization'],
];
