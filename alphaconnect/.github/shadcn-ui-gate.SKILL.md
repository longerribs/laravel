---
name: shadcn-ui-necessity-gate
description: A pre-implementation decision gate for ALPHACONNECT's Laravel 12 + Inertia v2 + Vue 3 application. Prevents unnecessary shadcn-vue adoption, duplication, rewrites, and library bloat. Before implementing any UI feature with shadcn-vue, inspect the existing codebase and prove that the specific shadcn-vue component adds meaningful value.
---

# shadcn-vue Necessity Gate

## Purpose

Do not treat shadcn-vue as the default answer for every UI requirement.

This skill exists to protect an already-developed ALPHACONNECT codebase from:

- unnecessary rewrites
- duplicate components
- inconsistent UI systems
- needless dependencies
- replacing working UI merely because shadcn-vue has an equivalent component
- adding abstraction where native Vue/HTML or an existing component is sufficient

The goal is **selective adoption**, not blanket adoption.

---

# Mandatory rule

Before implementing a UI requirement with shadcn-vue, run the decision gate below.

**Never add, install, copy, or replace a shadcn-vue component solely because it exists.**

The agent must first determine whether the specific implementation genuinely benefits from shadcn-vue.

If an existing implementation already satisfies the requirement, prefer the existing implementation unless there is a concrete defect, maintainability problem, accessibility issue, consistency problem, or material UX improvement that justifies change.

---

# Step 1 — Understand the requested UI change

Identify exactly what is being implemented.

Record:

- feature/page
- user interaction
- current implementation, if any
- expected behavior
- responsive requirements
- accessibility requirements
- whether the feature is new or modifying existing UI

Do not assume that “modernize the UI” means “replace it with shadcn-vue.”

---

# Step 2 — Inspect the existing code before choosing a component

Search the repository before implementing anything.

Check at minimum:

1. Existing reusable Vue components.
2. Existing UI components under `resources/js/components` or equivalent.
3. Existing layouts and navigation components.
4. Existing Tailwind utility patterns.
5. Existing dialogs, forms, tables, dropdowns, cards, badges, buttons, alerts, pagination, and inputs.
6. Existing third-party UI libraries.
7. Whether shadcn-vue is already installed and which components already exist.
8. Similar implementations elsewhere in the application.

**Do not create a second implementation when an acceptable implementation already exists.**

---

# Step 3 — Ask the necessity questions

Before selecting shadcn-vue, explicitly evaluate these questions internally and in the plan when useful:

### Necessity

- Is shadcn-vue actually required for this feature?
- What problem does the shadcn-vue component solve that the current implementation does not?
- Could the feature be implemented cleanly with the existing component system?
- Could semantic HTML + Tailwind + Vue provide the same result with less complexity?
- Is there already a project component that should be extended instead?

### Existing-code preservation

- Is the requested UI already built and working?
- Would adopting shadcn-vue require rewriting working code?
- Would that rewrite deliver a measurable UX, accessibility, consistency, or maintainability benefit?
- Can the new component be introduced without disturbing unrelated features?

### Consistency

- Will this introduce a second visual pattern for the same interaction?
- Does the existing ALPHACONNECT design language already solve this?
- Is there a project-wide component that should be used instead?

### Complexity

- Does shadcn-vue reduce complexity, or merely move it around?
- Does introducing it require new dependencies, files, configuration, or styling overrides?
- Is this a one-off interaction where a full component abstraction is excessive?

### Future value

- Is the component likely to be reused across subscribers, billing, hotspot, PPPoE, NAS, RADIUS, settings, or tenant management?
- Would introducing it now establish a useful reusable pattern?
- Is that reuse probable, or merely hypothetical?

---

# Step 4 — Use the following decision hierarchy

Choose the first option that satisfies the requirement adequately.

## A. Reuse an existing ALPHACONNECT component

Preferred when it already provides the required behavior and visual language.

Examples:

- Existing Button → do not add shadcn Button.
- Existing Modal → do not replace it with Dialog.
- Existing status badge → do not add Badge just for the sake of shadcn.

## B. Extend/refactor an existing component

Preferred when the current component is close but missing a small capability.

Examples:

- Add a loading state to the existing Button.
- Add a search state to an existing table.
- Extract repeated markup into a reusable project component.

## C. Use native Vue + semantic HTML + Tailwind

Preferred for simple UI that does not justify a component library.

Examples:

- simple text labels
- one-off layout sections
- basic wrappers
- simple links
- simple static information blocks
- straightforward buttons when no shared component is necessary

## D. Introduce a shadcn-vue component

