Problem Statement
ELARA AI metered usage is captured as a snapshot when platform:process-licensing generates the platform renewal invoice approximately 5 days before license expiry. Any AI usage incurred between that snapshot and expiry is not included on the generated invoice.The 5 day bill is pushed to next cycle, and the tenant is billed for that usage on the next invoice.
Current behavior carries the unbilled AI delta forward to the next generated invoice. This creates three problems:
1. Delayed billing: A tenant that renews is billed for the final days of AI usage roughly one cycle later (~30 days), not at renewal.
2. Revenue loss on churn: If the tenant does not renew, cancels, or expires without a subsequent invoice being generated, the final AI usage is never invoiced.
3. Frontend/amount mismatch: Adding a pre-payment true-up on the STK/portal path would update the server-side invoice and STK amount, but the current frontend continues displaying the pre-true-up total until a reload. The customer may therefore approve an M-Pesa amount different from the amount shown on the page.
The requirement is that a renewing tenant is billed for all ELARA AI usage for the expiring period at the time of renewal, with the amount shown to the customer matching the amount charged.

Suggested Fix: Bill the Final 5 Days of ELARA AI Usage at Renewal
Objective
Preserve platform:process-licensing and its cron schedule, but ensure that when a tenant renews, the invoice they see and pay includes all unbilled ELARA AI usage up to the payment cutoff — not just the usage that existed when the invoice was generated 5 days earlier.
The fix has two parts:
1. Server-side payment-time true-up — finalize AI usage before creating the payment/STK request.
2. Frontend quote step — show the updated invoice total before the user approves payment.
1. Preserve the existing cron
No changes to:
- routes/console.php
- App\Console\Commands\ProcessPlatformLicensingCommand
- The daily 06:15 UTC schedule
The cron continues to generate the renewal invoice and its provisional elara_ai line 5 days before expiry.
Only the meaning of that AI line changes: it becomes a provisional snapshot. The final amount is calculated during renewal.
Optionally label the line in the invoice metadata as:
{ "provisional": true, "finalized_at_payment": true }
2. Add a quote endpoint
Route
Route::post(
    'platform/invoices/{invoice}/ai-quote',
    [PlatformBillingController::class, 'aiQuote']
)->name('platform.invoices.ai_quote');
Behavior
aiQuote() must:
1. Authorize the invoice belongs to the active tenant.
2. Confirm the invoice is still pending.
3. Lock the invoice, tenant, and usage rows.
4. Compute the unbilled delta per usage row:
already_billed = sum of all elara_ai items for that usage row
                 (including items already on this invoice)
delta = cumulative total_cost_kes - already_billed
5. Return a quote without charging:
{
  "quote_id": "optional-opaque-token",
  "cutoff_at": "2026-12-11T05:00:00Z",
  "base_license_kes": 1134.00,
  "ai_true_up_kes": 100.00,
  "new_total_kes": 1234.00,
  "ai_breakdown": [
    {
      "month_key": "2026-12",
      "allocated_queries": 12,
      "allocated_tokens": 4200,
      "amount_kes": 100.00
    }
  ]
}
No invoice mutation is required for the quote itself. This keeps the endpoint fast and safe for display.
3. Add a settlement method
Add a method such as:
public function settleAiUsageForInvoice(
    PlatformInvoice $invoice,
    Tenant $tenant
): PlatformInvoice
It must:
1. Run inside a transaction.
2. Lock the invoice row, tenant, and usage rows.
3. Refuse if the invoice is not pending.
4. Refuse if a payment is already pending for that invoice.
5. Recompute the delta using the same logic as the quote.
6. If delta > 0, append a new elara_ai true-up line to the existing invoice:
[
    'service_type' => 'elara_ai',
    'description' => 'ELARA AI usage true-up to '.$cutoff->toDateTimeString(),
    'amount_kes' => $deltaKes,
    'metadata' => [
        'true_up' => true,
        'month_key' => $usage->month_key,
        'cutoff_at' => $cutoff->toIso8601String(),
        'cumulative_cost_kes' => $usage->total_cost_kes,
    ],
]
7. Update:
$invoice->ai_metered_amount_kes += $deltaKes;
$invoice->total_amount_kes += $deltaKes;
$invoice->ai_reconciled_at = now();
$invoice->ai_cutoff_at = $cutoff;
$invoice->save();
8. Be idempotent: rerunning immediately must produce delta = 0.
Important allocator change
Do not reuse attachAiLineItem() unchanged. It currently:
- returns immediately if any elara_ai item exists (:194-196);
- excludes items on the same invoice from the prior sum (:231-233).
Refactor the delta calculation into a shared method that:
- includes all existing AI items for the usage row, including items already on the current invoice;
- supports appending additional true-up lines to a pending invoice.
4. Call settlement from every renewal path
M-Pesa STK
In initiateMpesaPayment():
$invoice = $this->settleAiUsageForInvoice($invoice, $invoice->tenant);

