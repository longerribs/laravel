Here are the questions to ask ELARA, grouped by category, based on [elara-tool-calling-r1-r4-plan.md](file:///c:/xammp/htdocs/laravel/alphaconnect/docs/technical/08-decisions/elara-tool-calling-r1-r4-plan.md) and the R0 tools.

---

### Implemented & Ready to Test Now

#### 1. Insights & Targets (R0 + R1 Canary)
- **Revenue (`revenue_report`):** "What was our total revenue and MRR this month?" / "Show me the payment methods breakdown for this month."
- **Top Performers (`top_performers`):** "Who are our top 5 paying customers this month?" / "Which 5 packages generated the most revenue this month?"
- **Targets (`insights_targets`):** "What are our revenue and subscriber targets for this month, and what are the trailing 3-month averages?"
- **Save Targets Canary (`save_insights_targets` — R1):** "Set our December 2026 targets to 150,000 KES revenue and 250 subscribers." *(Should return a proposal with `action_id`, before/after preview, and wait for `POST /api/ai/actions/{id}/confirm`.)*
- **Customer Analytics (`customer_analytics`):** "What is our hotspot customer churn rate this month?" / "Show PPPoE customer growth for this year."

#### 2. Network & Routers (R0)
- **Telemetry (`network_telemetry`):** "How many users are online right now?" / "Who are the top 5 data talkers this month?" / "Show usage by plan for this month." *(Should honestly report `unsupported`.)*
- **Router Performance (`router_performance`):** "Show per-router revenue, subscribers, and data usage for this month."
- **Router Health (`router_health`):** "What is the health status of our routers?" *(Should state it is stored telemetry, not a live probe.)*

#### 3. PPPoE & Hotspot (R0 + Step 0)
- **PPPoE Services (`list_pppoe_services`, `find_pppoe_service`):** "List our active PPPoE subscribers." / "Look up the PPPoE account for username `john_doe`."
- **PPPoE Sessions & Usage (`list_pppoe_sessions`, `pppoe_usage`):** "Which PPPoE sessions are active right now?" / "How much data has `john_doe` used in the last 30 days?"
- **Hotspot Sessions (`list_hotspot_sessions`):** "Show active hotspot sessions." *(Returns `disabled` when `AI_TOOLS_LIVE_ROUTER_CALLS=false`.)*
- **Expiring Audience (`find_expiring_customers` — Step 0):** "Which customers are expiring in the next 3 days, and how many are affected?" *(Should return counts + masked phones like `***678`, never raw phone numbers.)*

#### 4. SMS & AI Billing (R0)
- **SMS Balance (`sms_balance`):** "What is our current SMS wallet balance?"
- **SMS Quote (`sms_quote`):** "How many SMS units would it cost to send 'Your internet expires tomorrow' to 50 customers?"
- **AI Billing (`ai_billing_status`):** "What is our AI billing tier, remaining free credits, and monthly budget status?"

---

### Planned Next (Steps 2–4 — Tenant 1: AlphaConnect ISP)

These prompts remain proposal-only until confirmation. Do not execute them yet. Tenant-1 fixture anchors:
- PPPoE customer: `john_doe` (`John Doe`, account `ALP-1001`, phone masked as `***5001`)
- Hotspot expiring users: `kevin_hs`, `sarah_hs`, `brian_hs`
- Routers: `Nairobi Core CCR2004` and `Westlands Edge RB4011`
- Use the active tenant-1 hotspot site and the seeded `Hotspot 24HR Unlimited` package for voucher prompts
- Ticket replies must use the real ticket ID returned or created by the tool; tenant-1 seeding does not guarantee ticket #12

#### 5. Notes, Tickets & Leads (Step 2 — R2)
- "For tenant 1, add an internal note to PPPoE subscriber `john_doe` (`ALP-1001`): 'Called about slow speeds; scheduled a line check.' Propose it first."
- "For tenant 1, create a medium-priority support ticket for `john_doe` with the subject 'Frequent PPPoE disconnects' and describe 'Customer reports frequent disconnects on the PPPoE connection.' Propose it first."
- "Reply to the latest support ticket belonging to `john_doe` with: 'We have reset your port. Please reboot the router and confirm the connection.' Resolve the ticket ID tenant-first, then propose the reply."
- "Create a new sales lead named 'Acme Cafe', with phone number '+254711223344', for a 20 Mbps internet plan. Add the note 'Interested in a 20 Mbps PPPoE plan.' Propose it first."

#### 6. SMS, Vouchers & Subscriptions (Step 3 — R3)
- "For tenant 1, send 'Your internet account is due tomorrow' to customer `john_doe` (`ALP-1001`). Resolve the tenant-scoped customer ID, then propose the SMS."
- "For tenant 1, notify hotspot customers expiring within the next 3 days with: 'Your AlphaConnect hotspot access is about to expire.' Use the tenant's expiring-customer audience and propose the campaign."
- "For tenant 1, generate 10 vouchers for the active tenant hotspot site using the seeded `Hotspot 24HR Unlimited` package. Resolve the tenant-scoped site and package IDs, then propose the batch."
- "For tenant 1, extend `john_doe`'s active subscription validity by 7 days. Resolve the tenant-scoped subscription ID, then propose the extension."

#### 7. Destructive & Provisioning (Step 4 — R4)
- "As the tenant 1 owner, propose suspending PPPoE account `john_doe` only. Do not execute until typed owner confirmation is complete."
- "As the tenant 1 owner, propose disconnecting the active PPPoE session for `john_doe`. Do not execute until typed owner confirmation is complete."
- "As the tenant 1 owner, propose a RouterOS provisioning script for `Nairobi Core CCR2004`. Resolve its tenant-scoped router ID, then use typed owner confirmation before generating anything."

##### R4 outcome status (2026-12-14)
- **Verified by terminal:** R4 tools are hidden when `ai.tools.r4_enabled=false`; owner-only typed confirmation is enforced; wrong typed confirmation returns 422; exact typed confirmation returns 200; a non-owner cannot confirm an R4 action.
- **Fresh run:** `ElaraR2R4WriteToolsTest` + `ToolPrimitivesTest` passed: 8 tests, 53 assertions.
- **Tenant-1 prompt status:** The three prompts above are not yet covered by a tenant-1 prompt test. The existing R4 test uses a generic router and validates the general `generate_router_script` flow, but it does not prove tenant-1 `john_doe` suspension, tenant-1 session termination, or tenant-1 `Nairobi Core CCR2004` script generation.
- **Safety boundary:** These prompts remain proposal-only. No destructive R4 action has been executed by the test run.



## Dual-Model Tool-Calling Comparison (`gemini-3.5-flash-lite` vs `nvidia/nemotron-3.5-lightning-30b-a3b`)

- **Date**: 2026-12-15
- **Payload Format**: Flat `toGeminiDeclarations()` array (shared across both providers via `ModelRouter`)

| Category / Prompt | Expected Tool | Gemini (`gemini-3.5-flash-lite`) | NVIDIA (`nvidia/nemotron-3.5-lightning-30b-a3b`) |
| --- | --- | --- | --- |
| **Revenue** (`last 7 days`) | `revenue_report` | `revenue_report` `{"window":"7d"}` (`5225.5 ms`, `256` tok) | `revenue_report` `{"window":"7d"}` (`2642.4 ms`, `547` tok) |
| **Telemetry** (`last 24 hours`) | `network_telemetry` | `network_telemetry` `{"window":"24h"}` (`1637.0 ms`, `257` tok) | `network_telemetry` `{"window":"24h"}` (`1674.7 ms`, `549` tok) |
| **Router** (`health of router 3`) | `router_health` | `router_health` `{"router_id":3}` (`4634.0 ms`, `251` tok) | `router_health` `{"router_id":3}` (`3264.5 ms`, `543` tok) |
| **Billing/Retention** (`expiring in 5 days`) | `find_expiring_customers` | `find_expiring_customers` `{"days":5}` (`2758.5 ms`, `255` tok) | `find_expiring_customers` `{"days":5}` (`1337.3 ms`, `549` tok) |

- **Tool-call accuracy**: `100%` (`4/4`) on both models
- **JSON validity**: `100%` (`4/4`) on both models
- **Error rate**: `0%` (`0/4`) on both models
- **Avg latency**: Gemini `3563.8 ms` vs NVIDIA `2229.7 ms`
