<script setup>
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import {
    Receipt,
    Search,
    CreditCard,
    Smartphone,
    CheckCircle2,
    Clock,
    AlertTriangle,
    ShieldCheck,
    Wifi,
    Network,
    TrendingUp,
    Activity,
    ChevronLeft,
    ChevronRight,
    Filter,
    X,
    BarChart3,
    Play,
    Pause,
    RotateCw,
    Sparkles,
} from 'lucide-vue-next';

const props = defineProps({
    payments: Object,
    filters: Object,
    summary: Object,
});

// ── Period / Filter State ─────────────────────────────────────
const activePeriod = ref(props.filters?.period || 'all');
const searchQuery  = ref(props.filters?.search || '');
const activeStatus = ref(props.filters?.status || '');
const isSwitching  = ref(false);

// ── Table Container & Auto-Scroll State ───────────────────────
const tableContainer = ref(null);
const tableBody      = ref(null);
const isScrolled     = ref(false);
const autoScrollActive = ref(false);
const autoScrollInterval = ref(null);

// ── Period label map ──────────────────────────────────────────
const periodLabels = {
    today: 'Today',
    week:  'This Week',
    month: 'This Month',
    all:   'All Time',
};

// ── Fluid period switch ───────────────────────────────────────
const switchPeriod = (p) => {
    if (activePeriod.value === p && !isSwitching.value) return;
    activePeriod.value = p;
    isSwitching.value = true;
    applyFilters();
};

const applyFilters = () => {
    router.get(
        route('payments.index'),
        {
            period: activePeriod.value,
            search: searchQuery.value,
            status: activeStatus.value,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['payments', 'summary', 'filters'],
            onFinish: () => {
                setTimeout(() => {
                    isSwitching.value = false;
                    animateRows();
                }, 150);
            },
        }
    );
};

watch(activeStatus, () => {
    isSwitching.value = true;
    applyFilters();
});

const selectedPayment = ref(null);
const paymentDetailDialog = ref(null);
const paymentDetailCloseButton = ref(null);
const paymentDetailTrigger = ref(null);

const openPaymentDetail = async (pay, event) => {
    paymentDetailTrigger.value = event.currentTarget;
    selectedPayment.value = pay;
    await nextTick();
    paymentDetailCloseButton.value?.focus();
};
const closePaymentDetail = () => {
    selectedPayment.value = null;
    nextTick(() => paymentDetailTrigger.value?.focus());
};

const handlePaymentDetailKeydown = (event) => {
    if (event.key === 'Escape') {
        event.preventDefault();
        closePaymentDetail();
        return;
    }

    if (event.key !== 'Tab' || !paymentDetailDialog.value) return;

    const focusable = paymentDetailDialog.value.querySelectorAll(
        'button:not(:disabled), a[href], input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])'
    );
    if (focusable.length === 0) {
        event.preventDefault();
        paymentDetailDialog.value.focus();
        return;
    }

    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
};

const filteredPayments = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return props.payments?.data || [];

    return (props.payments?.data || []).filter((pay) => {
        const searchable = [
            paymentCustomerName(pay),
            paymentAccountNumber(pay),
            paymentPlanName(pay),
            paymentReceipt(pay),
            pay.status,
            pay.connection_type,
            paymentMethod(pay),
            pay.checkout_request_id,
            pay.merchant_request_id,
            pay.trans_id,
        ]
            .filter(Boolean)
            .join(' ')
            .toLowerCase();

        return searchable.includes(q);
    });
});

// ── Animate table rows on load ────────────────────────────────
const animateRows = () => {
    nextTick(() => {
        if (tableBody.value) {
            const rows = tableBody.value.querySelectorAll('tr');
            rows.forEach((row, i) => {
                row.style.opacity = '0';
                row.style.transform = 'translateY(6px)';
                setTimeout(() => {
                    row.style.transition = 'opacity 0.2s cubic-bezier(0.16, 1, 0.3, 1), transform 0.2s cubic-bezier(0.16, 1, 0.3, 1)';
                    row.style.opacity   = '1';
                    row.style.transform = 'translateY(0)';
                }, Math.min(i * 20, 400));
            });
        }
    });
};

// ── Auto-scroll rows up to 50 items ───────────────────────────
const toggleAutoScroll = () => {
    if (autoScrollActive.value) {
        stopAutoScroll();
    } else {
        startAutoScroll();
    }
};

const startAutoScroll = () => {
    if (!tableContainer.value) return;
    autoScrollActive.value = true;
    clearInterval(autoScrollInterval.value);

    autoScrollInterval.value = setInterval(() => {
        if (!tableContainer.value) return;
        const el = tableContainer.value;
        const maxScroll = el.scrollHeight - el.clientHeight;

        if (el.scrollTop >= maxScroll - 2) {
            // Reached bottom of 50 rows on this page: loop back or wait
            setTimeout(() => {
                if (tableContainer.value) {
                    tableContainer.value.scrollTo({ top: 0, behavior: 'smooth' });
                }
            }, 1200);
        } else {
            el.scrollTop += 1.5;
        }
    }, 40);
};