$amount = (float) $invoice->fresh()->total_amount_kes;
// Create payment record and STK request using $amount
The STK prompt must use the refreshed total.
Cash / card / demo / direct payment
In processLicensePayment():
$invoice = $this->settleAiUsageForInvoice($invoice, $invoice->tenant);
// Then create the payment using the refreshed total
Callback
No change is required if the STK amount is the refreshed invoice total. handleMpesaCallback() already compares callback, requested, and invoice amounts.
5. Handle quote drift
If usage changes between the quote and the payment click, do not silently charge the new amount.
- pay should accept the quote total or quote token.
- On settlement, recompute the delta.
- If the new total differs from the quoted total, return HTTP 409 with the fresh quote:
{
  "success": false,
  "code": "amount_changed",
  "message": "Your invoice total changed because of new AI usage.",
  "quote": { ... }
}
- The frontend updates the displayed total and asks the user to confirm again.
- No STK request is sent until the user approves the updated amount.
This is the key protection against “silently changing the amount after they click Pay.”
6. Frontend: near-real-time invoice update
Update both:
- resources/js/Pages/Billing/Index.vue
- resources/js/Pages/Dashboard.vue
Use local reactive state
Replace direct prop usage with a local invoice object:
const invoice = ref(props.pendingInvoice);
Use invoice.value.total_amount_kes in the template instead of pendingInvoice.total_amount_kes.
Quote on drawer open
In openPaymentDrawer() / openExpiredPayment():
1. Open the drawer in a loading state:
Checking latest AI usage…
2. Call POST /platform/invoices/{id}/ai-quote.
3. Update invoice.value with:
- total_amount_kes
- ai_true_up_kes
- ai_breakdown
4. Display the breakdown before the payment button:
Base license                 KES 1,134.00
ELARA AI usage (to cutoff)   KES   100.00
Total due                    KES 1,234.00
5. Enable “Approve payment” only after the quote loads.
Send the quoted amount
submitPayment() sends the quote total or quote token. If the API returns amount_changed:
- update the local invoice total;
- show “Your total changed to KES X because of additional AI usage. Please review and confirm again.”;
- do not start polling or STK automatically.
After payment
- On successful pay, update local state from the response.
- Poll as today.
- On completion, keep the existing reload behavior:
- Billing page reloads on drawer close.
- Dashboard reloads the page on completion.
PDF/receipt
If the invoice PDF or receipt was generated before the true-up, regenerate it after settlement so the final document shows the true-up line.
7. Preserve invoice immutability where it matters
- Allow AI true-up lines only on a pending, unpaid invoice.
- Never modify a complete, cancelled, or paid invoice.
- Never change an invoice while an STK payment is pending.
- Once the invoice is paid, it becomes immutable.
8. Edge cases
Early renewal
If the tenant renews before expiry, the quote captures usage only up to the quote/payment cutoff. Usage after that cutoff belongs to the next cycle and is billed on the next invoice.
If the business requires “full period” billing even on early renewal, the period must be defined as ending at the renewal cutoff, or a post-expiry final true-up must run.
Direct/off-portal payments
If a customer pays the old amount through a bank or Paybill outside the portal, the true-up never runs. Choose one policy:
- make STK/portal the supported AI-inclusive renewal path;
- accept the payment as partial and keep the license expired until the balance is settled; or
- generate a supplementary AI invoice at expiry.
Concurrent payments
If a pending STK exists for the invoice, do not re-quote or change the total. Return the existing payment state.
Ambiguous legacy items
The tenant-wide ambiguous-legacy guard in attachAiLineItem() must be fixed first; otherwise the true-up is skipped for affected tenants.
Cancelled invoices
Exclude AI items on cancelled invoices from the “already billed” sum so that usage is not treated as collected.
9. Tests
Add feature tests for:
1. Cron generates the invoice at T−5 days with a provisional AI line.
2. Quote after additional usage returns the correct ai_true_up_kes and total.
3. Pay with a stale quote returns 409 amount_changed and sends no STK.
4. Pay with a fresh quote appends the true-up line and sends STK for the updated total.
5. Callback settles successfully against the refreshed amount.
6. Rerunning quote/settlement is idempotent.
7. No renewal → optional final true-up at expiry still bills the usage.
8. Frontend: drawer shows the updated total before the user approves payment; an amount_changed response updates the display and requires re-confirmation.
Summary
- Cron stays unchanged and continues generating the 5-day invoice.
- The invoice’s AI line is treated as provisional.
- A quote endpoint shows the current AI true-up before payment.
- A settlement method appends the true-up line and updates the total immediately before STK/payment.
- Quote drift returns 409 so the customer never pays an amount they did not see.
- The frontend updates the invoice total before the user approves payment, giving a near-real-time experience.

