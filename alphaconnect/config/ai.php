<?php

return [
    'monthly_message_limit' => (int) env('AI_MONTHLY_MESSAGE_LIMIT', 20),
    'message_retention_days' => (int) env('AI_MESSAGE_RETENTION_DAYS', 90),

    'rate_limits' => [
        'chat_per_minute' => (int) env('AI_CHAT_RATE_LIMIT_PER_MINUTE', 10),
        'chat_tenant_per_minute' => (int) env('AI_CHAT_TENANT_RATE_LIMIT_PER_MINUTE', 120),
        'suggestions_per_minute' => (int) env('AI_SUGGESTIONS_RATE_LIMIT_PER_MINUTE', 5),
        'suggestions_tenant_per_minute' => (int) env('AI_SUGGESTIONS_TENANT_RATE_LIMIT_PER_MINUTE', 60),
    ],

    'pricing' => [
        'default_multiplier' => (float) env('AI_PRICING_MULTIPLIER', 1.0000),
        'default_budget_ceiling_kes' => (float) env('AI_DEFAULT_BUDGET_CEILING_KES', 2000.00),
        'default_free_tier_credits' => (int) env('AI_DEFAULT_FREE_TIER_CREDITS', 20),
        'fallback_exchange_rate' => (float) env('AI_FALLBACK_EXCHANGE_RATE', 130.00),
        'max_prompt_tokens' => (int) env('AI_MAX_PROMPT_TOKENS', 100000),
        'reservation_max_exchange_rate' => (float) env('AI_RESERVATION_MAX_FX', 500.0),

        'models' => [
            'gemini-2.5-flash-lite' => [
                'input_per_million_usd' => 0.10,
                'output_per_million_usd' => 0.40,
            ],
            'gemini-3.5-flash-lite' => [
                'input_per_million_usd' => 0.30,
                'output_per_million_usd' => 2.50,
            ],
            'nvidia/nemotron-3.5-lightning-30b-a3b' => [
                'input_per_million_usd' => 0.19,
                'output_per_million_usd' => 1.55,
            ],
        ],
    ],

    'routing' => [
        'primary_provider' => env('AI_PRIMARY_PROVIDER', 'gemini'),
        'fallback_provider' => env('AI_FALLBACK_PROVIDER', 'nvidia'),
    ],

    'tools' => [
        'enabled' => (bool) env('AI_TOOLS_ENABLED', false),
        'phase' => env('AI_TOOLS_PHASE', 'a'),
        'tenant_allowlist' => array_values(array_filter(array_map('intval', explode(',', (string) env('AI_TOOLS_TENANT_ALLOWLIST', ''))))),
        'max_rounds' => (int) env('AI_TOOLS_MAX_ROUNDS', 2),
        'max_provider_calls' => (int) env('AI_TOOLS_MAX_PROVIDER_CALLS', 4),
        'max_calls_per_turn' => (int) env('AI_TOOLS_MAX_CALLS_PER_TURN', 3),
        'max_total_calls' => (int) env('AI_TOOLS_MAX_TOTAL_CALLS', 6),
        'max_rows' => (int) env('AI_TOOLS_MAX_ROWS', 25),
        'result_max_bytes' => (int) env('AI_TOOLS_RESULT_MAX_BYTES', 12000),
        'deadline_seconds' => (int) env('AI_TOOLS_DEADLINE_SECONDS', 45),
        'turn_timeout_seconds' => (int) env('AI_TOOLS_TURN_TIMEOUT_SECONDS', 20),
        'live_router_calls' => (bool) env('AI_TOOLS_LIVE_ROUTER_CALLS', false),
        'r4_enabled' => (bool) env('AI_TOOLS_R4_ENABLED', false),
        'max_sms_recipients' => (int) env('AI_TOOLS_MAX_SMS_RECIPIENTS', 100),
        'max_vouchers_per_run' => (int) env('AI_TOOLS_MAX_VOUCHERS_PER_RUN', 50),
        'include_docs' => (bool) env('AI_TOOLS_INCLUDE_DOCS', true),
        'docs_max_chars' => (int) env('AI_TOOLS_DOCS_MAX_CHARS', 4000),
        'docs_max_documents' => (int) env('AI_TOOLS_DOCS_MAX_DOCUMENTS', 3),
        'max_output_tokens' => (int) env('AI_TOOLS_MAX_OUTPUT_TOKENS', 600),
    ],
];
