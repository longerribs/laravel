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

class ReactivatePPPoEJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, InteractsWithTenantContext, Queueable, SerializesModels;

    public $tries = 3;
    public $backoff = [10, 60, 300];

    public function __construct(public PPPoEService $service) {}

    public function handle(PPPoESyncService $syncService): void
    {
        Log::info("Reactivating PPPoE service: {$this->service->username}");

        try {
            $result = $this->runInTenantContext($this->service->tenant_id, fn () => $syncService->reactivate($this->service));
            Log::info("PPPoE Reactivate Success", ['username' => $this->service->username, 'result' => $result]);
        } catch (Exception $e) {
            Log::error("PPPoE Reactivate Job Failed", [
                'username' => $this->service->username,
                'attempt' => $this->attempts(),
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function failed(Exception $exception): void
    {
        Log::error("PPPoE Reactivate Job Failed After All Retries", [
            'username' => $this->service->username,
            'error' => $exception->getMessage(),
        ]);
    }
}
