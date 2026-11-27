<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import EChart from '@/Components/EChart.vue';
import {
    TrendingUp,
    TrendingDown,
    Users,
    UserCheck,
    Radio,
    Network,
    Calendar,
    RefreshCw,
    Activity,
    Info,
    CheckCircle2,
    Clock,
    AlertCircle,
    ArrowUpRight,
    ArrowDownRight,
    ShieldCheck,
    UserMinus,
    UserPlus,
} from 'lucide-vue-next';

const props = defineProps({
    retentionData: {
        type: Object,
        required: true,
    },
    growthData: {
        type: Object,
        required: true,
    },
    churnData: {
        type: Object,
        required: true,
    },
    activityData: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({
            service: 'hotspot',
            period: 'monthly',
            start_date: null,
            end_date: null,
        }),
    },
    tenantInfo: {
        type: Object,
        default: () => ({
            name: 'AlphaConnect ISP',
            timezone: 'Africa/Nairobi',
            currency: 'KES',
        }),
    },
    lifecycleConfig: {
        type: Object,
        default: () => ({
            pppoe_grace_days: 7,
            pppoe_churn_days: 90,
        }),
    },
});

const currentService = ref(props.filters.service || 'hotspot');
const currentPeriod = ref(props.filters.period || 'monthly');
const isLoading = ref(false);

// Reactive theme tokens extracted dynamically from CSS custom properties
const themeTokens = ref({
    brand: '#f59e0b',
    brandText: '#fbbf24',
    textMain: '#f8fafc',
    textMuted: '#94a3b8',
    surfaceCard: '#0b1120',
    surfaceHover: '#111a2e',
    borderCard: 'rgba(255, 255, 255, 0.08)',
    statusActive: '#10b981',
    statusSuspended: '#ef4444',
    statusPending: '#f59e0b',
    statusInfo: '#06b6d4',
    statusReactivated: '#818cf8',
    isDark: true,
});

const updateThemeTokens = () => {
    if (typeof window === 'undefined' || typeof document === 'undefined') return;
    const style = getComputedStyle(document.documentElement);
    const mode = document.documentElement.getAttribute('data-theme') || 'dark';

    themeTokens.value = {
        brand: style.getPropertyValue('--brand').trim() || '#f59e0b',
        brandText: style.getPropertyValue('--brand-text').trim() || '#fbbf24',
        textMain: style.getPropertyValue('--text-main').trim() || (mode === 'light' ? '#0f172a' : '#f8fafc'),
        textMuted: style.getPropertyValue('--text-muted').trim() || (mode === 'light' ? '#64748b' : '#94a3b8'),
        surfaceCard: style.getPropertyValue('--surface-card').trim() || (mode === 'light' ? '#ffffff' : '#0b1120'),
        surfaceHover: style.getPropertyValue('--surface-hover').trim() || (mode === 'light' ? '#f1f5f9' : '#111a2e'),
        borderCard: style.getPropertyValue('--border-card').trim() || (mode === 'light' ? 'rgba(15, 23, 42, 0.09)' : 'rgba(255, 255, 255, 0.08)'),
        statusActive: style.getPropertyValue('--status-active-text').trim() || '#10b981',
        statusSuspended: style.getPropertyValue('--status-suspended-text').trim() || '#ef4444',
        statusPending: style.getPropertyValue('--status-pending-text').trim() || '#f59e0b',
        statusInfo: style.getPropertyValue('--status-info-text').trim() || '#06b6d4',
        statusReactivated: style.getPropertyValue('--status-reactivated-text').trim() || '#818cf8',
        isDark: mode !== 'light',
    };
};

let themeObserver = null;

onMounted(() => {
    updateThemeTokens();
    if (typeof window !== 'undefined' && window.MutationObserver) {
        themeObserver = new MutationObserver(() => {
            updateThemeTokens();
        });
        themeObserver.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['data-theme', 'style', 'class'],
        });
    }
});

onUnmounted(() => {
    if (themeObserver) {
        themeObserver.disconnect();
    }
});

// Trigger filter change without destroying state
const applyFilter = (service, period) => {
    if (isLoading.value) return;
    currentService.value = service;
    currentPeriod.value = period;
    isLoading.value = true;

    router.get(
        route('analytics.index'),
        {
            service: currentService.value,
            period: currentPeriod.value,
        },
        {
            preserveState: true,
            preserveScroll: true,
            onFinish: () => {
                isLoading.value = false;
                updateThemeTokens();
            },
        }
    );
};

// ─── Summary Metrics ──────────────────────────────────────────────────────────
const avgRetentionRate = computed(() => {
    return props.retentionData.summary?.average_retention_rate ?? null;
});

const avgChurnRate = computed(() => {
    return props.churnData.summary?.average_churn_rate ?? null;
});

const totalChurned = computed(() => {
    return props.churnData.summary?.total_churned ?? 0;
});

const totalAtRisk = computed(() => {
    return props.churnData.summary?.total_at_risk ?? 0;
});

const pppoeChurnDays = computed(() => props.lifecycleConfig?.pppoe_churn_days ?? 90);
const pppoeGraceDays = computed(() => props.lifecycleConfig?.pppoe_grace_days ?? 7);

const netPeriodGrowth = computed(() => {
    return props.growthData.summary?.net_period_growth ?? 0;
});

const overallGrowthRate = computed(() => {
    return props.growthData.summary?.overall_growth_rate ?? null;
});

const currentActiveBase = computed(() => {
    return props.activityData.summary?.current_active ?? props.growthData.summary?.current_active_base ?? 0;
});

const totalNewAcquisitions = computed(() => {
    return props.activityData.summary?.total_new_acquisitions ?? props.growthData.summary?.total_new_acquisitions ?? 0;
});

const totalReactivations = computed(() => {
    return props.activityData.summary?.total_reactivations ?? props.churnData.summary?.total_reactivated ?? 0;
});

