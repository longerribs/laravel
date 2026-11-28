# ELARA AI Billing & Limits

This guide is for workspace administrators who want to understand how ELARA AI usage is counted, what costs are involved, and how to adjust limits for their team.

---

## How ELARA AI Billing Works

ELARA AI usage follows a simple two-stage model every month:

```
Stage 1 — Free Tier
  Your workspace gets a set number of free messages.
  These cost nothing.

Stage 2 — Pay-as-you-go (optional)
  After the free messages run out, each additional message
  costs a small amount based on how long the question and
  answer are. This is added to your monthly invoice.
```

Both stages reset on the **first day of every month**.

---

## The Free Tier Explained

By default, every workspace receives **20 free messages per month**. This is enough for occasional questions from your team.

- Free messages are shared across all users in your workspace.
- If two staff members both send messages in the same month, they draw from the same 20-message pool.
- Once all 20 are used, the workspace switches to pay-as-you-go — or ELARA pauses until the next month, depending on your settings.

Your administrator can request an increase to the free message count. Contact ALPHACONNECT support to adjust this.

---

## Pay-as-you-go (Metered Billing)

When pay-as-you-go is enabled, ELARA keeps working after the free tier is exhausted. The cost of each message is calculated based on:

1. **Length of the question** you typed
2. **Length of ELARA's answer**
3. The **exchange rate** (USD → KES) at the time of the conversation

The combined cost is tracked in Kenyan Shillings (KES) and appears as a line item on your next ALPHACONNECT platform invoice.

### Typical Cost Range

| Message type | Approximate cost |
|---|---|
| Short question + short answer | < KES 0.10 |
| Detailed question + long answer | KES 0.20 – 0.50 |
| Complex multi-step explanation | KES 0.50 – 1.50 |

Actual costs vary depending on answer length. Most routine questions cost well under KES 0.50 each.

---

## Monthly Spending Limit

To protect against unexpected charges, every workspace has a **monthly spending limit** (budget ceiling). The default is **KES 2,000 per month**.

- When your pay-as-you-go spending reaches this limit, ELARA pauses for the rest of the month.
- Users see a message: *"Monthly AI spending limit reached. Contact your administrator to increase the budget."*
- Spending resets on the first of the next month.

You can raise or lower this limit at any time — see [Adjusting Your AI Settings](#adjusting-your-ai-settings) below.

---

## Reading Your Usage

You can check your workspace's current AI usage at any time.

### In the Chat Panel

The bottom of the ELARA chat widget shows a small status bar:

| What you see | What it means |
|---|---|
| **Free · 14 of 20 remaining** | Still on the free tier, 14 messages left |
| **Metered · KES 23.40 / KES 2,000** | Free tier used up; KES 23.40 spent this month |
| **⚠ 80% of free tier used** | Getting close to the end of free messages |
| **⚠ Approaching spending limit** | Pay-as-you-go cost is at 80% of your monthly limit |

### On Your Invoice

At the end of the month, any pay-as-you-go AI charges appear as a separate line:

```
ALPHACONNECT Platform Invoice — November 2026
  Platform License ..................  KES 1,500.00
  ELARA AI (metered, 45 queries) ...  KES     8.39
  ───────────────────────────────────────────────
  Total .............................  KES 1,508.39
```

---

## Adjusting Your AI Settings

Workspace administrators can change the following settings:

| Setting | What it controls | Default |
|---|---|---|
| **Free messages per month** | How many free questions your team gets each month | 20 |
| **Monthly spending limit (KES)** | Maximum pay-as-you-go spend before ELARA pauses | KES 2,000 |
| **Pay-as-you-go enabled** | Whether ELARA continues after free tier is exhausted | On |

To change these, go to **Settings → AI Settings** in your workspace (or contact ALPHACONNECT support if you do not see this option).

---

## Common Situations

### "ELARA stopped responding mid-month"

Your workspace has either:
- Used all free messages and pay-as-you-go is turned off, **or**
- Reached the monthly spending limit

Check your current usage in the chat panel. If you need ELARA urgently, an administrator can contact ALPHACONNECT support to review the limit.

### "I want my team to use ELARA more freely"

Ask ALPHACONNECT support to increase your free message count. For heavy usage, enabling pay-as-you-go with a higher spending limit gives your team unlimited access within the budget you set.

### "I want to make sure we never get charged"

Turn **pay-as-you-go off** in your AI settings. ELARA will only answer during the free tier and will pause when the free messages run out. No charges will ever appear on your invoice.

### "Usage seems high — was something wrong?"

Each chat message counts as one use of ELARA. If multiple staff members are using the chat at the same time, usage adds up quickly. Check the number of team members active this month and remind them to keep questions focused.

---

## Frequently Asked Questions

**Does unused free tier roll over to the next month?**
No. The free messages reset to the full amount every month. Unused messages from one month do not carry forward.

**What if I go over the spending limit by accident?**
The system stops ELARA automatically before the limit is exceeded. You will never be charged more than your set limit without manually raising it first.

**Is there a way to see who sent which messages?**
Per-user message breakdown is not currently shown in the UI. The spending total is shown at the workspace level.

**Can I set different limits for different staff members?**
Not currently. The free tier and spending limit apply to the whole workspace.

---

## Where to Go Next

- [Using ELARA AI](using-elara-ai.md) — guide for all users
- [Getting Started with ALPHACONNECT](getting-started.md)
