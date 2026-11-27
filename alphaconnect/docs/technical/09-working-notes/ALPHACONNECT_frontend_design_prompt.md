# ALPHACONNECT Frontend Design System & Component Styling Prompt

## Role
Act as a senior SaaS product designer and frontend engineer working on ALPHACONNECT, an ISP billing and subscriber management platform.

Your task is to refine the visual language of the existing product by borrowing only the strongest patterns from the provided OneISP-inspired screenshots while preserving the current product structure, logic, and architecture.

Use the screenshots as visual direction only. Do not redesign the application or rewrite the whole codebase. Make targeted UI improvements that feel modern, clean, and mobile-friendly without disrupting business flows.

---

## Core Objective
Improve the look and feel of ALPHACONNECT by applying a restrained, professional SaaS aesthetic inspired by the screenshots:

- clean and modern
- soft, readable, informational
- mobile-first and responsive
- stronger hierarchy without visual clutter
- compact but usable dashboards for ISP operations
- clear action emphasis for core workflows

The final result should feel like ALPHACONNECT, not a copy of another product.

---

## Design Principles
Follow these rules strictly:

1. Preserve the existing application structure.
   - Do not change routes, permissions, backend logic, business flows, or database design.
   - Keep navigation and page hierarchy intact.
   - Do not redesign the entire application from scratch.

2. Prefer incremental styling updates over full UI rewrites.
   - Improve existing components where needed.
   - Reuse styling tokens instead of creating conflicting styles.
   - Avoid redesigning modules that are already working correctly.

3. Keep the interface professional and trustworthy.
   - This is an ISP admin system, not a consumer app.
   - Focus on clarity, usability, and operational efficiency.

4. Use the screenshots as inspiration, not a strict blueprint.
   - Copy the visual language, not the exact layout.
   - Avoid over-engineering. Do not add decorative elements that do not support usability.

5. Do not force a heavy purple brand system.
   - Avoid purple as the default primary accent.
   - Prefer a neutral, professional palette such as deep blue, slate, teal, or a restrained indigo-navy accent.
   - Use color purposefully to signal state and importance without overwhelming the product.

---

## Visual Direction
Borrow these patterns from the reference screenshots:

- rounded cards and panels
- soft shadows
- muted gray text and light neutral backgrounds
- compact KPI/stat cards
- action tiles for high-value tasks
- pill-style tabs for switching datasets
- clean, spacious inputs and filters
- modern forms with clear hierarchy
- timeline-style connection logs
- responsive mobile layout behavior

Avoid:

- exact interface cloning
- excessive gradient use
- heavy or decorative shadows
- overly rounded elements everywhere
- unnecessary animations
- converting all components into card-heavy layouts
- a large visual redesign unrelated to business function

---

## Design Tokens
Create a single design token layer and keep it centralized.

```css
:root {
  --color-primary: #1f4e79; /* strong but restrained blue */
  --color-primary-dark: #163d63;
  --color-primary-light: #eaf2fb;

  --color-success: #1fa77b;
  --color-success-light: #eafaf4;

  --color-warning: #ef9f3a;
  --color-warning-light: #fff4e7;

  --color-danger: #d94d4d;
  --color-danger-light: #fdecec;

  --color-info: #2388c9;
  --color-info-light: #edf7ff;

  --color-text: #3e4654;
  --color-text-dark: #1f2430;
  --color-text-muted: #7d8593;

  --color-background: #f5f7fa;
  --color-surface: #ffffff;
  --color-border: #e6eaf0;

  --radius-sm: 8px;
  --radius-md: 10px;
  --radius-lg: 16px;
  --radius-xl: 20px;

  --shadow-sm: 0 2px 8px rgba(18, 28, 45, 0.06);
  --shadow-md: 0 8px 18px rgba(18, 28, 45, 0.08);

  --space-1: 4px;
  --space-2: 8px;
  --space-3: 12px;
  --space-4: 16px;
  --space-5: 20px;
  --space-6: 24px;
  --space-8: 32px;
}
```

Keep it simple. Do not add dozens of extra custom tokens unless there is a clear functional reason.

---

## Page & Surface Styling
Use a light neutral background for the page and white surfaces for cards.

```css
.page {
  background: var(--color-background);
  color: var(--color-text);
  min-height: 100vh;
}

.card {
  background: var(--color-surface);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-sm);
  border: 1px solid rgba(17, 24, 39, 0.02);
}
```

Recommended spacing:

