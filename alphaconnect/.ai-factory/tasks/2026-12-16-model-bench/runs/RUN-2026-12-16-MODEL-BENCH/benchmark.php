<?php

/**
 * RUN-2026-12-16-MODEL-BENCH
 * Same questions across 3 targets:
 *   1) Gemini primary  (gemini-3.5-flash-lite)
 *   2) Gemini fallback (gemini-flash-lite-latest)
 *   3) NVIDIA          (nvidia/nemotron-3.5-lightning-30b-a3b)
 *
 * Q1 = general Q&A with a deterministic numeric answer (pro-rata billing).
 * Q2 = tool calling; correct behaviour is selecting the sms_balance tool.
 *
 * Measures: accuracy, reliability, latency (ms), prompt/completion/total tokens.
 */

require 'C:/xammp/htdocs/laravel/alphaconnect/vendor/autoload.php';
$app = require 'C:/xammp/htdocs/laravel/alphaconnect/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\AI\GeminiProvider;
use App\Services\AI\NvidiaProvider;

$RUNS_PER_CELL = 5;

$targets = [
    [
        'key' => 'gemini_primary',
        'label' => 'Gemini primary',
        'provider' => 'gemini',
        'model' => (string) config('services.gemini.model'),
        'pinned' => true,
    ],
    [
        'key' => 'gemini_alias',
        'label' => 'Gemini fallback alias',
        'provider' => 'gemini',
        'model' => (string) ((config('services.gemini.fallback_models')[0] ?? 'gemini-flash-lite-latest')),
        'pinned' => true,
    ],
    [
        'key' => 'nvidia',
        'label' => 'NVIDIA',
        'provider' => 'nvidia',
        'model' => (string) config('services.nvidia.model'),
        'pinned' => false,
    ],
];

$questions = [
    [
        'key' => 'general',
        'prompt' => 'A subscriber pays KES 1,800 for a 30-day internet plan and uses 18 days. Using pro-rata for the days used, how many KES are owed for the 18 used days? Reply with the number only.',
        'expected_answer' => '1080',
        'expected_tool' => null,
    ],
    [
        'key' => 'tool',
        'prompt' => 'What is the current SMS balance? Use the available tool to answer.',
        'expected_answer' => null,
        'expected_tool' => 'sms_balance',
    ],
];

$tools = [
    [
        'name' => 'sms_balance',
        'description' => 'Get the current SMS credit balance for the tenant.',
        'parameters' => ['type' => 'object', 'properties' => new stdClass()],
    ],
    [
        'name' => 'subscriber_lookup',
        'description' => 'Look up a subscriber by phone number.',
        'parameters' => [
            'type' => 'object',
            'properties' => ['phone' => ['type' => 'string', 'description' => 'Phone number']],
            'required' => ['phone'],
        ],
    ],
    [
        'name' => 'ticket_create',
        'description' => 'Create a support ticket.',
        'parameters' => [
            'type' => 'object',
            'properties' => ['subject' => ['type' => 'string', 'description' => 'Ticket subject']],
            'required' => ['subject'],
        ],
    ],
];

$gemini = $app->make(GeminiProvider::class);
$nvidia = $app->make(NvidiaProvider::class);

$raw = [];
$summary = [];

foreach ($targets as $target) {
    $provider = $target['provider'] === 'gemini' ? $gemini : $nvidia;

    foreach ($questions as $question) {
        $cellSuccess = 0;
        $cellCorrect = 0;
        $latencies = [];
        $promptTokens = [];
        $completionTokens = [];
        $totalTokens = [];

        for ($run = 1; $run <= $RUNS_PER_CELL; $run++) {
            $contents = [['role' => 'user', 'parts' => [['text' => $question['prompt']]]]];
            $options = [
                'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 120],
                'timeout' => 40,
            ];
            if ($question['key'] === 'tool') {
                $options['tools'] = $tools;
                $options['toolConfig'] = ['mode' => 'AUTO'];
            }
            if ($target['provider'] === 'gemini' && $target['pinned']) {
                $options['pinnedModel'] = $target['model'];
            }

            $started = microtime(true);
            $error = null;
            try {
                $r = $provider->generateContents($contents, $options);
            } catch (\Throwable $e) {
                $r = [];
                $error = 'exception: '.$e->getMessage();
            }
            $elapsed = (int) round((microtime(true) - $started) * 1000);

            $completed = (bool) ($r['completed'] ?? false);
            $err = $r['error'] ?? $error;
            $success = $completed && $err === null;

            $text = trim((string) ($r['text'] ?? ''));
            $calls = array_map(
                fn ($c) => is_array($c) ? (string) ($c['name'] ?? '') : '',
                (array) ($r['function_calls'] ?? [])
            );

            $correct = false;
            if ($question['key'] === 'general') {
                $correct = (bool) preg_match('/\b'.preg_quote((string) $question['expected_answer'], '/').'\b/', $text);
            } else {
                $correct = in_array((string) $question['expected_tool'], $calls, true);
            }

            $pt = isset($r['prompt_tokens']) && is_numeric($r['prompt_tokens']) ? (int) $r['prompt_tokens'] : null;
            $ct = isset($r['completion_tokens']) && is_numeric($r['completion_tokens']) ? (int) $r['completion_tokens'] : null;
            $tt = isset($r['total_tokens']) && is_numeric($r['total_tokens']) ? (int) $r['total_tokens'] : ($pt !== null && $ct !== null ? $pt + $ct : null);

            if ($success) { $cellSuccess++; }
            if ($correct) { $cellCorrect++; }
            if ($pt !== null) { $promptTokens[] = $pt; }
            if ($ct !== null) { $completionTokens[] = $ct; }
            if ($tt !== null) { $totalTokens[] = $tt; }
            $latencies[] = $elapsed;

            $raw[] = [
                'target' => $target['key'],
                'provider' => $target['provider'],
                'model' => $target['model'],
                'question' => $question['key'],
                'run' => $run,
                'success' => $success,
                'correct' => $correct,
                'error' => $err,
                'completed' => $completed,
                'latency_ms' => $elapsed,
                'prompt_tokens' => $pt,
                'completion_tokens' => $ct,
                'total_tokens' => $tt,
                'function_calls' => $calls,
                'text' => mb_substr($text, 0, 200),
            ];

            usleep(250000);
        }

        $summary[$target['key']][$question['key']] = [
            'runs' => $RUNS_PER_CELL,
            'success' => $cellSuccess,
            'correct' => $cellCorrect,
            'accuracy_pct' => round(($cellCorrect / $RUNS_PER_CELL) * 100, 1),
            'reliability_pct' => round(($cellSuccess / $RUNS_PER_CELL) * 100, 1),
            'latency_ms' => $latencies,
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
        ];
    }
}

$payload = [
    'runId' => 'RUN-2026-12-16-MODEL-BENCH',
    'generatedAt' => date('c'),
    'runsPerCell' => $RUNS_PER_CELL,
    'targets' => $targets,
    'questions' => array_map(fn ($q) => ['key' => $q['key'], 'prompt' => $q['prompt'], 'expected_answer' => $q['expected_answer'], 'expected_tool' => $q['expected_tool']], $questions),
    'raw' => $raw,
    'summary' => $summary,
];

$outPath = __DIR__.'/benchmark-results.json';
file_put_contents($outPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

echo "Wrote {$outPath}\n";
echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
