<?php

namespace Database\Seeders;

use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Services\Licensing\PlatformLicensingService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class TenantLicenseNormalSeeder extends Seeder
{
    /**
     * Reverts tenant state back to standard 14-day evaluation with 2 days remaining and standard $4 USD invoice.
     */
    public function run(): void
    {
        $tenants = Tenant::all();
        $now = Carbon::now();
        $trialStart = (clone $now)->subDays(12);
        $trialEnd = (clone $now)->addDays(2);

        $licensingService = app(PlatformLicensingService::class);

        foreach ($tenants as $tenant) {
            TenantLicense::updateOrCreate(
                ['tenant_id' => $tenant->id],
                [
                    'status' => 'trial',
                    'trial_starts_at' => $trialStart,
                    'trial_ends_at' => $trialEnd,
                    'current_period_starts_at' => $trialStart,
                    'current_period_ends_at' => $trialEnd,
                    'auto_renew' => true,
                ]
            );

            PlatformInvoice::where('tenant_id', $tenant->id)->where('status', 'pending')->delete();
            $licensingService->generateUpcomingInvoice($tenant);
        }
    }
}
