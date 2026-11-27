# ALPHACONNECT — ELARA AI Assistant
## Simplified MVP Plan

### 1. Goal

Build a small, chat-like AI assistant named ELARA for ALPHACONNECT.

ELARA should help logged-in users understand the app, answer questions from project documentation, and provide quick operational guidance without turning the app into a large AI platform.

This MVP must stay aligned with the current codebase:
- Laravel 12
- Inertia + Vue frontend
- Dashboard route is already the main authenticated landing page
- Existing auth and tenant patterns already in place
- No second auth system or heavy infrastructure

Scope restriction:
- ELARA appears only on `/dashboard`
- It is a floating assistant in the bottom-right corner
- It does not appear on other pages

---

### 2. Codebase-aware constraints

Keep the design simple and native to the current app.

Do not add:
- multi-provider architecture beyond a basic provider interface
- vector database before it is needed
- complex action-taking features
- new auth flows
- background job infrastructure unless clearly needed
- unnecessary refactors

Instead, implement the smallest useful version that fits the existing app structure.

---

### 3. UI / Chat experience

Build a floating chatbot panel on `/dashboard` only.

#### Launcher
- Fixed bottom-right position
- AI/sparkles icon
- Simple ready state indicator
- Matches the current ALPHACONNECT styling
- Small footprint, does not block dashboard controls

#### Chat panel
- Header: ELARA AI
- Intro message: "Hello! I'm Elara, your ALPHACONNECT assistant. What can I help you with?"
- Scrollable message list
- User and assistant bubbles
- Input box with send button
- Loading state while waiting for AI
- New conversation button
- Close/minimize action
- Suggested starter questions

Suggested topics should be configurable in one place, not repeated across UI code.

#### Interaction basics
- Enter sends the message
- Shift + Enter adds a new line
- Prevent duplicate sends while loading
- Show error and retry states
- Keep chat history while panel is closed
- Restore last conversation after refresh
- Keep it chat-like and lightweight, not enterprise-chatbot heavy

---

### 4. Minimal backend architecture

Use a simple, modular structure without overengineering.

Recommended classes:
- `AIController`
- `AIConversationController`
- `AIChatService`
- `GeminiProvider`
- `AIPromptBuilder`
- `DocumentationRetrievalService`
- `AIContextBuilder`

Keep provider logic isolated in the Gemini adapter.

Do not build a large abstraction layer for providers that are not needed yet.

---

### 5. Gemini integration

Use Google Gemini as the default provider.

Store credentials in `.env` only:
- `GEMINI_API_KEY`
- `GEMINI_MODEL`

Expose config through `config/services.php` only.

Requirements:
- No API key exposed to Vue or browser JavaScript
- All request generation happens in Laravel backend
- Model value is configurable
- Timeouts and error handling are implemented
- Rate-limit and auth failures are handled
- Sensitive data is not logged

Keep it simple: one provider, one adapter, one config entry.

---

### 6. API routes

Add only the routes needed for the chat experience.

Suggested endpoints:
- `POST /api/ai/chat` — send a message and get a reply
- `GET /api/ai/conversations` — list conversations
- `GET /api/ai/conversations/{id}` — fetch a conversation
- `POST /api/ai/conversations` — create a new conversation
- `DELETE /api/ai/conversations/{id}` — delete conversation

Keep routes authenticated and tenant-aware.

Do not add extra endpoints unless they are required by the UI.

---

### 7. Persistence model

Persist conversations and messages in MySQL.

Tables:
- `ai_conversations`
  - `id`
  - `tenant_id`
  - `user_id`
  - `title`
  - `provider`
  - `model`
  - `created_at`
  - `updated_at`

- `ai_messages`
  - `id`
  - `conversation_id`
  - `role` (`user` / `assistant`)
  - `content`
  - `metadata` nullable
  - `created_at`

Requirements:
- User can only access their own conversations
- Scoped to tenant and auth user
- Sequential ordering for message history
- First user message can generate a lightweight title
- Store only essential message content
- Keep history manageable and capped

