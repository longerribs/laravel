<?php

namespace App\Console\Commands;

use App\Models\AiToolAction;
use App\Models\AiToolCall;
use Illuminate\Console\Command;

class PruneAiToolCalls extends Command
{
    protected $signature = 'ai:prune-tool-data {--days= : Retention period in days for R0/R1-R3 logs (defaults to ai.message_retention_days)}';

    protected $aliases = ['ai:tool-calls:prune'];

    protected $description = 'Expire stale ai_tool_actions proposals and prune expired ai_tool_calls and ai_tool_actions rows.';

    public function handle(): int
    {
        $days = max(1, (int) ($this->option('days') ?: config('ai.message_retention_days', 90)));

        $expired = AiToolAction::where('status', AiToolAction::STATUS_PROPOSED)
            ->where('expires_at', '<=', now())
            ->update(['status' => AiToolAction::STATUS_EXPIRED, 'updated_at' => now()]);

        $prunedCalls = AiToolCall::where('created_at', '<', now()->subDays($days))->delete();

        $prunedStaleActions = AiToolAction::whereIn('status', [
            AiToolAction::STATUS_EXPIRED,
            AiToolAction::STATUS_CANCELLED,
            AiToolAction::STATUS_PROPOSED,
        ])->where('created_at', '<', now()->subDays(7))->delete();

        $prunedR13Actions = AiToolAction::whereIn('status', [
            AiToolAction::STATUS_EXECUTED,
            AiToolAction::STATUS_FAILED,
        ])->whereIn('risk_tier', ['R1', 'R2', 'R3'])
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $prunedR4Actions = AiToolAction::whereIn('status', [
            AiToolAction::STATUS_EXECUTED,
            AiToolAction::STATUS_FAILED,
        ])->where('risk_tier', 'R4')
            ->where('created_at', '<', now()->subDays(365))
            ->delete();

        $this->info("Expired {$expired} proposal(s); pruned {$prunedCalls} call(s), {$prunedStaleActions} stale action(s), {$prunedR13Actions} R1-R3 action(s), {$prunedR4Actions} R4 action(s).");

        return self::SUCCESS;
    }
}
