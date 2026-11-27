<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\SmsRequest;
use App\Models\SmsSetting;
use App\Models\SmsWallet;
use App\Models\Tenant;
use App\Services\Hotspot\HotspotExpirySmsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HotspotExpirySmsLiveTest extends TestCase
{
    private const TENANT_ID = 16;
    private const TEST_PHONE = '0711486334';

    public function test_live_hotspot_expiry_sms_uses_platform_env_talksasa_key(): void
    {
        if (! filter_var((string) env('RUN_LIVE_SMS_TESTS', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->markTestSkipped('Set RUN_LIVE_SMS_TESTS=true to send a live SMS.');
        }

        $databaseName = (string) env('LIVE_SMS_DB_DATABASE', '');
        $this->assertNotEmpty($databaseName, 'LIVE_SMS_DB_DATABASE must name the database containing tenant 16.');

        $baseConnectionName = config('database.default');
        $baseConnection = config("database.connections.{$baseConnectionName}");
        $this->assertIsArray($baseConnection, 'The configured default database connection is unavailable.');
        $this->assertNotSame(
            config("database.connections.{$baseConnectionName}.database"),
            $databaseName,
            'Use LIVE_SMS_DB_DATABASE to explicitly select the live database, not the PHPUnit test database.'
        );

        config([
            'database.connections.live_sms' => array_merge($baseConnection, [
                'database' => $databaseName,
                'url' => null,
            ]),
            'database.default' => 'live_sms',
        ]);
        DB::purge('live_sms');

        $tenant = Tenant::findOrFail(self::TENANT_ID);

        // Provider key is now the platform TalkSasa key from config (TALKSASA_API_KEY in .env)
        $platformKey = config('services.talksasa.api_key', env('TALKSASA_API_KEY', ''));
        $this->assertNotEmpty($platformKey, 'TALKSASA_API_KEY must be set in .env for live SMS tests.');

        $settings = SmsSetting::where('tenant_id', self::TENANT_ID)->firstOrFail();
        $this->assertSame('TALKSASA', $settings->default_sender_id);

        $wallet = SmsWallet::where('tenant_id', self::TENANT_ID)->firstOrFail();
        $availableUnits = (float) $wallet->balance_units - (float) $wallet->reserved_units;
        $this->assertGreaterThanOrEqual(5.0, $availableUnits, 'Tenant 16 needs at least five available SMS units.');

        $unique = Str::lower(Str::random(12));
        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'account_number' => 'LIVE-' . strtoupper($unique),
            'username' => 'live_' . $unique,
            'name' => 'Live SMS Test',
            'phone' => self::TEST_PHONE,
            'connection_type' => 'hotspot',
            'status' => 'active',
        ]);
        $access = HotspotAccess::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'username' => $customer->username,
            'msisdn' => self::TEST_PHONE,
            'status' => 'expired',
            'expires_at' => now()->subMinute(),
            'meta' => json_encode([]),
        ]);

        $this->assertTrue(app(HotspotExpirySmsService::class)->notify($access));

        $smsRequest = SmsRequest::where('tenant_id', self::TENANT_ID)
            ->where('customer_id', $customer->id)
            ->firstOrFail();
        $this->assertSame('254711486334', $smsRequest->recipient);
        $this->assertSame('TALKSASA', $smsRequest->sender_id);
        $this->assertSame('accepted', $smsRequest->status);
        $this->assertSame('sent_to_provider', $smsRequest->delivery_status);
        $this->assertNotEmpty($smsRequest->provider_message_id);
        $this->assertSame($smsRequest->id, $access->fresh()->sms_expiry_sms_request_id);
    }
}