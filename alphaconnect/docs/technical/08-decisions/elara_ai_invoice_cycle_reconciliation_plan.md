# ELARA AI Invoice-Cycle Reconciliation Plan

**Date:** 2026-12-03  
**Status:** Implementation completed locally; production reconciliation and rollout remain outstanding.  
**Scope:** Ensure tenant platform invoices capture all billable ELARA AI usage without changing an invoice after it has been issued or paid.

## Summary

ELARA records metered usage in one row per tenant and UTC calendar month. Platform invoices are generated on the tenant's licensing cycle, commonly five days before expiry. Invoice generation currently copies the row's full cost into an invoice item and marks the whole row invoiced. Chat can then continue increasing that row. Later invoices filter out the row because it remains marked invoiced, so the extra amount can be missed.

Recommended direction: preserve the monthly usage row as the cumulative usage ledger, treat invoice items linked to it as immutable allocations, and invoice only the unallocated difference on a later invoice. Use the existing `platform_invoice_items.ai_tenant_monthly_usage_id` relationship as allocation history; do not treat the usage row's single `platform_invoice_id` or boolean `is_invoiced` as the authoritative history once a row can span invoices. Keep already-issued invoice totals stable.

## Implementation Status (2026-12-03)

- Incremental allocations use linked AI invoice items and legacy month metadata to invoice only the remaining KES amount. The usage row's singular `platform_invoice_id` is retained as a first-allocation compatibility pointer; invoice items are authoritative.
- Tenant locking serializes cycle invoice lookup/creation, and a database unique key now enforces one invoice per tenant and exact cycle dates. The migration stops with an actionable error if duplicate cycles already exist; it does not delete or merge invoices.
- Existing pending invoices are immutable. Billing pages no longer append a missing AI line after invoice creation; unresolved usage stays eligible for a later invoice.
- `ai:reconcile-invoice-allocations` defaults to dry-run, reports duplicate cycles, safe links, ambiguous records, and unmatched records, and links only unambiguous legacy items with tenant and `month_key` metadata when run with `--apply`.
- Uncached Gemini-backed suggestions now reserve/finalize tenant usage like chat. Five-minute cache hits do not consume credits. The ELARA widget discloses the one-credit behavior for new suggestions.
- Platform M-Pesa callback settlement compares the provider amount with both the recorded request and invoice total using the whole-KES rounding used by Daraja STK requests. A mismatch fails the payment without completing the invoice.
- Platform invoice list and HTML/PDF invoice render the AI usage month, allocated tokens/requests, and KES line amount.
- Local focused tests, format checks, and frontend build still need to be recorded after the latest code changes. Production database checks, reconciliation, and payment smoke tests have not been performed.

## Production Reconciliation Runbook

Do not run this against production until a database backup is available and the output has an operator review. The command's default is read-only:

1. Deploy the application code and run `php artisan ai:reconcile-invoice-allocations`. Review all `SAFE`, `AMBIGUOUS`, `UNMATCHED`, and `DUPLICATE_CYCLE` output. A non-zero exit means at least one item/cycle needs manual review.
2. Resolve duplicate tenant/cycle invoices according to accounting policy. Do not delete, merge, or rewrite paid invoices automatically. The new uniqueness migration intentionally fails rather than guessing if duplicates remain.
3. After reviewing safe matches, run `php artisan ai:reconcile-invoice-allocations --apply` to backfill only `ai_tenant_monthly_usage_id` on unambiguous legacy line items. This does not change invoice totals or item amounts.
4. Run `php artisan migrate --force`. The migration rechecks for duplicate tenant/cycle invoices and adds the database unique constraint only when the data is clean.
5. Run `php artisan ai:reconcile-invoice-allocations` again. Confirm duplicate cycles are zero and investigate all ambiguous/unmatched items; do not force-link a legacy item without a verified tenant/month mapping.
6. Compare monthly usage totals with the sum of linked AI allocation items. For every row, confirm cumulative cost is at least the sum already allocated; any positive difference remains eligible for a future invoice. Confirm completed invoices are unchanged.
7. Test a non-production M-Pesa callback at the actual rounded STK amount and an underpayment. Only the exact request/invoice amount should complete the invoice.

The production runbook is a procedure, not evidence that production has been inspected or reconciled.

## Current Code Path

- [AiMeteredBillingService.php](../../../app/Services/AI/AiMeteredBillingService.php) reserves before chat and increments the tenant-month usage totals when a completed provider response is finalized.
- [PlatformLicensingService.php](../../../app/Services/Licensing/PlatformLicensingService.php) generates invoices under a tenant lock and allocates only the positive difference between cumulative usage and prior linked invoice items. The usage row's `platform_invoice_id` is retained as a first-allocation compatibility pointer; invoice items are the allocation history.
- [PlatformInvoiceItem.php](../../../app/Models/PlatformInvoiceItem.php) stores the usage-row link, allocated amount, and incremental/cumulative JSON metadata. [2026_12_03_000001_add_unique_tenant_platform_invoice_cycle.php](../../../database/migrations/2026_12_03_000001_add_unique_tenant_platform_invoice_cycle.php) adds a tenant/cycle uniqueness invariant after checking for duplicates.
- [routes/console.php](../../../routes/console.php) schedules `platform:process-licensing` daily. [PlatformBillingController.php](../../../app/Http/Controllers/PlatformBillingController.php) may create an upcoming invoice but does not append usage to an existing pending invoice; pending invoices are customer-visible snapshots.
- [ReconcileAiInvoiceAllocations.php](../../../app/Console/Commands/ReconcileAiInvoiceAllocations.php) defaults to a read-only dry run and links only unambiguous legacy items when invoked with `--apply`.
- [AIController.php](../../../app/Http/Controllers/AIController.php) reserves/finalizes usage for successful uncached Gemini suggestions; cache hits do not invoke Gemini. If fresh provider usage is incomplete or unverifiable, the endpoint releases the reservation and returns an error rather than delivering unbilled provider output.
- [PlatformInvoiceController.php](../../../app/Http/Controllers/PlatformInvoiceController.php), [PlatformInvoices.vue](../../../resources/js/Pages/Invoices/PlatformInvoices.vue), and [platform_pdf.blade.php](../../../resources/views/invoices/platform_pdf.blade.php) expose the AI usage month, allocated tokens/requests, and KES line amount.
- The tests and frontend build were intentionally not run during the current continuation at the user's request. Production database reconciliation and payment smoke tests remain outstanding.

