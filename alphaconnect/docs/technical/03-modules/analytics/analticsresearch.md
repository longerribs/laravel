AlphaConnect analytics audit: mathematical correctness and industry benchmarks
My overall assessment is that the document contains several sound analytical ideas, but its numerical audit scores and claims of industry compliance are more confident than the evidence supports. Some formulas are valid under specific definitions, some proposed improvements are useful, and several recommendations need correction before you should trust the dashboard for business decisions.
I reviewed the uploaded Markdown specification, including its formulas, SQL example, benchmark claims, identity-resolution logic, and implementation roadmap. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

One important limitation: the Markdown describes how the services supposedly work, but it does not include the actual PHP implementations, database schema, or test results. I can audit the documented methodology, but I cannot independently verify that the production code implements it correctly.
1. Executive verdict
Keep, subject to verification
The basic retention, customer-growth, and churn formulas are recognizable and mathematically valid when their populations and event definitions are correct.



Correct before relying on results
The Hotspot inter-purchase retention proposal, PPPoE subscription-survival logic, growth reconciliation, Hotspot churn formula, and identity-deduplication approach have important methodological risks.



Remove or substantiate
The claimed GSMA 60-day churn standard, 45% Wi-Fi stickiness benchmark, unsupported Tier-1 compliance scores, and the assertion that tenant isolation is proven merely because queries contain a tenant filter.



The central issue is that a formula can be mathematically correct while measuring the wrong business concept. For example, correctly dividing customers who purchased in October by customers who purchased in September does not necessarily measure the retention of a well-defined customer cohort.
2. Customer retention: audit and correction
The document defines two different retention models: PPPoE subscription survival and Hotspot repurchase retention. That separation is correct in principle. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

A. PPPoE retention
Formula conditionally valid
The documented formula is:
\[
\text{Retention}=
\frac{\text{Starting customers retained at period end}}
{\text{Eligible starting customers}}\times100
\]

This is a valid period-end customer retention formula if both counts refer to the same starting population and retention has a clearly defined meaning.
The risk is in the implementation described in the document. It defines retention partly through subscription starts_at and expires_at boundaries. Those fields alone do not establish whether a customer remained continuously subscribed.
For example, a subscriber may have a subscription that expires on October 10, renew on October 12, and have a two-day service interruption. Whether that subscriber counts as retained depends on the business rule, not merely the presence of an expiry date.
Another case is a customer with multiple subscription records. Counting subscriptions rather than unique subscriber identities can inflate retention.
Recommended calculation
For a period from October 1 to October 31:
- \(B\) = unique eligible PPPoE subscribers active at the opening boundary.
- \(R\) = subscribers in \(B\) who satisfy the retention condition at the closing boundary.
\[
\text{PPPoE retention}=\frac{|R|}{|B|}\times100
\]

Define “active” using the actual subscription lifecycle, effective service dates, grace period, and cancellation policy. Decide explicitly whether a temporary interruption disqualifies retention.
What about Kaplan–Meier?
The recommendation to introduce Kaplan–Meier survival analysis is reasonable for a separate, more advanced question: How long do subscribers remain subscribed after acquisition?
The standard estimator is:
\[
\widehat S(t)=
\prod_{t_i\leq t}\left(1-\frac{d_i}{n_i}\right)
\]

Here, \(d_i\) is the number of churn events at time \(t_i\), and \(n_i\) is the population still at risk immediately before those events. Customers whose follow-up ends without an observed churn event are handled through censoring. 


MedCalc
+1



However, the SQL proposed in your document does not correctly implement Kaplan–Meier survival analysis. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

It groups customers by creation month and calculated tenure, then uses a FIRST_VALUE expression over counts. That is not sufficient to establish:
- The number at risk at each event time.
- The number of actual churn events at that time.
- The correct censoring time for active subscribers.
- The fixed original cohort denominator.
- Whether customers have multiple subscription records.
The query also uses COALESCE(s.expires_at, NOW()) as a proxy for tenure. An expiry date is not necessarily a churn date, and NOW() is not a historical observation date.
Correction: retain the existing period retention metric, fix the subscriber-state reconstruction, and introduce Kaplan–Meier only when you have reliable activation dates, effective churn events, and observation/censoring dates.
B. Hotspot retention
Definition needs revision
The document calculates Hotspot retention by intersecting identities that purchased in consecutive calendar windows:
\[
\text{Retention}=
\frac{|I(W_{\text{obs}})\cap I(W_{\text{baseline}})|}
{|I(W_{\text{baseline}})|}\times100
\]

