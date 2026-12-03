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
- any ELARA AI charges already included in the invoice total;
- a payment timeline;
- included services and prices;
- recent invoices.

### Pay and renew the licence

1. Open **Platform Billing**.
2. Review the pending invoice and confirm the invoice number and the **exact total amount**.
3. Select **Pay and renew licence**.
4. Choose the available payment method.
5. Enter the M-Pesa phone number if requested.
6. Submit the payment request.
7. Approve the prompt on your phone.
8. Wait for the page to confirm success.

Pay the exact total shown on the invoice. The payment is matched to the invoice amount, so a different amount — for example a partial payment — cannot be applied automatically and will be marked as failed. If the total includes ELARA AI charges, pay the full total.

Do not close the payment drawer while it is waiting for confirmation. If the prompt times out, check the invoice before trying again. A payment that was already completed should not be paid twice.

Use **Receipt Invoice** to view or print the invoice. The receipt is useful for your finance records.

## Platform Invoices

Open **Platform Invoices** to see older and current invoices.

The list shows the invoice number, billing cycle, invoice date, due date, amount, and status. Under the amount, an ELARA AI charge is shown with its usage month, the new tokens added, and the cost. Every invoice adds only the AI usage since your previous bill, so the same usage is not charged twice.

You can search and filter invoices, review the summary totals, open an invoice, print a receipt, and start payment for a pending invoice. Use the invoice number when contacting support about a platform payment.

Open **Receipt Invoice** to view or print the full document. For an invoice that includes AI usage, the receipt shows the usage month, the number of tokens, and the number of requests. An ELARA AI line at **KES 0.00** means the usage was covered by your monthly free credits.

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
| Payment was deducted but the licence did not renew | The amount paid may not match the invoice total. Check the invoice amount and the M-Pesa receipt. A partial or different amount cannot be applied automatically. |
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
