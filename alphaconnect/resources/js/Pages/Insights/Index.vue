<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import EChart from '@/Components/EChart.vue';
import {
    TrendingUp, TrendingDown, Users, Radio, Network, Calendar,
    RefreshCw, Activity, Download, Upload, Wifi, HardDrive,
    Target, ArrowUpRight, ArrowDownRight, BarChart3, DollarSign,
    Clock, Zap, Info,
} from 'lucide-vue-next';

const props = defineProps({
    kpiSummary: { type: Object, default: () => ({}) },
    targets: { type: Object, default: () => ({ revenue: {}, subscribers: {} }) },
    paymentTrends: { type: Object, default: () => ({ current: [], previous: [], growth_delta: 0 }) },
    topPackages: { type: Array, default: () => [] },
    topCustomers: { type: Array, default: () => [] },
    revenueMix: { type: Object, default: () => ({}) },
    paymentMethods: { type: Object, default: () => ({}) },
    subscribersBreakdown: { type: Object, default: () => ({}) },
    networkTelemetry: { type: Object, default: () => ({}) },
    routerPerformance: { type: Object, default: () => ({ rows: [] }) },
    routersList: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    tenant: { type: Object, default: () => ({}) },
});

const currentPeriod = ref(props.filters.period || 'monthly');
const currentService = ref(props.filters.service || 'all');
const currentRouterId = ref(props.filters.router_id || null);
const isLoading = ref(false);
const showTargetModal = ref(false);
const targetModalType = ref('revenue');
const targetRevenueInput = ref(props.targets?.revenue?.target || 0);
const targetSubscribersInput = ref(props.targets?.subscribers?.target || 0);

// ── Theme-Aware Reactive Tokens ─────────────────────────────────
const themeTokens = ref({
    brand: '#f59e0b', brandText: '#fbbf24',
    textMain: '#f8fafc', textMuted: '#94a3b8',
    surfaceCard: '#0b1120', surfaceHover: '#111a2e',
    borderCard: 'rgba(255, 255, 255, 0.08)',
    statusActive: '#10b981', statusSuspended: '#ef4444',
    statusPending: '#f59e0b', statusInfo: '#06b6d4',
    isDark: true,
});

const updateThemeTokens = () => {
    if (typeof window === 'undefined') return;
    const style = getComputedStyle(document.documentElement);
    const mode = document.documentElement.getAttribute('data-theme') || 'dark';
    themeTokens.value = {
        brand: style.getPropertyValue('--brand').trim() || '#f59e0b',
        brandText: style.getPropertyValue('--brand-text').trim() || '#fbbf24',
        textMain: style.getPropertyValue('--text-main').trim() || (mode === 'light' ? '#0f172a' : '#f8fafc'),
        textMuted: style.getPropertyValue('--text-muted').trim() || (mode === 'light' ? '#64748b' : '#94a3b8'),
        surfaceCard: style.getPropertyValue('--surface-card').trim() || (mode === 'light' ? '#ffffff' : '#0b1120'),
        surfaceHover: style.getPropertyValue('--surface-hover').trim() || (mode === 'light' ? '#f8fafc' : '#111a2e'),
        borderCard: style.getPropertyValue('--border-card').trim() || (mode === 'light' ? 'rgba(0,0,0,0.08)' : 'rgba(255,255,255,0.08)'),
        statusActive: '#10b981', statusSuspended: '#ef4444',
        statusPending: '#f59e0b', statusInfo: '#06b6d4',
        isDark: mode !== 'light',
    };
};

let themeObserver = null;
onMounted(() => {
    updateThemeTokens();
    themeObserver = new MutationObserver(updateThemeTokens);
    themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme', 'class'] });
});
onUnmounted(() => { themeObserver?.disconnect(); });

// ── Navigation & Filtering ───────────────────────────────────────
const periodOptions = [
    { value: 'daily', label: 'Daily' },
    { value: 'weekly', label: 'Weekly' },
    { value: 'monthly', label: 'Monthly' },
    { value: 'yearly', label: 'Yearly' },
    { value: 'last_year', label: 'Last Year' },
    { value: 'custom', label: 'Custom' },
];

const serviceOptions = [
    { value: 'all', label: 'All' },
    { value: 'hotspot', label: 'Hotspot' },
    { value: 'pppoe', label: 'PPPoE' },
];

const customStartDate = ref(props.filters.start_date || '');
const customEndDate = ref(props.filters.end_date || '');

const navigateWithFilters = () => {
    isLoading.value = true;
    router.get(route('insights.index'), {
        period: currentPeriod.value,
        service: currentService.value,
        router_id: currentRouterId.value || undefined,
        start_date: currentPeriod.value === 'custom' ? (customStartDate.value || undefined) : undefined,
        end_date: currentPeriod.value === 'custom' ? (customEndDate.value || undefined) : undefined,
    }, {
        preserveState: false,
        onFinish: () => { isLoading.value = false; },
    });
};

const refreshData = () => navigateWithFilters();
const changePeriod = (p) => {
    currentPeriod.value = p;
    if (p === 'custom' && (!customStartDate.value || !customEndDate.value)) {
        const now = new Date();
        const past = new Date();
        past.setDate(now.getDate() - 29);
        customStartDate.value = past.toISOString().slice(0, 10);
        customEndDate.value = now.toISOString().slice(0, 10);
    }
    navigateWithFilters();
};
const applyCustomDates = () => {
    if (customStartDate.value && customEndDate.value) {
        navigateWithFilters();
    }
};
const changeService = (s) => { currentService.value = s; navigateWithFilters(); };
const changeRouter = () => navigateWithFilters();

const exportCsv = () => {
    window.open(route('insights.export', {
        period: currentPeriod.value,
        service: currentService.value,
        start_date: currentPeriod.value === 'custom' ? customStartDate.value : undefined,
        end_date: currentPeriod.value === 'custom' ? customEndDate.value : undefined,
    }), '_blank');
};

const saveTargets = async () => {
    try {
        const now = new Date();
        await fetch(route('insights.targets.store'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
            },
            body: JSON.stringify({
                year: now.getFullYear(),
                month: now.getMonth() + 1,
                target_revenue: targetRevenueInput.value,
                target_subscribers: targetSubscribersInput.value,
            }),
        });
        showTargetModal.value = false;
        refreshData();
    } catch (e) {
        console.error('Failed to save targets', e);
    }
};

