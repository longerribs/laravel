<?php

/**
 * RUN-2026-12-16-MODEL-BENCH (clean re-run)
 * Re-runs the two cells that were contaminated/ambiguous in the first pass:
 *   - gemini_alias / tool   (4/5 provider_rate_limited = benchmark-induced 429)
 *   - gemini_primary / general (1 answer rendered "10\n80" instead of 1080)
 * Uses 7s spacing to stay under free-tier RPM.
 */

require 'C:/xammp/htdocs/laravel/alphaconnect/vendor/autoload.php';
$app = require 'C:/xammp/htdocs/laravel/alphaconnect/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\AI\GeminiProvider;

$RUNS = 5;
$gemini = $app->make(GeminiProvider::class);

$tools = [
    ['name' => 'sms_balance', 'description' => 'Get the current SMS credit balance for the tenant.', 'parameters' => ['type' => 'object', 'properties' => new stdClass()]],
    ['name' => 'subscriber_lookup', 'description' => 'Look up a subscriber by phone number.', 'parameters' => ['type' => 'object', 'properties' => ['phone' => ['type' => 'string']], 'required' => ['phone']]],
    ['name' => 'ticket_create', 'description' => 'Create a support ticket.', 'parameters' => ['type' => 'object', 'properties' => ['subject' => ['type' => 'string']], 'required' => ['subject']]],
];

$cells = [
    [
        'key' => 'gemini_primary_general',
        'model' => (string) config('services.gemini.model'),
        'prompt' => 'A subscriber pays KES 1,800 for a 30-day internet plan and uses 18 days. Using pro-rata for the days used, how many KES are owed for the 18 used days? Reply with the number only.',
        'expected_answer' => '1080',
        'expected_tool' => null,
        'tools' => null,
    ],
    [
        'key' => 'gemini_alias_tool',
        'model' => (string) ((config('services.gemini.fallback_models')[0] ?? 'gemini-flash-lite-latest')),
        'prompt' => 'What is the current SMS balance? Use the available tool to answer.',
        'expected_answer' => null,
        'expected_tool' => 'sms_balance',
        'tools' => $tools,
    ],
];

$out = ['runId' => 'RUN-2026-12-16-MODEL-BENCH-CLEAN', 'generatedAt' => date('c'), 'runsPerCell' => $RUNS, 'cells' => []];

sleep(15);

foreach ($cells as $cell) {
    $lat = []; $pt = []; $ct = []; $tt = []; $runs = [];
    $success = 0; $correct = 0;
    for ($i = 1; $i <= $RUNS; $i++) {
        $options = ['generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 120], 'timeout' => 40, 'pinnedModel' => $cell['model']];
        if ($cell['tools'] !== null) {
            $options['tools'] = $cell['tools'];
            $options['toolConfig'] = ['mode' => 'AUTO'];
        }
        $started = microtime(true);
        $error = null;
        try {
            $r = $gemini->generateContents([['role' => 'user', 'parts' => [['text' => $cell['prompt']]]]], $options);
        } catch (\Throwable $e) {
            $r = []; $error = 'exception: '.$e->getMessage();
        }
        $elapsed = (int) round((microtime(true) - $started) * 1000);
        $completed = (bool) ($r['completed'] ?? false);
        $err = $r['error'] ?? $error;
        $ok = $completed && $err === null;
        $text = trim((string) ($r['text'] ?? ''));
        $calls = array_map(fn ($c) => is_array($c) ? (string) ($c['name'] ?? '') : '', (array) ($r['function_calls'] ?? []));
        if ($cell['expected_answer'] !== null) {
            $strict = (bool) preg_match('/\b'.preg_quote($cell['expected_answer'], '/').'\b/', $text);
            $squashed = str_replace(' ', '', preg_replace('/\s+/', ' ', $text));
            $lenient = str_contains($squashed, $cell['expected_answer']);
            $isCorrect = $strict;
        } else {
            $strict = in_array((string) $cell['expected_tool'], $calls, true);
            $lenient = $strict;
            $isCorrect = $strict;
        }
        if ($ok) $success++;
        if ($isCorrect) $correct++;
        if (isset($r['prompt_tokens']) && is_numeric($r['prompt_tokens'])) $pt[] = (int) $r['prompt_tokens'];
        if (isset($r['completion_tokens']) && is_numeric($r['completion_tokens'])) $ct[] = (int) $r['completion_tokens'];
        if (isset($r['total_tokens']) && is_numeric($r['total_tokens'])) $tt[] = (int) $r['total_tokens'];
        $lat[] = $elapsed;
        $runs[] = ['run' => $i, 'success' => $ok, 'correct' => $isCorrect, 'strict_correct' => $strict, 'lenient_correct' => $lenient, 'error' => $err, 'latency_ms' => $elapsed, 'prompt_tokens' => $pt ? end($pt) : null, 'completion_tokens' => $ct ? end($ct) : null, 'total_tokens' => $tt ? end($tt) : null, 'function_calls' => $calls, 'text' => mb_substr($text, 0, 200)];
        usleep(7000000);
    }
    $out['cells'][$cell['key']] = [
        'model' => $cell['model'],
        'runs' => $RUNS,
        'success' => $success,
        'correct' => $correct,
        'accuracy_pct' => round(($correct / $RUNS) * 100, 1),
        'reliability_pct' => round(($success / $RUNS) * 100, 1),
        'latency_ms' => $lat,
        'prompt_tokens' => $pt,
        'completion_tokens' => $ct,
        'total_tokens' => $tt,
        'detail' => $runs,
    ];
}

$path = __DIR__.'/benchmark-repairs.json';
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo "Wrote {$path}\n";
echo json_encode($out['cells'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
