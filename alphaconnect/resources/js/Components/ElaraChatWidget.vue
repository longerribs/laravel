<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Sparkles, Send, Loader2, X, MessageSquarePlus, History } from 'lucide-vue-next';

const page = usePage();
const open = ref(false);
const historyOpen = ref(false);
const input = ref('');
const isLoading = ref(false);
const error = ref('');
const conversationId = ref(null);
const conversations = ref([]);
const isLoadingHistory = ref(false);
const historyError = ref('');
const isRestoringConversation = ref(false);
const suggestions = ref([]);
const suggestionsVisible = ref(true);
const isLoadingSuggestions = ref(false);
const thread = ref(null);
const billingStatus = ref(null);
let suggestionTimer = null;
let suggestionRequestId = 0;
let historyRequestId = 0;
let conversationRequestId = 0;
let chatRequestId = 0;
const identityKey = computed(() => {
    const userId = page.props.auth?.user?.id;
    const tenantId = page.props.auth?.tenant?.id;
    return userId && tenantId ? `${userId}:${tenantId}` : '';
});

const fetchBillingStatus = async () => {
    const identity = identityKey.value;
    if (!identity) return;

    try {
        if (typeof route === 'function') {
            const data = await aiFetch(route('ai.billing.status'));
            if (isCurrentIdentity(identity)) billingStatus.value = data;
        }
    } catch {
        // Silent fallback
    }
};
const greeting = () => ({
    role: 'assistant',
    content: "Hello! I'm Elara, your ALPHACONNECT assistant. What can I help you with?",
});

const defaultMessages = () => [greeting()];
const messages = ref(defaultMessages());

const storageKey = (identity = identityKey.value) => identity
    ? `elara-chat-state:${identity}`
    : null;

const removeStoredConversation = (identity = identityKey.value) => {
    try {
        const key = storageKey(identity);
        if (key) localStorage.removeItem(key);
    } catch {
        // Keep chat usable when browser storage is unavailable.
    }
};

const persistState = () => {
    try {
        const key = storageKey();
        if (!key || !conversationId.value) return;
        localStorage.setItem(key, JSON.stringify({ conversationId: conversationId.value }));
    } catch {
        // Keep chat usable when browser storage is unavailable or full.
    }
};

const isCurrentIdentity = (identity) => Boolean(identity) && identityKey.value === identity;

const readStoredConversationId = (identity) => {
    try {
        const key = storageKey(identity);
        if (!key) return null;
        const saved = localStorage.getItem(key);
        if (!saved) return null;

        const parsed = JSON.parse(saved);
        const id = Number(parsed?.conversationId);
        if (Number.isSafeInteger(id) && id > 0) return id;
        removeStoredConversation(identity);
        return null;
    } catch {
        removeStoredConversation(identity);
        return null;
    }
};

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

const xsrfToken = () => {
    const match = document.cookie.match(new RegExp('(^|;\\s*)XSRF-TOKEN=([^;]*)'));
    return match ? decodeURIComponent(match[2]) : '';
};

const aiFetch = async (url, options = {}) => {
    const headers = {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        ...(csrfToken() ? { 'X-CSRF-TOKEN': csrfToken() } : {}),
        ...(xsrfToken() ? { 'X-XSRF-TOKEN': xsrfToken() } : {}),
        ...(options.headers || {}),
    };

    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers,
    });

    const rawText = await response.text();
    let data = {};

    if (rawText) {
        try {
            data = JSON.parse(rawText);
        } catch {
            data = { message: rawText };
        }
    }

    if (!response.ok) {
        throw new Error(data.message || data.error || `Request failed (${response.status})`);
    }

    return data;
};

const conversationUrl = (id) => route('ai.conversations.show', { conversation: id });

const mapConversationMessages = (items) => {
    if (!Array.isArray(items) || items.length === 0) return defaultMessages();
    const mapped = items
        .filter((item) => ['user', 'assistant'].includes(item.role) && typeof item.content === 'string')
        .map((item) => ({ role: item.role, content: item.content }));
    return mapped.length ? mapped : defaultMessages();
};

