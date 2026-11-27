<?php

namespace App\Services\RouterOs;

use App\Models\HotspotSite;
use InvalidArgumentException;
use RouterOS\Client;
use RouterOS\Query;
use RuntimeException;

/**
 * Reads and updates the RouterOS HotSpot profile assigned to an application site.
 *
 * This service changes only RouterOS configuration. Authentication and
 * accounting remain the responsibility of the existing FreeRADIUS setup.
 */
class HotspotProfileService
{
    public function __construct(private readonly RouterOsClientFactory $clientFactory)
    {
    }

    /**
     * Inspect the RouterOS server and profile associated with a site.
     *
     * @return array{router: array, hotspot_server: array, profile: array}
     */
    public function inspect(HotspotSite $site): array
    {
        [$client, $server, $profile] = $this->resolveProfile($site);

        return [
            'router' => [
                'id' => $site->router?->id,
                'name' => $site->router?->name,
                'host' => $site->router?->management_ip ?: $site->router?->hostname,
            ],
            'hotspot_server' => $server,
            'profile' => $profile,
        ];
    }

    /**
     * Point the resolved RouterOS profile at a generated HTML directory.
     */
    public function setHtmlDirectoryOverride(HotspotSite $site, string $directory): array
    {
        [, $server, $profile] = $this->resolveProfile($site);
        $client = $this->clientFactory->make($site->router);
        $profileId = $profile['.id'] ?? null;

        if (! $profileId) {
            throw new RuntimeException('RouterOS HotSpot profile did not include an internal ID.');
        }

        $client->query(
            (new Query('/ip/hotspot/profile/set'))
                ->equal('.id', $profileId)
                ->equal('html-directory-override', $directory)
        )->read();

        $updated = $client->query(
            (new Query('/ip/hotspot/profile/print'))->where('name', $profile['name'] ?? '')
        )->read();

        return [
            'hotspot_server' => $server,
            'profile' => $updated[0] ?? $profile,
            'directory' => $directory,
        ];
    }

    /**
     * Resolve the RouterOS HotSpot server and its assigned profile.
     *
     * @return array{0: Client, 1: array, 2: array}
     */
    private function resolveProfile(HotspotSite $site): array
    {
        $router = $site->router;
        if (! $router) {
            throw new InvalidArgumentException('HotSpot site has no application router assigned.');
        }

        $client = $this->clientFactory->make($router);
        $servers = $client->query('/ip/hotspot/print')->read();
        $server = collect($servers)->first(function (array $candidate) use ($site): bool {
            return ! $site->hotspot_server_name || ($candidate['name'] ?? null) === $site->hotspot_server_name;
        });

        if (! $server) {
            throw new RuntimeException('Configured RouterOS HotSpot server was not found.');
        }

        $profileName = $server['profile'] ?? null;
        if (! $profileName) {
            throw new RuntimeException('RouterOS HotSpot server has no profile assigned.');
        }

        $profiles = $client->query(
            (new Query('/ip/hotspot/profile/print'))->where('name', $profileName)
        )->read();
        $profile = collect($profiles)->first();

        if (! $profile) {
            throw new RuntimeException('RouterOS HotSpot profile was not found.');
        }

        return [$client, $server, $profile];
    }
}
