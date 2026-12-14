<?php

namespace App\Jobs\PPPoE;

use App\Jobs\Concerns\InteractsWithTenantContext;
use App\Models\PPPoEService;
use App\Services\PPPoE\PPPoESyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Exception;

class ProvisionPPPoEJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, InteractsWithTenantContext, Queueable, SerializesModels;

    public $tries = 3;
    public $backoff = [10, 60, 300]; // 10s, 1m, 5m

    public function __construct(public PPPoEService $service) {}

    public function handle(PPPoESyncService $syncService): void
    {
        Log::info("Provisioning PPPoE service: {$this->service->username}");

        try {
            $result = $this->runInTenantContext($this->service->tenant_id, fn () => $syncService->provision($this->service));
            Log::info("PPPoE Provision Success", ['username' => $this->service->username, 'result' => $result]);
        } catch (Exception $e) {
            Log::error("PPPoE Provision Job Failed", [
                'username' => $this->service->username,
                'attempt' => $this->attempts(),
                'error' => $e->getMessage(),
            ]);

            // Re-throw to trigger retry
            throw $e;
        }
    }

    public function failed(Exception $exception): void
    {
        Log::error("PPPoE Provision Job Failed After All Retries", [
            'username' => $this->service->username,
            'error' => $exception->getMessage(),
        ]);
    }
}