// ── Currency Formatting ──────────────────────────────────────────
const fmtCurrency = (val) => {
    if (val === null || val === undefined) return 'Ksh 0';
    return 'Ksh ' + Number(val).toLocaleString();
};

// ── ECharts: Payments Trend ──────────────────────────────────────
const paymentsTrendOptions = computed(() => {
    const t = themeTokens.value;
    const cur = props.paymentTrends?.current || [];
    const prev = props.paymentTrends?.previous || [];
    return {
        backgroundColor: 'transparent',
        tooltip: {
            trigger: 'axis',
            backgroundColor: t.isDark ? 'rgba(11,17,32,0.96)' : 'rgba(255,255,255,0.96)',
            borderColor: t.borderCard, borderWidth: 1,
            textStyle: { color: t.textMain, fontFamily: 'JetBrains Mono', fontSize: 12 },
            extraCssText: 'border-radius:12px;box-shadow:0 8px 24px rgba(0,0,0,0.4);',
        },
        legend: { show: true, top: 0, right: 0, textStyle: { color: t.textMuted, fontSize: 11 }, icon: 'circle' },
        grid: { left: '3%', right: '3%', bottom: '4%', top: '14%', containLabel: true },
        xAxis: {
            type: 'category', data: cur.map(d => d.label),
            axisLine: { lineStyle: { color: t.borderCard } }, axisTick: { show: false },
            axisLabel: { color: t.textMuted, fontSize: 10, fontFamily: 'JetBrains Mono' },
        },
        yAxis: {
            type: 'value',
            axisLabel: { color: t.textMuted, fontSize: 10, fontFamily: 'JetBrains Mono' },
            splitLine: { lineStyle: { color: t.borderCard, type: 'dashed' } },
        },
        series: [
            {
                name: 'Current', type: 'bar', data: cur.map(d => d.amount),
                barMaxWidth: 24,
                itemStyle: {
                    color: { type: 'linear', x: 0, y: 0, x2: 0, y2: 1,
                        colorStops: [{ offset: 0, color: '#fb923c' }, { offset: 1, color: '#ea580c' }] },
                    borderRadius: [4, 4, 0, 0],
                },
            },
            {
                name: 'Previous', type: 'line', data: prev.map(d => d.amount),
                smooth: true, symbol: 'circle', symbolSize: 5,
                lineStyle: { color: t.textMuted, width: 2, type: 'dashed' },
                itemStyle: { color: t.textMuted },
            },
        ],
    };
});

// ── ECharts: Active Sessions Trend ───────────────────────────────
const sessionsTrendOptions = computed(() => {
    const t = themeTokens.value;
    const cur = props.networkTelemetry?.sessions_trend?.current || [];
    const prev = props.networkTelemetry?.sessions_trend?.previous || [];
    return {
        backgroundColor: 'transparent',
        tooltip: {
            trigger: 'axis',
            backgroundColor: t.isDark ? 'rgba(11,17,32,0.96)' : 'rgba(255,255,255,0.96)',
            borderColor: t.borderCard, textStyle: { color: t.textMain, fontSize: 12 },
            extraCssText: 'border-radius:12px;',
        },
        legend: { show: true, top: 0, right: 0, textStyle: { color: t.textMuted, fontSize: 11 }, icon: 'circle' },
        grid: { left: '3%', right: '3%', bottom: '4%', top: '14%', containLabel: true },
        xAxis: {
            type: 'category', data: cur.map(d => d.label),
            axisLine: { lineStyle: { color: t.borderCard } }, axisTick: { show: false },
            axisLabel: { color: t.textMuted, fontSize: 10 },
        },
        yAxis: {
            type: 'value',
            axisLabel: { color: t.textMuted, fontSize: 10 },
            splitLine: { lineStyle: { color: t.borderCard, type: 'dashed' } },
        },
        series: [
            {
                name: 'Current', type: 'bar', data: cur.map(d => d.sessions),
                barMaxWidth: 24,
                itemStyle: {
                    color: { type: 'linear', x: 0, y: 0, x2: 0, y2: 1,
                        colorStops: [{ offset: 0, color: '#fb923c' }, { offset: 1, color: '#ea580c' }] },
                    borderRadius: [4, 4, 0, 0],
                },
            },
            {
                name: 'Previous', type: 'line', data: prev.map(d => d.sessions),
                smooth: true, symbol: 'circle', symbolSize: 5,
                lineStyle: { color: t.textMuted, width: 2, type: 'dashed' },
                itemStyle: { color: t.textMuted },
            },
        ],
    };
});

// ── ECharts: Data Usage Trend ────────────────────────────────────
const dataUsageTrendOptions = computed(() => {
    const t = themeTokens.value;
    const cur = props.networkTelemetry?.data_trend?.current || [];
    const prev = props.networkTelemetry?.data_trend?.previous || [];
    return {
        backgroundColor: 'transparent',
        tooltip: {
            trigger: 'axis',
            backgroundColor: t.isDark ? 'rgba(11,17,32,0.96)' : 'rgba(255,255,255,0.96)',
            borderColor: t.borderCard, textStyle: { color: t.textMain, fontSize: 12 },
            extraCssText: 'border-radius:12px;',
        },
        legend: { show: true, top: 0, right: 0, textStyle: { color: t.textMuted, fontSize: 11 }, icon: 'circle' },
        grid: { left: '3%', right: '3%', bottom: '4%', top: '14%', containLabel: true },
        xAxis: {
            type: 'category', data: cur.map(d => d.label),
            axisLine: { lineStyle: { color: t.borderCard } }, axisTick: { show: false },
            axisLabel: { color: t.textMuted, fontSize: 10 },
        },
        yAxis: {
            type: 'value', name: 'GB',
            nameTextStyle: { color: t.textMuted, fontSize: 10 },
            axisLabel: { color: t.textMuted, fontSize: 10 },
            splitLine: { lineStyle: { color: t.borderCard, type: 'dashed' } },
        },
        series: [
            {
                name: 'Current', type: 'bar', data: cur.map(d => d.gb),
                barMaxWidth: 24,
                itemStyle: {
                    color: { type: 'linear', x: 0, y: 0, x2: 0, y2: 1,
                        colorStops: [{ offset: 0, color: '#fb923c' }, { offset: 1, color: '#ea580c' }] },
                    borderRadius: [4, 4, 0, 0],
                },
            },
            {
                name: 'Previous', type: 'line', data: prev.map(d => d.gb),
                smooth: true, symbol: 'circle', symbolSize: 5,
                lineStyle: { color: t.textMuted, width: 2, type: 'dashed' },
                itemStyle: { color: t.textMuted },
            },
        ],
    };
});

