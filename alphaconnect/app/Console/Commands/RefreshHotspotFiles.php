<?php

namespace App\Console\Commands;

use App\Http\Controllers\HotspotPreviewController;
use App\Models\HotspotSite;
use App\Models\HotspotTheme;
use App\Services\RouterOs\HotspotBundleGenerator;
use Illuminate\Console\Command;

class RefreshHotspotFiles extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:refresh-hotspot-files';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Regenerate the public MikroTik hotspot HTML files for all configured sites, theme templates, and root fallback.';

    /**
     * Execute the console command.
     */
    public function handle(HotspotBundleGenerator $bundleGenerator)
    {
        $sites = HotspotSite::query()->with('theme')->get();
        $siteCount = 0;

        // 1. Refresh site bundles (e.g. KISUMU01, MOLO01, NAKURU01)
        foreach ($sites as $site) {
            $bundleGenerator->generate($site);
            $this->line("  ✓ Generated site bundle for: <comment>{$site->site_code}</comment>");
            $siteCount++;
        }

        // 2. Refresh theme fallback bundles (default, premium, student)
        $themes = HotspotTheme::all();
        $themeCount = 0;
        foreach ($themes as $theme) {
            $themeDir = base_path('public/hotspot/' . $theme->slug);
            $bundleGenerator->generateDirectory($themeDir, strtoupper($theme->slug));
            $this->line("  ✓ Generated theme template bundle for: <comment>{$theme->slug}</comment>");
            $themeCount++;
        }

        // 3. Refresh root fallback hotspot bundle
        $rootDir = base_path('public/hotspot');
        $bundleGenerator->generateDirectory($rootDir, 'HOTSPOT_DEFAULT');
        $this->line("  ✓ Refreshed root fallback template files in: <comment>public/hotspot</comment>");

        $this->info("Successfully refreshed {$siteCount} site(s), {$themeCount} theme template(s), and root fallback files.");

        return self::SUCCESS;
    }
}
