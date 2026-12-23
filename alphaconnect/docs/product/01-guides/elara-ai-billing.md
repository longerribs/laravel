# ELARA AI Billing & Limits

This guide is for workspace owners and admins who want to understand how ELARA AI usage is counted, what costs are involved, and how limits are managed for their team.

---

## How ELARA AI Billing Works

ELARA AI usage follows a simple two-stage model every month:

```
Stage 1 — Free Tier
  Your workspace gets a set number of free messages.
  These cost nothing.

Stage 2 — Pay-as-you-go (optional)
  After the free messages run out, each additional completed
  answer costs a small amount based on the actual tokens used.
  This is added to your next platform invoice.
```

Both stages reset at the start of each calendar month. The billing month follows **UTC**, so the reset happens at the same moment for every workspace regardless of local time.

### Only Completed Answers Are Charged

ELARA reserves room for a request before it starts, then confirms the charge only after a complete answer is generated.

- **Completed answer** → uses one free message, or is added to metered usage.
- **Provider error, timeout, or interrupted stream** → the reservation is released and **nothing is charged**.
- **Partial answer** → removed from the conversation and not charged.
- **Licence expires during the answer** → the reservation is released and **nothing is charged**.

This prevents a dropped connection, failed request, or expired licence from using up your allowance.

### What Uses One Credit

| Action | Uses a credit? |
|---|---|
| A completed answer to your question | Yes |
| A new set of suggested follow-up questions | Yes |
| Reopening suggestions that are still saved | No |
| A failed, interrupted, or partial answer | No |

---

## The Free Tier Explained

By default, every workspace receives **20 free messages per month**. This is enough for occasional questions from your team.

- Free messages are shared across all users in your workspace.
- If two staff members both send messages in the same month, they draw from the same 20-message pool.
- Once all 20 are used, the workspace switches to pay-as-you-go — or ELARA pauses until the next month, depending on your settings.
- Unused free messages do **not** roll over to the next month.

The 20 free messages are a **monthly allowance**, not a one-time welcome gift. They refresh automatically each month.

Your workspace owner or admin can request an increase to the free message count through ALPHACONNECT support.

---

## Pay-as-you-go (Metered Billing)

When pay-as-you-go is enabled, ELARA keeps working after the free tier is exhausted. The cost of each answer is calculated from:

1. **The actual number of tokens in your question**
2. **The actual number of tokens in ELARA's answer**
3. **The Gemini model that served the answer**
4. **The USD → KES exchange rate** at the time of the conversation

The combined cost is tracked in Kenyan Shillings (KES) and appears as a line item on your next ALPHACONNECT platform invoice.

ELARA uses `gemini-3.5-flash-lite` as its primary model and automatically falls back to the `gemini-flash-lite-latest` alias if the primary is unavailable. The model that actually served the answer determines the rate used for that answer.

### Typical Cost Range

| Message type | Approximate cost |
|---|---|
| Short question + short answer | < KES 0.10 |
| Detailed question + detailed answer | KES 0.20 – 0.50 |
| Long, multi-step explanation | KES 0.50 – 1.50 |

Actual costs vary with answer length. Most routine questions cost well under KES 0.50 each.

> [!NOTE]
> The price multiplier applied to model rates is controlled by ALPHACONNECT. Workspace owners and admins can request changes to the budget and allowance through ALPHACONNECT support, but not the per-query price.

---

## Monthly Spending Limit

To protect against unexpected charges, every workspace has a **monthly spending limit** (budget ceiling). The default is **KES 2,000 per month**.

- Before ELARA starts an answer, the system reserves a small maximum amount from the remaining budget.
- When the remaining budget cannot cover a new request — including amounts already reserved — ELARA pauses for the rest of the month.
- A reservation is released if the answer fails, so you are not charged for incomplete requests.
- Spending and reservations reset at the start of the next month.

When the limit is reached, users see: *"Monthly AI budget limit reached. Contact your administrator to increase the budget."*

