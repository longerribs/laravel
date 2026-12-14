<?php

namespace App\Services\AI\Tools\Write;

use App\Models\Voucher;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolDefinition;
use App\Services\AI\Tools\ToolProposal;
use App\Services\AI\Tools\ToolResult;

final class DeleteVoucherTool implements WriteTool
{
    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'delete_voucher',
            description: 'Propose deleting a hotspot voucher (R4, owner-only, typed confirmation).',
            label: 'Preparing voucher deletion...',
            parameters: [
                'properties' => [
                    'voucher_id' => ['type' => 'integer', 'min' => 1, 'description' => 'Voucher ID.'],
                ],
                'required' => ['voucher_id'],
            ],
            phase: 'b',
            maxRows: 1,
            riskTier: 'R4',
            allowedRoles: ['owner'],
        );
    }

    public function propose(ToolContext $ctx, array $args): ToolProposal|ToolResult
    {
        $voucher = Voucher::where('tenant_id', $ctx->tenant->id)->where('id', (int) $args['voucher_id'])->first();
        if (! $voucher) {
            return ToolResult::notFound('Voucher not found in this workspace.');
        }

        return new ToolProposal(
            summary: "Delete voucher '{$voucher->code}'.",
            proposedPayload: ['voucher_id' => $voucher->id, 'confirm_target' => $voucher->code],
            preview: ['voucher_id' => $voucher->id, 'code' => $voucher->code, 'confirm_target' => $voucher->code],
        );
    }

    public function execute(ToolContext $ctx, array $proposedPayload, string $idempotencyKey): ToolResult
    {
        $voucher = Voucher::where('tenant_id', $ctx->tenant->id)->where('id', (int) $proposedPayload['voucher_id'])->first();
        if (! $voucher) {
            return ToolResult::notFound('Voucher not found in this workspace.');
        }

        $code = $voucher->code;
        $voucher->delete();

        return ToolResult::ok("Deleted voucher '{$code}'.", ['deleted' => true, 'code' => $code], 'vouchers_db', now()->toIso8601String(), 1);
    }
}

