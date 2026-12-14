<?php

namespace App\Http\Controllers;

use App\Models\AiConversation;
use App\Models\AiToolAction;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\AI\Tools\Contracts\WriteTool;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AIActionController extends Controller
{
    public function confirm(Request $request, int $action, ToolRegistry $registry): JsonResponse
    {
        $user = $request->user();
        $tenantId = $user?->tenant_id;
        $tenant = $tenantId ? Tenant::find($tenantId) : null;

        if (! $tenant) {
            return response()->json(['message' => 'An active tenant is required.'], 409);
        }

        $membership = TenantUser::where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        if (! $membership) {
            return response()->json(['message' => 'Active workspace membership is required.'], 403);
        }

        $role = (string) ($membership->role ?: 'viewer');

        $record = AiToolAction::where('id', $action)
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->first();

        if (! $record) {
            return response()->json(['message' => 'Action not found.'], 404);
        }

        if (! $this->isRoleAllowedForTier($role, $record->risk_tier)) {
            return response()->json(['message' => 'Your role is not permitted to confirm this action.'], 403);
        }

        if ($record->risk_tier === 'R4') {
            if (! (bool) config('ai.tools.r4_enabled', false)) {
                return response()->json(['message' => 'R4 destructive/provisioning tools are disabled.'], 403);
            }
            $expectedTarget = (string) ($record->proposed_payload['confirm_target'] ?? '');
            $providedTarget = trim((string) $request->input('confirm_text', ''));
            if ($expectedTarget === '' || $providedTarget !== $expectedTarget) {
                return response()->json([
                    'message' => 'Typed confirmation does not match the target.',
                    'expected_target' => $expectedTarget,
                ], 422);
            }
        }

        if ($record->expires_at->isPast() && $record->status === AiToolAction::STATUS_PROPOSED) {
            $record->update(['status' => AiToolAction::STATUS_EXPIRED]);

            return response()->json(['message' => 'This action proposal has expired.'], 409);
        }

        $tool = $registry->get($record->tool_name);
        if (! $tool instanceof WriteTool) {
            return response()->json(['message' => 'Tool is no longer available.'], 409);
        }

        // Single-use atomic claim
        $claimed = DB::transaction(function () use ($record, $user): bool {
            $affected = AiToolAction::where('id', $record->id)
                ->where('tenant_id', $record->tenant_id)
                ->where('user_id', $record->user_id)
                ->where('status', AiToolAction::STATUS_PROPOSED)
                ->where('expires_at', '>', now())
                ->update([
                    'status' => AiToolAction::STATUS_CONFIRMED,
                    'confirmed_at' => now(),
                    'confirmed_by_user_id' => $user->id,
                    'updated_at' => now(),
                ]);

            return $affected === 1;
        });

        if (! $claimed) {
            return response()->json(['message' => 'Action has already been confirmed, cancelled, or expired.'], 409);
        }

        $record->refresh();

        $conversation = $record->conversation ?? new AiConversation([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
        ]);

        $ctx = new ToolContext(
            tenant: $tenant,
            user: $user,
            membership: $membership,
            role: $role,
            conversation: $conversation,
            requestId: (string) Str::uuid(),
            now: now($tenant->timezone ?: config('app.timezone', 'Africa/Nairobi')),
            flags: (array) config('ai.tools', []),
            canUseTools: true,
            liveRouter: (bool) config('ai.tools.live_router_calls', false),
        );

        try {
            $result = $tool->execute($ctx, (array) $record->proposed_payload, $record->idempotency_key);
            $record->update([
                'status' => AiToolAction::STATUS_EXECUTED,
                'executed_at' => now(),
                'result' => $result->toArray(),
            ]);

            return response()->json([
                'action_id' => $record->id,
                'status' => AiToolAction::STATUS_EXECUTED,
                'result' => $result->toArray(),
            ]);
        } catch (\Throwable $e) {
            $record->update([
                'status' => AiToolAction::STATUS_FAILED,
                'error_code' => 'execution_failed',
                'error_message' => Str::limit($e->getMessage(), 255, ''),
            ]);

            return response()->json([
                'action_id' => $record->id,
                'status' => AiToolAction::STATUS_FAILED,
                'message' => 'Action execution failed.',
            ], 500);
        }
    }

    public function cancel(Request $request, int $action): JsonResponse
    {
        $user = $request->user();
        $tenantId = $user?->tenant_id;

        if (! $tenantId) {
            return response()->json(['message' => 'An active tenant is required.'], 409);
        }

        $affected = AiToolAction::where('id', $action)
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->where('status', AiToolAction::STATUS_PROPOSED)
            ->update([
                'status' => AiToolAction::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'updated_at' => now(),
            ]);

        if ($affected === 0) {
            return response()->json(['message' => 'Action not found or cannot be cancelled.'], 404);
        }

        return response()->json([
            'action_id' => $action,
            'status' => AiToolAction::STATUS_CANCELLED,
        ]);
    }

    private function isRoleAllowedForTier(string $role, string $riskTier): bool
    {
        return match ($riskTier) {
            'R4' => $role === 'owner',
            'R1', 'R2', 'R3' => in_array($role, ['owner', 'admin'], true),
            default => true,
        };
    }
}

