# Create and Manage Vouchers

Vouchers are short access codes for hotspot customers. A customer redeems a code at the captive portal instead of signing in with a PPPoE username and password. Vouchers are useful for visitors, events, resellers, and sites where staff sell access cards.

## Before You Generate Vouchers

Make sure you have:

- an **active hotspot package** with the price, speed, and validity you want to sell;
- a router or hotspot site ready if the voucher must work only at one location;
- enough SMS units if you plan to send voucher codes by SMS;
- a plan for distributing and protecting the codes.

## Generate a Voucher

1. Open **Vouchers**.
2. In **Generate New Vouchers**, select a **Package**. Only active hotspot packages are listed.
3. Review the package summary: speed, duration, price, and data cap.
4. Check the calculated **Expires at** date.
5. Turn **Voucher SMS** on if you want to send the code to a customer phone.
6. If SMS is on, enter the **Phone number for voucher SMS**.
7. Optionally choose a **Bound Router**. Choose **Any router / Global** if the voucher should work across sites.
8. Select **Generate Voucher**.

The new code appears in the voucher table with its package, status, expiry date, and redemption details.

## Cumulative Packages and Vouchers

Cumulative hotspot packages are not available for voucher generation, redemption, or activation while cumulative sales are disabled. When the workspace gate is off:

- cumulative packages are filtered out of the **Package** list on **Vouchers**;
- attempting to generate a voucher for a cumulative package is rejected with a message that cumulative hotspot packages are not available for voucher sales yet.

When enabled, a redeemed voucher snapshots the cumulative quota, hard validity, optional data cap, and one-device limit onto the customer's hotspot access. See [Cumulative (Connected-Time) Hotspot Packages](cumulative-hotspot-packages.md).

## Voucher Statuses

| Status | Meaning |
|---|---|
| Available / Unused | The code can still be redeemed. |
| Redeemed / Used | A customer has used the code. The table shows the phone or **Direct Portal** and the redemption time. |
| Expired | The validity period ended before the voucher was used. |
| Disabled | The code has been turned off and cannot be redeemed. |
| Error | The voucher needs attention. Check the package, router binding, and expiry. |

Available codes should be treated like cash. Anyone who knows a code may be able to use it.

## Redeem a Voucher for a Customer

If a customer needs help, use the **Redeem** action on an available voucher. Confirm that you are redeeming the correct code and that the customer is present or the request is verified. Do not redeem codes speculatively; it changes the voucher’s status and may start the access period.

## Extend a Voucher

Use **Extend** when a customer needs more time because of a verified payment, an outage, or an approved goodwill decision.

The extend action is not available for vouchers that are already used or expired. If the customer needs a new access period, generate a new voucher or use the correct subscriber process.

## Delete a Voucher

Delete only codes that were created by mistake, are compromised, or are no longer needed. Deleting a code prevents future redemption. If you only want to stop a code temporarily, use the available disable option if your workspace shows it.

## Send Voucher Codes Safely

- Send the code only to the customer’s verified phone number.
- Do not post a list of unused codes in a public group or notice board.
- If a printed list is lost, disable or delete the affected codes.
- Keep a record of who received each code when selling through agents.
- Check the SMS wallet before sending a batch. Each message uses units.

## Sell Vouchers Through Staff or Agents

A simple process:

1. Generate a batch for the package you are selling.
2. Record the codes or print them securely.
3. Give one code to the customer after payment.
4. Tell the customer where to enter the code.
5. Check the voucher table later to confirm redemption.
6. Reconcile cash or mobile-money collections with the codes issued.

Do not reuse one code for several customers. A voucher is normally valid for one redemption.

## Common Problems

| Problem | What to check |
|---|---|
| No packages appear | There are no active hotspot packages, or only cumulative packages exist while cumulative sales are disabled. Create or activate a fixed-validity hotspot package, or wait for cumulative sales to be enabled. |
| Cumulative package is rejected when generating | Cumulative hotspot packages are not available for voucher sales yet. Keep the package inactive and ask your administrator. |
| Customer cannot redeem a code | The voucher is used, expired, disabled, or bound to a different router. |
| Voucher SMS did not arrive | Check the phone number, SMS wallet balance, sender ID, and SMS outbox status. |
| Wrong expiry date | Check the package duration and the calculated expiry shown before generating. |
| Voucher works at the wrong site | Check the **Bound Router** setting. Use **Any router / Global** only when intended. |

## Related Guides

- [Create and Manage Packages](creating-and-managing-packages.md)
- [Cumulative (Connected-Time) Hotspot Packages](cumulative-hotspot-packages.md)
- [Set Up Hotspot Sites and the Portal](setting-up-hotspot-sites-and-portal.md)
- [Send SMS to Subscribers](sending-sms-to-subscribers.md)
- [Monitor Active Sessions](monitoring-active-sessions.md)