const stopAutoScroll = () => {
    autoScrollActive.value = false;
    clearInterval(autoScrollInterval.value);
};

onMounted(() => {
    animateRows();

    if (tableContainer.value) {
        tableContainer.value.addEventListener('scroll', () => {
            if (tableContainer.value) {
                isScrolled.value = tableContainer.value.scrollTop > 10;
            }
        });
    }
});

onUnmounted(() => {
    stopAutoScroll();
});

// ── Computed Health Calculations ──────────────────────────────
const completedCount = computed(() => Number(props.summary?.completed_count ?? 0));
const pendingCount   = computed(() => Number(props.summary?.pending_count ?? 0));
const failedCount    = computed(() => Number(props.summary?.failed_count ?? 0));
const totalActive    = computed(() => completedCount.value + pendingCount.value);

const healthScore = computed(() => {
    if (totalActive.value === 0) return 100;
    return Math.round((completedCount.value / totalActive.value) * 100);
});

const pendingRate = computed(() => {
    if (totalActive.value === 0) return 0;
    return Math.round((pendingCount.value / totalActive.value) * 100);
});

const healthColor = computed(() => {
    if (healthScore.value >= 80) return 'text-emerald-400';
    if (healthScore.value >= 50) return 'text-[var(--status-pending-text)]';
    return 'text-rose-400';
});

const healthBadgeBg = computed(() => {
    if (healthScore.value >= 80) return 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20';
    if (healthScore.value >= 50) return 'bg-amber-500/10 text-[var(--status-pending-text)] border-amber-500/20';
    return 'bg-rose-500/10 text-rose-400 border-rose-500/20';
});

const healthLabel = computed(() => {
    if (healthScore.value >= 85) return 'Optimal Health';
    if (healthScore.value >= 65) return 'Good Health';
    if (healthScore.value >= 45) return 'Moderate Queue';
    return 'High Pending';
});

// ── Method breakdown chart widths ─────────────────────────────
const methodBreakdown = computed(() => {
    const bd = props.summary?.method_breakdown ?? [];
    const max = Math.max(...bd.map(m => m.total), 1);
    return bd.map(m => ({
        ...m,
        pct: Math.round((m.total / max) * 100),
        color: m.method === 'MPESA' || m.method === 'DEMO_MPESA'
            ? 'bg-emerald-500'
            : m.method === 'DEMO_CARD' || m.method === 'CARD'
            ? 'bg-cyan-500'
            : 'bg-indigo-500',
    }));
});

// ── Currency formatter ────────────────────────────────────────
const fmt = (v) => 'KES ' + Number(v || 0).toLocaleString('en-KE', { minimumFractionDigits: 2 });

// ── Connection type badge ─────────────────────────────────────
const normalizeConnectionType = (record) => {
    const type = record?.connection_type || record?.customer?.connection_type || '';
    return String(type || '').toLowerCase();
};

const connBadge = (record) => {
    const type = normalizeConnectionType(record);
    if (!type) return null;

    if (type === 'pppoe') {
        return { label: 'PPPoE', cls: 'bg-[var(--brand)]/10 text-[var(--brand-text)] border-[var(--brand)]/20' };
    }
    if (type === 'hotspot') {
        return { label: 'Hotspot', cls: 'bg-amber-500/10 text-[var(--status-pending-text)] border-amber-500/20' };
    }
    if (type === 'both') {
        return { label: 'Both', cls: 'bg-cyan-500/10 text-cyan-400 border-cyan-500/20' };
    }

    return { label: type.toUpperCase(), cls: 'bg-slate-500/10 text-slate-400 border-slate-500/20' };
};

const paymentCustomerName = (record) => record?.customer_name || record?.customer?.name || '—';
const paymentAccountNumber = (record) => record?.account_number || record?.customer?.account_number || '';
const paymentPlanName = (record) => record?.plan_name || record?.customer?.subscriptions?.[0]?.plan?.name || 'Direct';
const paymentReceipt = (record) => record?.receipt_ref || record?.mpesa_receipt_number || record?.transaction_ref || '—';
const paymentMethod = (record) => (record?.payment_method || record?.method || 'mpesa').toString();

// ── Pagination helpers ────────────────────────────────────────
const isLoadingMore = ref(false);