how does this reccomned fix handle arleady expired tenant after the 5 days above?if no ,add
### How the recommended fix handles an already-expired tenant

It **does not fully handle it**.

- The current billing page can generate a pending renewal invoice after expiry.
- If the tenant later pays that invoice, the new settlement code would true up usage and collect it.
- However, if the tenant never pays or opens the portal, there is no expiry-time AI reconciliation.
- If the invoice was never generated due to cron failure, an expired tenant can remain with unbilled usage indefinitely.

The fix therefore handles expiry only **at renewal/payment**, not as a no-renewal/churn event.

### Add this requirement

After `license` becomes expired, generate and/or reconcile a supplementary platform invoice containing only the unbilled final-period AI usage:

```php
$cutoff = now();

DB::transaction(function () use ($tenant, $cutoff) {
    $invoice = PlatformInvoice::query()
        ->where('tenant_id', $tenant->id)
        ->where('status', 'pending')
        ->latest()
        ->first();

    if (! $invoice) {
        $invoice = $this->generateUpcomingInvoice($tenant);
    }

    $this->settleAiUsageForInvoice(
        $invoice,
        $tenant,
        $cutoff
    );
});
```

Recommended billing policy:

- Run final reconciliation in `processDailyBillingCycles()` immediately after marking a tenant expired.
- If a valid pending renewal invoice exists, append the final AI delta to that invoice.
- If no renewal invoice exists, create a supplementary pending AI invoice.
- Mark usage as invoiced only after the true-up line is committed.
- Cancelled tenants should not receive an invoice.
- Quote/payment settlement must still use the same shared delta allocator.

This also requires a clear payment policy:

1. **Invoice before expiry:** settlement occurs during renewal.
2. **No renewal by expiry:** generate a final pending AI invoice.
3. **Unpaid final invoice:** keep the tenant expired.
4. **Partial/external payment:** do not mark AI usage collected unless that specific invoice is paid.
here is a review of the recommended fix for handling already-expired tenants after the 5-day snapshot period to concider:
### REVIEW-002: Handling Already-Expired Tenants After the 5-Day Snapshot Period
" version is directionally correct, but the generateUpcomingInvoice() path is less efficient and less accurate than a dedicated finalizer.
Merged recommended implementation
1. Keep the cron unchanged
processDailyBillingCycles() still generates the normal 5-day renewal invoice.
2. Finalize at expiry
if ($expiry->isPast() && $license->status !== 'expired' && $license->status !== 'cancelled') {
    $this->finalizeExpiredTenantAiUsage($tenant, $license, $expiry);

    $license->update(['status' => 'expired']);
    $licensesExpired++;
}
3. finalizeExpiredTenantAiUsage()
Run in one transaction:
DB::transaction(function () use ($tenant, $license, $expiry) {
    $tenant = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();

    $invoice = PlatformInvoice::where('tenant_id', $tenant->id)
        ->where('status', 'pending')
        ->latest('id')
        ->lockForUpdate()
        ->first();

    if ($invoice) {
        $this->settleAiUsageForInvoice($invoice, $tenant, $expiry);
        return;
    }

    $this->createFinalAiUsageInvoice($tenant, $expiry);
});
4. createFinalAiUsageInvoice()
Compute the unbilled delta first.
If delta <= 0, return without creating anything.
Create an AI-only invoice:
base_amount_usd = 0
total_amount_kes = delta
status = pending
billing_cycle_start = billing_cycle_end = expiry date or another distinct key
clear notes: “Final ELARA AI usage settlement”
Add the elara_ai line(s) using the shared allocator.
Set is_invoiced = true only after the line is committed.
Make reruns idempotent by checking for an existing final AI invoice for that tenant/cutoff.
5. Shared allocator
Use one method for quote, payment settlement, and expiry finalization:
already_billed = sum(all elara_ai items for the usage row,
                     including items on the current invoice)
delta = usage.total_cost_kes - already_billed
This prevents both double billing and missed billing.
6. Callback guard
In handleMpesaCallback(), before marking an expired tenant’s invoice complete:
recompute the delta;
if delta > 0, reject the old-amount payment or record it as partial;
keep the tenant expired until the final invoice is paid.
7. Backfill
Add:
php artisan ai:finalize-expired-usage
php artisan ai:finalize-expired-usage --apply
It scans existing expired tenants with unbilled AI usage and applies the same finalization logic.
8. Block AI after expiry
Apply license.active (or an equivalent guard) to the ELARA AI API routes. This makes the final amount deterministic and prevents post-expiry usage from accumulating.
Summary
Your policy is the right requirement.
Your code snippet is not accurate enough because of the now() cutoff, the generateUpcomingInvoice() call, and missing idempotency/callback/backfill handling.
Use your policy + a dedicated expiry finalizer that appends to a pending invoice or creates an AI-only final invoice, with a shared allocator and callback guard.
That is both more efficient and more accurate than either version alone."