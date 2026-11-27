<?php

namespace Database\Seeders;

use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Services\Licensing\PlatformLicensingService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class TenantLicenseSeeder extends Seeder
{
    /**
     * Seeds the current tenant with an expired 14-day free trial (trial ended yesterday),
     * and a pending renewal invoice for $0.007722007722 USD (KES 1.00) for real M-Pesa STK push testing.
     */
    public function run(): void
    {
        $tenants = Tenant::all();
        if ($tenants->isEmpty()) {
            $tenants = collect([
                Tenant::create([
                    'uuid' => (string) \Illuminate\Support\Str::uuid(),
                    'name' => 'AlphaConnect ISP Main',
                    'slug' => 'alphaconnect-main',
                    'status' => 'active',
                    'phone' => '0700000000',
                    'currency' => 'KES',
                ])
            ]);
        }

        $now = Carbon::now();
        // Free trial started 15 days ago and ended yesterday
        $trialStart = (clone $now)->subDays(15);
        $trialEnd = (clone $now)->subDay();

        $cycleStart = (clone $trialEnd)->toDateString();
        $cycleEnd = (clone $trialEnd)->addDays(30)->toDateString();

        $baseUsd = 0.0077220077220077; // $0.007722 USD
        $exchangeRate = 129.50;
        $totalKes = 1.00; // 1 KES for live Daraja STK push testing

        foreach ($tenants as $tenant) {
            // 1. Update license to trial ended (expired)
            TenantLicense::updateOrCreate(
                ['tenant_id' => $tenant->id],
                [
                    'status' => 'trial',
                    'trial_starts_at' => $trialStart,
                    'trial_ends_at' => $trialEnd,
                    'current_period_starts_at' => null,
                    'current_period_ends_at' => $trialEnd,
                    'auto_renew' => true,
                ]
            );

            // 2. Clear previous pending invoices
            PlatformInvoice::where('tenant_id', $tenant->id)->where('status', 'pending')->delete();

            // 3. Create the 1 KSH / $0.007722 test renewal invoice
            $invoiceNumber = 'ALN-INV-' . date('Ym') . '-' . str_pad($tenant->id, 3, '0', STR_PAD_LEFT) . '-' . strtoupper(\Illuminate\Support\Str::random(4));

            $invoice = PlatformInvoice::create([
                'tenant_id'           => $tenant->id,
                'invoice_number'      => $invoiceNumber,
                'billing_cycle_start' => $cycleStart,
                'billing_cycle_end'   => $cycleEnd,
                'invoice_date'        => $now->toDateString(),
                'due_date'            => $trialEnd->toDateString(),
                'base_amount_usd'     => $baseUsd,
                'exchange_rate'       => $exchangeRate,
                'fx_provider'         => 'ExchangeRate-API (1 KES Test Rate)',
                'fx_timestamp'        => $now,
                'total_amount_kes'    => $totalKes,
                'status'              => 'pending',
                'notes'               => 'AlphaConnect SaaS Platform 30-Day License Renewal (1 KES Live Test)',
            ]);

            \App\Models\PlatformInvoiceItem::create([
                'platform_invoice_id' => $invoice->id,
                'service_type'        => 'license',
                'description'         => "AlphaConnect Platform License (1 KES Live Test: {$cycleStart} to {$cycleEnd})",
                'currency'            => 'USD',
                'base_amount'         => $baseUsd,
                'exchange_rate'       => $exchangeRate,
                'amount_kes'          => $totalKes,
            ]);
        }
    }
}
