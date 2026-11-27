The strongest way to implement this in AlphaConnect is to give your coding AI a production specification, not just a UI prompt. The specification must define the chart design, database sources, customer identity rules, time-window logic, mathematical formulas, and tests that prove the numbers are correct.

One critical distinction: retention, growth, and churn must be calculated from customer cohorts and historical events—not inferred from current account statuses alone. Hotspot is prepaid and activity-based, while PPPoE is subscription-based. The same dashboard design can serve both, but the business rules must remain separate.

Below are copy-ready prompts you can give your coding AI, either together or one at a time.

# 1. Master prompt — Retention and growth analytics

# ALPHACONNECT — Production-Grade Retention, Growth & Churn Analytics

## Role

Act as a senior Laravel architect, ISP billing-domain specialist, data analyst, and Vue 3 dashboard engineer. Implement production-grade retention, customer growth, customer acquisition, reactivation, and churn analytics for AlphaConnect, a multi-tenant ISP billing platform supporting Hotspot and PPPoE.

Do not build a static mockup, fabricate data, hardcode metrics, or assume database columns and relationships without inspecting the existing project.

## 1. Inspect the existing application first

Before writing code:

1. Inspect the Laravel version, application structure, routes, models, migrations, services, authorization policies, Vue components, and charting library.
2. Identify the authoritative tenant-specific tables for:
   - ISP tenants and tenant isolation.
   - Customer identity and contact information.
   - Hotspot package purchases and successful payment transactions.
   - Hotspot sessions, voucher redemption, and customer-to-voucher mappings.
   - PPPoE subscriber accounts, activation dates, subscription periods, renewals, disconnections, and reconnections.
   - Refunds, payment reversals, and duplicate transaction protection.
3. Inspect existing database schemas and actual lifecycle events before deciding which fields can support analytics.
4. Identify whether customer identity is consistent across packages, vouchers, devices, and payment transactions.
5. Document missing historical information and any assumptions that cannot be verified from existing records.

Do not modify FreeRADIUS tables or the radius_db unless explicitly required by the existing architecture. Use the application's existing authorized data-access layer and preserve tenant isolation.

## 2. Dashboard design

Build an interactive, responsive analytics dashboard consistent with the existing AlphaConnect UI.

Provide two independent service modes:

- Hotspot.
- PPPoE.

Provide four reporting modes:

- Daily.
- Weekly.
- Monthly.
- Year.

Include a date-range selector where appropriate. Use the tenant's configured timezone and document week-start conventions.

Changing the service must change the query scope, metric definitions, and chart datasets. Never blend Hotspot and PPPoE customer counts or lifecycle events.

Create three aligned line-chart panels:

A. Revenue trend, where applicable to the analytics page.\
B. Customer activity and acquisition.\
C. Customer health: retention, net growth, and churn.

The primary focus of this implementation is customer retention and growth analytics.

Each chart must have:

- A meaningful title and metric description.
- A time axis with correctly ordered date labels.
- A clearly defined value axis and unit.
- A legend to toggle individual series.
- Exact values and timestamps on hover or tap.
- Persistent point labels where legibility permits.
- Accessible colors, keyboard-friendly controls, responsive behavior, and loading, empty, and error states.
- Tooltips that distinguish counts from percentages and identify the reporting period.
- A visible indication of whether data is complete or historical data is insufficient.

Use the chart library already installed in the application unless there is a compelling, documented reason to replace it.

## 3. Data correctness and historical reconstruction

Treat the database as the source of truth. Never generate random or illustrative values in production.

Define a stable customer identity for each service and tenant. A single customer must not be counted repeatedly because they purchased multiple packages, used multiple devices, renewed several times, or received multiple vouchers.

Use timestamped lifecycle events or valid historical snapshots to reconstruct the customer population at the beginning and end of each period.

If historical events are unavailable, explicitly mark the metric as unavailable or provide a documented lower-confidence estimate. Do not fabricate past activation, cancellation, or purchase dates.

All analytics queries must be tenant-scoped, authorization-checked, timezone-aware, and protected against duplicate transaction records.

## 4. Separate service-specific rules

### Hotspot

Define a qualifying active Hotspot customer as a unique, identifiable customer who completed at least one successful, non-refunded qualifying purchase in the applicable activity window.

If the current system cannot reliably associate anonymous vouchers or devices with a unique customer, report unique purchasing accounts, vouchers, or sessions under their actual identity type. Do not label these as unique people.

