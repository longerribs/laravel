# ELARA chat cache privacy plan

## Summary

The server-side conversation ownership boundary is working: conversation list/show/delete and chat reuse are scoped by the authenticated user and active tenant. The remaining confirmed privacy issue is in `resources/js/Components/ElaraChatWidget.vue`: the widget stores full message bodies under one origin-wide `elara-chat-state` localStorage key and restores them on every mount. On a shared browser, a later login can therefore render the previous user's messages before any protected API request is made. Fix the client persistence boundary without changing server authorization: persist only the last conversation ID under a user-and-tenant-specific key, then fetch message history through the existing authenticated show endpoint before rendering it.

## Verified current behavior

- `resources/js/Components/ElaraChatWidget.vue` writes `{ conversationId, messages }` to the constant key `elara-chat-state`. `restoreState()` copies cached messages directly into reactive UI state and runs on mount.
- The component's `resetChat()` removes the same global key, but normal logout does not call it.
- `resources/js/Layouts/AuthenticatedLayout.vue` submits logout through an Inertia `Link`; the server invalidates the session but browser localStorage is not cleared.
- `app/Http/Middleware/HandleInertiaRequests.php` shares both `auth.user` and `auth.tenant`, each with an `id`, so the widget can derive the storage scope without adding server props.
- `app/Http/Controllers/AIConversationController.php` scopes list and show by the current user and active tenant. Show returns message records only after checking both owners.
- `routes/api.php` protects the conversation endpoints with authenticated session/Sanctum middleware.
- Focused test run passed: `test_user_cannot_access_another_users_conversation` and `test_conversation_access_and_chat_reuse_are_scoped_to_active_tenant` (2 tests, 10 assertions).

## Scope and decisions

### In scope

- Do not write message text or assistant responses to localStorage.
- Key the remaining last-conversation pointer by both user ID and tenant ID, so a user switch and a workspace switch cannot reuse the other scope's pointer.
- On mount, load any saved conversation through the existing authenticated conversation show endpoint. Render fetched messages only after a successful response.
- If the saved pointer is malformed, missing, or rejected by the server (for example 404 after tenant membership changes), discard it and show the normal empty greeting state.
- Keep `resetChat()` behavior scoped to the current identity and ensure it removes only that identity's saved pointer.
- Handle absent auth user or tenant IDs by not reading or writing persisted conversation state.

### Out of scope for this change

- Changes to server conversation ownership, billing, chat generation, session cookie policy, or CSRF middleware.
- A conversation-history picker or changes to the existing widget UX beyond rehydrating the last conversation.
- Fixing the lower-severity conversation-ID validation oracle; track it as a separate server-hardening change.

### Persistence choice

Prefer storing only the conversation ID, not message bodies. This avoids leaving private conversation text in browser storage and relies on the server's existing authorization checks as the source of truth. A user/tenant-scoped key is still required: without it, a stale ID could be replayed in another identity context and cause confusing errors or state collisions. Clearing the current scoped pointer at logout is optional hygiene; privacy must not depend on the logout request succeeding because no message bodies will remain in localStorage.

## Ordered implementation steps

1. In `ElaraChatWidget.vue`, obtain the current user and tenant IDs from Inertia page props and centralize construction of the storage key. Require both IDs before accessing localStorage; use an unambiguous key format such as `elara-chat-state:<userId>:<tenantId>`.
2. Change persistence to store only `{ conversationId }`. Preserve the existing guarded behavior for browsers where localStorage is unavailable or throws.
3. Replace synchronous message restoration with an async restore flow. Start from the default greeting, read only the current scoped pointer, validate the ID shape, and request the conversation from `route('ai.conversations.show', { conversation: id })` using the existing `aiFetch` helper. Map the returned message records into the widget's `{ role, content }` display shape.
4. Do not render stale cache contents while the request is pending. On a failed or unauthorized fetch, clear the scoped pointer and retain the default greeting; avoid showing server error details in the transcript.
5. Ensure ID updates during streaming and reset/new-chat actions persist or clear the current scoped pointer only. A user/tenant identity change while the component remains mounted must immediately replace the visible transcript with the greeting and rehydrate only the new scope.
6. Consider clearing the current scope's pointer immediately before the logout navigation as defense-in-depth, but keep the core fix independent of that client hook. Do not attempt to enumerate and clear other users' scoped entries.
7. Add focused regression coverage for same-browser identity changes, workspace changes, and server-side history rehydration. Use an existing Vue component test setup if present; if none exists, add the smallest appropriate test harness or document a repeatable browser-level verification without introducing a broad frontend testing stack.

