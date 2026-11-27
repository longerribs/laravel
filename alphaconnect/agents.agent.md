# ALPHACONNECT Documentation Standards

These standards apply to Markdown documentation under `/docs`. The application code is the source of truth for implementation behavior. Keep product guidance for end users separate from internal technical documentation.

## Formatting

- Use descriptive headings and a logical heading hierarchy.
- Use bold for important concepts and critical rules; avoid emphasizing every term.
- Use underlining sparingly for exceptional emphasis.
- Use italics for definitions and secondary notes.
- Use inline code for file paths, classes, methods, database fields, commands, and configuration variable names.
- Use language-tagged code fences for examples that benefit from syntax highlighting.
- Use tables for structured comparisons and references; use numbered lists for sequential procedures.
- Keep paragraphs concise and link related documentation pages with relative links.

## Callouts

Use VitePress-supported containers consistently:

```md
::: info NOTE
Additional technical information.
:::

::: tip RECOMMENDED
Recommended implementation approach.
:::

::: warning WARNING
Potential operational risks.
:::

::: danger SECURITY
Security-sensitive information. Never include secrets or live customer data.
:::

::: deprecated DEPRECATED
Outdated behavior or guidance; include its replacement or removal context.
:::
```

## Diagrams

Use Mermaid where it clarifies system architecture, data flow, database relationships, integrations, network operations, or business workflows. Keep diagrams focused and consistent with the implementation.

## Accuracy and Structure

- Preserve the existing documentation structure and do not invent routes, tables, integrations, or behavior.
- Label functionality IMPLEMENTED, PARTIALLY IMPLEMENTED, PLANNED, or UNVERIFIED where status matters.
- Distinguish proposals and historical reviews from current behavior.
- Identify source files and tests for technical claims.
- Never include passwords, API keys, tokens, `.env` values, or production customer data.
- Update the relevant index when adding documentation and verify internal links and the VitePress build.

## VitePress

- Use Markdown and supported VitePress features, including the configured callout containers and Mermaid diagrams.
- New Markdown files are automatically added to the categorized sidebar based on their location under `docs/product` or `docs/technical`.
- Keep product documentation suitable for a public end-user audience; do not expose internal technical pages as product guides.
- Run `npm run docs:build` after documentation-site changes.
