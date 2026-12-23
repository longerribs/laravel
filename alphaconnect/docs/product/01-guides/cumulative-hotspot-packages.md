# Cumulative (Connected-Time) Hotspot Packages

A cumulative hotspot package sells a fixed amount of **connected time** that a customer can use across several sessions. Unlike a fixed-validity package, disconnecting pauses connected-time use; a separate hard-validity deadline still runs from activation. A package may also include an optional data cap (FUP).

::: warning Feature availability
Cumulative hotspot packages are present in the workspace, but sales and activation remain switched off while network checks are incomplete. You can prepare and review a package, but do not advertise it or rely on it for customers until your administrator confirms the feature is enabled and tested on your network. Keep prepared packages **Inactive**.
:::

## How Cumulative Packages Differ

| Topic | Fixed Validity (Wall-clock) | Metered Package (Cumulative Connected Time) |
|---|---|---|
| What counts down | Time since activation | Time spent connected, accumulating across sessions |
| Disconnecting | Does not pause validity | Pauses connected-time use |
| Hard deadline | The validity period | Separate **Hard Validity** limit from activation |
| Devices | Set by Shared Users | One connected device at a time in this version |
| Package timing fields | Billing Cycle and Duration | Connected Quota (Hours) and Hard Validity (Hours) |

Example: a package with a **1.5-hour connected quota** and **24-hour hard validity** gives a customer 90 minutes of connected time that must be used within 24 hours of activation. The customer can disconnect and reconnect (for example, between devices or visits) and keep the remaining connected time until the hard validity ends or the quota is used. This is an example only, not a package preloaded in your workspace.

## Create a Cumulative Package

1. Open **Packages** and select **Create Package**.
2. Choose the access category **Hotspot**.
3. Under **Time Policy**, choose **Metered Package (Cumulative Connected Time)**.
4. Enter **Connected Quota (Hours)** — decimal hours are allowed, with a minimum of 0.02 hours (about 1 minute 12 seconds). For example, enter `1.5` for 1 hour 30 minutes.
5. Enter **Hard Validity (Hours)** — at least 0.016 hours and no more than 24 hours from activation.
6. Set **Number of Shared Users** to one device. The form fixes cumulative packages to a single connected device.
7. Enter speed, price, and optionally an **FUP Data Cap (MB)**. For cumulative packages the cap combines upload and download usage; leave it blank or zero for no data cap.
8. Keep **Status** as **Inactive** until your administrator confirms sales are enabled for your network.
9. Choose visibility settings and save the package.

The package form hides **Billing Cycle** and **Duration** for cumulative packages because they use the connected quota and hard validity instead.

## What Customers Experience

When cumulative purchasing is enabled, a customer who buys the package:

1. Gets a unique access identity for that package purchase.
2. Can connect, disconnect, and reconnect while time remains inside the hard-validity window.
3. Stops being able to authorize new sessions when the connected-time quota is used, the hard-validity deadline passes, or the optional data cap is reached.

Usage is updated by periodic accounting, so time and data may not stop at the exact instant a limit is crossed. The network administrator must confirm the actual stop behavior and any overshoot on your equipment.

## Limits and Rules

- Cumulative packages are **Hotspot only**.
- **Shared Users** is fixed at **1**.
- **Connected Quota** must be at least 60 seconds (shown as 0.02 hours minimum) and is entered in decimal hours.
- **Hard Validity** is limited to 60 seconds–86,400 seconds (24 hours).

## Vouchers and Cumulative Packages

While cumulative sales are disabled, cumulative packages are excluded from the voucher package list and voucher generation rejects them with a message that cumulative hotspot packages are not available for voucher sales yet. When enabled, voucher redemption snapshots the cumulative terms and starts a cumulative access with one connected device.

## Common Problems

| Problem | What to check |
|---|---|
| Cumulative option is not available for purchase or voucher redemption | Cumulative sales and activation are not currently enabled. Keep the package inactive and ask your administrator. |
| Package cannot be saved | Confirm it is a Hotspot package, Shared Users is 1, the connected quota is at least 60 seconds, and Hard Validity is within 60–86,400 seconds. |
| Customer can reconnect after the quota should be finished | The application and network accounting may not yet be enabled or verified on your network. Ask your administrator to check the cumulative deployment. |
| Customer is disconnected earlier than expected | Check the hard-validity deadline, remaining connected quota, and optional data cap. |
| Data stops earlier or later than the cap suggests | Accounting runs periodically, so reported usage can lag; confirm actual behavior with your administrator. |

## Related Guides

- [Create and Manage Packages](creating-and-managing-packages.md)
- [Create and Manage Vouchers](creating-and-managing-vouchers.md)
- [Set Up Hotspot Sites and the Portal](setting-up-hotspot-sites-and-portal.md)
- [Monitor Active Sessions](monitoring-active-sessions.md)
- Technical reference: [Hotspot cumulative metering architecture](../../technical/08-decisions/hotspot-cumulative-metering-architecture.md)
