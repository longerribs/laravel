<?php

namespace App\Observers;

use App\Models\NetworkService;
use App\Jobs\PPPoE\SuspendPPPoEJob;
use App\Jobs\PPPoE\ReactivatePPPoEJob;
use Illuminate\Support\Facades\Log;

/**
 * NetworkServiceObserver
 *
 * Watches for status changes to NetworkService model.
 * For PPPoE services (access_type='pppoe'), triggers suspension/reactivation.
 *
 * Status transitions:
 * - pending → active: provision (handled by PPPoEService creation)
 * - active → suspended: queue SuspendPPPoEJob
 * - suspended → active: queue ReactivatePPPoEJob
 * - * → terminated/disabled: queue DeprovisionPPPoEJob
 */
class NetworkServiceObserver
{
    /**
     * Handle NetworkService "updated" event
     */
    public function updated(NetworkService $service): void
    {
        // Only handle PPPoE services
        if ($service->access_type !== 'pppoe') {
            return;
        }

        $changes = $service->getChanges();

        // Check if status changed
        if (!isset($changes['status'])) {
            return;
        }

        $oldStatus = $service->getOriginal('status');
        $newStatus = $service->status;

        Log::info("NetworkService PPPoE status changed", [
            'network_service_id' => $service->id,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
        ]);

        // Get linked PPPoE service
        $pppoeService = $service->pppoeService;
        if (!$pppoeService) {
            Log::warning("NetworkService has no linked PPPoEService", ['network_service_id' => $service->id]);
            return;
        }

        // Handle status transitions
        if ($newStatus === 'suspended' && $oldStatus === 'active') {
            Log::info("Queueing PPPoE suspend job", ['username' => $pppoeService->username]);
            SuspendPPPoEJob::dispatch($pppoeService)->delay(now()->addSeconds(2));
        } elseif ($newStatus === 'active' && $oldStatus === 'suspended') {
            Log::info("Queueing PPPoE reactivate job", ['username' => $pppoeService->username]);
            ReactivatePPPoEJob::dispatch($pppoeService)->delay(now()->addSeconds(2));
        } elseif (in_array($newStatus, ['terminated', 'disabled'])) {
            Log::info("Queueing PPPoE deprovision job", ['username' => $pppoeService->username]);
            \App\Jobs\PPPoE\DeprovisionPPPoEJob::dispatch($pppoeService)->delay(now()->addSeconds(2));
        }
    }
}