const restoreConversation = async (id, identity = identityKey.value, clearOnFailure = true) => {
    const requestId = ++conversationRequestId;
    if (!id || !identity || typeof route !== 'function') {
        messages.value = defaultMessages();
        conversationId.value = null;
        return false;
    }

    isRestoringConversation.value = true;
    try {
        const data = await aiFetch(conversationUrl(id), { method: 'GET' });
        if (requestId !== conversationRequestId || !isCurrentIdentity(identity)) return false;

        conversationId.value = Number(data.id);
        messages.value = mapConversationMessages(data.messages);
        persistState();
        return true;
    } catch {
        if (requestId === conversationRequestId && isCurrentIdentity(identity)) {
            if (clearOnFailure) removeStoredConversation(identity);
            conversationId.value = null;
            messages.value = defaultMessages();
        }
        return false;
    } finally {
        if (requestId === conversationRequestId) isRestoringConversation.value = false;
    }
};

const restoreState = async () => {
    const identity = identityKey.value;
    if (!identity || typeof localStorage === 'undefined' || typeof route !== 'function') {
        messages.value = defaultMessages();
        conversationId.value = null;
        return;
    }

    const storedId = readStoredConversationId(identity);
    if (!storedId) {
        messages.value = defaultMessages();
        conversationId.value = null;
        return;
    }

    await restoreConversation(storedId, identity);
};

const loadConversationHistory = async () => {
    if (typeof route !== 'function' || !identityKey.value) {
        historyError.value = 'Sign in to view conversation history.';
        conversations.value = [];
        return;
    }

    const identity = identityKey.value;
    const requestId = ++historyRequestId;
    isLoadingHistory.value = true;
    historyError.value = '';

    try {
        const data = await aiFetch(route('ai.conversations.index'), { method: 'GET' });
        if (requestId !== historyRequestId || !isCurrentIdentity(identity)) return;
        conversations.value = Array.isArray(data) ? data : [];
    } catch (err) {
        if (requestId === historyRequestId && isCurrentIdentity(identity)) {
            historyError.value = err.message || 'Conversation history could not be loaded.';
            conversations.value = [];
        }
    } finally {
        if (requestId === historyRequestId) isLoadingHistory.value = false;
    }
};

const toggleHistory = () => {
    historyOpen.value = !historyOpen.value;
    if (historyOpen.value) loadConversationHistory();
};

const selectConversation = async (conversation) => {
    if (isLoading.value || !conversation?.id) return;
    const identity = identityKey.value;
    error.value = '';
    historyError.value = '';
    const restored = await restoreConversation(Number(conversation.id), identity, false);
    if (!isCurrentIdentity(identity)) return;
    if (restored && conversationId.value === Number(conversation.id)) {
        historyOpen.value = false;
        scrollThreadToBottom();
    } else {
        historyError.value = 'This conversation could not be opened.';
    }
};

const formatConversationDate = (value) => {
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '' : new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
};

watch(identityKey, (identity, previousIdentity) => {
    if (identity === previousIdentity) return;
    chatRequestId++;
    conversationRequestId++;
    historyRequestId++;
    suggestionRequestId++;
    messages.value = defaultMessages();
    conversationId.value = null;
    isLoading.value = false;
    isRestoringConversation.value = false;
    isLoadingHistory.value = false;
    conversations.value = [];
    suggestions.value = [];
    input.value = '';
    historyOpen.value = false;
    historyError.value = '';
    error.value = '';
    if (identity) {
        restoreState();
        fetchBillingStatus();
    } else {
        billingStatus.value = null;
    }
}, { flush: 'sync' });

const loadSuggestions = async (context = '') => {
    if (typeof route !== 'function') return;

    const identity = identityKey.value;
    const requestId = ++suggestionRequestId;
    isLoadingSuggestions.value = true;

    try {
        const url = route('ai.suggestions', context ? { context } : {});
        const data = await aiFetch(url, { method: 'GET' });

        if (requestId === suggestionRequestId && isCurrentIdentity(identity)) {
            suggestions.value = Array.isArray(data.suggestions) ? data.suggestions : [];
            suggestionsVisible.value = suggestions.value.length > 0;
            if (data.billing_status) billingStatus.value = data.billing_status;
        }
    } catch (err) {
        console.warn('ELARA suggestions could not be loaded:', err.message);
        fetchBillingStatus();
    } finally {
        if (requestId === suggestionRequestId && isCurrentIdentity(identity)) {
            isLoadingSuggestions.value = false;
        }
    }
};