Track separately:

- First-time purchasers.
- Returning purchasers.
- Reactivated purchasers.
- Active purchasing customers.
- Customers who became inactive.
- Customers meeting the defined churn threshold.

Configure an explicit inactivity threshold, such as 60 days, as a tenant-level policy where appropriate. A customer who has not purchased during one month is not automatically permanently churned.

Use purchase history and event timestamps to calculate cohort retention and reactivation.

### PPPoE

Use a stable subscriber/account identity and historical subscription lifecycle events.

Track separately:

- First-time activations.
- Existing subscribers.
- Reactivated subscribers.
- Active subscribers.
- Suspended accounts.
- Overdue subscriptions within the grace period.
- Confirmed cancellations or disconnections.
- Reconnected subscribers.

Do not treat every expired invoice, missed payment, temporary suspension, or network outage as churn.

Define the business event that establishes churn, its effective date, and the policy for reconnection or reactivation. Avoid double-counting a subscriber who disconnects, reconnects, and disconnects again within the same reporting window.

## 5. Metric contracts

Implement each metric using documented definitions and tested calculation services.

Customer retention:\
retained starting-cohort customers / eligible starting-cohort customers × 100.

Customer growth:\
(ending eligible customer population − starting eligible customer population) / starting eligible customer population × 100.

New customers:\
unique identities whose first qualifying activation or purchase occurs within the reporting period.

Existing/returning customers:\
previously acquired identities that qualify as active in the reporting period, excluding first-time acquisitions and separately classified reactivations where applicable.

Reactivated customers:\
previously inactive or churned identities that satisfy the service-specific reactivation rule during the reporting period.

Churn:\
eligible starting-cohort identities that meet the service-specific churn definition during the reporting period / eligible starting-cohort identities × 100.

Use consistent cohort eligibility, effective dates, and account identity rules across all related metrics.

Do not average daily retention, growth, or churn percentages to obtain weekly or monthly rates. Recalculate each rate from the relevant period's underlying counts.

If the denominator is zero, return null with an explicit unavailable status, not zero percent or infinity.

## 6. Customer population reconciliation

The backend must provide a documented reconciliation between opening and closing customer populations.

Account for:

- New acquisitions.
- Reactivations.
- Churn or deactivation.
- Migrations and account merges.
- Other valid lifecycle changes.

Define whether reactivated customers are included in gross acquisition, net additions, or separate categories. Use the same convention consistently.

Do not claim that new customers plus existing customers equals the active customer count unless the categories are explicitly designed to be mutually exclusive and exhaustive.

## 7. Architecture

Implement the analytics using the existing project architecture. Prefer:

- Dedicated analytics query services or actions.
- Explicit service-specific metric policies.
- Reusable date-window and timezone utilities.
- Database aggregation for large datasets.
- Indexed, tenant-scoped queries.
- Typed response contracts and validated request parameters.
- A clear separation between database aggregation, metric calculation, and chart presentation.

Do not calculate analytics by loading every transaction or subscriber into the browser. Avoid N+1 queries and unbounded table scans.

Use cached aggregates only if invalidation and historical correctness are guaranteed. Preserve raw lifecycle events or auditable snapshots so historical reports remain reproducible.

## 8. API response

Return a consistent response containing:

- Service type.
- Reporting period and timezone.
- Period labels and boundaries.
- Opening and closing eligible customer counts.
- New, existing/returning, reactivated, retained, and churned counts where applicable.
- Retention, growth, and churn rates.
- Data completeness or availability flags.
- Definitions or metadata needed for correct chart labels.

Return null for metrics that cannot be calculated reliably. Do not silently substitute zero.

## 9. Testing and acceptance criteria

Create automated tests for:

- First-time Hotspot purchases.
- Repeat purchases and duplicate payments.
- Multiple vouchers belonging to one identifiable customer.
- Anonymous vouchers that cannot be deduplicated.
- Hotspot inactivity below and above the threshold.
- PPPoE overdue subscriptions within a grace period.
- Confirmed cancellation, suspension, reconnection, and reactivation.
- Customers active at both period boundaries.
- New customers who join and churn within the same period.
- Zero denominators and empty datasets.
- Month boundaries, leap years, timezone boundaries, and year reporting.
- Tenant isolation and unauthorized access.
- Correct weekly/monthly/yearly aggregation from raw events.
- Population reconciliation and exclusion of duplicate lifecycle events.