// ─── 1. Customer Retention EChart Configuration ────────────────────────────────
const retentionChartOptions = computed(() => {
    const tokens = themeTokens.value;
    const seriesData = props.retentionData.series || [];
    const labels = seriesData.map((d) => d.label);
    const rates = seriesData.map((d) => (d.retention_rate !== null ? d.retention_rate : null));

    return {
        backgroundColor: 'transparent',
        tooltip: {
            trigger: 'axis',
            confine: true,
            axisPointer: {
                type: 'line',
                lineStyle: {
                    color: tokens.brand,
                    type: 'dashed',
                    width: 1.5,
                },
            },
            backgroundColor: tokens.isDark ? 'rgba(11, 17, 32, 0.96)' : 'rgba(255, 255, 255, 0.96)',
            borderColor: tokens.borderCard,
            borderWidth: 1,
            padding: [12, 16],
            extraCssText: 'box-shadow: 0 12px 28px -4px rgba(0, 0, 0, 0.45); z-index: 9999; pointer-events: none; border-radius: 12px;',
            textStyle: {
                color: tokens.textMain,
                fontFamily: 'JetBrains Mono',
                fontSize: 12,
            },
            formatter: (params) => {
                if (!params || !params.length) return '';
                const idx = params[0].dataIndex;
                const item = seriesData[idx];
                if (!item) return '';

                const rateFormatted = item.retention_rate !== null ? `${item.retention_rate}%` : `<span style="color:${tokens.textMuted};">Not available: no customers to measure</span>`;
                const statusBadge = item.is_provisional
                    ? `<span style="color:${tokens.statusPending};font-size:10px;">[Estimate]</span>`
                    : `<span style="color:${tokens.statusActive};font-size:10px;">[Checked]</span>`;

                return `
                    <div style="font-weight:700;margin-bottom:6px;border-bottom:1px solid ${tokens.borderCard};padding-bottom:4px;display:flex;justify-content:space-between;gap:12px;">
                        <span>${item.full_label || item.label}</span>
                        ${statusBadge}
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.textMuted};">Retention Rate:</span>
                        <strong style="color:${tokens.brandText};font-size:12px;">${rateFormatted}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.textMuted};">Retained Customers:</span>
                        <strong style="color:${tokens.textMain};">${item.retained_count.toLocaleString()}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.textMuted};">Customers at start:</span>
                        <strong style="color:${tokens.textMain};">${item.starting_cohort_count.toLocaleString()}</strong>
                    </div>
                    <div style="font-size:10px;color:${tokens.textMuted};margin-top:6px;border-top:1px dashed ${tokens.borderCard};padding-top:4px;">
                        Based on customers still active from the starting group.
                    </div>
                `;
            },
        },
        grid: {
            left: '3%',
            right: '4%',
            bottom: '4%',
            top: '12%',
            containLabel: true,
        },
        xAxis: {
            type: 'category',
            data: labels,
            axisLine: { lineStyle: { color: tokens.borderCard } },
            axisTick: { show: false },
            axisLabel: {
                color: tokens.textMuted,
                fontSize: 11,
                fontFamily: 'JetBrains Mono',
            },
        },
        yAxis: {
            type: 'value',
            min: 0,
            max: 100,
            axisLabel: {
                color: tokens.textMuted,
                fontSize: 11,
                fontFamily: 'JetBrains Mono',
                formatter: '{value}%',
            },
            splitLine: {
                lineStyle: {
                    color: tokens.borderCard,
                    type: 'dashed',
                },
            },
        },
        series: [
            {
                name: 'Retention Rate',
                type: 'line',
                data: rates,
                smooth: true,
                symbol: 'circle',
                symbolSize: 7,
                showSymbol: true,
                label: {
                    show: true,
                    position: 'top',
                    formatter: (p) => (p.value !== null && p.value !== undefined ? `${p.value}%` : ''),
                    color: tokens.textMain,
                    fontSize: 10,
                    fontFamily: 'JetBrains Mono',
                },
                lineStyle: {
                    color: tokens.brand,
                    width: 3,
                },
                itemStyle: {
                    color: tokens.brand,
                    borderColor: tokens.surfaceCard,
                    borderWidth: 2,
                },
                areaStyle: {
                    color: {
                        type: 'linear',
                        x: 0,
                        y: 0,
                        x2: 0,
                        y2: 1,
                        colorStops: [
                            { offset: 0, color: tokens.brand + '33' },
                            { offset: 1, color: tokens.brand + '00' },
                        ],
                    },
                },
            },
        ],
    };
});

