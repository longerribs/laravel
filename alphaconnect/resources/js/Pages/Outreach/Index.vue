<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    MessageSquare,
    Send,
    Plus,
    Search,
    CheckCircle2,
    XCircle,
    Clock,
    Zap,
    Coins,
    RefreshCw,
    Smartphone,
    CreditCard,
    ArrowUpRight,
    Filter,
    PhoneCall,
    Sparkles,
    Check,
    AlertTriangle,
    ShieldAlert
} from 'lucide-vue-next';
import axios from 'axios';

const props = defineProps({
    messages: { type: Object, required: true },
    filters:  { type: Object, default: () => ({ tab: 'all', search: '' }) },
    stats:    { type: Object, default: () => ({}) },
    wallet:   { type: Object, default: () => ({ balance_units: 0, available_units: 0 }) },
    settings: { type: Object, default: () => ({}) },
});

// Search & Filtering State
const searchQuery = ref(props.filters.search || '');
const activeTab = ref(props.filters.tab || 'all');
const isSearching = ref(false);

const handleSearch = () => {
    isSearching.value = true;
    router.get(
        route('outreach.index'),
        { tab: activeTab.value, search: searchQuery.value },
        { preserveState: true, replace: true, onFinish: () => { isSearching.value = false; } }
    );
};

const switchTab = (tabKey) => {
    activeTab.value = tabKey;
    router.get(
        route('outreach.index'),
        { tab: tabKey, search: searchQuery.value },
        { preserveState: true, replace: true }
    );
};

// ─── Top-Up Modal State ──────────────────────────────────────────
const showTopupModal = ref(false);
const showAwardModal = ref(false);
const topupAmount = ref(100);
const topupPhone = ref('');
const isSubmittingTopup = ref(false);
const topupStatusMessage = ref('');
const topupState = ref('idle'); // idle | prompt_sent | polling | success | error
const checkoutRequestId = ref('');
let pollInterval = null;

// Calculate units preview based on tenant rate
const calculatedTopupUnits = computed(() => {
    const rate = Number(props.settings?.units_per_kes || 2.0);
    const markupVal = Number(props.settings?.markup_value || 25);
    const markupType = props.settings?.markup_type || 'percentage';
    
    let clientRate = rate;
    if (markupType === 'percentage') {
        clientRate = rate / (1 + (markupVal / 100));
    } else {
        clientRate = rate - markupVal;
    }
    clientRate = Math.max(0.1, clientRate);
    return Math.round(topupAmount.value * clientRate * 10) / 10;
});

const initiateTopup = async () => {
    const minVal = Number(props.settings?.min_topup || 20);
    if (!topupPhone.value || topupAmount.value < minVal) {
        alert(`Please enter a valid phone number and minimum amount of KES ${minVal}.`);
        return;
    }

    isSubmittingTopup.value = true;
    topupState.value = 'prompt_sent';
    topupStatusMessage.value = 'Sending M-Pesa prompt to phone...';

    try {
        const response = await axios.post(route('api.outreach.topup'), {
            amount: topupAmount.value,
            phone:  topupPhone.value,
        });

        if (response.data.success) {
            checkoutRequestId.value = response.data.checkout_request_id;
            topupState.value = 'polling';
            topupStatusMessage.value = 'Enter your M-Pesa PIN on your phone to complete...';
            startTopupPolling();
        } else {
            topupState.value = 'error';
            topupStatusMessage.value = response.data.message || 'Payment initiation failed.';
            isSubmittingTopup.value = false;
        }
    } catch (err) {
        topupState.value = 'error';
        topupStatusMessage.value = err.response?.data?.message || 'Failed to connect to M-Pesa gateway.';
        isSubmittingTopup.value = false;
    }
};

