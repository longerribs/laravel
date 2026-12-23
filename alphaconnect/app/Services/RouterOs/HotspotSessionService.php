<?php

namespace App\Services\RouterOs;

use App\Models\HotspotSite;
use InvalidArgumentException;
use RouterOS\Client;
use RouterOS\Query;
use RuntimeException;

/**
 * Provides live HotSpot session operations through RouterOS Native API.
 *
 * Native API is intentional here: `/ip/hotspot/active` is an operational
 * session resource and RouterOS supports removing an active entry to force a
 * disconnect. REST remains available for predictable router configuration.
 */
class HotspotSessionService
{
    public function __construct(private readonly RouterOsClientFactory $clientFactory) {}

    /**
     * Return active HotSpot users for the site's assigned router and configured server.
     *
     * @return list<array<string, mixed>>
     */
    public function list(HotspotSite $site): array
    {
        $client = $this->client($site);

        $query = new Query('/ip/hotspot/active/print');

        // Scope by site's configured HotSpot server name if present
        if (! empty($site->hotspot_server_name)) {
            $query->where('server', $site->hotspot_server_name);
        }

        return $client->query($query)->read();
    }

    /**
     * Find active sessions for one HotSpot username on the site.
     *
     * @return list<array<string, mixed>>
     */
    public function findByUsername(HotspotSite $site, string $username): array
    {
        $username = trim($username);
        if ($username === '') {
            throw new InvalidArgumentException('HotSpot username is required.');
        }

        $client = $this->client($site);

        $query = (new Query('/ip/hotspot/active/print'))->where('user', $username);

        if (! empty($site->hotspot_server_name)) {
            $query->where('server', $site->hotspot_server_name);
        }

        return $client->query($query)->read();
    }

    /**
     * Disconnect one active session by RouterOS internal ID.
     *
     * The ID must come from a prior read for the same site router; callers
     * must never accept an arbitrary RouterOS ID without site authorization.
     */
    public function disconnect(HotspotSite $site, string $sessionId, ?string $expectedUsername = null): void
    {
        $sessionId = trim($sessionId);
        if ($sessionId === '') {
            throw new InvalidArgumentException('HotSpot session ID is required.');
        }
        if ($expectedUsername !== null && trim($expectedUsername) === '') {
            throw new InvalidArgumentException('Expected HotSpot username cannot be empty.');
        }

        $client = $this->client($site);
        $query = (new Query('/ip/hotspot/active/print'))->where('.id', $sessionId);

        if (! empty($site->hotspot_server_name)) {
            $query->where('server', $site->hotspot_server_name);
        }

        $sessions = $client->query($query)->read();

        if ($sessions === []) {
            throw new RuntimeException('HotSpot active session was not found on this site.');
        }
        if ($expectedUsername !== null && ($sessions[0]['user'] ?? null) !== $expectedUsername) {
            throw new RuntimeException('HotSpot active session identity changed before disconnect.');
        }

        $client->query(
            (new Query('/ip/hotspot/active/remove'))->equal('.id', $sessionId)
        )->read();
    }

    /**
     * Build a client only after confirming the site has an assigned router.
     */
    private function client(HotspotSite $site): Client
    {
        if (! $site->router) {
            throw new InvalidArgumentException('HotSpot site has no application router assigned.');
        }

        return $this->clientFactory->make($site->router);
    }
}
