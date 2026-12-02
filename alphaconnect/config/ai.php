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

        'models' => [
            'gemini-2.5-flash-lite' => [
                'input_per_million_usd' => 0.10,
                'output_per_million_usd' => 0.40,
            ],
            'gemini-3.5-flash-lite' => [
                'input_per_million_usd' => 0.30,
                'output_per_million_usd' => 2.50,
            ],
        ],
    ],
];