Use known test fixtures and independently verify the expected numerical results. Include tests that prove aggregate percentages are calculated from underlying counts rather than averages of smaller-period percentages.

## 10. Delivery requirements

Implement the feature within the existing application. Do not stop after producing a plan or static chart.

Provide:

1. A summary of the existing tables and fields used.
2. The metric definitions and service-specific policies.
3. Migrations or indexes required, if any.
4. Backend query and calculation services.
5. API endpoints and authorization rules.
6. Vue chart components and filters.
7. Automated tests and their results.
8. Any historical-data limitations or required backfills.
9. A concise explanation of how to verify the analytics against actual database records.

Do not claim that a feature is database-connected or production-ready until its queries, authorization, metric calculations, and tests have been verified.

# 2. Prompt — Retention analytics chart

Use this prompt to implement the customer retention chart independently.

# Build the AlphaConnect Customer Retention Line Chart

Implement a production-ready, interactive customer retention chart in the existing Laravel + Inertia + Vue 3 application.

## Design

Create a clean line chart with:

- Title: Customer Retention Rate.
- Service filter: Hotspot / PPPoE.
- Period filter: Daily / Weekly / Monthly / Year.
- A date-range selector.
- X-axis: reporting periods in chronological order.
- Y-axis: retention percentage, bounded between 0% and 100%.
- Data labels on line points where readable.
- Hover/tap tooltips showing the exact period, retained customer count, eligible starting cohort, and retention percentage.
- Legend, loading skeleton, empty state, error state, and accessible controls.

Maintain the selected service and reporting period when refreshing the chart. Clearly label the service-specific retention definition.

## Mathematical definition

For a reporting period, identify the eligible customer cohort at the beginning of the period.

retained_customers = eligible_starting_customers who satisfy the defined retention condition.

retention_rate = retained_customers / eligible_starting_customers × 100.

Do not count customers acquired during the period as retained members of the starting cohort.

A customer is retained according to the service-specific rule:

- Hotspot: a qualifying customer from the starting cohort makes at least one successful qualifying purchase during the defined return window.
- PPPoE: a subscriber from the starting cohort remains a qualifying subscriber under the defined lifecycle and status policy at the period end.

For Hotspot, distinguish reporting-period retention from longer-term cohort retention. For PPPoE, distinguish subscriber retention from invoice-payment compliance.

## Database requirements

Inspect the existing schema and use verified sources for:

- Tenant and service identity.
- Stable customer/subscriber identifiers.
- Successful Hotspot purchase history.
- PPPoE activation, cancellation, disconnection, and reconnection history.
- Event timestamps and effective dates.
- Historical snapshots or events sufficient to reconstruct period boundaries.

Do not infer historical status from the current status field. Do not count multiple purchases by the same customer as multiple retained customers.

## Period calculations

Daily, weekly, monthly, and annual retention must be calculated from the appropriate opening cohort and the specified retention window.

Do not average daily or monthly percentages to calculate a longer-period retention rate. Recompute using the correct cohort and numerator for the requested period.

For rolling cohort retention, explicitly define the cohort date, elapsed time, qualifying return event, and observation window. Exclude cohorts that have not had sufficient time to mature or label their results as provisional.

## Correctness and testing

Test:

- Zero eligible starting customers.
- No returning customers.
- All customers retained.
- Partial retention.
- New acquisitions excluded from the starting cohort.
- Multiple Hotspot purchases by the same identity.
- PPPoE suspension, overdue payment, cancellation, and reconnection.
- Incomplete historical records.
- Tenant isolation, timezone boundaries, and all reporting periods.

Return null with a clear unavailable status when the denominator is zero or the historical evidence is insufficient. Never silently report 0% retention for missing data.

Deliver the working chart, backend aggregation, API response contract, and automated tests. Do not use hardcoded or fabricated production data.

## Retention design principles

- A retention percentage must always have a clearly defined cohort and observation window.
- Use a consistent definition of eligibility at the start of the period.
- Do not mix Hotspot purchase retention with PPPoE account survival.
- Distinguish a fully observed cohort from one that has not had enough time to mature.
- Display the numerator and denominator in the tooltip so the percentage can be audited.

# 3. Prompt — Customer growth analytics chart

# Build the AlphaConnect Customer Growth Line Chart

Implement a database-driven customer growth chart for Hotspot and PPPoE, using the existing Laravel, Inertia, and Vue 3 architecture.

