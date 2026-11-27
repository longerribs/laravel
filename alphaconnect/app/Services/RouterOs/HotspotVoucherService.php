<?php

namespace App\Services\RouterOs;

use App\Models\HotspotVoucher;
use InvalidArgumentException;
use RouterOS\Query;
use RuntimeException;

class HotspotVoucherService
{
    public function __construct(private readonly RouterOsClientFactory $clientFactory)
    {
    }

    public function remove(HotspotVoucher $voucher): void
    {
        if (! $voucher->router) {
            return;
        }

        $client = $this->clientFactory->make($voucher->router);
        $users = $client->query(
            (new Query('/ip/hotspot/user/print'))->where('name', $voucher->code)
        )->read();

        foreach ($users as $user) {
            if (! empty($user['.id'])) {
                $client->query(
                    (new Query('/ip/hotspot/user/remove'))->equal('.id', $user['.id'])
                )->read();
            }
        }
    }

    public function provision(HotspotVoucher $voucher): void
    {
        if (! $voucher->router) {
            throw new InvalidArgumentException('Voucher has no assigned router.');
        }

        $client = $this->clientFactory->make($voucher->router);
        $query = (new Query('/ip/hotspot/user/add'))
            ->equal('name', $voucher->code)
            ->equal('password', $voucher->code)
            ->equal('profile', 'default')
            ->equal('limit-uptime', max(1, (int) $voucher->duration_minutes) . 'm');

        if ($voucher->plan?->mikrotik_rate_limit) {
            $query->equal('rate-limit', $voucher->plan->mikrotik_rate_limit);
        }

        if ($voucher->data_limit_mb) {
            $query->equal('limit-bytes-total', (string) ($voucher->data_limit_mb * 1024 * 1024));
        }

        $client->query($query)->read();
    }

    public function extend(HotspotVoucher $voucher, int $hours): void
    {
        if (! $voucher->router) {
            return;
        }

        $client = $this->clientFactory->make($voucher->router);
        $users = $client->query(
            (new Query('/ip/hotspot/user/print'))->where('name', $voucher->code)
        )->read();

        foreach ($users as $user) {
            if (! empty($user['.id'])) {
                $client->query(
                    (new Query('/ip/hotspot/user/set'))
                        ->equal('.id', $user['.id'])
                        ->equal('limit-uptime', ($hours * 60) . 'm')
                )->read();
            }
        }
    }
}