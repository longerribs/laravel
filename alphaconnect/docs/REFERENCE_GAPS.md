# Reference Gaps

This file records known documentation limitations. Product guides are written from the current user-facing interface and workflows; technical references still need verification against the application.

## Verification Gaps

- The moved technical documents have not all been checked against current routes, controllers, models, migrations, tests, and configuration. Their location in `docs/technical/` does not mean they are verified.
- The hotspot cumulative metering architecture page describes the current Laravel authorization/accounting path, but the deployed FreeRADIUS request/reply mapping, `Class` persistence in `radacct.class`, RouterOS attribute enforcement, and atomic session-removal behavior remain unverified. It is not a deployment runbook.
- `HotspotLiveAuthorizationTest` writes directly to the configured `radius.radacct` connection. Its RADIUS connection must be explicitly isolated from customer/production data, and the fixture needs cleanup.
- Planning prompts, research, and roadmaps are identified separately under `docs/technical/09-working-notes/` and `docs/technical/08-decisions/`; proposed functionality in them remains unverified until implementation evidence is checked.
- The historical reviews in `docs/technical/06-operations/reviews/` need a fresh status assessment before their findings are treated as open or resolved.

## Known Content Conflicts to Reconcile

- Payment activation documents describe both queued/asynchronous activation and inline/fast-path activation. Confirm the current callback processor, job dispatch, and scheduler behavior before consolidating the narrative.
- The root documents make strong security and production-readiness claims at different points in time. Re-validate these against current code and tests; do not infer fixes from a later-dated note alone.
- Some documents contain absolute local file links, examples, or external reference links. These were not comprehensively normalized during relocation.
- The SMS lifecycle note previously cited `app/Models/SmsApiKey.php`, which is not present in the current source tree. Its credential resolution is linked to `SmsSendService`; confirm whether the schema has or needs a dedicated model reference during a future code audit.

## Missing or Unorganized Technical Topics

- No verified, dedicated operational reference has yet been organized for PPPoE, billing and invoicing, authentication and permissions, database relationships, API endpoints, M-Pesa callbacks, FreeRADIUS, or MikroTik administration as separate modules. The hotspot cumulative metering architecture page is a code-path and release-gate reference, not a FreeRADIUS/RouterOS setup guide.
- In-app documentation under `resources/js/Pages/Docs/` remains application content and was intentionally not moved into this repository documentation tree.

## Product Guide Coverage

The product guides now cover the main workflows visible in the current interface:

- onboarding, workspace creation, sign-in, trial, and onboarding troubleshooting;
- subscribers, packages, vouchers, leads, support tickets, and technicians;
- hotspot themes, hotspot sites, portal preview, active sessions, and equipment inventory;
- platform billing, platform invoices, subscriber payments, expenses, insights, and retention.

The following user-facing topics still need deeper review or dedicated guides:

- staff roles, permissions, and account invitations beyond the single owner account created at registration;
- detailed payment-provider setup and reconciliation procedures for finance administrators;
- advanced MikroTik, RADIUS, and IP/MAC binding procedures, which should be owned by network administrators;
- end-customer self-service flows beyond the hotspot portal and voucher redemption;
- platform invoice exports, credit notes, and other finance edge cases if those actions are added to the interface.

These are documentation coverage gaps, not proof that a feature is missing from the product.

## Recommended Follow-up

1. Verify technical pages against the owning implementation and tests, then label each IMPLEMENTED, PARTIALLY IMPLEMENTED, PLANNED, or UNVERIFIED.
2. Reconcile the payment activation sequence and security-review findings with current behavior.
3. Review product guides against each new interface release so labels and workflows stay accurate.
4. Normalize source references and internal links as each page is verified.