// ── ECharts: Donut Helper ────────────────────────────────────────
const buildDonutOptions = (centerLabel, items) => {
    const t = themeTokens.value;
    return {
        backgroundColor: 'transparent',
        tooltip: {
            trigger: 'item',
            backgroundColor: t.isDark ? 'rgba(11,17,32,0.96)' : 'rgba(255,255,255,0.96)',
            borderColor: t.borderCard, textStyle: { color: t.textMain, fontSize: 12 },
            extraCssText: 'border-radius:12px;',
        },
        series: [{
            type: 'pie', radius: ['55%', '80%'], center: ['50%', '50%'],
            avoidLabelOverlap: false,
            label: {
                show: true, position: 'center', fontSize: 18, fontWeight: 'bold',
                color: t.textMain, fontFamily: 'JetBrains Mono',
                formatter: () => centerLabel,
            },
            labelLine: { show: false },
            itemStyle: { borderColor: t.surfaceCard, borderWidth: 3, borderRadius: 6 },
            data: items,
        }],
    };
};

const revenueMixOptions = computed(() => {
    const mix = props.revenueMix || {};
    return buildDonutOptions(mix.total_revenue_formatted || 'Ksh 0', [
        { name: 'Hotspot', value: mix.hotspot?.revenue || 0, itemStyle: { color: '#f59e0b' } },
        { name: 'PPPoE', value: mix.pppoe?.revenue || 0, itemStyle: { color: '#94a3b8' } },
    ]);
});

const paymentMethodsOptions = computed(() => {
    const pm = props.paymentMethods || {};
    return buildDonutOptions('Ksh ' + Number(pm.total || 0).toLocaleString(), [
        { name: 'Mobile money', value: pm.mobile_money?.amount || 0, itemStyle: { color: '#f59e0b' } },
        { name: 'Voucher', value: pm.voucher?.amount || 0, itemStyle: { color: '#94a3b8' } },
        { name: 'Other', value: pm.other?.amount || 0, itemStyle: { color: '#475569' } },
    ]);
});

const subscriberTypeOptions = computed(() => {
    const sb = props.subscribersBreakdown || {};
    const total = sb.total || 0;
    return buildDonutOptions(total + '\nSUBSCRIBERS', [
        { name: 'Hotspot', value: sb.hotspot || 0, itemStyle: { color: '#f59e0b' } },
        { name: 'PPPoE', value: sb.pppoe || 0, itemStyle: { color: '#94a3b8' } },
    ]);
});

const uploadDownloadOptions = computed(() => {
    const bw = props.networkTelemetry?.bandwidth || {};
    return buildDonutOptions((bw.total_gb || 0) + ' GB\nTOTAL', [
        { name: 'Download', value: bw.download_gb || 0, itemStyle: { color: '#f59e0b' } },
        { name: 'Upload', value: bw.upload_gb || 0, itemStyle: { color: '#94a3b8' } },
    ]);
});

// ── ECharts: Traffic Heatmap ─────────────────────────────────────
const heatmapOptions = computed(() => {
    const t = themeTokens.value;
    const hm = props.networkTelemetry?.traffic_heatmap || {};
    const days = hm.days || ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    const hours = hm.hours || Array.from({ length: 24 }, (_, i) => String(i).padStart(2, '0'));
    const items = hm.items || [];
    const maxVal = hm.max_value || 1;

    return {
        backgroundColor: 'transparent',
        tooltip: {
            position: 'top',
            backgroundColor: t.isDark ? 'rgba(11,17,32,0.96)' : 'rgba(255,255,255,0.96)',
            borderColor: t.borderCard, textStyle: { color: t.textMain, fontSize: 12 },
            extraCssText: 'border-radius:12px;',
            formatter: (p) => {
                const d = items[p.dataIndex];
                return d ? `<b>${d.day_name} ${d.hour}:00</b><br/>${d.value} distinct users` : '';
            },
        },
        grid: { left: '8%', right: '6%', bottom: '12%', top: '4%' },
        xAxis: {
            type: 'category', data: hours, position: 'top',
            axisLine: { show: false }, axisTick: { show: false },
            axisLabel: { color: t.textMuted, fontSize: 10 },
        },
        yAxis: {
            type: 'category', data: [...days].reverse(),
            axisLine: { show: false }, axisTick: { show: false },
            axisLabel: { color: t.textMuted, fontSize: 11 },
        },
        visualMap: {
            min: 0, max: maxVal, show: false, inRange: {
                color: [
                    t.isDark ? '#1a1a2e' : '#f1f5f9',
                    '#78350f', '#b45309', '#d97706', '#f59e0b', '#fb923c', '#fdba74',
                ],
            },
        },
        series: [{
            type: 'heatmap',
            data: items.map(d => [d.hour, 6 - d.day_index, d.value]),
            label: { show: false },
            emphasis: {
                itemStyle: { shadowBlur: 10, shadowColor: 'rgba(245,158,11,0.5)' },
            },
        }],
    };
});

