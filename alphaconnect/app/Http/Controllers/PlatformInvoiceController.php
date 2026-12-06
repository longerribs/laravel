<?php

namespace App\Http\Controllers;

use App\Exceptions\InvoiceSettlementConflictException;
use App\Models\PlatformInvoice;
use App\Models\Tenant;
use App\Services\Licensing\PlatformLicensingService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PlatformInvoiceController extends Controller
{
    public function __construct(
        protected PlatformLicensingService $licensingService
    ) {}

    public function index(Request $request): Response
    {
        $tenantId = $request->user()?->tenant_id;
        $tenant = $tenantId ? Tenant::find($tenantId) : null;
        abort_unless($tenant, 403, 'An active tenant membership is required.');

        $status = $request->query('status');
        $search = $request->query('search');

        $query = PlatformInvoice::with(['items', 'payments', 'tenant'])
            ->where('tenant_id', $tenant->id)
            ->latest();

        if ($status && in_array($status, ['pending', 'complete', 'cancelled'])) {
            $query->where('status', $status);
        }

        if ($search) {
            $query->where('invoice_number', 'like', "%{$search}%");
        }

        $invoices = $query->paginate(10)->withQueryString();

        $pendingTrueUpTotal = 0.0;
        $invoices->getCollection()->transform(function (PlatformInvoice $inv) use ($tenant, &$pendingTrueUpTotal) {
            if ($inv->status === 'pending') {
                try {
                    $quote = $this->licensingService->quoteAiUsageForInvoice($inv, $tenant);
                    $inv->setAttribute('ai_true_up_kes', (float) $quote['ai_true_up_kes']);
                    $inv->setAttribute('initial_quote', $quote);
                    $inv->ai_metered_amount_kes = $quote['total_ai_kes'];
                    $inv->total_amount_kes = $quote['new_total_kes'];
                    $pendingTrueUpTotal += (float) $quote['ai_true_up_kes'];
                } catch (InvoiceSettlementConflictException) {
                    // Keep persisted values when invoice cannot be quoted
                }
            }

            return $inv;
        });

        return Inertia::render('Invoices/PlatformInvoices', [
            'invoices' => $invoices,
            'filters' => [
                'status' => $status ?? '',
                'search' => $search ?? '',
            ],
            'summary' => [
                'total_billed' => (float) PlatformInvoice::where('tenant_id', $tenant->id)->sum('total_amount_kes') + $pendingTrueUpTotal,
                'total_paid' => (float) PlatformInvoice::where('tenant_id', $tenant->id)->where('status', 'complete')->sum('total_amount_kes'),
                'total_pending' => (float) PlatformInvoice::where('tenant_id', $tenant->id)->where('status', 'pending')->sum('total_amount_kes') + $pendingTrueUpTotal,
            ],
            'company' => config('licensing.company'),
        ]);
    }

    public function downloadPdf(PlatformInvoice $invoice): HttpResponse
    {
        abort_unless((int) $invoice->tenant_id === (int) request()->user()?->tenant_id, 403, 'Unauthorized access to this invoice.');

        $invoice->load(['items', 'tenant', 'payments']);
        $company = config('licensing.company');

        $html = view('invoices.platform_pdf', [
            'invoice' => $invoice,
            'company' => $company,
        ])->render();

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="Invoice-'.$invoice->invoice_number.'.html"',
        ]);
    }
}
