# Billing, Payments, and Expenses

ALPHACONNECT separates what your ISP pays for the platform from what your customers pay for internet service. Keeping these areas distinct prevents accounting mistakes.

## The Four Billing Areas

| Area | Use it for |
|---|---|
| **Platform Billing** | Your ALPHACONNECT licence, trial status, upcoming invoice, and renewal. |
| **Platform Invoices** | A searchable history of platform invoices, receipts, and payment status. |
| **Subscriber Payments** | Payments collected from hotspot and PPPoE customers. This is a reporting view. |
| **Expenses** | Business costs such as bandwidth, transport, equipment, and salaries. |

## Platform Billing

Open **Platform Billing** under **Billing & Finance**.

The page shows:

- your licence status: trial, active, or expired;
- days remaining in the trial;
- the licence price per 30-day period;
- the pending invoice, amount due, due date, and service period;
- the latest AI usage when you start a payment;
- any ELARA AI charges already included in the invoice total;
- a payment timeline;
- included services and prices;
- recent invoices.

The dashboard shows the same renewal prompt when a platform invoice is waiting, so you can renew from either place.

### Pay and renew the licence

1. Open **Platform Billing**.
2. Review the pending invoice and its service period.
3. Select **Pay and renew licence**.
4. Wait while the page checks the latest ELARA AI usage.
5. Review **Base licence**, **ELARA AI usage (to cutoff)**, and **Total amount due**.
6. Choose the available payment method.
7. Enter the M-Pesa phone number if requested.
8. Submit the payment request.
9. Approve the prompt on your phone.
10. Wait for the page to confirm success.

The total shown in the payment window is the amount requested on your phone. If AI usage has grown since the invoice was created, this total can be higher than the printed invoice. If it changes while you are paying, the payment pauses and you are asked to review and confirm the new total. No money is taken until you approve the prompt.

Pay the exact total shown in the payment window. A different amount — for example a partial payment — cannot be applied automatically and will be marked as failed.

If a payment is still waiting on your phone, let it finish or expire before starting another. Do not close the payment drawer while it is waiting for confirmation. If the prompt times out, check the invoice before trying again. A payment that was already completed should not be paid twice.

Use **Receipt Invoice** to view or print the invoice. The receipt is useful for your finance records.

## Platform Invoices

Open **Platform Invoices** to see older and current invoices.

The list shows the invoice number, billing cycle, invoice date, due date, amount, and status. Under the amount, an ELARA AI charge is shown with its usage month, the new tokens added, and the cost. Every invoice adds only the AI usage since your previous bill, so the same usage is not charged twice. For a pending invoice, the total includes the latest AI usage, so it can be slightly higher than when the invoice was first created.

You can search and filter invoices, review the summary totals, open an invoice, print a receipt, and start payment for a pending invoice. Use the invoice number when contacting support about a platform payment.

Open **Receipt Invoice** to view or print the full document. For an invoice that includes AI usage, the receipt shows the usage month, the number of tokens, and the number of requests. An ELARA AI line at **KES 0.00** means the usage was covered by your monthly free credits. While a pending invoice is open, the receipt also shows the newest AI usage as a live line, so the printed total matches what you will be asked to pay.

If your licence expires with unpaid AI usage, open **Platform Billing** and pay the invoice shown there. It combines the renewal and the unpaid AI usage, so one payment restores the licence. If an **ELARA AI usage true-up** invoice appears first, ALPHACONNECT replaces it with this combined invoice when you open **Platform Billing**. The only exception is when an M-Pesa prompt for the AI invoice is already waiting on your phone — let it finish or expire first, then reopen **Platform Billing**. The same combined invoice appears on the dashboard renewal prompt.

## Subscriber Payments

Open **Subscriber Payments** to review money collected from customers.

This page reports payments from hotspot and PPPoE customers. It is not a manual “record a cash payment” screen. M-Pesa payments update automatically when the payment flow completes.

The page shows:

- total and recent payment activity;
- completed and pending amounts;
- payment health;
- PPPoE subscription payments;
- hotspot voucher and STK payments;
- payment-method breakdown;
- a searchable payment table.

Search by subscriber name, account number, M-Pesa receipt, or transaction reference. Open a payment to see the amount, status, connection type, method, receipt or reference, checkout request ID, phone number, plan, and payment times.

If a customer says they paid but the payment is missing:

1. Ask for the M-Pesa message or receipt number.
2. Search **Subscriber Payments** using the receipt number, phone number, or account number.
3. Check the subscriber profile under **Payments History** and **Invoices & Billing**.
4. Confirm that the customer paid the correct account or paybill.
5. If the payment still cannot be found, escalate with the receipt number and payment time. Do not mark the account as paid without evidence.

## Expenses

Open **Expenses** to record business costs.

1. Select **Add Expense**.
2. Enter a **Title**.
3. Enter the **Amount**.
4. Choose a **Category**.
5. Set the **Expense Date**.
6. Optionally add a **Receipt Reference** and description.
7. Save.

The page shows the month total and a category breakdown. Use edit to correct a mistake and delete only an entry that should not exist. Keep receipt references so expenses can be reconciled later.

Typical categories include bandwidth, equipment, transport, salaries, rent, and other operating costs. Use the categories already provided by your workspace where possible.

## Reconciliation Routine

A simple weekly routine:

1. Review **Subscriber Payments** for failed or pending payments.
2. Compare M-Pesa receipts with subscriber accounts.
3. Check that renewals and package changes match the payments collected.
4. Record expenses while receipts are fresh.
5. Review **Platform Invoices** before the licence due date.
6. Export or print reports needed by your finance team.

## Common Problems

| Problem | What to check |
|---|---|
| Platform licence still shows expired after payment | Wait a few minutes, refresh, and check **Platform Invoices**. Do not pay again immediately. |
| Payment total is higher than my invoice | AI usage continued after the invoice was created. The payment window adds the newer usage. Review the total before approving the prompt. |
| Payment was deducted but the licence did not renew | Check that the amount paid matches the total shown in the payment window. A partial or different amount cannot be applied automatically. Also check whether you paid an AI-only true-up invoice, which settles AI charges only and does not renew the licence. |
| I saw an AI true-up invoice but it disappeared | Opening **Platform Billing** replaced it with one combined renewal invoice that includes the AI usage. Pay that invoice to renew the licence and settle the AI charge together. |
| An ELARA AI charge appears on the invoice | Open **Receipt Invoice** to see the usage month, tokens, and requests. The chat panel shows the same usage total. Only new usage since the last bill is charged. |
| Customer payment is missing | Search by receipt, phone, or account number; confirm the customer used the correct payment details. |
| Payment shows pending | The customer may not have completed the M-Pesa prompt. Check again after a few minutes. |
| Subscriber renewed but access is still blocked | Check the subscriber status, package, expiry, and active session. A payment and a network session are separate. |
| Expense total looks wrong | Check the expense date, amount, and category. The page totals the selected month. |

## Related Guides

- [Understand Your Workspace and Trial](understanding-your-workspace-and-trial.md)
- [Manage Subscribers](managing-subscribers.md)
- [Monitor Active Sessions](monitoring-active-sessions.md)
- [Use Insights](using-insights.md)
