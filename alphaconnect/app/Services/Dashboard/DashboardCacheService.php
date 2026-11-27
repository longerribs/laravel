<?php

namespace App\Services\Dashboard;

use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

class DashboardCacheService
{
    protected string $cacheDir;
    protected int $defaultTtlSeconds = 60;
    protected int $staleGraceSeconds = 180;

    public function __construct(?string $cacheDir = null)
    {
        $this->cacheDir = $cacheDir ?: storage_path('app/cache/dashboard');
    }

    /**
     * Resolve cache file path for a tenant and view state.
     */
    public function getCacheFilePath(int|string $tenantId, string $state = 'active'): string
    {
        $safeState = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $state);
        return $this->cacheDir . DIRECTORY_SEPARATOR . "tenant_{$tenantId}_{$safeState}.json";
    }

    /**
     * Retrieve cached dashboard snapshot if valid.
     * Returns null if missing, corrupted, or past stale grace period.
     */
    public function get(int|string $tenantId, string $state = 'active'): ?array
    {
        $filePath = $this->getCacheFilePath($tenantId, $state);

        if (!file_exists($filePath)) {
            return null;
        }

        try {
            $content = @file_get_contents($filePath);
            if ($content === false || trim($content) === '') {
                return null;
            }

            $decoded = json_decode($content, true);
            if (!is_array($decoded) || !isset($decoded['generated_at'], $decoded['expires_at'], $decoded['payload'])) {
                @unlink($filePath);
                return null;
            }

            $expiresAt = Carbon::parse($decoded['expires_at']);
            $graceCutoff = $expiresAt->copy()->addSeconds($this->staleGraceSeconds);

            // Beyond stale grace period -> treat as complete miss
            if (Carbon::now()->greaterThan($graceCutoff)) {
                return null;
            }

            // Return payload if fresh or within grace period
            return $decoded['payload'];
        } catch (Throwable $e) {
            Log::warning("DashboardCacheService: Failed to read cache for tenant {$tenantId}", [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Atomically write dashboard snapshot to file.
     */
    public function put(int|string $tenantId, array $payload, string $state = 'active', ?int $ttlSeconds = null): bool
    {
        $ttl = $ttlSeconds ?: $this->defaultTtlSeconds;
        $now = Carbon::now();
        $expiresAt = $now->copy()->addSeconds($ttl);

        $envelope = [
            'tenant_id' => (int) $tenantId,
            'state' => $state,
            'generated_at' => $now->toIso8601String(),
            'expires_at' => $expiresAt->toIso8601String(),
            'payload' => $payload,
        ];

        try {
            if (!File::exists($this->cacheDir)) {
                File::makeDirectory($this->cacheDir, 0755, true, true);
            }

            $targetPath = $this->getCacheFilePath($tenantId, $state);
            $tempPath = $targetPath . '.' . uniqid('tmp_', true);

            $json = json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            if ($json === false) {
                Log::warning("DashboardCacheService: JSON encode failed for tenant {$tenantId}");
                return false;
            }

            $bytesWritten = @file_put_contents($tempPath, $json, LOCK_EX);
            if ($bytesWritten === false) {
                Log::warning("DashboardCacheService: Could not write temporary cache file {$tempPath}");
                return false;
            }

            // Atomically replace target file
            if (!@rename($tempPath, $targetPath)) {
                @unlink($targetPath);
                @rename($tempPath, $targetPath);
            }

            return true;
        } catch (Throwable $e) {
            Log::warning("DashboardCacheService: Failed to write cache for tenant {$tenantId}", [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Invalidate all cached dashboard files for a given tenant.
     */
    public function invalidateTenant(int|string $tenantId): void
    {
        try {
            if (!File::exists($this->cacheDir)) {
                return;
            }

            $pattern = $this->cacheDir . DIRECTORY_SEPARATOR . "tenant_{$tenantId}_*.json*";
            $files = glob($pattern);

            if ($files) {
                foreach ($files as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning("DashboardCacheService: Error invalidating cache for tenant {$tenantId}", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Clear all cached dashboard files across all tenants.
     */
    public function clearAll(): void
    {
        try {
            if (File::exists($this->cacheDir)) {
                File::cleanDirectory($this->cacheDir);
            }
        } catch (Throwable $e) {
            Log::warning("DashboardCacheService: Error clearing all dashboard cache", [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Wrap execution with a per-tenant stampede guard lock.
     */
    public function remember(int|string $tenantId, string $state, callable $rebuildCallback, ?int $ttl = null): array
    {
        $cached = $this->get($tenantId, $state);
        if ($cached !== null) {
            return $cached;
        }

        // Cache miss: lock rebuild to avoid stampede
        $lockKey = "dashboard_rebuild_lock_{$tenantId}_{$state}";
        $lock = Cache::lock($lockKey, 15);

        try {
            $lock->block(5);

            // Double-check cache in case another worker rebuilt it while waiting for lock
            $cached = $this->get($tenantId, $state);
            if ($cached !== null) {
                return $cached;
            }

            $payload = $rebuildCallback();
            $this->put($tenantId, $payload, $state, $ttl);

            return $payload;
        } catch (Throwable $e) {
            Log::warning("DashboardCacheService: Lock or rebuild failed, executing fallback", [
                'tenant_id' => $tenantId,
                'error' => $e->getMessage(),
            ]);
            return $rebuildCallback();
        } finally {
            optional($lock)->release();
        }
    }
}
