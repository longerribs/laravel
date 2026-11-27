<?php

namespace App\Services\PPPoE;

use App\Models\PPPoEService;
use App\Services\RouterOs\RouterOsClientFactory;
use InvalidArgumentException;
use RuntimeException;
use RouterOS\Query;
use Illuminate\Support\Facades\Log;

/**
 * PPPoERouterSessionService
 *
 * RouterOS Native API adapter for PPPoE live session operations.
 *
 * Architecture note (from REVIEW-010):
 * - System of record for live session state:  MikroTik RouterOS (/ppp/active)
 * - System of record for accounting history:  FreeRADIUS radacct
 * - These are DISTINCT data sources with DISTINCT identifiers:
 *   * RouterOS `.id`      → Used ONLY for immediate operational disconnect
 *   * RADIUS acctuniqueid → Used ONLY for accounting/history session termination
 *
 * This service NEVER provisions PPPoE secrets on the router.
 * FreeRADIUS remains the AAA authority; RouterOS enforces the connection.
 */
class PPPoERouterSessionService
{
    public function __construct(
        private readonly RouterOsClientFactory $clientFactory
    ) {}

    /**
     * List all active PPPoE sessions from the subscriber's assigned router.
     *
     * Queries /ppp/active/print and maps RouterOS fields to a normalized DTO.
     * Returns an empty array if the router is unreachable (graceful degradation).
     *
     * @param  PPPoEService  $service  The AlphaConnect PPPoE service record
     * @return array<int, array<string, mixed>>  Live session DTOs
     */
    /**
     * List all active PPPoE sessions from the subscriber's assigned router.
     *
     * Queries /ppp/active/print and maps RouterOS fields to a normalized DTO.
     * Returns an empty array if the router is unreachable and $throwOnError is false.
     *
     * @param  PPPoEService  $service        The AlphaConnect PPPoE service record
     * @param  bool          $throwOnError   Whether to re-throw exceptions (for operational flows)
     * @return array<int, array<string, mixed>>  Live session DTOs
     * @throws \Exception When $throwOnError is true and router communication fails
     */
    public function listForSubscriber(PPPoEService $service, bool $throwOnError = false): array
    {
        $username = $service->username;

        try {
            $client = $this->makeClientForService($service);
            $query  = (new Query('/ppp/active/print'))->where('name', $username);
            $rows   = $client->query($query)->read();

            return array_map(
                fn(array $row) => $this->mapRouterOsRow($row, $username),
                $rows
            );
        } catch (\Exception $e) {
            Log::warning('PPPoERouterSessionService: Failed to list sessions', [
                'username'   => $username,
                'service_id' => $service->id,
                'error'      => $e->getMessage(),
            ]);

            if ($throwOnError) {
                throw $e;
            }

            return [];
        }
    }

    /**
     * Get active sessions for subscriber, re-throwing any RouterOS communication failure.
     * Used by operational workflows (such as session termination) that must fail closed.
     *
     * @param  PPPoEService  $service
     * @return array<int, array<string, mixed>>
     * @throws \Exception
     */
    public function getActiveSessionsForSubscriber(PPPoEService $service): array
    {
        return $this->listForSubscriber($service, true);
    }

    /**
     * Normalize a MAC address string for safe attribute comparison across systems.
     * Strips colons, hyphens, and dots, returning lowercase hexadecimal string.
     */
    public function normalizeMac(?string $mac): ?string
    {
        if ($mac === null) {
            return null;
        }

        $cleaned = strtolower(preg_replace('/[^a-f0-9]/i', '', $mac));

        return $cleaned !== '' ? $cleaned : null;
    }

    /**
     * List ALL active PPPoE sessions for a given router (operator view).
     * Used by the unified Active Sessions dashboard.
     *
     * @param  \App\Models\Router  $router
     * @return array<int, array<string, mixed>>
     */
    public function listAllForRouter(\App\Models\Router $router): array
    {
        try {
            $client = $this->clientFactory->make($router);
            $rows   = $client->query(new Query('/ppp/active/print'))->read();

            return array_map(fn(array $row) => $this->mapRouterOsRow($row), $rows);
        } catch (\Exception $e) {
            Log::warning('PPPoERouterSessionService: Failed to list all sessions', [
                'router_id' => $router->id,
                'router_ip' => $router->management_ip,
                'error'     => $e->getMessage(),
            ]);
            return [];
        }
    }