const startTopupPolling = () => {
    let attempts = 0;
    if (pollInterval) clearInterval(pollInterval);

    pollInterval = setInterval(async () => {
        attempts++;
        if (attempts > 20) {
            clearInterval(pollInterval);
            topupState.value = 'error';
            topupStatusMessage.value = 'Payment verification timed out. If money was deducted, balance will auto-update shortly.';
            isSubmittingTopup.value = false;
            return;
        }

        try {
            const res = await axios.get(route('api.outreach.topup.status'), {
                params: { checkout_request_id: checkoutRequestId.value },
            });

            if (res.data.status === 'completed') {
                clearInterval(pollInterval);
                topupState.value = 'success';
                topupStatusMessage.value = `Success! Credited ${res.data.units_credited} SMS units.`;
                isSubmittingTopup.value = false;
                setTimeout(() => {
                    showTopupModal.value = false;
                    topupState.value = 'idle';
                    router.reload({ only: ['wallet', 'stats'] });
                }, 2000);
            } else if (res.data.status === 'failed') {
                clearInterval(pollInterval);
                topupState.value = 'error';
                topupStatusMessage.value = 'Transaction was cancelled or failed.';
                isSubmittingTopup.value = false;
            }
        } catch (e) {
            // keep polling
        }
    }, 3000);
};

// Operator Award Units
const awardUnitsCount = ref(50);
const awardReason = ref('');
const isSubmittingAward = ref(false);

const submitAward = async () => {
    isSubmittingAward.value = true;
    try {
        const res = await axios.post(route('api.outreach.award'), {
            units:  awardUnitsCount.value,
            reason: awardReason.value,
        });
        if (res.data.success) {
            showAwardModal.value = false;
            router.reload({ only: ['wallet', 'stats'] });
        }
    } catch (e) {
        alert(e.response?.data?.message || 'Award failed');
    } finally {
        isSubmittingAward.value = false;
    }
};

// Resend Quick SMS
const isResending = ref(null);
const resendSms = async (msg) => {
    if (!confirm(`Resend message to ${msg.recipient}?`)) return;
    isResending.value = msg.id;
    try {
        await axios.post(route('api.outreach.send'), {
            message: msg.message,
            recipients: [msg.recipient],
            sender_id: props.settings?.default_sender_id || 'TALKSASA',
        });
        router.reload({ only: ['messages', 'wallet', 'stats'] });
    } catch (err) {
        alert(err.response?.data?.message || 'Resend failed');
    } finally {
        isResending.value = null;
    }
};
</script>

