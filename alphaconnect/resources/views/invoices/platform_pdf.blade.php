<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice - {{ $invoice->invoice_number }}</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #1e293b;
            margin: 0;
            padding: 40px;
            background: #ffffff;
        }
        .invoice-container {
            max-width: 800px;
            margin: 0 auto;
            border: 1px solid #e2e8f0;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #0284c7;
            padding-bottom: 24px;
            margin-bottom: 30px;
        }
        .logo-title {
            font-size: 26px;
            font-weight: 800;
            color: #0284c7;
            margin: 0;
        }
        .tagline {
            font-size: 12px;
            color: #64748b;
            margin-top: 4px;
        }
        .invoice-title {
            text-align: right;
        }
        .invoice-title h2 {
            font-size: 28px;
            margin: 0;
            color: #0f172a;
            letter-spacing: -0.5px;
        }
        .status-badge {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 9999px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            margin-top: 8px;
        }
        .status-complete {
            background-color: #dcfce7;
            color: #166534;
        }
        .status-pending {
            background-color: #fef9c3;
            color: #854d0e;
        }
        .grid-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-bottom: 32px;
        }
        .box {
            background: #f8fafc;
            padding: 16px 20px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        .box-title {
            font-size: 11px;
            text-transform: uppercase;
            color: #64748b;
            font-weight: 700;
            margin-bottom: 8px;
        }
        .box p {
            margin: 4px 0;
            font-size: 14px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
        }
        th {
            background: #f1f5f9;
            text-align: left;
            padding: 12px 16px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            color: #475569;
            border-bottom: 1px solid #cbd5e1;
        }
        td {
            padding: 14px 16px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 14px;
        }
        .text-right {
            text-align: right;
        }
        .totals-section {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 30px;
        }
        .totals-table {
            width: 320px;
        }
        .totals-table td {
            padding: 8px 12px;
        }
        .grand-total {
            font-size: 18px;
            font-weight: 800;
            color: #0284c7;
            border-top: 2px solid #cbd5e1;
        }
        .fx-info {
            font-size: 12px;
            color: #64748b;
            font-style: italic;
            margin-top: 4px;
        }
        .instructions {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 8px;
            padding: 16px 20px;
            font-size: 13px;
            color: #166534;
        }
        .print-btn {
            background: #0284c7;
            color: #ffffff;
            border: none;
            padding: 10px 20px;
            font-size: 14px;
            font-weight: 600;
            border-radius: 6px;
            cursor: pointer;
            margin-bottom: 20px;
        }
        @media print {
            .no-print {
                display: none;
            }
            body {
                padding: 0;
            }
            .invoice-container {
                border: none;
                box-shadow: none;
                padding: 0;
            }
        }
    </style>
</head>
<body>
    <div class="no-print" style="max-width: 800px; margin: 0 auto; margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center;">
        <button class="print-btn" onclick="window.print()">🖨️ Print / Save as PDF</button>
        <span style="font-size: 13px; color: #64748b;">Official AlphaConnect SaaS Billing Document</span>
    </div>

    <div class="invoice-container">
        <div class="header">
            <div>
                <h1 class="logo-title">{{ $company['name'] }}</h1>
                <div class="tagline">Carrier-Grade ISP Infrastructure & Billing Core</div>
                <div style="margin-top: 8px; font-size: 13px; color: #475569;">
                    {{ $company['email'] }} | {{ $company['phone'] }}<br>
                    {{ $company['address'] }}
                </div>
            </div>
            <div class="invoice-title">
                <h2>INVOICE</h2>
                <div style="font-weight: 700; color: #0284c7; font-size: 15px;">#{{ $invoice->invoice_number }}</div>
                <div class="status-badge {{ $invoice->status === 'complete' || $invoice->status === 'completed' ? 'status-complete' : 'status-pending' }}">
                    {{ strtoupper($invoice->status === 'complete' || $invoice->status === 'completed' ? 'COMPLETED' : 'PENDING') }}
                </div>
            </div>
        </div>

        <div class="grid-details">
            <div class="box">
                <div class="box-title">Billed To (Tenant)</div>
                <p><strong>{{ $invoice->tenant->name ?? 'AlphaConnect ISP' }}</strong></p>
                <p>Account: {{ $invoice->tenant->account_number ?? $invoice->tenant->slug ?? 'ALN-TENANT' }}</p>
                <p>Phone: {{ $invoice->tenant->phone ?? 'N/A' }}</p>
            </div>
            <div class="box">
                <div class="box-title">Invoice Information</div>
                <p><strong>Invoice Date:</strong> {{ \Carbon\Carbon::parse($invoice->invoice_date)->format('F d, Y') }}</p>
                <p><strong>Due Date:</strong> {{ \Carbon\Carbon::parse($invoice->due_date)->format('F d, Y') }}</p>
                <p><strong>Billing Cycle:</strong> {{ \Carbon\Carbon::parse($invoice->billing_cycle_start)->format('M d, Y') }} – {{ \Carbon\Carbon::parse($invoice->billing_cycle_end)->format('M d, Y') }}</p>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Service Description</th>
                    <th>Service Type</th>
                    <th class="text-right">Base USD</th>
                    <th class="text-right">Applied FX Rate</th>
                    <th class="text-right">Amount (KES)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($invoice->items as $item)
                    <tr>
                        <td>
                            <strong>{{ $item->description }}</strong>
                            @if ($item->service_type === 'elara_ai' && is_array($item->metadata))
                                <div style="margin-top: 4px; color: #64748b; font-size: 11px;">
                                    @if (!empty($item->metadata['month_key']))
                                        Usage month: {{ $item->metadata['month_key'] }}.
                                    @endif
                                    @if (isset($item->metadata['allocated_total_tokens']))
                                        Allocated: {{ number_format((int) $item->metadata['allocated_total_tokens']) }} tokens across {{ number_format((int) ($item->metadata['allocated_queries_count'] ?? 0)) }} requests.
                                    @elseif (!empty($item->metadata['is_free_tier']))
                                        Included credits used: {{ (int) ($item->metadata['free_credits_used'] ?? 0) }}/{{ (int) ($item->metadata['free_credits_total'] ?? 0) }}.
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td style="color: #64748b; text-transform: capitalize;">
                            {{ str_replace('_', ' ', $item->service_type) }}
                        </td>
                        <td class="text-right">
                            {{ $item->currency === 'USD' ? '$' . number_format($item->base_amount, 2) : '—' }}
                        </td>
                        <td class="text-right" style="color: #64748b; font-size: 12px;">
                            {{ $item->currency === 'USD' ? number_format($item->exchange_rate, 2) . ' KES/USD' : '1.00' }}
                        </td>
                        <td class="text-right" style="font-weight: 600;">
                            KES {{ number_format($item->amount_kes, 2) }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td><strong>AlphaConnect Platform 30-Day License</strong></td>
                        <td>License</td>
                        <td class="text-right">${{ number_format($invoice->base_amount_usd, 2) }}</td>
                        <td class="text-right">{{ number_format($invoice->exchange_rate, 2) }}</td>
                        <td class="text-right">KES {{ number_format($invoice->total_amount_kes, 2) }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="totals-section">
            <table class="totals-table">
                @if (($invoice->invoice_kind ?? 'license_renewal') !== 'ai_final_settlement')
                    <tr>
                        <td>Base USD Equivalent:</td>
                        <td class="text-right">${{ number_format($invoice->base_amount_usd, 2) }} USD</td>
                    </tr>
                    <tr>
                        <td>Exchange Rate:</td>
                        <td class="text-right">{{ number_format($invoice->exchange_rate, 2) }} KES/USD</td>
                    </tr>
                @endif
                @if ((float) $invoice->ai_metered_amount_kes > 0)
                    <tr>
                        <td>ELARA AI Metered (KES):</td>
                        <td class="text-right">KES {{ number_format($invoice->ai_metered_amount_kes, 2) }}</td>
                    </tr>
                @endif
                <tr class="grand-total">
                    <td>Total Due (KES):</td>
                    <td class="text-right">KES {{ number_format($invoice->total_amount_kes, 2) }}</td>
                </tr>
            </table>
        </div>

        <div class="instructions">
            <h4 style="margin: 0 0 8px 0; font-size: 14px;">Payment Instructions (M-Pesa & Bank)</h4>
            <div>• <strong>M-Pesa Paybill:</strong> {{ $company['paybill'] }} | <strong>Account:</strong> {{ $invoice->invoice_number }}</div>
            <div style="margin-top: 4px;">• <strong>Bank Transfer:</strong> {{ $company['bank_details'] }}</div>
            <div style="margin-top: 4px; font-size: 11px; color: #15803d;">
                @if (($invoice->invoice_kind ?? 'license_renewal') === 'ai_final_settlement')
                    * This invoice settles final-period ELARA AI usage up to {{ $invoice->ai_cutoff_at ? \Carbon\Carbon::parse($invoice->ai_cutoff_at)->format('M d, Y H:i') : \Carbon\Carbon::parse($invoice->due_date)->format('M d, Y') }}.
                @else
                    * Payments made will instantly renew your 30-day licensing cycle anchored to {{ \Carbon\Carbon::parse($invoice->due_date)->format('M d, Y') }}.
                @endif
            </div>
        </div>
    </div>
</body>
</html>
