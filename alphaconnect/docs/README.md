# ALPHACONNECT Documentation

Repository documentation is split by audience so internal implementation details do not get mixed with end-user guidance.

## Documentation Website

Browse the rendered knowledge base at the local development URL after starting it with `npm run docs:dev`. Build the static site with `npm run docs:build` or preview the production build with `npm run docs:preview`.

The VitePress homepage is [`index.md`](index.md); the site automatically adds Markdown pages under the product and technical sections to the sidebar.

## Technical Documentation

For developers and system administrators. Covers application architecture, integrations, operational procedures, and implementation notes. Some existing pages are historical reviews or proposals; their placement does not mean every claim has been re-verified.

[Open the technical documentation index](technical/README.md)

## Product Documentation

For ISP administrators and subscribers. Use these guides to understand product workflows without needing to know how the software is built.

[Open the product documentation index](product/README.md)

## Reference Gaps

[See documentation gaps and verification notes](REFERENCE_GAPS.md)

## Source of Truth

The current application code is authoritative for implementation behavior. Treat plans, prompts, research, and audit reports as historical or proposed until checked against current code. Never use these documents as evidence that planned behavior is implemented.
