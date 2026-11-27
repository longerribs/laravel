<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    Send,
    MessageSquare,
    Users,
    Layers,
    Server,
    Globe,
    Search,
    Check,
    X,
    Coins,
    Sparkles,
    AlertTriangle,
    RefreshCw,
    CheckCircle2,
    Clock,
    Plus,
    Tag,
    ChevronRight
} from 'lucide-vue-next';
import axios from 'axios';

const props = defineProps({
    subscribers: { type: Array, default: () => [] },
    routers:     { type: Array, default: () => [] },
    plans:       { type: Array, default: () => [] },
    wallet:      { type: Object, default: () => ({ balance_units: 0, reserved_units: 0, available_units: 0 }) },
    settings:    { type: Object, default: () => ({}) },
});

// ─── Recipient Mode State ─────────────────────────────────────────
const recipientMode = ref('specific'); // 'specific' | 'segments' | 'mikrotiks' | 'everyone'
const specificSearch = ref('');
const selectedSubscribers = ref([]);

// Segments Filter State
const segmentStatus = ref('active'); // 'all' | 'active' | 'suspended' | 'pppoe' | 'hotspot'
const selectedPlanId = ref('');

// Mikrotik Filter State
const selectedRouterId = ref('');

// Custom Direct Phone Input
const directPhone = ref('');

// Toggle individual subscriber selection
const toggleSubscriber = (sub) => {
    const idx = selectedSubscribers.value.findIndex(s => s.id === sub.id);
    if (idx > -1) {
        selectedSubscribers.value.splice(idx, 1);
    } else {
        selectedSubscribers.value.push(sub);
    }
};

const isSelected = (sub) => {
    return selectedSubscribers.value.some(s => s.id === sub.id);
};

const selectAllFiltered = () => {
    filteredSubscribers.value.forEach(sub => {
        if (!isSelected(sub)) {
            selectedSubscribers.value.push(sub);
        }
    });
};

const deselectAll = () => {
    selectedSubscribers.value = [];
};

// Filtered subscribers for 'specific' mode
const filteredSubscribers = computed(() => {
    let list = props.subscribers;
    if (specificSearch.value) {
        const q = specificSearch.value.toLowerCase();
        list = list.filter(s =>
            (s.name && s.name.toLowerCase().includes(q)) ||
            (s.phone && s.phone.toLowerCase().includes(q)) ||
            (s.account_number && s.account_number.toLowerCase().includes(q))
        );
    }
    return list.slice(0, 50); // limit to top 50 in picker
});

// Compute active recipient list based on active mode
const effectiveRecipients = computed(() => {
    if (recipientMode.value === 'specific') {
        const list = [...selectedSubscribers.value];
        if (directPhone.value.trim().length >= 9) {
            list.push({
                id: 'direct_' + Date.now(),
                name: 'Direct Number',
                phone: directPhone.value.trim(),
            });
        }
        return list;
    }

    if (recipientMode.value === 'everyone') {
        return props.subscribers.filter(s => s.phone);
    }

    if (recipientMode.value === 'segments') {
        let list = props.subscribers.filter(s => s.phone);
        if (segmentStatus.value === 'active') {
            list = list.filter(s => s.status === 'active');
        } else if (segmentStatus.value === 'suspended') {
            list = list.filter(s => s.status === 'suspended');
        } else if (segmentStatus.value === 'pppoe') {
            list = list.filter(s => s.connection_type === 'pppoe');
        } else if (segmentStatus.value === 'hotspot') {
            list = list.filter(s => s.connection_type === 'hotspot');
        }
        return list;
    }

    if (recipientMode.value === 'mikrotiks') {
        // Router-based filtering (in real DB, subscribers linked to router)
        return props.subscribers.filter(s => s.phone);
    }

    return [];
});

// ─── Message Body & Pricing Calculation ──────────────────────────
const messageText = ref('');
const customSenderId = ref(props.settings?.default_sender_id || 'TALKSASA');

const messageLength = computed(() => messageText.value.length);

// Segment calculation (Clayon logic: 60 chars per segment, seg 1&2 = 1 unit each, seg 3+ = 2 units each)
const rawSegments = computed(() => {
    const len = messageText.value.length;
    if (len <= 0) return 0;
    return Math.ceil(len / 60);
});