This measures the proportion of purchasers in the baseline window who also purchased in the observation window. It is a legitimate repeat-purchase measure, but it is sensitive to the chosen windows.
The document correctly identifies the problem of customers purchasing at irregular intervals. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

Its proposed improvement is an inter-purchase-time window based on:
\[
\tau=\max(30\text{ days},1.5\times\text{median purchase interval})
\]

This is a possible internal heuristic, not a verified industry-standard formula.
There are three issues:
1. A single tenant-wide median can conceal different buying patterns among hourly, daily, weekly, and monthly package customers.
2. The formula does not establish that a customer has actually churned; it defines who is eligible for the retention calculation.
3. A rolling activity metric and a fixed acquisition-cohort retention metric answer different questions and should not share the same label without explanation.
Recommended Hotspot design
Implement two complementary measures.
1. Fixed-cohort repurchase retention
For customers whose first qualifying purchase occurred in a specified acquisition cohort, calculate the percentage who make another successful purchase within a defined follow-up window.
For example:
\[
R_{30}=
\frac{\text{Cohort customers repurchasing within 30 days}}
{\text{Cohort customers with a complete 30-day observation window}}
\times100
\]

The 30-day window is an example, not a universal recommendation. Choose it after analysing package durations and actual repurchase intervals. Do not classify customers whose observation windows are incomplete as failures.
2. Rolling active-purchaser retention
Measure the proportion of recently active purchasers who return to purchase in a subsequent period. Use a clearly defined lookback window and observation window, and label this metric accordingly.
For package-sensitive analysis, segment cohorts by package type or expected renewal cadence rather than relying exclusively on one tenant-wide median.
Telecommunications churn research confirms that inactivity thresholds depend on the service and the chosen definition; published research has compared different thresholds, including 40-, 42-, and 90-day definitions. That does not establish one universal 60-day GSMA standard. 


MDPI
+1




3. Customer growth waterfall: audit and correction
Core equation valid, subject to reconciliation
Your document uses:
\[
P_{\text{closing}}=
P_{\text{opening}}+N+R-C
\]

Where \(N\) is new customers, \(R\) is reactivated customers, and \(C\) is churned customers. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

This equation is correct only if these are all the population movements and the categories are defined consistently.
For example:
Customer movement	Count
Opening population	100
New customers	'+20
Reactivated customers	'+5
Churned customers	−12
Expected closing population	113
Net additions are 13, so growth is:
\[
\frac{113-100}{100}\times100=13\%
\]

The mathematics is correct. The question is whether your database records all relevant movements.
The hidden problem: algebraic closure is not proof of correctness
The document awards a high score because the growth service validates that the population equation reconciles to zero variance. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

That test is useful, but it is not enough.
If the same incorrect identity mapping is used for the opening population, new customers, and closing population, the equation may balance perfectly while every count is wrong.
Likewise, if a customer is simultaneously counted as reactivated and new, or an account migration is treated as an acquisition, reconciliation can fail—or can still pass if the same error affects multiple terms.
Recommended implementation
1. Calculate the opening population from historical state at the opening boundary.
2. Calculate the closing population from historical state at the closing boundary.
3. Derive new acquisitions, reactivations, churn, and other movements from timestamped lifecycle events.
4. Reconcile the independently calculated closing population against the opening population plus all valid movements.
5. Investigate unexplained differences rather than forcing the variance to zero.
Include account merges, migrations, corrections, and service transfers where relevant. Keep Hotspot and PPPoE population rules separate.
The proposed MRR waterfall
The document recommends extending headcount growth with a monthly recurring revenue bridge:
\[
\begin{aligned}
\text{Closing MRR}={}&\text{Opening MRR}\\
&+\text{New MRR}+\text{Expansion MRR}\\
&-\text{Contraction MRR}-\text{Churned MRR}
\end{aligned}
\]

This is a sensible SaaS-style financial analysis for recurring subscription revenue. The document's NRR formula also follows the conventional existing-customer revenue retention concept. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

However, the claimed 102%–108% NRR benchmark is drawn from SaaS, not established as a broadband ISP benchmark. Published SaaS surveys report different medians according to company size, customer contract value, and pricing model. 


SaaS Capital
+1



