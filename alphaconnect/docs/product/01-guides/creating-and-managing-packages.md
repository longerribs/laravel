# Create and Manage Packages

A package describes what a customer buys: the connection type, speed, price, validity period, and data limit. Subscriber accounts and hotspot vouchers use packages, so create packages before adding customers.

## Before You Create a Package

Decide:

- whether the package is for **Hotspot**, **PPPoE**, **Smart TV**, or **Both**;
- the download and upload speeds in Mbps;
- the price in Kenyan shillings;
- how long access lasts;
- whether there is a data cap;
- whether the package should appear on the hotspot portal.

Use clear names that staff and customers can understand, such as “Home 10 Mbps Monthly,” “Hotspot 1 Day,” or “Weekend 5 Mbps.”

## Create a Package

1. Open **Packages**.
2. Select **Create Package**.
3. Enter a **Package Name**.
4. Choose the **Access Category**:
   - **Hotspot** — captive portal or voucher access.
   - **Smart TV** — streaming-device access.
   - **PPPoE** — home fiber or fixed-line broadband.
   - **Both** — hotspot and PPPoE legacy use.
5. Set the **Status** to **Active** when the package is ready to sell, or **Inactive** to hide it.
6. Set **Number of Shared Users** if one account may be used on several devices at the same time.
7. Enter the **Download Speed (Mbps)** and **Upload Speed (Mbps)**.
8. Enter the **Price (KES)**.
9. Choose a **Billing Cycle**: hourly, daily, weekly, monthly, or custom.
10. Enter the **Duration (Hours)**. The form shows a readable duration preview.
11. Optionally enter an **FUP Data Cap (MB)**. Leave it blank or zero for unlimited data.
12. Optionally enter a **MikroTik rate limit**, for example `5M/10M` for 5 Mbps upload and 10 Mbps download.
13. For PPPoE or Both, you may set a **PPPoE Default Password**.
14. Choose visibility:
    - **Show on Hotspot Portal** — customers can see and buy it at the portal.
    - **Public Catalog** — the package can appear in public package listings.
    - **Featured Badge** — highlight it as a featured offer.
15. Select **Create Package**.

## Package Fields Explained

| Field | What it controls |
|---|---|
| Access Category | Which service type can use the package. |
| Status | Whether the package is available for new sales. |
| Shared Users | Maximum simultaneous devices allowed on one account. |
| Speeds | The expected download and upload rate. |
| Price | What the customer pays in KES. |
| Billing Cycle | The normal renewal period. |
| Duration | The exact access period in hours. |
| FUP Cap | Optional data limit before the fair-use policy applies. |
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
5. Make one test connection before advertising the offer.

## Common Problems

| Problem | What to check |
|---|---|
| Package does not appear when adding a subscriber | The access category does not match the subscriber’s service type, or the package is inactive. |
| Package is missing from the hotspot portal | **Show on Hotspot Portal** is off, the package is inactive, or the portal is in preview mode. |
| Wrong price shown to customers | Edit the package price and check any featured or public catalogue settings. |
| Customer gets the wrong speed | Confirm the speed fields and MikroTik rate limit. Then check the subscriber’s assigned package and router. |
| Voucher cannot be generated | The package is not an active hotspot package. |

## Related Guides

- [Manage Subscribers](managing-subscribers.md)
- [Create and Manage Vouchers](creating-and-managing-vouchers.md)
- [Set Up Hotspot Sites and the Portal](setting-up-hotspot-sites-and-portal.md)
- [Adding Your First Router (MikroTik)](adding-your-first-router.md)
