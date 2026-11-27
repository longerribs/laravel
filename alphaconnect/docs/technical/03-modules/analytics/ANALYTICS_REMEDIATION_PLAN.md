# AlphaConnect Analytics Remediation Plan: Mathematical Rigor & Integrity Audit

> **Document Version:** 1.0.0  
> **Status:** Plan Mode (Pending Review & Approval)  
> **Target Services:** `CustomerRetentionService`, `CustomerGrowthService`, `CustomerChurnService`, `CustomerActivityService`  
> **Target Documentation:** `ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md`  
> **Author:** Antigravity Planning Agent  

---

## 1. Executive Summary

This remediation plan addresses the foundational methodological, mathematical, and data-integrity defects identified in the AlphaConnect `/analytics` engine and its benchmark documentation (`analticsresearch.md`). The plan replaces flawed customer identity resolution (which previously personified single-use transaction IDs), eliminates forced algebraic reconciliation loops in the growth waterfall (which masked database discrepancies by defining one term as the remainder), removes reliance on mutable record timestamps (`updated_at`) for lifecycle event dating, establishes evidence-based operational definitions for Hotspot repeat-purchasing and inactivity churn, cleanses unsupported benchmark claims (such as alleged universal GSMA 60-day standards and SaaS NRR targets for residential ISPs), and establishes an exhaustive test suite to mathematically verify correctness under strict multi-tenant isolation.

---

## 2. Forensic Audit: Code Deficiencies & Root Cause Analysis

### A. Customer Identity Resolution (`resolveHotspotIdentities` / `resolveIdentityKey`)
* **Current Implementation:**
  In all 4 analytics services, transaction records fall back to `trans_id`:
  ```php
  if (!empty($row->customer_id)) {
      $keys[] = 'cid:' . $row->customer_id;
  } elseif (!empty($row->msisdn)) {
      $keys[] = 'msisdn:' . $row->msisdn;
  } elseif (!empty($row->trans_id)) {
      $keys[] = 'tid:' . $row->trans_id;
  }
  ```
  In `CustomerGrowthService::getUniqueHotspotPurchasers`, SQL merges un-namespaced columns:
  ```sql
  SELECT DISTINCT COALESCE(NULLIF(customer_id, ''), NULLIF(msisdn, ''), trans_id) as identity_key
  ```
* **Impact & Root Cause:**
  A `trans_id` identifies a payment request, not an identifiable customer entity. Anonymous captive portal transactions that lack both `customer_id` and `msisdn` are assigned a single-use identity key. Because this key cannot recur in future periods, every anonymous session is recorded as a brand-new acquisition in `CustomerGrowthService` and `CustomerActivityService`, immediately produces 0% retention in `CustomerRetentionService`, and triggers a phantom churn event in `CustomerChurnService` 60 days later.
* **Correction:**
  1. Eliminate `tid:` pseudopersons from customer cohort tracking. Transactions with no identifiable customer reference (`customer_id` is null and `msisdn` is null/empty) must be excluded from customer identity tracking.
  2. Normalize all phone numbers (`msisdn`) to Kenyan E.164 standard (`2547XXXXXXXX`).
  3. Authoritative Customer ID mapping: If a transaction contains a normalized `msisdn` that matches a registered customer record within the same tenant, resolve it to `cid:{customer_id}`. Otherwise resolve to `msisdn:{normalized_phone}`.
  4. Create a single, shared, tenant-isolated `AnalyticsIdentityHelper` so all 4 services resolve identical identities.

---

### B. Customer Growth Waterfall: False Invariants & Forced Reconciliation
* **Current Implementation:**
  In `CustomerGrowthService::calculatePppoeGrowth`:
  ```php
  $netAdditions = $closingPopulation - $openingPopulation;
  $reactivations = max(0, $netAdditions - $newAcquisitions + $churnedCount);
  ```
  In `CustomerGrowthService::calculateHotspotGrowth`:
  ```php
  $churnedCount = max(0, $openingPopulation + $newCount + $reactivationsCount - $closingPopulation);
  ```
  Then both verify:
  ```php
  $expectedClosing = $openingPopulation + $newAcquisitions + $reactivations - $churnedCount;
  $variance = $closingPopulation - $expectedClosing; // Always 0!
  ```
