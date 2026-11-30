# Manage Subscribers

Use **All Subscribers** to create, find, and manage the people and businesses who buy internet service from you. The same area is used for PPPoE broadband customers and hotspot accounts.

## Find a Subscriber

Open **All Subscribers** from the sidebar. You can also use the focused views:

- **PPPoE Broadband** shows broadband subscribers.
- **Hotspot Vouchers** shows hotspot accounts.
- **IP & MAC Bindings** is for device-specific binding work. Only use it when your network administrator has asked you to bind a particular device.

Use the protocol tabs to switch between **All**, **Hotspot**, **PPPoE**, and **Bindings**. Search by name, email, phone, account number, or MAC address. Status filters help you find active, suspended, or pending accounts.

The top cards summarise the directory, including total users, online users, and new subscribers this week.

## Create a Subscriber

1. Select **Add user**.
2. Choose the **Internet service**:
   - **PPPoE Broadband** for a fixed home or business connection.
   - **Hotspot Voucher** for Wi-Fi access.
3. Enter the **Subscriber Full Name**.
4. Enter a valid **Email Address**.
5. Enter the **Phone Number**, including the country code where possible.
6. Select an **Internet Package**. Only packages matching the chosen service are shown.
7. Choose the **Account Status**:
   - **Active** — the subscriber can use the service.
   - **Suspended** — access is blocked but the record is kept.
   - **Pending Setup** — the record exists but service is not ready.
8. For PPPoE, complete the optional network details:
   - **Router** — choose a router or leave **Choose automatically**.
   - **PPPoE Username** — leave blank to generate one.
   - **PPPoE Password** — leave blank to generate a secure password.
9. Review the details and save.

For a PPPoE subscriber, give the username and password to the customer only after the router and package are ready. Store the credentials securely. For a hotspot subscriber, the customer may use the portal or a voucher instead of a PPPoE login.

## Open a Subscriber Profile

Select a subscriber’s name or profile action to open the full record. The profile includes:

- **Overview & Telemetry** — account summary and connection information.
- **Sessions** — recent and active connection sessions.
- **SMS Messages** — messages sent to the subscriber.
- **Notes & Logs** — internal notes and activity.
- **Subscriptions & Plans** — current and previous package details.
- **Invoices & Billing** — invoices linked to the account.
- **Payments History** — payments recorded for the subscriber.
- **Devices & Bindings** — devices associated with the account.
- **RADIUS & Security** — network authentication and credential details.

Use these tabs to investigate a problem before changing the account.

## Common Actions

### Extend access

Use **Extend Hours** when a customer pays outside the normal renewal flow, when you need to restore service after an outage, or when you are giving approved compensation.

1. Open the subscriber.
2. Select **Extend Hours**.
3. Choose a preset: 1 hour, 3 hours, 12 hours, 24 hours, 7 days, or 30 days.
4. Or choose **Custom** and enter the number of hours.
5. Add an **Operator Note / Reason**, such as “Cash payment verified” or “Network outage compensation.”
6. Check the current and projected expiry dates.
7. Confirm.

The reason is important. It explains why service was extended when someone reviews the account later.

### Change the package

1. Open the subscriber.
2. Select **Change Plan**.
3. Choose the new package.
4. Choose the activation timing:
   - **Apply Immediately** changes the speed limit now.
   - **Next Billing Cycle** applies the change at the next renewal.
5. Select **Apply Package Change**.

Confirm the price difference and effective date with the customer before applying an immediate upgrade or downgrade.

### Suspend or reactivate

Use **Suspend** to block service without deleting the account. Use **Reactivate** when the reason for suspension has been resolved. Record the reason in a note so other staff understand the change.

### Compensate several subscribers

The **Compensate** action can credit service time to a group. You can choose selected users, at-risk users, users expiring within seven days, all hotspot users, all PPPoE users, or all active users. Choose the duration, add a reason, and review the audience before confirming. This action affects many accounts, so check the count carefully.

### Delete a subscriber

Delete only when the record was created by mistake or your business has a confirmed retention and data policy. Deleting removes the account from the directory. If you only need to stop service, use **Suspend** instead.

## Keep the Directory Clean

- Use the customer’s real name and a reachable phone number.
- Do not create duplicate accounts when someone changes package; use **Change Plan**.
- Do not create a new account to fix a login problem; check the existing profile first.
- Record manual service changes in notes.
- Keep PPPoE and voucher customers in the correct service type.
- Before deleting, check for unpaid invoices, equipment, and open support tickets.

## Related Guides

- [Create and Manage Packages](creating-and-managing-packages.md)
- [Create and Manage Vouchers](creating-and-managing-vouchers.md)
- [Monitor Active Sessions](monitoring-active-sessions.md)
- [Handle Support Tickets](handling-support-tickets.md)