You can raise or lower this limit through ALPHACONNECT support — see [Adjusting Your AI Settings](#adjusting-your-ai-settings) below.

---

## Rate Limits

Rate limits protect the service for everyone and are separate from billing.

| Limit | Default |
|---|---|
| Messages per person | 10 per minute |
| Messages per workspace | 120 per minute |
| Suggested-question requests | 5 per minute per person, 60 per workspace |

If a user sends messages too quickly, they see a **"Too many requests"** message and should wait about a minute. Rejected requests do not use a free message and do not add a charge.

A new set of suggested questions is charged as one credit. Suggestions that are still saved from the last request are free.

---

## Reading Your Usage

You can check your workspace's current AI usage at any time.

### In the Chat Panel

The bottom of the ELARA chat widget shows a small status bar:

| What you see | What it means |
|---|---|
| **Free Plan • 14 questions left** | Still on the free tier, 14 messages left |
| **14 free queries remaining before metered billing begins** | 80% of the free allowance is used |
| **Metered usage active • KES 23.40 accrued on cycle** | Free tier used up; KES 23.40 will be added to your next invoice |
| **Approaching monthly AI ceiling (KES 1,820 / KES 2,000)** | Metered cost is at 80% of the monthly limit |
| **Monthly AI budget limit reached (KES 2,000)** | ELARA is paused for the rest of the month |

### On Your Invoice

Any pay-as-you-go AI charges appear as their own line on your next platform invoice:

```
ALPHACONNECT Platform Invoice (example)
  Base licence .......................  KES   520.00
  ELARA AI usage .....................  KES     8.39
  ─────────────────────────────────────────────
  Total ..............................  KES   528.39
```

> Amounts are examples only. The base licence is converted from USD using the current exchange rate.

The **Platform Invoices** list also shows the AI part under the invoice total, with the usage month, the new tokens added, and the AI amount. The printed invoice shows the usage month, the number of tokens, and the number of requests.

Two things to know:

- **Only new usage is added.** If AI usage is billed more than once in a month, each invoice adds only the usage since your previous bill. The same usage is never charged twice.
- **Free usage still appears.** If everything was covered by your monthly credits, the invoice shows an ELARA AI line at **KES 0.00** with the number of included credits used. It is a record, not a charge.

## AI Usage Before You Renew

Your renewal invoice is prepared **5 days before** your licence ends. It includes the AI usage recorded up to that moment. If your team keeps using ELARA during those five days, the newer usage is added when you pay.

### The total can update before payment

When you select **Pay and renew licence**, ALPHACONNECT checks the latest AI usage and shows:

- **Base licence** — the platform licence amount;
- **ELARA AI usage (to cutoff)** — all AI usage up to that moment;
- **Total amount due** — the amount that will be requested on your phone.

If the total changes again after you open the payment window — for example because someone used ELARA in the meantime — the payment pauses and you see a message such as “Your total changed because of additional AI usage. Please review and confirm again.” Review the new total and confirm the payment. No money is taken until you approve the prompt on your phone.

The **Platform Invoices** list and the receipt also show the latest AI usage. For a pending invoice, the total you see updates as new AI usage is added. This is why the amount on screen can be higher than the amount on an invoice printed earlier.

If a payment prompt is already waiting on your phone, wait for it to finish or expire before starting another. ALPHACONNECT will not start a second payment for the same invoice.

### If your licence expires with AI usage unpaid

Open **Platform Billing**. The invoice shown there combines the licence renewal and any unpaid AI usage, so **one payment renews the licence and settles the AI charges**.

If an **ELARA AI usage true-up** invoice appears first, ALPHACONNECT replaces it with this combined renewal invoice as soon as you open **Platform Billing**. You do not need to pay the AI invoice separately.

The only exception is when a payment prompt for the AI invoice is already waiting on your phone. Let that prompt finish or expire first, then open **Platform Billing** again to see the combined invoice.

- ELARA stops answering while the licence is expired and shows a message asking you to renew.
- If you do pay an AI-only true-up invoice, it settles the AI usage only and does not renew the licence. Open **Platform Billing** again to renew.

---

## Adjusting Your AI Settings

AI settings are currently managed for your workspace by ALPHACONNECT support. Only an active workspace **owner** or **admin** can request changes.

The admin-only **ELARA AI** tab in **Settings** does not currently provide a central policy editor: opening it redirects back to the Organization tab with the notice “ELARA AI has no central settings editor yet.” It does not change or save AI policy. Request changes from ALPHACONNECT support instead.

| Setting | What it controls | Default |
|---|---|---|
| **Free messages per month** | How many free questions your team gets each month | 20 |
| **Monthly spending limit (KES)** | Maximum pay-as-you-go spend before ELARA pauses | KES 2,000 |
| **Pay-as-you-go enabled** | Whether ELARA continues after the free tier is exhausted | On |

To change these, contact ALPHACONNECT support with your workspace name and the setting you want to change.

> [!IMPORTANT]
> The per-query price multiplier is set by ALPHACONNECT and cannot be changed from the workspace. This keeps invoice pricing consistent for every tenant.

---

## Common Situations

### "ELARA stopped responding mid-month"

Your workspace has either:

- used all free messages and pay-as-you-go is turned off, **or**
- reached the monthly spending limit.

Check the status bar in the chat panel. The message tells you which limit was reached. An owner or admin can ask ALPHACONNECT support to raise the budget or enable pay-as-you-go.

### "The message says included credits are exhausted and paid usage is disabled"

All 20 free messages have been used and pay-as-you-go is off. Either enable pay-as-you-go through support, or wait for the next monthly reset.

### "The message says the monthly AI budget has been reached"

The workspace has spent its full monthly limit. Raise the limit through support, or wait until the next month.

### "A user sees 'Too many requests'"

They are sending messages faster than the rate limit allows. Ask them to wait about a minute. No credit or charge is created for a rejected request.

### "An answer stopped halfway"

This is a temporary connection or provider issue. The partial answer is removed and no free message is used. The user can ask again safely.

### "I want my team to use ELARA more freely"

Ask ALPHACONNECT support to increase your free message count. For heavy usage, enabling pay-as-you-go with a higher spending limit gives your team access within the budget you set.

### "I want to make sure we never get charged"

Turn **pay-as-you-go off**. ELARA will only answer during the free tier and will pause when the free messages run out. No AI charges will appear on your invoice.

### "Usage seems high — was something wrong?"

Only completed answers are counted. Usage adds up quickly when several staff members use ELARA in the same month, and longer answers cost more than short ones. Review the metered total in the chat panel and remind the team to keep questions focused.

---

## Frequently Asked Questions

**Does unused free tier roll over to the next month?**
No. The free messages reset to the full amount every month. Unused messages from one month do not carry forward.

**Do failed or interrupted answers use a free message?**
No. A free message is used only when ELARA completes an answer. Failed, timed-out, or partial responses release the reservation and are not charged.

**Will the same AI usage be charged on two invoices?**
No. Each invoice adds only the usage since your last bill. Usage that was already billed stays on the invoice where it first appeared.

**Why did the total change when I clicked Pay?**
The invoice was created up to five days earlier, and AI usage kept adding up. ALPHACONNECT includes the newer usage and asks you to confirm the updated total before sending the payment prompt.

**Do I need to pay a separate AI invoice?**
Usually no. AI usage is added to your renewal invoice. If your licence has expired, opening **Platform Billing** combines the unpaid AI usage and the renewal into one invoice, so one payment covers both. A separate AI-only invoice appears only briefly, or when a payment prompt for it is already in progress.

**Why does ELARA say my licence has expired?**
ELARA is included with the platform licence. Renew the licence from **Platform Billing** to restore it. Any unpaid AI usage is included in the renewal invoice, so one payment covers both.

**What if I go over the spending limit by accident?**
The system reserves budget before each answer and stops ELARA before the limit is exceeded. You will not be charged more than your set limit unless an owner or admin raises it first.

**Is there a way to see who sent which messages?**
A per-user message breakdown is not currently shown in the UI. The spending total is shown at the workspace level.

**Can I set different limits for different staff members?**
Not currently. The free tier and spending limit apply to the whole workspace.

**Why did the model change?**
ELARA uses the most cost-effective Gemini Flash-Lite model available and falls back automatically if it is temporarily unavailable. The rate used for billing is always the model that actually answered.

**How is the KES amount calculated?**
The token cost in USD is converted using the current exchange rate and the platform price multiplier, then rounded to KES. Your invoice shows the amount billed for that period.

---

## Where to Go Next

- [Using ELARA AI](using-elara-ai.md) — guide for all users
- [Getting Started with ALPHACONNECT](getting-started.md)