* **Impact & Root Cause:**
  The reconciliation test is an algebraic tautology. By defining `$reactivations` (in PPPoE) or `$churnedCount` (in Hotspot) as the arithmetic difference needed to balance the equation, `unaccounted_variance` is guaranteed to be zero even if every single underlying number is wrong or if customers dropped out of the database unaccounted for.
* **Correction:**
  1. Calculate each movement independently from real database events:
     - $P_{\text{opening}}$: Active subscribers/purchasers at $w_{\text{start}}$.
     - $P_{\text{closing}}$: Active subscribers/purchasers at $w_{\text{end}}$.
     - $N_{\text{new}}$: Customers whose first-ever activity in history occurred within $[w_{\text{start}}, w_{\text{end}}]$.
     - $R_{\text{reactivated}}$: Customers who were inactive/churned prior to $w_{\text{start}}$ and resumed active service / purchased in $[w_{\text{start}}, w_{\text{end}}]$.
     - $C_{\text{churned}}$: Customers active at $w_{\text{start}}$ who lost service / became inactive during $[w_{\text{start}}, w_{\text{end}}]$.
  2. Calculate $P_{\text{expected}} = P_{\text{opening}} + N_{\text{new}} + R_{\text{reactivated}} - C_{\text{churned}}$.
  3. Calculate true variance: $\Delta = P_{\text{closing}} - P_{\text{expected}}$.
  4. Expose the actual variance in the UI payload (`is_reconciled = ($variance === 0)`). If there is a data anomaly, surface it honestly.
  5. When $P_{\text{opening}} = 0$, explicitly return `growth_rate = null` and status `new_customer_base`.

---

### C. PPPoE Retention & Churn: Lifecycle State & Timestamp Integrity
* **Current Implementation:**
  1. In `CustomerChurnService::calculatePppoeChurn`:
     ```php
     $sq->where('status', 'terminated')
        ->whereBetween('updated_at', [$wStart, $wEnd]);
     ```
  2. In `CustomerRetentionService::calculatePppoeRetention`:
     ```php
     $query->whereHas('subscriptions', function ($sq) use ($wStart) { ... })
           ->orWhere(function ($oq) use ($wStart) {
               $oq->where('status', '!=', 'terminated');
           });
     ```
* **Impact & Root Cause:**
  1. `updated_at` is a mutable timestamp that changes whenever any column is edited (e.g. updating phone number, address, or customer note). Using `updated_at BETWEEN [wStart, wEnd]` causes historic cancellations to be retroactively counted as churn in the current month whenever the record is updated.
  2. The fallback `orWhere('status', '!=', 'terminated')` counts newly created customer records that never had a broadband subscription as active starting PPPoE subscribers.
* **Correction:**
  1. Determine PPPoE status using subscription lifecycle boundaries:
     - Active at $T$: Customer has a subscription with `starts_at <= T`, `expires_at >= T` (or null), and status not in `['cancelled']`, and customer `status != 'terminated'`.
     - Churned in $[w_{\text{start}}, w_{\text{end}}]$: Member of the opening active cohort at $w_{\text{start}}$ whose active subscription ended in $[w_{\text{start}}, w_{\text{end}}]$ (`expires_at BETWEEN [wStart, wEnd]`) AND who has no active covering subscription at $w_{\text{end}}$ (unrenewed expiry or cancelled status), OR whose customer account status became `terminated`.
  2. Distinguish active subscription coverage from pending/suspended grace periods. Report churn rate as unrenewed drop-offs at period end.
  3. Ensure count is always by unique customer (`COUNT(DISTINCT customer_id)`), never duplicate subscription lines.

---

### D. Hotspot Inactivity Churn & Repeat-Purchase Retention Definitions
* **Current Implementation:**
  Hotspot churn calculates whether last purchase was between $w_{\text{start}} - 60\text{d}$ and $w_{\text{end}} - 60\text{d}$, divided by all purchasers in $[w_{\text{start}} - 60\text{d}, w_{\text{start}}]$.
  Documentation labels rolling repurchase as "Customer Retention" and claims a "GSMA 60-day universal standard".