For AlphaConnect, distinguish two businesses:
- AlphaConnect as an ISP: subscriber count, package revenue, ARPU, disconnects, and revenue lost from cancellations.
- AlphaConnect as SaaS sold to ISPs: MRR, expansion, contraction, customer churn, and NRR.
Do not apply a SaaS revenue-retention target directly to Hotspot or PPPoE subscriber growth.
4. Churn analytics: the most important calculation to fix
A. PPPoE churn
Valid formula, insufficient event definition
The documented formula is:
\[
\text{Churn rate}=
\frac{\text{Customers cancelled during period}}
{\text{Opening eligible customers}}\times100
\]

This is a conventional customer churn calculation, provided that the numerator counts unique eligible opening-cohort customers who actually churned during the period.
The document proposes splitting churn into voluntary and involuntary churn. That is useful operationally, but the current proposed classifications need correction. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

For example, status = 'terminated' does not prove voluntary churn. An administrator may terminate an account because of non-payment, fraud, a technical issue, or a customer request.
Likewise, an expired subscription is not necessarily involuntary churn if the subscriber renews within the grace period.
Recommended method
Record an explicit lifecycle event with:
- Subscriber ID and tenant ID.
- Effective disconnection or cancellation timestamp.
- Event reason and initiating party, where known.
- Whether the event is temporary or permanent.
- The applicable grace-period policy.
- Reconnection or reactivation events.
Then calculate:
\[
\text{PPPoE churn rate}=
\frac{\text{Unique eligible opening subscribers who churned}}
{\text{Eligible opening subscribers}}\times100
\]

For voluntary and involuntary churn, use verified reason codes. If the reason is unknown, classify it as unknown, rather than guessing.
Also report involuntary disconnection separately from confirmed permanent customer loss. These are different operational outcomes.
B. Hotspot churn
Current formula has a denominator/numerator risk
The documented formula counts prior purchasers whose last purchase occurred before the 60-day inactivity cutoff, then divides them by the eligible cohort. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

This can produce a misleading rate because the numerator may include customers who had already become inactive before the reporting period, while the denominator may represent a different population. The rate can even exceed 100% if the sets are not properly constrained.
The key problem is that the formula appears to measure a stock of already-inactive customers, not necessarily churn events occurring during the reporting period.
Recommended method
Define Hotspot churn as a customer lifecycle event based on a documented inactivity threshold.
For a threshold of \(\tau\) days:
\[
t_{\text{churn}}=t_{\text{last qualifying activity}}+\tau
\]

A customer reaches the operational churn threshold when the cutoff is crossed, subject to the chosen policy and any qualifying return activity.
Then calculate:
\[
\text{Hotspot churn rate}=
\frac{\text{Eligible customers reaching churn during period}}
{\text{Eligible customers at risk at period start}}\times100
\]

The denominator must exclude customers already classified as churned before the period if this is a new-churn rate. Reactivations must be handled under an explicit re-entry policy.
For accuracy, distinguish these three measures:
Measure	What it tells you
Purchase inactivity	Customers who did not buy in the selected period
Threshold-based churn	Customers who reached the defined inactivity cutoff
Reactivation rate	Previously inactive/churned customers who returned
Is the proposed adaptive threshold correct?
The document proposes:
\[
\tau(c)=\max(14\text{ days},2\times\text{package duration})
\]

This gives 14 days for hourly/daily and weekly packages, and 60 days for a 30-day package. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

The idea of adapting the threshold to package duration is reasonable, but the formula is a heuristic. It is not proven optimal merely because it looks intuitive.
A customer buying a 30-day voucher may not renew on day 30 because of cash-flow constraints or temporary absence. A customer buying an hourly pass may use Wi-Fi only on weekends. The appropriate inactivity threshold depends on observed behaviour, package duration, and business objectives.
My recommendation: analyse historical inter-purchase intervals by package category, then select thresholds that balance early detection against falsely classifying returning customers as churned. Back-test candidate thresholds on historical data, including how often customers return after crossing each threshold.
The telecom literature demonstrates that different inactivity windows can produce materially different churn labels and prediction outcomes. It does not support treating one arbitrary threshold as universally correct. 


MDPI
+1




5. Customer activity and acquisition: audit
The document defines customer activity as a disjoint union of new, returning, and reactivated customers, and checks that the categories reconcile with the active population. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

