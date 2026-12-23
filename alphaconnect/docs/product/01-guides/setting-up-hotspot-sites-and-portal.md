# Set Up Hotspot Sites and the Portal

A hotspot site connects a venue, a router, and a customer portal. The portal is the page a Wi-Fi customer sees before getting internet access. It can show your brand, packages, vouchers, support details, and payment options.

## The Hotspot Areas

| Area | Use it for |
|---|---|
| **Hotspot Themes** | Colours, welcome text, footer text, and contact details for the portal. |
| **Hotspot Sites** | Venue details, router assignment, portal address, and portal mode. |
| **Captive Portal** | Open the portal preview. |
| **Active Sessions** | See who is connected and disconnect sessions. |

## Create or Edit a Theme

1. Open **Hotspot Themes**.
2. Select a theme to edit, or create a new one.
3. Set the **Primary colour** and **Secondary colour**.
4. Enter the **Contact phone** customers should call for help.
5. Write a short **Welcome text**.
6. Write the **Footer text**, such as your business name or a policy note.
7. Save the theme.
8. Select **Preview** to see the result.

Keep the welcome message short. Customers read it on a phone before they have internet access.

A new workspace receives a default theme. You can use it as a starting point instead of creating one from scratch.

## Create a Hotspot Site

1. Open **Hotspot Sites**.
2. Select **New Hotspot Site**.
3. On the **General & Hardware** tab, enter:
   - **Site / Venue Name** — a name staff will recognise.
   - **Site Code (Unique)** — a short unique code for the venue.
   - **Assigned MikroTik Router** — the router that serves the site.
   - **Active Theme** — the portal design to use.
   - **RouterOS HotSpot Server Name** — must match the hotspot server on the router.
   - **Public Portal FQDN / URL** — the public address used in the router bundle.
   - **Site Status** — active or inactive as appropriate.
4. Open the **Branding & Portal Settings** tab and enter:
   - **Venue Brand Name**;
   - **Support Phone / Help Contact**;
   - **Portal Mode**;
   - optional **Custom CSS** for advanced branding.
5. Select **Create Site**.

### Portal modes

| Mode | Use it for |
|---|---|
| **Live** | Real customer access with M-Pesa STK payments and voucher authentication. |
| **Static** | A fixed portal page without the full live payment and voucher flow. |
| **Preview / Sandbox** | Testing the portal without treating it as a live customer site. |

Do not switch a site to **Live** until the router, packages, payment setup, and support contact have been tested.

## Download the Router Bundle

Each site row offers a **Bundle** download. The bundle contains the files needed to connect the portal to the router. Give it to the network administrator who manages the MikroTik device. Do not edit the bundle unless you understand RouterOS hotspot configuration.

## Cumulative Packages on the Portal

When a cumulative package is visible on the portal, its card shows the **Connected** time allowance and the hard-validity window (for example, connected minutes and hours to use after activation) instead of a fixed duration. When cumulative sales are disabled, keep such packages inactive and not advertised; the portal fields are present, but customer purchase and activation are not yet enabled.

## Check the Portal

1. Open **Hotspot Sites**.
2. Use the public portal link for the site, or open **Captive Portal** from the sidebar.
3. Confirm that:
   - the business name is correct;
   - the welcome text is readable on a phone;
   - the right packages appear;
   - prices and validity are correct;
   - the support phone is correct;
   - the page works without staff being signed in.
4. Test a voucher or a test payment only when your payment setup is ready.

The starter site in a new workspace is inactive and intended for preview. It is not a live venue.

## Edit a Site

Use **Edit** to change the venue name, router, theme, portal address, branding, support phone, or portal mode. If you change the router, confirm that the RouterOS hotspot server name still matches. If you change the public URL, download and apply the router bundle again.

## Delete a Site

Deleting a site unlinks the router and removes the venue configuration. Do this only when the venue is permanently closed or the site was created by mistake. Before deleting:

- confirm no customers are relying on the portal;
- check active sessions;
- make sure another site does not share the same portal address;
- tell the network administrator.

## Common Problems

| Problem | What to check |
|---|---|
| Portal shows the wrong business name | Check the theme, site brand name, and public URL. |
| Packages are missing | The packages may be inactive or not marked **Show on Hotspot Portal**, or cumulative packages may be withheld while cumulative sales are disabled. |
| Cumulative package cannot be bought | Cumulative sales and activation are not currently enabled. Keep the package inactive and ask your administrator. |
| Customers cannot pay | The portal may be in preview/static mode, or the payment setup may not be complete. |
| Vouchers do not work | Check the voucher’s package, status, expiry, and router binding. |
| Router is not linked | Assign the router to the site and confirm it is online. |
| Bundle does not work | Confirm the hotspot server name and public URL match the router configuration. |

## Related Guides

- [Create and Manage Packages](creating-and-managing-packages.md)
- [Cumulative (Connected-Time) Hotspot Packages](cumulative-hotspot-packages.md)
- [Create and Manage Vouchers](creating-and-managing-vouchers.md)
- [Monitor Active Sessions](monitoring-active-sessions.md)
- [Adding Your First Router (MikroTik)](adding-your-first-router.md)
- [Router Health and Telemetry](router-health-and-telemetry.md)