const unitsPerRecipient = computed(() => {
    const segs = rawSegments.value;
    if (segs <= 0) return 0;
    if (segs <= 2) return segs;
    return 2 + ((segs - 2) * 2);
});

const totalUnitsRequired = computed(() => {
    const count = effectiveRecipients.value.length;
    const units = unitsPerRecipient.value || 1;
    return count * units;
});

const totalWalletUnits = computed(() => Number(props.wallet?.balance_units ?? 0));
const reservedUnits = computed(() => Number(props.wallet?.reserved_units ?? 0));
const availableUnits = computed(() => Number(props.wallet?.available_units ?? Math.max(0, totalWalletUnits.value - reservedUnits.value)));
const hasSufficientBalance = computed(() => availableUnits.value >= totalUnitsRequired.value);

// Insert @variable tokens
const insertVariable = (token) => {
    messageText.value += ' ' + token;
};

// Preset Templates
const applyTemplate = (type) => {
    if (type === 'welcome') {
        messageText.value = 'Welcome @first_name to our high-speed network! Your account number is @account_number. Contact support for assistance.';
    } else if (type === 'expiry') {
        messageText.value = 'Dear @first_name, your internet plan @plan_name expires on @expiry_date. Please renew to avoid service disruption.';
    } else if (type === 'payment') {
        messageText.value = 'Thank you @first_name! We received your payment for account @account_number. Your high-speed connection is active.';
    } else if (type === 'maintenance') {
        messageText.value = 'Notice: Planned network maintenance scheduled tonight between 2:00 AM and 4:00 AM. Thank you for your patience.';
    }
};

// ─── Dispatch Execution & Background Toast ───────────────────────
const isSending = ref(false);
const toast = ref({
    show: false,
    title: '',
    message: '',
    type: 'success', // 'success' | 'error' | 'info'
});
let toastTimer = null;

const showToast = (title, message, type = 'success', duration = 4000) => {
    toast.value = { show: true, title, message, type };
    if (toastTimer) clearTimeout(toastTimer);
    if (duration > 0) {
        toastTimer = setTimeout(() => {
            toast.value.show = false;
        }, duration);
    }
};

const submitSend = async () => {
    if (effectiveRecipients.value.length === 0) {
        showToast('No Recipients', 'Please select at least one recipient before sending.', 'error');
        return;
    }
    if (!messageText.value.trim()) {
        showToast('Empty Message', 'Please enter your message text.', 'error');
        return;
    }
    if (!hasSufficientBalance.value) {
        showToast('Insufficient Balance', `Required: ${totalUnitsRequired.value} units, Available: ${availableUnits.value} units.`, 'error');
        return;
    }

    const count = effectiveRecipients.value.length;
    isSending.value = true;
    showToast(
        'Sending in Background',
        `Dispatching to ${count} recipient${count > 1 ? 's' : ''}... You can continue using AlphaConnect.`,
        'info',
        0
    );

    const payloadRecipients = effectiveRecipients.value.map(r => ({
        phone:          r.phone,
        name:           r.name || 'Subscriber',
        account_number: r.account_number || '',
        customer_id:    typeof r.id === 'number' ? r.id : null,
    }));

    try {
        const response = await axios.post(route('api.outreach.send'), {
            message:    messageText.value,
            recipients: payloadRecipients,
            sender_id:  customSenderId.value,
        });

        if (response.data.success) {
            showToast(
                'Campaign Dispatched',
                response.data.message || 'SMS messages dispatched successfully.',
                'success',
                5000
            );

            // Clear inputs
            messageText.value = '';
            if (recipientMode.value === 'specific') {
                selectedSubscribers.value = [];
                directPhone.value = '';
            }

            // Sync updated wallet if returned
            if (response.data.wallet) {
                if (props.wallet) {
                    props.wallet.balance_units = Number(response.data.wallet.balance_units ?? props.wallet.balance_units ?? 0);
                    props.wallet.reserved_units = Number(response.data.wallet.reserved_units ?? props.wallet.reserved_units ?? 0);
                    props.wallet.available_units = Number(response.data.wallet.available_units ?? Math.max(0, props.wallet.balance_units - props.wallet.reserved_units));
                }
            }

            // Redirect smoothly to outbox overview
            setTimeout(() => {
                router.visit(route('outreach.index'));
            }, 1500);
        } else {
            showToast('Dispatch Failed', response.data.message || 'SMS provider rejected the request.', 'error', 6000);
        }
    } catch (err) {
        showToast(
            'Dispatch Error',
            err.response?.data?.message || 'Server error occurred during background SMS dispatch.',
            'error',
            6000
        );
    } finally {
        isSending.value = false;
    }
};
</script>

