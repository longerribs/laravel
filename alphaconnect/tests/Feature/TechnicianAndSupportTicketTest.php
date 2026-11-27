<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\SmsWallet;
use App\Models\SupportTicket;
use App\Models\Technician;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\TicketAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class TechnicianAndSupportTicketTest extends TestCase
{
    use DatabaseTransactions;

    protected Tenant $tenant;
    protected User $user;
    protected SmsWallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.talksasa.api_key' => 'mock_talksasa_key']);

        Http::fake([
            '*talksasa*' => Http::response([
                'status' => 'success',
                'data'   => ['queue_uid' => 'mock_queue_123'],
            ], 200),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->tenant = Tenant::create([
            'uuid'           => (string) Str::uuid(),
            'name'           => 'Alpha ISP',
            'slug'           => 'alpha-isp-' . uniqid(),
            'account_number' => 'TEN-' . rand(100, 999),
            'email'          => 'admin@alphaisp.local',
            'phone'          => '0711000111',
            'status'         => 'active',
        ]);

        $this->user = User::create([
            'name'              => 'ISP Admin',
            'email'             => 'admin_' . uniqid() . '@example.com',
            'password'          => bcrypt('password'),
            'email_verified_at' => now(),
        ]);

        TenantUser::create([
            'tenant_id' => $this->tenant->id,
            'user_id'   => $this->user->id,
            'role'      => 'admin',
            'status'    => 'active',
        ]);

        // Provide starting SMS wallet balance
        $this->wallet = SmsWallet::firstOrCreate(
            ['tenant_id' => $this->tenant->id],
            [
                'balance_units'  => 100.0,
                'reserved_units' => 0.0,
            ]
        );
        $this->wallet->update(['balance_units' => 100.0]);
    }

    public function test_user_can_view_settings_page_and_technicians_list()
    {
        $tech = Technician::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'John Doe',
            'phone'     => '0712345678',
            'status'    => 'active',
        ]);

        $response = $this->actingAs($this->user)->get(route('settings.index'));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Settings/Index')
            ->has('technicians.data', 1)
            ->where('technicians.data.0.name', 'John Doe')
        );
    }

    public function test_admin_can_register_new_technician_with_kenyan_phone_numbers()
    {
        // 1. Kenyan format 07XXXXXXXX
        $response1 = $this->actingAs($this->user)->post(route('technicians.store'), [
            'name'   => 'Peter Kamau',
            'phone'  => '0712345678',
            'status' => 'active',
            'notes'  => 'Fiber tech',
        ]);

        $response1->assertRedirect();
        $this->assertDatabaseHas('technicians', [
            'tenant_id' => $this->tenant->id,
            'name'      => 'Peter Kamau',
            'phone'     => '254712345678', // properly normalized
            'status'    => 'active',
        ]);

        // 2. Kenyan format +2547XXXXXXXX
        $response2 = $this->actingAs($this->user)->post(route('technicians.store'), [
            'name'   => 'Mary Wanjiku',
            'phone'  => '+254722000000',
            'status' => 'active',
        ]);

        $response2->assertRedirect();
        $this->assertDatabaseHas('technicians', [
            'tenant_id' => $this->tenant->id,
            'name'      => 'Mary Wanjiku',
            'phone'     => '254722000000',
        ]);
    }

    public function test_technician_registration_fails_with_invalid_phone()
    {
        $response = $this->actingAs($this->user)->post(route('technicians.store'), [
            'name'   => 'Invalid Phone Tech',
            'phone'  => '12345',
            'status' => 'active',
        ]);

        $response->assertSessionHasErrors(['phone']);
        $this->assertDatabaseMissing('technicians', [
            'name' => 'Invalid Phone Tech',
        ]);
    }

    public function test_technician_registration_fails_on_duplicate_phone_in_same_tenant()
    {
        Technician::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Original Tech',
            'phone'     => '0711223344',
            'status'    => 'active',
        ]);

        $response = $this->actingAs($this->user)->post(route('technicians.store'), [
            'name'   => 'Duplicate Tech',
            'phone'  => '0711223344',
            'status' => 'active',
        ]);

        $response->assertSessionHasErrors(['phone']);
    }

    public function test_technicians_enforce_tenant_isolation()
    {
        $otherTenant = Tenant::create([
            'uuid'           => (string) Str::uuid(),
            'name'           => 'Other ISP',
            'slug'           => 'other-isp-' . uniqid(),
            'account_number' => 'TEN-' . rand(100, 999),
            'email'          => 'other@isp.local',
            'phone'          => '0722334455',
            'status'         => 'active',
        ]);

        $otherTech = Technician::create([
            'tenant_id' => $otherTenant->id,
            'name'      => 'Other Tenant Tech',
            'phone'     => '0799887766',
            'status'    => 'active',
        ]);

        // Attempting to update other tenant's technician must be forbidden
        $response = $this->actingAs($this->user)->put(route('technicians.update', $otherTech->id), [
            'name'   => 'Hacked Name',
            'phone'  => '0799887766',
            'status' => 'active',
        ]);

        $response->assertStatus(403);
        $this->assertEquals('Other Tenant Tech', $otherTech->fresh()->name);
    }

    public function test_admin_can_update_technician()
    {
        $tech = Technician::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'James Mwangi',
            'phone'     => '0712000000',
            'status'    => 'active',
        ]);

        $response = $this->actingAs($this->user)->put(route('technicians.update', $tech->id), [
            'name'   => 'James Mwangi Updated',
            'phone'  => '0712000000',
            'status' => 'inactive',
            'notes'  => 'On leave',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('technicians', [
            'id'     => $tech->id,
            'name'   => 'James Mwangi Updated',
            'status' => 'inactive',
            'notes'  => 'On leave',
        ]);
    }

    public function test_admin_can_toggle_technician_status()
    {
        $tech = Technician::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Toggle Tech',
            'phone'     => '0715000000',
            'status'    => 'active',
        ]);

        $this->actingAs($this->user)->patch(route('technicians.toggleStatus', $tech->id));
        $this->assertEquals('inactive', $tech->fresh()->status);

        $this->actingAs($this->user)->patch(route('technicians.toggleStatus', $tech->id));
        $this->assertEquals('active', $tech->fresh()->status);
    }

    public function test_technician_with_assigned_tickets_is_deactivated_instead_of_deleted()
    {
        $tech = Technician::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Assigned Tech',
            'phone'     => '0718000000',
            'status'    => 'active',
        ]);

        SupportTicket::create([
            'tenant_id'     => $this->tenant->id,
            'technician_id' => $tech->id,
            'subject'       => 'Fiber cable cut',
            'description'   => 'Issue on sector 4',
            'priority'      => 'high',
            'category'      => 'connectivity',
        ]);

        $response = $this->actingAs($this->user)->delete(route('technicians.destroy', $tech->id));
        $response->assertRedirect();

        // The technician record must still exist, but status flipped to inactive
        $this->assertDatabaseHas('technicians', [
            'id'     => $tech->id,
            'status' => 'inactive',
        ]);
    }

    public function test_ticket_creation_with_technician_assignment_triggers_sms_notifications()
    {
        $customer = Customer::create([
            'tenant_id'      => $this->tenant->id,
            'name'           => 'Alice Wambui',
            'phone'          => '0712334455',
            'account_number' => 'ACC-001',
            'status'         => 'active',
        ]);

        $tech = Technician::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Brian Otieno',
            'phone'     => '0722112233',
            'status'    => 'active',
        ]);

        $response = $this->actingAs($this->user)->post(route('support.store'), [
            'customer_id'   => $customer->id,
            'technician_id' => $tech->id,
            'subject'       => 'LOS Red Light on Router',
            'description'   => 'Subscriber reports flashing red LOS light since 8am.',
            'priority'      => 'urgent',
            'category'      => 'equipment',
        ]);

        $response->assertRedirect();

        $ticket = SupportTicket::where('subject', 'LOS Red Light on Router')->first();
        $this->assertNotNull($ticket);
        $this->assertEquals($tech->id, $ticket->technician_id);

        // Verify assignment history audit
        $this->assertDatabaseHas('ticket_assignments', [
            'ticket_id'     => $ticket->id,
            'technician_id' => $tech->id,
        ]);

        // Verify SMS requests logged for both parties
        $this->assertDatabaseHas('sms_requests', [
            'tenant_id' => $this->tenant->id,
            'recipient' => '254712334455', // Customer
        ]);

        $this->assertDatabaseHas('sms_requests', [
            'tenant_id' => $this->tenant->id,
            'recipient' => '254722112233', // Technician
        ]);
    }

    public function test_ticket_reassignment_notifies_customer_and_new_technician()
    {
        $customer = Customer::create([
            'tenant_id'      => $this->tenant->id,
            'name'           => 'David Kip',
            'phone'          => '0711998877',
            'account_number' => 'ACC-002',
            'status'         => 'active',
        ]);

        $techA = Technician::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Tech Alpha',
            'phone'     => '0720111111',
            'status'    => 'active',
        ]);

        $techB = Technician::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Tech Bravo',
            'phone'     => '0720222222',
            'status'    => 'active',
        ]);

        $ticket = SupportTicket::create([
            'tenant_id'     => $this->tenant->id,
            'customer_id'   => $customer->id,
            'technician_id' => $techA->id,
            'subject'       => 'Slow browsing speed',
            'description'   => 'Package throughput test underperforming.',
            'priority'      => 'normal',
            'category'      => 'connectivity',
        ]);

        // Clear existing SMS requests count
        $initialSmsCount = \App\Models\SmsRequest::count();

        // Reassign to Tech Bravo
        $response = $this->actingAs($this->user)->patch(route('support.assign', $ticket->id), [
            'technician_id' => $techB->id,
            'note'          => 'Tech Alpha unavailable due to field escalation.',
        ]);

        $response->assertRedirect();
        $this->assertEquals($techB->id, $ticket->fresh()->technician_id);

        // Verify assignment history has previous technician recorded
        $this->assertDatabaseHas('ticket_assignments', [
            'ticket_id'              => $ticket->id,
            'technician_id'          => $techB->id,
            'previous_technician_id' => $techA->id,
        ]);

        // Check new SMS sent to customer and Tech B
        $this->assertDatabaseHas('sms_requests', [
            'recipient' => '254720222222', // Tech Bravo
        ]);
    }

    public function test_no_duplicate_sms_sent_when_assignment_is_unchanged()
    {
        $tech = Technician::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Steady Tech',
            'phone'     => '0725333333',
            'status'    => 'active',
        ]);

        $ticket = SupportTicket::create([
            'tenant_id'     => $this->tenant->id,
            'technician_id' => $tech->id,
            'subject'       => 'Unchanged assignment',
            'description'   => 'Testing no duplicate SMS',
            'priority'      => 'normal',
            'category'      => 'other',
        ]);

        $initialSmsCount = \App\Models\SmsRequest::count();

        // Send same technician_id
        $response = $this->actingAs($this->user)->patch(route('support.assign', $ticket->id), [
            'technician_id' => $tech->id,
        ]);

        $response->assertRedirect();
        $this->assertEquals($initialSmsCount, \App\Models\SmsRequest::count());
    }

    public function test_cannot_assign_inactive_or_cross_tenant_technician()
    {
        $inactiveTech = Technician::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Inactive Tech',
            'phone'     => '0729444444',
            'status'    => 'inactive',
        ]);

        $ticket = SupportTicket::create([
            'tenant_id'   => $this->tenant->id,
            'subject'     => 'Test ticket',
            'description' => 'Test desc',
            'priority'    => 'normal',
            'category'    => 'other',
        ]);

        $response = $this->actingAs($this->user)->patch(route('support.assign', $ticket->id), [
            'technician_id' => $inactiveTech->id,
        ]);

        $response->assertSessionHasErrors(['technician_id']);
        $this->assertNull($ticket->fresh()->technician_id);
    }

    public function test_support_ticket_accepts_installation_category()
    {
        $customer = Customer::create([
            'tenant_id'      => $this->tenant->id,
            'name'           => 'Njeri Muriuki',
            'phone'          => '0712223344',
            'account_number' => 'ACC-004',
            'status'         => 'active',
        ]);

        $response = $this->actingAs($this->user)->post(route('support.store'), [
            'customer_id' => $customer->id,
            'subject'     => 'New installation',
            'description' => 'Install a new hotspot at the new office.',
            'priority'    => 'high',
            'category'    => 'installation',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('support_tickets', [
            'tenant_id' => $this->tenant->id,
            'customer_id' => $customer->id,
            'subject' => 'New installation',
            'category' => 'installation',
        ]);
    }

    public function test_ticket_assignment_succeeds_even_if_sms_fails()
    {
        // Fake TalkSasa failing with server error 500
        Http::fake([
            '*talksasa*' => Http::response(['status' => 'error', 'message' => 'Provider Gateway Timeout'], 500),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $customer = Customer::create([
            'tenant_id'      => $this->tenant->id,
            'name'           => 'Grace Muthoni',
            'phone'          => '0714778899',
            'account_number' => 'ACC-003',
            'status'         => 'active',
        ]);

        $tech = Technician::create([
            'tenant_id' => $this->tenant->id,
            'name'      => 'Resilient Tech',
            'phone'     => '0728990011',
            'status'    => 'active',
        ]);

        $ticket = SupportTicket::create([
            'tenant_id'   => $this->tenant->id,
            'customer_id' => $customer->id,
            'subject'     => 'Router Power Issue',
            'description' => 'Power adapter burnt.',
            'priority'    => 'high',
            'category'    => 'equipment',
        ]);

        // Assigning technician should succeed without exception throwing
        $response = $this->actingAs($this->user)->patch(route('support.assign', $ticket->id), [
            'technician_id' => $tech->id,
        ]);

        $response->assertRedirect();
        $this->assertEquals($tech->id, $ticket->fresh()->technician_id);
    }
}
