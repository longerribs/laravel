<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'mpesa' => [
        'env' => env('MPESA_ENV', 'production'),
        'consumer_key' => env('MPESA_CONSUMER_KEY', ''),
        'consumer_secret' => env('MPESA_CONSUMER_SECRET', ''),
        'shortcode' => env('MPESA_SHORTCODE', ''),
        'till_number' => env('MPESA_TILL_NUMBER', ''),
        'business_shortcode' => env('MPESA_BUSINESS_SHORTCODE', env('MPESA_SHORTCODE', '')),
        'transaction_type' => env('MPESA_TRANSACTION_TYPE', 'CustomerBuyGoodsOnline'),
        'passkey' => env('MPESA_PASSKEY', ''),
        'ca_bundle' => env('MPESA_CA_BUNDLE', 'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt'),
        'auth_url' => env('MPESA_AUTH_URL', 'https://api.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials'),
        'stk_push_url' => env('MPESA_STK_PUSH_URL', 'https://api.safaricom.co.ke/mpesa/stkpush/v1/processrequest'),
        'stk_query_url' => env('MPESA_STK_QUERY_URL', 'https://api.safaricom.co.ke/mpesa/stkpushquery/v1/query'),
        'callback_url' => env('MPESA_CALLBACK_URL', ''),
        'callback_secret' => env('MPESA_CALLBACK_SECRET', ''),
        'sms_topup_callback_url' => env('SMS_TOPUP_CALLBACK_URL', ''),
        'sms_topup_callback_secret' => env('SMS_TOPUP_CALLBACK_SECRET', ''),
        'callback_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'MPESA_CALLBACK_IPS',
            env('APP_ENV', 'production') === 'production'
                ? '196.201.214.200,196.201.214.206,196.201.214.207,196.201.214.208,196.201.213.114,196.201.213.44,196.201.212.127,196.201.212.129,196.201.212.136,196.201.212.138,196.201.212.69,196.201.212.74'
                : ''
        ))))),
    ],

    'talksasa' => [
        'url' => env('TALKSASA_URL', 'https://bulksms.talksasa.com/api/v3/sms/send'),
        'api_key' => env('TALKSASA_API_KEY'),
        'sender_id' => env('TALKSASA_DEFAULT_SENDER_ID', env('TALKSASA_SENDER_ID', 'TALKSASA')),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'ca_bundle' => env('GEMINI_CA_BUNDLE', env('MPESA_CA_BUNDLE', 'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt')),
        'fallback_models' => array_values(array_filter(array_map('trim', explode(',', env('GEMINI_FALLBACK_MODELS', 'gemini-flash-lite-latest'))))),
        'max_output_tokens' => (int) env('GEMINI_MAX_OUTPUT_TOKENS', 350),
        'agent_timeout_seconds' => (int) env('GEMINI_AGENT_TIMEOUT_SECONDS', 20),
    ],

    'nvidia' => [
        'api_key' => env('NVIDIA_API_KEY'),
        'base_url' => rtrim((string) env('NVIDIA_BASE_URL', 'https://integrate.api.nvidia.com/v1'), '/'),
        'model' => env('NVIDIA_MODEL', 'nvidia/nemotron-3.5-lightning-30b-a3b'),
        'ca_bundle' => env('NVIDIA_CA_BUNDLE', env('GEMINI_CA_BUNDLE', env('MPESA_CA_BUNDLE', 'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt'))),
        'max_output_tokens' => (int) env('NVIDIA_MAX_OUTPUT_TOKENS', 350),
        'agent_timeout_seconds' => (int) env('NVIDIA_AGENT_TIMEOUT_SECONDS', 20),
        'enable_thinking' => (bool) env('NVIDIA_ENABLE_THINKING', false),
    ],

];