<template>
    <Head title="SMS Outbox • Outreach" />

    <AuthenticatedLayout>
        <div class="space-y-6 max-w-7xl mx-auto pb-12">
            <!-- ─── Top Header & Primary Action ────────────────────────── -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <span class="text-[11px] font-extrabold uppercase tracking-widest text-[var(--brand)] font-mono">
                            OUTREACH — COMMUNICATIONS
                        </span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30">
                            Subscribers
                        </span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-[var(--text-main)] tracking-tight font-space-grotesk">
                        SMS <span class="text-[var(--brand)]">outbox.</span>
                    </h1>
                </div>

                <div class="flex items-center gap-3">
                    <!-- Top-up Units Button -->
                    <button
                        @click="showTopupModal = true"
                        class="flex items-center gap-2 px-3.5 py-2 rounded-xl bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/40 text-amber-300 font-bold text-xs transition-all shadow-sm group"
                    >
                        <Coins class="w-4 h-4 text-amber-400 group-hover:rotate-12 transition-transform" />
                        <span>Top-up Wallet</span>
                        <span class="px-1.5 py-0.2 rounded bg-amber-500/30 text-[10px] text-amber-200 ml-1">
                            {{ Number(wallet.balance_units || 0).toLocaleString() }} total / {{ Number(wallet.available_units ?? (wallet.balance_units || 0)).toLocaleString() }} avail
                        </span>
                    </button>

                    <!-- Compose SMS CTA -->
                    <Link
                        :href="route('outreach.create')"
                        class="flex items-center gap-2 px-4 py-2 rounded-xl bg-[var(--brand)] hover:brightness-110 text-black font-extrabold text-xs transition-all shadow-lg shadow-[var(--brand)]/20 hover:scale-[1.02]"
                    >
                        <Send class="w-4 h-4 stroke-[2.5]" />
                        <span>+ New message</span>
                    </Link>
                </div>
            </div>

            <!-- ─── Telemetry Stat Cards ──────────────────────────────── -->
            <div class="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <!-- Today Card -->
                <div class="p-4 rounded-2xl bg-[var(--surface-card)] border border-[var(--border-card)] backdrop-blur-xl relative overflow-hidden group hover:border-[var(--brand)]/40 transition-colors">
                    <div class="flex items-center justify-between text-[var(--text-muted)] text-xs mb-2 font-mono">
                        <span>TODAY</span>
                        <Clock class="w-4 h-4 text-sky-400" />
                    </div>
                    <div class="text-2xl sm:text-3xl font-black text-[var(--text-main)] font-space-grotesk tracking-tight">
                        {{ Number(stats.total_24h || 0).toLocaleString() }}
                    </div>
                    <div class="text-[11px] text-[var(--text-muted)] mt-1 flex items-center gap-1 font-medium">
                        <span class="text-sky-500 font-bold">Sent in 24h</span> across all subscribers
                    </div>
                </div>

                <!-- Delivered Card -->
                <div class="p-4 rounded-2xl bg-[var(--surface-card)] border border-[var(--border-card)] backdrop-blur-xl relative overflow-hidden group hover:border-emerald-500/40 transition-colors">
                    <div class="flex items-center justify-between text-[var(--text-muted)] text-xs mb-2 font-mono">
                        <span>DELIVERED</span>
                        <div class="flex items-center gap-1">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                            <CheckCircle2 class="w-4 h-4 text-emerald-500" />
                        </div>
                    </div>
                    <div class="text-2xl sm:text-3xl font-black text-emerald-500 font-space-grotesk tracking-tight">
                        {{ stats.delivery_rate || 100 }}%
                    </div>
                    <div class="text-[11px] text-[var(--text-muted)] mt-1 font-medium">
                        <span class="text-emerald-500 font-bold">{{ Number(stats.delivered || 0).toLocaleString() }}</span> confirmed deliveries
                    </div>
                </div>

                <!-- Failed Card -->
                <div class="p-4 rounded-2xl bg-[var(--surface-card)] border border-[var(--border-card)] backdrop-blur-xl relative overflow-hidden group hover:border-rose-500/40 transition-colors">
                    <div class="flex items-center justify-between text-[var(--text-muted)] text-xs mb-2 font-mono">
                        <span>FAILED</span>
                        <XCircle class="w-4 h-4 text-rose-500" />
                    </div>
                    <div class="text-2xl sm:text-3xl font-black text-rose-500 font-space-grotesk tracking-tight">
                        {{ Number(stats.failed || 0).toLocaleString() }}
                    </div>
                    <div class="text-[11px] text-[var(--text-muted)] mt-1 font-medium">
                        Delivery rejected or invalid msisdn
                    </div>
                </div>

                <!-- Spend 30D Card -->
                <div class="p-4 rounded-2xl bg-[var(--surface-card)] border border-[var(--border-card)] backdrop-blur-xl relative overflow-hidden group hover:border-amber-500/40 transition-colors">
                    <div class="flex items-center justify-between text-[var(--text-muted)] text-xs mb-2 font-mono">
                        <span>SPEND 30D</span>
                        <Coins class="w-4 h-4 text-amber-500" />
                    </div>
                    <div class="text-2xl sm:text-3xl font-black text-amber-500 font-space-grotesk tracking-tight">
                        KES {{ Number(stats.spend_kes_30d || 0).toLocaleString() }}
                    </div>
                    <div class="text-[11px] text-[var(--text-muted)] mt-1 font-medium">
                        {{ Number(stats.units_spent_30d || 0).toLocaleString() }} units consumed
                    </div>
                </div>
            </div>

            <!-- ─── Table Filters & Search Controls ────────────────────── -->
            <div class="p-4 rounded-2xl bg-[var(--surface-card)] border border-[var(--border-card)] backdrop-blur-xl flex flex-col md:flex-row items-stretch md:items-center justify-between gap-4">
                <!-- Tabs -->
                <div class="flex items-center gap-1.5 p-1 rounded-xl bg-[var(--surface-hover)] border border-[var(--border-card)] overflow-x-auto select-none">
                    <button
                        @click="switchTab('all')"
                        :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap',
                            activeTab === 'all'
                                ? 'bg-[var(--brand)] text-black shadow-md'
                                : 'text-[var(--text-muted)] hover:text-[var(--text-main)]']"
                    >
                        <span>All</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px]" :class="activeTab === 'all' ? 'bg-black/20 text-black' : 'bg-[var(--surface-card)] text-[var(--text-muted)]'">
                            {{ Number(stats.total_all || 0) }}
                        </span>
                    </button>

                    <button
                        @click="switchTab('delivered')"
                        :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap',
                            activeTab === 'delivered'
                                ? 'bg-emerald-500 text-black shadow-md'
                                : 'text-[var(--text-muted)] hover:text-[var(--text-main)]']"
                    >
                        <span>Delivered</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px]" :class="activeTab === 'delivered' ? 'bg-black/20 text-black' : 'bg-[var(--surface-card)] text-[var(--text-muted)]'">
                            {{ Number(stats.delivered || 0) }}
                        </span>
                    </button>

                    <button
                        @click="switchTab('pending')"
                        :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap',
                            activeTab === 'pending'
                                ? 'bg-amber-500 text-black shadow-md'
                                : 'text-[var(--text-muted)] hover:text-[var(--text-main)]']"
                    >
                        <span>Pending</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px]" :class="activeTab === 'pending' ? 'bg-black/20 text-black' : 'bg-[var(--surface-card)] text-[var(--text-muted)]'">
                            {{ Number(stats.pending || 0) }}
                        </span>
                    </button>

                    <button
                        @click="switchTab('failed')"
                        :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap',
                            activeTab === 'failed'
                                ? 'bg-rose-500 text-[var(--text-main)] shadow-md'
                                : 'text-[var(--text-muted)] hover:text-[var(--text-main)]']"
                    >
                        <span>Failed</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px]" :class="activeTab === 'failed' ? 'bg-black/30 text-[var(--text-main)]' : 'bg-[var(--surface-card)] text-[var(--text-muted)]'">
                            {{ Number(stats.failed || 0) }}
                        </span>
                    </button>
                </div>

                <!-- Search Input -->
                <div class="flex items-center gap-2 flex-1 max-w-md">
                    <div class="relative w-full">
                        <Search class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-2.5" />
                        <input
                            v-model="searchQuery"
                            @keyup.enter="handleSearch"
                            type="text"
                            placeholder="Search phone, message, subscriber..."
                            class="oled-input w-full pl-10 pr-20 py-1.5 text-xs focus:outline-none bg-[var(--surface-hover)]"
                        />
                        <button
                            v-if="searchQuery"
                            @click="searchQuery = ''; handleSearch()"
                            class="absolute right-2.5 top-1.5 text-[10px] text-[var(--text-muted)] hover:text-[var(--text-main)] uppercase font-mono px-1.5 py-0.5 rounded bg-[var(--surface-hover)]"
                        >
                            Clear
                        </button>
                    </div>

                    <button
                        @click="handleSearch"
                        class="p-2 rounded-xl bg-[var(--surface-hover)] hover:bg-[var(--surface-card)] text-[var(--text-main)] border border-[var(--border-card)] transition-colors"
                        title="Filter"
                    >
                        <Filter class="w-4 h-4" />
                    </button>
                </div>
            </div>

            <!-- ─── Messages Outbox Table ─────────────────────────────── -->
            <div class="rounded-2xl bg-[var(--surface-card)] border border-[var(--border-card)] backdrop-blur-xl overflow-hidden shadow-xl">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-[var(--border-card)] bg-[var(--surface-hover)] text-[var(--text-muted)] font-mono text-[10px] uppercase tracking-wider">
                                <th class="py-3 px-4">Recipient</th>
                                <th class="py-3 px-4">Message Body</th>
                                <th class="py-3 px-4 text-center">Units</th>
                                <th class="py-3 px-4">Sender ID</th>
                                <th class="py-3 px-4">Status</th>
                                <th class="py-3 px-4">Sent At</th>
                                <th class="py-3 px-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--border-card)]">
                            <tr v-if="messages.data.length === 0">
                                <td colspan="7" class="py-12 text-center text-[var(--text-muted)]">
                                    <div class="flex flex-col items-center justify-center gap-3">
                                        <div class="w-12 h-12 rounded-2xl bg-[var(--surface-hover)] border border-[var(--border-card)]/50 flex items-center justify-center text-[var(--text-muted)]">
                                            <MessageSquare class="w-6 h-6 stroke-[1.5]" />
                                        </div>
                                        <div class="font-bold text-[var(--text-main)] text-sm">No SMS records found</div>
                                        <p class="text-xs text-[var(--text-muted)] max-w-sm">
                                            No messages match your selected filters. Start a new outreach campaign to engage your subscribers.
                                        </p>
                                        <Link
                                            :href="route('outreach.create')"
                                            class="mt-2 px-4 py-2 rounded-xl bg-[var(--brand)] text-black font-bold text-xs hover:brightness-110 transition-all"
                                        >
                                            Compose First SMS
                                        </Link>
                                    </div>
                                </td>
                            </tr>

                            <tr
                                v-for="msg in messages.data"
                                :key="msg.id"
                                class="hover:bg-[var(--surface-hover)]/30 transition-colors group"
                            >
                                <!-- Recipient -->
                                <td class="py-3.5 px-4 font-mono">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-7 h-7 rounded-lg bg-[var(--brand)]/10 border border-[var(--brand)]/20 text-[var(--brand)] flex items-center justify-center font-bold text-xs shrink-0">
                                            {{ msg.customer?.name ? msg.customer.name.charAt(0).toUpperCase() : '#' }}
                                        </div>
                                        <div>
                                            <div class="font-bold text-[var(--text-main)] leading-tight">
                                                {{ msg.customer?.name || 'Subscriber' }}
                                            </div>
                                            <div class="text-[11px] text-[var(--text-muted)] flex items-center gap-1.5">
                                                <span>{{ msg.recipient }}</span>
                                                <span v-if="msg.customer?.account_number" class="text-[9px] px-1 py-0.2 rounded bg-[var(--surface-hover)] text-[var(--text-muted)] border border-[var(--border-card)]">
                                                    {{ msg.customer.account_number }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Message Body -->
                                <td class="py-3.5 px-4 max-w-xs md:max-w-md">
                                    <div class="text-[var(--text-main)] line-clamp-2 text-xs leading-relaxed">
                                        {{ msg.message }}
                                    </div>
                                    <div class="text-[10px] text-[var(--text-muted)] font-mono mt-0.5">
                                        Ref: {{ msg.request_reference }}
                                    </div>
                                </td>

                                <!-- Units / Segments -->
                                <td class="py-3.5 px-4 text-center font-mono">
                                    <span class="px-2 py-0.5 rounded-md bg-[var(--surface-hover)] border border-[var(--border-card)] text-amber-300 font-bold text-[11px]">
                                        {{ msg.estimated_segments || 1 }} seg
                                    </span>
                                </td>

                                <!-- Sender ID -->
                                <td class="py-3.5 px-4 font-mono">
                                    <span class="px-2 py-0.5 rounded-md bg-[var(--brand)]/10 text-[var(--brand)] border border-[var(--brand)]/20 text-[10px] font-bold uppercase">
                                        {{ msg.sender_id || 'TALKSASA' }}
                                    </span>
                                </td>

                                <!-- Status Badge -->
                                <td class="py-3.5 px-4">
                                    <div v-if="msg.delivery_status === 'delivered' || msg.status === 'completed'" class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 text-[10px] font-bold">
                                        <Check class="w-3 h-3 text-emerald-400 stroke-[3]" />
                                        <span>Delivered</span>
                                    </div>
                                    <div v-else-if="msg.delivery_status === 'failed' || msg.status === 'failed'" class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg bg-rose-500/15 border border-rose-500/30 text-rose-300 text-[10px] font-bold">
                                        <XCircle class="w-3 h-3 text-rose-400 stroke-[2.5]" />
                                        <span>Failed</span>
                                    </div>
                                    <div v-else-if="msg.status === 'accepted'" class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg bg-sky-500/15 border border-sky-500/30 text-sky-300 text-[10px] font-bold">
                                        <Clock class="w-3 h-3 text-sky-400 stroke-[2.5] animate-spin" />
                                        <span>Sent to Provider</span>
                                    </div>
                                    <div v-else class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg bg-amber-500/15 border border-amber-500/30 text-amber-300 text-[10px] font-bold">
                                        <Clock class="w-3 h-3 text-amber-400 stroke-[2.5]" />
                                        <span>Queued</span>
                                    </div>
                                </td>

                                <!-- Sent At -->
                                <td class="py-3.5 px-4 font-mono text-[11px] text-[var(--text-muted)] whitespace-nowrap">
                                    <div>{{ new Date(msg.created_at).toLocaleDateString() }}</div>
                                    <div class="text-[10px] text-[var(--text-muted)]">{{ new Date(msg.created_at).toLocaleTimeString() }}</div>
                                </td>

                                <!-- Actions -->
                                <td class="py-3.5 px-4 text-right">
                                    <button
                                        @click="resendSms(msg)"
                                        :disabled="isResending === msg.id"
                                        class="p-1.5 rounded-lg bg-[var(--surface-hover)] hover:bg-[var(--surface-card)] text-[var(--text-main)] transition-colors disabled:opacity-50"
                                        title="Resend this message"
                                    >
                                        <RefreshCw class="w-3.5 h-3.5" :class="isResending === msg.id ? 'animate-spin' : ''" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <div v-if="messages.links && messages.links.length > 3" class="px-4 py-3 border-t border-[var(--border-card)] bg-[var(--surface-hover)] flex items-center justify-between">
                    <div class="text-xs text-[var(--text-muted)] font-mono">
                        Showing {{ messages.from || 0 }} to {{ messages.to || 0 }} of {{ messages.total || 0 }} messages
                    </div>

                    <div class="flex items-center gap-1">
                        <Link
                            v-for="(link, i) in messages.links"
                            :key="i"
                            :href="link.url || '#'"
                            :class="['px-2.5 py-1 rounded-lg text-xs font-mono transition-all',
                                link.active
                                    ? 'bg-[var(--brand)] text-black font-bold'
                                    : (link.url ? 'text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)]' : 'text-[var(--text-muted)]/70 cursor-not-allowed')]"
                            v-html="link.label"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- ─── M-Pesa Top-Up Modal ─────────────────────────────────────── -->
        <div v-if="showTopupModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-md animate-in fade-in duration-200">
            <div class="bg-[var(--surface-card)] border border-[var(--border-card)] rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-5 relative">
                <div class="flex items-center justify-between pb-3 border-b border-[var(--border-card)]">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-amber-500/15 border border-amber-500/30 text-amber-400">
                            <Coins class="w-5 h-5" />
                        </div>
                        <div>
                            <h3 class="font-extrabold text-[var(--text-main)] text-base font-space-grotesk">Buy SMS Units</h3>
                            <p class="text-xs text-[var(--text-muted)]">Instant Safaricom M-Pesa STK Push</p>
                        </div>
                    </div>
                    <button @click="showTopupModal = false" class="text-[var(--text-muted)] hover:text-[var(--text-main)] p-1 rounded-lg">
                        <XCircle class="w-5 h-5" />
                    </button>
                </div>

                <div class="space-y-4">
                    <!-- Amount Input -->
                    <div>
                        <label class="block text-xs font-bold text-[var(--text-main)] font-mono mb-1.5 uppercase">
                            Top-up Amount (KES)
                        </label>
                        <div class="relative">
                            <input
                                v-model.number="topupAmount"
                                type="number"
                                min="20"
                                step="10"
                                class="oled-input w-full px-3.5 py-2 text-sm font-bold text-[var(--text-main)]"
                                placeholder="e.g. 50"
                            />
                            <div class="absolute right-3 top-2 text-xs text-amber-400 font-mono font-bold">
                                ≈ {{ calculatedTopupUnits }} Units
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2 mt-2">
                            <button
                                v-for="preset in [20, 50, 100, 200, 500]"
                                :key="preset"
                                @click="topupAmount = preset"
                                type="button"
                                class="px-2.5 py-1 rounded-lg text-xs font-mono border transition-all"
                                :class="topupAmount === preset ? 'bg-amber-500/20 border-amber-500/50 text-amber-300 font-bold' : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'"
                            >
                                KES {{ preset }}
                            </button>
                        </div>
                    </div>

                    <!-- M-Pesa Phone Number -->
                    <div>
                        <label class="block text-xs font-bold text-[var(--text-main)] font-mono mb-1.5 uppercase">
                            M-Pesa Phone Number
                        </label>
                        <div class="relative">
                            <Smartphone class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-3" />
                            <input
                                v-model="topupPhone"
                                type="tel"
                                placeholder="07XXXXXXXX or 2547XXXXXXXX"
                                class="oled-input w-full pl-10 pr-3.5 py-2 text-sm font-mono text-[var(--text-main)]"
                            />
                        </div>
                    </div>

                    <!-- Live Progress / Status Notice -->
                    <div v-if="topupState !== 'idle'" class="p-3.5 rounded-xl border text-xs flex items-center gap-3"
                        :class="[
                            topupState === 'polling' || topupState === 'prompt_sent' ? 'bg-amber-950/40 border-amber-500/30 text-amber-300' : '',
                            topupState === 'success' ? 'bg-emerald-950/40 border-emerald-500/30 text-emerald-300' : '',
                            topupState === 'error' ? 'bg-rose-950/40 border-rose-500/30 text-rose-300' : ''
                        ]"
                    >
                        <RefreshCw v-if="topupState === 'polling' || topupState === 'prompt_sent'" class="w-4 h-4 animate-spin shrink-0 text-amber-400" />
                        <CheckCircle2 v-else-if="topupState === 'success'" class="w-4 h-4 text-emerald-400 shrink-0" />
                        <AlertTriangle v-else class="w-4 h-4 text-rose-400 shrink-0" />
                        <span class="font-medium">{{ topupStatusMessage }}</span>
                    </div>
                </div>

                <div class="pt-3 border-t border-[var(--border-card)] flex items-center justify-end gap-3">
                    <button
                        @click="showTopupModal = false"
                        type="button"
                        class="px-4 py-2 rounded-xl text-xs font-semibold text-[var(--text-muted)] hover:text-[var(--text-main)]"
                    >
                        Cancel
                    </button>
                    <button
                        @click="initiateTopup"
                        :disabled="isSubmittingTopup"
                        class="px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-black font-extrabold text-xs transition-all shadow-lg shadow-amber-500/20 disabled:opacity-50 flex items-center gap-2"
                    >
                        <RefreshCw v-if="isSubmittingTopup" class="w-4 h-4 animate-spin" />
                        <span>Send STK Push (KES {{ topupAmount }})</span>
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