// ─── 2. Customer Growth EChart Configuration ──────────────────────────────────
const growthChartOptions = computed(() => {
    const tokens = themeTokens.value;
    const seriesData = props.growthData.series || [];
    const labels = seriesData.map((d) => d.label);
    const growthRates = seriesData.map((d) => (d.growth_rate !== null ? d.growth_rate : null));
    const netAdditions = seriesData.map((d) => d.net_additions);

    return {
        backgroundColor: 'transparent',
        tooltip: {
            trigger: 'axis',
            confine: true,
            axisPointer: {
                type: 'shadow',
                shadowStyle: {
                    color: tokens.isDark ? 'rgba(255, 255, 255, 0.05)' : 'rgba(0, 0, 0, 0.05)',
                },
            },
            backgroundColor: tokens.isDark ? 'rgba(11, 17, 32, 0.96)' : 'rgba(255, 255, 255, 0.96)',
            borderColor: tokens.borderCard,
            borderWidth: 1,
            padding: [12, 16],
            extraCssText: 'box-shadow: 0 12px 28px -4px rgba(0, 0, 0, 0.45); z-index: 9999; pointer-events: none; border-radius: 12px;',
            textStyle: {
                color: tokens.textMain,
                fontFamily: 'JetBrains Mono',
                fontSize: 12,
            },
            formatter: (params) => {
                if (!params || !params.length) return '';
                const idx = params[0].dataIndex;
                const item = seriesData[idx];
                if (!item) return '';

                const rateFormatted = item.growth_rate !== null
                    ? `${item.growth_rate > 0 ? '+' : ''}${item.growth_rate}%`
                    : `<span style="color:${tokens.textMuted};">New Customer Base</span>`;

                const netColor = item.net_additions >= 0 ? tokens.statusActive : tokens.statusSuspended;
                const netSign = item.net_additions > 0 ? '+' : '';

                return `
                    <div style="font-weight:700;margin-bottom:6px;border-bottom:1px solid ${tokens.borderCard};padding-bottom:4px;display:flex;justify-content:space-between;gap:12px;">
                        <span>${item.full_label || item.label}</span>
                        <span style="color:${netColor};font-weight:bold;">${netSign}${item.net_additions} net</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.textMuted};">Growth Rate:</span>
                        <strong style="color:${tokens.brandText};">${rateFormatted}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.textMuted};">Opening Population:</span>
                        <strong style="color:${tokens.textMain};">${item.opening_population.toLocaleString()}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.textMuted};">New Acquisitions:</span>
                        <strong style="color:${tokens.statusActive};">+${item.new_acquisitions.toLocaleString()}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.textMuted};">Reactivations:</span>
                        <strong style="color:${tokens.statusInfo};">+${item.reactivations.toLocaleString()}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.textMuted};">Churned / Inactive:</span>
                        <strong style="color:${tokens.statusSuspended};">-${item.churned_count.toLocaleString()}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;border-top:1px dashed ${tokens.borderCard};padding-top:3px;">
                        <span style="color:${tokens.textMuted};">Closing Population:</span>
                        <strong style="color:${tokens.textMain};">${item.closing_population.toLocaleString()}</strong>
                    </div>
                    <div style="font-size:10px;color:${tokens.textMuted};margin-top:4px;">
                        Totals check: ${item.reconciliation.is_reconciled ? '✓ They match' : '⚠ Difference: ' + item.reconciliation.unaccounted_variance}
                    </div>
                `;
            },
        },
        grid: {
            left: '3%',
            right: '4%',
            bottom: '4%',
            top: '12%',
            containLabel: true,
        },
        xAxis: {
            type: 'category',
            data: labels,
            axisLine: { lineStyle: { color: tokens.borderCard } },
            axisTick: { show: false },
            axisLabel: {
                color: tokens.textMuted,
                fontSize: 11,
                fontFamily: 'JetBrains Mono',
            },
        },
        yAxis: [
            {
                type: 'value',
                name: 'Net Additions',
                nameTextStyle: {
                    color: tokens.textMuted,
                    fontSize: 10,
                    fontFamily: 'JetBrains Mono',
                },
                axisLabel: {
                    color: tokens.textMuted,
                    fontSize: 10,
                    fontFamily: 'JetBrains Mono',
                },
                splitLine: {
                    lineStyle: {
                        color: tokens.borderCard,
                        type: 'dashed',
                    },
                },
            },
            {
                type: 'value',
                name: 'Growth Rate',
                nameTextStyle: {
                    color: tokens.textMuted,
                    fontSize: 10,
                    fontFamily: 'JetBrains Mono',
                },
                axisLabel: {
                    color: tokens.textMuted,
                    fontSize: 10,
                    fontFamily: 'JetBrains Mono',
                    formatter: '{value}%',
                },
                splitLine: { show: false },
            },
        ],
        series: [
            {
                name: 'Net Additions',
                type: 'bar',
                yAxisIndex: 0,
                barWidth: '36%',
                data: netAdditions.map((val) => ({
                    value: val,
                    itemStyle: {
                        color: val >= 0 ? tokens.brand : tokens.statusSuspended,
                        borderRadius: val >= 0 ? [4, 4, 0, 0] : [0, 0, 4, 4],
                    },
                })),
            },
            {
                name: 'Growth Rate (%)',
                type: 'line',
                yAxisIndex: 1,
                data: growthRates,
                smooth: true,
                symbol: 'diamond',
                symbolSize: 8,
                lineStyle: {
                    color: tokens.statusActive,
                    width: 2.5,
                },
                itemStyle: {
                    color: tokens.statusActive,
                },
            },
        ],
    };
});

