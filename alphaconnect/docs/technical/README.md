# Technical Documentation

Audience: developers and system administrators. These pages describe implementation or operational concerns. The source code and migrations remain authoritative; older pages have not all been re-verified as part of this organization-only task.

## Overview

- [Product and platform context](01-overview/PRODUCT.md)

## Architecture

- [System architecture and integration guide](02-architecture/updated%20architecture.md)
- [Roles and data flow](02-architecture/Roles%20and%20Data%20Flow.md)
- [Hotspot connection sequence](02-architecture/hotspot%20sequence.md)
- [Hotspot mental model](02-architecture/hotspotmentalmodel.md)
- [Payment activation and RouterOS connection](02-architecture/Payment%20Activation%20and%20RouterOS%20Connection%20Architecture.md)
- [Post-callback connection logic](02-architecture/connectionlogic.md)
- [Portal flow](02-architecture/portal%20flow.md)
- [Session and payment data flow](02-architecture/What%20is%20passed%20in%20session%20and%20pay.md)

## Modules

- [AI assistant quota and message retention](03-modules/ai-assistant.md)

### Analytics

- [Analytics overview](03-modules/analytics/analytics.md)
- [Calculation and benchmark notes](03-modules/analytics/ANALYTICS_CALCULATION_AND_INDUSTRY_BENCHMARK.md)
- [Analytics research](03-modules/analytics/analticsresearch.md)
- [Analytics remediation plan](03-modules/analytics/ANALYTICS_REMEDIATION_PLAN.md)

### Hotspot

- [MikroTik Hotspot servlet pages](03-modules/hotspot/HotSpot%20servlet%20pages.md)

### Messaging

- [SMS lifecycle](03-modules/messaging/AlphaConnect_SMS_Lifecycle.md)

## Operations and Reviews

- [Console command reference](06-operations/console-commands.md)
- [Learning and local setup notes](06-operations/learning_pathway.md)
- [Hotspot bundle deployment](06-operations/Deploy%20Hotspot%20Bundle.md)
- [Implementation reviews](06-operations/reviews/README.md)
- [Security audit report](06-operations/security/security%20audit%20report.md)

## Documentation Website

VitePress publishes Markdown pages under the full `docs/` tree. Product guides and internal technical references remain separate sections in the site navigation. New Markdown files are added to their matching sidebar section automatically.

- Start the local site: `npm run docs:dev`
- Build static files: `npm run docs:build`
- Preview the build: `npm run docs:preview`

## Decisions and Roadmap

- [Implementation roadmap](08-decisions/roadmap_next_steps.md)
- [ShadCN-Vue adoption plan](08-decisions/shadcn-vue-adoption-plan.md)

## Working Notes and Proposals

These are prompts, research, design explorations, or proposed work, not authoritative descriptions of shipped behavior.

- [Working notes and proposal index](09-working-notes/README.md)

## Related

- [Product documentation](../product/README.md)
- [Reference gaps](../REFERENCE_GAPS.md)
