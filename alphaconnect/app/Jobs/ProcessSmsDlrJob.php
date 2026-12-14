<?php

namespace App\Jobs;

use App\Jobs\Concerns\InteractsWithTenantContext;
use App\Models\SmsDeliveryReport;
use App\Models\HotspotAccess;
use App\Models\SmsRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * ProcessSmsDlrJob
 *
 * Processes upstream provider delivery report (DLR) webhooks,
 * updates sms_requests status, and stores audit records in sms_delivery_reports.
 */
class ProcessSmsDlrJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, InteractsWithTenantContext, Queueable, SerializesModels;

    public function __construct(
        public array $payload
    ) {}

    public function handle(): void
    {
        $providerMsgId = $this->payload['data']['queue_uid'] 
            ?? ($this->payload['data']['message_id'] 
            ?? ($this->payload['queue_uid'] 
            ?? ($this->payload['message_id'] 
            ?? ($this->payload['id'] 
            ?? ($this->payload['provider_message_id'] ?? null)))));

        $ref = $this->payload['data']['reference']
            ?? ($this->payload['reference']
            ?? ($this->payload['request_reference']
            ?? ($this->payload['custom_id'] ?? null)));

        if (!$providerMsgId && !$ref) {
            Log::warning("ProcessSmsDlrJob: No provider message ID or reference in payload: " . json_encode($this->payload));
            return;
        }

        $rawStatus = strtolower(trim($this->payload['status'] ?? ($this->payload['data']['status'] ?? 'unknown')));
        $reason = $this->payload['message'] ?? ($this->payload['error'] ?? null);

        $normalizedStatus = 'unknown';
        $deliveredAt = null;
        $failedAt = null;

        if (in_array($rawStatus, ['delivered', 'delivrd', 'success', 'true', '1', 'sent'], true)) {
            $normalizedStatus = 'delivered';
            $deliveredAt = now();
        } elseif (in_array($rawStatus, ['failed', 'undelivered', 'undeliv', 'rejected', 'false', '0', 'expired'], true)) {
            $normalizedStatus = 'failed';
            $failedAt = now();
        } else {
            $normalizedStatus = $rawStatus;
        }

        $smsRequest = null;
        if ($providerMsgId) {
            $smsRequest = SmsRequest::where('provider_message_id', (string) $providerMsgId)->first();
        }
        if (!$smsRequest && $ref) {
            $smsRequest = SmsRequest::where('request_reference', (string) $ref)->first();
        }

        if ($smsRequest) {
            $this->runInTenantContext($smsRequest->tenant_id, function () use ($smsRequest, $normalizedStatus, $deliveredAt, $failedAt, $reason, $providerMsgId): void {
                $smsRequest->update([
                    'delivery_status' => $normalizedStatus,
                    'delivered_at'    => $deliveredAt ?: $smsRequest->delivered_at,
                    'status'          => $normalizedStatus === 'delivered' ? 'completed' : ($normalizedStatus === 'failed' ? 'failed' : $smsRequest->status),
                ]);

                if ($normalizedStatus === 'failed') {
                HotspotAccess::where('sms_expiry_sms_request_id', $smsRequest->id)
                    ->update(['sms_expiry_notified_at' => null]);
            }

            SmsDeliveryReport::create([
                'sms_request_id'      => $smsRequest->id,
                'provider_message_id' => (string) $providerMsgId,
                'status'              => $normalizedStatus,
                'delivered_at'        => $deliveredAt,
                'failed_at'           => $failedAt,
                'failure_reason'      => $reason,
                'raw_payload'         => json_encode($this->payload),
            ]);

            Log::info("ProcessSmsDlrJob: Updated SMS #{$smsRequest->id} to status: {$normalizedStatus}");
            });
        } else {
            Log::warning("ProcessSmsDlrJob: No SMS request matching provider Msg ID: {$providerMsgId}");
        }
    }
}
