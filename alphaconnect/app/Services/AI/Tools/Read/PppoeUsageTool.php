<?php

namespace App\Services\AI\Tools\Read;

use App\Models\RadiusIdentity;
use App\Repositories\PPPoESessionRepository;
use App\Repositories\PPPoESubscriberRepository;
use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;

final class PppoeUsageTool implements ReadTool
{
    public function __construct(
        private readonly PPPoESessionRepository $sessionRepository,
        private readonly PPPoESubscriberRepository $subscriberRepository,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'pppoe_usage',
            description: 'Traffic usage for one PPPoE username over the last N days.',
            label: 'Checking PPPoE usage...',
            parameters: [
                'properties' => [
                    'username' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150, 'description' => 'PPPoE username.'],
                    'days' => ['type' => 'integer', 'min' => 1, 'max' => 90, 'default' => 30, 'description' => 'Number of days (1-90).'],
                ],
                'required' => ['username'],
            ],
            phase: 'a',
            maxRows: 30,
        );
    }

    public function execute(ToolContext $ctx, array $args): ToolResult
    {
        $username = (string) $args['username'];
        $tenantId = (int) $ctx->tenant->id;

        // Mandatory tenant ownership gate: getSubscriberUsage() is a global radacct query without tenant filter
        $ownsIdentity = RadiusIdentity::where('tenant_id', $tenantId)
            ->where('username', $username)
            ->exists();

        if (! $ownsIdentity && $this->subscriberRepository->getByUsername($username, $tenantId) === null) {
            return ToolResult::notFound("PPPoE subscriber '{$username}' was not found in this workspace.", 'pppoe_db');
        }

        $days = (int) ($args['days'] ?? 30);

        try {
            $usage = $this->sessionRepository->getSubscriberUsage($username, $days);
        } catch (\Throwable) {
            return ToolResult::unavailable('RADIUS usage database is currently unavailable.', 'radius_unavailable', 'radius_db');
        }

        $daily = array_slice(array_values((array) ($usage['daily_usage'] ?? [])), -30);

        return ToolResult::ok(
            "Usage summary for '{$username}' over the last {$days} day(s).",
            [
                'username' => $username,
                'online' => (bool) ($usage['online'] ?? false),
                'active_sessions' => (int) ($usage['active_sessions'] ?? 0),
                'total_sessions' => (int) ($usage['total_sessions'] ?? 0),
                'lifetime_upload_gb' => $usage['lifetime_upload_gb'] ?? 0,
                'lifetime_download_gb' => $usage['lifetime_download_gb'] ?? 0,
                'last_seen_at' => $usage['last_seen_at'] ?? null,
                'daily_usage' => $daily,
            ],
            'radius_db',
            $ctx->now->toIso8601String(),
            count($daily)
        );
    }
}

