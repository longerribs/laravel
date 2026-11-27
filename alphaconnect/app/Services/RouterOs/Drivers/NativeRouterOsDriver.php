<?php

namespace App\Services\RouterOs\Drivers;

use App\Models\Router;
use App\Services\RouterOs\Contracts\RouterOsDriverInterface;
use Exception;
use Illuminate\Support\Facades\Log;
use RouterOS\Client;
use RouterOS\Query;

class NativeRouterOsDriver implements RouterOsDriverInterface
{
    private ?Client $client = null;

    public function __construct(
        private readonly Router $router
    ) {}

    public function connect(): bool
    {
        if ($this->client !== null) {
            return true;
        }

        $host = $this->router->tunnel_ip ?: ($this->router->management_ip ?: $this->router->hostname);
        $username = $this->router->api_username;
        $password = $this->router->secret_key;

        if (! $host || ! $username || ! $password) {
            return false;
        }

        try {
            $this->client = new Client([
                'host'           => $host,
                'user'           => $username,
                'pass'           => $password,
                'port'           => (int) ($this->router->api_port ?: ($this->router->api_ssl ? 8729 : 8728)),
                'ssl'            => (bool) $this->router->api_ssl,
                'timeout'        => (int) config('routeros.timeout', 4),
                'socket_timeout' => (int) config('routeros.socket_timeout', 6),
                'attempts'       => 1,
                'delay'          => 1,
            ]);

            return true;
        } catch (Exception $e) {
            Log::warning("NativeRouterOsDriver: Failed to connect to Router #{$this->router->id}: " . $e->getMessage());
            return false;
        }
    }

    public function query(string $endpoint, array $where = []): array
    {
        if (! $this->connect()) {
            return [];
        }

        try {
            $query = new Query($endpoint);
            foreach ($where as $key => $val) {
                $query->where($key, $val);
            }

            return $this->client->query($query)->read();
        } catch (Exception $e) {
            Log::error("NativeRouterOsDriver query error on {$endpoint}: " . $e->getMessage());
            return [];
        }
    }

    public function write(string $command, array $params = []): array
    {
        if (! $this->connect()) {
            return [];
        }

        try {
            $query = new Query($command);
            foreach ($params as $key => $val) {
                $query->equal($key, (string) $val);
            }

            return $this->client->query($query)->read();
        } catch (Exception $e) {
            Log::error("NativeRouterOsDriver write error on {$command}: " . $e->getMessage());
            return [];
        }
    }

    public function ping(): bool
    {
        return $this->connect();
    }

    public function getSystemResource(): array
    {
        $rows = $this->query('/system/resource/print');
        return $rows[0] ?? [];
    }

    public function getInterfaces(): array
    {
        return $this->query('/interface/print');
    }

    public function getActiveSessions(): array
    {
        $pppoe = $this->query('/ppp/active/print');
        $hotspot = $this->query('/ip/hotspot/active/print');

        return [
            'pppoe'   => $pppoe,
            'hotspot' => $hotspot,
            'total'   => count($pppoe) + count($hotspot),
        ];
    }
}

