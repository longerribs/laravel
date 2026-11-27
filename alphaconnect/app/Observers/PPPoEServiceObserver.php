<?php

namespace App\Observers;

use App\Models\PPPoEService;
use App\Models\NetworkService;
use App\Jobs\PPPoE\ProvisionPPPoEJob;
use App\Jobs\PPPoE\SuspendPPPoEJob;
use App\Jobs\PPPoE\ReactivatePPPoEJob;
use App\Jobs\PPPoE\DeprovisionPPPoEJob;
use Illuminate\Support\Facades\Log;

/**
 * PPPoEServiceObserver
 *
 * Watches for changes to PPPoEService model and queues appropriate
 * synchronization jobs to keep RADIUS database in sync.
 *
 * Events:
 * - created: New PPPoE service → provision to RADIUS
 * - updated: Fields changed (username/password/MAC/IP) → selective re-sync
 * - deleted: Service deleted → deprovision from RADIUS
 *
 * The observer also watches NetworkService status changes to handle
 * suspension/reactivation at the network service level.
 */
class PPPoEServiceObserver
{
    /**
     * Handle PPPoEService "created" event
     */
    public function created(PPPoEService $service): void
    {
        Log::info("PPPoEService created, queueing provision job", ['username' => $service->username]);
        ProvisionPPPoEJob::dispatch($service)->delay(now()->addSeconds(2));
    }

    /**
     * Handle PPPoEService "updated" event
     * Detect what changed and queue appropriate sync job
     */
    public function updated(PPPoEService $service): void
    {
        $changes = $service->getChanges();
        
        Log::info("PPPoEService updated", [
            'username' => $service->username,
            'changed_fields' => array_keys($changes),
        ]);

        // Note: getChanges() returns only the CHANGED attributes (from before/after comparison)
        // We need to check the original values from $service->getOriginal()

        $original = $service->getOriginal();

        // Handle username change (most complex - delete old, create new)
        if (isset($changes['username'])) {
            Log::info("PPPoE username changed", [
                'old_username' => $original['username'],
                'new_username' => $service->username,
            ]);
            // Note: The full provision will be handled in ProvisionPPPoEJob
            // by the sync service's handleUsernameChange() method
            // For now, just re-provision (which will handle the old username cleanup internally)
        }

        // Handle password change
        if (isset($changes['password_encrypted'])) {
            Log::info("PPPoE password changed", ['username' => $service->username]);
            // Password change is handled implicitly in provision re-sync
            // Could dispatch a smaller job just for password updates if needed
        }

        // Handle MAC address change
        if (isset($changes['mac_address'])) {
            Log::info("PPPoE MAC changed", [
                'username' => $service->username,
                'old_mac' => $original['mac_address'] ?? null,
                'new_mac' => $service->mac_address,
            ]);
        }

        // Handle static IP change
        if (isset($changes['static_ip'])) {
            Log::info("PPPoE static IP changed", [
                'username' => $service->username,
                'old_ip' => $original['static_ip'] ?? null,
                'new_ip' => $service->static_ip,
            ]);
        }

        // Always re-provision on any update to ensure RADIUS is synchronized
        // This is safe because updateOrInsert is idempotent
        ProvisionPPPoEJob::dispatch($service)->delay(now()->addSeconds(2));
    }

    /**
     * Handle PPPoEService "deleted" event
     */
    public function deleted(PPPoEService $service): void
    {
        Log::info("PPPoEService deleted, queueing deprovision job", ['username' => $service->username]);
        DeprovisionPPPoEJob::dispatch($service)->delay(now()->addSeconds(2));
    }

    /**
     * Handle post-delete event (hard delete)
     */
    public function forceDeleted(PPPoEService $service): void
    {
        Log::info("PPPoEService force-deleted", ['username' => $service->username]);
        // If using soft deletes, this triggers on permanent delete
    }

    /**
     * Handle restore event (if using soft deletes)
     */
    public function restored(PPPoEService $service): void
    {
        Log::info("PPPoEService restored, re-provisioning", ['username' => $service->username]);
        ProvisionPPPoEJob::dispatch($service)->delay(now()->addSeconds(2));
    }
}
