<?php

namespace Tests\Feature;

use App\Models\AiToolAction;
use App\Models\Customer;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\TenantLicense;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ElaraR2Tenant1PromptTest extends TestCase
{
    use RefreshDatabase;

    public static function tenant1R2Prompts(): array
    {
        return [
            'add subscriber note' => [
                'add_subscriber_note',
                "For tenant 1, add an internal note to PPPoE subscriber john_doe (ALP-1001): 'Called about slow speeds; scheduled a line check.' Propose it first.",
            ],
            'create support ticket' => [
                'create_ticket',
                "For tenant 1, create a medium-priority support ticket for john_doe with the subject 'Frequent PPPoE disconnects' and describe 'Customer reports frequent disconnects on the PPPoE connection.' Propose it first.",
            ],
            'reply to support ticket' => [
                'reply_ticket',
                "Reply to the latest support ticket belonging to john_doe with: 'We have reset your port. Please reboot the router and confirm the connection.' Resolve the ticket ID tenant-first, then propose the reply.",
            ],
            'create sales lead' => [
                'create_lead',
                "Create a new sales lead named 'Acme Cafe', with phone number '+254711223344', for a 20 Mbps internet plan. Add the note 'Interested in a 20 Mbps PPPoE plan.' Propose it first.",
            ],
        ];
    }

    #[DataProvider('tenant1R2Prompts')]
    public function test_tenant1_r2_prompt_proposes_and_confirms(string $toolName, string $question): void
    {
        config([
            'services.gemini.api_key' => 'test-key',
            'ai.tools.enabled' => true,
            'ai.tools.phase' => 'all',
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

        $ticket = SupportTicket::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'ticket_number' => 'TKT-T1-001',
            'subject' => 'Frequent PPPoE disconnects',
            'description' => 'Customer reports frequent disconnects on the PPPoE connection.',
            'status' => 'open',
            'priority' => 'normal',
            'category' => 'pppoe',
        ]);

        $arguments = match ($toolName) {
            'add_subscriber_note' => [
                'customer_id' => $customer->id,
                'note' => 'Called about slow speeds; scheduled a line check.',
            ],
            'create_ticket' => [
                'subject' => 'Frequent PPPoE disconnects',
                'description' => 'Customer reports frequent disconnects on the PPPoE connection.',
                'priority' => 'medium',
                'customer_id' => $customer->id,
            ],
            'reply_ticket' => [
                'ticket_id' => $ticket->id,
                'message' => 'We have reset your port. Please reboot the router and confirm the connection.',
            ],
            'create_lead' => [
                'name' => 'Acme Cafe',
                'phone' => '+254711223344',
                'notes' => 'Interested in a 20 Mbps PPPoE plan.',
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
                            'id' => 't1-r2-'.$toolName,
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
        $this->assertSame('R2', $action->risk_tier);

        $confirm = $this->withSession(['active_tenant_id' => $tenant->id])
            ->actingAs($owner, 'web')
            ->postJson("/api/ai/actions/{$action->id}/confirm");

        $confirm->assertOk();
        $this->assertSame(AiToolAction::STATUS_EXECUTED, $action->fresh()->status);

        match ($toolName) {
            'add_subscriber_note' => $this->assertDatabaseHas('customer_notes', [
                'tenant_id' => $tenant->id,
                'customer_id' => $customer->id,
                'note' => 'Called about slow speeds; scheduled a line check.',
            ]),
            'create_ticket' => $this->assertDatabaseHas('support_tickets', [
                'tenant_id' => $tenant->id,
                'customer_id' => $customer->id,
                'subject' => 'Frequent PPPoE disconnects',
                'priority' => 'normal',
            ]),
            'reply_ticket' => $this->assertDatabaseHas('ticket_replies', [
                'ticket_id' => $ticket->id,
                'body' => 'We have reset your port. Please reboot the router and confirm the connection.',
            ]),
            'create_lead' => $this->assertDatabaseHas('leads', [
                'tenant_id' => $tenant->id,
                'name' => 'Acme Cafe',
                'phone' => '+254711223344',
                'notes' => 'Interested in a 20 Mbps PPPoE plan.',
            ]),
        };
    }
}
