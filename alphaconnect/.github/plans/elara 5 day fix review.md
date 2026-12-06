# Reviewer Analysis: Already-Expired Tenant Handling

## Scope
Independent review of the proposed handling for already-expired tenants and the 5-day ELARA AI snapshot. This review is based on the actual Laravel codebase and does not propose code edits or assume missing behaviour.

## Findings

### REVIEW-001: Dedicated expiry finalizer versus generateUpcomingInvoice
- **Decision:** Implement
- **Evidence:** `processDailyBillingCycles()` can first call `getOrInitLicense()`, whose `evaluateLicenseState()` immediately changes an overdue active/trial license to `expired`. The subsequent expiry block therefore cannot execute for that tenant. `generateUpcomingInvoice()` creates a future `30`-day cycle invoice and has renewal-oriented FX, line-item, SMS, and unique-cycle behaviour. It is not a final-period-only invoice primitive.
- **Critique:** A dedicated finalizer is preferable to using `generateUpcomingInvoice()` for the no-renewal case. It should have a fixed cutoff, reuse a valid pending renewal invoice only when the invoice cycle is appropriate, otherwise create an AI-only final invoice. Reusing `generateUpcomingInvoice()` can accidentally create a future-cycle license invoice or return an unrelated pending invoice because of its broad cycle check.
- **Required Change:** Add a finalizer separate from `generateUpcomingInvoice()`, called inside a tenant lock before/while changing the license to expired. Its contract must accept an explicit cutoff and return the affected invoice or an idempotency result.
- **Risk:** High risk of duplicate, wrong-cycle, or license-plus-AI invoices if the normal renewal generator is reused for churn settlement.

### REVIEW-002: AI blocking after expiry
- **Decision:** Implement
- **Evidence:** `RequireActiveLicense` is not registered on the AI routes in `routes/api.php`; those routes only use cookie, session, and Sanctum authentication. `AiMeteredBillingService::reserve()` and `finalize()` check budget/free-tier settings but do not evaluate license state. `AIController` resolves the tenant only and does not block expired licenses.
- **Critique:** Usage must stop after the expiry cutoff. Blocking only the UI or billing API is insufficient. The server-side reservation/finalization path must verify that the tenant's license is active/trial and that the usage timestamp is at/before the cutoff.
- **Required Change:** Apply license middleware to all AI routes and add a final-license guard in `reserve()`/`finalize()` with tenant locking. In-flight reservations started before expiry need an explicit pre-expiry/post-expiry policy and must not silently create post-cutoff usage.
- **Risk:** High risk of uncollectable post-expiry usage and repeated finalization races if AI remains available after expiry.

### REVIEW-003: processDailyBillingCycles and expiry transition
- **Decision:** Modify
- **Evidence:** `processDailyBillingCycles()` currently gets the license, generates a 5-day invoice where elapsed, then marks an unexpired license expired. However `getOrInitLicense()` calls `evaluateLicenseState()`, which independently marks overdue trial/active licenses expired before the command's transition branch. `evaluateLicenseState()` does not itself run AI finalization.
- **Critique:** The expiry and invoice order must be atomically explicit. The command should lock tenants one at a time, establish whether this is the first observed expiry transition, set a stable expiry cutoff (not one changing `now()` per row), finalize AI, then mark expired. Already-expired tenants rerun must enter a reconciliation-safe rerun path rather than the normal transition path.
- **Required Change:** Refactor billing cycle processing so `evaluateLicenseState()` and `processDailyBillingCycles()` share the same transition rules. Add a per-transition lock and idempotency marker, and verify the license is cancelled before invoice creation.
- **Risk:** High risk of missed finalization, duplicate finalization, or one cron run both marking expired and skipping the finalizer.

### REVIEW-004: Callback guard and delta recheck
- **Decision:** Modify
- **Evidence:** `handleMpesaCallback()` already locks the payment record and rejects success unless invoice status is pending, payment requested amount equals invoice amount, and callback amount equals requested amount. `initiateMpesaPayment()` has no invoice-status or pending-payment guard. `processLicensePayment()` can directly complete an invoice without locking or status validation. The callback does not call an AI delta allocator.
- **Critique:** The existing three-way amount check is necessary but not sufficient. Settlement must occur before pending STK creation, and invoice/tenant usage rows must be locked at settlement. Callback must re-lock invoice/payment and reject/reconcile any invoice or requested amount mismatch. Usage must never mutate an invoice while a pending payment exists.
- **Required Change:** Implement settlement plus pending-STK guard under the tenant/invoice lock. Add callback re-lock of the invoice and, defensively, verify a persisted settlement cutoff/version/amount before acceptance. Recompute or verify the AI delta atomically on callback; do not append usage if the payment row already fixed the invoice amount.
- **Risk:** High risk of stale STK amounts, duplicate pending prompts, callback acceptance against a mutated invoice, or silent underpayment/overpayment.

