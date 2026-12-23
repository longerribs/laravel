# Send SMS to Subscribers

Use the **Outreach** area to send service messages, payment confirmations, renewal reminders, and announcements to subscribers. SMS uses a prepaid wallet measured in units. Each message consumes units, so check the balance before sending to a large group.

## The Outreach Areas

| Area | Use it for |
|---|---|
| **SMS Outbox** | Wallet balance, message history, delivery status, and top-up. |
| **Compose SMS** | Choose recipients, write a message, and send. |
| **Settings → Communications & SMS** | Sender ID, automatic notifications, integration key, and wallet ledger. Requires owner or admin access and opens the outreach settings page. |

## Check the Wallet

Open **SMS Outbox**. The top of the page shows the wallet balance and available units. The cards summarise messages sent in the last 24 hours, delivery rate, failures, and spend over 30 days.

New workspaces receive 10 one-time welcome units. These are starter units, not a monthly allowance.

### Top up the wallet

1. Select **Top-up Wallet**.
2. Enter the amount in KES or choose a preset.
3. Check the estimated units shown on screen.
4. Enter the M-Pesa phone number.
5. Select **Send STK Push**.
6. Approve the prompt on your phone.
7. Wait for the success message.

The minimum amount and unit rate are shown in the top-up window. If money is deducted but the balance does not update, wait a few minutes and refresh before trying again.

## Compose a Message

1. Open **Compose SMS** or select **New message**.
2. Choose the recipients.
3. Write the message.
4. Check the character count, units required, and wallet balance.
5. Select the send action.
6. Wait for the confirmation. Sending continues in the background.

## Choose Recipients

You can target:

- **Specific users** — search by name, phone, or account number, or add a direct phone number.
- **Segments** — active subscribers, suspended subscribers, PPPoE fixed users, or hotspot users.
- **Mikrotiks** — subscribers linked to a selected router or all connected routers.
- **Everyone** — the entire subscriber directory.

The screen shows how many recipients are selected. Always check that count before sending. “Everyone” can be expensive and can annoy customers if the message is not relevant to them.

## Write the Message

Messages can include subscriber variables:

- `@first_name`
- `@name`
- `@account_number`
- `@username`
- `@password`
- `@expiry_date`
- `@plan_name`

Use variables only when they make sense for the audience. Test with a small group before sending a message that includes account details.

The composer shows a character count and estimates the units required. Longer messages are split into segments, and longer messages cost more per recipient. Keep messages short and clear.

### Useful templates

- **Welcome:** “Welcome @first_name. Your account @account_number is ready. Contact support if you need help.”
- **Expiry:** “Dear @first_name, your plan @plan_name expires on @expiry_date. Renew to stay connected.”
- **Payment:** “Thank you @first_name. We received your payment for account @account_number.”
- **Maintenance:** “Planned maintenance tonight from 2:00 AM to 4:00 AM. Thank you for your patience.”

Avoid sending passwords by SMS unless your business has explicitly approved that practice. SMS can be seen by anyone with access to the phone.

## Check Delivery Status

Open **SMS Outbox** to review messages. Use the tabs for **All**, **Delivered**, **Pending**, and **Failed**. Search by phone, message, or subscriber.

A failed message may be caused by an invalid number, a provider problem, or insufficient balance. Check the number and wallet before resending. The outbox offers a resend action for individual messages.

## SMS Settings

Open **Settings** and choose **Communications & SMS** (workspace owners and admins only). If you open it from **Outreach → SMS Settings**, the Settings tab takes you to the same outreach settings page. There you can manage:

- **Default Sender ID** — the brand name customers see.
- **Automatic expiry reminder** — sends before a subscriber expires.
- **Automatic payment confirmation** — sends after a successful M-Pesa payment.
- **Automatic invoice and overdue reminders** — sends billing notices.
- **Integration key** — used by approved systems to send through your workspace. Treat it like a password.
- **Wallet ledger** — credits, debits, reservations, and refunds.

Turn on automatic messages only after you understand the unit cost and have tested the wording. Automatic messages can use many units across a large subscriber base.

## Keep SMS Effective

- Send only to people who expect to hear from your business.
- Keep messages under two segments where possible.
- Identify your ISP in the message.
- Include a support number or short next step.
- Avoid sending the same message repeatedly.
- Check the audience before pressing send.
- Review failed messages and correct bad numbers.

## Common Problems

| Problem | What to check |
|---|---|
| Send button is blocked | No recipients selected, empty message, or insufficient wallet units. |
| Message failed | Invalid phone number, provider issue, or balance problem. Check the outbox status. |
| Customer did not receive the message | Confirm the number, delivery status, and whether the customer’s network blocks bulk SMS. |
| Units finished unexpectedly | Check the ledger, recent campaigns, message length, and automatic notification settings. |
| Wrong sender name | Update the default sender ID in **Settings → Communications & SMS** and confirm it is approved by the provider. |
| Top-up is still pending | Pending wallet top-ups are reconciled against M-Pesa status automatically every few minutes once they are older than two minutes; unresolved requests eventually expire and are marked failed. Wait for reconciliation before requesting another top-up. |

## Related Guides

- [Create and Manage Vouchers](creating-and-managing-vouchers.md)
- [Handle Support Tickets](handling-support-tickets.md)
- [Billing, Payments, and Expenses](billing-payments-and-expenses.md)
- [Understand Your Workspace and Trial](understanding-your-workspace-and-trial.md)