## Implemented Billing Invariants

1. **Keep the usage ledger cumulative.** Continue recording usage by `(tenant_id, month_key)`; do not reset or rewrite usage totals when generating an invoice.
2. **Make invoice allocations the billing source of truth.** Each new allocation is the positive KES difference between cumulative usage and all prior allocations for that usage month. Invoice items retain incremental and cumulative metadata.
3. **Freeze pending invoices.** Pending invoices are visible and payable, so later usage does not modify them. It is carried to the next eligible invoice.
4. **Retain compatibility state without using it as history.** `is_invoiced` is cleared on new positive metered cost and set after allocation. The singular `platform_invoice_id` remains only as the first-allocation pointer; subsequent allocation discovery uses invoice items and legacy month metadata.
5. **Serialize billing operations.** Usage finalization and invoice allocation lock the tenant before usage rows. Invoice generation lookup/creation runs under the tenant lock and is backed by a unique tenant/cycle index.
6. **Meter fresh Gemini suggestions.** Uncached successful provider-backed generation uses tenant reservations/finalization; cache hits are free. Incomplete or unverifiable provider results are rejected, not returned unbilled.
7. **Reconcile and explain charges.** A dry-run-first command reports duplicate cycles and legacy links; `--apply` only links unambiguous records. Invoice list and PDF output expose the usage month, allocated tokens/requests, and amount. M-Pesa callback settlement verifies callback, requested, and invoice amounts using Daraja's whole-KES rounding.

## Rollout Record

1. **Completed locally:** incremental allocations, immutable pending invoices, first-allocation compatibility pointer, and tenant-level cycle serialization are implemented.
2. **Completed locally:** unique cycle migration, dry-run reconciliation command, suggestion metering, M-Pesa amount reconciliation, and invoice list/PDF metadata presentation are implemented.
3. **Not performed in this continuation:** application tests and frontend build were skipped at the user's request. Production migration, reconciliation, database verification, and payment smoke tests remain outstanding.

## Tests and Acceptance Criteria

- Generate invoice A from partial-month usage; finalize additional metered chat usage in that same month; generate invoice B. Invoice A remains unchanged and invoice B contains only the unallocated delta.
- Generate invoice A at the UTC month boundary, then create usage in the next month. The new row is independently allocatable and the previous month's remainder remains collectible.
- Re-run invoice generation and open the billing page repeatedly. No duplicate invoice, AI line item, or charge is created.
- Run chat finalization concurrently with invoice allocation using the production database engine. Every finalized charge appears exactly once in cumulative usage and exactly once across invoice allocations; no usage is lost or double-counted.
- Verify zero-cost/free-only rows do not create a positive AI charge and remain accurately described on the invoice.
- Verify old `is_invoiced` rows with a usage/allocation difference produce only the difference on a later invoice and never mutate a completed invoice.
- Verify invoice item metadata sums to the allocated USD/KES totals and invoice amount totals equal the base/license and service items plus AI allocations.
- Verify uncached suggestions consume one included credit or metered budget reservation, cached suggestions consume none, and suggestion limits cannot bypass tenant budget controls.
- Verify M-Pesa success callbacks with exact amount, underpayment, overpayment, missing amount, and duplicate callback; only a valid payment completes an invoice.
- Preserve existing tenant scoping, invoice ownership checks, free-credit behavior, budget ceiling, and completed-provider-usage requirements.

## Risks and Open Questions

- **Issue point:** Pending invoices are customer-visible and payable in the current flow; treat them as immutable. Late AI usage remains eligible for a later invoice.
- **AI charge interval:** Current AI aggregation is by UTC calendar month while license invoices follow a 30-day tenant cycle. The incremental approach preserves both existing periods but may place a month's usage remainder on a later license-cycle invoice. A true licensing-cycle usage ledger would need a separate product/data-model change.
- **Zero-value rounding:** Each request currently rounds KES cost to two decimals. Many low-cost requests may round to zero individually; assess whether pricing should instead aggregate higher-precision costs and round at invoice allocation. Do not change silently because this changes customer charges and budget behavior.
- **Provider spend completeness:** Incomplete/unavailable suggestion generations release their reservation under the same policy as chat, even though a provider may have incurred upstream cost before failing or omitting usage metadata.
- **Historical records:** Existing `is_invoiced` flags may not prove the full cumulative row was included on a valid invoice. Reconciliation must compare invoice items and must not rewrite paid invoice documents.
- **Payment reconciliation:** Callback amount checking is an independent but important invoice settlement gap. Include it in the same billing-hardening release or track it separately with explicit release acceptance.

## Scope Exclusions

- No changes to subscriber invoices for ISP customers; ELARA metered AI is currently attached to AlphaConnect platform invoices billed to tenant/operators.
- No change to Gemini model prices, FX source, free-credit allowance, tenant budget policy, or licensing-cycle length.
- No production migration, data backfill, invoice mutation, or payment processing as part of this plan document.