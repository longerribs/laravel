# ELARA AI & Tenant Platform Financial Integrity Audit

**Date:** 2026-12-03  
**Scope:** ELARA metering, tenant platform invoices, payment settlement, and startup financial KPIs.  
**Status:** Audit documented; no financial/product policy changes implemented in this document.

## Executive Summary

ELARA now has a meaningful billing foundation: tenant reservations, provider-usage finalization, incremental AI invoice allocations, pending-invoice immutability, tenant-cycle serialization, callback amount reconciliation, and invoice/PDF allocation metadata. These controls reduce the risk of underbilling and duplicate platform-cycle invoices.

The remaining risk is not the absence of metering; it is the absence of a complete financial control and profitability model. AlphaConnect does not yet prove that every invoice equals its line items, every paid invoice equals a collected payment, or that platform revenue covers ELARA/provider, infrastructure, payment, support, and acquisition costs.

The first implementation priority should be financial integrity controls, followed by platform profitability reporting.

## Confirmed Findings

### P0 — Financial correctness

| # | Finding | Evidence | Impact | Required action |
|---|---|---|---|---|
| 1 | Platform invoice USD base amount is overloaded with ELARA usage USD. | `PlatformLicensingService::attachAiLineItem()` adds allocated AI USD to `PlatformInvoice.base_amount_usd`, even though AI items are KES-currency and the column is the license/base USD field. | The invoice's USD base total is no longer a pure license amount, and displays/PDFs can misrepresent the licensing charge. | Separate license/base USD, AI USD, additional-service KES, and invoice-total KES fields. Stop modifying `base_amount_usd` for AI usage. |
| 2 | Direct/cash/card/bank payment paths do not revalidate invoice state or amount. | `processLicensePayment()` creates a completed payment for `invoice->total_amount_kes` without checking that the invoice is pending or that no prior completed payment exists. | Duplicate or late direct payment calls can create duplicate revenue/payment records and renew a license repeatedly. | Lock invoice and tenant, require pending state, enforce idempotency/transaction reference, and prevent duplicate completed payments. |
| 3 | No partial-payment, overpayment, credit-note, refund, or reversal state is implemented for platform invoices. | `PlatformInvoice` has only pending/complete/cancelled; `PlatformLicensePayment` lacks partial/refunded invoice accounting semantics. | Collected cash, outstanding receivable, overpayment, and reversal KPIs cannot be reconciled accurately. | Define platform invoice accounting states and add immutable ledger entries for paid/partial/refund/reversal/credit. |
| 4 | Invoice-total invariants are not enforced at the database or service boundary. | Generation updates `total_amount_kes` separately from item creation; no database constraint proves `SUM(items.amount_kes) = invoice.total_amount_kes`. | A failed or later code path can desynchronize the payable total from displayed line items. | Recalculate invoice totals from authoritative items inside the invoice transaction and reject/save-fail mismatches. |
| 5 | Tenant M-Pesa callback reconciliation is implemented, but missed callbacks/duplicate retry have no operator reconciliation workflow. | Callback amount checks exist, but there is no platform-invoice AR aging or missed-payment queue with manual resolution. | Pending STK records can remain unresolved and operators cannot reconcile provider outcomes to invoice cash. | Add platform STK reconciliation, retry/backoff, operator queue, and provider-to-ledger audit reports. |
| 6 | ELARA setting changes lack confirmed audit writes. | `ai_billing_setting_audits` exists, but `AIController::updateTenantSettings()` does not write it; there is no confirmed actor/before/after audit path. | Margin-affecting settings, budgets, credits, and metering state lack reliable change history. | Add transactional before/after/actor audit writes and platform-operator approval for multiplier changes. |
| 7 | AI allocation correctness depends on KES cumulative totals that may mix FX rates and rounding periods. | Monthly usage sums each finalized request's cost KES; invoice allocation sums prior invoice-item KES; AI FX and rounding policy are not stored per cumulative request. | Small rounding/Fx discrepancies can create over- or under-allocation or make provider cost/revenue reconciliation difficult. | Store request-level provider cost, FX snapshot, margin multiplier, billable cost USD/KES, rounding basis, reservation, and allocated amount in an auditable ledger. |
| 8 | No database-level invoice/payment settlement reconciliation report exists. | Invoice and payment models are linked, but no MRR/ARR, collections, AR, refunds, aging, or reconciliation view aggregates them. | Startup profitability and cash position cannot be measured from the billing data alone. | Build a financial reconciliation service/report with invoice, payment, refund, provider-cost, and write-off states. |

### P1 — ELARA profitability and KPI coverage

