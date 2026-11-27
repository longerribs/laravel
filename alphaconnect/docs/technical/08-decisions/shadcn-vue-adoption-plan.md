# ShadCN-Vue Adoption Plan for ALPHACONNECT

## Summary

ALPHACONNECT should adopt ShadCN-Vue selectively as an accessible primitive layer for future complex interactions, not as a blanket replacement for the existing UI. The codebase already has reusable components such as `Modal`, `Sidepanel`, buttons, inputs, badges, pagination, tables, theme controls, and a domain-oriented authenticated layout. The first implementation phase should establish compatibility and a small pilot in one new or materially changing workflow, then measure whether the result improves consistency, accessibility, or maintenance before expanding into billing, subscribers, network, hotspot, and SaaS administration.

## Current Baseline

- Stack: Laravel, Inertia v2, Vue 3, Vite, and Tailwind CSS.
- Existing UI layer: `resources/js/Components` and `resources/js/Layouts`.
- Existing reusable interactions include `Modal.vue`, `Sidepanel.vue`, `Dropdown.vue`, `PrimaryButton.vue`, `SecondaryButton.vue`, `TextInput.vue`, `StatusBadge.vue`, `Paginate.vue`, and domain components for PPPoE and payments.
- Existing visual system includes CSS custom properties for brand, surface, border, status, typography, radius, dark/light themes, and responsive layout behavior in `resources/css/app.css`.
- Existing icon dependency: `lucide-vue-next`.
- No ShadCN-Vue, Radix Vue, Reka UI, or `components/ui` implementation was found in the inspected manifests and source tree.
- The root application package is the relevant frontend package. The separate `frontend/package.json` is a small Vite package and should not receive the dependency unless its ownership is confirmed.

## Adoption Decision

Adopt ShadCN-Vue conditionally and incrementally.

The initial goal is not to make every existing component ShadCN-based. The goal is to provide a vetted option for interactions that are difficult to implement accessibly and are likely to recur, such as complex selects, command/search palettes, menus, popovers, and confirmation flows.

Do not replace the existing modal, sidepanel, buttons, cards, badges, or theme system during the initial adoption. Replacement would create two competing patterns and would not be justified without a concrete defect or measurable maintenance/accessibility benefit.

## First Implementation Decision

The Customers page was inspected as the proposed pilot. Its current search is a native text input and its protocol/status controls are native buttons with server-side Inertia filtering. The inspected surface does not currently demonstrate a complex interaction gap that justifies introducing ShadCN-Vue. The first implementation therefore keeps these controls native and adds a semantic label to the subscriber search field. ShadCN-Vue installation is deferred until a concrete complex interaction, such as an accessible combobox or command palette, is identified and passes the necessity gate.

```text
UI Decision: Customers directory search and filter controls
Need ShadCN-Vue? NO for the current implementation
Reason: The current controls are simple native interactions; introducing a library would duplicate working behavior without a demonstrated accessibility or maintenance benefit.
Existing alternative: Native input and buttons in Pages/Customers/Index.vue.
Action: Extend the existing implementation with an accessible search label; defer ShadCN-Vue.
Risk of unnecessary adoption: High
```

## Router/NAS Pilot Status

The Router/NAS management surface is now the first approved ShadCN-Vue pilot. A dedicated `RouterSiteCombobox` domain component wraps the Reka UI combobox primitive and is used only on the Router/NAS page. It provides keyboard-searchable selection of the current router results and drives the existing server-side search query; the Router/NAS form, status select, table, and Inertia routes remain on the existing ALPHACONNECT controls.

```text
UI Decision: Router/site searchable selector
Need ShadCN-Vue? YES, bounded pilot
Reason: Router selection is a reusable operational interaction that benefits from keyboard navigation, highlighted option handling, accessible labeling, and a future path to site/session/package selectors.
Existing alternative: Native text search and select controls remain available and continue to own server-side filtering.
Action: Add one Reka UI-backed domain wrapper at Components/Network/RouterSiteCombobox.vue; do not add Button, Card, Dialog, Input, Table, Toast, or Sheet primitives.
Risk of unnecessary adoption: Medium
```

## UI Decisions

### Existing buttons, badges, cards, and inputs

```text
UI Decision: Existing foundational controls
Need ShadCN-Vue? NO
Reason: Existing ALPHACONNECT components and theme tokens already provide the common behavior and visual language.
Existing alternative: PrimaryButton, SecondaryButton, TextInput, StatusBadge, and existing Tailwind/CSS patterns.
Action: Reuse; extend only when a concrete capability is missing.
Risk of unnecessary adoption: High
```

### Existing modal and sidepanel

```text
UI Decision: Modal and sidepanel behavior
Need ShadCN-Vue? MAYBE
Reason: These components already implement the application-specific presentation, but focus trapping, focus restoration, and lifecycle behavior should be audited before any replacement is considered.
Existing alternative: Modal.vue and Sidepanel.vue.
Action: Audit and extend existing components; defer replacement.
Risk of unnecessary adoption: High
```

### Complex reusable interaction pilot

```text
UI Decision: One complex reusable interaction in the next feature
Need ShadCN-Vue? MAYBE, then YES only after the audit
Reason: A command palette, accessible combobox, or structured dropdown may provide meaningful keyboard, focus, and state-management value if no existing component satisfies it.
Existing alternative: Existing Dropdown.vue or native Vue controls, depending on the selected pilot.
Action: Select one pilot, verify official compatibility, then add only the required primitive if it passes the gate.
Risk of unnecessary adoption: Medium
```

### Domain-heavy business pages

