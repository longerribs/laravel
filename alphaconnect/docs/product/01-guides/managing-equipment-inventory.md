# Manage Equipment Inventory

Use **Equipment Inventory** to track the hardware your ISP owns or issues: routers, modems, ONTs, CPEs, switches, cable runs, access points, and other equipment.

The inventory is a record-keeping tool. Adding an item does not configure it on the network.

## Open the Inventory

Select **Equipment Inventory** from the sidebar. The top cards show counts by status, including available equipment. The table lists each item with its type, status, brand and model, serial number or MAC address, and assignment details.

## Add Equipment

1. Select **Add Equipment**.
2. Enter an **Item Name**, for example “MikroTik hAP ax3 — Store 1.”
3. Choose the **Type**:
   - Router / NAS (MikroTik)
   - Modem
   - ONT (Fiber Terminal)
   - CPE (Customer Premises)
   - Network Switch
   - Cable Run
   - Wi-Fi Access Point
   - Other
4. Choose the **Status**:
   - **Available** — in stock and ready to use.
   - **Deployed** — issued to a customer or site.
   - **Faulty** — needs repair or replacement.
   - **Retired** — no longer in service.
5. Enter the **Brand** and **Model**.
6. Enter the **Serial Number** and **MAC Address** where available.
7. Optionally assign the item to a **Subscriber**.
8. Optionally assign it to a **NAS / Router**.
9. Enter the **Location / PoP**, for example “Site A — Eastlands PoP.”
10. Save.

## Keep Records Accurate

Update the item when it moves:

- change **Available** to **Deployed** when issued;
- record the subscriber or router it is assigned to;
- change to **Faulty** when it fails;
- change to **Retired** when it is disposed of or no longer usable;
- clear the subscriber assignment when equipment is returned.

Accurate status matters during installation and support. A technician may rely on the inventory to decide whether a replacement unit is available.

## Use the Inventory During Support

When a customer reports a device problem:

1. Search the inventory for the subscriber or serial number.
2. Confirm the device type, brand, model, and status.
3. Check whether the device is assigned to the correct subscriber and router.
4. If the device is faulty, update the status and arrange a replacement.
5. Record the change in the subscriber’s notes or the support ticket.

## Edit or Remove an Item

Use edit to correct details or change status. Delete only an item that was entered by mistake. For equipment that is no longer used, set the status to **Retired** so the history remains.

## Suggested Naming

A consistent name makes searching easier:

- `MikroTik hAP ax3 — Store 1`
- `ONT — Customer 1042`
- `Switch 24-port — PoP West`
- `CPE — Installation Team A`

Include the location or assignment in the name only when it is stable. Otherwise, use the location and assignment fields.

## Common Problems

| Problem | What to check |
|---|---|
| Cannot find an item | Search by name, serial number, MAC address, or subscriber. Check the status filter. |
| Item is marked available but is with a customer | Update the status to **Deployed** and assign the subscriber. |
| Wrong subscriber assigned | Edit the item and correct the assignment. |
| Duplicate equipment records | Search by serial number before adding. Keep one record and retire or delete the duplicate. |
| Status counts look wrong | Refresh the page after changes. Confirm each item has the correct status. |

## Related Guides

- [Adding Your First Router (MikroTik)](adding-your-first-router.md)
- [Manage Subscribers](managing-subscribers.md)
- [Handle Support Tickets](handling-support-tickets.md)
- [Manage Technicians](managing-technicians.md)