No unnecessary sensitive data should be stored.

---

### 8. Documentation-backed knowledge (RAG, but lightweight)

This is a core requirement, but it should be practical and not overbuilt.

Use Markdown files already present in the project as the source of knowledge.

Recommended flow:
1. Discover `.md` files in approved documentation directories
2. Read headings and text content
3. Split large files into chunks
4. Keep document title, path, and heading metadata
5. Match user question to relevant chunks by keyword and section
6. Pass the relevant chunks as context to Gemini

Important:
- Use a simple, robust retrieval strategy first
- No vector database needed for MVP
- No need for heavy embeddings or extra infrastructure

Each retrieved chunk should include:
- document title
- relative file path
- section heading
- relevant content

When the answer is based on docs, mention the source briefly.

If the docs do not contain the answer, say so clearly instead of guessing.

---

### 9. Prompt and behavior

Use a central prompt builder.

ELARA identity:

"You are ELARA, the AI assistant for ALPHACONNECT. Help users understand the platform, its billing flow, networking, subscriber management, support workflows, and documentation. Answer using ALPHACONNECT documentation and the app context you are given. Be helpful, brief, and accurate.utput should be easy to understand and comprehend . Do not invent undocumented features. If something is unknown, say so."

Rules:
- Prefer project documentation for product-specific answers
- Use application context only when relevant and authorized
- Do not expose internal secrets or API keys
- No SQL execution or direct system actions
- Distinguish between documented features and assumptions
- Keep responses concise and practical

---

### 10. Application-aware context

Keep the context small and read-only.

Examples:
- current user role
- current tenant
- app section the user is in
- relevant module context if needed

Do not give the assistant unrestricted database access.

For this MVP:
- read-only only
- no direct billing changes
- no direct support assignment
- no router command execution
- no payment actions

---

### 11. Security and reliability

Implement basic protections only:
- authenticated chat access
- tenant scoping
- conversation ownership checks
- input validation
- rate limiting
- timeout handling
- safe logging
- no frontend API key leakage
- no prompt injection bypass

This should be simple and aligned with existing Laravel middleware and auth patterns.

---

### 12. MVP implementation phases

#### Phase 1 — Foundation
- Add Gemini config in `.env` and `config/services.php`
- Create provider adapter and prompt builder
- Implement backend chat service

#### Phase 2 — Chat persistence
- Add AI conversation/message tables
- Create endpoints for listing and creating conversations
- Store messages and replies

#### Phase 3 — Documentation retrieval
- Index Markdown docs
- Chunk relevant files
- Retrieve relevant content for user questions
- Pass retrieved context to Gemini

#### Phase 4 — Dashboard UI
- Add floating assistant launcher on `/dashboard`
- Add chat panel with message list, input, loading, errors
- Connect to chat API
- Keep local conversation state

#### Phase 5 — Verification
- Valid Gemini response
- successful and failed requests
- conversation persistence
- dashboard-only visibility
- documentation-grounded answers
- no unrelated pages show the assistant

---

### 13. Explicit exclusions for this plan

Do not include these in the MVP unless strictly required later:
- multi-provider switching
- vector database / embeddings
- scheduled document reindexing engine
- automatic summaries for every chat
- agentic action-taking
- partner or external chat integrations
- broad analytics chat features
- more than one chat surface outside `/dashboard`

The objective is a useful ALPHACONNECT assistant, not a platform-wide AI product.

---

### 14. Delivery goal

A logged-in user opens `/dashboard`, clicks ELARA in the bottom-right corner, asks a question about ALPHACONNECT, and receives a helpful answer grounded in project documentation and the app context available to that user.

The conversation persists, the assistant stays on the dashboard only, and the system remains lightweight, readable, and maintainable within the existing Laravel + Inertia architecture.

---

### 15. Final note

This plan is intentionally simpler than a full AI platform.

The priority is chat-like UX, documentation-grounded answers, and reliable behavior inside the existing application structure, not excessive complexity or broad AI features that do not fit the codebase.