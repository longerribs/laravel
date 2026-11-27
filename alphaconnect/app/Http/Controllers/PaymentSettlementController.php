<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Modules\Billing\Services\InvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PaymentSettlementController extends Controller
{
    public function __construct(
        protected InvoiceService $invoiceService
    ) {}

    public function index(Request $request): Response
    {
        $period = $request->query('period', 'all');
        $period = in_array($period, ['today', 'week', 'month', 'year', 'all'], true) ? $period : 'all';
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        // Period date boundaries
        $dateFrom = match ($period) {
            'today' => now()->startOfDay(),
            'week'  => now()->startOfWeek(),
            'month' => now()->startOfMonth(),
            'year'  => now()->startOfYear(),
            default => null,
        };
        $dateTo = now()->endOfDay();

        $paymentRows = DB::table('payments as p')
            ->leftJoin('customers as c', 'c.id', '=', 'p.customer_id')
            ->leftJoin('trans_actions_ke as tx', 'tx.id', '=', 'p.transaction_id')
            ->leftJoin('plans as tx_plan', 'tx_plan.id', '=', 'tx.plan_id')
            ->leftJoin('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->leftJoin('subscriptions as s', 's.id', '=', 'i.subscription_id')
            ->leftJoin('plans as invoice_plan', 'invoice_plan.id', '=', 's.plan_id')
            ->where(function ($q) {
                $q->whereIn('c.connection_type', ['pppoe', 'hotspot', 'both'])
                    ->orWhereNotNull('tx.site_id')
                    ->orWhereIn('tx_plan.access_type', ['pppoe', 'hotspot', 'both'])
                    ->orWhereNull('p.customer_id');
            })
            ->selectRaw("'payment' as source")
            ->selectRaw("CONCAT('payment-', p.id) as record_key")
            ->addSelect([
                'p.id as record_id',
                'p.customer_id',
                'c.name as customer_name',
                'c.account_number',
                'p.created_at',
                'p.amount',
                'p.status',
                'p.payment_method',
                'p.paid_at',
                'p.transaction_ref',
                'p.mpesa_receipt_number',
                'tx.checkout_request_id',
                'tx.merchant_request_id',
                'tx.trans_id',
                'tx.transaction_type',
                'tx.msisdn',
                'tx.trans_time as transaction_time',
            ])
            ->selectRaw("CASE
                WHEN tx.site_id IS NOT NULL OR tx.transaction_type = 'mpesa_stk' THEN 'hotspot'
                WHEN c.connection_type = 'both' AND COALESCE(tx_plan.access_type, invoice_plan.access_type) IN ('pppoe', 'hotspot')
                    THEN COALESCE(tx_plan.access_type, invoice_plan.access_type)
                ELSE c.connection_type
            END as connection_type")
            ->selectRaw("COALESCE(tx_plan.name, invoice_plan.name, 'Direct') as plan_name")
            ->selectRaw("COALESCE(p.mpesa_receipt_number, p.transaction_ref) as receipt_ref");

        $unmirroredTransactions = DB::table('trans_actions_ke as tx')
            ->leftJoin('customers as c', 'c.id', '=', 'tx.customer_id')
            ->leftJoin('plans as tx_plan', 'tx_plan.id', '=', 'tx.plan_id')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('payments as linked_payment')
                    ->whereColumn('linked_payment.transaction_id', 'tx.id');
            })
            ->where(function ($query) {
                $query->whereIn('c.connection_type', ['pppoe', 'hotspot', 'both'])
                    ->orWhereNotNull('tx.site_id')
                    ->orWhereIn('tx_plan.access_type', ['pppoe', 'hotspot', 'both'])
                    ->orWhereNull('tx.customer_id');
            })
            ->selectRaw("'transaction' as source")
            ->selectRaw("CONCAT('transaction-', tx.id) as record_key")
            ->addSelect([
                'tx.id as record_id',
                'tx.customer_id',
                'c.name as customer_name',
                'c.account_number',
                'tx.created_at',
                'tx.trans_amount as amount',
                'tx.status',
                DB::raw("'mpesa' as payment_method"),
                'tx.trans_time as paid_at',
                DB::raw('NULL as transaction_ref'),
                'tx.mpesa_receipt_number',
                'tx.checkout_request_id',
                'tx.merchant_request_id',
                'tx.trans_id',
                'tx.transaction_type',
                'tx.msisdn',
                'tx.trans_time as transaction_time',
            ])
            ->selectRaw("CASE
                WHEN tx.site_id IS NOT NULL OR tx.transaction_type = 'mpesa_stk' THEN 'hotspot'
                WHEN c.connection_type = 'both' AND tx_plan.access_type IN ('pppoe', 'hotspot') THEN tx_plan.access_type
                WHEN c.connection_type = 'both' AND tx_plan.access_type = 'both' THEN 'both'
                WHEN tx_plan.access_type IN ('pppoe', 'hotspot', 'both') THEN tx_plan.access_type
                ELSE c.connection_type
            END as connection_type")
            ->selectRaw("COALESCE(tx_plan.name, 'Direct') as plan_name")
            ->selectRaw('COALESCE(tx.mpesa_receipt_number, tx.trans_id, tx.checkout_request_id) as receipt_ref');

        $records = $paymentRows->unionAll($unmirroredTransactions);
        $baseMetrics = DB::query()->fromSub($records, 'payment_records');
        if ($dateFrom) {
            $baseMetrics->whereBetween('created_at', [$dateFrom, $dateTo]);
        }

        $query = (clone $baseMetrics);

        // Status filter: completed / pending (pending = payment health)
        if ($status && in_array($status, ['completed', 'pending', 'failed'])) {
            if (in_array($status, ['completed', 'pending', 'failed', 'cancelled', 'reversed'], true)) {
                $query->where('status', $status);
            } else {
                $status = '';
            }
        }

        // Search by customer name, receipt, or transaction ref
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('receipt_ref', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('account_number', 'like', "%{$search}%");
            });
        }

        $payments = $query->orderByDesc('created_at')->orderByDesc('record_id')->paginate(50)->withQueryString();

        $metrics = (clone $baseMetrics)->selectRaw("COUNT(*) as total_count,
            COALESCE(SUM(amount), 0) as total_amount,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) as completed_amount,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
            COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) as pending_amount,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count,
            COALESCE(SUM(CASE WHEN status = 'failed' THEN amount ELSE 0 END), 0) as failed_amount,
            COALESCE(SUM(CASE WHEN connection_type = 'pppoe' THEN amount ELSE 0 END), 0) as pppoe_amount,
            COALESCE(SUM(CASE WHEN connection_type = 'hotspot' THEN amount ELSE 0 END), 0) as hotspot_amount")
            ->first();

        $completedCount = (int) $metrics->completed_count;
        $pendingCount = (int) $metrics->pending_count;
        $healthDenominator = $completedCount + $pendingCount;
        $healthScore = $healthDenominator > 0
            ? (int) round(($completedCount / $healthDenominator) * 100)
            : 0;

        $methodBreakdown = (clone $baseMetrics)
            ->selectRaw('payment_method, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('payment_method')
            ->get()
            ->map(fn ($r) => [
                'method' => strtoupper($r->payment_method ?? 'OTHER'),
                'count'  => $r->count,
                'total'  => (float) $r->total,
            ])
            ->toArray();

        return Inertia::render('Payments/Index', [
            'payments' => $payments,
            'filters' => [
                'period' => $period,
                'status' => $status,
                'search' => $search,
            ],
            'summary' => [
                'total_amount'     => (float) $metrics->total_amount,
                'completed_amount' => (float) $metrics->completed_amount,
                'pending_amount'   => (float) $metrics->pending_amount,
                'failed_amount'    => (float) $metrics->failed_amount,
                'total_count'      => (int) $metrics->total_count,
                'completed_count'  => $completedCount,
                'pending_count'    => $pendingCount,
                'failed_count'     => (int) $metrics->failed_count,
                'health_score'     => $healthScore,
                'pppoe_amount'     => (float) $metrics->pppoe_amount,
                'hotspot_amount'   => (float) $metrics->hotspot_amount,
                'method_breakdown' => $methodBreakdown,
            ],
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
