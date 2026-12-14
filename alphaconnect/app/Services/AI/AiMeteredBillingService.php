<?php

namespace App\Services\AI;

use App\Models\AiTenantMonthlyUsage;
use App\Models\AiUsageReservation;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Services\Licensing\FxRateService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AiMeteredBillingService
{
    public function __construct(
        protected ?FxRateService $fxRateService = null
    ) {
    }

    public function getBillingStatus(Tenant $tenant, ?string $monthKey = null): array
    {
        $monthKey = $monthKey ?: Carbon::now()->format('Y-m');
        $usage = $this->getOrCreateUsageRow($tenant, $monthKey);

        $freeCreditsTotal = max(0, (int) ($tenant->ai_free_tier_credits ?? config('ai.pricing.default_free_tier_credits', 20)));
        $freeCreditsUsed = (int) $usage->free_credits_used;
        $freeCreditsRemaining = max(0, $freeCreditsTotal - $freeCreditsUsed);
        $isFreeTier = $freeCreditsUsed < $freeCreditsTotal;

        $budgetCpKes = (float) ($tenant->ai_monthly_budget_ceiling_kes ?? config('ai.pricing.default_budget_ceiling_kes', 2000.00));
        $pendingReservations = AiUsageReservation::query()
            ->where('tenant_id', $tenant->id)
            ->where('month_key', $monthKey)
            ->where('status', AiUsageReservation::STATUS_PENDING)
            ->where('expires_at', '>', now())
            ->sum('reserved_cost_kes');
        $totalCostKes = (float) $usage->total_cost_kes;
        $budgetConsumedPercent = $budgetCpKes > 0 ? round((($totalCostKes + $pendingReservations) / $budgetCpKes) * 100, 1) : 0.0;

        $freeTier80Percent = $isFreeTier && ($freeCreditsUsed >= (int) floor($freeCreditsTotal * 0.8));
        $budget80Percent = !$isFreeTier && ($totalCostKes >= ($budgetCpKes * 0.8));
        $budgetExceeded = !$isFreeTier && (($totalCostKes + $pendingReservations) >= $budgetCpKes);

        $meteredEnabled = (bool) ($tenant->ai_metered_billing_enabled ?? true);
        $canPrompt = $isFreeTier || ($meteredEnabled && !$budgetExceeded);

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
                'reserved_cost_kes' => (float) $pendingReservations,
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
        $multiplier = is_finite($multiplier) ? round(min(3.0, max(0.5, $multiplier)), 4) : 1.0;
        $modelPricing = config('ai.pricing.models', []);
        $modelRates = in_array($model, ['local-fallback', 'unavailable'], true)
            ? ['input_per_million_usd' => 0.0, 'output_per_million_usd' => 0.0]
            : ($modelPricing[$model]
                ?? $modelPricing['gemini-3.5-flash-lite']
                ?? ['input_per_million_usd' => 0.30, 'output_per_million_usd' => 2.50]);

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

    public function reserve(Tenant $tenant, int $userId, int $providerCalls = 1): ?AiUsageReservation
    {
        $monthKey = Carbon::now()->format('Y-m');
        $maxCalls = max(1, min($providerCalls, (int) config('ai.tools.max_provider_calls', 4)));

        return DB::transaction(function () use ($tenant, $userId, $monthKey, $maxCalls): ?AiUsageReservation {
            $lockedTenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            if (!$this->hasActiveLicenseForUsage($lockedTenant)) {
                return null;
            }

            $usage = AiTenantMonthlyUsage::where('tenant_id', $tenant->id)
                ->where('month_key', $monthKey)
                ->lockForUpdate()
                ->first();

            if (!$usage) {
                $usage = AiTenantMonthlyUsage::create([
                    'tenant_id' => $tenant->id,
                    'month_key' => $monthKey,
                ]);
            }

            AiUsageReservation::query()
                ->where('tenant_id', $tenant->id)
                ->where('month_key', $monthKey)
                ->where('status', AiUsageReservation::STATUS_PENDING)
                ->where('expires_at', '<=', now())
                ->update(['status' => AiUsageReservation::STATUS_RELEASED, 'updated_at' => now()]);

            $pending = AiUsageReservation::query()
                ->where('tenant_id', $tenant->id)
                ->where('month_key', $monthKey)
                ->where('status', AiUsageReservation::STATUS_PENDING)
                ->where('expires_at', '>', now());
            $freeLimit = max(0, (int) ($lockedTenant->ai_free_tier_credits ?? config('ai.pricing.default_free_tier_credits', 20)));
            $pendingFree = (clone $pending)->where('tier', 'free')->count();

            if ((int) $usage->free_credits_used + $pendingFree < $freeLimit) {
                return AiUsageReservation::create([
                    'tenant_id' => $tenant->id,
                    'user_id' => $userId,
                    'month_key' => $monthKey,
                    'tier' => 'free',
                    'status' => AiUsageReservation::STATUS_PENDING,
                    'reserved_cost_kes' => 0,
                    'expires_at' => now()->addMinutes(10),
                ]);
            }

            if (!(bool) $lockedTenant->ai_metered_billing_enabled) {
                return null;
            }

            $budgetKes = (float) ($lockedTenant->ai_monthly_budget_ceiling_kes ?? config('ai.pricing.default_budget_ceiling_kes', 2000));
            $spentKes = (float) $usage->total_cost_kes;
            $reservedKes = (float) (clone $pending)->where('tier', 'metered')->sum('reserved_cost_kes');
            $requestReservationKes = $this->maximumRequestCostKes((float) $lockedTenant->ai_pricing_multiplier, $maxCalls);

            if ($spentKes + $reservedKes + $requestReservationKes > $budgetKes) {
                return null;
            }

            return AiUsageReservation::create([
                'tenant_id' => $tenant->id,
                'user_id' => $userId,
                'month_key' => $monthKey,
                'tier' => 'metered',
                'status' => AiUsageReservation::STATUS_PENDING,
                'reserved_cost_kes' => $requestReservationKes,
                'expires_at' => now()->addMinutes(10),
            ]);
        }, attempts: 3);
    }

    public function release(AiUsageReservation $reservation): void
    {
        DB::transaction(function () use ($reservation): void {
            Tenant::query()->lockForUpdate()->findOrFail($reservation->tenant_id);
            $locked = AiUsageReservation::query()->lockForUpdate()->find($reservation->id);
            if ($locked && $locked->status === AiUsageReservation::STATUS_PENDING) {
                $locked->update(['status' => AiUsageReservation::STATUS_RELEASED]);
            }
        });
    }

    public function finalize(
        AiUsageReservation $reservation,
        int $promptTokens,
        int $completionTokens,
        string $model
    ): ?array {
        return DB::transaction(function () use ($reservation, $promptTokens, $completionTokens, $model): ?array {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($reservation->tenant_id);
            $lockedReservation = AiUsageReservation::query()->lockForUpdate()->find($reservation->id);
            if (!$lockedReservation || $lockedReservation->status !== AiUsageReservation::STATUS_PENDING) {
                return null;
            }

            if (!$this->hasActiveLicenseForUsage($tenant)) {
                $lockedReservation->update(['status' => AiUsageReservation::STATUS_RELEASED]);
                Log::channel('platform_licensing_ai_billing')->info('Released ELARA AI reservation because tenant license is inactive or expired', [
                    'tenant_id' => $tenant->id,
                    'reservation_id' => $lockedReservation->id,
                ]);

                return null;
            }

            $usage = AiTenantMonthlyUsage::query()
                ->where('tenant_id', $tenant->id)
                ->where('month_key', $lockedReservation->month_key)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReservation->tier === 'free') {
                $usage->increment('free_credits_used');
                $lockedReservation->update(['status' => AiUsageReservation::STATUS_COMPLETED]);

                return [
                    'is_free_tier' => true,
                    'prompt_tokens' => $promptTokens,
                    'completion_tokens' => $completionTokens,
                    'total_tokens' => $promptTokens + $completionTokens,
                    'cost_usd' => 0.0,
                    'cost_kes' => 0.0,
                ];
            }

            if (!(bool) $tenant->ai_metered_billing_enabled) {
                $lockedReservation->update(['status' => AiUsageReservation::STATUS_RELEASED]);

                return [
                    'is_free_tier' => false,
                    'prompt_tokens' => $promptTokens,
                    'completion_tokens' => $completionTokens,
                    'total_tokens' => $promptTokens + $completionTokens,
                    'cost_usd' => 0.0,
                    'cost_kes' => 0.0,
                    'not_charged' => true,
                ];
            }

            $costDetails = $this->calculateCost(
                $model,
                $promptTokens,
                $completionTokens,
                (float) $tenant->ai_pricing_multiplier,
                min($this->resolveExchangeRate(), (float) config('ai.pricing.reservation_max_exchange_rate', 500.0))
            );
            $pendingOtherKes = (float) AiUsageReservation::query()
                ->where('tenant_id', $tenant->id)
                ->where('month_key', $lockedReservation->month_key)
                ->where('status', AiUsageReservation::STATUS_PENDING)
                ->where('id', '!=', $lockedReservation->id)
                ->where('expires_at', '>', now())
                ->where('tier', 'metered')
                ->sum('reserved_cost_kes');
            $budgetKes = (float) ($tenant->ai_monthly_budget_ceiling_kes ?? config('ai.pricing.default_budget_ceiling_kes', 2000));

            if (
                $costDetails['cost_kes'] > (float) $lockedReservation->reserved_cost_kes
                || (float) $usage->total_cost_kes + $pendingOtherKes + $costDetails['cost_kes'] > $budgetKes
            ) {
                $lockedReservation->update(['status' => AiUsageReservation::STATUS_RELEASED]);

                return null;
            }

            $usage->metered_queries_count++;
            $usage->prompt_tokens += $promptTokens;
            $usage->completion_tokens += $completionTokens;
            $usage->total_tokens += $promptTokens + $completionTokens;
            $usage->total_cost_usd += $costDetails['cost_usd'];
            $usage->total_cost_kes += $costDetails['cost_kes'];
            if ($costDetails['cost_kes'] > 0) {
                $usage->is_invoiced = false;
            }
            $usage->save();
            $lockedReservation->update(['status' => AiUsageReservation::STATUS_COMPLETED]);

            Log::channel('platform_licensing_ai_billing')->info('Finalized ELARA AI Usage', [
                'tenant_id' => $tenant->id,
                'is_free_tier' => false,
                'tokens' => $promptTokens + $completionTokens,
                'cost_kes' => $costDetails['cost_kes'],
                'current_total_kes' => $usage->total_cost_kes,
            ]);

            return [
                'is_free_tier' => false,
                'prompt_tokens' => $promptTokens,
                'completion_tokens' => $completionTokens,
                'total_tokens' => $promptTokens + $completionTokens,
                'cost_usd' => $costDetails['cost_usd'],
                'cost_kes' => $costDetails['cost_kes'],
            ];
        }, attempts: 3);
    }

    private function hasActiveLicenseForUsage(Tenant $tenant): bool
    {
        $license = TenantLicense::query()
            ->where('tenant_id', $tenant->id)
            ->lockForUpdate()
            ->first();

        if (!$license) {
            return true;
        }

        if (in_array($license->status, ['expired', 'cancelled'], true)) {
            return false;
        }

        if ($license->status === 'trial' && $license->trial_ends_at && $license->trial_ends_at->isPast()) {
            $hasPaidInvoice = PlatformInvoice::query()
                ->where('tenant_id', $tenant->id)
                ->where('status', 'complete')
                ->where('billing_cycle_end', '>', now())
                ->exists();

            return $hasPaidInvoice;
        }

        if ($license->status === 'active' && $license->current_period_ends_at && $license->current_period_ends_at->isPast()) {
            return false;
        }

        return true;
    }

    private function maximumRequestCostKes(float $multiplier, int $providerCalls = 1): float
    {
        $maxPromptTokens = (int) config('ai.pricing.max_prompt_tokens', config('ai.pricing.max_prompt_bytes', 100000));
        $maxCompletionTokens = $providerCalls > 1
            ? (int) config('ai.tools.max_output_tokens', 600)
            : (int) config('services.gemini.max_output_tokens', 350);
        $maximumInputRate = 0.0;
        $maximumOutputRate = 0.0;
        foreach ((array) config('ai.pricing.models', []) as $rates) {
            $maximumInputRate = max($maximumInputRate, (float) ($rates['input_per_million_usd'] ?? 0));
            $maximumOutputRate = max($maximumOutputRate, (float) ($rates['output_per_million_usd'] ?? 0));
        }

        $maxCostUsd = ($maxPromptTokens * $maximumInputRate + $maxCompletionTokens * $maximumOutputRate) / 1_000_000;
        $maxMultiplier = min(3.0, max(0.5, is_finite($multiplier) ? $multiplier : 1.0));
        $maxFx = (float) config('ai.pricing.reservation_max_exchange_rate', 500.0);

        return ceil($maxCostUsd * $maxMultiplier * $maxFx * $providerCalls * 100) / 100;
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
                if (!empty($fx['rate']) && is_numeric($fx['rate'])) {
                    return (float) $fx['rate'];
                }
            } catch (\Throwable $e) {
                Log::channel('platform_licensing_ai_billing')->warning('Failed resolving FX rate via FxRateService, using fallback', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return (float) config('ai.pricing.fallback_exchange_rate', 130.00);
    }
}
