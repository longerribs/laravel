<?php

namespace App\Services\RouterOs\Contracts;

interface RouterOsDriverInterface
{
    /**
     * Connect or verify connection to the RouterOS instance.
     */
    public function connect(): bool;

    /**
     * Execute a print query command against the RouterOS API.
     *
     * @param string $endpoint E.g. '/system/resource/print'
     * @param array $where Filter parameters
     * @return array
     */
    public function query(string $endpoint, array $where = []): array;

    /**
     * Execute a state-mutating command on RouterOS.
     *
     * @param string $command E.g. '/system/reboot'
     * @param array $params Parameters for the command
     * @return array
     */
    public function write(string $command, array $params = []): array;

    /**
     * Check if the router is reachable via API.
     */
    public function ping(): bool;

    /**
     * Retrieve system resources (CPU, RAM, Uptime, Version, Board).
     */
    public function getSystemResource(): array;

    /**
     * List physical and virtual interfaces.
     */
    public function getInterfaces(): array;

    /**
     * List active subscriber sessions (Hotspot + PPPoE).
     */
    public function getActiveSessions(): array;
}

