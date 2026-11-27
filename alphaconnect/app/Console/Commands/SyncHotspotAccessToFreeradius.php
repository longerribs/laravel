<?php

namespace App\Console\Commands;

use App\Models\HotspotAccess;
use Illuminate\Console\Command;

class SyncHotspotAccessToFreeradius extends Command
{
    /**
     * The name and signature of the console command.
     * Accepts an optional hotspot_access id, otherwise processes active ones.
     *
     * @var string
     */
    protected $signature = 'hotspot:sync {id?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync active hotspot_accesses records into FreeRADIUS SQL tables (radcheck/radreply/radusergroup)';

    public function handle(): int
    {
        $id = $this->argument('id');

        if ($id) {
            $access = HotspotAccess::find($id);
            if (! $access) {
                $this->error("HotspotAccess {$id} not found");
                return 1;
            }

            try {
                $access->syncToFreeRadius();
                $this->info("Successfully synchronized access ID [{$access->id}] (username: {$access->username}) to FreeRADIUS.");
                return 0;
            } catch (\Throwable $e) {
                $this->error("Failed to sync access {$access->id}: " . $e->getMessage());
                return 1;
            }
        }

        // Process only confirmed active accesses that need syncing
        $list = HotspotAccess::where('status', 'active')->limit(200)->get();
        if ($list->isEmpty()) {
            $this->info('No active hotspot accesses to sync.');
            return 0;
        }

        $successCount = 0;
        foreach ($list as $access) {
            try {
                $access->syncToFreeRadius();
                $this->info("Synced access ID [{$access->id}] => username: {$access->username}");
                $successCount++;
            } catch (\Throwable $e) {
                $this->error("Failed to sync access ID [{$access->id}]: " . $e->getMessage());
            }
        }

        $this->info("Completed synchronization: {$successCount}/{$list->count()} active accesses synchronized.");

        return 0;
    }
}