| # | Gap | Recommended implementation |
|---|---|---|
| 9 | No provider-cost ledger by model/request. | Persist prompt/output/total tokens, model, provider cost USD, FX, multiplier, billable KES, reservation ID, free/metered tier, user, tenant, month, and invoice allocation for every completed request. |
| 10 | Monthly usage ledger has no model or per-user breakdown. | Add model/user dimensions or replace with a request ledger feeding both monthly and reporting aggregates. Do not calculate margin from monthly totals without request attribution. |
| 11 | No AI gross-profit KPI. | Report AI billed revenue, AI provider cost, gross profit, gross margin %, cost per query, cost per token, free-credit cost, and metered revenue by tenant/month. |
| 12 | No platform tenant-unit economics. | Report per-tenant MRR/ARR, AI revenue/cost, license revenue/cost, collections, gross margin, gross profit, trailing LTV, CAC, payback period, churn/contraction/expansion, and net revenue retention. |
| 13 | No 80% threshold/durable alert and acknowledgement. | Persist threshold crossings once per tenant/month/metric and notify active owners/admins when free-credit or budget thresholds are reached. |
| 14 | Per-user metering and spend caps are absent. | Add `(tenant_id, user_id, month_key)` usage and optional per-user KES cap; enforce tenant and user budget atomically. |
| 15 | No platform invoicing AR aging or dunning policy. | Track invoice age, overdue state, grace period, reminders, suspension policy, payment promise, and manual accounts-receivable queue. |
| 16 | No tenant-level AI margin controls. | Make multiplier/operator policy explicit, cap supported values, price in at least one service tier, and report contribution margin after provider cost and payment fees. |
| 17 | Free-tier cost is not matched to historical policy. | Record free credits used and provider cost for free requests, because free usage is a real cost even though it produces no ELARA revenue. |
| 18 | No provider-availability/profitability health metric. | Track model fallback usage, API failures, unknown-usage responses, cost anomalies, FX fallback usage, and margin impact. |

## Platform Profitability KPI Specification

The startup should calculate these metrics from persisted ledgers, not frontend-only estimates:

- `platform_mrr` — active paid platform license value normalized to 30-day cycles.
- `platform_arr` — platform MRR × 12, with explicit treatment of annual/upfront/prepaid periods.
- `gross_revenue` — successful platform invoice payments by settlement date.
- `net_revenue` — gross collections less refunds, reversals, credit notes, and duplicate corrections.
- `accounts_receivable` — sum of unpaid invoice balances, grouped by current/30/60/90+ days.
- `AI_billed_revenue` — sum of allocated ELARA invoice-line KES.
- `AI_provider_cost` — provider cost USD/KES attributed to completed billable usage, using the applicable FX snapshot.
- `AI_free_tier_cost` — provider cost for free-credit requests, not counted as billable revenue.
- `AI_gross_profit` — AI billed revenue less AI provider cost and directly attributable payment/provider fees.
- `AI_gross_margin_pct` — AI gross profit divided by AI billed revenue.
- `platform_gross_profit` — license revenue plus AI revenue less attributable platform delivery/provider costs.
- `cost_per_query` / `cost_per_1k_tokens` — provider cost divided by verified usage.
- `active_tenants` / `paying_tenants` — active and successful-payment populations, with tenant-trial exclusions explicit.
- `ARPU`, `LTV`, `CAC`, `CAC payback`, `logo churn`, `MRR churn`, `NRR`, and `expansion/contraction` — require acquisition/cohort/cost ledgers and a product-defined subscription population.

At minimum, add a tenant-month profitability view and a super-admin portfolio view before broad paid rollout.

## Recommended Implementation Order

1. **Correct platform invoice accounting:** split license USD, AI USD, service KES, invoice total, and line-item totals; enforce totals and pending state.
2. **Make direct and M-Pesa payment settlement idempotent:** lock invoice/tenant, reject duplicate completion, reconcile partial/excess refunds, and add missed-payment workflows.
3. **Add a request-level ELARA cost ledger:** persist model, token, provider-cost, FX, multiplier, tier, reservation, and allocation fields.
4. **Implement free/billed cost and margin reporting:** calculate free-cost leakage, billed AI revenue, gross profit, and gross margin per tenant/month.
5. **Implement platform AR and dunning:** aging, overdue actions, suspension policy, payment reconciliation, credit/refund workflows.
6. **Implement tenant/unit economics:** MRR/ARR, NRR, LTV/CAC, churn, ARPU, and cash collections.
7. **Implement setting and threshold audit controls:** actor/before/after, platform-only multiplier, threshold crossing and acknowledgement.
8. **Only then expand ELARA features:** per-user caps, server history, retrieval, feedback, and provider fallbacks should run on this financial foundation.

## Acceptance Gates Before Paid Scale

- Invoice total equals sum of authoritative line items.
- Pending invoice cannot be mutated or paid twice.
- Direct and callback settlement produce exactly one completed payment for one invoice.
- Every completed provider-backed ELARA request is traceable to provider cost, billable/free tier, tenant, user, month, FX, and reservation.
- Every allocated AI invoice item reconciles to cumulative usage and never rewrites completed invoices.
- Daily/tenant reports reconcile billed revenue, collected cash, provider cost, refunds, credits, and outstanding AR.
- Super-admin can identify positive and negative-margin tenants and the cost driver: provider, free usage, FX, payment method, or service mix.
- Tenant admins can see billed usage and cost, but cannot change platform pricing/margin controls.

## Scope Exclusions

- No change to Gemini model pricing or fallback IDs in this audit.
- No change to subscriber Hotspot/PPPoE subscriber invoicing.
- No automatic refund, invoice merger, reversal, or data rewrite.
- No production migration or reconciliation execution is implied by this audit.