// ─── 3. Customer Churn Line Chart EChart Configuration (# 4 Prompt) ───────────
const churnChartOptions = computed(() => {
    const tokens = themeTokens.value;
    const seriesData = props.churnData.series || [];
    const labels = seriesData.map((d) => d.label);
    const churnRates = seriesData.map((d) => (d.churn_rate !== null ? d.churn_rate : null));
    const atRiskCounts = seriesData.map((d) => d.at_risk_count ?? 0);
    const isPppoe = currentService.value === 'pppoe';

    const yAxes = isPppoe
        ? [
            {
                type: 'value',
                min: 0,
                max: 100,
                interval: 20,
                name: 'Churn Rate (%)',
                nameTextStyle: {
                    color: tokens.textMuted,
                    fontSize: 10,
                    fontFamily: 'JetBrains Mono',
                },
                axisLabel: {
                    color: tokens.textMuted,
                    fontSize: 10,
                    fontFamily: 'JetBrains Mono',
                    formatter: '{value}%',
                },
                splitLine: {
                    lineStyle: {
                        color: tokens.borderCard,
                        type: 'dashed',
                    },
                },
            },
            {
                type: 'value',
                name: 'At-Risk (Accounts)',
                minInterval: 1,
                nameTextStyle: {
                    color: tokens.textMuted,
                    fontSize: 10,
                    fontFamily: 'JetBrains Mono',
                },
                axisLabel: {
                    color: tokens.textMuted,
                    fontSize: 10,
                    fontFamily: 'JetBrains Mono',
                },
                splitLine: { show: false },
            },
        ]
        : {
            type: 'value',
            min: 0,
            max: 100,
            interval: 20,
            name: 'Churn Rate (%)',
            nameTextStyle: {
                color: tokens.textMuted,
                fontSize: 10,
                fontFamily: 'JetBrains Mono',
            },
            axisLabel: {
                color: tokens.textMuted,
                fontSize: 10,
                fontFamily: 'JetBrains Mono',
                formatter: '{value}%',
            },
            splitLine: {
                lineStyle: {
                    color: tokens.borderCard,
                    type: 'dashed',
                },
            },
        };

    const series = [];

    if (isPppoe) {
        series.push({
            name: 'At-Risk (Grace/Susp.)',
            type: 'bar',
            yAxisIndex: 1,
            data: atRiskCounts,
            barMaxWidth: 20,
            itemStyle: {
                color: tokens.statusPending,
                borderRadius: [4, 4, 0, 0],
                opacity: 0.7,
            },
        });
    }

    series.push({
        name: 'Churn Rate (%)',
        type: 'line',
        yAxisIndex: 0,
        data: churnRates,
        smooth: true,
        symbol: 'circle',
        symbolSize: 7,
        label: {
            show: true,
            position: 'top',
            color: tokens.textMain,
            fontSize: 10,
            fontFamily: 'JetBrains Mono',
            formatter: (params) => (params.value !== null ? `${params.value}%` : ''),
        },
        lineStyle: {
            color: tokens.statusSuspended,
            width: 3,
        },
        itemStyle: {
            color: tokens.statusSuspended,
            borderColor: tokens.surfaceCard,
            borderWidth: 2,
        },
        areaStyle: {
            color: {
                type: 'linear',
                x: 0,
                y: 0,
                x2: 0,
                y2: 1,
                colorStops: [
                    { offset: 0, color: tokens.statusSuspended + '33' },
                    { offset: 1, color: tokens.statusSuspended + '00' },
                ],
            },
        },
    });

    return {
        backgroundColor: 'transparent',
        tooltip: {
            trigger: 'axis',
            confine: true,
            axisPointer: {
                type: 'line',
                lineStyle: {
                    color: tokens.statusSuspended,
                    type: 'dashed',
                    width: 1.5,
                },
            },
            backgroundColor: tokens.isDark ? 'rgba(11, 17, 32, 0.96)' : 'rgba(255, 255, 255, 0.96)',
            borderColor: tokens.borderCard,
            borderWidth: 1,
            padding: [12, 16],
            extraCssText: 'box-shadow: 0 12px 28px -4px rgba(0, 0, 0, 0.45); z-index: 9999; pointer-events: none; border-radius: 12px;',
            textStyle: {
                color: tokens.textMain,
                fontFamily: 'JetBrains Mono',
                fontSize: 12,
            },
            formatter: (params) => {
                if (!params || !params.length) return '';
                const idx = params[0].dataIndex;
                const item = seriesData[idx];
                if (!item) return '';

                const rateFormatted = item.churn_rate !== null
                    ? `${item.churn_rate}%`
                    : `<span style="color:${tokens.textMuted};">No customers at start of period</span>`;

                if (isPppoe) {
                    const atRiskRateStr = item.at_risk_rate !== null ? `(${item.at_risk_rate}%)` : '';
                    return `
                        <div style="font-weight:700;margin-bottom:6px;border-bottom:1px solid ${tokens.borderCard};padding-bottom:4px;display:flex;justify-content:space-between;gap:12px;">
                            <span>${item.full_label || item.label}</span>
                            <span style="color:${tokens.statusSuspended};font-weight:bold;">${rateFormatted} churn</span>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                            <span style="color:${tokens.textMuted};">Cohort at start:</span>
                            <strong style="color:${tokens.textMain};">${item.starting_cohort_count.toLocaleString()} accounts</strong>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                            <span style="color:${tokens.statusPending};">● At-Risk (Grace/Susp):</span>
                            <strong style="color:${tokens.statusPending};">${(item.at_risk_count ?? 0).toLocaleString()} ${atRiskRateStr}</strong>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                            <span style="color:${tokens.statusSuspended};">● Confirmed Churned (${pppoeChurnDays.value}d+):</span>
                            <strong style="color:${tokens.statusSuspended};">${item.churned_count.toLocaleString()} (${rateFormatted})</strong>
                        </div>
                        <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                            <span style="color:${tokens.statusInfo};">Reactivations:</span>
                            <strong style="color:${tokens.statusInfo};">+${item.reactivated_count.toLocaleString()}</strong>
                        </div>
                        <div style="font-size:10px;color:${tokens.textMuted};margin-top:6px;line-height:1.3;border-top:1px dashed ${tokens.borderCard};padding-top:4px;">
                            ${item.effective_churn_window}
                        </div>
                    `;
                }

                return `
                    <div style="font-weight:700;margin-bottom:6px;border-bottom:1px solid ${tokens.borderCard};padding-bottom:4px;display:flex;justify-content:space-between;gap:12px;">
                        <span>${item.full_label || item.label}</span>
                        <span style="color:${tokens.statusSuspended};font-weight:bold;">${rateFormatted} churn</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.textMuted};">Customers at start of period:</span>
                        <strong style="color:${tokens.textMain};">${item.starting_cohort_count.toLocaleString()} accounts</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.textMuted};">Customers Churned:</span>
                        <strong style="color:${tokens.statusSuspended};">${item.churned_count.toLocaleString()}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.textMuted};">Reactivations:</span>
                        <strong style="color:${tokens.statusInfo};">+${item.reactivated_count.toLocaleString()}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;border-top:1px dashed ${tokens.borderCard};padding-top:4px;">
                        <span style="color:${tokens.textMuted};">Share who left:</span>
                        <strong style="color:${tokens.statusSuspended};font-size:12px;">${rateFormatted}</strong>
                    </div>
                    <div style="font-size:10px;color:${tokens.textMuted};margin-top:6px;line-height:1.3;">
                        ${item.effective_churn_window}
                    </div>
                `;
            },
        },
        grid: {
            left: '3%',
            right: isPppoe ? '5%' : '4%',
            bottom: '4%',
            top: '12%',
            containLabel: true,
        },
        xAxis: {
            type: 'category',
            data: labels,
            axisLine: { lineStyle: { color: tokens.borderCard } },
            axisTick: { show: false },
            axisLabel: {
                color: tokens.textMuted,
                fontSize: 11,
                fontFamily: 'JetBrains Mono',
            },
        },
        yAxis: yAxes,
        series: series,
    };
});

