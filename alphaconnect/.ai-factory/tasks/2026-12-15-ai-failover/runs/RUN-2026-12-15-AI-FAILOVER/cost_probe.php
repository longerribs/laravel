<?php

require 'C:/xammp/htdocs/laravel/alphaconnect/vendor/autoload.php';
$app = require 'C:/xammp/htdocs/laravel/alphaconnect/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\AI\AiMeteredBillingService;
use App\Services\Licensing\FxRateService;

$fx = $app->make(FxRateService::class);
$fxData = $fx->getUsdToKesRate();

$billing = $app->make(AiMeteredBillingService::class);

$hops = [
    ['name' => 'primary_model',  'provider' => 'gemini', 'model' => 'gemini-3.5-flash-lite',                'prompt' => 26, 'completion' => 26],
    ['name' => 'fallback_model', 'provider' => 'gemini', 'model' => 'gemini-flash-lite-latest',             'prompt' => 26, 'completion' => 26],
    ['name' => 'fallback_provider', 'provider' => 'nvidia', 'model' => 'nvidia/nemotron-3.5-lightning-30b-a3b', 'prompt' => 44, 'completion' => 28],
];

$out = [
    'exchange_rate_source' => $fxData,
    'codebase_fallback_rate' => (float) config('ai.pricing.fallback_exchange_rate', 130.00),
    'licensing_fallback_rate' => (float) config('licensing.fx_fallback_rate', 129.50),
    'multiplier' => (float) config('ai.pricing.default_multiplier', 1.0),
    'hops' => [],
];

foreach ($hops as $h) {
    $cost = $billing->calculateCost($h['model'], $h['prompt'], $h['completion']);
    $out['hops'][] = [
        'name' => $h['name'],
        'provider' => $h['provider'],
        'model' => $h['model'],
        'prompt_tokens' => $h['prompt'],
        'completion_tokens' => $h['completion'],
        'cost_usd' => $cost['cost_usd'],
        'cost_kes' => $cost['cost_kes'],
        'exchange_rate_used' => $cost['exchange_rate'],
        'multiplier' => $cost['multiplier'],
    ];
}

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