## Design requirements

- Title: Customer Growth.
- Filters: Hotspot / PPPoE and Daily / Weekly / Monthly / Year.
- X-axis: actual reporting dates or period labels.
- Y-axis: net customer growth percentage.
- Plot the growth percentage at every reporting interval.
- Show the opening population, closing population, net additions, new activations, reactivations, and churned accounts in the tooltip.
- Include a zero baseline so negative growth is immediately visible.
- Support interactive legends, point inspection, date selection, loading states, empty states, and responsive rendering.

## Formula

net_additions = ending_eligible_customers − starting_eligible_customers.

growth_rate = (ending_eligible_customers − starting_eligible_customers) / starting_eligible_customers × 100.

When the opening population is zero, growth percentage must be null or marked as a new customer base. Do not display an infinite growth rate.

## Database calculation rules

Use actual historical events or reconstructable snapshots to obtain the eligible customer population at each boundary.

For Hotspot:

- Use the configured definition of an identifiable active purchasing customer.
- Deduplicate repeated purchases, packages, devices, and vouchers belonging to the same known customer.
- Do not treat anonymous vouchers as distinct people unless the metric is explicitly labelled as voucher count.
- Count reactivations and qualifying inactivity transitions using documented rules.

For PPPoE:

- Use unique subscriber accounts that satisfy the defined active-subscriber policy at each boundary.
- Distinguish activation, suspension, overdue status, cancellation, disconnection, and reconnection.
- Do not count renewals as new customer acquisitions.
- Avoid counting a migrated or merged account as a new subscriber unless it represents a genuine new customer under the identity policy.

## Period aggregation

Daily growth compares the defined opening and closing populations for the day. Weekly, monthly, and yearly growth compare the populations at the respective period boundaries.

Never sum daily growth percentages or average daily percentages to derive monthly or yearly growth.

Do not sum period-end active customer counts across days to obtain unique customers. If a period needs the number of distinct customers active at any time, calculate the distinct identity set for that period.

## Validation

Test growth for:

- Positive growth.
- Zero growth.
- Negative growth.
- Zero opening population.
- New activations and reactivations.
- Churn and account migrations.
- Customers acquired and lost within the same period.
- Month-end, year-end, leap-year, and timezone boundaries.
- Missing historical data and unauthorized cross-tenant access.

Reconcile the opening and closing populations against the recorded lifecycle events. If the difference cannot be explained, flag the result rather than inventing an adjustment.

Deliver the backend metric service, chart component, API response, and automated tests. All production values must originate from verified tenant-scoped database records.

# 4. Prompt — Churn analytics chart

# Build the AlphaConnect Customer Churn Line Chart

Implement a production-ready churn analytics chart that uses separate, explicit rules for Hotspot and PPPoE.

## Chart design

- Title: Customer Churn Rate.
- Filters: Hotspot / PPPoE and Daily / Weekly / Monthly / Year.
- X-axis: reporting periods.
- Y-axis: churn percentage from 0% to 100%.
- Display the percentage on each plotted point where legible.
- Tooltips must show the number of churned customers, eligible starting cohort, effective churn dates, and the exact rate.
- Add a clear chart subtitle explaining the selected service's churn definition.
- Provide interactive legends, date filtering, accessible controls, and loading, empty, and error states.

## Common formula

churn_rate = eligible_starting_cohort_customers_churned_during_period / eligible_starting_cohort_customers × 100.

Define the denominator consistently and document how repeated churn events, reconnections, and reactivations are handled.

## Hotspot-specific churn

Hotspot is prepaid. Lack of a purchase in one reporting period is not automatically permanent churn.

Implement:

1. Purchase inactivity as a separate operational metric.
2. A configurable inactivity threshold, such as 60 days, for classifying a customer as churned.
3. A documented effective churn date and rule for when the threshold is reached.
4. Reactivation tracking when a previously churned identity returns.
5. Deduplication of qualifying purchase events by stable customer identity.

Do not report monthly purchase inactivity as confirmed churn. Do not count an anonymous voucher as a unique person without a defensible identity mapping.

## PPPoE-specific churn

Use verified subscriber lifecycle events and the tenant's documented cancellation policy.

Distinguish:

- Active subscriber.
- Overdue subscriber within the grace period.
- Temporarily suspended subscriber.
- Confirmed cancelled or disconnected subscriber.
- Reactivated or reconnected subscriber.