This is a good design if the categories are mutually exclusive and exhaustive.
The missing detail is the definition of active.
For Hotspot, does an active customer mean someone who:
- Purchased during the period?
- Had an active voucher?
- Logged in at least once?
- Used the network for a minimum amount of time?
Those definitions produce different results.
For PPPoE, does active mean:
- The subscriber had service enabled at the period end?
- The subscriber had an unexpired subscription?
- The subscriber paid during the period?
- The subscriber had a successful network session?
These also differ.
Recommended correction
Define two separate concepts:
1. Active customer population: The unique customer identities satisfying the chosen service-specific rule within a clearly stated time window.
2. Customer activity breakdown: Mutually exclusive new, returning, and reactivated categories for that same population.
If the categories are designed to partition active customers, verify:
\[
A=N+E+R
\]

where \(A\) is active customers, \(N\) is new, \(E\) is existing/returning, and \(R\) is reactivated. Define the categories so a customer cannot appear in more than one group.
DAU/MAU stickiness
The proposed formula is:
\[
\text{Stickiness}=
\frac{\text{Average daily active identities}}
{\text{Monthly active identities}}\times100
\]

This is a valid engagement metric when DAU and MAU use the same identity definition and qualifying activity event.
However, the document's claim that campus/estate Wi-Fi should exceed 45% and transit/casual Wi-Fi should range from 15% to 25% is not substantiated by a verifiable, representative benchmark in the supplied document. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

I would not hardcode these targets into AlphaConnect.
For an ISP Hotspot product, define active identity using actual qualifying network usage or authenticated sessions if the goal is engagement. If activity is defined by purchases, label the metric as purchase stickiness, not general network engagement.
For PPPoE, daily usage and monthly usage can be measured using session or network telemetry. But DAU/MAU is an optional product-engagement metric, not a replacement for subscriber retention or churn.
RFM segmentation
The suggested thresholds—three or more purchases, spend above twice ARPU, or inactivity for 21 days—are possible starting rules, not industry standards. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

Build segments from your own purchase distributions and test whether they predict future repurchase, churn, or revenue. For Hotspot, a 21-day inactivity rule may be too aggressive for some package categories and too lenient for others.

6. Identity resolution: a serious source of analytics error
The document describes an identity hierarchy:
1. Customer ID.
2. M-Pesa phone number.
3. Transaction ID for anonymous sessions.
It correctly identifies the risk of treating one person as multiple identities when they purchase anonymously, later pay by phone, and eventually register an account. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

But the proposed SQL update is not safe enough for production identity resolution.
The query groups records by msisdn and customer_id, then joins them back to update historical records. If one phone number maps to multiple customer IDs, the source may contain multiple matches. The query does not define how to resolve that conflict.
It also lacks an explicit tenant condition in the mapping logic. If the source table contains multiple tenants, the same phone number could be linked across unrelated tenants.
There is another issue: a transaction ID identifies a transaction, not a person. Treating each anonymous transaction as a unique customer will overcount customers and distort retention, growth, and churn.
Recommended production design
Use a dedicated identity-mapping table with:
- Tenant ID.
- Canonical customer identity.
- Identity type and normalized value.
- Source record and mapping provenance.
- Confidence or verification status.
- Effective timestamps.
- A conflict-resolution policy.
A confirmed customer account should take precedence over weaker identifiers, but only where the mapping is verified. Phone numbers can be shared or reassigned, and MAC addresses can be randomized, so neither should automatically prove a person's identity.
Preserve raw transaction history. Consolidate identities through an auditable mapping layer rather than blindly rewriting transaction records. Apply tenant isolation to every mapping and lookup.
If two records cannot be reliably linked, keep them separate and disclose that unique-customer analytics may be understated or overstated because of identity uncertainty.
My verdict: identity resolution should be treated as a foundational dependency, not an 8.8/10 feature simply because it has a hierarchy. Its accuracy must be tested against known linked and unlinked records.
7. Industry benchmarks: what is actually supported?
Your Markdown uses TM Forum, GSMA, and SaaS frameworks as the basis for several industry claims. These sources are relevant, but the document does not establish that every proposed threshold or formula is an official industry standard. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

