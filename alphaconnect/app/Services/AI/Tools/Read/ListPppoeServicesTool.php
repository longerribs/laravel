<?php

namespace App\Services\AI\Tools\Read;

use App\Repositories\PPPoESubscriberRepository;
use App\Services\AI\Tools\Contracts\ReadTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolResult;

final class ListPppoeServicesTool implements ReadTool
{
    public function __construct(
        private readonly PPPoESubscriberRepository $repository,
    ) {}

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'list_pppoe_services',
            description: 'List PPPoE subscriber accounts, optionally filtered by status or username.',
            label: 'Listing PPPoE services...',
            parameters: [
                'properties' => [
                    'status' => [
                        'type' => 'string',
                        'enum' => ['active', 'inactive', 'suspended'],
                        'description' => 'Optional status filter.',
                    ],
                    'search' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Optional username search filter.'],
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
        $filters = [];
        if (! empty($args['status'])) {
            $filters['status'] = (string) $args['status'];
        }
        if (! empty($args['search'])) {
            $filters['search'] = (string) $args['search'];
        }

        $perPage = (int) ($args['per_page'] ?? 10);
        $page = (int) ($args['page'] ?? 1);

        if ($page === 1) {
            $paginator = $this->repository->getAll((int) $ctx->tenant->id, $filters, $perPage);
            $items = $paginator->items();
            $total = $paginator->total();
        } else {
            // Fetch up to page * perPage so we can slice cleanly without modifying repository signature
            $paginator = $this->repository->getAll((int) $ctx->tenant->id, $filters, $perPage * $page);
            $all = $paginator->items();
            $items = array_slice($all, ($page - 1) * $perPage, $perPage);
            $total = $paginator->total();
        }

        $rows = [];
        foreach ($items as $service) {
            $rows[] = [
                'username' => $service->username,
                'status' => $service->networkService?->status ?? 'unknown',
                'service_name' => $service->service_name,
                'customer_name' => $service->networkService?->customer?->name,
            ];
        }

        $data = [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];

        if ($rows === []) {
            return ToolResult::empty('No PPPoE services matched the criteria.', $data, 'pppoe_db', $ctx->now->toIso8601String());
        }

        return ToolResult::ok(
            'Found '.count($rows)." PPPoE service(s) (total {$total}).",
            $data,
            'pppoe_db',
            $ctx->now->toIso8601String(),
            count($rows),
            $total > ($page * $perPage)
        );
    }
}

