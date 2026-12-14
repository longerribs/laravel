<?php

namespace App\Services\Hotspot;

use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\AI\Tools\Support\PayloadShaper;

final class HotspotAudienceService
{
    public function __construct(
        private readonly PayloadShaper $shaper,
    ) {}

    /**
     * Return deduplicated customers expiring within $windowDays (no raw phone numbers).
     *
     * @return array{
     *   customers: list<array{id: int|null, masked_phone: string|null, expiry: string|null, site_name: string|null, service_type: string}>,
     *   counts: array{total: int, pppoe: int, hotspot: int}
     * }
     */
    public function expiring(Tenant $tenant, int $windowDays = 3, ?int $siteId = null): array
    {
        $windowDays = max(1, min(30, $windowDays));
        $now = now();
        $cutoff = $now->copy()->addDays($windowDays);

        $byKey = [];
        $pppoeCount = 0;
        $hotspotCount = 0;

        // 1. Hotspot accesses expiring soon
        $hotspotQuery = HotspotAccess::query()
            ->where('tenant_id', $tenant->id)
            ->whereBetween('expires_at', [$now, $cutoff])
            ->with(['customer:id,phone', 'site:id,name']);

        if ($siteId !== null) {
            $hotspotQuery->where('site_id', $siteId);
        }

        foreach ($hotspotQuery->get() as $access) {
            $key = $access->customer_id ? 'c:'.$access->customer_id : 'h:'.$access->id;
            if (isset($byKey[$key])) {
                continue;
            }
            $hotspotCount++;
            $byKey[$key] = [
                'id' => $access->customer_id ? (int) $access->customer_id : null,
                'masked_phone' => $this->shaper->redactPhone($access->customer?->phone),
                'expiry' => $access->expires_at?->toIso8601String(),
                'site_name' => $access->site?->name,
                'service_type' => 'hotspot',
            ];
        }

        // 2. Subscriptions expiring soon (when not filtered to a hotspot site)
        if ($siteId === null) {
            $subs = Subscription::query()
                ->where('tenant_id', $tenant->id)
                ->expiringSoon($windowDays)
                ->with('customer:id,phone')
                ->get();

            foreach ($subs as $sub) {
                $key = $sub->customer_id ? 'c:'.$sub->customer_id : 's:'.$sub->id;
                if (isset($byKey[$key])) {
                    continue;
                }
                $pppoeCount++;
                $byKey[$key] = [
                    'id' => $sub->customer_id ? (int) $sub->customer_id : null,
                    'masked_phone' => $this->shaper->redactPhone($sub->customer?->phone),
                    'expiry' => $sub->current_period_ends_at?->toIso8601String(),
                    'site_name' => null,
                    'service_type' => 'pppoe',
                ];
            }
        }

        $customers = array_values($byKey);

        return [
            'customers' => $customers,
            'counts' => [
                'total' => count($customers),
                'pppoe' => $pppoeCount,
                'hotspot' => $hotspotCount,
            ],
        ];
    }

    public function siteBelongsToTenant(Tenant $tenant, int $siteId): bool
    {
        return HotspotSite::where('tenant_id', $tenant->id)->where('id', $siteId)->exists();
    }
}

