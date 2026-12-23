# Manage Technicians

Technicians are the field or support staff who can be assigned to tickets. A technician record stores a name, phone number, status, and optional notes. It is not a separate login account.

## Open Support Staff Management

1. Open **Settings** (workspace owners and admins have Settings access).
2. Select the **Support Staff** tab. It is the default view under `/settings`.

The top cards show total technicians, active support staff, and inactive staff. Use the search and status filters to find a person.

If you see a permission message, ask the workspace owner or admin to manage technicians for you.

## Add a Technician

1. Select **Register Technician**.
2. Enter the technician’s **Full Name**.
3. Enter a **Phone Number** in Kenyan format, such as `0712345678`, `0112345678`, or `+254712345678`.
4. Choose the **Status**:
   - **Active** — can be assigned to tickets.
   - **Inactive** — kept on record but not assignable.
5. Optionally add **Specialization / Notes**, such as “Fiber splice specialist” or “Nairobi West coverage.”
6. Select **Save Technician**.

The phone number is normalised for SMS notifications. Make sure it is correct if the technician should receive ticket alerts.

## Edit a Technician

Open the technician record and select edit. You can update the name, phone number, status, or notes. Set the technician to **Inactive** when they leave the team or should no longer receive assignments. Keeping the record inactive preserves the ticket history that references them.

## How Technicians Are Used

Technicians appear in the **Assignee (Technician)** list when creating a ticket. Only active technicians are available for new assignments.

When a ticket is assigned, the technician may receive an SMS with the ticket summary and customer contact details if that option is selected. The customer may also receive the ticket number and technician contact details.

Technician SMS messages use the workspace SMS wallet. Check the balance and notification settings before relying on automatic alerts.

## Technicians Are Not Login Users

Adding a technician does not create a sign-in account. Technicians do not automatically get access to the dashboard, subscriber data, or payment information.

If staff need to sign in, the workspace owner should follow the account-access process for your business. Never share the owner password as a way to give a technician access.

## Delete a Technician

Delete a technician only when the record was created by mistake. If the person has left, set the status to **Inactive** instead. Ticket history and reports may still refer to the technician’s name.

## Suggested Notes Format

Good notes help dispatchers choose the right person:

- “Fiber installation and splicing — Nairobi West.”
- “Hotspot and MikroTik support — Kisumu.”
- “Customer billing calls — weekday mornings.”
- “On leave until 15 March.”

Avoid putting passwords, API keys, or private customer information in technician notes.

## Related Guides

- [Handle Support Tickets](handling-support-tickets.md)
- [Send SMS to Subscribers](sending-sms-to-subscribers.md)
- [Manage Subscribers](managing-subscribers.md)
