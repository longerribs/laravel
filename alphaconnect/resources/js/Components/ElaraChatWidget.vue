<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Sparkles, Send, Loader2, X, MessageSquarePlus } from 'lucide-vue-next';

const open = ref(false);
const input = ref('');
const isLoading = ref(false);
const error = ref('');
const conversationId = ref(null);
const suggestions = ref([]);
const suggestionsVisible = ref(true);
const isLoadingSuggestions = ref(false);
const thread = ref(null);
const billingStatus = ref(null);
let suggestionTimer = null;
let suggestionRequestId = 0;

const fetchBillingStatus = async () => {
    try {
        if (typeof route === 'function') {
            const data = await aiFetch(route('ai.billing.status'));
            billingStatus.value = data;
        }
    } catch {
        // Silent fallback
    }
};
const messages = ref([
    {
        role: 'assistant',
        content: "Hello! I'm Elara, your ALPHACONNECT assistant. What can I help you with?",
    },
]);

const persistState = () => {
    try {
        const payload = { conversationId: conversationId.value, messages: messages.value };
        localStorage.setItem('elara-chat-state', JSON.stringify(payload));
    } catch (error) {
        // Keep chat usable when browser storage is unavailable or full.
    }
};

const restoreState = () => {
    try {
        const saved = localStorage.getItem('elara-chat-state');
        if (!saved) return;

        const parsed = JSON.parse(saved);
        if (parsed?.messages?.length) {
            messages.value = parsed.messages;
        }
        if (parsed?.conversationId) {
            conversationId.value = parsed.conversationId;
        }
    } catch (error) {
        // Ignore malformed cached state.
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

watch(conversationId, () => {
    persistState();
});

const loadSuggestions = async (context = '') => {
    if (typeof route !== 'function') return;

    const requestId = ++suggestionRequestId;
    isLoadingSuggestions.value = true;

    try {
        const url = route('ai.suggestions', context ? { context } : {});
        const data = await aiFetch(url, { method: 'GET' });

        if (requestId === suggestionRequestId) {
            suggestions.value = Array.isArray(data.suggestions) ? data.suggestions : [];
            suggestionsVisible.value = suggestions.value.length > 0;
            if (data.billing_status) billingStatus.value = data.billing_status;
        }
    } catch (err) {
        console.warn('ELARA suggestions could not be loaded:', err.message);
        fetchBillingStatus();
    } finally {
        if (requestId === suggestionRequestId) {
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
    if (!value || isLoading.value) return;

    const nextMessage = { role: 'user', content: value };
    messages.value.push(nextMessage);
    scrollThreadToBottom();
    persistState();
    input.value = '';
    isLoading.value = true;
    error.value = '';

    try {
        await streamChat(value);
    } catch (err) {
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
        isLoading.value = false;
        persistState();
        loadSuggestions(value);
    }
};

const streamChat = async (message) => {
    const response = await fetch(route('ai.chat.stream'), {
        method: 'POST',
        credentials: 'same-origin',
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

    const handleFrame = (frame) => {
        const lines = frame.split(/\r?\n/);
        const eventName = lines.find((line) => line.startsWith('event:'))?.slice(6).trim();
        const dataLine = lines.find((line) => line.startsWith('data:'))?.slice(5).trim();
        if (!dataLine) return;

        const payload = JSON.parse(dataLine);
        if (eventName === 'start') {
            conversationId.value = payload.conversation_id;
        } else if (eventName === 'token') {
            if (assistantIndex === null) {
                messages.value.push({ role: 'assistant', content: '', streaming: true });
                assistantIndex = messages.value.length - 1;
            }
            messages.value[assistantIndex].content += payload.text || '';
            scrollThreadToBottom();
        } else if (eventName === 'done') {
            if (assistantIndex !== null) {
                delete messages.value[assistantIndex].streaming;
            }
            if (payload.billing_status) {
                billingStatus.value = payload.billing_status;
            }
        } else if (eventName === 'error') {
            throw new Error(payload.message || 'The assistant could not finish this response.');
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
        if (assistantIndex !== null) {
            messages.value.splice(assistantIndex, 1);
        }
        throw streamError;
    }
};

const toggleSuggestions = () => {
    suggestionsVisible.value = !suggestionsVisible.value;
    if (suggestionsVisible.value && suggestions.value.length === 0) {
        loadSuggestions(input.value.trim());
    }
};

const resetChat = () => {
    conversationId.value = null;
    messages.value = [{
        role: 'assistant',
        content: "Hello! I'm Elara, your ALPHACONNECT assistant. What can I help you with?",
    }];
    localStorage.removeItem('elara-chat-state');
    loadSuggestions();
};

onMounted(() => {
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
                    <button type="button" class="rounded-md p-1.5 text-[var(--text-muted)] hover:bg-[var(--surface-card)]" @click="resetChat">
                        <MessageSquarePlus class="h-4 w-4" />
                    </button>
                    <button type="button" class="rounded-md p-1.5 text-[var(--text-muted)] hover:bg-[var(--surface-card)]" @click="open = false">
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

            <div ref="thread" class="elara-thread space-y-3 overflow-y-auto bg-[var(--bg-oled)]/60 p-3">
                <div v-for="(message, index) in messages" :key="index" class="flex" :class="message.role === 'user' ? 'justify-end' : 'justify-start'">
                    <div
                        class="elara-bubble max-w-[85%] rounded-2xl border px-3 py-2 text-sm leading-relaxed whitespace-pre-line"
                        :class="message.role === 'user' ? 'elara-bubble-user' : 'elara-bubble-assistant'"
                    >
                        {{ message.content }}
                    </div>
                </div>

                <div v-if="isLoading" class="flex justify-start">
                    <div class="flex items-center gap-2 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] px-3 py-2 text-sm text-[var(--text-muted)]">
                        <Loader2 class="h-4 w-4 animate-spin text-[var(--brand)]" />
                        Thinking...
                    </div>
                </div>

                <div v-if="error" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-300">
                    {{ error }}
                </div>
            </div>

            <div class="border-t border-[var(--border-card)] p-3">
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
    width: min(360px, calc(100vw - 2.5rem));
    max-height: min(680px, calc(100dvh - 2rem));
    border-color: color-mix(in srgb, var(--brand) 24%, var(--border-card));
    color: var(--text-main);
    background: var(--surface-card);
    box-shadow: 0 18px 56px color-mix(in srgb, var(--brand) 12%, transparent), 0 8px 26px rgb(0 0 0 / 24%);
}

.elara-thread {
    max-height: min(420px, calc(100dvh - 16rem));
    min-height: 180px;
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
