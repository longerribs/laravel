<?php

require 'C:/xammp/htdocs/laravel/alphaconnect/vendor/autoload.php';
$app = require 'C:/xammp/htdocs/laravel/alphaconnect/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\AI\GeminiProvider;
use App\Services\AI\NvidiaProvider;

$question = 'In one sentence, what does ELARA help an ISP do? Reply with the token FAILOVER-OK at the start.';

$contents = [[
    'role' => 'user',
    'parts' => [['text' => $question]],
]];

$options = [
    'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 120],
    'timeout' => 30,
];

$out = ['question' => $question];

// 1. Primary Gemini model
$primaryModel = (string) config('services.gemini.model');
$t = microtime(true);
$r = $app->make(GeminiProvider::class)->generateContents($contents, array_merge($options, ['pinnedModel' => $primaryModel]));
$out['primary_model'] = [
    'provider' => 'gemini',
    'requested_model' => $primaryModel,
    'served_model' => $r['model'] ?? null,
    'completed' => $r['completed'] ?? null,
    'error' => $r['error'] ?? null,
    'text' => $r['text'] ?? null,
    'prompt_tokens' => $r['prompt_tokens'] ?? null,
    'completion_tokens' => $r['completion_tokens'] ?? null,
    'elapsed_ms' => (int) round((microtime(true) - $t) * 1000),
];

// 2. Fallback Gemini model alias
$fallbackModel = (string) ((config('services.gemini.fallback_models')[0] ?? 'gemini-flash-lite-latest'));
$t = microtime(true);
$r = $app->make(GeminiProvider::class)->generateContents($contents, array_merge($options, ['pinnedModel' => $fallbackModel]));
$out['fallback_model'] = [
    'provider' => 'gemini',
    'requested_model' => $fallbackModel,
    'served_model' => $r['model'] ?? null,
    'completed' => $r['completed'] ?? null,
    'error' => $r['error'] ?? null,
    'text' => $r['text'] ?? null,
    'prompt_tokens' => $r['prompt_tokens'] ?? null,
    'completion_tokens' => $r['completion_tokens'] ?? null,
    'elapsed_ms' => (int) round((microtime(true) - $t) * 1000),
];

// 3. Fallback provider (NVIDIA)
$nvidiaModel = (string) config('services.nvidia.model');
$t = microtime(true);
$r = $app->make(NvidiaProvider::class)->generateContents($contents, $options);
$out['fallback_provider'] = [
    'provider' => 'nvidia',
    'requested_model' => $nvidiaModel,
    'served_model' => $r['model'] ?? null,
    'completed' => $r['completed'] ?? null,
    'error' => $r['error'] ?? null,
    'text' => $r['text'] ?? null,
    'prompt_tokens' => $r['prompt_tokens'] ?? null,
    'completion_tokens' => $r['completion_tokens'] ?? null,
    'elapsed_ms' => (int) round((microtime(true) - $t) * 1000),
];

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
