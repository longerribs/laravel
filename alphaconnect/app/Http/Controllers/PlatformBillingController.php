<?php

namespace App\Http\Controllers;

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
        $pendingInvoice = PlatformInvoice::with('items')
            ->where('tenant_id', $tenant->id)
            ->where('status', 'pending')
            ->latest()
            ->first();

        // If within 5 days or expired and no pending invoice, generate one
        if (! $pendingInvoice) {
            $daysToExpiry = now()->diffInDays($license->current_period_ends_at ?? $license->trial_ends_at ?? now(), false);
            if ($daysToExpiry <= config('licensing.invoice_lead_days', 5) || $license->isExpired()) {
                $pendingInvoice = $this->licensingService->generateUpcomingInvoice($tenant);
            }
        } elseif (! $pendingInvoice->items->contains('service_type', 'elara_ai')) {
            $this->licensingService->attachAiLineItem($pendingInvoice, $tenant);
            $pendingInvoice->load('items');
        }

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
                'description' => $pendingInvoice ? 'KES '.number_format($pendingInvoice->total_amount_kes, 2) : '$4.00 USD Flat Rate',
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
                'billing_cycle_start' => $pendingInvoice->billing_cycle_start->format('M d, Y'),
                'billing_cycle_end' => $pendingInvoice->billing_cycle_end->format('M d, Y'),
                'invoice_date' => $pendingInvoice->invoice_date->format('M d, Y'),
                'due_date' => $pendingInvoice->due_date->format('M d, Y'),
                'base_amount_usd' => $pendingInvoice->base_amount_usd,
                'exchange_rate' => $pendingInvoice->exchange_rate,
                'total_amount_kes' => (float) $pendingInvoice->total_amount_kes,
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
     * Initiate M-Pesa STK Push for a platform invoice, OR process demo/direct payment.
     */
    public function pay(Request $request, PlatformInvoice $invoice): JsonResponse|RedirectResponse
    {
        abort_unless((int) $invoice->tenant_id === (int) $request->user()?->tenant_id, 403, 'This invoice is not available to the active tenant.');

        $request->validate([
            'payment_method' => ['required', 'string', 'in:mpesa,demo,card,cash'],
            'phone_number' => ['nullable', 'string', 'max:20'],
        ]);

        $method = $request->input('payment_method');

        // Demo / direct payment path — instant settlement
        if ($method === 'demo') {
            $payment = $this->licensingService->processLicensePayment(
                $invoice,
                'demo',
                ['phone_number' => $request->input('phone_number')]
            );

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'status' => 'completed',
                    'message' => "License renewed! Payment ref: {$payment->transaction_ref} (KES ".number_format($payment->amount_kes, 2).').',
                ]);
            }

            return redirect()->back()->with('success', "License renewed successfully! Payment ref: {$payment->transaction_ref} (KES ".number_format($payment->amount_kes, 2).'). Dashboard access is unlocked.');
        }

        // M-Pesa STK Push path
        if ($method === 'mpesa') {
            $phone = $request->input('phone_number');

            if (empty($phone)) {
                if ($request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'Phone number is required for M-Pesa payment.'], 422);
                }

                return redirect()->back()->withErrors(['phone_number' => 'Phone number is required for M-Pesa payment.']);
            }

            $result = $this->licensingService->initiateMpesaPayment($invoice, $phone);

            if ($request->wantsJson()) {
                return response()->json($result, $result['success'] ? 200 : 400);
            }

            if ($result['success']) {
                return redirect()->back()->with('success', $result['message']);
            }

            return redirect()->back()->withErrors(['mpesa' => $result['message']]);
        }

        // Cash / Card / Bank Transfer — direct settlement
        $payment = $this->licensingService->processLicensePayment($invoice, $method, [
            'phone_number' => $request->input('phone_number'),
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'status' => 'completed',
                'message' => "Payment recorded. Ref: {$payment->transaction_ref}",
            ]);
        }

        return redirect()->back()->with('success', "License renewed! Payment ref: {$payment->transaction_ref}");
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
