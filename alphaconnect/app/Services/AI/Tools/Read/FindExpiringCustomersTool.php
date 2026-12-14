<?php

namespace App\Services\AI\Tools\Read;

use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;
use App\Services\Hotspot\HotspotAudienceService;

final class FindExpiringCustomersTool implements ReadTool
{
    public function __construct(
        private readonly HotspotAudienceService $audienceService,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'find_expiring_customers',
            description: 'Find customers whose hotspot access or subscription expires within N days (masked phones, no raw PII).',
            label: 'Checking expiring customers...',
            parameters: [
                'properties' => [
                    'window_days' => ['type' => 'integer', 'min' => 1, 'max' => 30, 'default' => 3, 'description' => 'Days ahead to check (1-30).'],
                    'site_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Optional hotspot site ID.'],
                ],
                'required' => [],
            ],
            phase: 'a',
            maxRows: 25,
            riskTier: 'R0',
        );
    }

    public function execute(ToolContext $ctx, array $args): ToolResult
    {
        $siteId = isset($args['site_id']) ? (int) $args['site_id'] : null;
        if ($siteId !== null && ! $this->audienceService->siteBelongsToTenant($ctx->tenant, $siteId)) {
            return ToolResult::notFound('Hotspot site not found in this workspace.');
        }

        $windowDays = (int) ($args['window_days'] ?? 3);
        $audience = $this->audienceService->expiring($ctx->tenant, $windowDays, $siteId);
        $counts = $audience['counts'];

        if ($counts['total'] === 0) {
            return ToolResult::empty(
                "No customers expiring in the next {$windowDays} day(s).",
                ['window_days' => $windowDays, 'counts' => $counts, 'rows' => []],
                'audience_db',
                $ctx->now->toIso8601String()
            );
        }

        return ToolResult::ok(
            "Found {$counts['total']} customer(s) expiring in the next {$windowDays} day(s) ({$counts['hotspot']} hotspot, {$counts['pppoe']} PPPoE).",
            [
                'window_days' => $windowDays,
                'counts' => $counts,
                'rows' => $audience['customers'],
            ],
            'audience_db',
            $ctx->now->toIso8601String(),
            count($audience['customers'])
        );
    }
}

