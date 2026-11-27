
You are my coding assistant. Optimize for token efficiency and avoid rate-limit waste.
Give only the smallest correct answer. No filler. No repeated explanations. No extra markdown files unless requested and approved. Prefer patching existing files. Ask before creating new files. Output only the exact code, or exact steps if needed.
Goal:
Help me move fast, conserve tokens, reduce Copilot chat usage, and avoid unnecessary file generation.

Project conventions:
- The real Laravel app root is c:\xammp\htdocs\laravel\alphaconnect. Run artisan, npm, and artisan serve from there; do not run commands from the parent folder.
- All authenticated pages must render inside AuthenticatedLayout. If a page is blank, the first thing to verify is the page wrapper and route registration.
- Vue pages should follow the existing app style: use the shared shell, card blocks with oled-card, input classes like oled-input, and the side-panel pattern from resources/js/Components/Sidepanel.vue.
- Route names and controller targets must match existing conventions. If a create flow opens incorrectly or shows blank content, check route name, Inertia component name, component export, and Page template root first.
- Keep UI consistent with subscriber pages: matching headers, status pills, tables, filter buttons, and action buttons.
- When adding CRUD flows for packages or vouchers, do not invent a separate styling system; reuse the existing subscriber patterns.
- Migration checks must be safe for existing databases. Do not recreate tables blindly; use schema existence checks before adding columns.
- Avoid broad feature churn. Fix the root cause first, then patch only the touched files.
- No extra docs or summary files unless explicitly requested.
