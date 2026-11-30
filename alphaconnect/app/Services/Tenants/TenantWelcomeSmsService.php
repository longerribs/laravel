<?php

namespace App\Services\Tenants;

use App\Models\Tenant;
use App\Models\TenantOnboarding;
use App\Modules\Outreach\Services\SmsSendService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class TenantWelcomeSmsService
{
    public function __construct(
        private readonly SmsSendService $sms,
    ) {}

    public function sendOnce(Tenant $tenant, string $ownerName): void
    {
        $claimed = DB::transaction(function () use ($tenant): bool {
            $onboarding = TenantOnboarding::query()
                ->where('tenant_id', $tenant->id)
                ->lockForUpdate()
                ->first();

            if (! $onboarding || $onboarding->status !== 'ready' || $onboarding->welcome_sms_attempted_at) {
                return false;
            }

            $onboarding->update([
                'welcome_sms_attempted_at' => now(),
                'welcome_sms_error' => 'Delivery confirmation is pending.',
            ]);

            return true;
        });

        if (! $claimed) {
            return;
        }

        try {
            $sent = $this->send($tenant, $ownerName);
        } catch (Throwable $exception) {
            Log::channel('sms')->warning('Tenant welcome SMS attempt failed.', [
                'tenant_id' => $tenant->id,
                'exception' => get_class($exception),
            ]);
            $sent = false;
        }

        TenantOnboarding::query()->where('tenant_id', $tenant->id)->update([
            'welcome_sms_sent_at' => $sent ? now() : null,
            'welcome_sms_error' => $sent ? null : 'Welcome text could not be sent. Contact support if you need help.',
        ]);
    }

    private function send(Tenant $tenant, string $ownerName): bool
    {
        if (! $tenant->phone) {
            Log::channel('sms')->warning('Tenant welcome SMS skipped because no phone number was captured.', [
                'tenant_id' => $tenant->id,
            ]);

            return false;
        }

        $primaryDomain = $tenant->primaryDomain()->value('domain');
        $portalNotice = $primaryDomain ? " Portal: https://{$primaryDomain}" : '';

        $message = sprintf(
            'Welcome to ALPHACONNECT, %s. Your %s ISP workspace is ready.%s Your 14-day evaluation license, 10 SMS units, and 20 free ELARA AI credits are active.',
            $this->sanitizeName($ownerName),
            $tenant->name,
            $portalNotice,
        );

        $result = $this->sms->sendSingle(
            $tenant->id,
            (string) $tenant->phone,
            $message,
            null,
            null,
        );

        if (! ($result['success'] ?? false)) {
            Log::channel('sms')->warning('Tenant welcome SMS was not accepted.', [
                'tenant_id' => $tenant->id,
            ]);

            return false;
        }

        return true;
    }

    private function sanitizeName(string $name): string
    {
        $name = str_replace(["\r", "\n", "\t"], ' ', $name);
        $name = preg_replace('/\s+/', ' ', trim($name)) ?: 'Account Owner';

        return mb_substr($name, 0, 60);
    }
}