* **Impact & Root Cause:**
  In prepaid micro-transactions, customers do not sign contracts. Dividing customers crossing an inactivity threshold by the total active base can produce distorted rates. Conflating rolling repeat purchase with cohort survival misleads decision makers.
* **Correction:**
  1. Label Hotspot retention accurately as **Rolling Active-Purchaser Repeat Rate**:
     $$\text{Rolling Repeat Rate} = \frac{| I(W_{\text{obs}}) \cap I(W_{\text{baseline}}) |}{| I(W_{\text{baseline}}) |} \times 100$$
     (where $W_{\text{baseline}}$ is the immediately preceding calendar window and unidentifiable transactions are excluded).
  2. Define Hotspot Churn strictly as **Operational Inactivity Threshold Churn**:
     - Starting Eligible Cohort at Risk: Unique identifiable purchasers whose inactivity counter could mature in the window without prior churn.
     - Event Churn: Identifiable purchasers whose last qualifying purchase occurred in $[w_{\text{start}} - \tau, w_{\text{end}} - \tau]$ and made no purchase through $w_{\text{end}}$.
     - Clearly document that $\tau$ (default 60 days) is an ISP-configured inactivity threshold, not a universal statutory standard.

---

### E. Cleansing Documentation & Removing Unsupported Claims
* **Current Implementation in `ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md`:**
  - Claims GSMA 60-day Hotspot churn standard.
  - Claims 45% campus Wi-Fi stickiness benchmark.
  - Applies 102%–108% B2B SaaS NRR to consumer broadband.
  - Assigns subjective scores (8.93 / 10, "Enterprise Ready") without a formal evaluation rubric.
  - Proposes flawed Kaplan-Meier SQL with window functions over raw counts.
* **Correction:**
  - Completely revise `ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md`:
    - Remove unsubstantiated citations (GSMA 60d, 45% stickiness).
    - Contextualize inactivity thresholds (referencing telecom literature: 30d, 42d, 60d, 90d operational rules).
    - Scope NRR strictly to ISP billing platforms/SaaS subscriptions, separating it from consumer broadband subscriber growth.
    - Replace arbitrary numerical scores with a transparent 5-pillar audit matrix:
      1. Business Definition Correctness
      2. Data Validity & Deduplication
      3. Temporal Boundary Integrity
      4. Numerical & Automated Verification
      5. Multi-Tenant Isolation & Security

---

## 3. Ordered Implementation Steps

### Step 1: Identity Normalization Helper (`AnalyticsIdentityHelper`)
* Create `app/Services/Analytics/AnalyticsIdentityHelper.php`.
* Implement methods:
  - `normalizePhone(string $phone): ?string`: Converts `07...`, `+254...`, `7...` into canonical `254...`.
  - `resolveIdentityKey(int $tenantId, ?int $customerId, ?string $phone): ?string`: Returns `cid:{customerId}` or `msisdn:{normalizedPhone}`. Ignores records with no customer ID and no phone.
  - `getHotspotIdentities(int $tenantId, Carbon $from, Carbon $to): array<string>`: Queries completed transactions and payments for the tenant in the date range and returns a deduplicated array of canonical identities.

### Step 2: Remediate `CustomerRetentionService.php`
* In `calculatePppoeRetention`:
  - Enforce subscriber uniqueness (`Customer::where(...)` with valid subscription coverage).
  - Eliminate the broad fallback `status != 'terminated'` that admitted non-subscribers.
  - Verify that retained subscribers maintain valid subscription coverage at $w_{\text{end}}$.
* In `calculateHotspotRetention`:
  - Utilize `AnalyticsIdentityHelper::getHotspotIdentities`.
  - Accurately define the metric as "Rolling Active-Purchaser Repeat Rate".

### Step 3: Remediate `CustomerGrowthService.php`
* In `calculatePppoeGrowth`:
  - Independently calculate $P_{\text{opening}}$, $P_{\text{closing}}$, $N_{\text{new}}$, $R_{\text{reactivated}}$, and $C_{\text{churned}}$ from subscriber states.
  - Calculate $\text{expectedClosing} = P_{\text{opening}} + N + R - C$.
  - Calculate real $\text{variance} = P_{\text{closing}} - \text{expectedClosing}$.
  - Do NOT force `$reactivations` algebraically.