The distinction matters: a published industry metric definition is not the same as a universal target value.
Claim in the document	Audit verdict	Recommended treatment
TM Forum metrics framework	Verified as a formal industry metrics resource	Use it to align terminology and metric definitions.  TM Forum +1
GSMA's universal 60-day Hotspot churn threshold	Not substantiated	Remove the attribution. Treat 60 days as a configurable business rule, not an official universal standard.
SaaS NRR of 102%–108%	Plausible for particular SaaS samples, not all businesses	Keep only as a sourced SaaS comparison, with cohort, year, and segment stated.  SaaS Capital +1
Campus/estate Wi-Fi stickiness above 45%	Not verified from a credible representative benchmark	Remove the fixed target unless a relevant study can be produced.
Transit/casual Wi-Fi stickiness of 15%–25%	Not verified from a credible representative benchmark	Replace with AlphaConnect's own historical baseline and segmented comparisons.
90-day inactivity as a common telecom churn definition	Supported as a definition used in some telecom research, not a universal standard	Use as a comparison point, not a mandatory threshold.  MDPI +1
TM Forum's official metrics resources provide definitions across business performance, customer experience, revenue, and operations. They also distinguish metric standardization from benchmarking against peer organizations. 


TM Forum
+1



For NRR, SaaS Capital's published survey reports different results by annual contract value, and Stripe's explanation distinguishes gross revenue retention from net revenue retention. Neither source establishes a universal target for a Kenyan residential broadband ISP. 


SaaS Capital
+1



Why the benchmark distinction matters
AlphaConnect has two distinct measurement contexts:
- Your Hotspot and PPPoE businesses need operational ISP benchmarks.
- Your billing SaaS business needs SaaS subscription and revenue-retention benchmarks.
Using a SaaS NRR benchmark to judge Hotspot customer retention is a category error. Similarly, comparing prepaid Hotspot inactivity directly with contractual broadband cancellations can produce misleading conclusions.

8. The audit scores themselves are not defensible yet
The document assigns scores such as 9.2/10 for PPPoE retention, 9.5/10 for growth, and an overall 8.93/10, then describes the engine as enterprise-ready. 
ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md

I would withdraw those scores until they are backed by a repeatable evaluation method.
Why?
- The document does not define a scoring rubric with measurable criteria.
- It does not provide the underlying PHP implementations or independent test results.
- A reconciliation invariant proves internal consistency, not necessarily data correctness.
- A tenant filter in a query is evidence of intended isolation, not proof that cross-tenant leakage is impossible.
- The claim that the financial ledger has no gap cannot be established from the existence of a payments table alone.
A more defensible audit would score each metric against five criteria:
1. Definition correctness: Does the metric measure the intended business concept?
2. Data validity: Are the underlying records complete, deduplicated, and correctly scoped?
3. Temporal correctness: Are event dates, period boundaries, and historical states handled correctly?
4. Numerical verification: Do automated tests match independently calculated expected results?
5. Operational reliability: Can the metric be reproduced, audited, and safely queried for each tenant?
Until these tests pass, label the metrics documented but not independently verified rather than assigning precise maturity scores.
9. Prioritized correction plan

Priority 1
Fix Hotspot churn and identity resolution
Correct the churn numerator and denominator, define the event date when the inactivity threshold is reached, and prevent transaction IDs from being mistaken for customer identities. Enforce tenant isolation in identity mapping.




Priority 2
Validate PPPoE lifecycle and historical state
Confirm that opening and closing subscriber populations can be reconstructed from effective activation, expiry, cancellation, suspension, and reconnection events. Correct the proposed Kaplan–Meier SQL before implementing survival curves.




Priority 3
Standardize retention and growth definitions
Define active customer, eligible cohort, returning customer, reactivation, and churn consistently. Reconcile population movements independently and calculate each reporting period from its underlying counts.




Priority 4
Remove unsupported benchmarks and scores
Replace unverified industry claims with sourced, segment-specific comparisons. Introduce an audit rubric and independent numerical tests before claiming enterprise readiness.