watch(open, (isOpen) => {
    if (isOpen && suggestions.value.length === 0) {
        loadSuggestions();
    }
});

watch(input, (value) => {
    clearTimeout(suggestionTimer);
    if (!open.value || value.trim().length < 12) return;

    suggestionTimer = setTimeout(() => loadSuggestions(value.trim()), 900);
});

const scrollThreadToBottom = () => {
    requestAnimationFrame(() => {
        if (thread.value) {
            thread.value.scrollTop = thread.value.scrollHeight;
        }
    });
};

const submit = async (text = null) => {
    const value = (text ?? input.value).trim();
    const identity = identityKey.value;
    if (!value || isLoading.value || !identity || historyOpen.value) return;

    const requestId = ++chatRequestId;
    const nextMessage = { role: 'user', content: value };
    messages.value.push(nextMessage);
    scrollThreadToBottom();
    persistState();
    input.value = '';
    isLoading.value = true;
    error.value = '';

    try {
        await streamChat(value, identity, requestId);
    } catch (err) {
        if (requestId !== chatRequestId || !isCurrentIdentity(identity)) return;
        console.error('ELARA AI request failed:', err);
        error.value = err.message || 'Something went wrong.';
        const lastMessage = messages.value[messages.value.length - 1];
        if (lastMessage?.role === 'assistant' && lastMessage.streaming) {
            messages.value.pop();
        }
        if (messages.value[messages.value.length - 1]?.role === 'user') {
            messages.value.push({
                role: 'assistant',
                content: 'I could not answer that right now. Please try again in a moment.',
            });
        }
    } finally {
        if (requestId === chatRequestId && isCurrentIdentity(identity)) {
            isLoading.value = false;
            persistState();
            loadSuggestions(value);
        }
    }
};

const toolStatus = ref('');

const streamChat = async (message, identity, requestId) => {
    const controller = new AbortController();
    const abortTimer = setTimeout(() => controller.abort(), 75000);
    toolStatus.value = '';

    try {
        const response = await fetch(route('ai.chat.stream'), {
            method: 'POST',
            credentials: 'same-origin',
            signal: controller.signal,
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json, text/event-stream',
                'X-CSRF-TOKEN': csrfToken(),
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({ message, conversation_id: conversationId.value }),
        });

        const contentType = response.headers.get('content-type') || '';
        if (response.redirected || contentType.includes('text/html')) {
            throw new Error('Your session may have expired. Reload the page and sign in again.');
        }

        if (!response.ok) {
            const raw = await response.text();
            let payload = {};
            try {
                payload = JSON.parse(raw);
            } catch {
                payload = { message: raw };
            }
            if (payload.billing_status) {
                billingStatus.value = payload.billing_status;
            }
            throw new Error(payload.message || `Request failed (${response.status})`);
        }

        if (!contentType.includes('text/event-stream')) {
            throw new Error(`ELARA returned an unexpected response (${response.status}). Please try again.`);
        }

        if (!response.body) {
            throw new Error('This browser does not support streamed chat responses.');
        }

        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';
        let assistantIndex = null;

        const mapStreamError = (payload) => {
            if (payload?.error === 'deadline_exceeded') {
                return 'That lookup took too long. Please try narrowing your question.';
            }
            if (payload?.error === 'tool_protocol_error') {
                return 'I could not complete that lookup right now. Please try rephrasing your question.';
            }
            return payload?.message || 'The assistant could not finish this response.';
        };

        const handleFrame = (frame) => {
            if (requestId !== chatRequestId || !isCurrentIdentity(identity)) return;
            const lines = frame.split(/\r?\n/);
            const eventName = lines.find((line) => line.startsWith('event:'))?.slice(6).trim();
            const dataLine = lines.find((line) => line.startsWith('data:'))?.slice(5).trim();
            if (!dataLine) return;

            const payload = JSON.parse(dataLine);
            if (eventName === 'start') {
                conversationId.value = payload.conversation_id;
            } else if (eventName === 'tool') {
                if (assistantIndex === null) {
                    toolStatus.value = payload.label || 'Looking up workspace data...';
                }
            } else if (eventName === 'token') {
                toolStatus.value = '';
                if (assistantIndex === null) {
                    messages.value.push({ role: 'assistant', content: '', streaming: true });
                    assistantIndex = messages.value.length - 1;
                }
                messages.value[assistantIndex].content += payload.text || '';
                scrollThreadToBottom();
            } else if (eventName === 'done') {
                toolStatus.value = '';
                if (assistantIndex !== null) {
                    delete messages.value[assistantIndex].streaming;
                    if (Array.isArray(payload.tool_calls) && payload.tool_calls.length > 0) {
                        messages.value[assistantIndex].toolCalls = payload.tool_calls.slice(0, 6);
                    }
                }
                if (payload.billing_status) {
                    billingStatus.value = payload.billing_status;
                }
            } else if (eventName === 'error') {
                toolStatus.value = '';
                throw new Error(mapStreamError(payload));
            }
        };

        try {
            while (true) {
                const { value, done } = await reader.read();
                buffer += decoder.decode(value || new Uint8Array(), { stream: !done });
                const frames = buffer.split(/\r?\n\r?\n/);
                buffer = frames.pop() || '';
                frames.forEach(handleFrame);
                if (done) break;
            }

            if (buffer.trim()) handleFrame(buffer);
            if (assistantIndex === null) {
                throw new Error('The assistant returned an empty response.');
            }
        } catch (streamError) {
            if (assistantIndex !== null && requestId === chatRequestId && isCurrentIdentity(identity)) {
                messages.value.splice(assistantIndex, 1);
            }
            throw streamError;
        }
    } catch (err) {
        if (err?.name === 'AbortError') {
            throw new Error('The request timed out. Please try again.');
        }
        throw err;
    } finally {
        clearTimeout(abortTimer);
        toolStatus.value = '';
    }
};