- small controls: 8px radius
- inputs/buttons: 10px–12px radius
- cards: 16px radius
- major panels: 20px radius only when warranted

Avoid making every element a giant bubble.

---

## Buttons
Use rounded, modern button styles that feel clean and practical.

```css
.btn {
  min-height: 42px;
  padding: 10px 18px;
  border-radius: 10px;
  border: 0;
  font-weight: 600;
  transition: all 0.2s ease;
}

.btn-primary {
  background: var(--color-primary);
  color: #fff;
  box-shadow: 0 4px 12px rgba(31, 78, 121, 0.18);
}

.btn-primary:hover {
  background: var(--color-primary-dark);
  transform: translateY(-1px);
}
```

Avoid giant gradients or overly loud button styling. Buttons should be readable and business-appropriate.

---

## Dashboard Action Tiles
Borrow the idea of large, contextual action tiles for high-value functions such as:

- change password
- change expiry
- reset site/mac
- send SMS
- deposit
- resolve payment

Create reusable patterns similar to:

```vue
<ActionTile />
```

Styling:

```css
.action-tile {
  min-height: 120px;
  border-radius: 14px;
  padding: 20px;
  display: flex;
  flex-direction: column;
  justify-content: center;
  align-items: center;
  text-align: center;
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.action-tile:hover {
  transform: translateY(-2px);
  box-shadow: var(--shadow-md);
}
```

Use semantic variants such as:

- `action-primary`
- `action-success`
- `action-warning`
- `action-danger`
- `action-info`
- `action-neutral`

Do not assign random colors. The color should reinforce meaning.

---

## Dashboard Stat Cards
Use visually clean KPI cards with icon bubbles, values, and labels.

```css
.stat-card {
  background: #fff;
  border-radius: 16px;
  padding: 20px;
  box-shadow: var(--shadow-sm);
}

.stat-icon {
  width: 48px;
  height: 48px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
}

.stat-value {
  margin-top: 12px;
  font-size: 28px;
  font-weight: 700;
  color: var(--color-text-dark);
}

.stat-label {
  margin-top: 4px;
  font-size: 14px;
  color: var(--color-text-muted);
}
```

Use consistent semantic colors for related metrics rather than giving everything a different unrelated shade.

---

## Tabs
Adopt pill tabs for switching views or dataset categories, but only where tabs are truly needed.

```css
.tabs {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}

.tab {
  padding: 10px 18px;
  border-radius: 10px;
  color: var(--color-text);
  background: transparent;
  font-weight: 600;
}

.tab.active {
  background: var(--color-primary);
  color: white;
  box-shadow: 0 4px 12px rgba(31, 78, 121, 0.18);
}
```

Tabs are for switching content views, not general navigation.

---

## Forms and Filters
Use a modern form treatment with roomy inputs and clear labels.

```css
.form-control {
  width: 100%;
  min-height: 46px;
  padding: 11px 14px;
  border: 1px solid var(--color-border);
  border-radius: 10px;
  background: #fff;
  color: var(--color-text-dark);
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.form-control:focus {
  outline: none;
  border-color: var(--color-primary);
  box-shadow: 0 0 0 3px rgba(31, 78, 121, 0.08);
}
```

Create reusable filter patterns like:

```vue
<FilterPanel />
```

Support filters such as:

- Site
- Status
- Connection type
- Package
- Date range
- Search

On desktop arrange filters in rows where practical; on mobile stack them vertically.

---

## Tables
Keep tables readable and high-density without over-styling them.

```css
.data-table {
  width: 100%;
  border-collapse: collapse;
}

.data-table th {
  background: #f4f6f9;
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.03em;
}

.data-table th,
.data-table td {
  padding: 14px 16px;
  border-bottom: 1px solid var(--color-border);
}

.data-table tbody tr:hover {
  background: #fafbfc;
}
```

The goal is a clean, compact admin table that remains legible and usable, not a near-copy of a mockup design.

---

## Status Badges
Use semantic status badges with clear contrast and consistent meaning.

```css
.badge {
  display: inline-flex;
  align-items: center;
  min-height: 28px;
  padding: 4px 10px;
  border-radius: 8px;
  font-size: 12px;
  font-weight: 700;
}
```

Variants:

- success
- warning
- danger
- info
- neutral
- primary

Example statuses:

- ONLINE
- OFFLINE
- ACTIVE
- EXPIRED
- PENDING
- COMPLETED
- SUSPENDED

---

## Customer Detail Views
Apply the screenshot pattern to customer and subscriber detail pages without turning them into page-specific visual experiments.