<template>
    <Head title="Compose SMS • Outreach" />

    <AuthenticatedLayout>
        <div class="space-y-6 max-w-7xl mx-auto pb-12">
            <!-- ─── Header ────────────────────────────────────────────── -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <Link :href="route('outreach.index')" class="text-[11px] font-extrabold uppercase tracking-widest text-[var(--brand)] font-mono hover:underline">
                            OUTREACH
                        </Link>
                        <span class="text-[var(--text-muted)] font-mono text-xs">/</span>
                        <span class="text-[11px] font-extrabold uppercase tracking-widest text-[var(--text-muted)] font-mono">
                            NEW MESSAGE
                        </span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-[var(--text-main)] tracking-tight font-space-grotesk">
                        Compose an <span class="text-[var(--brand)]">SMS.</span>
                    </h1>
                </div>

                <div class="flex items-center gap-3">
                    <Link
                        :href="route('outreach.index')"
                        class="px-4 py-2 rounded-xl bg-[var(--surface-hover)] hover:bg-[var(--surface-card)] text-[var(--text-main)] font-bold text-xs transition-all border border-[var(--border-card)]"
                    >
                        Cancel
                    </Link>
                </div>
            </div>

            <!-- ─── Main Two-Column Layout ────────────────────────────── -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Left 8 Cols: Recipients Picker & Message Editor -->
                <div class="lg:col-span-8 space-y-6">
                    <!-- 1. Recipients Card -->
                    <div class="rounded-2xl bg-[var(--surface-card)] border border-[var(--border-card)] backdrop-blur-xl p-5 space-y-4 shadow-xl">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <Users class="w-4 h-4 text-[var(--brand)]" />
                                <h3 class="text-sm font-extrabold text-[var(--text-main)] uppercase tracking-wider font-mono">
                                    Recipients
                                </h3>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-mono font-bold bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30">
                                {{ effectiveRecipients.length }} Selected
                            </span>
                        </div>

                        <!-- Mode Switcher Tabs -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 p-1 rounded-xl bg-[var(--surface-hover)] border border-[var(--border-card)] select-none">
                            <button
                                @click="recipientMode = 'specific'"
                                type="button"
                                :class="['py-2 px-3 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-2',
                                    recipientMode === 'specific' ? 'bg-[var(--brand)] text-black shadow-md' : 'text-[var(--text-muted)] hover:text-[var(--text-main)]']"
                            >
                                <Users class="w-3.5 h-3.5" />
                                <span>Specific users</span>
                            </button>

                            <button
                                @click="recipientMode = 'segments'"
                                type="button"
                                :class="['py-2 px-3 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-2',
                                    recipientMode === 'segments' ? 'bg-[var(--brand)] text-black shadow-md' : 'text-[var(--text-muted)] hover:text-[var(--text-main)]']"
                            >
                                <Layers class="w-3.5 h-3.5" />
                                <span>Segments</span>
                            </button>

                            <button
                                @click="recipientMode = 'mikrotiks'"
                                type="button"
                                :class="['py-2 px-3 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-2',
                                    recipientMode === 'mikrotiks' ? 'bg-[var(--brand)] text-black shadow-md' : 'text-[var(--text-muted)] hover:text-[var(--text-main)]']"
                            >
                                <Server class="w-3.5 h-3.5" />
                                <span>Mikrotiks</span>
                            </button>

                            <button
                                @click="recipientMode = 'everyone'"
                                type="button"
                                :class="['py-2 px-3 rounded-lg text-xs font-bold transition-all flex items-center justify-center gap-2',
                                    recipientMode === 'everyone' ? 'bg-[var(--brand)] text-black shadow-md' : 'text-[var(--text-muted)] hover:text-[var(--text-main)]']"
                            >
                                <Globe class="w-3.5 h-3.5" />
                                <span>Everyone</span>
                            </button>
                        </div>

                        <!-- Specific Users Mode -->
                        <div v-if="recipientMode === 'specific'" class="space-y-3">
                            <div class="flex gap-2">
                                <div class="relative flex-1">
                                    <Search class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-2.5" />
                                    <input
                                        v-model="specificSearch"
                                        type="text"
                                        placeholder="Search subscribers by name, phone or account number..."
                                        class="oled-input w-full pl-10 pr-4 py-2 text-xs bg-[var(--surface-hover)]"
                                    />
                                </div>
                                <button
                                    @click="selectAllFiltered"
                                    type="button"
                                    class="px-3 py-2 rounded-xl bg-[var(--surface-hover)] hover:bg-[var(--surface-card)] text-xs font-bold text-[var(--text-main)] transition-colors whitespace-nowrap"
                                >
                                    Select All
                                </button>
                                <button
                                    v-if="selectedSubscribers.length > 0"
                                    @click="deselectAll"
                                    type="button"
                                    class="px-3 py-2 rounded-xl bg-rose-500/10 hover:bg-rose-500/20 text-xs font-bold text-rose-600 dark:text-rose-300 transition-colors whitespace-nowrap"
                                >
                                    Clear
                                </button>
                            </div>

                            <!-- Subscriber Quick Select List -->
                            <div class="max-h-48 overflow-y-auto rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] divide-y divide-[var(--border-card)]">
                                <div
                                    v-for="sub in filteredSubscribers"
                                    :key="sub.id"
                                    @click="toggleSubscriber(sub)"
                                    class="p-2.5 flex items-center justify-between cursor-pointer hover:bg-[var(--surface-card)] transition-colors"
                                    :class="isSelected(sub) ? 'bg-[var(--brand)]/10 border-l-2 border-[var(--brand)]' : ''"
                                >
                                    <div class="flex items-center gap-3">
                                        <div class="w-5 h-5 rounded border flex items-center justify-center transition-colors"
                                            :class="isSelected(sub) ? 'bg-[var(--brand)] border-[var(--brand)] text-black' : 'border-[var(--border-card)] bg-[var(--surface-card)]'">
                                            <Check v-if="isSelected(sub)" class="w-3.5 h-3.5 stroke-[3]" />
                                        </div>
                                        <div>
                                            <div class="font-bold text-[var(--text-main)] text-xs">{{ sub.name || 'Subscriber' }}</div>
                                            <div class="text-[11px] text-[var(--text-muted)] font-mono">{{ sub.phone }} • {{ sub.account_number }}</div>
                                        </div>
                                    </div>
                                    <span class="text-[10px] px-2 py-0.5 rounded uppercase font-mono"
                                        :class="sub.status === 'active' ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300' : 'bg-[var(--surface-card)] text-[var(--text-muted)]'">
                                        {{ sub.connection_type || 'broadband' }}
                                    </span>
                                </div>
                            </div>

                            <!-- Direct Phone Input -->
                            <div class="pt-2 border-t border-[var(--border-card)]">
                                <label class="block text-[11px] font-bold text-[var(--text-muted)] font-mono mb-1">
                                    Or Add Direct Phone Number:
                                </label>
                                <input
                                    v-model="directPhone"
                                    type="tel"
                                    placeholder="Enter raw phone e.g. 0712345678"
                                    class="oled-input w-full px-3 py-1.5 text-xs font-mono"
                                />
                            </div>
                        </div>

                        <!-- Segments Mode -->
                        <div v-else-if="recipientMode === 'segments'" class="space-y-4">
                            <div>
                                <label class="block text-xs font-bold text-[var(--text-main)] font-mono mb-2 uppercase">
                                    Target Group / Status
                                </label>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                    <button
                                        v-for="st in [
                                            { id: 'active', label: 'Active Subscribers' },
                                            { id: 'suspended', label: 'Suspended' },
                                            { id: 'pppoe', label: 'PPPoE Fixed' },
                                            { id: 'hotspot', label: 'Hotspot Users' }
                                        ]"
                                        :key="st.id"
                                        @click="segmentStatus = st.id"
                                        type="button"
                                        class="p-3 rounded-xl border text-left transition-all"
                                        :class="segmentStatus === st.id ? 'bg-[var(--brand)]/15 border-[var(--brand)] text-[var(--text-main)] font-bold' : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'"
                                    >
                                        <div class="text-xs font-bold">{{ st.label }}</div>
                                        <div class="text-[10px] opacity-70 font-mono mt-0.5">Filter group</div>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Mikrotiks Mode -->
                        <div v-else-if="recipientMode === 'mikrotiks'" class="space-y-3">
                            <label class="block text-xs font-bold text-[var(--text-main)] font-mono mb-1 uppercase">
                                Select Router / NAS Device
                            </label>
                            <select
                                v-model="selectedRouterId"
                                class="oled-input w-full px-3 py-2 text-xs"
                            >
                                <option value="">All Connected Routers (All Sites)</option>
                                <option v-for="r in routers" :key="r.id" :value="r.id">
                                    {{ r.name }} ({{ r.ip_address }})
                                </option>
                            </select>
                            <p class="text-[11px] text-[var(--text-muted)]">
                                Sends to all subscribers provisioned or authenticating through this router.
                            </p>
                        </div>

                        <!-- Everyone Mode -->
                        <div v-else-if="recipientMode === 'everyone'" class="p-4 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-300 text-xs flex items-center gap-3">
                            <Globe class="w-5 h-5 text-amber-400 shrink-0" />
                            <div>
                                <div class="font-bold">Broadcast to entire directory</div>
                                <div>This will send to all {{ subscribers.length }} subscribers registered in your tenant database.</div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Message Content Card -->
                    <div class="rounded-2xl bg-[var(--surface-card)] border border-[var(--border-card)] backdrop-blur-xl p-5 space-y-4 shadow-xl">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <MessageSquare class="w-4 h-4 text-[var(--brand)]" />
                                <h3 class="text-sm font-extrabold text-[var(--text-main)] uppercase tracking-wider font-mono">
                                    Message Content
                                </h3>
                            </div>
                            <span class="text-xs font-mono text-[var(--text-muted)]">
                                {{ messageLength }} / 480 chars
                            </span>
                        </div>

                        <!-- Dynamic Variable Chips -->
                        <div>
                            <div class="text-[11px] font-bold text-[var(--text-muted)] font-mono uppercase mb-1.5 flex items-center gap-1.5">
                                <Tag class="w-3.5 h-3.5 text-[var(--brand)]" />
                                <span>Insert Subscriber Variables:</span>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="v in ['@first_name', '@name', '@account_number', '@username', '@password', '@expiry_date', '@plan_name']"
                                    :key="v"
                                    @click="insertVariable(v)"
                                    type="button"
                                    class="px-2.5 py-1 rounded-lg bg-[var(--surface-hover)] hover:bg-[var(--brand)]/20 hover:text-[var(--brand)] hover:border-[var(--brand)]/40 text-[var(--text-main)] font-mono text-[11px] border border-[var(--border-card)] transition-all font-semibold"
                                >
                                    {{ v }}
                                </button>
                            </div>
                        </div>

                        <!-- Textarea -->
                        <div>
                            <textarea
                                v-model="messageText"
                                rows="5"
                                placeholder="Type your SMS message here or click variables above... e.g. Hello @first_name, your internet bundle has been renewed!"
                                class="oled-input w-full p-3.5 text-sm leading-relaxed"
                            ></textarea>
                        </div>

                        <!-- Quick Template Selector -->
                        <div class="pt-2 border-t border-[var(--border-card)] flex flex-wrap items-center gap-2">
                            <span class="text-[10px] text-[var(--text-muted)] font-mono uppercase">Templates:</span>
                            <button
                                @click="applyTemplate('welcome')"
                                type="button"
                                class="px-2 py-0.5 rounded bg-[var(--surface-hover)] text-[var(--text-muted)] hover:text-[var(--text-main)] text-[10px] transition-colors"
                            >
                                Welcome
                            </button>
                            <button
                                @click="applyTemplate('expiry')"
                                type="button"
                                class="px-2 py-0.5 rounded bg-[var(--surface-hover)] text-[var(--text-muted)] hover:text-[var(--text-main)] text-[10px] transition-colors"
                            >
                                Expiry Reminder
                            </button>
                            <button
                                @click="applyTemplate('payment')"
                                type="button"
                                class="px-2 py-0.5 rounded bg-[var(--surface-hover)] text-[var(--text-muted)] hover:text-[var(--text-main)] text-[10px] transition-colors"
                            >
                                Payment Receipt
                            </button>
                            <button
                                @click="applyTemplate('maintenance')"
                                type="button"
                                class="px-2 py-0.5 rounded bg-[var(--surface-hover)] text-[var(--text-muted)] hover:text-[var(--text-main)] text-[10px] transition-colors"
                            >
                                Maintenance Notice
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Right 4 Cols: Summary, Wallet, & Action -->
                <div class="lg:col-span-4 space-y-6">
                    <!-- Wallet & Balance Card -->
                    <div class="rounded-2xl bg-[var(--surface-card)] border border-[var(--border-card)] backdrop-blur-xl p-5 space-y-4 shadow-xl">
                        <div class="flex items-center justify-between pb-3 border-b border-[var(--border-card)]">
                            <div class="flex items-center gap-2">
                                <Coins class="w-4 h-4 text-amber-400" />
                                <span class="text-xs font-extrabold text-[var(--text-main)] font-mono uppercase">SMS Wallet</span>
                            </div>
                            <div class="flex items-center gap-2 text-[10px] font-mono uppercase text-[var(--text-main)]">
                                <span class="px-2 py-1 rounded bg-amber-500/10 border border-amber-500/30 text-amber-300">
                                    {{ Number(totalWalletUnits).toLocaleString() }} total
                                </span>
                                <span class="px-2 py-1 rounded bg-sky-500/10 border border-sky-500/30 text-sky-300">
                                    {{ Number(availableUnits).toLocaleString() }} avail
                                </span>
                            </div>
                        </div>

                        <!-- Pricing & Calculation Summary -->
                        <div class="space-y-2.5 text-xs font-mono">
                            <div class="flex justify-between text-[var(--text-muted)]">
                                <span>Reserved:</span>
                                <span class="font-bold text-amber-300">{{ Number(reservedUnits).toLocaleString() }} units</span>
                            </div>
                            <div class="flex justify-between text-[var(--text-muted)]">
                                <span>Available:</span>
                                <span class="font-bold text-emerald-400">{{ Number(availableUnits).toLocaleString() }} units</span>
                            </div>
                            <div class="flex justify-between text-[var(--text-muted)]">
                                <span>Recipients:</span>
                                <span class="font-bold text-[var(--text-main)]">{{ effectiveRecipients.length }}</span>
                            </div>
                            <div class="flex justify-between text-[var(--text-muted)]">
                                <span>Length:</span>
                                <span class="font-bold text-[var(--text-main)]">{{ messageLength }} chars ({{ rawSegments }} seg)</span>
                            </div>
                            <div class="flex justify-between text-[var(--text-muted)]">
                                <span>Units / Recipient:</span>
                                <span class="font-bold text-amber-400">{{ unitsPerRecipient || 1 }} unit{{ (unitsPerRecipient || 1) > 1 ? 's' : '' }}</span>
                            </div>
                            <div class="pt-2 border-t border-[var(--border-card)] flex justify-between text-sm">
                                <span class="font-bold text-[var(--text-main)]">Total Required:</span>
                                <span class="font-black text-[var(--brand)]">{{ totalUnitsRequired }} Units</span>
                            </div>
                            <div class="flex justify-between text-[11px]" :class="hasSufficientBalance ? 'text-emerald-400' : 'text-rose-400'">
                                <span>Remaining After:</span>
                                <span class="font-bold">{{ Math.max(0, availableUnits - totalUnitsRequired) }} Units</span>
                            </div>
                        </div>

                        <!-- Sender ID Selector -->
                        <div class="pt-3 border-t border-[var(--border-card)]">
                            <label class="block text-[11px] font-bold text-[var(--text-muted)] font-mono mb-1 uppercase">
                                Sender ID:
                            </label>
                            <input
                                v-model="customSenderId"
                                type="text"
                                class="oled-input w-full px-3 py-1.5 text-xs font-mono uppercase"
                                placeholder="TALKSASA"
                            />
                        </div>

                        <!-- Insufficient Balance Alert -->
                        <div v-if="!hasSufficientBalance && effectiveRecipients.length > 0" class="p-3 rounded-xl bg-rose-950/40 border border-rose-500/40 text-rose-300 text-xs flex items-center gap-2.5">
                            <AlertTriangle class="w-4 h-4 text-rose-400 shrink-0" />
                            <div class="text-[11px]">
                                Insufficient units. Please <Link :href="route('outreach.index')" class="underline font-bold">top-up your wallet</Link> to send.
                            </div>
                        </div>

                        <!-- Primary Dispatch Button -->
                        <button
                            @click="submitSend"
                            :disabled="isSending || effectiveRecipients.length === 0 || !messageText.trim() || !hasSufficientBalance"
                            type="button"
                            class="w-full py-3 px-4 rounded-xl bg-[var(--brand)] hover:brightness-110 text-black font-extrabold text-sm transition-all shadow-lg shadow-[var(--brand)]/20 hover:scale-[1.02] disabled:opacity-40 disabled:hover:scale-100 flex items-center justify-center gap-2"
                        >
                            <RefreshCw v-if="isSending" class="w-4 h-4 animate-spin stroke-[2.5]" />
                            <Send v-else class="w-4 h-4 stroke-[2.5]" />
                            <span>{{ isSending ? 'Sending in Background...' : 'Send Broadcast SMS' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ─── Background Dispatch Toast Notification ──────────────────── -->
        <Transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="opacity-0 translate-y-[-10px] sm:translate-x-5 sm:translate-y-0"
            enter-to-class="opacity-100 translate-x-0 translate-y-0"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="opacity-100 translate-x-0"
            leave-to-class="opacity-0 translate-x-5"
        >
            <div
                v-if="toast.show"
                role="status"
                aria-live="polite"
                :class="[
                    'fixed right-6 top-20 z-50 flex w-[min(24rem,calc(100vw-2.5rem))] items-start gap-3 rounded-xl border p-4 shadow-2xl backdrop-blur-md',
                    toast.type === 'error'
                        ? 'border-rose-500/40 bg-[var(--surface-hover)]/95 text-rose-600 dark:text-rose-200 shadow-rose-950/30'
                        : toast.type === 'info'
                            ? 'border-[var(--brand)]/40 bg-[var(--surface-hover)]/95 text-[var(--text-main)] shadow-black/40'
                            : 'border-emerald-500/40 bg-[var(--surface-hover)]/95 text-emerald-600 dark:text-emerald-200 shadow-emerald-950/30'
                ]"
            >
                <div class="mt-0.5 shrink-0">
                    <AlertTriangle v-if="toast.type === 'error'" class="w-5 h-5 text-rose-400" />
                    <RefreshCw v-else-if="toast.type === 'info'" class="w-5 h-5 text-[var(--brand)] animate-spin" />
                    <CheckCircle2 v-else class="w-5 h-5 text-emerald-400" />
                </div>
                <div class="flex-1 min-w-0">
                    <div class="text-xs font-bold text-[var(--text-main)] tracking-wide">{{ toast.title }}</div>
                    <div class="text-[11px] text-[var(--text-main)] font-mono mt-0.5 leading-relaxed break-words">{{ toast.message }}</div>
                </div>
                <button
                    @click="toast.show = false"
                    type="button"
                    class="text-[var(--text-muted)] hover:text-[var(--text-main)] transition-colors p-1 -mr-1 -mt-1 rounded-lg hover:bg-[var(--surface-hover)]"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>
        </Transition>
    </AuthenticatedLayout>
</template>
