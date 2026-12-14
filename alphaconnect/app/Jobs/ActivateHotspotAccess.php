<?php

namespace App\Jobs;

use App\Jobs\Concerns\InteractsWithTenantContext;
use App\Models\HotspotAccess;
use App\Services\Hotspot\AccessActivationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ActivateHotspotAccess implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, InteractsWithTenantContext, Queueable, SerializesModels;

    /** Retry up to 3 times with exponential backoff */
    public int $tries = 3;

    /** Backoff in seconds between retries: 30s, 60s, 120s */
    public array $backoff = [30, 60, 120];

    public function __construct(public readonly int $accessId)
    {
    }

    public function handle(AccessActivationService $activationService): void
    {
        $access = HotspotAccess::with(['plan', 'voucher'])->find($this->accessId);

        if (! $access) {
            Log::warning("ActivateHotspotAccess: access [{$this->accessId}] not found.");
            return;
        }

        // Idempotent: already active
        if ($access->status === 'active') {
            Log::info("ActivateHotspotAccess: access [{$this->accessId}] already active.");
            return;
        }

        // Only attempt if in a retryable state
        if (! in_array($access->status, ['pending', 'provisioning'])) {
            Log::warning("ActivateHotspotAccess: access [{$this->accessId}] in terminal state [{$access->status}]. Skipping.");
            return;
        }

        // activate() throws on RADIUS failure, triggering job retry
        $this->runInTenantContext($access->tenant_id, function () use ($activationService, $access): void {
            $activationService->activate($access);
        });
    }

    /**
     * Handle job failure after all retries exhausted.
     */
    public function failed(\Throwable $exception): void
    {
        $access = HotspotAccess::find($this->accessId);
        if ($access) {
            app(AccessActivationService::class)->markFailed(
                $access,
                'All retry attempts exhausted: ' . $exception->getMessage()
            );
        }

        Log::error("ActivateHotspotAccess: permanently failed for access [{$this->accessId}]: " . $exception->getMessage());
    }
}