const toggleSuggestions = () => {
    suggestionsVisible.value = !suggestionsVisible.value;
    if (suggestionsVisible.value && suggestions.value.length === 0) {
        loadSuggestions(input.value.trim());
    }
};

const resetChat = () => {
    conversationRequestId++;
    isRestoringConversation.value = false;
    conversationId.value = null;
    messages.value = defaultMessages();
    historyOpen.value = false;
    error.value = '';
    removeStoredConversation();
    loadSuggestions();
};

onMounted(() => {
    try {
        localStorage.removeItem('elara-chat-state');
    } catch {
        // Ignore legacy cache cleanup failures.
    }
    restoreState();
    fetchBillingStatus();
});

watch(open, (isOpen) => {
    if (isOpen) {
        fetchBillingStatus();
    }
});

onBeforeUnmount(() => {
    clearTimeout(suggestionTimer);
    historyRequestId++;
    conversationRequestId++;
});
</script>

<template>
    <div class="elara-widget fixed bottom-5 right-5 z-50">
        <div v-if="open" class="elara-panel mb-3 overflow-hidden rounded-2xl border shadow-2xl backdrop-blur-xl">
            <div class="flex items-center justify-between border-b border-[var(--border-card)] bg-[var(--surface-hover)] px-4 py-3">
                <div class="flex items-center gap-2">
                    <div class="flex h-8 w-8 items-center justify-center rounded-full bg-[var(--brand)]/15 text-[var(--brand)]">
                        <Sparkles class="h-4 w-4" />
                    </div>
                    <div>
                        <p class="text-sm font-semibold text-[var(--text-main)]">ELARA AI</p>
                        <p class="text-[10px] text-emerald-500">Online</p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="rounded-md p-1.5 text-[var(--text-muted)] hover:bg-[var(--surface-card)]"
                        aria-label="Start a new chat"
                        title="Start a new chat"
                        :disabled="isLoading"
                        @click="resetChat"
                    >
                        <MessageSquarePlus class="h-4 w-4" />
                    </button>
                    <button
                        type="button"
                        class="rounded-md p-1.5 text-[var(--text-muted)] hover:bg-[var(--surface-card)]"
                        :class="historyOpen ? 'bg-[var(--surface-card)] text-[var(--brand)]' : ''"
                        :aria-pressed="historyOpen"
                        aria-label="Conversation history"
                        title="Conversation history"
                        @click="toggleHistory"
                    >
                        <History class="h-4 w-4" />
                    </button>
                    <button
                        type="button"
                        class="rounded-md p-1.5 text-[var(--text-muted)] hover:bg-[var(--surface-card)]"
                        aria-label="Close ELARA"
                        title="Close ELARA"
                        @click="open = false"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>
            </div>

            <!-- Billing & Usage Status Pill / Banner -->
            <div v-if="billingStatus" class="border-b border-[var(--border-card)] bg-[var(--surface-card)]/80 px-4 py-2 text-[11px] leading-tight">
                <!-- Free Tier Warning (80% reached: 16-20) -->
                <div v-if="billingStatus.tier === 'free' && billingStatus.free_tier?.warning_80_percent" class="flex items-center gap-1.5 text-amber-500 font-medium">
                    <span class="h-2 w-2 rounded-full bg-amber-500 animate-pulse"></span>
                    <span>{{ billingStatus.free_tier.credits_remaining }} free queries remaining before metered billing begins.</span>
                </div>

                <!-- Free Tier Normal (1-15) -->
                <div v-else-if="billingStatus.tier === 'free'" class="flex items-center gap-1.5 text-emerald-400">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                    <span>Free Plan • {{ billingStatus.free_tier?.credits_remaining }} questions left</span>
                </div>

                <!-- Metered Cap Exceeded -->
                <div v-else-if="billingStatus.metered?.budget_exceeded" class="flex items-center gap-1.5 text-rose-400 font-medium">
                    <span class="h-2 w-2 rounded-full bg-rose-500"></span>
                    <span>Monthly AI budget limit reached (KES {{ Number(billingStatus.metered.budget_ceiling_kes).toFixed(2) }}).</span>
                </div>

                <!-- Metered 80% Warning -->
                <div v-else-if="billingStatus.metered?.warning_80_percent" class="flex items-center gap-1.5 text-amber-400 font-medium">
                    <span class="h-2 w-2 rounded-full bg-amber-400 animate-pulse"></span>
                    <span>Approaching monthly AI ceiling (KES {{ Number(billingStatus.metered.total_cost_kes).toFixed(2) }} / {{ Number(billingStatus.metered.budget_ceiling_kes).toFixed(2) }}).</span>
                </div>

                <!-- Metered Normal Active -->
                <div v-else class="flex items-center gap-1.5 text-cyan-400">
                    <span class="h-1.5 w-1.5 rounded-full bg-cyan-400"></span>
                    <span>Metered usage active • KES {{ Number(billingStatus.metered?.total_cost_kes || 0).toFixed(2) }} accrued on cycle</span>
                </div>
            </div>

            <div v-if="historyOpen" class="elara-thread overflow-y-auto bg-[var(--bg-oled)]/60 p-3" aria-label="Conversation history">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-[var(--text-main)]">Conversation history</h2>
                    <button
                        type="button"
                        class="text-xs text-[var(--brand)] hover:underline"
                        :disabled="isLoadingHistory"
                        @click="loadConversationHistory"
                    >
                        Refresh
                    </button>
                </div>
                <div v-if="isLoadingHistory" class="flex items-center gap-2 py-4 text-sm text-[var(--text-muted)]" role="status">
                    <Loader2 class="h-4 w-4 animate-spin" />
                    Loading conversations...
                </div>
                <p v-else-if="historyError" class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-300" role="alert">
                    {{ historyError }}
                </p>
                <p v-else-if="conversations.length === 0" class="py-4 text-sm text-[var(--text-muted)]">
                    No previous conversations.
                </p>
                <div v-else class="space-y-1">
                    <button
                        v-for="conversation in conversations"
                        :key="conversation.id"
                        type="button"
                        class="elara-history-item w-full rounded-md border px-3 py-2 text-left transition hover:border-[var(--brand)]/50"
                        :class="Number(conversation.id) === Number(conversationId) ? 'border-[var(--brand)]/50 bg-[var(--surface-card)]' : 'border-transparent'"
                        :disabled="isRestoringConversation || isLoading"
                        @click="selectConversation(conversation)"
                    >
                        <span class="block truncate text-sm font-medium text-[var(--text-main)]">
                            {{ conversation.title || 'New chat' }}
                        </span>
                        <span class="mt-1 block text-[11px] text-[var(--text-muted)]">
                            {{ formatConversationDate(conversation.updated_at) }}
                        </span>
                    </button>
                </div>
            </div>

            <div v-else ref="thread" class="elara-thread space-y-3 overflow-y-auto bg-[var(--bg-oled)]/60 p-3" aria-live="polite">
                <div v-if="isRestoringConversation" class="flex items-center gap-2 py-3 text-sm text-[var(--text-muted)]" role="status">
                    <Loader2 class="h-4 w-4 animate-spin" />
                    Loading conversation...
                </div>
                <template v-else>
                    <div v-for="(message, index) in messages" :key="index" class="flex" :class="message.role === 'user' ? 'justify-end' : 'justify-start'">
                        <div
                            class="elara-bubble max-w-[85%] rounded-2xl border px-3 py-2 text-sm leading-relaxed whitespace-pre-line"
                            :class="message.role === 'user' ? 'elara-bubble-user' : 'elara-bubble-assistant'"
                        >
                            {{ message.content }}
                            <div v-if="message.role === 'assistant' && message.toolCalls?.length" class="mt-1.5 text-[11px] opacity-70">
                                Used: {{ message.toolCalls.map((t) => t.name).join(', ') }}
                            </div>
                        </div>
                    </div>

                    <div v-if="isLoading" class="flex justify-start">
                        <div class="flex items-center gap-2 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] px-3 py-2 text-sm text-[var(--text-muted)]" role="status" aria-live="polite">
                            <Loader2 class="h-4 w-4 animate-spin text-[var(--brand)]" />
                            {{ toolStatus || 'Thinking...' }}
                        </div>
                    </div>

                    <div v-if="error" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-300" role="alert">
                        {{ error }}
                    </div>
                </template>
            </div>

            <div v-if="!historyOpen" class="border-t border-[var(--border-card)] p-3">
                <div v-if="suggestionsVisible || isLoadingSuggestions" class="elara-suggestions mb-3">
                    <div class="mb-2 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            class="elara-suggestion-close flex h-7 w-7 items-center justify-center rounded-full"
                            aria-label="Hide suggestions"
                            title="Hide suggestions"
                            @click="toggleSuggestions"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <div v-if="isLoadingSuggestions && suggestions.length === 0" class="text-xs text-[var(--text-muted)]">
                        Finding useful questions...
                    </div>

                    <div class="flex flex-wrap gap-2">
                    <button
                        v-for="suggestion in suggestions"
                        :key="suggestion"
                        type="button"
                        class="elara-suggestion-chip rounded-full border px-2.5 py-1.5 text-left text-[11px] transition"
                        :disabled="isLoading"
                        @click="submit(suggestion)"
                    >
                        {{ suggestion }}
                    </button>
                    </div>
                </div>
                <button
                    v-else
                    type="button"
                    class="elara-suggestion-toggle mb-3 inline-flex items-center gap-1.5 text-xs"
                    @click="toggleSuggestions"
                >
                    <Sparkles class="h-3.5 w-3.5" />
                    Suggestions
                </button>

                <div class="flex gap-2">
                    <textarea
                        v-model="input"
                        rows="1"
                        class="flex-1 resize-none rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-sm text-[var(--text-main)] outline-none placeholder:text-[var(--text-muted)]"
                        :placeholder="billingStatus && !billingStatus.can_prompt ? 'Monthly AI budget limit reached...' : 'Ask ELARA...'"
                        :disabled="billingStatus && !billingStatus.can_prompt"
                        @keydown.enter.exact.prevent="submit()"
                        @keydown.enter.shift.prevent="input += '\n'"
                    />
                    <button
                        type="button"
                        class="flex h-11 w-11 items-center justify-center rounded-xl bg-[var(--brand)] text-black disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="isLoading || !input.trim() || (billingStatus && !billingStatus.can_prompt)"
                        @click="submit()"
                    >
                        <Send class="h-4 w-4" />
                    </button>
                </div>
            </div>
        </div>

        <button
            v-if="!open"
            type="button"
            class="elara-launcher flex h-14 w-14 items-center justify-center rounded-full border shadow-lg transition hover:scale-105"
            @click="open = true"
        >
            <Sparkles class="h-7 w-7" />
        </button>
    </div>
