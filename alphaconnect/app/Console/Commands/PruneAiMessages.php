<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneAiMessages extends Command
{
    protected $signature = 'ai:prune-messages {--days= : Override configured retention days} {--dry-run : Report eligible messages without deleting them}';

    protected $description = 'Delete AI chat messages older than the configured retention period.';

    public function handle(): int
    {
        $days = max(1, (int) ($this->option('days') ?: config('ai.message_retention_days', 90)));
        $cutoff = now()->subDays($days);
        $query = DB::table('ai_messages')->where('created_at', '<', $cutoff);
        $eligible = (clone $query)->count();

        if ($this->option('dry-run')) {
            $this->info("[ai:prune-messages] {$eligible} message(s) older than {$days} day(s) would be deleted.");

            return self::SUCCESS;
        }

        $deleted = 0;
        $query->orderBy('id')->chunkById(500, function ($messages) use (&$deleted): void {
            $deleted += DB::table('ai_messages')
                ->whereIn('id', $messages->pluck('id'))
                ->delete();
        });

        $this->info("[ai:prune-messages] Deleted {$deleted} message(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}