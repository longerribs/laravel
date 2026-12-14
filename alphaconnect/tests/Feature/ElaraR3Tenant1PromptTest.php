<?php

namespace Tests\Feature;

use App\Jobs\SendSmsJob;
use App\Models\AiToolAction;
use App\Models\Customer;
use App\Models\HotspotAccess;
use App\Models\HotspotSite;
use App\Models\Plan;
use App\Models\Router;
use App\Models\SmsWallet;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ElaraR3Tenant1PromptTest extends TestCase
{
    use RefreshDatabase;

    public static function tenant1R3Prompts(): array
    {
        return [
            'send SMS' => [
                'send_sms',
                "For tenant 1, send 'Your internet account is due tomorrow' to customer john_doe (ALP-1001). Resolve the tenant-scoped customer ID, then propose the SMS.",
            ],
            'notify expiring customers' => [
                'notify_expiring_customers',
                "For tenant 1, notify hotspot customers expiring within the next 3 days with: 'Your AlphaConnect hotspot access is about to expire.' Use the tenant's expiring-customer audience and propose the campaign.",
            ],
            'generate vouchers' => [
                'generate_vouchers',
                "For tenant 1, generate 10 vouchers for the active tenant hotspot site using the seeded Hotspot 24HR Unlimited package. Resolve the tenant-scoped site and package IDs, then propose the batch.",
            ],
            'extend subscription validity' => [
                'extend_subscriber_validity',
                "For tenant 1, extend john_doe's active subscription validity by 7 days. Resolve the tenant-scoped subscription ID, then propose the extension.",
            ],
        ];
    }

    #[DataProvider('tenant1R3Prompts')]
    public function test_tenant1_r3_prompt_proposes_and_confirms(string $toolName, string $question): void
    {
        Queue::fake();
        config([
            'services.gemini.api_key' => 'test-key',
            'ai.tools.enabled' => true,
            'ai.tools.phase' => 'all',
            'ai.tools.max_vouchers_per_run' => 50,
        ]);

        $tenant = Tenant::forceCreate([
            'id' => 1,
            'uuid' => (string) Str::uuid(),
            'name' => 'AlphaConnect ISP',
            'slug' => 'alphaconnect',
            'status' => 'active',
            'timezone' => 'Africa/Nairobi',
            'currency' => 'KES',
        ]);
        TenantLicense::create([
            'tenant_id' => $tenant->id,
            'status' => 'active',
            'current_period_starts_at' => now()->subDays(5),
            'current_period_ends_at' => now()->addDays(25),
        ]);

        $owner = User::factory()->create(['name' => 'Tenant 1 Owner']);
        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'status' => 'active',
        ]);

        $customer = Customer::forceCreate([
            'tenant_id' => $tenant->id,
            'account_number' => 'ALP-1001',
            'name' => 'John Doe',
            'phone' => '+254712345001',
            'username' => 'john_doe',
            'connection_type' => 'pppoe',
            'status' => 'active',
        ]);

        $router = Router::create([
            'tenant_id' => $tenant->id,
            'name' => 'Nairobi Core CCR2004',
            'management_ip' => '192.168.88.1',
            'api_port' => 8728,
            'status' => 'online',
        ]);
        $site = HotspotSite::create([
            'tenant_id' => $tenant->id,
            'router_id' => $router->id,
            'site_code' => 'T1-HOTSPOT',
            'name' => 'Tenant 1 Hotspot',
            'status' => 'active',
        ]);
        $package = Plan::forceCreate([
            'tenant_id' => $tenant->id,
            'name' => 'Hotspot 24HR Unlimited',
            'access_type' => 'hotspot',
            'speed_download_mbps' => 10,
            'speed_upload_mbps' => 5,
            'price' => 200,
            'billing_cycle' => 'daily',
            'duration_hours' => 24,
            'status' => 'active',
        ]);

        $subscription = Subscription::forceCreate([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'plan_id' => $package->id,
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(2),
        ]);
        HotspotAccess::forceCreate([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'site_id' => $site->id,
            'router_id' => $router->id,
            'plan_id' => $package->id,
            'username' => 'john_doe_hotspot',
            'msisdn' => '+254712345001',
            'status' => 'active',
            'expires_at' => now()->addDay(),
        ]);
        SmsWallet::create([
            'tenant_id' => $tenant->id,
            'balance_units' => 100,
            'reserved_units' => 0,
        ]);

        $arguments = match ($toolName) {
            'send_sms' => [
                'customer_id' => $customer->id,
                'message' => 'Your internet account is due tomorrow',
            ],
            'notify_expiring_customers' => [
                'window_days' => 3,
                'message' => 'Your AlphaConnect hotspot access is about to expire.',
            ],
            'generate_vouchers' => [
                'site_id' => $site->id,
                'package_id' => $package->id,
                'quantity' => 10,
            ],
            'extend_subscriber_validity' => [
                'subscription_id' => $subscription->id,
                'days' => 7,
            ],
        };

        $planningResponse = [
            'candidates' => [[
                'content' => [
                    'role' => 'model',
                    'parts' => [[
                        'functionCall' => [
                            'name' => $toolName,
                            'args' => (object) $arguments,
                            'id' => 't1-r3-'.$toolName,
                        ],
                    ]],
                ],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => [
                'promptTokenCount' => 40,
                'candidatesTokenCount' => 8,
                'totalTokenCount' => 48,
            ],
        ];
        $answerResponse = [
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => 'The action is ready for your confirmation.']]],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => [
                'promptTokenCount' => 70,
                'candidatesTokenCount' => 10,
                'totalTokenCount' => 80,
            ],
        ];

        $requestCount = 0;
        Http::fake(function () use ($planningResponse, $answerResponse, &$requestCount) {
            $requestCount++;
            return Http::response($requestCount === 1 ? $planningResponse : $answerResponse, 200);
        });

        $response = $this->withSession(['active_tenant_id' => $tenant->id])
            ->actingAs($owner, 'web')
            ->postJson('/api/ai/chat', ['message' => $question]);

        $response->assertOk();
        $this->assertSame(2, $requestCount);

        $action = AiToolAction::where('tenant_id', $tenant->id)
            ->where('user_id', $owner->id)
            ->where('tool_name', $toolName)
            ->latest('id')
            ->first();

        $this->assertNotNull($action, "No proposed action was created for {$toolName}");
        $this->assertSame(AiToolAction::STATUS_PROPOSED, $action->status);
        $this->assertSame('R3', $action->risk_tier);

        $confirm = $this->withSession(['active_tenant_id' => $tenant->id])
            ->actingAs($owner, 'web')
            ->postJson("/api/ai/actions/{$action->id}/confirm");

        $confirm->assertOk();
        $this->assertSame(AiToolAction::STATUS_EXECUTED, $action->fresh()->status);

        match ($toolName) {
            'send_sms' => Queue::assertPushed(SendSmsJob::class, 1),
            'notify_expiring_customers' => Queue::assertPushed(SendSmsJob::class, 1),
            'generate_vouchers' => $this->assertDatabaseCount('hotspot_vouchers', 10),
            'extend_subscriber_validity' => $this->assertDatabaseHas('subscriptions', [
                'id' => $subscription->id,
                'expires_at' => $subscription->expires_at->copy()->addDays(7),
            ]),
        };
    }
}
