# ALPHACONNECT Documentation

Repository documentation is split by audience so internal implementation details do not get mixed with end-user guidance.

## Documentation Website

Browse the rendered knowledge base at the local development URL after starting it with `npm run docs:dev`. Build the static site with `npm run docs:build` or preview the production build with `npm run docs:preview`.

The VitePress homepage is [`index.md`](index.md); the site automatically adds Markdown pages under the product and technical sections to the sidebar.

## Technical Documentation

For developers and system administrators. Covers application architecture, integrations, operational procedures, and implementation notes. Some existing pages are historical reviews or proposals; their placement does not mean every claim has been re-verified.

[Open the technical documentation index](technical/README.md)

### Key Technical Areas

- **AI Agent System** — Autonomous agent loop with 40+ tools for ISP operations ([technical/08-decisions/elara-tool-calling-r1-r4-plan.md](technical/08-decisions/elara-tool-calling-r1-r4-plan.md))
- **Architecture Decisions** — Elara chat cache privacy, SMS top-up security, roadmap next steps ([technical/08-decisions/README.md](technical/08-decisions/README.md))
- **PPPoE & Hotspot Operations** — Provisioning, suspension, reactivation, deprovisioning jobs
- **AI Services** — Gemini provider, metered billing, prompt building, chat service

## Product Documentation

For ISP administrators and subscribers. Use these guides to understand product workflows without needing to know how the software is built.

[Open the product documentation index](product/README.md)

### New Product Guides

- **Using Elara AI** — AI-powered ISP management assistant ([product/01-guides/using-elara-ai.md](product/01-guides/using-elara-ai.md))

## Reference Gaps

[See documentation gaps and verification notes](REFERENCE_GAPS.md)

## Source of Truth

The current application code is authoritative for implementation behavior. Treat plans, prompts, research, and audit reports as historical or proposed until checked against current code. Never use these documents as evidence that planned behavior is implemented.

## Recent Major Changes (v2026.12)

- **AI Agent Framework**: Complete tool-calling system with `AgentLoop`, `ToolRegistry`, and 40+ read/write tools for billing, PPPoE, hotspot, SMS, router management, and subscriber operations
- **AI Providers**: Added `GeminiProvider` with streaming support and `AiMeteredBillingService` for usage-based billing
- **PPPoE Jobs**: Enhanced provisioning, suspension, reactivation, and deprovisioning workflows
- **Hotspot Vouchers**: New provisioning job and audience service
- **Elara Chat Widget**: Updated Vue component with improved UX
- **Test Coverage**: Comprehensive tests for AI tools, tenant isolation, and tool calling
- **Documentation**: New architecture decisions, tool-calling plans, and product guides