Recommended structure:

1. Customer header
2. Customer summary
3. Contextual actions
4. Connection information
5. Payment information
6. Connection logs
7. Usage / sessions

Use grouped cards to organize related information. Do not break everything into tiny unrelated tiles.

---

## Connection Timeline
Use a light, readable timeline pattern for access logs and account activity.

```css
.timeline {
  position: relative;
}

.timeline-item {
  position: relative;
  padding-left: 36px;
  padding-bottom: 24px;
}

.timeline-dot {
  position: absolute;
  left: 0;
  top: 4px;
  width: 14px;
  height: 14px;
  border-radius: 50%;
  background: var(--color-primary);
  box-shadow: 0 0 0 6px var(--color-primary-light);
}
```

Use this for access events, payment activity, status changes, and account changes.

---

## App Header
Keep the header clean and minimal, with a mobile-friendly layout.

```css
.app-header {
  min-height: 72px;
  background: #fff;
  border-radius: 16px;
  box-shadow: var(--shadow-sm);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 24px;
}
```

For mobile:

```css
@media (max-width: 768px) {
  .app-header {
    min-height: 64px;
    padding: 0 16px;
    border-radius: 14px;
  }
}
```

---

## Responsive Behavior
Support all major screen sizes while keeping the interface practical.

```css
.dashboard-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 16px;
}

@media (max-width: 1024px) {
  .dashboard-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 640px) {
  .dashboard-grid {
    grid-template-columns: 1fr;
  }
}
```

On mobile, reflow content rather than simply shrinking desktop layouts.

---

## Typography
Keep typography modern, professional, and readable.

```css
.page-title {
  font-size: 28px;
  font-weight: 700;
}

.section-title {
  font-size: 20px;
  font-weight: 700;
}

.card-title {
  font-size: 17px;
  font-weight: 700;
}

.body-text {
  font-size: 14px;
}

.muted-text {
  color: var(--color-text-muted);
}
```

Do not make headings oversized or decorative. The app must remain information-dense and usable.

---

## Icons
Use one consistent icon system throughout the app.

- prefer outline icons
- consistent strokes
- clean and minimal
- use icons where they communicate meaning, not as decoration

Do not mix multiple unrelated icon styles across the interface.

---

## Shadow Usage
Use shadows sparingly.

```css
box-shadow: var(--shadow-sm);
```

Use `var(--shadow-md)` mainly for elevated elements such as dropdowns, focused cards, or prominent floating panels. Do not apply heavy shadows to every element.

---

## Mobile Spacing
Use modern mobile spacing that balances readability and density.

```css
page padding: 16px
card gap: 16px
card padding: 16px
section gap: 24px
input height: 46px
button height: 42px+
```

Keep enough whitespace to feel comfortable on small screens, but avoid excessive empty space that wastes screen real estate.

---

## Component Architecture
Prefer reusable shared components where repetition exists, but do not fragment the UI unnecessarily.

Suggested components:

- AppShell
- AppHeader
- Sidebar
- PageHeader
- Card
- StatCard
- ActionTile
- Tabs
- FilterPanel
- DataTable
- StatusBadge
- FormField
- Modal
- EmptyState
- ConnectionTimeline
- Pagination

Do not create a one-off component for every minor div.

---

## Priority of Styling Updates
Apply improvements in this order:

1. Dashboard KPIs and summary cards
2. Customer and subscriber detail pages
3. Payments and financial tables
4. Lists and filter panels
5. Secondary forms and utility screens

Keep the most important information easy to scan and act on.

---

## What Not To Do
Do not:

- copy the OneISP interface exactly
- force purple as the default primary system
- use a loud palette on every component
- convert everything into cards
- add decorative graphics with no functional purpose
- redesign core business workflows
- change routes or backend logic
- modify database structure
- add a new framework or stack
- create a design system package when shared CSS and a few Vue components are enough

---

## Final Design Validation
Before considering the work complete, review the app at these widths:

- 375px mobile
- 768px tablet
- 1024px desktop
- 1440px desktop

Check:

- cards remain readable and not cramped
- tables remain usable
- buttons remain reachable and visible
- action states remain obvious
- key information remains above the fold where appropriate
- status colors remain easy to interpret
- text does not overflow or become awkward
- mobile navigation remains usable
- spacing stays consistent

The final result should feel like:

> ALPHACONNECT — a professional ISP operations SaaS with a clean, modern, mobile-first dashboard aesthetic that improves clarity without changing the product itself.


