<?php

namespace Tests\Unit\Services\AI;

use App\Services\AI\AiMeteredBillingService;
use Tests\TestCase;

class AiMeteredBillingServiceTest extends TestCase
{
    public function test_model_rates_match_the_configured_primary_and_fallback(): void
    {
        $billingService = app(AiMeteredBillingService::class);

        $primaryCost = $billingService->calculateCost('gemini-2.5-flash-lite', 1_000_000, 1_000_000, exchangeRate: 130.0);
        $fallbackCost = $billingService->calculateCost('gemini-3.5-flash-lite', 1_000_000, 1_000_000, exchangeRate: 130.0);

        $this->assertSame(0.5, $primaryCost['cost_usd']);
        $this->assertSame(65.0, $primaryCost['cost_kes']);
        $this->assertSame(2.8, $fallbackCost['cost_usd']);
        $this->assertSame(364.0, $fallbackCost['cost_kes']);
    }

    public function test_local_and_unavailable_responses_have_no_provider_cost(): void
    {
        $billingService = app(AiMeteredBillingService::class);

        foreach (['local-fallback', 'unavailable'] as $model) {
            $cost = $billingService->calculateCost($model, 1_000_000, 1_000_000, exchangeRate: 130.0);

            $this->assertSame(0.0, $cost['cost_usd']);
            $this->assertSame(0.0, $cost['cost_kes']);
        }
    }
}