</template>

<style scoped>
.elara-panel {
    display: flex;
    flex-direction: column;
    width: min(360px, calc(100vw - 2.5rem));
    max-height: min(680px, calc(100dvh - 2rem));
    overflow: hidden;
    border-color: color-mix(in srgb, var(--brand) 24%, var(--border-card));
    color: var(--text-main);
    background: var(--surface-card);
    box-shadow: 0 18px 56px color-mix(in srgb, var(--brand) 12%, transparent), 0 8px 26px rgb(0 0 0 / 24%);
}

.elara-panel > :not(.elara-thread) {
    flex-shrink: 0;
}

.elara-thread {
    flex: 1 1 auto;
    max-height: min(420px, calc(100dvh - 16rem));
    min-height: 0;
}

.elara-suggestions {
    max-height: 112px;
    overflow-y: auto;
    overscroll-behavior: contain;
    scrollbar-gutter: stable;
}

.elara-bubble {
    overflow-wrap: anywhere;
}

.elara-bubble-user {
    border-color: color-mix(in srgb, var(--brand) 65%, transparent);
    background: color-mix(in srgb, var(--brand) 17%, var(--surface-card));
    color: var(--text-main);
    box-shadow: 0 0 16px color-mix(in srgb, var(--brand) 20%, transparent), inset 0 0 12px color-mix(in srgb, var(--brand) 8%, transparent);
}