### REVIEW-005: AI-only invoice schema suitability
- **Decision:** Needs Verification
- **Evidence:** `platform_invoices` requires `billing_cycle_start`, `billing_cycle_end`, base USD, FX, and supports only `pending`, `complete`, `cancelled`. It has `ai_metered_amount_kes` but no AI cutoff or reconciliation fields. Migration `2026_12_03_...` enforces a unique tenant plus cycle pair. Invoice items support `elara_ai`, metadata, and usage pointer. There is no model field or migration for invoice kind, reconciliation cutoff, or AI finalization state.
- **Critique:** An AI-only supplementary invoice is representable as an existing pending invoice plus an added license item, but the current schema can misclassify it as a 30-day license invoice and `base_amount_usd`/PDF totals may be misleading. A dedicated AI-only/expiry kind is operationally cleaner, but the unique cycle constraint requires a new non-license cycle key or nullability policy before implementation.
- **Required Change:** Decide and document a canonical schema extension. Minimum additions are invoice kind/purpose, AI cutoff/reconciliation fields, and a cycle key that permits expiry supplementation without abusing future license cycles. Verify migration compatibility on MySQL and SQLite before coding.
- **Risk:** Medium to high risk of duplicate-cycle migration failures, incorrect PDF totals, or downstream renewal logic treating a supplementary invoice as a commercial cycle.

### REVIEW-006: Existing paid and cancelled invoice mutation risk
- **Decision:** Implement
- **Evidence:** `attachAiLineItem()` has no invoice status guard. `processLicensePayment()` marks every direct payment completed and renews the license without locking or rejecting complete/cancelled/pending-STK states. `handleMpesaCallback()` protects successful callback settlement with `status === 'pending'`, but direct payment and STK initiation do not provide equivalent protection.
- **Critique:** AI settlement must be possible only on a pending, unpaid invoice; complete and cancelled invoices must be immutable. Cancelled invoice AI items must not count as already billed. Existing item sums currently include all tenant items unless filters are added, so cancelled and paid items require explicit inclusion/exclusion policies.
- **Required Change:** Put status checks and row locks in every settlement entry point. Exclude AI items on cancelled invoices from `already_billed`. Lock and reject paid, cancelled, or pending-STK invoice mutation. Return conflicts rather than silently creating new payment rows.
- **Risk:** Critical risk of altering paid accounting records, duplicate revenue, and incorrect renewal state.

### REVIEW-007: Idempotency and rerun design
- **Decision:** Modify
- **Evidence:** `attachAiLineItem()` immediately returns if any AI item exists and excludes same-invoice items from the prior sum. This intentionally prevents reruns from adding true-ups, but also prevents adding a later delta to the same invoice. Usage has cumulative fields and `is_invoiced`/singular `platform_invoice_id` compatibility pointers, but invoice items are the effective ledger.
- **Critique:** The allocator must be based on the invoice item's full sum for that usage row, regardless of whether the item is on the current invoice, while cancelled items are excluded. Idempotency must be transactional and based on cumulative cost/token snapshots plus a stable cutoff. Incrementing `is_invoiced` and pointers only after item and total mutations commit is mandatory.
- **Required Change:** Refactor to a shared `delta` method that includes current and prior un-cancelled tenant invoice items, locks usage rows, and appends only positive deltas. Store enough metadata for each cumulative snapshot and make reruns produce zero delta. Add a finalization version/cutoff guard so simultaneous reruns cannot append duplicates.
- **Risk:** High risk of duplicate AI line items, lost usage, or permanent `is_invoiced` state caused by a crash or rerun.

### REVIEW-008: Backfill operational safety
- **Decision:** Implement
- **Evidence:** `ai:reconcile-invoice-allocations` is a safe dry-run/report command. It detects duplicate cycles, ignores ambiguous items, links only unambiguous tenant/month matches, and requires `--apply`. Ambiguous legacy items are also deliberately skipped by `attachAiLineItem()`.
- **Critique:** An expiry backfill should follow the existing operator-controlled pattern: report, no automatic mutation, bounded chunking, duplicate/ambiguous counts, and explicit apply mode. Any tenant with ambiguous items should remain unresolved rather than receive an estimate that could double-charge or omit revenue.
- **Required Change:** Add a separate dry-run finalization/backfill command or make the finalizer expose a dry-run mode. Require explicit backup/window planning and a post-run allocation report. Apply must stop or skip tenants with duplicate cycles, cancelled-item ambiguity, or unverifiable month mappings.
- **Risk:** Medium to high risk of operator-induced overbilling or corrupt allocation pointers if legacy data is reconciled unsafely.

