<?php

namespace App\Services\AI;

use App\Models\AiTenantMonthlyUsage;
use App\Models\Tenant;
use App\Services\Licensing\FxRateService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AiMeteredBillingService
{
    public function __construct(
        protected ?FxRateService $fxRateService = null
    ) {}

    public function getBillingStatus(Tenant $tenant, ?string $monthKey = null): array
    {
        $monthKey = $monthKey ?: Carbon::now()->format('Y-m');
        $usage = $this->getOrCreateUsageRow($tenant, $monthKey);

        $freeCreditsTotal = max(0, (int) ($tenant->ai_free_tier_credits ?? config('ai.pricing.default_free_tier_credits', 20)));
        $freeCreditsUsed = (int) $usage->free_credits_used;
        $freeCreditsRemaining = max(0, $freeCreditsTotal - $freeCreditsUsed);
        $isFreeTier = $freeCreditsUsed < $freeCreditsTotal;

        $budgetCpKes = (float) ($tenant->ai_monthly_budget_ceiling_kes ?? config('ai.pricing.default_budget_ceiling_kes', 2000.00));
        $totalCostKes = (float) $usage->total_cost_kes;
        $budgetConsumedPercent = $budgetCpKes > 0 ? round(($totalCostKes / $budgetCpKes) * 100, 1) : 0.0;

        $freeTier80Percent = $isFreeTier && ($freeCreditsUsed >= (int) floor($freeCreditsTotal * 0.8));
        $budget80Percent = ! $isFreeTier && ($totalCostKes >= ($budgetCpKes * 0.8));
        $budgetExceeded = ! $isFreeTier && ($totalCostKes >= $budgetCpKes);

        $meteredEnabled = (bool) ($tenant->ai_metered_billing_enabled ?? true);
        $canPrompt = $isFreeTier || ($meteredEnabled && ! $budgetExceeded);

        return [
            'tier' => $isFreeTier ? 'free' : 'metered',
            'free_tier' => [
                'total_credits' => $freeCreditsTotal,
                'credits_used' => $freeCreditsUsed,
                'credits_remaining' => $freeCreditsRemaining,
                'warning_80_percent' => $freeTier80Percent,
            ],
            'metered' => [
                'enabled' => $meteredEnabled,
                'queries_count' => (int) $usage->metered_queries_count,
                'prompt_tokens' => (int) $usage->prompt_tokens,
                'completion_tokens' => (int) $usage->completion_tokens,
                'total_tokens' => (int) $usage->total_tokens,
                'total_cost_usd' => (float) $usage->total_cost_usd,
                'total_cost_kes' => $totalCostKes,
                'budget_ceiling_kes' => $budgetCpKes,
                'budget_consumed_percent' => $budgetConsumedPercent,
                'warning_80_percent' => $budget80Percent,
                'budget_exceeded' => $budgetExceeded,
            ],
            'pricing' => [
                'multiplier' => (float) ($tenant->ai_pricing_multiplier ?? 1.0000),
            ],
            'can_prompt' => $canPrompt,
            'reset_at' => Carbon::now()->endOfMonth()->toIso8601String(),
        ];
    }

    public function canPrompt(Tenant $tenant): bool
    {
        $status = $this->getBillingStatus($tenant);

        return (bool) $status['can_prompt'];
    }

    public function calculateCost(string $model, int $promptTokens, int $completionTokens, float $multiplier = 1.0000, ?float $exchangeRate = null): array
    {
        $modelRates = config("ai.pricing.models.{$model}")
            ?? config('ai.pricing.models.gemini-3.5-flash-lite')
            ?? ['input_per_million_usd' => 0.30, 'output_per_million_usd' => 2.50];

        $inputCostUsd = ($promptTokens / 1_000_000) * (float) $modelRates['input_per_million_usd'];
        $outputCostUsd = ($completionTokens / 1_000_000) * (float) $modelRates['output_per_million_usd'];
        $totalCostUsd = $inputCostUsd + $outputCostUsd;

        $rate = $exchangeRate ?: $this->resolveExchangeRate();
        $totalCostKes = round($totalCostUsd * $rate * $multiplier, 2);

        return [
            'cost_usd' => round($totalCostUsd, 6),
            'cost_kes' => $totalCostKes,
            'exchange_rate' => $rate,
            'multiplier' => $multiplier,
        ];
    }

    public function recordUsage(Tenant $tenant, int $promptTokens, int $completionTokens, string $model): array
    {
        $monthKey = Carbon::now()->format('Y-m');

        return DB::transaction(function () use ($tenant, $monthKey, $promptTokens, $completionTokens, $model): array {
            $usage = AiTenantMonthlyUsage::where('tenant_id', $tenant->id)
                ->where('month_key', $monthKey)
                ->lockForUpdate()
                ->first();

            if (! $usage) {
                $usage = AiTenantMonthlyUsage::create([
                    'tenant_id' => $tenant->id,
                    'month_key' => $monthKey,
                ]);
            }

            $freeLimit = max(0, (int) ($tenant->ai_free_tier_credits ?? config('ai.pricing.default_free_tier_credits', 20)));
            $isFreeTier = $usage->free_credits_used < $freeLimit;

            if ($isFreeTier) {
                $usage->free_credits_used += 1;
                $costDetails = [
                    'cost_usd' => 0.0,
                    'cost_kes' => 0.0,
                    'exchange_rate' => 1.0,
                    'multiplier' => 1.0,
                ];
            } else {
                $multiplier = (float) ($tenant->ai_pricing_multiplier ?? 1.0000);
                $costDetails = $this->calculateCost($model, $promptTokens, $completionTokens, $multiplier);

                $usage->metered_queries_count += 1;
                $usage->prompt_tokens += $promptTokens;
                $usage->completion_tokens += $completionTokens;
                $usage->total_tokens += ($promptTokens + $completionTokens);
                $usage->total_cost_usd += $costDetails['cost_usd'];
                $usage->total_cost_kes += $costDetails['cost_kes'];
            }

            $usage->save();

            Log::info('Recorded ELARA AI Usage', [
                'tenant_id' => $tenant->id,
                'is_free_tier' => $isFreeTier,
                'tokens' => $promptTokens + $completionTokens,
                'cost_kes' => $costDetails['cost_kes'],
                'current_total_kes' => $usage->total_cost_kes,
            ]);

            return [
                'is_free_tier' => $isFreeTier,
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'total_tokens' => $promptTokens + $completionTokens,
                'cost_usd' => $costDetails['cost_usd'],
                'cost_kes' => $costDetails['cost_kes'],
                'free_credits_used' => $usage->free_credits_used,
                'metered_queries_count' => $usage->metered_queries_count,
            ];
        });
    }

    protected function getOrCreateUsageRow(Tenant $tenant, string $monthKey): AiTenantMonthlyUsage
    {
        return AiTenantMonthlyUsage::firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'month_key' => $monthKey,
            ],
            [
                'free_credits_used' => 0,
                'metered_queries_count' => 0,
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
                'total_tokens' => 0,
                'total_cost_usd' => 0.000000,
                'total_cost_kes' => 0.00,
            ]
        );
    }

    protected function resolveExchangeRate(): float
    {
        if ($this->fxRateService) {
            try {
                $fx = $this->fxRateService->getUsdToKesRate();
                if (! empty($fx['rate']) && is_numeric($fx['rate'])) {
                    return (float) $fx['rate'];
                }
            } catch (\Throwable $e) {
                Log::warning('Failed resolving FX rate via FxRateService, using fallback', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return (float) config('ai.pricing.fallback_exchange_rate', 130.00);
    }
}