// ── New Subscribers Trend ────────────────────────────────────────
const newSubsTrendOptions = computed(() => {
    const t = themeTokens.value;
    const trend = props.subscribersBreakdown?.new_trend || [];
    return {
        backgroundColor: 'transparent',
        tooltip: {
            trigger: 'axis',
            backgroundColor: t.isDark ? 'rgba(11,17,32,0.96)' : 'rgba(255,255,255,0.96)',
            borderColor: t.borderCard, textStyle: { color: t.textMain, fontSize: 12 },
            extraCssText: 'border-radius:12px;',
        },
        grid: { left: '3%', right: '3%', bottom: '4%', top: '10%', containLabel: true },
        xAxis: {
            type: 'category', data: trend.map(d => d.label),
            axisLine: { lineStyle: { color: t.borderCard } }, axisTick: { show: false },
            axisLabel: { color: t.textMuted, fontSize: 10 },
        },
        yAxis: {
            type: 'value', minInterval: 1,
            axisLabel: { color: t.textMuted, fontSize: 10 },
            splitLine: { lineStyle: { color: t.borderCard, type: 'dashed' } },
        },
        series: [{
            type: 'bar', data: trend.map(d => d.count),
            barMaxWidth: 20,
            itemStyle: {
                color: { type: 'linear', x: 0, y: 0, x2: 0, y2: 1,
                    colorStops: [{ offset: 0, color: '#fb923c' }, { offset: 1, color: '#ea580c' }] },
                borderRadius: [4, 4, 0, 0],
            },
        }],
    };
});
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Insights · Network & Revenue" />

        <div class="max-w-[1600px] mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-8">

            <!-- ═══ ZONE 1: Header & Filters ═══ -->
            <div>
                <p class="text-xs font-bold tracking-widest text-[var(--text-muted)] uppercase mb-1">INSIGHTS</p>
                <h1 class="text-3xl sm:text-4xl font-extrabold text-[var(--text-main)]">
                    Your <span class="text-[var(--brand)]">network.</span>
                </h1>
                <p class="text-sm text-[var(--text-muted)] mt-1">
                    {{ tenant?.name || 'All MikroTik routers' }} · {{ filters?.period_label || '' }} · Updated {{ filters?.updated_at || '' }}
                </p>

                <!-- Filter Bar -->
                <div class="flex flex-wrap items-center gap-3 mt-5">
                    <!-- Period / Duration Pills -->
                    <div class="flex items-center bg-[var(--surface-card)] border border-[var(--border-card)] rounded-xl p-0.5">
                        <button v-for="opt in periodOptions" :key="opt.value"
                            @click="changePeriod(opt.value)"
                            :class="['px-3 py-1.5 text-xs font-semibold rounded-lg transition-all duration-200',
                                currentPeriod === opt.value
                                    ? 'bg-[var(--brand)] text-black shadow-md'
                                    : 'text-[var(--text-muted)] hover:text-[var(--text-main)]']">
                            {{ opt.label }}
                        </button>
                    </div>

                    <!-- Service Filter Pills (All / Hotspot / PPPoE) -->
                    <div class="flex items-center bg-[var(--surface-card)] border border-[var(--border-card)] rounded-xl p-0.5">
                        <button v-for="opt in serviceOptions" :key="opt.value"
                            @click="changeService(opt.value)"
                            :class="['px-3 py-1.5 text-xs font-semibold rounded-lg transition-all duration-200',
                                currentService === opt.value
                                    ? 'bg-[var(--brand)] text-black shadow-md'
                                    : 'text-[var(--text-muted)] hover:text-[var(--text-main)]']">
                            {{ opt.label }}
                        </button>
                    </div>

                    <!-- Custom Date Range Picker (Active when period is custom) -->
                    <div v-if="currentPeriod === 'custom'" class="flex items-center gap-2 bg-[var(--surface-card)] border border-[var(--border-card)] rounded-xl px-3 py-1">
                        <input type="date" v-model="customStartDate"
                            class="bg-transparent text-xs text-[var(--text-main)] border-0 p-0 focus:ring-0 font-mono" />
                        <span class="text-xs text-[var(--text-muted)]">to</span>
                        <input type="date" v-model="customEndDate"
                            class="bg-transparent text-xs text-[var(--text-main)] border-0 p-0 focus:ring-0 font-mono" />
                        <button @click="applyCustomDates"
                            class="px-2.5 py-1 bg-[var(--brand)] text-black text-xs font-bold rounded-lg hover:opacity-90 transition">
                            Apply
                        </button>
                    </div>

                    <!-- Router Dropdown -->
                    <select v-model="currentRouterId" @change="changeRouter"
                        class="px-3 py-2 text-xs font-medium rounded-xl bg-[var(--surface-card)] text-[var(--text-main)] border border-[var(--border-card)] focus:border-[var(--brand)] focus:ring-1 focus:ring-[var(--brand)] transition">
                        <option :value="null">All routers</option>
                        <option v-for="r in routersList" :key="r.id" :value="r.id">{{ r.name }}</option>
                    </select>

                    <div class="flex-1"></div>

                    <!-- Export -->
                    <button @click="exportCsv"
                        class="flex items-center gap-2 px-4 py-2 text-xs font-semibold rounded-xl border border-[var(--border-card)] bg-[var(--surface-card)] text-[var(--text-main)] hover:bg-[var(--surface-hover)] transition">
                        <Download class="w-3.5 h-3.5" /> Export CSV
                    </button>

                    <!-- Refresh -->
                    <button @click="refreshData"
                        class="p-2 rounded-xl border border-[var(--border-card)] bg-[var(--surface-card)] text-[var(--text-muted)] hover:text-[var(--brand)] transition"
                        :class="{ 'animate-spin': isLoading }">
                        <RefreshCw class="w-4 h-4" />
                    </button>
                </div>
            </div>

            <!-- ═══ ZONE 2: KPI Grid (8 Cards) ═══ -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <!-- Card 1: Total Subscribers -->
                <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-4">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-muted)]">Total subscribers</p>
                    <p class="text-2xl font-extrabold text-[var(--text-main)] mt-1 font-mono">{{ kpiSummary.total_subscribers ?? 0 }}</p>
                    <p class="text-[11px] text-green-400 mt-0.5">{{ kpiSummary.subscribers_subtext }}</p>
                </div>
                <!-- Card 2: Active PPPoE -->
                <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-4">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-muted)]">Active PPPoE</p>
                    <p class="text-2xl font-extrabold text-[var(--text-main)] mt-1 font-mono">{{ kpiSummary.active_pppoe ?? 0 }}</p>
                    <p class="text-[11px] text-green-400 mt-0.5">{{ kpiSummary.active_pppoe_subtext }}</p>
                </div>
                <!-- Card 3: MRR -->
                <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-4">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-muted)]">MRR (recurring)</p>
                    <p class="text-2xl font-extrabold text-[var(--text-main)] mt-1 font-mono">{{ kpiSummary.mrr_formatted || 'KES 0' }}</p>
                    <p class="text-[11px] text-[var(--text-muted)] mt-0.5">{{ kpiSummary.arpu_subtext }}</p>
                </div>
                <!-- Card 4: Revenue This Month -->
                <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-4">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-muted)]">Revenue this month</p>
                    <p class="text-2xl font-extrabold text-[var(--text-main)] mt-1 font-mono">{{ kpiSummary.revenue_this_month_formatted || 'KES 0' }}</p>
                    <p class="text-[11px] mt-0.5" :class="kpiSummary.pace_pct >= 0 ? 'text-green-400' : 'text-red-400'">{{ kpiSummary.revenue_pace_subtext }}</p>
                </div>
                <!-- Card 5: New 30d -->
                <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-4">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-green-400">New (30 days)</p>
                    <p class="text-2xl font-extrabold text-[var(--text-main)] mt-1 font-mono">{{ kpiSummary.new_30_days ?? 0 }}</p>
                    <p class="text-[11px] text-green-400 mt-0.5">{{ kpiSummary.new_30_days_subtext }}</p>
                </div>
                <!-- Card 6: Churned 30d -->
                <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-4">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-muted)]">Churned (30 days)</p>
                    <p class="text-2xl font-extrabold text-[var(--text-main)] mt-1 font-mono">{{ kpiSummary.churned_30_days ?? 0 }}</p>
                    <p class="text-[11px] text-green-400 mt-0.5">{{ kpiSummary.churned_subtext }}</p>
                </div>
                <!-- Card 7: Net 30d -->
                <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-4">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-muted)]">Net (30 days)</p>
                    <p class="text-2xl font-extrabold text-[var(--text-main)] mt-1 font-mono">{{ kpiSummary.net_30_days ?? 0 }}</p>
                    <p class="text-[11px] text-green-400 mt-0.5">{{ kpiSummary.net_30_days_subtext }}</p>
                </div>
                <!-- Card 8: Expiring -->
                <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-4">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-muted)]">Expiring in 7 days</p>
                    <p class="text-2xl font-extrabold text-[var(--text-main)] mt-1 font-mono">{{ kpiSummary.expiring_7_days ?? 0 }}</p>
                    <p class="text-[11px] text-orange-400 mt-0.5">{{ kpiSummary.expiring_subtext }}</p>
                </div>
            </div>

            <!-- ═══ ZONE 3: Monthly Targets ═══ -->
            <div>
                <p class="text-[10px] font-bold uppercase tracking-widest text-[var(--text-muted)] mb-3 border-b border-[var(--border-card)] pb-2">THIS MONTH'S TARGETS</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <!-- Revenue Target -->
                    <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
                        <div class="flex items-center justify-between mb-3">
                            <div>
                                <p class="text-sm font-bold text-[var(--text-main)]">Revenue collected</p>
                                <p class="text-xs text-[var(--text-muted)]">{{ targets?.revenue?.month_label }} · every router</p>
                            </div>
                            <button @click="showTargetModal = true; targetModalType = 'revenue'"
                                class="flex items-center gap-1.5 px-3 py-1.5 text-[11px] font-semibold rounded-lg border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)] transition">
                                <Target class="w-3 h-3" /> Set target
                            </button>
                        </div>
                        <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-4">
                            <p class="text-xl font-extrabold text-[var(--text-main)] font-mono">{{ targets?.revenue?.current_formatted || 'Ksh 0' }} <span class="text-sm font-normal text-[var(--text-muted)]">so far this month</span></p>
                            <p class="text-xs text-[var(--text-muted)] mt-2">{{ targets?.revenue?.average_context }} <button @click="showTargetModal = true; targetModalType = 'revenue'" class="text-[var(--brand)] hover:underline font-semibold">Set a target</button></p>
                        </div>
                    </div>
                    <!-- Subscriber Target -->
                    <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
                        <div class="flex items-center justify-between mb-3">
                            <div>
                                <p class="text-sm font-bold text-[var(--text-main)]">New subscribers</p>
                                <p class="text-xs text-[var(--text-muted)]">{{ targets?.subscribers?.month_label }} · every router</p>
                            </div>
                            <button @click="showTargetModal = true; targetModalType = 'subscribers'"
                                class="flex items-center gap-1.5 px-3 py-1.5 text-[11px] font-semibold rounded-lg border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)] transition">
                                <Target class="w-3 h-3" /> Set target
                            </button>
                        </div>
                        <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-4">
                            <p class="text-xl font-extrabold text-[var(--text-main)] font-mono">{{ targets?.subscribers?.current ?? 0 }} <span class="text-sm font-normal text-[var(--text-muted)]">so far this month</span></p>
                            <p class="text-xs text-[var(--text-muted)] mt-2">{{ targets?.subscribers?.average_context }} <button @click="showTargetModal = true; targetModalType = 'subscribers'" class="text-[var(--brand)] hover:underline font-semibold">Set a target</button></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ═══ ZONE 4: Revenue & Billing ═══ -->
            <div>
                <p class="text-[10px] font-bold uppercase tracking-widest text-[var(--text-muted)] mb-3 border-b border-[var(--border-card)] pb-2">REVENUE & BILLING</p>

                <!-- Payments Trend -->
                <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5 mb-4">
                    <div class="flex flex-wrap items-center justify-between mb-4">
                        <div>
                            <p class="text-sm font-bold text-[var(--text-main)]">Payments trend · {{ currentPeriod.charAt(0).toUpperCase() + currentPeriod.slice(1) }}</p>
                            <p class="text-xs text-[var(--text-muted)]">Current period vs previous</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="flex items-center bg-[var(--surface-hover)] rounded-lg p-0.5">
                                <button v-for="s in serviceOptions" :key="s.value"
                                    @click="changeService(s.value)"
                                    :class="['px-3 py-1 text-[11px] font-semibold rounded-md transition',
                                        currentService === s.value ? 'bg-[var(--brand)] text-black' : 'text-[var(--text-muted)]']">
                                    {{ s.label }}
                                </button>
                            </div>
                            <span v-if="paymentTrends.growth_delta !== undefined"
                                :class="['px-2.5 py-1 text-[11px] font-bold rounded-lg',
                                    paymentTrends.growth_delta >= 0 ? 'bg-green-500/20 text-green-400' : 'bg-red-500/20 text-red-400']">
                                {{ paymentTrends.growth_delta >= 0 ? '▲' : '▼' }} {{ Math.abs(paymentTrends.growth_delta) }}%
                            </span>
                        </div>
                    </div>
                    <EChart :options="paymentsTrendOptions" height="300px" />
                    <div class="flex justify-between items-center mt-3 text-xs text-[var(--text-muted)]">
                        <span>This period <strong class="text-[var(--text-main)]">{{ fmtCurrency(paymentTrends.total_current) }}</strong></span>
                        <span>Prev {{ fmtCurrency(paymentTrends.total_previous) }}</span>
                    </div>
                </div>

                <!-- Rankings + Donuts Row -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    <!-- Top Packages -->
                    <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
                        <p class="text-sm font-bold text-[var(--text-main)] mb-3">Top packages · {{ currentPeriod.charAt(0).toUpperCase() + currentPeriod.slice(1) }}</p>
                        <div class="space-y-3">
                            <div v-for="pkg in topPackages" :key="pkg.rank" class="flex items-center gap-3">
                                <div class="flex-1 min-w-0">
                                    <p class="text-xs font-mono font-semibold text-[var(--text-main)] truncate">{{ pkg.name }}</p>
                                    <div class="w-full bg-[var(--surface-hover)] rounded-full h-1.5 mt-1">
                                        <div class="h-1.5 rounded-full bg-gradient-to-r from-[var(--brand)] to-orange-500 transition-all"
                                            :style="{ width: pkg.percentage + '%' }"></div>
                                    </div>
                                </div>
                                <div class="text-right shrink-0">
                                    <p class="text-xs font-bold text-[var(--text-main)] font-mono">{{ pkg.revenue_formatted }}</p>
                                    <p class="text-[10px] text-[var(--text-muted)]">{{ pkg.sub_label }}</p>
                                </div>
                            </div>
                            <p v-if="!topPackages.length" class="text-xs text-[var(--text-muted)] text-center py-4">No package data recorded.</p>
                        </div>
                    </div>

                    <!-- Top Customers -->
                    <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
                        <p class="text-sm font-bold text-[var(--text-main)] mb-3">Top customers · {{ currentPeriod.charAt(0).toUpperCase() + currentPeriod.slice(1) }}</p>
                        <div class="space-y-3">
                            <div v-for="cust in topCustomers" :key="cust.rank" class="flex items-center gap-3">
                                <span class="text-[10px] font-bold text-[var(--text-muted)] w-5 shrink-0">{{ cust.rank }}</span>
                                <div class="flex-1 min-w-0">
                                    <p class="text-xs font-mono font-semibold text-[var(--text-main)] truncate">{{ cust.name }}</p>
                                    <div class="w-full bg-[var(--surface-hover)] rounded-full h-1.5 mt-1">
                                        <div class="h-1.5 rounded-full bg-gradient-to-r from-[var(--brand)] to-orange-500"
                                            :style="{ width: cust.percentage + '%' }"></div>
                                    </div>
                                </div>
                                <div class="text-right shrink-0">
                                    <p class="text-xs font-bold text-[var(--text-main)] font-mono">{{ cust.spent_formatted }}</p>
                                    <p class="text-[10px] text-[var(--text-muted)]">{{ cust.payments_label }}</p>
                                </div>
                            </div>
                            <p v-if="!topCustomers.length" class="text-xs text-[var(--text-muted)] text-center py-4">No customer data recorded.</p>
                        </div>
                    </div>

                    <!-- Revenue Mix Donut -->
                    <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
                        <p class="text-sm font-bold text-[var(--text-main)] mb-1">Revenue mix · {{ currentPeriod.charAt(0).toUpperCase() + currentPeriod.slice(1) }}</p>
                        <p class="text-xs text-[var(--text-muted)] mb-3">{{ revenueMix.total_revenue_formatted || 'Ksh 0' }} total</p>
                        <EChart :options="revenueMixOptions" height="180px" />
                        <div class="mt-3 space-y-2">
                            <div class="flex justify-between items-center text-xs">
                                <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-[var(--brand)]"></span> Hotspot</span>
                                <span class="font-bold text-[var(--text-main)] font-mono">{{ fmtCurrency(revenueMix.hotspot?.revenue) }}</span>
                            </div>
                            <p class="text-[10px] text-[var(--text-muted)] ml-4">{{ revenueMix.hotspot?.subtext }}</p>
                            <div class="flex justify-between items-center text-xs">
                                <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-slate-400"></span> PPPoE</span>
                                <span class="font-bold text-[var(--text-main)] font-mono">{{ fmtCurrency(revenueMix.pppoe?.revenue) }}</span>
                            </div>
                            <p class="text-[10px] text-[var(--text-muted)] ml-4">{{ revenueMix.pppoe?.subtext }}</p>
                        </div>
                    </div>
                </div>

                <!-- Payment Methods Donut -->
                <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5 mt-4 max-w-md">
                    <p class="text-sm font-bold text-[var(--text-main)] mb-1">Payment methods · {{ currentPeriod.charAt(0).toUpperCase() + currentPeriod.slice(1) }}</p>
                    <p class="text-xs text-[var(--text-muted)] mb-3">{{ fmtCurrency(paymentMethods.total) }} total</p>
                    <EChart :options="paymentMethodsOptions" height="180px" />
                    <div class="mt-3 space-y-1.5">
                        <div class="flex justify-between text-xs">
                            <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-[var(--brand)]"></span> Mobile money</span>
                            <span class="font-bold text-[var(--text-main)] font-mono">{{ fmtCurrency(paymentMethods.mobile_money?.amount) }}</span>
                        </div>
                        <div class="flex justify-between text-xs">
                            <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-slate-400"></span> Voucher</span>
                            <span class="font-bold text-[var(--text-main)] font-mono">{{ fmtCurrency(paymentMethods.voucher?.amount) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ═══ ZONE 5: Subscribers ═══ -->
            <div>
                <p class="text-[10px] font-bold uppercase tracking-widest text-[var(--text-muted)] mb-3 border-b border-[var(--border-card)] pb-2">SUBSCRIBERS</p>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
                        <div class="flex justify-between items-center mb-2">
                            <p class="text-sm font-bold text-[var(--text-main)]">Subscribers by type</p>
                            <span class="text-xs text-[var(--text-muted)] font-mono">{{ subscribersBreakdown.total ?? 0 }}</span>
                        </div>
                        <EChart :options="subscriberTypeOptions" height="200px" />
                        <div class="mt-2 space-y-1">
                            <div class="flex justify-between text-xs">
                                <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-[var(--brand)]"></span> Hotspot</span>
                                <span class="font-bold text-[var(--text-main)]">{{ subscribersBreakdown.hotspot ?? 0 }}</span>
                            </div>
                            <div class="flex justify-between text-xs">
                                <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-slate-400"></span> PPPoE</span>
                                <span class="font-bold text-[var(--text-main)]">{{ subscribersBreakdown.pppoe ?? 0 }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="lg:col-span-2 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
                        <div class="flex justify-between items-center mb-3">
                            <div>
                                <p class="text-sm font-bold text-[var(--text-main)]">New subscribers · {{ currentPeriod.charAt(0).toUpperCase() + currentPeriod.slice(1) }}</p>
                                <p class="text-xs text-[var(--text-muted)]">Current period vs previous</p>
                            </div>
                            <span v-if="subscribersBreakdown.growth_delta !== undefined"
                                :class="['px-2.5 py-1 text-[11px] font-bold rounded-lg',
                                    subscribersBreakdown.growth_delta >= 0 ? 'bg-green-500/20 text-green-400' : 'bg-red-500/20 text-red-400']">
                                {{ subscribersBreakdown.growth_formatted }}
                            </span>
                        </div>
                        <EChart :options="newSubsTrendOptions" height="240px" />
                        <div class="flex justify-between text-xs text-[var(--text-muted)] mt-2">
                            <span>This period <strong class="text-[var(--text-main)]">{{ subscribersBreakdown.this_period_count ?? 0 }}</strong></span>
                            <span>Prev {{ subscribersBreakdown.prev_period_count ?? 0 }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ═══ ZONE 6: Network Telemetry ═══ -->
            <div>
                <p class="text-[10px] font-bold uppercase tracking-widest text-[var(--text-muted)] mb-3 border-b border-[var(--border-card)] pb-2">NETWORK</p>

                <!-- Sessions + Data Trend -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
                    <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
                        <div class="flex justify-between items-center mb-3">
                            <p class="text-sm font-bold text-[var(--text-main)]">Active sessions · {{ currentPeriod.charAt(0).toUpperCase() + currentPeriod.slice(1) }}</p>
                            <span class="text-xs text-[var(--brand)] font-mono">{{ networkTelemetry?.sessions_trend?.peak_label || '' }}</span>
                        </div>
                        <EChart :options="sessionsTrendOptions" height="280px" />
                    </div>
                    <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
                        <div class="flex justify-between items-center mb-3">
                            <div>
                                <p class="text-sm font-bold text-[var(--text-main)]">Data usage · {{ currentPeriod.charAt(0).toUpperCase() + currentPeriod.slice(1) }}</p>
                                <p class="text-xs text-[var(--text-muted)]">Current period vs previous</p>
                            </div>
                            <span v-if="networkTelemetry?.data_trend?.growth_delta !== undefined"
                                :class="['px-2.5 py-1 text-[11px] font-bold rounded-lg',
                                    networkTelemetry.data_trend.growth_delta >= 0 ? 'bg-green-500/20 text-green-400' : 'bg-red-500/20 text-red-400']">
                                {{ networkTelemetry.data_trend.growth_formatted }}
                            </span>
                        </div>
                        <EChart :options="dataUsageTrendOptions" height="240px" />
                        <div class="flex justify-between text-xs text-[var(--text-muted)] mt-2">
                            <span>This period <strong class="text-[var(--text-main)]">{{ networkTelemetry?.data_trend?.total_current_formatted }}</strong></span>
                            <span>{{ networkTelemetry?.data_trend?.total_previous_formatted }}</span>
                        </div>
                    </div>
                </div>

                <!-- Upload/Download + Top Talkers -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
                    <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
                        <p class="text-sm font-bold text-[var(--text-main)] mb-3">Upload vs download</p>
                        <EChart :options="uploadDownloadOptions" height="180px" />
                        <div class="mt-3 space-y-1.5">
                            <div class="flex justify-between text-xs">
                                <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-[var(--brand)]"></span> Download</span>
                                <span class="font-bold text-[var(--text-main)] font-mono">{{ networkTelemetry?.bandwidth?.download_formatted || '0 GB' }}</span>
                            </div>
                            <div class="flex justify-between text-xs">
                                <span class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-slate-400"></span> Upload</span>
                                <span class="font-bold text-[var(--text-main)] font-mono">{{ networkTelemetry?.bandwidth?.upload_formatted || '0 GB' }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
                        <p class="text-sm font-bold text-[var(--text-main)] mb-1">Usage by plan · {{ currentPeriod.charAt(0).toUpperCase() + currentPeriod.slice(1) }}</p>
                        <div class="flex items-center justify-center h-[200px] text-xs text-[var(--text-muted)]">
                            <p v-if="!networkTelemetry?.usage_by_plan?.length">No per-plan traffic recorded.</p>
                        </div>
                    </div>
                    <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
                        <p class="text-sm font-bold text-[var(--text-main)] mb-3">Top talkers · {{ currentPeriod.charAt(0).toUpperCase() + currentPeriod.slice(1) }}</p>
                        <div class="space-y-2.5">
                            <div v-for="talker in (networkTelemetry?.top_talkers || [])" :key="talker.username" class="flex items-center gap-3">
                                <p class="text-xs font-mono text-[var(--text-main)] truncate flex-1 min-w-0">{{ talker.name }}</p>
                                <div class="w-20 bg-[var(--surface-hover)] rounded-full h-1.5">
                                    <div class="h-1.5 rounded-full bg-gradient-to-r from-[var(--brand)] to-orange-500"
                                        :style="{ width: talker.percentage + '%' }"></div>
                                </div>
                                <span class="text-xs font-bold text-[var(--text-main)] font-mono shrink-0 w-16 text-right">{{ talker.data_formatted }}</span>
                            </div>
                            <p v-if="!(networkTelemetry?.top_talkers?.length)" class="text-xs text-[var(--text-muted)] text-center py-4">No traffic data recorded.</p>
                        </div>
                    </div>
                </div>

                <!-- Traffic Heatmap -->
                <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
                    <div class="mb-3">
                        <p class="text-sm font-bold text-[var(--text-main)]">Traffic heatmap · {{ currentPeriod.charAt(0).toUpperCase() + currentPeriod.slice(1) }}</p>
                        <p class="text-xs text-[var(--text-muted)]">Distinct users by weekday and hour</p>
                    </div>
                    <EChart :options="heatmapOptions" height="260px" />
                </div>
            </div>

            <!-- ═══ ZONE 7: MikroTik Performance ═══ -->
            <div>
                <p class="text-[10px] font-bold uppercase tracking-widest text-[var(--text-muted)] mb-3 border-b border-[var(--border-card)] pb-2">MIKROTIK</p>
                <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5 overflow-x-auto">
                    <div class="mb-3">
                        <p class="text-sm font-bold text-[var(--text-main)]">MikroTik performance · {{ currentPeriod.charAt(0).toUpperCase() + currentPeriod.slice(1) }}</p>
                        <p class="text-xs text-[var(--text-muted)]">{{ routerPerformance?.note || '' }}</p>
                    </div>
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="border-b border-[var(--border-card)]">
                                <th class="text-left py-2 px-3 font-bold text-[var(--text-muted)] uppercase tracking-wider">Router</th>
                                <th class="text-center py-2 px-3 font-bold text-[var(--text-muted)] uppercase tracking-wider">Status</th>
                                <th class="text-center py-2 px-3 font-bold text-[var(--text-muted)] uppercase tracking-wider">Subs</th>
                                <th class="text-right py-2 px-3 font-bold text-[var(--text-muted)] uppercase tracking-wider">Revenue</th>
                                <th class="text-center py-2 px-3 font-bold text-[var(--text-muted)] uppercase tracking-wider">Sessions</th>
                                <th class="text-right py-2 px-3 font-bold text-[var(--text-muted)] uppercase tracking-wider">Data</th>
                                <th class="text-right py-2 px-3 font-bold text-[var(--text-muted)] uppercase tracking-wider w-36">Share</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in (routerPerformance?.rows || [])" :key="row.id ?? 'unlinked'"
                                :class="['border-b border-[var(--border-card)] transition-colors', row.is_unassigned ? 'text-[var(--text-muted)] italic' : 'hover:bg-[var(--surface-hover)]']">
                                <td class="py-3 px-3 font-semibold" :class="row.is_unassigned ? 'text-[var(--text-muted)]' : 'text-[var(--text-main)]'">{{ row.name }}</td>
                                <td class="py-3 px-3 text-center">
                                    <span v-if="!row.is_unassigned"
                                        :class="['px-2 py-0.5 rounded-full text-[10px] font-bold',
                                            row.status === 'online' ? 'bg-green-500/20 text-green-400' : 'bg-red-500/20 text-red-400']">
                                        {{ row.status === 'online' ? 'Online' : 'Offline' }}
                                    </span>
                                    <span v-else>—</span>
                                </td>
                                <td class="py-3 px-3 text-center font-mono text-[var(--text-main)]">{{ row.subs }}</td>
                                <td class="py-3 px-3 text-right font-mono text-[var(--text-main)]">{{ row.is_unassigned && row.revenue === 0 ? '—' : row.revenue_formatted }}</td>
                                <td class="py-3 px-3 text-center font-mono text-[var(--text-main)]">{{ row.sessions }}</td>
                                <td class="py-3 px-3 text-right font-mono text-[var(--text-main)]">{{ row.data_formatted }}</td>
                                <td class="py-3 px-3">
                                    <div class="flex items-center gap-2 justify-end">
                                        <div class="w-20 bg-[var(--surface-hover)] rounded-full h-1.5">
                                            <div class="h-1.5 rounded-full"
                                                :class="row.is_unassigned ? 'bg-blue-500' : 'bg-gradient-to-r from-[var(--brand)] to-orange-500'"
                                                :style="{ width: Math.min(100, row.share_pct || 0) + '%' }"></div>
                                        </div>
                                        <span class="text-[var(--text-main)] font-mono w-8 text-right">{{ row.share_formatted }}</span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- ═══ Target Setting Modal ═══ -->
        <Teleport to="body">
            <div v-if="showTargetModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm">
                <div class="bg-[var(--surface-card)] rounded-2xl border border-[var(--border-card)] p-6 w-full max-w-md shadow-2xl">
                    <h3 class="text-lg font-bold text-[var(--text-main)] mb-4">Set Monthly Targets</h3>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-muted)] mb-1">Revenue Target ({{ tenant?.currency || 'KES' }})</label>
                            <input v-model.number="targetRevenueInput" type="number" min="0" step="100"
                                class="w-full px-3 py-2 text-sm rounded-xl bg-[var(--surface-hover)] border border-[var(--border-card)] text-[var(--text-main)] focus:border-[var(--brand)] focus:ring-1 focus:ring-[var(--brand)]" />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-muted)] mb-1">New Subscribers Target</label>
                            <input v-model.number="targetSubscribersInput" type="number" min="0"
                                class="w-full px-3 py-2 text-sm rounded-xl bg-[var(--surface-hover)] border border-[var(--border-card)] text-[var(--text-main)] focus:border-[var(--brand)] focus:ring-1 focus:ring-[var(--brand)]" />
                        </div>
                    </div>
                    <div class="flex justify-end gap-3 mt-6">
                        <button @click="showTargetModal = false"
                            class="px-4 py-2 text-xs font-semibold rounded-xl border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] transition">
                            Cancel
                        </button>
                        <button @click="saveTargets"
                            class="px-5 py-2 text-xs font-bold rounded-xl bg-[var(--brand)] text-black hover:opacity-90 transition">
                            Save Target
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

    </AuthenticatedLayout>
</template>
