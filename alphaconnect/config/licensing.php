<?php

return [
    /*
    |--------------------------------------------------------------------------
    | SaaS Platform Licensing Configuration
    |--------------------------------------------------------------------------
    |
    | Base subscription fee, trial periods, and billing cycle configurations.
    | Zero values are hardcoded in application logic.
    |
    */

    'base_price_usd' => (float) env('PLATFORM_LICENSE_PRICE_USD', 4.00),

    'trial_days' => (int) env('PLATFORM_TRIAL_DAYS', 14),

    'billing_cycle_days' => (int) env('PLATFORM_BILLING_CYCLE_DAYS', 30),

    'invoice_lead_days' => (int) env('PLATFORM_INVOICE_LEAD_DAYS', 5),

    'fx_api_url' => env('FX_RATE_API_URL', 'https://open.er-api.com/v6/latest/USD'),

    'fx_fallback_rate' => (float) env('FX_FALLBACK_RATE_USD_KES', 129.50),

    'fx_cache_ttl' => (int) env('FX_RATE_CACHE_TTL', 3600), // 1 hour

    'company' => [
        'name' => env('APP_NAME', 'AlphaConnect Systems'),
        'email' => env('MAIL_FROM_ADDRESS', 'billing@alphaconnect.co.ke'),
        'phone' => env('BILLING_CONTACT_PHONE', '+254 700 000 000'),
        'address' => 'Nairobi, Kenya',
        'paybill' => env('MPESA_PAYBILL_NUMBER', '522522'),
        'bank_details' => 'KCB Bank Kenya - Acc: 1298765432',
    ],

    'services' => [
        'carrier_transport' => [
            'name' => 'Carrier Transport — ADSS',
            'amount_kes' => 0.00,
        ],
        'service_fee' => [
            'name' => 'Platform Service Fee',
            'amount_kes' => 0.00,
        ],
        'customer_support' => [
            'name' => 'Dedicated Customer Support',
            'amount_kes' => 0.00,
        ],
        'software_update' => [
            'name' => 'Software Patching & Core Engine Updates',
            'amount_kes' => 0.00,
        ],
        'elara_ai' => [
            'name' => 'ELARA AI Copilot (20 Free Tier Credits / Metered)',
            'amount_kes' => 0.00,
        ],
    ],
];
