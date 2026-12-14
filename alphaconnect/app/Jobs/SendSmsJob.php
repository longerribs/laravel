<?php

namespace App\Jobs;

use App\Jobs\Concerns\InteractsWithTenantContext;
use App\Models\SmsRequest;
use App\Modules\Outreach\Services\SmsSendService;
use App\Modules\Outreach\Services\SmsWalletService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * SendSmsJob
 *
 * Dispatches an individual SMS request to TalkSasa HTTP API,
 * logs attempts/raw responses, debits tenant wallet on provider acceptance,
 * and refunds reserved units upon failure.
 */
class SendSmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, InteractsWithTenantContext, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 5;

    public function __construct(
        public int $smsRequestId
    ) {}

    public function handle(SmsWalletService $walletService): void
    {
        $smsRequest = SmsRequest::find($this->smsRequestId);

        if (!$smsRequest) {
            return;
        }

        $this->runInTenantContext($smsRequest->tenant_id, function () use ($smsRequest): void {
            app(SmsSendService::class)->processSmsRequest($smsRequest);
        });
    }
}
