<?php

namespace App\Http\Controllers;

use App\Exceptions\InvoiceSettlementConflictException;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Services\Licensing\FxRateService;
use App\Services\Licensing\PlatformLicensingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlatformBillingController extends Controller
{
    public function __construct(
        protected PlatformLicensingService $licensingService,
        protected FxRateService $fxRateService
    ) {}

    public function index(Request $request): Response
    {
        $tenantId = $request->user()?->tenant_id;
        $tenant = $tenantId ? Tenant::find($tenantId) : null;
        abort_unless($tenant, 403, 'An active tenant membership is required.');

        $license = $this->licensingService->getOrInitLicense($tenant);
        $pendingInvoice = $this->licensingService->resolvePendingRenewalInvoiceForPortal($tenant, $license);
        $pendingInvoiceQuote = null;
        if ($pendingInvoice && $pendingInvoice->status === 'pending') {
            try {
                $pendingInvoiceQuote = $this->licensingService->quoteAiUsageForInvoice($pendingInvoice, $tenant);
            } catch (InvoiceSettlementConflictException) {
                $pendingInvoiceQuote = null;
            }
        }

        $elaraAiLiveAmountKes = $pendingInvoiceQuote !== null
            ? (float) $pendingInvoiceQuote['total_ai_kes']
            : (float) ($this->licensingService->computeUnbilledAiAllocations($tenant, false)['total_delta_kes'] ?? 0.0);

        $usdToKesRate = $pendingInvoice
            ? [
                'rate' => (float) $pendingInvoice->exchange_rate,
                'is_fallback' => str_contains(strtolower((string) $pendingInvoice->fx_provider), 'fallback'),
            ]
            : $this->fxRateService->getUsdToKesRate();

        $recentInvoices = PlatformInvoice::where('tenant_id', $tenant->id)
            ->latest()
            ->take(5)
            ->get();

        // Build Timeline Milestones
        $trialStart = $license->trial_starts_at ? $license->trial_starts_at->format('M d, Y') : 'Day 1';
        $trialEnd = $license->trial_ends_at ? $license->trial_ends_at->format('M d, Y') : 'Day 14';
        $invDate = $pendingInvoice ? $pendingInvoice->invoice_date->format('M d, Y') : ($license->current_period_ends_at ? $license->current_period_ends_at->subDays(5)->format('M d, Y') : 'Pending');
        $dueDate = $pendingInvoice ? $pendingInvoice->due_date->format('M d, Y') : ($license->current_period_ends_at ? $license->current_period_ends_at->format('M d, Y') : 'Pending');
        $currentExpiry = $license->current_period_ends_at ? $license->current_period_ends_at->format('M d, Y') : $trialEnd;

        $timeline = [
            [
                'title' => 'Trial Started',
                'date' => $trialStart,
                'status' => 'completed',
                'description' => 'Your 14-day free trial has started',
            ],
            [
                'title' => 'Trial Ends',
                'date' => $trialEnd,
                'status' => $license->trial_ends_at && $license->trial_ends_at->isPast() ? 'completed' : 'current',
                'description' => 'Your first paid 30-day plan starts',
            ],
            [
                'title' => 'Invoice Ready',
                'date' => $invDate,
                'status' => $pendingInvoice ? 'completed' : 'pending',
                'description' => 'Sent 5 days before renewal',
            ],
            [
                'title' => 'Payment Due',
                'date' => $dueDate,
                'status' => $pendingInvoice && $pendingInvoice->status === 'complete' ? 'completed' : ($license->isExpired() ? 'failed' : ($pendingInvoice ? 'current' : 'pending')),
                'description' => $pendingInvoice ? 'KES '.number_format((float) ($pendingInvoiceQuote['new_total_kes'] ?? $pendingInvoice->total_amount_kes), 2) : '$4.00 USD Flat Rate',
            ],
            [
                'title' => 'Plan Active',
                'date' => $currentExpiry,
                'status' => $license->status === 'active' ? 'completed' : ($license->status === 'trial' ? 'current' : 'pending'),
                'description' => 'Your ISP tools are available',
            ],
        ];

        return Inertia::render('Billing/Index', [
            'license' => [
                'id' => $license->id,
                'status' => $license->status,
                'is_trial_active' => $license->isTrialActive(),
                'is_expired' => $license->isExpired(),
                'days_remaining_trial' => $license->daysRemainingInTrial(),
                'trial_starts_at' => $license->trial_starts_at?->toIso8601String(),
                'trial_ends_at' => $license->trial_ends_at?->toIso8601String(),
                'current_period_starts_at' => $license->current_period_starts_at?->toIso8601String(),
                'current_period_ends_at' => $license->current_period_ends_at?->toIso8601String(),
                'formatted_expiry' => $currentExpiry,
            ],
            'pendingInvoice' => $pendingInvoice ? [
                'id' => $pendingInvoice->id,
                'invoice_number' => $pendingInvoice->invoice_number,
                'invoice_kind' => $pendingInvoice->invoice_kind ?? PlatformInvoice::KIND_LICENSE_RENEWAL,
                'billing_cycle_start' => $pendingInvoice->billing_cycle_start->format('M d, Y'),
                'billing_cycle_end' => $pendingInvoice->billing_cycle_end->format('M d, Y'),
                'invoice_date' => $pendingInvoice->invoice_date->format('M d, Y'),
                'due_date' => $pendingInvoice->due_date->format('M d, Y'),
                'base_amount_usd' => $pendingInvoice->base_amount_usd,
                'exchange_rate' => $pendingInvoice->exchange_rate,
                'ai_metered_amount_kes' => (float) ($pendingInvoiceQuote['total_ai_kes'] ?? $pendingInvoice->ai_metered_amount_kes),
                'ai_true_up_kes' => (float) ($pendingInvoiceQuote['ai_true_up_kes'] ?? 0),
                'total_amount_kes' => (float) ($pendingInvoiceQuote['new_total_kes'] ?? $pendingInvoice->total_amount_kes),
                'initial_quote' => $pendingInvoiceQuote,
                'status' => $pendingInvoice->status,
                'items' => $pendingInvoice->items,
            ] : null,
            'recentInvoices' => $recentInvoices,
            'timeline' => $timeline,
            'usdToKesRate' => [
                'rate' => (float) ($usdToKesRate['rate'] ?? 0),
                'is_fallback' => (bool) ($usdToKesRate['is_fallback'] ?? false),
                'is_invoice_rate' => (bool) $pendingInvoice,
            ],
            'elaraAiLiveAmountKes' => $elaraAiLiveAmountKes,
            'config' => [
                'base_price_usd' => config('licensing.base_price_usd', 4.00),
                'trial_days' => config('licensing.trial_days', 14),
                'billing_cycle_days' => config('licensing.billing_cycle_days', 30),
                'company' => config('licensing.company'),
                'services' => config('licensing.services'),
            ],
        ]);
    }

    /**
     * Compute a non-mutating ELARA AI true-up quote for a pending platform invoice.
     */
    public function aiQuote(Request $request, PlatformInvoice $invoice): JsonResponse
    {
        $tenantId = $request->user()?->tenant_id;
        abort_unless((int) $invoice->tenant_id === (int) $tenantId, 403, 'This invoice is not available to the active tenant.');

        $tenant = Tenant::query()->findOrFail($tenantId);

        try {
            $quote = $this->licensingService->quoteAiUsageForInvoice($invoice, $tenant);

            return response()->json($quote);
        } catch (InvoiceSettlementConflictException $e) {
            return response()->json(array_merge([
                'success' => false,
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], $e->payload), $e->httpStatus);
        }
    }

    /**
     * Initiate M-Pesa STK Push for a platform invoice, OR process demo/direct payment.
     */
    public function pay(Request $request, PlatformInvoice $invoice): JsonResponse|RedirectResponse
    {
        abort_unless((int) $invoice->tenant_id === (int) $request->user()?->tenant_id, 403, 'This invoice is not available to the active tenant.');

        $request->validate([
            'payment_method' => ['required', 'string', 'in:mpesa,demo,card,cash'],
            'phone_number' => ['nullable', 'string', 'max:20'],
            'quoted_total_kes' => ['nullable', 'numeric', 'min:0'],
        ]);

        $method = $request->input('payment_method');
        $quotedTotalKes = $request->filled('quoted_total_kes')
            ? (float) $request->input('quoted_total_kes')
            : null;

        // M-Pesa STK Push path
        if ($method === 'mpesa') {
            $phone = $request->input('phone_number');

            if (empty($phone)) {
                if ($request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'Phone number is required for M-Pesa payment.'], 422);
                }

                return redirect()->back()->withErrors(['phone_number' => 'Phone number is required for M-Pesa payment.']);
            }

            $result = $this->licensingService->initiateMpesaPayment($invoice, $phone, $quotedTotalKes);

            if ($request->wantsJson()) {
                $statusCode = $result['success']
                    ? 200
                    : ($result['status_code'] ?? 400);

                return response()->json($result, $statusCode);
            }

            if ($result['success']) {
                return redirect()->back()->with('success', $result['message']);
            }

            return redirect()->back()->withErrors(['mpesa' => $result['message']]);
        }

        // Demo / Cash / Card / Bank Transfer — direct settlement
        try {
            $payment = $this->licensingService->processLicensePayment(
                $invoice,
                $method,
                ['phone_number' => $request->input('phone_number')],
                $quotedTotalKes
            );
        } catch (InvoiceSettlementConflictException $e) {
            if ($request->wantsJson()) {
                return response()->json(array_merge([
                    'success' => false,
                    'code' => $e->errorCode,
                    'message' => $e->getMessage(),
                ], $e->payload), $e->httpStatus);
            }

            return redirect()->back()->withErrors(['payment' => $e->getMessage()]);
        }

        if ($request->wantsJson()) {
            $message = $method === 'demo'
                ? "License renewed! Payment ref: {$payment->transaction_ref} (KES ".number_format($payment->amount_kes, 2).').'
                : "Payment recorded. Ref: {$payment->transaction_ref}";

            return response()->json([
                'success' => true,
                'status' => 'completed',
                'transaction_ref' => $payment->transaction_ref,
                'amount_kes' => (float) $payment->amount_kes,
                'message' => $message,
            ]);
        }

        return redirect()->back()->with('success', "License renewed successfully! Payment ref: {$payment->transaction_ref} (KES ".number_format($payment->amount_kes, 2).'). Dashboard access is unlocked.');
    }

    /**
     * Poll the status of the most recent payment for a platform invoice.
     * Used by the frontend polling loop after STK push is initiated.
     */
    public function paymentStatus(Request $request, PlatformInvoice $invoice): JsonResponse
    {
        abort_unless((int) $invoice->tenant_id === (int) $request->user()?->tenant_id, 403, 'This invoice is not available to the active tenant.');

        $status = $this->licensingService->pollPaymentStatus($invoice);

        return response()->json($status);
    }
}