    /**
     * Disconnect a single PPPoE session by its RouterOS internal `.id`.
     *
     * The .id must be fetched from a prior listForSubscriber() call for the same router.
     * Callers must never accept an arbitrary RouterOS ID from external input without
     * re-verifying it belongs to the expected subscriber username.
     *
     * @param  PPPoEService  $service          The authorized AlphaConnect PPPoE service
     * @param  string        $routerSessionId  RouterOS internal `.id` (e.g. "*1A")
     * @throws RuntimeException         If the session is not found or doesn't match subscriber
     * @throws InvalidArgumentException If the service has no router assigned
     */
    public function disconnect(PPPoEService $service, string $routerSessionId): void
    {
        $routerSessionId = trim($routerSessionId);
        if ($routerSessionId === '') {
            throw new InvalidArgumentException('RouterOS session ID is required for disconnect.');
        }

        $username = $service->username;
        $client   = $this->makeClientForService($service);

        // Safety check: verify this session belongs to the expected PPPoE username
        $found = $client->query(
            (new Query('/ppp/active/print'))
                ->where('.id', $routerSessionId)
                ->where('name', $username)
        )->read();

        if (empty($found)) {
            throw new RuntimeException(
                "RouterOS session '{$routerSessionId}' not found or does not belong to '{$username}'."
            );
        }

        // Execute the disconnect using the verified RouterOS internal .id
        $client->query(
            (new Query('/ppp/active/remove'))->equal('.id', $routerSessionId)
        )->read();

        Log::info('PPPoERouterSessionService: Session disconnected via RouterOS', [
            'username'          => $username,
            'router_session_id' => $routerSessionId,
            'service_id'        => $service->id,
        ]);
    }

    /**
     * Map a raw RouterOS /ppp/active/print row to a normalized DTO.
     *
     * RouterOS field reference (RouterOS v7+):
     *  .id         → Internal RouterOS session identifier (for /ppp/active/remove)
     *  name        → PPPoE username (same as FreeRADIUS `username`)
     *  address     → Assigned IP address (= RADIUS framedipaddress)
     *  caller-id   → Client MAC address (= RADIUS callingstationid)
     *  uptime      → Duration string e.g. "2d3h10m5s"
     *  bytes-in    → Upload bytes from client perspective (= acctinputoctets)
     *  bytes-out   → Download bytes to client (= acctoutputoctets)
     *  service     → PPPoE service name on router
     *
     * @param  array<string, string>  $row       Raw RouterOS API row
     * @param  string|null            $username  Expected username (for assertions)
     * @return array<string, mixed>
     */
    protected function mapRouterOsRow(array $row, ?string $username = null): array
    {
        $bytesIn  = (int) ($row['bytes-in']  ?? 0);
        $bytesOut = (int) ($row['bytes-out'] ?? 0);

        return [
            // RouterOS-specific identifier (ONLY for /ppp/active/remove)
            'router_session_id' => $row['.id']       ?? null,

            // Session identity (matches FreeRADIUS username field)
            'username'          => $row['name']      ?? $username,

            // Network info
            'client_ip'         => $row['address']   ?? null,    // RouterOS 'address' = framed IP
            'client_mac'        => $row['caller-id'] ?? null,    // RouterOS 'caller-id' = calling station ID

            // Duration as RouterOS string (e.g. "2d3h10m5s")
            'uptime_raw'        => $row['uptime']    ?? null,
            'duration_seconds'  => $this->parseUptimeToSeconds($row['uptime'] ?? '0s'),

            // Traffic bytes
            'bytes_uploaded'    => $bytesIn,                     // client upload = bytes-in to router
            'bytes_downloaded'  => $bytesOut,                    // client download = bytes-out from router
            'mb_uploaded'       => round($bytesIn  / 1024 / 1024, 2),
            'mb_downloaded'     => round($bytesOut / 1024 / 1024, 2),

            // Metadata
            'service'           => $row['service']   ?? null,
            'session_source'    => 'routeros',       // Identifies data source in unified dashboard
        ];
    }

    /**
     * Parse a RouterOS uptime string into total seconds.
     * Handles formats: "2d3h10m5s", "45m30s", "1h5s", "30s", "1w2d"
     */
    protected function parseUptimeToSeconds(string $uptime): int
    {
        $seconds = 0;
        if (preg_match('/(\d+)w/', $uptime, $m)) $seconds += (int)$m[1] * 604800;
        if (preg_match('/(\d+)d/', $uptime, $m)) $seconds += (int)$m[1] * 86400;
        if (preg_match('/(\d+)h/', $uptime, $m)) $seconds += (int)$m[1] * 3600;
        if (preg_match('/(\d+)m/', $uptime, $m)) $seconds += (int)$m[1] * 60;
        if (preg_match('/(\d+)s/', $uptime, $m)) $seconds += (int)$m[1];
        return $seconds;
    }

    /**
     * Build a RouterOS API client from the PPPoE service's assigned router.
     *
     * Traverses: PPPoEService → NetworkService → Router
     *
     * @throws InvalidArgumentException  If the service has no router assigned
     */
    private function makeClientForService(PPPoEService $service): \RouterOS\Client
    {
        $router = $service->networkService?->router;

        if (!$router) {
            throw new InvalidArgumentException(
                "PPPoEService '{$service->username}' has no router assigned via NetworkService."
            );
        }

        return $this->clientFactory->make($router);
    }
}
