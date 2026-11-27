<?php

namespace App\Services\RouterOs\Drivers;

use App\Models\Router;
use App\Services\RouterOs\Contracts\RouterOsDriverInterface;

/**
 * SimulatedRouterOsDriver
 *
 * Full in-memory hardware simulation for RouterOS v7.
 * Allows complete end-to-end testing, onboarding wizards, live metric sparklines,
 * and interface mapping without requiring physical MikroTik routers.
 */
class SimulatedRouterOsDriver implements RouterOsDriverInterface
{
    public function __construct(
        private readonly Router $router
    ) {}

    public function connect(): bool
    {
        return true;
    }

    public function query(string $endpoint, array $where = []): array
    {
        return match ($endpoint) {
            '/system/resource/print' => [$this->getSystemResource()],
            '/system/identity/print' => [['name' => $this->router->identity ?: $this->router->name]],
            '/interface/print'       => $this->getInterfaces(),
            '/ppp/active/print'      => $this->getSimulatedPppoeSessions(),
            '/ip/hotspot/active/print' => $this->getSimulatedHotspotSessions(),
            '/interface/sstp-client/print' => [[
                'name'             => 'alphaconnect-sstp',
                'connected'        => $this->router->sstp_status === 'connected' ? 'yes' : 'no',
                'uptime'           => '1d 04:12:30',
                'assigned-address' => $this->router->tunnel_ip ?: '10.16.6.2',
            ]],
            default => [],
        };
    }

    public function write(string $command, array $params = []): array
    {
        return [['.id' => '*sim_1', 'ret' => 'ok']];
    }

    public function ping(): bool
    {
        return true;
    }

    public function getSystemResource(): array
    {
        $live = $this->router->telemetry_live ?? [];

        return [
            'uptime'               => $live['uptime'] ?? '1d 3h',
            'version'              => $this->router->routeros_version ?: '7.15.2 (stable)',
            'build-time'           => '2026-05-10 12:45:00',
            'free-memory'          => $live['free_memory'] ?? 73400320,
            'total-memory'         => 134217728, // 128 MB
            'cpu'                  => 'MIPS 24Kc V7.4',
            'cpu-count'            => 1,
            'cpu-frequency'        => 600,
            'cpu-load'             => $live['cpu_load'] ?? 12,
            'free-hdd-space'       => 85200000,
            'total-hdd-space'      => 134217728,
            'architecture-name'    => $this->router->architecture ?: 'mipsbe',
            'board-name'           => $this->router->model ?: 'RB951Ui-2HnD',
            'platform'             => 'MikroTik',
        ];
    }

    public function getInterfaces(): array
    {
        if (! empty($this->router->interfaces_config)) {
            return $this->router->interfaces_config;
        }

        return [
            [
                'name'        => 'ether1',
                'default-name'=> 'ether1',
                'type'        => 'ether',
                'role'        => 'WAN',
                'running'     => 'true',
                'disabled'    => 'false',
                'mac-address' => '48:8F:5A:21:B3:01',
                'rx-byte'     => 1420580920,
                'tx-byte'     => 495810239,
            ],
            [
                'name'        => 'ether2',
                'default-name'=> 'ether2',
                'type'        => 'ether',
                'role'        => 'Hotspot LAN',
                'bridge'      => 'bridge-lan',
                'running'     => 'true',
                'disabled'    => 'false',
                'mac-address' => '48:8F:5A:21:B3:02',
                'rx-byte'     => 89201923,
                'tx-byte'     => 912083120,
            ],
            [
                'name'        => 'ether3',
                'default-name'=> 'ether3',
                'type'        => 'ether',
                'role'        => 'Hotspot LAN',
                'bridge'      => 'bridge-lan',
                'running'     => 'true',
                'disabled'    => 'false',
                'mac-address' => '48:8F:5A:21:B3:03',
                'rx-byte'     => 4510294,
                'tx-byte'     => 32109485,
            ],
            [
                'name'        => 'ether4',
                'default-name'=> 'ether4',
                'type'        => 'ether',
                'role'        => 'PPPoE',
                'bridge'      => 'bridge-pppoe',
                'running'     => 'true',
                'disabled'    => 'false',
                'mac-address' => '48:8F:5A:21:B3:04',
                'rx-byte'     => 1029384,
                'tx-byte'     => 8271629,
            ],
            [
                'name'        => 'ether5',
                'default-name'=> 'ether5',
                'type'        => 'ether',
                'role'        => 'Reserved',
                'running'     => 'false',
                'disabled'    => 'true',
                'mac-address' => '48:8F:5A:21:B3:05',
                'rx-byte'     => 0,
                'tx-byte'     => 0,
            ],
        ];
    }

    public function getActiveSessions(): array
    {
        $pppoe = $this->getSimulatedPppoeSessions();
        $hotspot = $this->getSimulatedHotspotSessions();

        return [
            'pppoe'   => $pppoe,
            'hotspot' => $hotspot,
            'total'   => count($pppoe) + count($hotspot),
        ];
    }

    private function getSimulatedPppoeSessions(): array
    {
        return [];
    }

    private function getSimulatedHotspotSessions(): array
    {
        $sessions = [];
        $liveCount = $this->router->telemetry_live['hotspot_sessions'] ?? 7;

        for ($i = 1; $i <= $liveCount; $i++) {
            $sessions[] = [
                '.id'          => "*hs_{$i}",
                'server'       => 'alphaconnect-hotspot',
                'user'         => "hs_user_00{$i}",
                'address'      => "10.5.50." . (10 + $i),
                'mac-address'  => sprintf('BC:D0:74:%02X:%02X:%02X', 12, 45, $i),
                'uptime'       => "{$i}5m",
                'bytes-in'     => 1024 * 1024 * $i * 5,
                'bytes-out'    => 1024 * 1024 * $i * 35,
            ];
        }

        return $sessions;
    }
}