A missed invoice or expired package is not necessarily churn. Use the effective cancellation/disconnection event, not merely the time a background job updates the account status.

Define whether the churn metric measures cancellation events or unique starting-cohort customers lost. Use the unique-customer measure for the standard customer churn rate, and expose event counts separately if useful.

## Correct aggregation

For every selected period, calculate the numerator and denominator from the relevant cohort and lifecycle events. Do not average daily churn percentages to calculate monthly or annual churn.

For threshold-based Hotspot churn, account for customers whose inactivity threshold is reached in a later period. Avoid assigning churn to an earlier period without an explicitly defined cohort methodology.

## Testing

Test:

- No churn.
- Partial and total cohort churn.
- Zero denominator.
- Hotspot inactivity before and after the threshold.
- Hotspot reactivation.
- PPPoE overdue accounts, suspensions, cancellations, and reconnections.
- Repeated disconnection events.
- Duplicate records and missing event timestamps.
- Reporting-period boundaries and timezone handling.
- Tenant isolation.

If historical events do not establish the effective churn date reliably, mark the metric unavailable or provisional. Do not fabricate churn dates.

Deliver working backend calculations, the interactive Vue chart, documented business rules, and automated tests.

# 5. Prompt — Customer activity and acquisition chart

# Build the AlphaConnect Customer Activity & Acquisition Chart

Create an interactive line chart showing active customers, new customers, existing/returning customers, and reactivated customers over time.

## Design

- Title: Customer Activity & Acquisition.
- Service filter: Hotspot / PPPoE.
- Period filter: Daily / Weekly / Monthly / Year.
- X-axis: reporting periods.
- Y-axis: unique customer/account counts.
- Series:
  1. Active customers.
  2. New customers.
  3. Existing/returning customers.
  4. Reactivated customers.
- Display values directly on plotted points when legible.
- Tooltips show the reporting window, series name, exact count, identity definition, and data completeness.
- Provide a toggleable legend, accessible controls, loading/empty/error states, and responsive design.

## Category definitions

New customers are unique identities whose first qualifying activation or purchase occurs in the selected period.

Existing/returning customers are previously acquired identities that qualify as active in the period and are not classified as new or reactivated under the documented policy.

Reactivated customers are previously inactive or churned identities that return and satisfy the applicable service-specific activity rule.

Active customers are the unique identities that meet the service's activity definition during the specified window.

The categories must be mutually exclusive if presented as a breakdown of active customers. If a customer reactivates during the period, classify that customer according to the defined reactivation rule rather than counting them in multiple acquisition categories.

## Hotspot rules

Use successful qualifying purchases and reliable customer identity mappings. Multiple packages or transactions must not create multiple customers.

If a customer cannot be identified across vouchers or devices, do not claim person-level uniqueness. Label the measure accurately, such as unique purchasing accounts, voucher redemptions, or sessions.

## PPPoE rules

Use subscriber activation and lifecycle history. A renewal is not a new customer. Temporary suspension or an overdue invoice must not automatically remove an account from the customer base unless the defined active-subscriber policy requires it.

## Aggregation

Define whether active customers means:

- Unique customers active at the end of the period, or
- Unique customers active at any time during the period.

Use the first definition for population and growth reconciliation. The second can be provided as a separate engagement metric.

Daily, weekly, monthly, and annual customer counts must be calculated from the corresponding time window, not by summing daily unique-customer counts.

## Testing

Test duplicate transactions, repeat purchases, multiple vouchers, first-time activation, reactivation, PPPoE renewals, suspensions, identity merges, and incomplete historical data.

Verify category exclusivity and population reconciliation. Use actual tenant-scoped database records, not hardcoded chart arrays.

# 6. Prompt — Revenue trend chart

This chart completes the dashboard so customer acquisition and retention can be compared with financial performance.

# Build the AlphaConnect Revenue Trend Chart

Implement a production-grade revenue trend chart for the selected Hotspot or PPPoE service.

## Design

- Title: Revenue Trend.
- Service filter: Hotspot / PPPoE.
- Period filter: Daily / Weekly / Monthly / Year.
- X-axis: actual reporting dates.
- Y-axis: revenue in Kenyan shillings (KES).
- Display KES values on points where legible.
- Tooltips show the exact reporting window, gross successful collections, refunds/reversals, net collections, and subscription revenue where available.
- Provide a toggleable legend, date filters, loading, empty, and error states.

## Database requirements

