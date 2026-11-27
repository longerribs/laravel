<?php

namespace Database\Seeders;

use App\Models\SmsSetting;
use App\Models\SmsWallet;
use App\Models\SmsWalletLedger;
use App\Models\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OutreachSmsSeeder extends Seeder
{
    /** Initialize SMS defaults and grant one auditable welcome credit to one tenant. */
    public function run(?int $tenantId = null): void
    {
        if (!$tenantId || $tenantId <= 0) {
            throw new \InvalidArgumentException('An explicit tenant ID is required for OutreachSmsSeeder.');
        }

        $tenant = Tenant::query()->findOrFail($tenantId);

        DB::transaction(function () use ($tenant): void {
            $wallet = SmsWallet::firstOrCreate(
                ['tenant_id' => $tenant->id],
                ['balance_units' => 0, 'reserved_units' => 0]
            );
            $wallet = SmsWallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $reference = 'WELCOME_10_TENANT_' . $tenant->id;
            $credit = SmsWalletLedger::firstOrCreate(
                ['tenant_id' => $tenant->id, 'reference' => $reference],
                [
                    'entry_type' => 'credit',
                    'units' => 10,
                    'note' => 'One-time 10-unit welcome SMS credit',
                ]
            );

            if ($credit->wasRecentlyCreated) {
                $wallet->increment('balance_units', 10);
                $wallet->refresh();
            }
        });

        SmsSetting::firstOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'default_sender_id' => env('TALKSASA_DEFAULT_SENDER_ID', 'TALKSASA'),
                'units_per_kes' => (float) env('SMS_PROVIDER_UNITS_PER_KES', 2.0),
                'markup_type' => env('SMS_DEFAULT_MARKUP_TYPE', 'percentage'),
                'markup_value' => (float) env('SMS_DEFAULT_MARKUP_VALUE', 25.0),
                'min_topup' => (float) env('SMS_MIN_TOPUP_AMOUNT', 20.0),
                'auto_notify_subscription_expiry' => false,
                'auto_notify_payment_received' => false,
            ]
        );
    }
}
