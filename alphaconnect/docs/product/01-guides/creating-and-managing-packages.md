# Create and Manage Packages

A package describes what a customer buys: the connection type, speed, price, validity period, and data limit. Subscriber accounts and hotspot vouchers use packages, so create packages before adding customers.

## Before You Create a Package

Decide:

- whether the package is for **Hotspot**, **PPPoE**, **Smart TV**, or **Both**;
- for Hotspot packages, whether time is fixed from activation or counted only while connected;
- the download and upload speeds in Mbps;
- the price in Kenyan shillings;
- how long access lasts or, for a metered Hotspot package, its connected-time allowance and hard-validity period;
- whether there is a data cap;
- whether the package should appear on the hotspot portal.

Use clear names that staff and customers can understand, such as “Home 10 Mbps Monthly,” “Hotspot 1 Day,” or “Weekend 5 Mbps.”

## Hotspot Time Policies

Hotspot packages can use either policy:

- **Fixed Validity (Wall-clock):** The validity countdown begins when the package is activated. Disconnecting does not pause it.
- **Metered Package (Cumulative Connected Time):** When this option is enabled for customer use, it counts connected time across sessions. Disconnecting pauses the connected-time count, but a separate hard-validity countdown still runs from activation. The package is intended to end when its connected-time allowance is used or the hard-validity deadline is reached. The package form limits it to one connected device.

For example, a **Hotspot 90 Minutes / 24 Hours** package could offer 1.5 hours of connected time, to be used within 24 hours after activation. Set the price and any data cap for your business; this is an example, not a package already created in your workspace.

::: warning Current availability
The package form includes the metered option, but metered packages are not currently available for customer purchase, voucher redemption, or activation while the release checks are incomplete. If you prepare one, keep it **Inactive** and do not advertise it until your administrator confirms the feature is enabled and tested on your network.
:::

## Create a Package

1. Open **Packages**.
2. Select **Create Package**.
3. Enter a **Package Name**.
4. Choose the **Access Category**:
   - **Hotspot** — captive portal or voucher access.
   - **Smart TV** — streaming-device access.
   - **PPPoE** — home fiber or fixed-line broadband.
   - **Both** — hotspot and PPPoE legacy use.
5. Choose the **Time Policy** for Hotspot packages:
   - **Fixed Validity (Wall-clock)** uses the **Billing Cycle** and **Duration (Hours)** fields.
   - **Metered Package (Cumulative Connected Time)** uses **Connected Quota (Hours)** and **Hard Validity (Hours)** instead. For example, enter `1.5` for 1 hour 30 minutes of connected time. Hard validity can be up to 24 hours from activation. This option is not currently enabled for customer use.
6. Set the **Status** to **Inactive** for a metered package until customer sales are enabled. For other packages, choose **Active** when ready to sell or **Inactive** to hide it.
7. Set **Number of Shared Users** if one account may be used on several devices at the same time. Metered packages allow one connected device at a time.
8. Enter the **Download Speed (Mbps)** and **Upload Speed (Mbps)**.
9. Enter the **Price (KES)**.
10. Optionally enter an **FUP Data Cap (MB)**. For a metered package, this is a combined upload-and-download allowance; leave it blank or zero for no data cap. Usage updates periodically, so do not promise an exact stop point until the feature has been tested on your network.
11. Optionally enter a **MikroTik rate limit**, for example `5M/10M` for 5 Mbps upload and 10 Mbps download.
12. For PPPoE or Both, you may set a **PPPoE Default Password**.
13. Choose visibility:
    - **Show on Hotspot Portal** — customers can see and buy it at the portal.
    - **Public Catalog** — the package can appear in public package listings.
    - **Featured Badge** — highlight it as a featured offer.
14. Select **Create Package**.

## Package Fields Explained

| Field | What it controls |
|---|---|
| Access Category | Which service type can use the package. |
| Status | Whether the package is available for new sales. |
| Shared Users | Maximum simultaneous devices allowed on one account. |
| Time Policy | Whether Hotspot validity is fixed from activation or connected time is metered across sessions. |
| Connected Quota | For a metered package, the intended total connected time available across sessions. |
| Hard Validity | For a metered package, the deadline from activation; when enabled, the package should end at this time even if connected quota remains. |
| Speeds | The expected download and upload rate. |
| Price | What the customer pays in KES. |
| Billing Cycle and Duration | Fixed-validity package timing. Metered packages use Connected Quota and Hard Validity instead. |
| FUP Cap | Optional data limit. For metered packages, the total includes upload and download data; accounting delays may cause overshoot. |
| MikroTik Rate Limit | The rate limit sent to supported network equipment. |
| Hotspot visibility | Whether the package appears on the customer portal. |
| Public/Featured | Catalogue and promotion settings. |

## Edit a Package

Open **Packages**, find the package, and select the edit action. You can change the name, price, speeds, validity, visibility, or status.

Before changing a package that customers already use:

- decide whether existing subscribers keep the old terms or move to the new terms;
- tell affected customers if the price or speed changes;
- check whether a new package would be safer than changing a live one;
- confirm that the package still matches your network limits.

If you need to stop selling a package but keep it for existing customers, set it to **Inactive** instead of deleting it. Inactive packages are hidden from new sales but remain available for reporting and existing accounts.

## Delete a Package

Delete only a package created by mistake or one that has never been used. A package linked to subscribers, vouchers, or invoices may be needed for history. When in doubt, make it inactive.

## Check Your Work

After saving:

1. Confirm the package appears in the correct filter.
2. Check the price, speed, and duration.
3. Create a test subscriber or voucher and confirm the package is available.
4. For hotspot packages, open the portal preview and confirm the package appears as intended.
5. Make one test connection before advertising a package. Do not advertise a metered package until your administrator confirms it is enabled and tested on your network.

## Common Problems

| Problem | What to check |
|---|---|
| Package does not appear when adding a subscriber | The access category does not match the subscriber’s service type, or the package is inactive. |
| Package is missing from the hotspot portal | **Show on Hotspot Portal** is off, the package is inactive, or the portal is in preview mode. |
| Metered package cannot be purchased or redeemed | Metered Hotspot sales and activation are not currently enabled. Keep the package inactive and ask your administrator to confirm release readiness. |
| Wrong price shown to customers | Edit the package price and check any featured or public catalogue settings. |
| Customer gets the wrong speed | Confirm the speed fields and MikroTik rate limit. Then check the subscriber’s assigned package and router. |
| Voucher cannot be generated | The package is not an active hotspot package. |

## Related Guides

- [Manage Subscribers](managing-subscribers.md)
- [Cumulative (Connected-Time) Hotspot Packages](cumulative-hotspot-packages.md)
- [Create and Manage Vouchers](creating-and-managing-vouchers.md)
- [Set Up Hotspot Sites and the Portal](setting-up-hotspot-sites-and-portal.md)
- [Adding Your First Router (MikroTik)](adding-your-first-router.md)
