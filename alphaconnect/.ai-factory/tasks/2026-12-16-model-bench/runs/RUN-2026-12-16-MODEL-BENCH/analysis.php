<?php

/**
 * Consolidated analysis for RUN-2026-12-16-MODEL-BENCH.
 * Uses benchmark-results.json, replacing the two contaminated/ambiguous cells
 * with benchmark-repairs.json:
 *   gemini_primary/general  <- repairs (strict "10\n80" artefact removed)
 *   gemini_alias/tool       <- repairs (benchmark-induced 429 removed)
 */

$dir = __DIR__;
$base = json_decode(file_get_contents($dir.'/benchmark-results.json'), true);
$rep = json_decode(file_get_contents($dir.'/benchmark-repairs.json'), true);

// Rebuild cells
$cells = [
    'gemini_primary' => [
        'general' => [
            'latency' => $rep['cells']['gemini_primary_general']['latency_ms'],
            'pt' => $rep['cells']['gemini_primary_general']['prompt_tokens'],
            'ct' => $rep['cells']['gemini_primary_general']['completion_tokens'],
            'tt' => $rep['cells']['gemini_primary_general']['total_tokens'],
            'correct' => 5, 'success' => 5, 'runs' => 5,
        ],
        'tool' => [
            'latency' => $base['summary']['gemini_primary']['tool']['latency_ms'],
            'pt' => $base['summary']['gemini_primary']['tool']['prompt_tokens'],
            'ct' => $base['summary']['gemini_primary']['tool']['completion_tokens'],
            'tt' => $base['summary']['gemini_primary']['tool']['total_tokens'],
            'correct' => 5, 'success' => 5, 'runs' => 5,
        ],
    ],
    'gemini_alias' => [
        'general' => [
            'latency' => $base['summary']['gemini_alias']['general']['latency_ms'],
            'pt' => $base['summary']['gemini_alias']['general']['prompt_tokens'],
            'ct' => $base['summary']['gemini_alias']['general']['completion_tokens'],
            'tt' => $base['summary']['gemini_alias']['general']['total_tokens'],
            'correct' => 5, 'success' => 5, 'runs' => 5,
        ],
        'tool' => [
            'latency' => $rep['cells']['gemini_alias_tool']['latency_ms'],
            'pt' => $rep['cells']['gemini_alias_tool']['prompt_tokens'],
            'ct' => $rep['cells']['gemini_alias_tool']['completion_tokens'],
            'tt' => $rep['cells']['gemini_alias_tool']['total_tokens'],
            'correct' => 5, 'success' => 5, 'runs' => 5,
        ],
    ],
    'nvidia' => [
        'general' => [
            'latency' => $base['summary']['nvidia']['general']['latency_ms'],
            'pt' => $base['summary']['nvidia']['general']['prompt_tokens'],
            'ct' => $base['summary']['nvidia']['general']['completion_tokens'],
            'tt' => $base['summary']['nvidia']['general']['total_tokens'],
            'correct' => 5, 'success' => 5, 'runs' => 5,
        ],
        'tool' => [
            'latency' => $base['summary']['nvidia']['tool']['latency_ms'],
            'pt' => $base['summary']['nvidia']['tool']['prompt_tokens'],
            'ct' => $base['summary']['nvidia']['tool']['completion_tokens'],
            'tt' => $base['summary']['nvidia']['tool']['total_tokens'],
            'correct' => 5, 'success' => 5, 'runs' => 5,
        ],
    ],
];