.elara-bubble-assistant {
    border-color: color-mix(in srgb, var(--brand) 24%, var(--border-card));
    background: color-mix(in srgb, var(--surface-card) 94%, var(--brand));
    color: var(--text-main);
    box-shadow: 0 0 14px color-mix(in srgb, var(--brand) 8%, transparent);
}

.elara-suggestion-chip {
    border-color: color-mix(in srgb, var(--brand) 30%, var(--border-card));
    background: var(--surface-hover);
    color: var(--text-main);
}

.elara-suggestion-chip:hover:not(:disabled) {
    border-color: var(--brand);
    box-shadow: 0 0 12px color-mix(in srgb, var(--brand) 24%, transparent);
}

.elara-suggestion-chip:disabled {
    cursor: not-allowed;
    opacity: 0.55;
}

.elara-suggestion-close {
    border: 1px solid color-mix(in srgb, var(--brand) 62%, #34d399);
    color: var(--brand);
    transition: transform 0.2s ease, box-shadow 0.25s ease, background 0.2s ease, border-color 0.2s ease;
    animation: elara-close-glow 2.4s ease-in-out infinite;
}

.elara-suggestion-close:hover {
    background: color-mix(in srgb, var(--brand) 16%, transparent);
    border-color: var(--brand);
    transform: scale(1.08);
    box-shadow: 0 0 20px color-mix(in srgb, var(--brand) 55%, transparent), inset 0 0 10px color-mix(in srgb, var(--brand) 24%, transparent);
}

.elara-suggestion-close:active {
    transform: scale(0.94);
}

@keyframes elara-close-glow {
    0%, 100% {
        box-shadow: 0 0 10px color-mix(in srgb, var(--brand) 26%, transparent), inset 0 0 6px color-mix(in srgb, var(--brand) 12%, transparent);
    }
    50% {
        box-shadow: 0 0 18px color-mix(in srgb, var(--brand) 48%, transparent), inset 0 0 10px color-mix(in srgb, var(--brand) 20%, transparent);
    }
}

.elara-suggestion-toggle {
    color: #34d399;
}

.elara-launcher {
    border-color: color-mix(in srgb, var(--brand) 38%, var(--border-card));
    background: var(--surface-card);
    color: var(--brand);
    box-shadow: 0 0 22px color-mix(in srgb, var(--brand) 22%, transparent);
}

@media (prefers-reduced-motion: reduce) {
    .elara-panel,
    .elara-launcher,
    .elara-suggestion-chip,
    .elara-suggestion-close {
        transition: none;
        animation: none;
    }
}
</style>
