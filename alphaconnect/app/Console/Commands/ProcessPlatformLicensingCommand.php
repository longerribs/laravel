<?php

namespace App\Console\Commands;

use App\Services\Licensing\PlatformLicensingService;
use Illuminate\Console\Command;

class ProcessPlatformLicensingCommand extends Command
{
    protected $signature = 'platform:process-licensing';
    protected $description = 'Process SaaS platform licensing, generate upcoming 5-day invoices, dispatch SMS alerts, and evaluate expired states.';

    public function handle(PlatformLicensingService $licensingService): int
    {
        $this->info('Starting SaaS platform licensing evaluation...');

        $result = $licensingService->processDailyBillingCycles();

        $this->info("Completed. Invoices generated: {$result['invoices_generated']}, Licenses expired: {$result['licenses_expired']}");

        return Command::SUCCESS;
    }
}