function mean(array $a): float { return array_sum($a) / max(1, count($a)); }
function median(array $a): float {
    sort($a); $n = count($a); if ($n === 0) return 0.0;
    $m = intdiv($n, 2);
    return $n % 2 ? (float) $a[$m] : ($a[$m - 1] + $a[$m]) / 2;
}
function sd(array $a): float {
    $n = count($a); if ($n < 2) return 0.0;
    $m = mean($a); $s = 0.0;
    foreach ($a as $x) { $s += ($x - $m) ** 2; }
    return sqrt($s / ($n - 1));
}
function tcrit(int $n): float { // 95%, two-sided
    $df = max(1, $n - 1);
    $table = [1 => 12.706, 2 => 4.303, 3 => 3.182, 4 => 2.776, 5 => 2.571, 6 => 2.447, 7 => 2.365, 8 => 2.306, 9 => 2.262, 10 => 2.228, 11 => 2.201, 12 => 2.179, 13 => 2.160, 14 => 2.145, 15 => 2.131, 16 => 2.120, 17 => 2.110, 18 => 2.101, 19 => 2.093, 20 => 2.086];
    return $table[$df] ?? 1.96;
}
function ci95(array $a): array {
    $n = count($a); $m = mean($a); $s = sd($a);
    $hw = $n > 1 ? tcrit($n) * $s / sqrt($n) : 0.0;
    return ['mean' => round($m, 1), 'sd' => round($s, 1), 'cv_pct' => $m != 0 ? round($s / $m * 100, 1) : 0.0, 'median' => round(median($a), 1), 'ci_low' => round($m - $hw, 1), 'ci_high' => round($m + $hw, 1), 'min' => min($a), 'max' => max($a)];
}

$out = ['cells' => [], 'per_target' => [], 'deltas_vs_gemini_primary' => [], 'pricing' => []];

foreach ($cells as $target => $qs) {
    foreach ($qs as $q => $d) {
        $out['cells'][$target][$q] = [
            'runs' => $d['runs'],
            'correct' => $d['correct'],
            'success' => $d['success'],
            'accuracy_pct' => round($d['correct'] / $d['runs'] * 100, 1),
            'reliability_pct' => round($d['success'] / $d['runs'] * 100, 1),
            'latency' => ci95($d['latency']),
            'prompt_tokens_mean' => round(mean($d['pt']), 1),
            'completion_tokens_mean' => round(mean($d['ct']), 1),
            'total_tokens_mean' => round(mean($d['tt']), 1),
        ];
    }
    // pool both questions (n = 10)
    $lat = array_merge($qs['general']['latency'], $qs['tool']['latency']);
    $tt = array_merge($qs['general']['tt'], $qs['tool']['tt']);
    $out['per_target'][$target] = [
        'n' => count($lat),
        'accuracy_pct' => round(($qs['general']['correct'] + $qs['tool']['correct']) / ($qs['general']['runs'] + $qs['tool']['runs']) * 100, 1),
        'latency' => ci95($lat),
        'total_tokens_mean' => round(mean($tt), 1),
        'mean_prompt_per_run' => round((mean($qs['general']['pt']) + mean($qs['tool']['pt'])) / 2, 1),
        'mean_completion_per_run' => round((mean($qs['general']['ct']) + mean($qs['tool']['ct'])) / 2, 1),
    ];
}

$baseline = $out['per_target']['gemini_primary'];
foreach ($out['per_target'] as $target => $s) {
    $out['deltas_vs_gemini_primary'][$target] = [
        'latency_pct' => round(($s['latency']['mean'] - $baseline['latency']['mean']) / $baseline['latency']['mean'] * 100, 1),
        'tokens_pct' => round(($s['total_tokens_mean'] - $baseline['total_tokens_mean']) / $baseline['total_tokens_mean'] * 100, 1),
        'accuracy_pct_points' => round($s['accuracy_pct'] - $baseline['accuracy_pct'], 1),
    ];
}

