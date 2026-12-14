<?php

namespace App\Services\AI\Tools\Write;

use App\Models\HotspotSite;
use App\Models\HotspotVoucher;
use App\Models\Package;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;
use Illuminate\Support\Str;

final class GenerateVouchersTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'generate_vouchers',
            description: 'Propose generating a batch of hotspot vouchers for a site and package (requires confirmation; capped).',
            label: 'Preparing voucher batch...',
            parameters: [
                'properties' => [
                    'site_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Hotspot site ID.'],
                    'package_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Package ID.'],
                    'quantity' => ['type' => 'integer', 'min' => 1, 'max' => 50, 'description' => 'Number of vouchers (1-50).'],
                ],
                'required' => ['site_id', 'package_id', 'quantity'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R3',
            allowedRoles: ['owner', 'admin'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $site = HotspotSite::where('tenant_id', $ctx->tenant->id)->where('id', (int) $args['site_id'])->first();
        if (! $site) {
            return ToolResult::notFound('Hotspot site not found in this workspace.');
        }

        $package = Package::where('tenant_id', $ctx->tenant->id)->where('id', (int) $args['package_id'])->first();
        if (! $package) {
            return ToolResult::notFound('Package not found in this workspace.');
        }

        $quantity = (int) $args['quantity'];
        $cap = (int) config('ai.tools.max_vouchers_per_run', 50);
        if ($quantity > $cap) {
            return ToolResult::failure(ToolResult::STATUS_INVALID_ARGS, "Quantity exceeds per-run cap of {$cap}.", 'cap_exceeded');
        }

        return new ToolProposal(
            summary: "Generate {$quantity} voucher(s) for {$site->name} ({$package->name}).",
            proposedPayload: ['site_id' => $site->id, 'package_id' => $package->id, 'quantity' => $quantity],
            preview: ['site' => $site->name, 'package' => $package->name, 'quantity' => $quantity],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $quantity = (int) $proposedPayload['quantity'];
        $site = HotspotSite::where('tenant_id', $ctx->tenant->id)
            ->where('id', (int) $proposedPayload['site_id'])
            ->first();
        $package = Package::where('tenant_id', $ctx->tenant->id)
            ->where('id', (int) $proposedPayload['package_id'])
            ->first();
        if (! $site || ! $package) {
            return ToolResult::notFound('Hotspot site or package not found in this workspace.');
        }

        $codes = [];
        for ($i = 0; $i < $quantity; $i++) {
            $code = strtoupper(Str::random(8));
            HotspotVoucher::create([
                'tenant_id' => $ctx->tenant->id,
                'plan_id' => $package->id,
                'router_id' => $site->router_id,
                'code' => $code,
                'price' => $package->price,
                'duration_minutes' => $package->duration_hours ? (int) $package->duration_hours * 60 : null,
                'status' => 'available',
            ]);
            $codes[] = $code;
        }

        return ToolResult::ok(
            "Generated {$quantity} voucher(s).",
            ['quantity' => $quantity, 'sample_codes' => array_slice($codes, 0, 5)],
            'vouchers_db',
            now()->toIso8601String(),
            $quantity
        );
    }
}