10. Copy-ready prompt to correct the existing implementation
Use this prompt with your coding AI. It instructs the AI to audit and repair the existing services rather than rebuild the analytics blindly.
AlphaConnect Analytics — Correctness Audit and Remediation
Act as a senior telecom data engineer, Laravel architect, and quantitative analytics auditor. Audit and correct the existing AlphaConnect analytics implementation based on the current analytics calculation specification.
Do not trust the documented quality scores or assume the current formulas are correct. Inspect the actual source code, migrations, database relationships, and automated tests before changing anything.
1. Inspect the existing implementation
Inspect:
- CustomerRetentionService.php
- CustomerGrowthService.php
- CustomerChurnService.php
- CustomerActivityService.php
- All related analytics queries, controllers, API resources, migrations, identity-resolution logic, and tests.
Document the exact source tables, fields, joins, filters, time boundaries, and customer identity definitions used by each metric.
Do not modify unrelated application features. Preserve tenant isolation and the existing application architecture.
2. Correct PPPoE retention
Verify that the opening cohort consists of unique eligible subscriber identities and that retention measures the same cohort at the reporting boundary.
Do not infer continuous service solely from starts_at or expires_at. Inspect actual lifecycle events, grace periods, cancellation records, and reconnections.
Retain the period retention metric, but correct any query that counts subscription records instead of unique subscribers.
Do not implement the proposed Kaplan–Meier SQL unchanged. If implementing survival analysis, use actual churn event times, correct risk sets, and right-censoring. Provide a tested tenure-cohort analysis separately from period retention.
3. Correct Hotspot retention
Separate fixed acquisition-cohort repurchase retention from rolling active-purchaser retention.
Define qualifying purchases, customer identity, cohort date, follow-up window, and observation completeness explicitly.
Do not present the tenant-wide median inter-purchase heuristic as an industry standard. Evaluate package-specific purchase intervals and document the chosen thresholds.
Exclude incomplete observation windows from fully matured cohort retention, or label them provisional.
4. Correct customer growth
Retain the standard net growth formula, but verify its population definitions.
Calculate opening and closing populations independently from historical state. Reconcile them against new acquisitions, reactivations, churn, migrations, account merges, and other legitimate movements.
Do not force reconciliation by changing a metric to zero variance. Flag unexplained differences.
Test zero opening population and return null for undefined growth percentages.
5. Correct PPPoE and Hotspot churn
For PPPoE, distinguish actual cancellations from overdue invoices, grace-period expirations, suspensions, and temporary disconnections.
Implement voluntary and involuntary churn only when verified reason codes support that classification. Provide an unknown category.
For Hotspot, distinguish purchase inactivity from threshold-based churn. The churn numerator must count customers reaching the defined churn event during the reporting period, not all customers already inactive before the period.
Define the eligible population at risk, the effective churn date, the inactivity threshold, and the reactivation policy. Back-test candidate Hotspot thresholds against historical repurchase intervals.
6. Correct activity and identity resolution
Define active customer separately for Hotspot and PPPoE. Ensure new, returning, and reactivated categories are mutually exclusive if used as an active-population partition.
Do not use transaction IDs as person-level identities. Implement a tenant-scoped, auditable canonical identity mapping with conflict detection and verified mapping rules.
Do not run ambiguous bulk identity updates. Preserve raw transactions and use deterministic mapping logic with appropriate uniqueness constraints.
7. Remove unsupported claims
Do not claim that the 60-day threshold is a universal GSMA standard or that a 45% Wi-Fi stickiness rate is a verified benchmark without authoritative evidence.
Do not treat SaaS NRR benchmarks as broadband ISP customer-retention benchmarks.
Remove unsubstantiated maturity scores and enterprise-ready claims until the implementation passes an explicit audit rubric.
8. Automated tests and acceptance
Create tests for:
- Zero denominators.
- Duplicate payments and multiple vouchers.
- Customer identity conflicts.
- Opening and closing population reconciliation.
- Customers acquired and lost in the same period.
- PPPoE renewal, grace period, cancellation, suspension, and reconnection.
- Hotspot inactivity thresholds and reactivation.
- Historical boundary dates, timezones, and reporting periods.
- Missing or incomplete historical events.
- Cross-tenant access and identity mapping.
Independently calculate expected results for deterministic fixtures and compare them with the application output.
9. Delivery
Implement the corrections and report:
1. What was wrong in the original code.
2. The files and database structures changed.
3. The corrected formulas and event definitions.
4. Tests executed and their actual results.
5. Historical-data limitations.
6. Any remaining issues that prevent reliable reporting.
Do not claim a metric is verified until the code and tests establish its correctness. Do not fabricate test results or production data.




Final verdict
Your analytics design has a useful foundation, particularly the separation of Hotspot and PPPoE, explicit population reconciliation, and the intention to distinguish acquisition from reactivation. But I would not yet accept the document's 8.93/10 score or its claim of enterprise readiness.
The most consequential correction is the Hotspot churn calculation, followed by validating customer identity and PPPoE historical state. These affect several charts simultaneously: if identity or lifecycle events are wrong, retention, growth, churn, and customer activity can all look internally consistent while being factually wrong.
The industry-level goal should not be to achieve a particular score or imitate a Tier-1 operator's dashboard. It should be to make each metric definitionally correct, reproducible from database records, auditable, and useful for decisions.