```text
UI Decision: Subscriber, billing, network, hotspot, and SaaS screens
Need ShadCN-Vue? NO as a direct page-level dependency
Reason: Domain pages should depend on ALPHACONNECT components and preserve Laravel/Inertia data contracts.
Existing alternative: Feature components composed from current primitives or approved ShadCN primitives.
Action: Build domain components above the primitive layer; do not scatter low-level library imports through pages.
Risk of unnecessary adoption: Medium
```

## Ordered Implementation Plan

1. **Inventory and ownership audit**
   - Catalogue reusable components, duplicate interaction patterns, theme tokens, layouts, and the pages most likely to receive upcoming P0 work.
   - Identify which existing components are stable contracts and which have concrete accessibility or maintainability gaps.
   - Record the result before adding dependencies.

2. **Confirm package and compatibility constraints**
   - Verify the supported ShadCN-Vue installation path and current Vue/Tailwind/Vite compatibility using official documentation.
   - Confirm whether the project should use the current ShadCN-Vue ecosystem package and which primitives it generates.
   - Resolve the Tailwind version/configuration situation before installation; do not modify both package manifests speculatively.
   - Confirm the existing `@` alias and generated component import convention before introducing `resources/js/Components/ui`.

3. **Define the primitive boundary**
   - Establish where generated primitives live and how they consume existing theme tokens.
   - Keep application-level styling, fonts, brand colors, dark/light mode, and icon conventions compatible with the current system.
   - Define an ALPHACONNECT wrapper/domain layer for repeated patterns rather than importing primitives directly in every page.

4. **Choose one pilot**
   - Prefer a new or materially changing complex interaction from the roadmap, such as a subscriber/package selector, NAS filter menu, command palette, or destructive-action confirmation flow.
   - Do not use a stable existing button, card, modal, or sidepanel as the pilot merely to demonstrate installation.
   - Document the pilot's current behavior, acceptance criteria, keyboard behavior, mobile behavior, loading/error states, and rollback boundary.

5. **Implement the smallest justified slice**
   - Add only the primitive(s) required by the pilot.
   - Compose them into an ALPHACONNECT component if the interaction is likely to recur.
   - Preserve existing Inertia requests, routes, validation, permissions, and domain behavior.
   - Avoid broad page rewrites and unrelated formatting changes.

6. **Validate before expanding**
   - Run the frontend build and the relevant Laravel checks.
   - Verify keyboard navigation, focus visibility, focus restoration, escape behavior, click-outside behavior, screen-reader naming, validation/error states, and responsive layout.
   - Compare the pilot against the existing theme in both light and dark modes.
   - Confirm there is no duplicate component serving the same purpose without a migration decision.

7. **Adopt by evidence**
   - Expand only when the pilot reduces repeated code or demonstrably improves accessibility, consistency, or maintenance.
   - Promote repeated compositions into domain components such as `SubscriberStatus`, `PaymentStatus`, `NasHealth`, `RadiusStatus`, `PackageCard`, or `SessionTable` only when repetition is real.
   - Keep replacement of existing primitives as a separate, explicitly approved migration project.

## Validation Gates

- `npm install` or the project-approved package installation completes without changing unrelated dependencies.
- `npm run build` succeeds from the root application package.
- Relevant Laravel route, view, and feature checks continue to pass.
- The pilot renders through Inertia with real server-provided data and validation errors.
- Existing theme switching and brand customization remain functional.
- No layout overflow or unreadable text appears at mobile and desktop breakpoints.
- Keyboard-only use covers opening, navigating, selecting, closing, and returning focus.
- Existing modal, sidepanel, button, badge, and page behavior is unchanged outside the pilot.
- The new dependency is justified by the documented gate and can be removed without rewriting unrelated pages.

## Edge Cases

- Tailwind major-version/configuration mismatch between documented ShadCN-Vue setup and the current project.
- Generated components using CSS variables that conflict with existing `--primary`, `--brand`, surface, radius, or dark-mode tokens.
- Existing `Modal` and `Sidepanel` behavior depending on custom transitions, teleporting, iframe previews, or application-specific slots.
- Inertia validation errors and loading states being lost when a primitive is wrapped.
- Focus traps and scroll locking interacting with nested dialogs, sidepanels, mobile navigation, or hotspot preview iframes.
- Tenant-specific branding changing contrast or focus-ring visibility.
- Duplicate package installation in the separate `frontend/` package instead of the root Laravel frontend.
- Generated source files being treated as disposable even after domain behavior is added to them.
- Overly broad adoption creating inconsistent imports and two visual systems for the same workflow.

## Non-Goals

- Rebuilding the dashboard solely to make it look less like a generic admin template.
- Replacing all existing controls with ShadCN-Vue equivalents.
- Rewriting Laravel controllers, routes, Inertia props, business logic, payment flows, RADIUS integration, or MikroTik integration for UI-library reasons.
- Installing a complete component catalogue “for future use.”
- Introducing a second UI framework alongside the existing system.

## Open Questions

- Which upcoming feature should be the first pilot: subscriber/package selection, NAS filtering, command palette, or destructive-action confirmation?
- Is the root `package.json` the only production frontend package, or is `frontend/` used by a separate deployed surface?
- Should the current OLED/aurora visual language remain the default for all new primitives, or is a deliberate token refresh planned separately?
- Which automated browser or accessibility testing tool is already available for interaction-level validation?

## Success Criteria

The adoption is successful when a future complex interaction can use a documented, accessible primitive without duplicating existing controls, while existing ALPHACONNECT screens keep their current behavior and theme. The library earns broader use through measured reuse and reduced maintenance, not through the number of generated components.