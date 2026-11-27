<?php

namespace App\Modules\Billing\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Modules\Billing\Services\InvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function __construct(
        protected InvoiceService $invoiceService
    ) {}

    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $search = $request->query('search');

        $query = Invoice::with(['customer.subscriptions.plan', 'customer.networkServices', 'payments'])->latest();

        if ($status && in_array($status, ['pending', 'paid', 'overdue', 'failed', 'refunded'])) {
            $query->where('status', $status);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', function ($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%")
                         ->orWhere('account_number', 'like', "%{$search}%");
                  });
            });
        }

        $invoices = $query->paginate(10)->withQueryString();
        $customers = Customer::all();

        return Inertia::render('Invoices/Index', [
            'invoices' => $invoices,
            'customers' => $customers,
            'filters' => [
                'status' => $status ?? '',
                'search' => $search ?? '',
            ],
            'summary' => [
                'total_amount' => (float) Invoice::sum('amount'),
                'paid_amount' => (float) Invoice::where('status', 'paid')->sum('amount'),
                'pending_amount' => (float) Invoice::where('status', 'pending')->sum('amount'),
                'failed_amount' => (float) Invoice::whereIn('status', ['overdue', 'failed'])->sum('amount'),
            ]
        ]);
    }

    public function payDemo(Request $request, Invoice $invoice): RedirectResponse
    {
        $request->validate([
            'payment_method' => ['required', 'in:demo_mpesa,demo_card,mpesa,cash'],
        ]);

        $payment = $this->invoiceService->processDemoPayment($invoice, $request->input('payment_method'));

        return redirect()->back()->with('success', "Payment of KES {$payment->amount} successfully processed via {$payment->payment_method} (Ref: {$payment->mpesa_receipt_number}). Invoice {$invoice->invoice_number} is marked as PAID.");
    }
}
