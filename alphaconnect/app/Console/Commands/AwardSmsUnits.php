<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Modules\Outreach\Services\SmsWalletService;
use Illuminate\Console\Command;

class AwardSmsUnits extends Command
{
    protected $signature = 'sms:award-units {tenant_id : Target tenant ID} {units : Positive number of SMS units to credit} {--reason=Complimentary operator bonus tokens : Audit note for the ledger}';

    protected $description = 'Operator-only command to award complimentary SMS units to a tenant wallet.';

    public function handle(SmsWalletService $walletService): int
    {
        $tenantId = (int) $this->argument('tenant_id');
        $units = (float) $this->argument('units');
        $reason = (string) $this->option('reason');

        if ($units <= 0) {
            $this->error('Units must be greater than zero.');
            return self::FAILURE;
        }

        $tenant = Tenant::find($tenantId);
        if (! $tenant) {
            $this->error("Tenant #{$tenantId} not found.");
            return self::FAILURE;
        }

        $reference = 'cli_award_' . bin2hex(random_bytes(8));
        $credited = $walletService->creditUnits($tenantId, $units, $reference, $reason);

        if (! $credited) {
            $this->error('Failed to credit SMS units.');
            return self::FAILURE;
        }

        $balance = $walletService->getBalance($tenantId);
        $this->info("Awarded {$units} units to tenant #{$tenantId} ({$tenant->name}). Balance: {$balance['balance_units']}");

        return self::SUCCESS;
    }
}

