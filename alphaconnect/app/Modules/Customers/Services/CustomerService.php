<?php

namespace App\Modules\Customers\Services;

use App\Models\Customer;
use App\Modules\Customers\Repositories\CustomerRepository;
use App\Modules\Billing\Services\InvoiceSmsNotificationService;
use App\Modules\Notifications\Events\CustomerStatusUpdated;
use Illuminate\Support\Facades\DB;

class CustomerService
{
    public function __construct(
        protected CustomerRepository $repository,
        protected InvoiceSmsNotificationService $invoiceSmsNotifications
    ) {}

    public function createCustomer(array $data): Customer
    {
        [$customer, $invoice] = DB::transaction(function () use ($data) {
            $customer = $this->repository->create($data);

            $sub = $customer->activeSubscription ?? $customer->latestSubscription;
            $price = $sub && $sub->plan ? $sub->plan->price : 2500.00;

            // Automatically create initial invoice for newly onboarded customers
            $invoice = $customer->invoices()->create([
                'tenant_id' => $customer->tenant_id,
                'subscription_id' => $sub ? $sub->id : null,
                'invoice_number' => 'INV-2026-' . rand(1000, 9999),
                'amount' => $price,
                'tax_amount' => 0.00,
                'total_amount' => $price,
                'due_date' => now()->addDays(7),
                'status' => 'pending',
            ]);

            return [$customer, $invoice];
        });

        $this->invoiceSmsNotifications->invoiceIssued($invoice);

        return $customer;
    }

    public function updateCustomer(Customer $customer, array $data): Customer
    {
        $oldStatus = $customer->status;

        $updatedCustomer = $this->repository->update($customer, $data);

        if ($oldStatus !== $updatedCustomer->status) {
            event(new CustomerStatusUpdated($updatedCustomer, $oldStatus));
        }

        return $updatedCustomer;
    }

    public function updateStatus(Customer $customer, string $status): Customer
    {
        $oldStatus = $customer->status;
        $customer->status = $status;
        $customer->save();

        // Also update active subscriptions and network service status
        foreach ($customer->subscriptions as $sub) {
            $sub->update(['status' => $status]);
        }

        foreach ($customer->networkServices as $net) {
            $net->update(['status' => $status === 'active' ? 'active' : 'suspended']);
        }

        if ($oldStatus !== $status) {
            event(new CustomerStatusUpdated($customer, $oldStatus));
        }

        return $customer;
    }

    public function deleteCustomer(Customer $customer): bool
    {
        return $this->repository->delete($customer);
    }
}