* In `calculateHotspotGrowth`:
  - Utilize `AnalyticsIdentityHelper` for identity sets.
  - Independently calculate opening, closing, new, reactivated, and churned sets.
  - Calculate true variance. Do NOT force `$churnedCount` algebraically.

### Step 4: Remediate `CustomerChurnService.php`
* In `calculatePppoeChurn`:
  - Replace mutable `updated_at` filtering with deterministic subscription expiry and termination state logic.
  - Count unique customer identities, not raw subscriptions.
* In `calculateHotspotChurn`:
  - Filter transactions through `AnalyticsIdentityHelper`.
  - Apply threshold logic to identifiable customers only.
  - Update definition string to clarify operational threshold nature.

### Step 5: Remediate `CustomerActivityService.php`
* In `calculateHotspotActivity`:
  - Filter transactions through `AnalyticsIdentityHelper`.
  - Maintain disjoint partition ($A = N + \text{Returning} + R$).
* In `calculatePppoeActivity`:
  - Rely on verified subscriber accounts and subscription date boundaries.

### Step 6: Revise Documentation (`ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md`)
* Rewrite sections containing unsupported claims (GSMA 60-day, 45% Wi-Fi stickiness, SaaS NRR).
* Update metric formulations and scoring system with the 5-pillar audit rubric.
* Clearly differentiate PPPoE contractual lifecycle from Hotspot event-driven prepaid activity.

### Step 7: Comprehensive Automated Feature Tests
* Update and extend `tests/Feature/AnalyticsRetentionAndGrowthTest.php` and `tests/Feature/AnalyticsChurnAndActivityTest.php`.
* Add dedicated tests for:
  1. Exclusion of anonymous transaction IDs from customer identity tracking.
  2. Phone number normalization deduplication (`0711...` vs `254711...`).
  3. True growth reconciliation with intentional discrepancy (verifying variance is surfaced, not suppressed).
  4. PPPoE churn immunity against irrelevant `updated_at` touch events.
  5. Zero opening population yielding `null` growth and retention rates.
  6. Strict multi-tenant isolation across all services.

---

## 4. Edge Cases & Boundary Handling

1. **Zero Denominator / New Tenant:**
   - When opening active population or baseline cohort is 0, retention, growth, and churn rates must return `null` (with explicit status strings like `unavailable_no_cohort` or `new_customer_base`), preventing division by zero.
2. **Anonymous Non-Attributable Transactions:**
   - Walk-in captive portal payments with no registered account and no recorded phone number are excluded from person-level identity cohorts to avoid single-use identity distortion.
3. **Mid-Interval Subscription Renewal:**
   - A subscriber whose package expires on day 15 and renews on day 17 within the same month has continuous retention at month end; they must not be counted as churned.
4. **Phone Number Reassignment / Shared Devices:**
   - Scoped strictly by `tenant_id`; phone numbers normalize deterministically without cross-tenant leakage.
5. **Customer Created & Churned in the Same Period:**
   - If a customer joins on day 5 and terminates on day 20, they are counted in new acquisitions ($N$) and closing population accounts for their termination. Independent reconciliation accurately reflects their lifecycle.
6. **Timezone & Boundary Consistency:**
   - All time intervals respect the tenant's configured timezone (`Africa/Nairobi` by default) via `DateWindowHelper`.

---

## 5. Open Questions & Alignment

1. **Hotspot Churn Denominator Definition:**
   - *Option A (Current Standardized):* Starting active cohort (all unique buyers in preceding $\tau$ days) as the denominator, with churned count being those who crossed $\tau$ days inactivity in the window.
   - *Option B (Eligible-At-Risk Cohort):* Only buyers whose last purchase was in $[w_{\text{start}} - \tau, w_{\text{end}} - \tau]$ (those capable of crossing the threshold in the window) as the denominator.
   - *Recommendation:* Keep Option A as the standard telco active-base churn rate ($C / P_{\text{start}}$), but document its exact definition clearly in the API payload and UI tooltip.
2. **Anonymous Hotspot Revenue Tracking:**
   - Anonymous transactions are excluded from customer headcount cohorts, but their financial volume remains 100% captured in revenue, dashboard collections, and payment ledgers. Is this distinction aligned with your business reporting? (Recommended: Yes).