// ─── 4. Customer Activity & Acquisition EChart Configuration (# 5 Prompt) ───────
const activityChartOptions = computed(() => {
    const tokens = themeTokens.value;
    const seriesData = props.activityData.series || [];
    const labels = seriesData.map((d) => d.label);
    const activeCounts = seriesData.map((d) => d.active_count);
    const newCounts = seriesData.map((d) => d.new_count);
    const returningCounts = seriesData.map((d) => d.returning_count);
    const reactivatedCounts = seriesData.map((d) => d.reactivated_count);

    return {
        backgroundColor: 'transparent',
        legend: {
            show: true,
            top: '0%',
            right: '4%',
            textStyle: {
                color: tokens.textMuted,
                fontFamily: 'JetBrains Mono',
                fontSize: 11,
            },
            itemGap: 16,
            icon: 'circle',
        },
        tooltip: {
            trigger: 'axis',
            confine: true,
            axisPointer: {
                type: 'line',
                lineStyle: {
                    color: tokens.statusInfo,
                    type: 'dashed',
                    width: 1.5,
                },
            },
            backgroundColor: tokens.isDark ? 'rgba(11, 17, 32, 0.96)' : 'rgba(255, 255, 255, 0.96)',
            borderColor: tokens.borderCard,
            borderWidth: 1,
            padding: [12, 16],
            extraCssText: 'box-shadow: 0 12px 28px -4px rgba(0, 0, 0, 0.45); z-index: 9999; pointer-events: none; border-radius: 12px;',
            textStyle: {
                color: tokens.textMain,
                fontFamily: 'JetBrains Mono',
                fontSize: 12,
            },
            formatter: (params) => {
                if (!params || !params.length) return '';
                const idx = params[0].dataIndex;
                const item = seriesData[idx];
                if (!item) return '';

                return `
                    <div style="font-weight:700;margin-bottom:6px;border-bottom:1px solid ${tokens.borderCard};padding-bottom:4px;display:flex;justify-content:space-between;gap:12px;">
                        <span>${item.full_label || item.label}</span>
                        <span style="color:${tokens.statusInfo};font-weight:bold;">${item.active_count.toLocaleString()} Active</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.statusActive};">● New Customers:</span>
                        <strong style="color:${tokens.statusActive};">+${item.new_count.toLocaleString()}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.brandText};">● Returning / Existing:</span>
                        <strong style="color:${tokens.brandText};">${item.returning_count.toLocaleString()}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;">
                        <span style="color:${tokens.statusReactivated};">● Reactivated:</span>
                        <strong style="color:${tokens.statusReactivated};">+${item.reactivated_count.toLocaleString()}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:16px;margin:3px 0;font-size:11px;border-top:1px dashed ${tokens.borderCard};padding-top:4px;">
                        <span style="color:${tokens.textMuted};">Customer totals:</span>
                        <strong style="color:${item.breakdown_reconciled ? tokens.statusActive : tokens.statusSuspended};">
                            ${item.breakdown_reconciled ? '✓ Match' : 'Difference'}
                        </strong>
                    </div>
                    <div style="font-size:10px;color:${tokens.textMuted};margin-top:6px;">
                        ${props.activityData.identity_definition || 'Unique verified customer identities'}
                    </div>
                `;
            },
        },
        grid: {
            left: '3%',
            right: '4%',
            bottom: '4%',
            top: '14%',
            containLabel: true,
        },
        xAxis: {
            type: 'category',
            data: labels,
            axisLine: { lineStyle: { color: tokens.borderCard } },
            axisTick: { show: false },
            axisLabel: {
                color: tokens.textMuted,
                fontSize: 11,
                fontFamily: 'JetBrains Mono',
            },
        },
        yAxis: {
            type: 'value',
            name: 'Unique Accounts',
            nameTextStyle: {
                color: tokens.textMuted,
                fontSize: 10,
                fontFamily: 'JetBrains Mono',
            },
            axisLabel: {
                color: tokens.textMuted,
                fontSize: 10,
                fontFamily: 'JetBrains Mono',
            },
            splitLine: {
                lineStyle: {
                    color: tokens.borderCard,
                    type: 'dashed',
                },
            },
        },
        series: [
            {
                name: 'Active Customers',
                type: 'line',
                data: activeCounts,
                smooth: true,
                symbol: 'diamond',
                symbolSize: 8,
                label: {
                    show: true,
                    position: 'top',
                    color: tokens.statusInfo,
                    fontSize: 10,
                    fontFamily: 'JetBrains Mono',
                },
                lineStyle: {
                    color: tokens.statusInfo,
                    width: 3,
                },
                itemStyle: {
                    color: tokens.statusInfo,
                    borderColor: tokens.surfaceCard,
                    borderWidth: 2,
                },
            },
            {
                name: 'New Customers',
                type: 'line',
                data: newCounts,
                smooth: true,
                symbol: 'circle',
                symbolSize: 6,
                lineStyle: {
                    color: tokens.statusActive,
                    width: 2,
                },
                itemStyle: {
                    color: tokens.statusActive,
                },
            },
            {
                name: 'Existing / Returning',
                type: 'line',
                data: returningCounts,
                smooth: true,
                symbol: 'roundRect',
                symbolSize: 6,
                lineStyle: {
                    color: tokens.brand,
                    width: 2,
                },
                itemStyle: {
                    color: tokens.brand,
                },
            },
            {
                name: 'Reactivated',
                type: 'line',
                data: reactivatedCounts,
                smooth: true,
                symbol: 'triangle',
                symbolSize: 6,
                lineStyle: {
                    color: tokens.statusReactivated,
                    width: 2,
                    type: 'dashed',
                },
                itemStyle: {
                    color: tokens.statusReactivated,
                },
            },
        ],
    };
});
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Retention & Growth Analytics" />

        <div class="py-6 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto space-y-6">
            <!-- Top Header & Filter Controls -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 p-5 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] backdrop-blur-xl shadow-lg relative overflow-hidden">
                <!-- Title & Context -->
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <div class="w-8 h-8 rounded-lg bg-[var(--brand)]/15 border border-[var(--brand)]/30 flex items-center justify-center text-[var(--brand-text)]">
                            <Activity class="w-4 h-4" />
                        </div>
                        <h1 class="text-xl font-extrabold tracking-tight text-[var(--text-main)] font-space-grotesk">
                            Customer retention & growth
                        </h1>
                    </div>
                    <p class="text-xs text-[var(--text-muted)] font-mono">
                        {{ tenantInfo.name }} · Times shown in {{ tenantInfo.timezone }}
                    </p>
                </div>

                <!-- Filters Bar: Service Switcher & Period Switcher -->
                <div class="flex flex-wrap items-center gap-2.5">
                    <!-- Service Selector: Hotspot vs PPPoE -->
                    <div class="inline-flex p-1 rounded-xl bg-[var(--surface-hover)] border border-[var(--border-card)] select-none">
                        <button
                            type="button"
                            @click="applyFilter('hotspot', currentPeriod)"
                            :class="[
                                'flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all',
                                currentService === 'hotspot'
                                    ? 'bg-[var(--brand)] text-[var(--action-primary-fg)] shadow-sm'
                                    : 'text-[var(--text-muted)] hover:text-[var(--text-main)]',
                            ]"
                        >
                            <Radio class="w-3.5 h-3.5" />
                            <span>Hotspot</span>
                        </button>
                        <button
                            type="button"
                            @click="applyFilter('pppoe', currentPeriod)"
                            :class="[
                                'flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all',
                                currentService === 'pppoe'
                                    ? 'bg-[var(--brand)] text-[var(--action-primary-fg)] shadow-sm'
                                    : 'text-[var(--text-muted)] hover:text-[var(--text-main)]',
                            ]"
                        >
                            <Network class="w-3.5 h-3.5" />
                            <span>PPPoE</span>
                        </button>
                    </div>

                    <!-- Period Selector: Daily / Weekly / Monthly / Year -->
                    <div class="inline-flex p-1 rounded-xl bg-[var(--surface-hover)] border border-[var(--border-card)] select-none">
                        <button
                            v-for="p in ['daily', 'weekly', 'monthly', 'year']"
                            :key="p"
                            type="button"
                            @click="applyFilter(currentService, p)"
                            :class="[
                                'px-3 py-1.5 rounded-lg text-xs font-semibold capitalize transition-all',
                                currentPeriod === p
                                    ? 'bg-[var(--surface-card)] text-[var(--text-main)] border border-[var(--border-card)] shadow-xs'
                                    : 'text-[var(--text-muted)] hover:text-[var(--text-main)]',
                            ]"
                        >
                            {{ p }}
                        </button>
                    </div>

                    <!-- Refresh Button -->
                    <button
                        type="button"
                        @click="applyFilter(currentService, currentPeriod)"
                        :disabled="isLoading"
                        class="p-2 rounded-xl bg-[var(--surface-hover)] text-[var(--text-muted)] hover:text-[var(--text-main)] border border-[var(--border-card)] transition-colors disabled:opacity-50"
                        title="Refresh Analytics"
                    >
                        <RefreshCw :class="['w-4 h-4', isLoading ? 'animate-spin' : '']" />
                    </button>
                </div>
            </div>

            <!-- KPI Metric Cards (6 Responsive Cards) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3.5">
                <!-- Card 1: Cohort Retention Rate -->
                <div class="p-4 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] backdrop-blur-md relative overflow-hidden flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between text-[11px] text-[var(--text-muted)] font-mono mb-1.5">
                            <span>AVG RETENTION</span>
                            <UserCheck class="w-3.5 h-3.5 text-[var(--brand-text)]" />
                        </div>
                        <div class="text-xl font-black text-[var(--text-main)] font-mono">
                            {{ avgRetentionRate !== null ? `${avgRetentionRate}%` : 'N/A' }}
                        </div>
                    </div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-2 flex items-center gap-1">
                        <span class="inline-block w-1.5 h-1.5 rounded-full bg-[var(--brand)]"></span>
                        <span>{{ retentionData.summary?.total_retained?.toLocaleString() || 0 }} retained</span>
                    </div>
                </div>

                <!-- Card 2: Churn Rate (# 4 Prompt) -->
                <div class="p-4 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] backdrop-blur-md relative overflow-hidden flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between text-[11px] text-[var(--text-muted)] font-mono mb-1.5">
                            <span>AVG CHURN RATE</span>
                            <UserMinus class="w-3.5 h-3.5 text-[var(--status-suspended-text)]" />
                        </div>
                        <div class="text-xl font-black text-[var(--status-suspended-text)] font-mono">
                            {{ avgChurnRate !== null ? `${avgChurnRate}%` : 'N/A' }}
                        </div>
                    </div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-2 flex flex-col gap-1">
                        <div class="flex items-center gap-1">
                            <span class="inline-block w-1.5 h-1.5 rounded-full bg-[var(--status-suspended)]"></span>
                            <span>{{ totalChurned.toLocaleString() }} churned total</span>
                        </div>
                        <div v-if="currentService === 'pppoe'" class="flex items-center gap-1 text-[var(--status-pending-text)] font-mono">
                            <span class="inline-block w-1.5 h-1.5 rounded-full bg-[var(--status-pending)]"></span>
                            <span>{{ totalAtRisk.toLocaleString() }} at-risk (expired &lt; {{ pppoeChurnDays }}d)</span>
                        </div>
                    </div>
                </div>

                <!-- Card 3: Net Growth Rate (# 3 Prompt) -->
                <div class="p-4 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] backdrop-blur-md relative overflow-hidden flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between text-[11px] text-[var(--text-muted)] font-mono mb-1.5">
                            <span>NET GROWTH</span>
                            <TrendingUp v-if="overallGrowthRate >= 0" class="w-3.5 h-3.5 text-[var(--status-active-text)]" />
                            <TrendingDown v-else class="w-3.5 h-3.5 text-[var(--status-suspended-text)]" />
                        </div>
                        <div class="text-xl font-black text-[var(--text-main)] font-mono">
                            {{ overallGrowthRate !== null ? `${overallGrowthRate > 0 ? '+' : ''}${overallGrowthRate}%` : 'New Base' }}
                        </div>
                    </div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-2 flex items-center gap-1">
                        <span :class="['font-bold', netPeriodGrowth >= 0 ? 'text-[var(--status-active-text)]' : 'text-[var(--status-suspended-text)]']">
                            {{ netPeriodGrowth >= 0 ? `+${netPeriodGrowth}` : netPeriodGrowth }} net lines
                        </span>
                    </div>
                </div>

                <!-- Card 4: Current Active Population (# 5 Prompt) -->
                <div class="p-4 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] backdrop-blur-md relative overflow-hidden flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between text-[11px] text-[var(--text-muted)] font-mono mb-1.5">
                            <span>ACTIVE ACCOUNTS</span>
                            <Users class="w-3.5 h-3.5 text-[var(--status-info-text)]" />
                        </div>
                        <div class="text-xl font-black text-[var(--status-info-text)] font-mono">
                            {{ currentActiveBase.toLocaleString() }}
                        </div>
                    </div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-2">
                        {{ currentService === 'pppoe' ? 'Active subscribers' : 'Qualifying buyers' }}
                    </div>
                </div>

                <!-- Card 5: New Acquisitions (# 5 Prompt) -->
                <div class="p-4 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] backdrop-blur-md relative overflow-hidden flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between text-[11px] text-[var(--text-muted)] font-mono mb-1.5">
                            <span>NEW CUSTOMERS</span>
                            <UserPlus class="w-3.5 h-3.5 text-[var(--status-active-text)]" />
                        </div>
                        <div class="text-xl font-black text-[var(--status-active-text)] font-mono">
                            +{{ totalNewAcquisitions.toLocaleString() }}
                        </div>
                    </div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-2">
                        First-time accounts
                    </div>
                </div>

                <!-- Card 6: Total Reactivations (# 5 Prompt) -->
                <div class="p-4 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] backdrop-blur-md relative overflow-hidden flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between text-[11px] text-[var(--text-muted)] font-mono mb-1.5">
                            <span>REACTIVATIONS</span>
                            <RefreshCw class="w-3.5 h-3.5 text-[var(--status-reactivated-text)]" />
                        </div>
                        <div class="text-xl font-black text-[var(--status-reactivated-text)] font-mono">
                            +{{ totalReactivations.toLocaleString() }}
                        </div>
                    </div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-2">
                        Returned from lapse
                    </div>
                </div>
            </div>

            <!-- Customer retention and churn -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Panel 1: Customer Retention Line Chart (# 2 Prompt) -->
                <div class="p-6 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] backdrop-blur-xl shadow-md flex flex-col justify-between">
                    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2 border-b border-[var(--border-card)] pb-4 min-h-[64px]">
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-base font-bold text-[var(--text-main)] font-space-grotesk">
                                    Customers who stay
                                </h2>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-[var(--brand)]/15 text-[var(--brand-text)] border border-[var(--brand)]/30">
                                    {{ currentService.toUpperCase() }} · {{ currentPeriod.toUpperCase() }}
                                </span>
                            </div>
                            <p class="text-xs text-[var(--text-muted)] mt-1 line-clamp-2">
                                {{ retentionData.definition }}
                            </p>
                        </div>

                        <div class="flex items-center gap-2 text-xs font-mono text-[var(--text-muted)] whitespace-nowrap shrink-0">
                            <span class="inline-block w-2 h-2 rounded-full bg-[var(--brand)]"></span>
                            <span>0% - 100% Survival</span>
                        </div>
                    </div>

                    <!-- Retention Chart Canvas (Standard Height) -->
                    <div class="h-[340px] w-full relative pt-2">
                        <EChart
                            :options="retentionChartOptions"
                            height="100%"
                            width="100%"
                        />
                    </div>

                    <div class="text-[11px] font-mono text-[var(--text-muted)] pt-3 border-t border-[var(--border-card)] flex items-center justify-between">
                        <span>Share of customers still active over time</span>
                        <span class="text-[var(--brand-text)] font-bold">{{ avgRetentionRate !== null ? `${avgRetentionRate}% Avg` : 'N/A' }}</span>
                    </div>
                </div>

                <!-- Panel 2: Customer Churn Rate Line Chart (# 4 Prompt) -->
                <div class="p-6 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] backdrop-blur-xl shadow-md flex flex-col justify-between">
                    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2 border-b border-[var(--border-card)] pb-4 min-h-[64px]">
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-base font-bold text-[var(--text-main)] font-space-grotesk">
                                    Customers who leave
                                </h2>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-[var(--status-suspended)]/15 text-[var(--status-suspended-text)] border border-[var(--status-suspended)]/30">
                                    {{ currentService === 'hotspot' ? `${churnData.inactivity_threshold_days}-DAY INACTIVITY` : `CONFIRMED CHURN · ${pppoeChurnDays}-DAY THRESHOLD` }}
                                </span>
                            </div>
                            <p class="text-xs text-[var(--text-muted)] mt-1 line-clamp-2">
                                {{ currentService === 'pppoe'
                                    ? `PPPoE Confirmed Churn: Subscribers active at period start who reached ${pppoeChurnDays}+ days without active broadband coverage or cancelled. Grace period: ${pppoeGraceDays} days. Expired < ${pppoeChurnDays} days are tracked as at-risk.`
                                    : churnData.definition }}
                            </p>
                        </div>

                        <div class="flex items-center gap-3 text-xs font-mono text-[var(--text-muted)] whitespace-nowrap shrink-0">
                            <div v-if="currentService === 'pppoe'" class="flex items-center gap-1">
                                <span class="inline-block w-2 h-2 rounded-full bg-[var(--status-pending)]"></span>
                                <span class="text-[10px]">At-Risk (Grace/Susp.)</span>
                            </div>
                            <div class="flex items-center gap-1">
                                <span class="inline-block w-2 h-2 rounded-full bg-[var(--status-suspended)]"></span>
                                <span class="text-[10px]">Confirmed Churn</span>
                            </div>
                        </div>
                    </div>

                    <!-- Churn Chart Canvas (Standard Height) -->
                    <div class="h-[340px] w-full relative pt-2">
                        <EChart
                            :options="churnChartOptions"
                            height="100%"
                            width="100%"
                        />
                    </div>

                    <div class="text-[11px] font-mono text-[var(--text-muted)] pt-3 border-t border-[var(--border-card)] flex items-center justify-between">
                        <span>Customers who stop using or cancel service</span>
                        <span class="text-[var(--status-suspended-text)] font-bold">{{ avgChurnRate !== null ? `${avgChurnRate}% Avg` : 'N/A' }}</span>
                    </div>
                </div>
            </div>

            <!-- Charts Row 2: Population Movements (Growth & Activity) -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Panel 3: Customer Growth Line & Net Additions Chart (# 3 Prompt) -->
                <div class="p-6 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] backdrop-blur-xl shadow-md flex flex-col justify-between">
                    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2 border-b border-[var(--border-card)] pb-4 min-h-[64px]">
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-base font-bold text-[var(--text-main)] font-space-grotesk">
                                    Customer Growth & Net Additions
                                </h2>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-[var(--status-active)]/15 text-[var(--status-active-text)] border border-[var(--status-active)]/30">
                                    Totals checked
                                </span>
                            </div>
                            <p class="text-xs text-[var(--text-muted)] mt-1 line-clamp-2">
                                {{ growthData.definition }}
                            </p>
                        </div>

                        <div class="flex items-center gap-3 text-xs font-mono shrink-0">
                            <div class="flex items-center gap-1 text-[var(--text-muted)]">
                                <span class="inline-block w-2.5 h-2.5 rounded-xs bg-[var(--brand)]"></span>
                                <span>Net</span>
                            </div>
                            <div class="flex items-center gap-1 text-[var(--text-muted)]">
                                <span class="inline-block w-2.5 h-1 bg-[var(--status-active)]"></span>
                                <span>Rate %</span>
                            </div>
                        </div>
                    </div>

                    <!-- Growth Chart Canvas (Standard Height) -->
                    <div class="h-[340px] w-full relative pt-2">
                        <EChart
                            :options="growthChartOptions"
                            height="100%"
                            width="100%"
                        />
                    </div>

                    <div class="text-[11px] font-mono text-[var(--text-muted)] pt-3 border-t border-[var(--border-card)] flex items-center justify-between">
                        <span>Net change = customers at end − customers at start</span>
                        <span :class="['font-bold', netPeriodGrowth >= 0 ? 'text-[var(--status-active-text)]' : 'text-[var(--status-suspended-text)]']">
                            {{ netPeriodGrowth >= 0 ? `+${netPeriodGrowth}` : netPeriodGrowth }} net lines
                        </span>
                    </div>
                </div>

                <!-- Panel 4: Customer Activity & Acquisition Chart (# 5 Prompt) -->
                <div class="p-6 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] backdrop-blur-xl shadow-md flex flex-col justify-between">
                    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2 border-b border-[var(--border-card)] pb-4 min-h-[64px]">
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-base font-bold text-[var(--text-main)] font-space-grotesk">
                                    Customer Activity & Acquisition
                                </h2>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-[var(--status-info)]/15 text-[var(--status-info-text)] border border-[var(--status-info)]/30">
                                    BREAKDOWN
                                </span>
                            </div>
                            <p class="text-xs text-[var(--text-muted)] mt-1 line-clamp-2">
                                {{ activityData.definition }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 text-xs font-mono shrink-0">
                            <div class="flex items-center gap-1 text-[var(--text-muted)]">
                                <span class="inline-block w-2 h-2 rounded-full bg-[var(--status-info)]"></span>
                                <span>Active</span>
                            </div>
                            <div class="flex items-center gap-1 text-[var(--text-muted)]">
                                <span class="inline-block w-2 h-2 rounded-full bg-[var(--status-active)]"></span>
                                <span>New</span>
                            </div>
                            <div class="flex items-center gap-1 text-[var(--text-muted)]">
                                <span class="inline-block w-2 h-2 rounded-full bg-[var(--brand)]"></span>
                                <span>Return</span>
                            </div>
                            <div class="flex items-center gap-1 text-[var(--text-muted)]">
                                <span class="inline-block w-2 h-2 rounded-full bg-[var(--status-reactivated)]"></span>
                                <span>Reactivated</span>
                            </div>
                        </div>
                    </div>

                    <!-- Activity Chart Canvas (Standard Height) -->
                    <div class="h-[340px] w-full relative pt-2">
                        <EChart
                            :options="activityChartOptions"
                            height="100%"
                            width="100%"
                        />
                    </div>

                    <div class="text-[11px] font-mono text-[var(--text-muted)] pt-3 border-t border-[var(--border-card)] flex items-center justify-between">
                        <span class="truncate max-w-[280px]" :title="activityData.identity_definition">{{ activityData.identity_definition }}</span>
                        <span class="text-[var(--status-active-text)] font-bold shrink-0">Active customers include new, returning, and reactivated customers</span>
                    </div>
                </div>
            </div>

            <!-- Panel 5: Detailed Historical Movement & Audit Table -->
            <div class="p-6 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] backdrop-blur-xl shadow-md space-y-4">
                <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-3">
                    <h3 class="text-sm font-bold text-[var(--text-main)] font-space-grotesk">
                        Customer changes by period
                    </h3>
                    <span class="text-xs font-mono text-[var(--text-muted)]">
                        Customer counts and changes
                    </span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs font-mono border-collapse">
                        <thead>
                            <tr class="border-b border-[var(--border-card)] text-[var(--text-muted)] opacity-80">
                                <th class="py-2.5 px-3">Period</th>
                                <th class="py-2.5 px-3">Starting</th>
                                <th class="py-2.5 px-3">Active</th>
                                <th class="py-2.5 px-3">New</th>
                                <th class="py-2.5 px-3">Returning</th>
                                <th class="py-2.5 px-3">Reactivated</th>
                                <th class="py-2.5 px-3">Churned</th>
                                <th class="py-2.5 px-3">Ending</th>
                                <th class="py-2.5 px-3">Net</th>
                                <th class="py-2.5 px-3">Still active %</th>
                                <th class="py-2.5 px-3">Churn %</th>
                                <th class="py-2.5 px-3">Growth %</th>
                                <th class="py-2.5 px-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--border-card)]">
                            <tr
                                v-for="(item, idx) in growthData.series"
                                :key="idx"
                                class="hover:bg-[var(--surface-hover)]/50 transition-colors"
                            >
                                <td class="py-2.5 px-3 font-bold text-[var(--text-main)] whitespace-nowrap">
                                    {{ item.label }}
                                </td>
                                <td class="py-2.5 px-3 text-[var(--text-muted)]">
                                    {{ item.opening_population }}
                                </td>
                                <td class="py-2.5 px-3 text-[var(--status-info-text)] font-semibold">
                                    {{ activityData.series[idx]?.active_count ?? '—' }}
                                </td>
                                <td class="py-2.5 px-3 text-[var(--status-active-text)] font-semibold">
                                    +{{ activityData.series[idx]?.new_count ?? item.new_acquisitions }}
                                </td>
                                <td class="py-2.5 px-3 text-[var(--brand-text)] font-semibold">
                                    {{ activityData.series[idx]?.returning_count ?? '—' }}
                                </td>
                                <td class="py-2.5 px-3 text-[var(--status-reactivated-text)] font-semibold">
                                    +{{ activityData.series[idx]?.reactivated_count ?? item.reactivations }}
                                </td>
                                <td class="py-2.5 px-3 text-[var(--status-suspended-text)] font-semibold">
                                    -{{ churnData.series[idx]?.churned_count ?? item.churned_count }}
                                </td>
                                <td class="py-2.5 px-3 text-[var(--text-main)] font-bold">
                                    {{ item.closing_population }}
                                </td>
                                <td :class="['py-2.5 px-3 font-bold', item.net_additions >= 0 ? 'text-[var(--status-active-text)]' : 'text-[var(--status-suspended-text)]']">
                                    {{ item.net_additions > 0 ? `+${item.net_additions}` : item.net_additions }}
                                </td>
                                <td class="py-2.5 px-3 text-[var(--brand-text)] font-bold">
                                    {{ retentionData.series[idx]?.retention_rate !== null ? `${retentionData.series[idx]?.retention_rate}%` : '—' }}
                                </td>
                                <td class="py-2.5 px-3 text-[var(--status-suspended-text)] font-bold">
                                    {{ churnData.series[idx]?.churn_rate !== null ? `${churnData.series[idx]?.churn_rate}%` : '—' }}
                                </td>
                                <td class="py-2.5 px-3 text-[var(--status-active-text)] font-bold">
                                    {{ item.growth_rate !== null ? `${item.growth_rate}%` : '—' }}
                                </td>
                                <td class="py-2.5 px-3">
                                    <span
                                        v-if="item.is_provisional"
                                        class="px-1.5 py-0.5 rounded text-[10px] bg-[var(--status-pending)]/15 text-[var(--status-pending-text)] border border-[var(--status-pending)]/30"
                                    >
                                        Estimate
                                    </span>
                                    <span
                                        v-else
                                        class="px-1.5 py-0.5 rounded text-[10px] bg-[var(--status-active)]/15 text-[var(--status-active-text)] border border-[var(--status-active)]/30"
                                    >
                                        Checked
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