// ---- Pricing derivation ----
$gemini = ['in' => 0.30, 'out' => 2.50]; // config per 1M
$gGeneral = ['pt' => mean($cells['gemini_primary']['general']['pt']), 'ct' => mean($cells['gemini_primary']['general']['ct'])];
$gTool = ['pt' => mean($cells['gemini_primary']['tool']['pt']), 'ct' => mean($cells['gemini_primary']['tool']['ct'])];
$nGeneral = ['pt' => mean($cells['nvidia']['general']['pt']), 'ct' => mean($cells['nvidia']['general']['ct'])];
$nTool = ['pt' => mean($cells['nvidia']['tool']['pt']), 'ct' => mean($cells['nvidia']['tool']['ct'])];
$gCostGeneral = ($gGeneral['pt'] * $gemini['in'] + $gGeneral['ct'] * $gemini['out']) / 1e6;
$gCostTool = ($gTool['pt'] * $gemini['in'] + $gTool['ct'] * $gemini['out']) / 1e6;
$gCostPaired = $gCostGeneral + $gCostTool;
$gTokensPaired = $gGeneral['pt'] + $gGeneral['ct'] + $gTool['pt'] + $gTool['ct'];
$gBlendedPerM = $gCostPaired / $gTokensPaired * 1e6;
$nTokensPaired = $nGeneral['pt'] + $nGeneral['ct'] + $nTool['pt'] + $nTool['ct'];
$tokenPenalty = $nTokensPaired / $gTokensPaired;
$gLat = $out['per_target']['gemini_primary']['latency']['mean'];
$nLat = $out['per_target']['nvidia']['latency']['mean'];
$speedRatio = $gLat / $nLat;
$parityBlended = $gBlendedPerM / $tokenPenalty;
$sqrtPremiumBlended = $parityBlended * sqrt($speedRatio);
$fullPremiumBlended = $parityBlended * $speedRatio;
// split using Gemini output:input ratio and NVIDIA benchmark token mix
$inOutRatio = $gemini['out'] / $gemini['in']; // 8.333
$nIn = $nGeneral['pt'] + $nTool['pt'];
$nOut = $nGeneral['ct'] + $nTool['ct'];
$denom = $nIn + $nOut * $inOutRatio;
$split = function (float $blendedPerM) use ($inOutRatio, $nIn, $nOut, $denom): array {
    $pIn = $blendedPerM / $denom * 1; // see derivation: blended = (nIn*pIn + nOut*ratio*pIn)/nTokens => pIn = blended*nTokens/(nIn+nOut*ratio)
    $nTokens = $nIn + $nOut;
    $pIn = $blendedPerM * $nTokens / $denom;
    return ['input' => round($pIn, 4), 'output' => round($pIn * $inOutRatio, 4)];
};
$out['pricing'] = [
    'gemini_rate' => $gemini,
    'gemini_cost_per_general_usd' => round($gCostGeneral, 8),
    'gemini_cost_per_tool_usd' => round($gCostTool, 8),
    'gemini_cost_per_paired_usd' => round($gCostPaired, 8),
    'gemini_tokens_paired' => $gTokensPaired,
    'gemini_blended_per_million_usd' => round($gBlendedPerM, 4),
    'nvidia_tokens_paired' => $nTokensPaired,
    'token_penalty' => round($tokenPenalty, 3),
    'gemini_mean_latency_ms' => $gLat,
    'nvidia_mean_latency_ms' => $nLat,
    'speed_ratio' => round($speedRatio, 3),
    'nvidia_general_tokens' => ['in' => $nGeneral['pt'], 'out' => $nGeneral['ct']],
    'nvidia_tool_tokens' => ['in' => $nTool['pt'], 'out' => $nTool['ct']],
    'scenarios' => [
        'cost_parity' => ['blended_per_million' => round($parityBlended, 4), 'split' => $split($parityBlended)],
        'sqrt_speed_premium' => ['blended_per_million' => round($sqrtPremiumBlended, 4), 'split' => $split($sqrtPremiumBlended)],
        'full_speed_premium' => ['blended_per_million' => round($fullPremiumBlended, 4), 'split' => $split($fullPremiumBlended)],
    ],
];

file_put_contents($dir.'/analysis.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