const goToPage = (url) => {
    if (!url || isLoadingMore.value) return;
    isLoadingMore.value = true;
    router.visit(url, {
        preserveState: true,
        preserveScroll: true,
        replace: false,
        onFinish: () => {
            isLoadingMore.value = false;
            if (tableContainer.value) {
                tableContainer.value.scrollTo({ top: 0, behavior: 'smooth' });
            }
            animateRows();
        },
    });
};
</script>

<template>
    <Head title="Payments" />

    <AuthenticatedLayout>

        <!-- ── Page Header & Fluid Period Switcher ───────────────── -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-[var(--text-main)] flex items-center gap-2">
                    <Receipt class="w-6 h-6 text-[var(--brand-text)]" />
                    Payments
                </h1>
                <p class="text-xs text-[var(--text-muted)] mt-1">
                    Payments from hotspot and PPPoE customers. Check amounts, dates, and payment status.
                </p>
            </div>

            <!-- Fluid Period Switcher with smooth indicator -->
            <div class="flex items-center gap-1.5 p-1 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] shadow-inner relative">
                <button
                    v-for="(label, key) in periodLabels"
                    :key="key"
                    @click="switchPeriod(key)"
                    :class="[
                        'relative z-10 px-4 py-2 rounded-xl text-xs font-bold transition-all duration-300 ease-out flex items-center gap-1.5',
                        activePeriod === key
                            ? 'bg-[var(--action-primary-bg)] text-[var(--action-primary-fg)] shadow-md shadow-[var(--brand)]/35 scale-[1.02]'
                            : 'text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)]'
                    ]"
                >
                    <span v-if="activePeriod === key" class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                    {{ label }}
                </button>
            </div>
        </div>

        <!-- ── Transition Overlay Container ──────────────────────── -->
        <div :class="['transition-opacity duration-300', isSwitching ? 'opacity-60 pointer-events-none' : 'opacity-100']">

            <!-- ── Top KPI Cards Row ─────────────────────────────── -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <!-- Total Volume -->
                <div class="oled-card p-4 border border-[var(--border-card)]">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] flex items-center justify-between">
                        <span class="flex items-center gap-1"><Activity class="w-3.5 h-3.5" /> Total Volume</span>
                        <span class="text-[10px] text-[var(--text-muted)]">{{ periodLabels[activePeriod] }}</span>
                    </div>
                    <div class="text-xl font-extrabold text-[var(--text-main)] font-mono-code mt-1.5">{{ fmt(summary?.total_amount) }}</div>
                    <div class="text-[11px] text-[var(--text-muted)] mt-0.5">{{ summary?.total_count ?? 0 }} total transactions</div>
                </div>

                <!-- Completed -->
                <div class="oled-card p-4 border border-emerald-500/20 bg-emerald-500/[0.02]">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-400 flex items-center justify-between">
                        <span class="flex items-center gap-1"><CheckCircle2 class="w-3.5 h-3.5" /> Paid</span>
                        <span class="text-[10px] px-1.5 py-0.2 rounded bg-emerald-500/10 text-emerald-400 font-mono-code">{{ completedCount }}</span>
                    </div>
                    <div class="text-xl font-extrabold text-emerald-400 font-mono-code mt-1.5">{{ fmt(summary?.completed_amount) }}</div>
                    <div class="text-[11px] text-[var(--text-muted)] mt-0.5">Cleared &amp; verified revenue</div>
                </div>

                <!-- Pending (Payment Health indicator) -->
                <div class="oled-card p-4 border border-amber-500/20 bg-amber-500/[0.02]">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-[var(--status-pending-text)] flex items-center justify-between">
                        <span class="flex items-center gap-1"><Clock class="w-3.5 h-3.5" /> Waiting for payment</span>
                        <span class="text-[10px] px-1.5 py-0.2 rounded bg-amber-500/10 text-[var(--status-pending-text)] font-mono-code">{{ pendingCount }}</span>
                    </div>
                    <div class="text-xl font-extrabold text-[var(--status-pending-text)] font-mono-code mt-1.5">{{ fmt(summary?.pending_amount) }}</div>
                    <div class="text-[11px] text-[var(--status-pending-text)] mt-0.5">Awaiting customer callback</div>
                </div>

                <!-- Failed -->
                <div class="oled-card p-4 border border-rose-500/20 bg-rose-500/[0.02]">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-rose-400 flex items-center justify-between">
                        <span class="flex items-center gap-1"><AlertTriangle class="w-3.5 h-3.5" /> Cancelled / Failed</span>
                        <span class="text-[10px] px-1.5 py-0.2 rounded bg-rose-500/10 text-rose-400 font-mono-code">{{ failedCount }}</span>
                    </div>
                    <div class="text-xl font-extrabold text-rose-400 font-mono-code mt-1.5">{{ fmt(summary?.failed_amount) }}</div>
                    <div class="text-[11px] text-[var(--text-muted)] mt-0.5">Declined or expired STK</div>
                </div>
            </div>

            <!-- ── Analytics Row: Health Card + Hotspot/PPPoE + Gateways ── -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-6">

                <!-- 🌟 Payment Health Card (Pending vs Completed Calculation) -->
                <div class="oled-card p-5 border border-[var(--border-card)] flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] flex items-center gap-2">
                                <ShieldCheck class="w-4 h-4 text-[var(--brand-text)]" /> Payment Health Card
                            </h3>
                            <span :class="['text-xs font-bold px-2 py-0.5 rounded-full border', healthBadgeBg]">
                                {{ healthLabel }}
                            </span>
                        </div>

                        <!-- Big Health Gauge -->
                        <div class="flex items-center justify-center py-2">
                            <div class="relative">
                                <svg class="w-28 h-28 -rotate-90" viewBox="0 0 100 100">
                                    <circle cx="50" cy="50" r="40" fill="none" stroke="var(--border-card)" stroke-width="9" />
                                    <circle
                                        cx="50" cy="50" r="40" fill="none"
                                        :stroke="healthScore >= 80 ? '#10b981' : healthScore >= 50 ? '#f59e0b' : '#f43f5e'"
                                        stroke-width="9"
                                        stroke-linecap="round"
                                        :stroke-dasharray="`${healthScore * 2.513} 251.3`"
                                        style="transition: stroke-dasharray 0.8s ease"
                                    />
                                </svg>
                                <div class="absolute inset-0 flex flex-col items-center justify-center">
                                    <span :class="['text-2xl font-extrabold font-mono-code', healthColor]">{{ healthScore }}%</span>
                                    <span class="text-[9px] text-[var(--text-muted)] font-bold uppercase tracking-tight">Paid rate</span>
                                </div>
                            </div>
                        </div>

                        <!-- Pending vs Completed Calculation Formula -->
                        <div class="mt-2 p-2.5 rounded-xl bg-[var(--surface-hover)] border border-[var(--border-card)] text-xs space-y-1.5">
                            <div class="flex justify-between items-center text-[11px]">
                                <span class="text-[var(--text-muted)]">Pending vs Completed Ratio:</span>
                                <span class="font-mono-code font-bold text-[var(--text-main)]">
                                    {{ pendingCount }} waiting / {{ completedCount }} paid
                                </span>
                            </div>
                            <!-- Bar showing Pending vs Completed distribution -->
                            <div class="h-2 rounded-full bg-[var(--border-card)] overflow-hidden flex">
                                <div
                                    class="bg-emerald-500 transition-all duration-500"
                                    :style="{ width: `${healthScore}%` }"
                                    title="Completed"
                                />
                                <div
                                    class="bg-amber-500 transition-all duration-500"
                                    :style="{ width: `${pendingRate}%` }"
                                    title="Pending"
                                />
                            </div>
                            <div class="flex justify-between text-[10px] text-[var(--text-muted)] pt-0.5">
                                <span class="text-emerald-400 font-semibold">{{ healthScore }}% Paid</span>
                                <span class="text-[var(--status-pending-text)] font-semibold">{{ pendingRate }}% Pending</span>
                            </div>
                        </div>
                    </div>

                    <div class="mt-3 pt-3 border-t border-[var(--border-card)] text-[10px] text-[var(--text-muted)] flex items-center justify-between">
                        <span>Pending is monitored as primary health factor</span>
                        <span class="font-mono-code">{{ totalActive }} active txns</span>
                    </div>
                </div>

                <!-- PPPoE vs Hotspot Revenue -->
                <div class="oled-card p-5 border border-[var(--border-card)] flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] flex items-center gap-2">
                                <BarChart3 class="w-4 h-4 text-[var(--brand-text)]" /> Hotspot &amp; PPPoE Volume
                            </h3>
                            <span class="text-[10px] text-[var(--text-muted)] font-mono-code">{{ summary?.total_count ?? 0 }} txns</span>
                        </div>

                        <div class="space-y-4">
                            <!-- PPPoE -->
                            <div class="p-3 rounded-xl bg-[var(--surface-hover)]/60 border border-[var(--border-card)]">
                                <div class="flex justify-between text-xs mb-1.5">
                                    <span class="flex items-center gap-1.5 text-[var(--brand-text)] font-bold">
                                        <Network class="w-3.5 h-3.5" /> PPPoE Subscription Payments
                                    </span>
                                    <span class="font-mono-code text-[var(--text-main)] font-bold">{{ fmt(summary?.pppoe_amount) }}</span>
                                </div>
                                <div class="h-2 rounded-full bg-[var(--surface-hover)] overflow-hidden">
                                    <div
                                        class="h-full bg-[var(--brand)] rounded-full transition-all duration-700"
                                        :style="{ width: `${Math.min(((summary?.pppoe_amount || 0) / ((summary?.total_amount || 1))) * 100, 100)}%` }"
                                    />
                                </div>
                            </div>

                            <!-- Hotspot -->
                            <div class="p-3 rounded-xl bg-[var(--surface-hover)]/60 border border-[var(--border-card)]">
                                <div class="flex justify-between text-xs mb-1.5">
                                    <span class="flex items-center gap-1.5 text-[var(--status-pending-text)] font-bold">
                                        <Wifi class="w-3.5 h-3.5" /> Hotspot Voucher &amp; STK Payments
                                    </span>
                                    <span class="font-mono-code text-[var(--text-main)] font-bold">{{ fmt(summary?.hotspot_amount) }}</span>
                                </div>
                                <div class="h-2 rounded-full bg-[var(--surface-hover)] overflow-hidden">
                                    <div
                                        class="h-full bg-amber-500 rounded-full transition-all duration-700"
                                        :style="{ width: `${Math.min(((summary?.hotspot_amount || 0) / ((summary?.total_amount || 1))) * 100, 100)}%` }"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 pt-3 border-t border-[var(--border-card)] flex justify-between text-[11px] text-[var(--text-muted)]">
                        <span>Current Scope: <strong class="text-[var(--text-main)]">{{ periodLabels[activePeriod] }}</strong></span>
                        <span class="text-[var(--brand-text)] font-bold">Hotspot and PPPoE payments</span>
                    </div>
                </div>

                <!-- Payment Method Breakdown -->
                <div class="oled-card p-5 border border-[var(--border-card)] flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] flex items-center gap-2">
                                <CreditCard class="w-4 h-4 text-cyan-400" /> Payment methods
                            </h3>
                            <span class="text-[10px] text-[var(--text-muted)] font-mono-code">{{ methodBreakdown.length }} channels</span>
                        </div>

                        <div v-if="methodBreakdown.length > 0" class="space-y-3">
                            <div v-for="m in methodBreakdown" :key="m.method" class="p-2.5 rounded-xl bg-[var(--surface-hover)]/50 border border-[var(--border-card)]">
                                <div class="flex justify-between text-xs mb-1.5">
                                    <span class="text-[var(--text-main)] font-semibold flex items-center gap-1.5">
                                        <Smartphone v-if="m.method.includes('MPESA')" class="w-3.5 h-3.5 text-emerald-400" />
                                        <CreditCard v-else class="w-3.5 h-3.5 text-cyan-400" />
                                        {{ m.method }}
                                    </span>
                                    <span class="font-mono-code text-[var(--text-main)] font-bold">{{ fmt(m.total) }}</span>
                                </div>
                                <div class="h-1.5 rounded-full bg-[var(--surface-hover)] overflow-hidden">
                                    <div
                                        :class="['h-full rounded-full transition-all duration-500', m.color]"
                                        :style="{ width: `${m.pct}%` }"
                                    />
                                </div>
                                <div class="text-[10px] text-[var(--text-muted)] mt-1 flex justify-between">
                                    <span>{{ m.count }} transactions</span>
                                    <span>{{ m.pct }}% volume</span>
                                </div>
                            </div>
                        </div>
                        <div v-else class="flex flex-col items-center justify-center h-32 text-xs text-[var(--text-muted)]">
                            <CreditCard class="w-6 h-6 opacity-30 mb-1" />
                            No payments recorded for this period
                        </div>
                    </div>

                    <div class="mt-4 pt-3 border-t border-[var(--border-card)] text-[10px] text-[var(--text-muted)] flex items-center gap-1">
                        <Sparkles class="w-3.5 h-3.5 text-[var(--brand-text)]" /> M-Pesa payments update automatically
                    </div>
                </div>
            </div>

            <!-- ── Filters Bar ───────────────────────────────────── -->
            <div class="oled-card p-4 mb-4 border border-[var(--border-card)] flex flex-col sm:flex-row items-center justify-between gap-3">
                <div class="relative flex-1 w-full">
                    <Search class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-2.5" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Search subscriber name, account #, M-PESA receipt, or transaction ref..."
                        class="oled-input w-full pl-10 pr-4 py-2 text-xs"
                    />
                    <button v-if="searchQuery" @click="searchQuery = ''" class="absolute right-3 top-2.5 text-[var(--text-muted)] hover:text-[var(--text-main)]">
                        <X class="w-3.5 h-3.5" />
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <Filter class="w-3.5 h-3.5 text-[var(--text-muted)]" />
                    <div class="flex gap-1.5">
                        <button
                            v-for="s in [{ v: '', l: 'All' }, { v: 'completed', l: 'Paid' }, { v: 'pending', l: 'Waiting' }, { v: 'failed', l: 'Failed' }]"
                            :key="s.v"
                            @click="activeStatus = s.v"
                            :class="[
                                'px-3 py-1.5 rounded-lg text-[11px] font-bold border transition-all',
                                activeStatus === s.v
                                    ? 'bg-[var(--action-primary-bg)] text-[var(--action-primary-fg)] border-[var(--action-primary-bg)]'
                                    : 'border-[var(--border-card)] text-[var(--text-muted)] hover:border-[var(--brand)]/40 hover:bg-[var(--surface-hover)]'
                            ]"
                        >
                            {{ s.l }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- ── Payments Table with Auto-Scroll up to 50 Rows & Pagination ── -->
            <div class="oled-card border border-[var(--border-card)] overflow-hidden">
                <!-- Table Header with count badge & Auto Scroll Toggle -->
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 border-b border-[var(--border-card)] bg-[var(--surface-card)]">
                    <div class="flex items-center gap-2.5">
                        <TrendingUp class="w-4 h-4 text-[var(--brand-text)]" />
                        <span class="text-xs font-bold text-[var(--text-main)]">Hotspot &amp; PPPoE Payments</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-[var(--brand)]/10 text-[var(--brand-text)] text-[10px] font-bold border border-[var(--brand)]/20 font-mono-code">
                            {{ payments?.total ?? 0 }} total
                        </span>
                        <span class="text-[11px] text-[var(--text-muted)] hidden sm:inline">
                            · Showing up to 50 per page
                        </span>
                    </div>

                    <!-- Auto-scroll Button -->
                    <div class="flex items-center gap-2">
                        <button
                            @click="toggleAutoScroll"
                            :class="[
                                'inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-[11px] font-bold border transition-all duration-200',
                                autoScrollActive
                                    ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30 shadow-sm'
                                    : 'border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)]'
                            ]"
                            title="Automatically scroll down through the 50 payment rows"
                        >
                            <Pause v-if="autoScrollActive" class="w-3.5 h-3.5 text-emerald-400 animate-pulse" />
                            <Play v-else class="w-3.5 h-3.5" />
                            {{ autoScrollActive ? 'Auto Scroll: Active' : 'Auto Scroll (50 rows)' }}
                        </button>

                        <button
                            @click="applyFilters"
                            class="p-1.5 rounded-lg border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)] transition-all"
                            title="Refresh payments list"
                        >
                            <RotateCw class="w-3.5 h-3.5" />
                        </button>
                    </div>
                </div>

                <!-- 🔄 Scrollable table container up to 50 rows (height capped with smooth scroll) -->
                <div
                    ref="tableContainer"
                    class="overflow-x-auto overflow-y-auto"
                    style="max-height: 580px; scroll-behavior: smooth;"
                >
                    <table class="table-oled w-full">
                        <thead class="sticky top-0 z-10 bg-[var(--surface-card)] border-b border-[var(--border-card)] shadow-sm">
                            <tr>
                                <th class="py-3 px-4 text-left font-bold text-xs">Subscriber</th>
                                <th class="py-3 px-4 text-left font-bold text-xs">Connection</th>
                                <th class="py-3 px-4 text-left font-bold text-xs">Plan</th>
                                <th class="py-3 px-4 text-left font-bold text-xs">Method</th>
                                <th class="py-3 px-4 text-left font-bold text-xs">Receipt / Ref</th>
                                <th class="py-3 px-4 text-left font-bold text-xs">Amount</th>
                                <th class="py-3 px-4 text-left font-bold text-xs">Date</th>
                                <th class="py-3 px-4 text-left font-bold text-xs">Status</th>
                            </tr>
                        </thead>
                        <tbody ref="tableBody" class="divide-y divide-[var(--border-card)]">
                            <tr
                                v-for="pay in filteredPayments"
                                :key="pay.record_key || pay.record_id || pay.id"
                                class="hover:bg-[var(--surface-hover)] transition-colors group"
                            >
                                <!-- Subscriber -->
                                <td class="py-3 px-4">
                                    <button
                                        type="button"
                                        class="rounded-sm text-left focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--brand-text)]"
                                        :aria-label="`View payment details for ${paymentCustomerName(pay)}`"
                                        @click="openPaymentDetail(pay, $event)"
                                    >
                                        <span class="block font-bold text-[var(--text-main)] text-xs group-hover:text-[var(--brand-text)] transition-colors">
                                            {{ paymentCustomerName(pay) }}
                                        </span>
                                        <span v-if="paymentAccountNumber(pay)" class="block text-[11px] text-[var(--text-muted)] font-mono-code">
                                            {{ paymentAccountNumber(pay) }}
                                        </span>
                                    </button>
                                </td>

                                <!-- Connection Type (PPPoE / Hotspot) -->
                                <td class="py-3 px-4">
                                    <template v-if="connBadge(pay)">
                                        <span :class="['inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold border', connBadge(pay).cls]">
                                            {{ connBadge(pay).label }}
                                        </span>
                                    </template>
                                    <span v-else class="text-[var(--text-muted)]">—</span>
                                </td>

                                <!-- Plan -->
                                <td class="py-3 px-4 text-xs text-[var(--text-muted)]">
                                    {{ paymentPlanName(pay) }}
                                </td>

                                <!-- Method -->
                                <td class="py-3 px-4">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-[var(--surface-hover)] text-[var(--text-main)] border border-[var(--border-card)]">
                                        <Smartphone v-if="paymentMethod(pay).toLowerCase().includes('mpesa')" class="w-3 h-3 text-emerald-400" />
                                        <CreditCard v-else class="w-3 h-3 text-cyan-400" />
                                        {{ paymentMethod(pay).toUpperCase().replace('DEMO_', '') }}
                                    </span>
                                </td>

                                <!-- Receipt -->
                                <td class="py-3 px-4">
                                    <span class="font-mono-code text-[11px] text-[var(--text-main)] font-semibold">
                                        {{ paymentReceipt(pay) }}
                                    </span>
                                </td>

                                <!-- Amount -->
                                <td class="py-3 px-4 font-bold text-[var(--brand-text)] font-mono-code text-xs">
                                    {{ fmt(pay.amount) }}
                                </td>

                                <!-- Date -->
                                <td class="py-3 px-4 text-[11px] text-[var(--text-muted)] font-mono-code">
                                    {{ pay.paid_at ?? pay.created_at ?? '—' }}
                                </td>

                                <!-- Status -->
                                <td class="py-3 px-4">
                                    <StatusBadge :status="pay.status" />
                                </td>
                            </tr>

                            <!-- Empty State -->
                            <tr v-if="!filteredPayments || filteredPayments.length === 0">
                                <td colspan="8" class="py-16 text-center">
                                    <div class="flex flex-col items-center gap-3">
                                        <Receipt class="w-10 h-10 text-[var(--text-muted)] opacity-30" />
                                        <p class="text-sm font-semibold text-[var(--text-main)]">No payments found</p>
                                        <p class="text-xs text-[var(--text-muted)]">
                                            No payment records for <strong>{{ periodLabels[activePeriod] }}</strong>
                                            <template v-if="activeStatus"> with status <strong>{{ activeStatus }}</strong></template>.
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- ── Pagination Bar (When > 50 records) ─────────────── -->
                <div class="flex flex-col sm:flex-row items-center justify-between gap-3 px-5 py-3 border-t border-[var(--border-card)] bg-[var(--surface-card)]">
                    <span class="text-[11px] text-[var(--text-muted)] font-mono-code">
                        Showing {{ payments?.from ?? 0 }}–{{ payments?.to ?? 0 }} of {{ payments?.total ?? 0 }} payments
                        <template v-if="payments?.last_page > 1"> · (Page {{ payments.current_page }} of {{ payments.last_page }})</template>
                    </span>

                    <div v-if="payments?.last_page > 1" class="flex items-center gap-1.5">
                        <button
                            @click="goToPage(payments.prev_page_url)"
                            :disabled="!payments.prev_page_url || isLoadingMore"
                            class="p-1.5 rounded-lg border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--brand-text)] hover:border-[var(--brand)]/40 disabled:opacity-30 disabled:cursor-not-allowed transition-all"
                            title="Previous 50 payments"
                        >
                            <ChevronLeft class="w-4 h-4" />
                        </button>

                        <template v-for="link in payments.links" :key="link.label">
                            <button
                                v-if="!isNaN(Number(link.label))"
                                @click="goToPage(link.url)"
                                :disabled="isLoadingMore"
                                :class="[
                                    'px-2.5 py-1 rounded-lg text-[11px] font-bold border transition-all',
                                    link.active
                                        ? 'bg-[var(--action-primary-bg)] text-[var(--action-primary-fg)] border-[var(--action-primary-bg)] shadow-sm'
                                        : 'border-[var(--border-card)] text-[var(--text-muted)] hover:border-[var(--brand)]/40 hover:bg-[var(--surface-hover)]'
                                ]"
                            >
                                {{ link.label }}
                            </button>
                        </template>

                        <button
                            @click="goToPage(payments.next_page_url)"
                            :disabled="!payments.next_page_url || isLoadingMore"
                            class="p-1.5 rounded-lg border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--brand-text)] hover:border-[var(--brand)]/40 disabled:opacity-30 disabled:cursor-not-allowed transition-all"
                            title="Next 50 payments"
                        >
                            <ChevronRight class="w-4 h-4" />
                        </button>
                    </div>
                </div>
            </div>

        </div>

        <!-- ── Modal Payment Details Drawer ──────────────────────── -->
        <div
            v-if="selectedPayment"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 backdrop-blur-sm p-2 sm:p-4 animate-in fade-in duration-200"
            @click.self="closePaymentDetail()"
            @keydown="handlePaymentDetailKeydown"
        >
            <div
                ref="paymentDetailDialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="payment-detail-title"
                tabindex="-1"
                class="flex max-h-[calc(100dvh-1rem)] w-[min(92vw,28rem)] flex-col overflow-hidden rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] shadow-2xl shadow-black/50 sm:max-h-[calc(100dvh-2rem)]"
            >
                <div class="flex shrink-0 items-center justify-between border-b border-[var(--border-card)] px-4 py-3">
                    <div>
                        <div class="text-[9px] font-bold uppercase tracking-wider text-[var(--text-muted)]">Payment details</div>
                        <h3 id="payment-detail-title" class="mt-0.5 text-sm font-bold text-[var(--text-main)]">{{ paymentCustomerName(selectedPayment) }}</h3>
                    </div>
                    <button ref="paymentDetailCloseButton" type="button" @click="closePaymentDetail()" aria-label="Close payment details" class="rounded-lg p-1.5 text-[var(--text-muted)] hover:bg-[var(--surface-hover)] hover:text-[var(--text-main)] transition-colors">
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="min-h-0 overflow-y-auto px-4 py-3.5 text-xs">
                    <div class="mb-3 flex items-center justify-between gap-3 border-b border-[var(--border-card)] pb-3">
                        <div>
                            <div class="text-[9px] uppercase text-[var(--text-muted)]">Amount paid</div>
                            <div class="mt-0.5 font-mono-code text-base font-extrabold text-[var(--brand-text)]">{{ fmt(selectedPayment.amount) }}</div>
                        </div>
                        <StatusBadge :status="selectedPayment.status" />
                    </div>
                    <div class="grid grid-cols-2 gap-x-4 gap-y-3">
                        <div class="min-w-0"><div class="text-[9px] uppercase text-[var(--text-muted)]">Connection</div><div class="mt-0.5 truncate font-medium text-[var(--text-main)]">{{ connBadge(selectedPayment)?.label || '—' }}</div></div>
                        <div class="min-w-0"><div class="text-[9px] uppercase text-[var(--text-muted)]">Method</div><div class="mt-0.5 truncate font-medium text-[var(--text-main)]">{{ paymentMethod(selectedPayment).toUpperCase().replace('DEMO_', '') }}</div></div>
                        <div class="min-w-0 col-span-2"><div class="text-[9px] uppercase text-[var(--text-muted)]">Receipt / reference</div><div class="mt-0.5 break-all font-mono-code text-[11px] text-[var(--text-main)]">{{ paymentReceipt(selectedPayment) }}</div></div>
                        <div class="min-w-0"><div class="text-[9px] uppercase text-[var(--text-muted)]">Checkout request ID</div><div class="mt-0.5 break-all font-mono-code text-[10px] text-[var(--text-main)]">{{ selectedPayment.checkout_request_id || '—' }}</div></div>
                        <div class="min-w-0"><div class="text-[9px] uppercase text-[var(--text-muted)]">Merchant request ID</div><div class="mt-0.5 break-all font-mono-code text-[10px] text-[var(--text-main)]">{{ selectedPayment.merchant_request_id || '—' }}</div></div>
                        <div class="min-w-0"><div class="text-[9px] uppercase text-[var(--text-muted)]">Transaction ID</div><div class="mt-0.5 break-all font-mono-code text-[10px] text-[var(--text-main)]">{{ selectedPayment.trans_id || selectedPayment.transaction_ref || '—' }}</div></div>
                        <div class="min-w-0"><div class="text-[9px] uppercase text-[var(--text-muted)]">MSISDN</div><div class="mt-0.5 break-all font-mono-code text-[10px] text-[var(--text-main)]">{{ selectedPayment.msisdn || '—' }}</div></div>
                        <div class="min-w-0"><div class="text-[9px] uppercase text-[var(--text-muted)]">Created</div><div class="mt-0.5 text-[10px] text-[var(--text-main)]">{{ selectedPayment.created_at || '—' }}</div></div>
                        <div class="min-w-0"><div class="text-[9px] uppercase text-[var(--text-muted)]">Paid at</div><div class="mt-0.5 text-[10px] text-[var(--text-main)]">{{ selectedPayment.paid_at || selectedPayment.transaction_time || '—' }}</div></div>
                        <div class="min-w-0 col-span-2"><div class="text-[9px] uppercase text-[var(--text-muted)]">Plan</div><div class="mt-0.5 text-[var(--text-main)]">{{ paymentPlanName(selectedPayment) }}</div></div>
                    </div>
                </div>
            </div>
        </div>

    </AuthenticatedLayout>
</template>
