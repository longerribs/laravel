<?php

namespace App\Services\RouterOs;

use App\Models\Router;
use App\Services\RouterOs\Contracts\RouterOsDriverInterface;
use App\Services\RouterOs\Drivers\NativeRouterOsDriver;
use App\Services\RouterOs\Drivers\SimulatedRouterOsDriver;
use InvalidArgumentException;
use RouterOS\Client;

/**
 * Creates a RouterOS API client or driver from an application Router record.
 */
class RouterOsClientFactory
{
    /**
     * Resolves an appropriate driver (Native or Simulated) for the router.
     */
    public function makeDriver(Router $router): RouterOsDriverInterface
    {
        // Use simulated driver if explicitly marked, simulation mode is on, or in local environment without endpoint
        if ($router->is_simulated || config('routeros.simulation_mode', false)) {
            return new SimulatedRouterOsDriver($router);
        }

        $host = $router->tunnel_ip ?: ($router->management_ip ?: $router->hostname);
        if (! $host) {
            return new SimulatedRouterOsDriver($router);
        }

        return new NativeRouterOsDriver($router);
    }

    /**
     * Build legacy Client for backwards compatibility with PPPoERouterSessionService.
     */
    public function make(Router $router): Client
    {
        $host = $router->tunnel_ip ?: ($router->management_ip ?: $router->hostname);
        $username = $router->api_username;
        $password = $router->secret_key;

        if (! $host || ! $username || ! $password) {
            throw new InvalidArgumentException(
                'Router must have management endpoint, API username, and API password configured.'
            );
        }

        return new Client([
            'host'           => $host,
            'user'           => $username,
            'pass'           => $password,
            'port'           => (int) ($router->api_port ?: ($router->api_ssl ? 8729 : 8728)),
            'ssl'            => (bool) $router->api_ssl,
            'timeout'        => (int) config('routeros.timeout', 10),
            'socket_timeout' => (int) config('routeros.socket_timeout', 30),
            'attempts'       => (int) config('routeros.attempts', 3),
            'delay'          => (int) config('routeros.delay', 1),
            'ssl_options'    => config('routeros.ssl_options', []),
        ]);
    }
}