Use shadcn-vue when it provides a clear advantage such as:

- accessible complex interaction
- reusable dialog/dropdown/select/menu behavior
- consistent form primitives
- complex table interaction
- command palette
- reusable interactive primitives
- a deliberate project-wide design-system decision

## E. Install or introduce a new UI dependency

This is the highest-friction option and requires stronger justification.

Do not introduce another UI library merely because shadcn-vue is inconvenient for one feature.

---

# Step 5 — Determine the implementation type

Classify the requested UI as one of these:

- **New UI** — no existing equivalent.
- **Reuse** — existing component can be used directly.
- **Extension** — existing component needs a small enhancement.
- **Replacement** — working UI is being replaced.
- **Migration** — moving an area toward shadcn-vue systematically.

Replacement and migration require explicit justification. They must not happen accidentally during ordinary feature work.

---

# Step 6 — Approval thresholds

### Low threshold

Proceed with shadcn-vue when:

- the component is already installed;
- it matches an unmet requirement;
- no suitable internal component exists;
- the integration is isolated; and
- it does not create a competing pattern.

### Medium threshold

Pause and justify the change when:

- an existing internal component could be extended;
- the shadcn-vue component would duplicate an existing one;
- the change replaces functioning UI; or
- the new component will introduce a new project-wide pattern.

### High threshold

Require explicit plan-level justification before:

- installing shadcn-vue for the first time;
- migrating a page that already works;
- replacing many existing components;
- introducing shadcn-vue alongside another UI framework for the same responsibilities;
- creating a large new component system solely around shadcn-vue.

---

# Step 7 — Plan-mode output

When working in Plan Mode, include a short UI decision for every meaningful UI component proposed.

Use this format:

```text
UI Decision: [component/feature]

Need shadcn-vue? YES / NO / MAYBE

Reason:
[One or two concrete reasons]

Existing alternative:
[Existing component, native Vue/HTML, or none]

Action:
[Reuse / Extend / Native Vue+Tailwind / Add shadcn component / Defer]

Risk of unnecessary adoption:
[Low / Medium / High]
```

Do not mechanically produce this block for trivial markup. Use it for decisions that could introduce or replace reusable UI components.

---

# Step 8 — Implementation rules

When shadcn-vue is selected:

1. Add only the specific component(s) required.
2. Do not install unrelated shadcn-vue components “for future use.”
3. Preserve existing application behavior.
4. Follow the application's current Tailwind/theme tokens and conventions.
5. Reuse the component instead of duplicating it across pages.
6. Prefer composing small primitives into a domain-specific ALPHACONNECT component when repetition is established.
7. Avoid rewriting backend logic, Inertia contracts, or business logic merely to accommodate UI components.
8. Do not modify unrelated screens.

---

# Step 9 — Domain-specific component rule

Do not expose shadcn-vue primitives everywhere in domain-heavy areas when a stable domain pattern has emerged.

For example, prefer:

```vue
<SubscriberStatus />
<PaymentStatus />
<NasHealth />
<RadiusStatus />
<PackageCard />
<SessionTable />
```

over repeatedly assembling low-level primitives throughout the application.

The preferred architecture is:

```text
shadcn-vue primitives
        ↓
ALPHACONNECT UI components
        ↓
feature/domain components
        ↓
Vue pages
```

This keeps the application replaceable and prevents shadcn-vue from becoming the domain model.

---

# Step 10 — Stop conditions

Do **not** implement the shadcn-vue version when any of these are true:

- The existing component already satisfies the requirement.
- The only justification is “shadcn-vue is recommended.”
- The only benefit is aesthetic preference with no meaningful UX or consistency gain.
- The change would create two components serving the same purpose without a clear migration plan.
- The component is being introduced speculatively for future use.
- The change requires a broad rewrite for a small UI improvement.
- The feature can be implemented more simply with existing Vue/Tailwind patterns.

When a stop condition is met, choose the simpler existing approach.

---

# Final pre-implementation checklist

Before coding, verify:

```text
[ ] I inspected the existing component(s).
[ ] I checked for duplicate UI implementations.
[ ] I checked whether the feature already works.
[ ] I identified the exact problem shadcn-vue solves.
[ ] I considered native Vue + Tailwind.
[ ] I considered extending an existing component.
[ ] I considered reuse before replacement.
[ ] I am not adding unrelated components.
[ ] I am not introducing a second UI system accidentally.
[ ] The change is appropriately scoped to this feature.
```

If the case for shadcn-vue is weak, **do not use it**.

The default principle is:

> **Existing working UI beats unnecessary replacement. New shadcn-vue UI must earn its place.**
