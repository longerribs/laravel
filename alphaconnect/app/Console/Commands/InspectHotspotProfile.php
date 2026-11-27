<?php

namespace App\Console\Commands;

use App\Models\HotspotSite;
use App\Services\RouterOs\HotspotProfileService;
use Illuminate\Console\Command;

/**
 * Inspect the live RouterOS HotSpot server/profile mapped to an application site.
 */
class InspectHotspotProfile extends Command
{
    protected $signature = 'hotspot:profile {site : HotSpot site code or ID}';

    protected $description = 'Inspect the RouterOS HotSpot server and profile for a site.';

    /**
     * Execute a read-only RouterOS profile inspection.
     */
    public function handle(HotspotProfileService $profiles): int
    {
        $identifier = (string) $this->argument('site');
        $site = HotspotSite::query()
            ->where('site_code', $identifier)
            ->orWhereKey($identifier)
            ->with('router')
            ->first();

        if (! $site) {
            $this->error('HotSpot site was not found.');
            return self::FAILURE;
        }

        try {
            $this->line(json_encode($profiles->inspect($site), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
