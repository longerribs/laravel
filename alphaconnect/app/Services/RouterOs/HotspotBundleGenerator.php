<?php

namespace App\Services\RouterOs;

use App\Models\HotspotSite;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Generates the static HotSpot servlet bundle consumed by RouterOS.
 *
 * RouterOS must receive literal substitution variables such as `$(mac)` and
 * `$(link-orig)`. This service therefore renders only trusted application
 * configuration into dedicated templates and never renders Laravel forms or
 * CSRF tokens into router-owned pages.
 */
class HotspotBundleGenerator
{
    /**
     * RouterOS pages required for the HotSpot profile deployment.
     *
     * @var list<string>
     */
    public const FILES = [
        'rlogin.html',
        'redirect.html',
        'login.html',
        'alogin.html',
        'status.html',
        'logout.html',
        'error.html',
        'radvert.html',
        'md5.js',
    ];

    /**
     * Stale or obsolete legacy files to remove from router bundles.
     *
     * @var list<string>
     */
    public const LEGACY_FILES = [
        'flogin.html',
        'fstatus.html',
        'flogout.html',
        'rstatus.html',
        'payment.php',
        'payment.log',
    ];

    /**
     * Generate the bundle for a site and return its local output directory.
     */
    public function generate(HotspotSite $site): string
    {
        $directory = base_path('public/hotspot/' . $this->directoryName($site));
        $portalUrl = rtrim((string) ($site->public_portal_url ?: config('app.url')), '/') . '/portal/login';

        return $this->generateDirectory($directory, $site->site_code, $portalUrl, $site->id);
    }

    /**
     * Generate servlet files to a specific directory.
     */
    public function generateDirectory(string $directory, string $siteCode, ?string $portalUrl = null, ?int $siteId = null): string
    {
        $portalUrl = $portalUrl ?: rtrim((string) config('app.url'), '/') . '/portal/login';

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException("Unable to create HotSpot bundle directory: {$directory}");
        }

        // Clean out legacy/stale files that can break or confuse RouterOS
        $this->cleanLegacyFiles($directory);

        foreach (self::FILES as $file) {
            $viewName = 'hotspot.routeros.' . pathinfo($file, PATHINFO_FILENAME);
            if (! view()->exists($viewName)) {
                continue;
            }

            $contents = view($viewName, [
                'portalUrl' => $portalUrl,
                'siteCode' => $siteCode,
            ])->render();

            $temporaryPath = $directory . DIRECTORY_SEPARATOR . '.' . $file . '.tmp';
            $targetPath = $directory . DIRECTORY_SEPARATOR . $file;

            if (file_put_contents($temporaryPath, $contents, LOCK_EX) === false || ! rename($temporaryPath, $targetPath)) {
                @unlink($temporaryPath);
                throw new RuntimeException('Unable to write HotSpot bundle file: ' . $file);
            }
        }

        Log::info('HotSpot RouterOS bundle generated', [
            'site_id' => $siteId,
            'site_code' => $siteCode,
            'directory' => $directory,
            'files' => self::FILES,
        ]);

        return $directory;
    }

    /**
     * Clean up known obsolete legacy files from a bundle directory.
     */
    public function cleanLegacyFiles(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        foreach (self::LEGACY_FILES as $legacyFile) {
            $filePath = $directory . DIRECTORY_SEPARATOR . $legacyFile;
            if (file_exists($filePath)) {
                @unlink($filePath);
            }
        }
    }

    /**
     * Convert a site code into a stable, RouterOS-safe local directory name.
     */
    public function directoryName(HotspotSite $site): string
    {
        $name = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $site->site_code);

        return trim((string) $name, '_-') ?: 'site_' . $site->id;
    }
}
