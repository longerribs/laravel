<?php

return [
    'cumulative_packages_enabled' => (bool) env('HOTSPOT_CUMULATIVE_PACKAGES_ENABLED', false),
    'radius_authorization_token' => env('HOTSPOT_RADIUS_AUTHORIZATION_TOKEN', ''),
    'radius_authorization_reservation_ttl_seconds' => (int) env('HOTSPOT_RADIUS_AUTHORIZATION_RESERVATION_TTL_SECONDS', 120),
    'radius_authorization_query_timeout_ms' => (int) env('HOTSPOT_RADIUS_AUTHORIZATION_QUERY_TIMEOUT_MS', 1000),
];
