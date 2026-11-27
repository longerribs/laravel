<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PlatformInvoice;
use App\Models\Plan;
use App\Models\SmsRequest;
use App\Models\SmsSetting;
use App\Models\SmsWallet;
use App\Models\Tenant;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Billing\Services\InvoiceSmsNotificationService;
use App\Services\Licensing\PlatformLicensingService;
use App\Services\Sms\TalkSasaSmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class InvoiceSmsNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;
    protected Customer $customer;
    protected Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.talksasa.api_key' => 'invoice-test-provider-key']);
        Http::fake([
            '*talksasa*' => Http::response([
                'status' => 'success',
                'data' => ['queue_uid' => 'invoice-sms-' . Str::random(8)],
            ], 200),
            '*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Invoice SMS Test Tenant',
            'slug' => 'invoice-sms-' . Str::lower(Str::random(8)),
            'account_number' => 'INV-' . random_int(1000, 9999),
            'email' => 'invoice-sms@example.test',
            'phone' => '0711486334',
            'status' => 'active',
        ]);
        $this->customer = Customer::create([
            'tenant_id' => $this->tenant->id,
            'account_number' => 'INV-CUST-001',
            'name' => 'Invoice Test Subscriber',
            'phone' => '0711486334',
            'connection_type' => 'pppoe',
            'status' => 'active',
        ]);
        $this->plan = Plan::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Invoice Test Plan',
            'price' => 2500,
            'billing_cycle' => 'monthly',
            'speed_download_mbps' => 10,
            'speed_upload_mbps' => 10,
            'status' => 'active',
        ]);

        SmsWallet::create(['tenant_id' => $this->tenant->id, 'balance_units' => 100, 'reserved_units' => 0]);
        SmsSetting::create([
            'tenant_id' => $this->tenant->id,
            'default_sender_id' => 'TALKSASA',
            'auto_notify_subscription_expiry' => false,
            'auto_notify_payment_received' => false,
            'auto_notify_invoice' => false,
        ]);
    }

    public function test_subscriber_invoice_notification_is_opt_in_and_idempotent(): void
    {
        $invoice = $this->createInvoice();
        $notifications = app(InvoiceSmsNotificationService::class);

        $this->assertFalse($notifications->invoiceIssued($invoice));
        $this->assertSame(0, SmsRequest::where('customer_id', $this->customer->id)->count());

        SmsSetting::where('tenant_id', $this->tenant->id)->update(['auto_notify_invoice' => true]);
        $this->assertTrue($notifications->invoiceIssued($invoice->fresh()));
        $this->assertFalse($notifications->invoiceIssued($invoice->fresh()));

        $this->assertSame(1, SmsRequest::where('customer_id', $this->customer->id)->count());
        $this->assertNotNull($invoice->fresh()->invoice_sms_queued_at);
    }

    public function test_overdue_invoice_command_marks_and_notifies_once(): void
    {
        SmsSetting::where('tenant_id', $this->tenant->id)->update(['auto_notify_invoice' => true]);
        $invoice = $this->createInvoice(['due_date' => today()->subDay(), 'status' => 'pending']);

        $this->artisan('billing:notify-overdue-invoices')->assertSuccessful();
        $this->artisan('billing:notify-overdue-invoices')->assertSuccessful();

        $invoice->refresh();
        $this->assertSame('overdue', $invoice->status);
        $this->assertNotNull($invoice->overdue_sms_queued_at);
        $this->assertSame(1, SmsRequest::where('customer_id', $this->customer->id)->count());
    }

    public function test_overdue_invoice_can_notify_after_tenant_enables_preference(): void
    {
        $invoice = $this->createInvoice(['due_date' => today()->subDay(), 'status' => 'pending']);

        $this->artisan('billing:notify-overdue-invoices')->assertSuccessful();
        $this->assertSame('overdue', $invoice->fresh()->status);
        $this->assertSame(0, SmsRequest::where('customer_id', $this->customer->id)->count());

        SmsSetting::where('tenant_id', $this->tenant->id)->update(['auto_notify_invoice' => true]);
        $this->artisan('billing:notify-overdue-invoices')->assertSuccessful();

        $this->assertNotNull($invoice->fresh()->overdue_sms_queued_at);
        $this->assertSame(1, SmsRequest::where('customer_id', $this->customer->id)->count());
    }

    public function test_customer_onboarding_invoice_sends_sms_when_tenant_opted_in(): void
    {
        SmsSetting::where('tenant_id', $this->tenant->id)->update(['auto_notify_invoice' => true]);

        $newCustomer = app(CustomerService::class)->createCustomer([
            'account_number' => 'INV-ONBOARD-001',
            'name' => 'New Invoice Subscriber',
            'phone' => '0711486334',
            'connection_type' => 'pppoe',
            'status' => 'active',
        ]);

        $invoice = Invoice::where('customer_id', $newCustomer->id)->firstOrFail();
        $this->assertNotNull($invoice->invoice_sms_queued_at);
        $this->assertDatabaseHas('sms_requests', [
            'tenant_id' => $this->tenant->id,
            'customer_id' => $newCustomer->id,
            'recipient' => '254711486334',
            'status' => 'accepted',
        ]);
    }

    public function test_subscriber_invoice_payment_sends_one_confirmation_when_enabled(): void
    {
        SmsSetting::where('tenant_id', $this->tenant->id)->update(['auto_notify_payment_received' => true]);
        $invoice = $this->createInvoice();

        app(InvoiceService::class)->processDemoPayment($invoice, 'demo_mpesa');

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertNotNull($invoice->payment_sms_queued_at);
        $this->assertSame(1, SmsRequest::where('customer_id', $this->customer->id)->count());
    }

    public function test_failed_platform_invoice_sms_is_not_marked_notified(): void
    {
        $platformInvoice = PlatformInvoice::create([
            'tenant_id' => $this->tenant->id,
            'invoice_number' => 'PLAT-INV-TEST-001',
            'billing_cycle_start' => today(),
            'billing_cycle_end' => today()->addDays(30),
            'invoice_date' => today(),
            'due_date' => today()->addDays(5),
            'base_amount_usd' => 4,
            'exchange_rate' => 130,
            'fx_provider' => 'test',
            'fx_timestamp' => now(),
            'total_amount_kes' => 520,
            'status' => 'pending',
        ]);

        $smsService = Mockery::mock(TalkSasaSmsService::class);
        $smsService->shouldReceive('sendSms')->once()->andReturn([
            'success' => false,
            'message' => 'Originator rejected',
            'response' => ['status' => 'error'],
        ]);
        $this->app->instance(TalkSasaSmsService::class, $smsService);

        $sent = app(PlatformLicensingService::class)->sendInvoiceSms($this->tenant, $platformInvoice);

        $this->assertFalse($sent);
        $this->assertNull($platformInvoice->fresh()->sms_notified_at);
    }

    public function test_platform_invoice_sms_uses_configured_tenant_sender(): void
    {
        $platformInvoice = PlatformInvoice::create([
            'tenant_id' => $this->tenant->id,
            'invoice_number' => 'PLAT-INV-SENDER-001',
            'billing_cycle_start' => today(),
            'billing_cycle_end' => today()->addDays(30),
            'invoice_date' => today(),
            'due_date' => today()->addDays(5),
            'base_amount_usd' => 4,
            'exchange_rate' => 130,
            'fx_provider' => 'test',
            'fx_timestamp' => now(),
            'total_amount_kes' => 520,
            'status' => 'pending',
        ]);

        config(['services.talksasa.sender_id' => 'TALKSASA']);
        $sent = app(PlatformLicensingService::class)->sendInvoiceSms($this->tenant, $platformInvoice);

        $this->assertTrue($sent);
        Http::assertSent(fn (\Illuminate\Http\Client\Request $request) =>
            $request['sender_id'] === 'TALKSASA'
        );
        $this->assertNotNull($platformInvoice->fresh()->sms_notified_at);
    }

    private function createInvoice(array $overrides = []): Invoice
    {
        return Invoice::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $this->customer->id,
            'invoice_number' => 'INV-' . Str::upper(Str::random(10)),
            'amount' => 2500,
            'tax_amount' => 0,
            'total_amount' => 2500,
            'due_date' => today()->addDays(7),
            'status' => 'pending',
        ], $overrides));
    }
}