### REVIEW-009: Cron race and usage cutoff
- **Decision:** Modify
- **Evidence:** AI usage is finalized inside the meter transaction, monthly usage rows are locked, and reservations expire after 10 minutes. No license check occurs in reservation/finalization. The proposed finalizer cutoff is `now()`, but `AiTenantMonthlyUsage` stores cumulative monthly totals rather than timestamped usage-at-cutoff snapshots.
- **Critique:** `now()` as an implicit cutoff is unstable across a long command and is not a payable usage cutoff. The row's cumulative counters cannot distinguish usage finalized exactly before versus after expiry unless all relevant transactions are serialized by tenant. Pending reservations can also complete after the cutoff.
- **Required Change:** Capture one stable cutoff per tenant/license transition. Lock tenant and usage rows before finalization and block new reservations. For existing pending reservations, either include their reserved cost up to the cutoff and finalize safely or cancel/release them and document that partial in-flight provider usage is excluded. Define a grace policy for callbacks that arrive after the cutoff.
- **Risk:** Critical risk of race-induced underbilling or overbilling at the exact expiry boundary; underbilling may be permanent if the usage row later rolls to a new month.

### REVIEW-010: Invoice PDF and rendered document behavior
- **Decision:** Implement
- **Evidence:** `PlatformInvoiceController::downloadPdf()` renders `resources/views/invoices/platform_pdf.blade.php` as HTML inline and loads current invoice items. It has a print/save-as-PDF control rather than a stored PDF binary. The template iterates current items and prints the current invoice total.
- **Critique:** There is no stale generated-PDF cache: settlement followed by a fresh download will use the current items and total. However, the template's base USD equivalent and AI line allocation display can become misleading if AI totals are added to `base_amount_usd` while the license line remains separate.
- **Required Change:** Ensure settlement adds AI items and updates only the appropriate KES fields. Regeneration is automatic for this endpoint, but tests must verify the final item, AI delta, and grand total after settlement. Define whether the AI item has a USD base or should display KES-only metadata.
- **Risk:** Medium risk of customer-facing totals disagreeing between the portal and document, or of the PDF being interpreted as a PDF despite being HTML.

### REVIEW-011: Existing test coverage and required additions
- **Decision:** Modify
- **Evidence:** Tests cover incremental AI allocation, legacy item reconciliation, direct renewal, M-Pesa underpayment/exact payment, duplicate cycles, and expired-license middleware. No tests were found for `processDailyBillingCycles()`, expiry finalization, AI route license blocking, quote drift, pending-STK guards, stale direct payment mutation, or post-expiry final invoice behavior.
- **Critique:** The existing allocator tests demonstrate why same-invoice and cross-invoice logic must change. Callback tests prove amount mismatch protection but do not cover settlement or AI delta races. Frontend coverage appears absent for the quote drawer and reconfirmation flow.
- **Required Change:** Add feature tests for the full scenario matrix: transition once; rerun; existing renewal invoice; no renewal invoice; cancelled tenant; cancelled invoice AI exclusions; pending STK; stale/fresh quote; callback mismatch; paid/cancelled/direct mutation; AI routes after expiry; ambiguity/backfill; cutoff/pending reservation race; PDF after settlement; and frontend amount_changed reconfirmation.
- **Risk:** High risk of shipping a partial implementation with theoretically correct allocator code but untested state-machine and race failures.

## Overall Verdict

**Implementation percentage vote: 58 / 100**

The proposed design is directionally correct and the codebase already has a cumulative AI allocator, callback amount protections, invoice uniqueness migration, a legacy reconciliation command, and a dynamic invoice document. The 58% vote reflects that these foundations exist, but no safe expiry finalizer, quote/settlement state machine, AI license guard, or complete mutation protections are implemented yet.

## Devil's Advocate

A dedicated expiry invoice could create a churn debt that is never collectable and may needlessly expose the business to bad-debt accounting. Conversely, reuse of `generateUpcomingInvoice()` could bill a future 30-day license cycle with pre-expiry AI usage and renew an already-expired tenant without payment policy clarity. The safest implementation is not to choose only one strategy: add a dedicated finalizer and AI allocator, use an appropriate pending renewal invoice when present, create a clearly classified supplementary AI invoice only when necessary, block post-expiry AI, and never alter paid or pending-STK invoices. All external payment policies and cycle semantics must be explicit before the finalizer is enabled.