Inspect the existing payment, transaction, subscription, refund, and service-identification tables. Verify which records represent completed payments and how payments are linked to tenants, services, customers, and invoices.

Include only transactions meeting the documented successful-payment criteria. Exclude failed, pending, duplicate, and reversed transactions from successful collections.

Handle refunds and reversals consistently and avoid subtracting the same reversal twice.

Separate:

- Gross successful collections.
- Refunds and reversals.
- Net collections.
- Recurring subscription collections.
- One-time installation or service fees.

Do not present cash collected as accounting revenue recognized unless the application has the appropriate service-period and accounting rules.

## Period aggregation

Sum qualifying transaction amounts over the selected reporting window. Use the transaction's authoritative effective timestamp and the tenant's configured timezone.

Daily, weekly, monthly, and annual totals must be derived from underlying transaction records. Never sum cumulative revenue snapshots or mix payment initiation dates with successful settlement dates without a documented policy.

If transactions use different currencies, use the recorded transaction currency and verified conversion information. Do not assume all historical transactions can be converted using today's exchange rate.

## Growth comparison

If displaying revenue growth, calculate:

(current_period_revenue − comparable_previous_period_revenue) / comparable_previous_period_revenue × 100.

Compare equivalent periods and label the comparison explicitly. If the previous period's revenue is zero, display unavailable or new revenue rather than dividing by zero.

## Testing

Test successful payments, pending transactions, failed payments, duplicate callbacks, partial and full refunds, reversals, different service types, timezone boundaries, and empty periods.

Reconcile chart totals with independently calculated totals from the underlying transaction records. Deliver the backend aggregation, interactive Vue chart, API response, and automated tests.

# 7. Shared design principles for all charts

Apply these rules consistently across every analytics chart.

Consistent dashboard structure

Use the same service filter, time filter, spacing, typography, tooltips, legends, and chart behavior across all analytics panels. Keep Hotspot and PPPoE datasets separate.

Correct axes and units

Use KES for revenue, customer counts for activity, and percentages for retention, growth, and churn. Use aligned panels instead of plotting incompatible units against one raw axis.

Readable point labels and tooltips

Show values on the line where possible. If dense points overlap, prioritize the latest points or use a controlled label strategy while retaining exact values on hover/tap. Tooltips must include the date, metric, value, and relevant denominator.

Reliable time filters

Daily, weekly, monthly, and yearly filters must change both the backend reporting window and the aggregation method. Use consistent timezone and week-start rules, and clearly distinguish period totals from period-end snapshots.

Trustworthy metrics

No fabricated production data, no hardcoded percentages, no silent treatment of missing values as zero, no cross-tenant data leakage, and no unverified assumptions about customer identity.

# 8. Final production rules and acceptance checklist

Use this checklist after implementing the prompts.

## Implementation verification

0/10 checked

Database source verified

Every metric maps to inspected tables, fields, relationships, and authoritative timestamps.

Hotspot and PPPoE separated

Service filters change the actual queries and service-specific business rules.

Stable customer identity

Repeat purchases, renewals, vouchers, devices, and account merges do not silently inflate customer counts.

Historical reconstruction

Opening and closing populations can be reconstructed from lifecycle events or valid snapshots.

Correct formulas

Retention, growth, and churn are recalculated from their correct cohorts and counts.

Correct date aggregation

Revenue is summed, customers are deduplicated, and percentages are recalculated for each requested period.

Point-level inspection

Graphs provide exact values, reporting dates, units, denominators, and definitions.

Tenant isolation

Queries and API endpoints enforce authenticated tenant scope and authorization.

Automated numerical tests

Known fixtures verify the expected calculations, including zero denominators and boundary dates.

Reconciliation and auditability

Population movements and revenue totals can be reconciled against source records.

## My implementation recommendation

Run the master prompt first, allowing your coding AI to inspect the existing database and establish the correct metric contracts. Then implement the retention, growth, churn, customer activity, and revenue charts one by one against those contracts.

Do not let separate chart prompts invent separate definitions of “active customer,” “new customer,” or “churn.” Those definitions must be shared by the backend analytics layer.

One final architectural consideration: because Hotspot customers can purchase anonymously, while PPPoE subscribers generally have persistent accounts, customer identity quality is a prerequisite for trustworthy retention analytics. If the database cannot reliably link repeat Hotspot purchases to the same customer, the correct solution is to report a narrower metric honestly—not to manufacture a retention percentage.