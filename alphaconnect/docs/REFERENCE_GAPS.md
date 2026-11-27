# Reference Gaps

This file records known documentation limitations from the organization pass. The task was to relocate and index existing Markdown, not to re-audit every claim against the Laravel application.

## Verification Gaps

- The moved technical documents have not all been checked against current routes, controllers, models, migrations, tests, and configuration. Their location in `docs/technical/` does not mean they are verified.
- Planning prompts, research, and roadmaps are identified separately under `docs/technical/09-working-notes/` and `docs/technical/08-decisions/`; proposed functionality in them remains unverified until implementation evidence is checked.
- The historical reviews in `docs/technical/06-operations/reviews/` need a fresh status assessment before their findings are treated as open or resolved.

## Known Content Conflicts to Reconcile

- Payment activation documents describe both queued/asynchronous activation and inline/fast-path activation. Confirm the current callback processor, job dispatch, and scheduler behavior before consolidating the narrative.
- The root documents make strong security and production-readiness claims at different points in time. Re-validate these against current code and tests; do not infer fixes from a later-dated note alone.
- Some documents contain absolute local file links, examples, or external reference links. These were not comprehensively normalized during relocation.
- The SMS lifecycle note previously cited `app/Models/SmsApiKey.php`, which is not present in the current source tree. Its credential resolution is linked to `SmsSendService`; confirm whether the schema has or needs a dedicated model reference during a future code audit.

## Missing or Unorganized Topics

- No verified, dedicated technical reference has yet been organized for PPPoE, billing and invoicing, authentication and permissions, database relationships, API endpoints, M-Pesa callbacks, FreeRADIUS, or MikroTik administration as separate modules.
- Product guidance currently includes only the analytics explainer. User guides for getting started, subscriber management, billing, hotspot purchases, vouchers, and support remain to be written or sourced from existing in-app help and reviewed.
- In-app documentation under `resources/js/Pages/Docs/` remains application content and was intentionally not moved into this repository documentation tree.

## Recommended Follow-up

1. Verify technical pages against the owning implementation and tests, then label each IMPLEMENTED, PARTIALLY IMPLEMENTED, PLANNED, or UNVERIFIED.
2. Reconcile the payment activation sequence and security-review findings with current behavior.
3. Build product guides separately from technical references, using the user-facing interface and workflows as evidence.
4. Normalize source references and internal links as each page is verified.
