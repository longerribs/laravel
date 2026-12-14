<?php

namespace App\Jobs;

use App\Jobs\Concerns\InteractsWithTenantContext;
use App\Models\HotspotVoucher;
use App\Services\RouterOs\HotspotVoucherService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProvisionHotspotVoucher implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, InteractsWithTenantContext, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [10, 30, 90];

    public function __construct(public int $voucherId)
    {
    }

    public function handle(HotspotVoucherService $service): void
    {
        $voucher = HotspotVoucher::with(['router', 'plan'])->find($this->voucherId);
        if (! $voucher || ! $voucher->router) {
            return;
        }

        $this->runInTenantContext($voucher->tenant_id, function () use ($service, $voucher): void {
            $voucher->update(['provisioning_status' => 'provisioning', 'provisioning_error' => null]);

            try {
                $service->provision($voucher);
                $voucher->update(['provisioning_status' => 'provisioned', 'provisioning_error' => null]);
            } catch (\Throwable $exception) {
                $voucher->update([
                    'provisioning_status' => 'failed',
                    'provisioning_error' => $exception->getMessage(),
                ]);
                throw $exception;
            }
        });
    }
}