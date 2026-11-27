<?php

namespace App\Console\Commands;

use App\Models\HotspotAccess;
use App\Services\Hotspot\AccessActivationService;
use App\Services\Hotspot\AccessExpiryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Artisan command: hotspot:reconcile
 *
 * Scheduled to run every 1 minute via Laravel Scheduler (routes/console.php).
 * Ensures zero dropped activations and reliable session expiry without requiring
 * a persistent Supervisor/queue:work process.
 *
 * Part 1 - Deferred RADIUS Sync:
 *   Finds hotspot_accesses where status IN ('pending', 'provisioning') but the associated
 *   transaction is 'completed'. Calls AccessActivationService::activate() to retry the
 *   FreeRADIUS provisioning. Scoped to the last 24 hours to avoid re-processing stale records.
 *
 * Part 2 - Automated Expiry & RADIUS Revocation:
 *   Finds hotspot_accesses where status = 'active' and expires_at <= now() (and any expired records
 *   with pending RADIUS revocation retries). Atomically marks them 'expired' and revokes their
 *   credentials from FreeRADIUS SQL tables (radcheck, radreply, radusergroup).
 *
 * Part 3 - Missed Webhooks via STK Query (feature-flagged):
 *   Enable by setting ENABLE_STK_RECONCILE=true in .env.
 */
class ReconcileHotspotAccess extends Command
{
    /**
     * The artisan command signature.
     *
     * @var string
     */
    protected $signature = 'hotspot:reconcile
                            {--dry-run : Simulate expiry without committing database or RADIUS changes}
                            {--limit=500 : Maximum records to evaluate per reconciliation section}
                            {--tenant= : Scope execution to a specific tenant ID}';

    /**
     * A short description shown in `php artisan list`.
     *
     * @var string
     */
    protected $description = 'Retry deferred hotspot activations, expire due access entitlements, and revoke RADIUS credentials';

    /**
     * Execute the reconciliation command.
     */
    public function handle(AccessActivationService $activationService, AccessExpiryService $expiryService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $limit = max(1, (int) ($this->option('limit') ?: 500));
        $tenantId = $this->option('tenant');

        $this->info('[hotspot:reconcile] Starting reconciliation run - '.now()->toDateTimeString().($dryRun ? ' [DRY-RUN]' : ''));

        // -------------------------------------------------------------------------
        // Part 1: Retry pending/provisioning accesses that have a completed transaction
        // -------------------------------------------------------------------------
        $pendingQuery = HotspotAccess::whereIn('status', ['pending', 'provisioning'])
            ->whereHas('transaction', function ($query) {
                // Only retry if money has been confirmed received
                $query->where('status', 'completed');
            })
            ->where('created_at', '>=', now()->subHours(24));

        if ($tenantId !== null && $tenantId !== '') {
            $pendingQuery->where('tenant_id', (int) $tenantId);
        }

        $pendingAccesses = $pendingQuery->limit($limit)->get();
        $count = $pendingAccesses->count();
        $this->info("[hotspot:reconcile] Section 1: Found {$count} pending/provisioning access(es) to activate.");

        foreach ($pendingAccesses as $access) {
            if ($dryRun) {
                $this->line("  [DRY-RUN] Would retry access ID [{$access->id}] (username: {$access->username})");

                continue;
            }

            try {
                $this->line("  -> Retrying access ID [{$access->id}] (username: {$access->username})...");
                $activationService->activate($access);
                $this->info("  OK: Access ID [{$access->id}] activated successfully.");
                Log::info("[hotspot:reconcile] Access [{$access->id}] activated via cron.");
            } catch (\Throwable $e) {
                Log::error("[hotspot:reconcile] Activation failed for access [{$access->id}]: ".$e->getMessage());
                $this->warn("  FAIL: Access ID [{$access->id}] - ".$e->getMessage());
            }
        }

        // -------------------------------------------------------------------------
        // Part 2: Automate HotSpot access expiry and RADIUS revocation
        // -------------------------------------------------------------------------
        $this->info('[hotspot:reconcile] Section 2: Scanning for expired accesses and pending RADIUS revocations...');
        $expiryStats = $expiryService->expireDueAccesses([
            'dry_run' => $dryRun,
            'limit' => $limit,
            'tenant_id' => $tenantId,
        ]);

        $this->table(
            ['Metric', 'Count'],
            [
                ['Evaluated / Processed', $expiryStats['processed']],
                ['Expired (Status Transitioned)', $expiryStats['expired']],
                ['Revoked (RADIUS Credentials Deleted)', $expiryStats['revoked']],
                ['Failed (RADIUS Revocation Pending)', $expiryStats['failed']],
                ['Skipped (Unexpired / Future)', $expiryStats['skipped']],
            ]
        );

        Log::info('[hotspot:reconcile] Expiry summary', $expiryStats);

        // -------------------------------------------------------------------------
        // Part 3: STK Query reconciliation for missed Safaricom callbacks
        // -------------------------------------------------------------------------
        if (config('app.enable_stk_reconcile', false)) {
            $this->info('[hotspot:reconcile] STK Query reconciliation (ENABLE_STK_RECONCILE) - not yet implemented.');
        }

        $this->info('[hotspot:reconcile] Reconciliation run complete.');

        return 0;
    }
}
