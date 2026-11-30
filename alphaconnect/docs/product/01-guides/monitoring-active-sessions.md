# Monitor Active Sessions

Use **Active Sessions** to see who is connected to a hotspot site right now. A session shows the customer identity, network address, device address, router, data used, and connection time.

## Before You Start

Active sessions come from a hotspot site linked to a reachable router. If no site or router is available, the page cannot show live customer sessions.

Check that:

- the hotspot site exists;
- a MikroTik router is assigned to the site;
- the router is online;
- the RouterOS hotspot server name matches the site configuration.

## Open Active Sessions

1. Open **Active Sessions** from the sidebar.
2. Choose a **Hotspot Site** from the selector.
3. Review the connection diagnostics shown beside the site.

The page shows:

- **Active HotSpot Clients** — the number of current sessions;
- **Total Download (Rx)** and **Total Upload (Tx)**;
- router and server names;
- a connection status;
- the session table.

If the page shows **Router Connectivity Error**, the problem is between ALPHACONNECT and the router. Check that the router is online, the management port is reachable, and the router credentials are correct.

## Read the Session Table

Depending on the data returned by the router, a session can include:

- subscriber or login name;
- IP address;
- MAC address;
- hotspot server;
- login method;
- download and upload usage;
- session duration;
- device information.

Use the search box to find a customer by name, address, MAC address, server, or login method.

## Refresh the View

- Select **Refresh Now** for a one-time update.
- Select **Auto (10s)** to refresh every ten seconds while you watch the page.
- Turn auto-refresh off when you no longer need live updates.

Auto-refresh is useful during troubleshooting. It can be left off during normal work.

## Disconnect a Session

Use **Kick** when a customer needs to be disconnected from the hotspot.

1. Find the session.
2. Select **Kick**.
3. Confirm the action.

Use this carefully. A customer who is disconnected may need to sign in again, and an active purchase may be interrupted. Confirm that you are targeting the right customer and device.

Good reasons to disconnect include:

- a device is using a shared account beyond the allowed limit;
- a voucher is being misused;
- a session is stuck and the customer cannot reconnect;
- a security concern requires immediate disconnection.

## Troubleshoot a Connection

A practical order:

1. Search for the subscriber in **All Subscribers**.
2. Confirm the account status and package.
3. Check the package expiry.
4. Check **Active Sessions** for the site.
5. Confirm the router is connected.
6. Check the subscriber’s recent payments and invoices.
7. If the customer uses a voucher, check the voucher status in **Vouchers**.
8. If needed, open a **Support Ticket** and assign a technician.

Do not kick a session repeatedly as a first response. It may interrupt a valid connection without fixing the cause.

## Common Problems

| Problem | What to check |
|---|---|
| No active sites | Create a hotspot site and assign a router. |
| Site shows but no sessions | The router may be offline, the hotspot server may not match, or no customers are connected. |
| Router Connectivity Error | Check router power, network reachability, management port, and credentials. |
| Customer is connected but page does not show them | Refresh the page and confirm you selected the correct site. |
| Kick does not work | The router may be unreachable or the session may already have ended. Refresh and try again. |
| Usage looks wrong | Router accounting updates at intervals. Refresh before treating a number as final. |

## Related Guides

- [Set Up Hotspot Sites and the Portal](setting-up-hotspot-sites-and-portal.md)
- [Create and Manage Vouchers](creating-and-managing-vouchers.md)
- [Manage Subscribers](managing-subscribers.md)
- [Router Health and Telemetry](router-health-and-telemetry.md)
- [Handle Support Tickets](handling-support-tickets.md)
