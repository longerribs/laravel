<?php

namespace App\Console\Commands;

use App\Modules\Outreach\Services\SmsSendService;
use Illuminate\Console\Command;

class ProcessPendingSms extends Command
{
    protected $signature = 'sms:process-pending {--limit=50}';

    protected $description = 'Retry any pending SMS requests via the TalkSasa fast-path provider and update wallet state.';

    public function handle(SmsSendService $smsSendService): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $count = $smsSendService->processPendingSmsRequests($limit);

        $this->info("[sms:process-pending] Processed {$count} pending SMS request(s). ");

        return self::SUCCESS;
    }
}
