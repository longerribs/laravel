<?php

namespace Tests\Feature;

use App\Models\HotspotPortal;
use App\Models\HotspotSite;
use App\Models\HotspotTheme;
use App\Models\Router;
use App\Models\SmsSetting;
use App\Models\SmsWallet;
use App\Models\Tenant;
use App\Models\TenantApiKey;
use Database\Seeders\OutreachSmsSeeder;
use Database\Seeders\TenantStarterWorkspaceSeeder;
use Database\Seeders\TenantWorkspaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class TenantStarterWorkspaceSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_starter_seeders_only_initialize_the_explicit_tenant_and_are_idempotent(): void
    {
        $firstTenant = $this->createTenant('First ISP');
        $targetTenant = $this->createTenant('Second ISP');
        SmsWallet::create([
            'tenant_id' => $firstTenant->id,
            'balance_units' => 0,
            'reserved_units' => 0,
        ]);

        $this->runSeeder(TenantStarterWorkspaceSeeder::class, $targetTenant->id);
        $this->runSeeder(OutreachSmsSeeder::class, $targetTenant->id);
        $this->runSeeder(TenantStarterWorkspaceSeeder::class, $targetTenant->id);
        $this->runSeeder(OutreachSmsSeeder::class, $targetTenant->id);

        $this->assertDatabaseHas('hotspot_themes', [
            'tenant_id' => $targetTenant->id,
            'slug' => 'default',
            'is_default' => true,
        ]);
        $this->assertDatabaseHas('hotspot_sites', [
            'tenant_id' => $targetTenant->id,
            'site_code' => 'TEN' . $targetTenant->id . '-PREVIEW',
            'portal_mode' => 'preview',
            'status' => 'inactive',
            'router_id' => null,
        ]);
        $this->assertDatabaseHas('hotspot_portals', [
            'tenant_id' => $targetTenant->id,
            'slug' => 'tenant-' . $targetTenant->id . '-preview',
        ]);
        $this->assertDatabaseHas('sms_wallets', [
            'tenant_id' => $targetTenant->id,
            'balance_units' => 10,
            'reserved_units' => 0,
        ]);
        $this->assertDatabaseHas('sms_wallet_ledger', [
            'tenant_id' => $targetTenant->id,
            'reference' => 'WELCOME_10_TENANT_' . $targetTenant->id,
            'entry_type' => 'credit',
            'units' => 10,
        ]);

        $this->assertDatabaseMissing('hotspot_themes', ['tenant_id' => $firstTenant->id]);
        $this->assertDatabaseMissing('hotspot_sites', ['tenant_id' => $firstTenant->id]);
        $this->assertDatabaseHas('sms_wallets', [
            'tenant_id' => $firstTenant->id,
            'balance_units' => 0,
        ]);
        $this->assertDatabaseMissing('tenant_api_keys', ['tenant_id' => $targetTenant->id]);
        $this->assertDatabaseMissing('routers', ['tenant_id' => $targetTenant->id]);
        $this->assertSame(1, HotspotTheme::where('tenant_id', $targetTenant->id)->count());
        $this->assertSame(1, HotspotPortal::where('tenant_id', $targetTenant->id)->count());
        $this->assertSame(1, HotspotSite::where('tenant_id', $targetTenant->id)->count());
        $this->assertSame(1, SmsWallet::where('tenant_id', $targetTenant->id)->count());
        $this->assertSame(1, SmsSetting::where('tenant_id', $targetTenant->id)->count());
        $this->assertSame(1, \App\Models\SmsWalletLedger::where('tenant_id', $targetTenant->id)->count());
        $this->assertSame(0, TenantApiKey::where('tenant_id', $targetTenant->id)->count());
        $this->assertSame(0, Router::where('tenant_id', $targetTenant->id)->count());
        $this->assertSame(0.0, (float) SmsWallet::where('tenant_id', $firstTenant->id)->value('balance_units'));
    }

    public function test_sms_seeder_requires_an_explicit_tenant(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new OutreachSmsSeeder())->run();
    }

    public function test_workspace_seeder_requires_an_explicit_tenant(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TenantWorkspaceSeeder())->run();
    }

    private function createTenant(string $name): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => $name,
            'slug' => Str::slug($name),
            'account_number' => 'TEN-' . Str::upper(Str::random(8)),
            'status' => 'trial',
            'timezone' => 'Africa/Nairobi',
            'currency' => 'KES',
        ]);
    }

    private function runSeeder(string $seeder, int $tenantId): void
    {
        $this->app->make($seeder)->run($tenantId);
    }
}
