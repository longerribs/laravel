<?php

namespace App\Services\AI\Tools\Read;

use App\Models\RadiusIdentity;
use App\Repositories\PPPoESessionRepository;
use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;

final class ListPppoeSessionsTool implements ReadTool
{
    public function __construct(
        private readonly PPPoESessionRepository $repository,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'list_pppoe_sessions',
            description: 'List currently active PPPoE sessions for this tenant.',
            label: 'Checking active PPPoE sessions...',
            parameters: [
                'properties' => [
                    'per_page' => ['type' => 'integer', 'min' => 1, 'max' => 25, 'default' => 10, 'description' => 'Items per page (1-25).'],
                    'page' => ['type' => 'integer', 'min' => 1, 'max' => 10, 'default' => 1, 'description' => 'Page number (1-10).'],
                ],
                'required' => [],
            ],
            phase: 'a',
            maxRows: 25,
        );
    }

    public function execute(ToolContext $ctx, array $args): ToolResult
    {
        $tenantId = (int) $ctx->tenant->id;
        if (! RadiusIdentity::where('tenant_id', $tenantId)->exists()) {
            return ToolResult::empty('No active PPPoE sessions for this workspace.', ['rows' => [], 'total' => 0, 'page' => 1], 'radius_db', $ctx->now->toIso8601String());
        }

        $perPage = (int) ($args['per_page'] ?? 10);
        $page = (int) ($args['page'] ?? 1);

        try {
            $paginator = $this->repository->getActiveSessions($perPage, $page, $tenantId);
        } catch (\Throwable) {
            return ToolResult::unavailable('RADIUS session database is currently unavailable.', 'radius_unavailable', 'radius_db');
        }

        $rows = [];
        foreach ($paginator->items() as $item) {
            $item = (array) $item;
            $rows[] = [
                'username' => $item['username'] ?? null,
                'started_at' => $item['started_at'] ?? $item['acctstarttime'] ?? null,
                'session_seconds' => $item['session_seconds'] ?? $item['acctsessiontime'] ?? null,
                'bytes_in' => $item['bytes_in'] ?? $item['acctinputoctets'] ?? 0,
                'bytes_out' => $item['bytes_out'] ?? $item['acctoutputoctets'] ?? 0,
            ];
        }

        $data = [
            'rows' => $rows,
            'total' => $paginator->total(),
            'page' => $page,
        ];

        if ($rows === []) {
            return ToolResult::empty('No active PPPoE sessions right now.', $data, 'radius_db', $ctx->now->toIso8601String());
        }

        return ToolResult::ok(
            'Found '.count($rows)." active PPPoE session(s) (total {$paginator->total()}).",
            $data,
            'radius_db',
            $ctx->now->toIso8601String(),
            count($rows),
            $paginator->total() > ($page * $perPage)
        );
    }
}

