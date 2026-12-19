<?php

return [
    /**
     * Conservative defaults for per-router RouterOS API connections.
     * Credentials and endpoints are stored per router, never in this file.
     */
    'timeout' => (int) env('ROUTEROS_TIMEOUT', 10),
    'socket_timeout' => (int) env('ROUTEROS_SOCKET_TIMEOUT', 30),
    'attempts' => (int) env('ROUTEROS_ATTEMPTS', 3),
    'delay' => (int) env('ROUTEROS_DELAY', 1),
    'poller_token' => env('ROUTEROS_POLLER_TOKEN', ''),
    'poller_interval_seconds' => (int) env('ROUTEROS_POLLER_INTERVAL', 60),
    'ssl_options' => [
        'verify_peer' => (bool) env('ROUTEROS_SSL_VERIFY_PEER', true),
        'verify_peer_name' => (bool) env('ROUTEROS_SSL_VERIFY_PEER_NAME', true),
        'allow_self_signed' => (bool) env('ROUTEROS_SSL_ALLOW_SELF_SIGNED', false),
    ],
];
