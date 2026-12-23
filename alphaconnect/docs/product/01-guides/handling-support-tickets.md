# Handle Support Tickets

Use **Support Tickets** to track customer problems from the first report to resolution. Each ticket keeps the customer, issue, priority, category, assigned technician, and conversation together.

## Open the Ticket Area

Select **Support Tickets** from the sidebar. The page has two views:

- **Inbox** — the working list of tickets.
- **Analytics** — counts and trends for open, in-progress, urgent, and resolved tickets.

The top cards show current workload. Use them to see whether urgent issues or unassigned tickets need attention.

## Create a Ticket

1. Select **New Ticket**.
2. Optionally choose a **Common Issue Preset** to fill in a typical subject.
3. Enter a clear **Subject**, such as “No internet since morning.”
4. Select the **Subscriber** if the issue belongs to a known customer. You may also choose **Walk-in / Anonymous Subscriber**.
5. Enter the **Description / Customer Statement**. Include when the problem started and what the customer has already tried.
6. Under **Triage & Assignment**, choose:
   - an **Assignee (Technician)**;
   - a **Category**;
   - a **Priority Level**.
7. Decide whether to send SMS notifications:
   - **SMS the customer** with the ticket number and assignment details;
   - **SMS the assigned technician** with the ticket summary and customer contact.
8. Select **Create ticket**.

Only active technicians can be assigned. If the right person is missing, add them under **Settings → Support Staff** first.

## Categories

The available categories are:

- Connectivity
- Billing
- Equipment
- Installation
- Hotspot
- PPPoE
- Voucher
- Other

Choose the category that best describes the work, not the customer’s mood. A voucher that will not redeem belongs under Voucher, while a slow connection belongs under Connectivity or PPPoE.

## Priorities

| Priority | Use when |
|---|---|
| **Low** | A minor request or question that can wait. |
| **Normal** | A standard issue with a workaround or limited impact. |
| **High** | Service is affected for one customer or a small group. |
| **Urgent** | Many customers are affected, a business customer is down, or safety/security is involved. |

Use urgent sparingly. If everything is urgent, the team cannot tell what to handle first.

## Work a Ticket

Open a ticket to see the customer details, description, assignment, status, priority, category, and replies.

A useful workflow:

1. Read the description and check the subscriber profile.
2. Confirm the issue and priority.
3. Assign the right technician.
4. Add a reply describing what was checked or what happens next.
5. Update the status as work progresses.
6. Record the resolution before closing.

### Status meanings

| Status | Meaning |
|---|---|
| **Open** | Reported and waiting for work to start. |
| **In Progress** | Someone is actively working on it. |
| **Waiting** | Waiting for the customer, a part, a vendor, or another team. |
| **Resolved** | The issue has been fixed. |
| **Closed** | No further work is needed. |

Use **Waiting** instead of leaving a ticket in progress when you are blocked. That makes the real workload visible.

## Assign or Reassign

Use the assigned-technician control on the ticket row or detail view. When you assign a technician, the customer and technician may receive SMS alerts if those options are enabled. Check the SMS wallet before relying on automatic messages.

## Reply to the Customer

Use the reply area to add an update. Write in plain language and avoid internal jargon. Do not include passwords, API keys, or private network secrets in a customer reply.

A good reply says:

- what you found;
- what you changed;
- what the customer should do next;
- when you will follow up, if needed.

## Delete a Ticket

Delete only duplicate or mistaken tickets. Deleting removes the record and its history. For a completed issue, use **Resolved** or **Closed** instead so the history remains available for reports.

## Ticket Quality Checklist

- The subject describes the problem, not just “Help.”
- The subscriber is linked when known.
- The description includes the start time and symptoms.
- The category and priority are realistic.
- A technician is assigned.
- The resolution is written before closing.
- The customer knows the next step.

## Related Guides

- [Manage Technicians](managing-technicians.md)
- [Manage Subscribers](managing-subscribers.md)
- [Send SMS to Subscribers](sending-sms-to-subscribers.md)
- [Monitor Active Sessions](monitoring-active-sessions.md)