## Edge cases and failure behavior

- Missing authenticated user or tenant props: show the default greeting and do not touch persistent state.
- Malformed localStorage JSON or an invalid conversation ID: remove the current scoped entry and continue with an empty chat.
- API returns 404 because the conversation is deleted, ownership changed, or active tenant changed: clear the pointer and do not show cached content.
- Network or server failure while restoring: fail closed with respect to private transcript content; show the empty greeting and allow the user to start a new conversation. Logging may include status/context but must not include message bodies.
- `localStorage` read/write/remove throws (privacy mode/quota): keep the chat usable in memory for the current page; do not fail widget mount or message submission.
- A restore request resolves after the user/tenant context changes: discard the response unless it still matches the identity that initiated the request, preventing a stale async result from repainting the new user's widget.
- First streamed response has no conversation ID until the server emits the `start` event: persist after the ID is received; never persist the in-progress message content.
- Logout request fails or the tab closes: no private message bodies remain in localStorage, so another login cannot display them from this cache.

## Validation plan

- Verify localStorage contains only the conversation ID and contains no user or assistant message text after a successful exchange.
- Verify user A's saved pointer does not get read under user B's ID, even in the same browser origin.
- Verify the same user switching tenant IDs does not display the previous tenant's transcript.
- Verify an authorized pointer fetch renders server-returned messages, while a 404, malformed pointer, or network error leaves only the greeting and clears invalid state.
- Verify changing identity during an in-flight restore cannot reveal the old identity's response.
- Re-run the two passing Laravel isolation tests above. Add server feature coverage for cross-user chat/stream reuse as a separate test improvement if it is in scope for the implementation PR; the reviewed test file currently checks foreign conversation show/delete and cross-tenant chat reuse, but not cross-user chat/stream reuse.
- Run the repository's available frontend build (`npm run build`) after implementation. The root package defines Vite build but no dedicated frontend unit-test script is currently present.

## Separate observations from the review

- **Conversation-ID existence oracle:** `AIController::chat()` and `stream()` validate `conversation_id` with an unscoped `exists:ai_conversations,id` rule before the later owner-and-tenant-scoped resolver. This can produce different validation results for missing and foreign existing IDs. It does not disclose conversation content and is independent of the local cache leak. Consider removing the unscoped existence rule and letting the scoped resolver return a uniform not-found response, or scoping validation to the authenticated user and tenant.
- **Cookie/CSRF deployment hardening:** `bootstrap/app.php` exempts `api/*` from CSRF validation, while the ELARA routes also accept session cookies. `config/session.php` defaults `secure` from `SESSION_SECURE_COOKIE`, `encrypt` from `SESSION_ENCRYPT` (false by default), `http_only` to true, and `same_site` to lax. Production HTTPS cookie settings and the intended CSRF model should be reviewed separately. These settings are environment-dependent; this workspace inspection does not establish the production `.env` values.

## Open questions

- Should a network error during restore leave the pointer intact for a retry, or clear it as described above? The fail-closed UI behavior is fixed either way; retaining the pointer improves resilience, while clearing it simplifies stale-state handling.
- Is there an existing Vue component test harness outside the root package scripts? If not, prefer a focused browser-level regression check over introducing a broad test framework solely for this change.