<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use InvalidArgumentException;

class TenantWorkspaceSeeder extends Seeder
{
    public function run(?int $tenantId = null): void
    {
        if (!$tenantId || $tenantId <= 0) {
            throw new InvalidArgumentException('An explicit tenant ID is required for TenantWorkspaceSeeder.');
        }

        $this->call(TenantStarterWorkspaceSeeder::class, false, ['tenantId' => $tenantId]);
        $this->call(OutreachSmsSeeder::class, false, ['tenantId' => $tenantId]);
    }
}
