<script setup>
import { ref, computed, onMounted, defineAsyncComponent } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DashboardHeroCard from '@/Components/DashboardHeroCard.vue';
import StatCard from '@/Components/StatCard.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TenantProvisioningStatus from '@/Components/TenantProvisioningStatus.vue';
import { usePlatformInvoiceQuote } from '@/composables/usePlatformInvoiceQuote';

const ActivityFeedCard = defineAsyncComponent(() => import('@/Components/ActivityFeedCard.vue'));
const Sidepanel = defineAsyncComponent(() => import('@/Components/Sidepanel.vue'));
const EChart = defineAsyncComponent(() => import('@/Components/EChart.vue'));
const ElaraChatWidget = defineAsyncComponent(() => import('@/Components/ElaraChatWidget.vue'));
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { 
    Users, 
    CheckCircle2, 
    AlertTriangle, 
    DollarSign, 
    FileText, 
    Wifi, 
    ArrowUpRight,
    PieChart,
    BarChart3,
    Network,
    Server,
    Zap,
    Activity,
    CreditCard,
    Ticket,
    ChevronRight,
    TrendingUp,
    ShieldAlert,
    ShieldCheck,
    Lock,
    Sparkles,
    Smartphone,
    Loader2,
    Calendar,
    X
} from 'lucide-vue-next';

const props = defineProps({
    licenseState: {
        type: Object,
        default: () => ({
            status: 'trial',
            is_expired: false,
            is_trial_active: true,
            days_remaining_trial: 14,
            expiry_date: '',
        }),
    },
    pendingPlatformInvoice: {
        type: Object,
        default: null,
    },
    stats: {
        type: Object,
        default: () => ({}),
    },
    activityFeed: {
        type: Array,
        default: () => [],
    },
    recentInvoices: {
        type: Array,
        default: () => [],
    },
    plans: {
        type: Array,
        default: () => [],
    },
    revenueChart: {
        type: Array,
        default: () => [],
    },
    revenueCharts: {
        type: Object,
        default: () => ({}),
    },
    onboardingState: {
        type: Object,
        default: () => ({
            has_router: false,
            has_plan: false,
            has_customer: false,
            has_voucher: false,
            has_settings: false,
            is_complete: false,
        }),
    },
    tenantName: {
        type: String,
        default: '',
    },
    onboardingStatus: {
        type: Object,
        default: null,
    },
});

const page = usePage();
const flash = computed(() => page.props.flash || {});
const wasNavigationBlocked = computed(() => !!flash.value.license_blocked || !!flash.value.error);

const showExpiredPaymentDrawer = ref(false);
const expiredPaymentMethod = ref('mpesa');
const expiredPhoneNumber = ref('');
const paymentState = ref('idle'); // 'idle' | 'pending_stk' | 'polling' | 'completed' | 'failed' | 'cancelled'
const paymentError = ref('');
const stkMessage = ref('');
const completedReceipt = ref('');
const isSubmitting = ref(false);
let pollingInterval = null;
const autoReloadTimer = ref(null);
const autoReloadSeconds = ref(3);

const triggerAutoReload = () => {
    if (autoReloadTimer.value) clearInterval(autoReloadTimer.value);
    autoReloadSeconds.value = 3;
    autoReloadTimer.value = setInterval(() => {
        if (autoReloadSeconds.value > 1) {
            autoReloadSeconds.value--;
        } else {
            clearInterval(autoReloadTimer.value);
            autoReloadTimer.value = null;
            window.location.reload();
        }
    }, 1000);
};

const {
    invoice: expiredInvoice,
    quoteLoading,
    quoteError,
    quoteData,
    amountChangedNotice,
    fetchQuote,
    startQuotePolling,
    stopQuotePolling,
    applyAmountChangedQuote,
} = usePlatformInvoiceQuote(() => props.pendingPlatformInvoice);

const openExpiredPayment = async () => {
    if (!expiredInvoice.value) return;
    expiredPaymentMethod.value = 'mpesa';
    expiredPhoneNumber.value = '';
    paymentState.value = 'idle';
    paymentError.value = '';
    stkMessage.value = '';
    completedReceipt.value = '';
    if (autoReloadTimer.value) {
        clearInterval(autoReloadTimer.value);
        autoReloadTimer.value = null;
    }
    showExpiredPaymentDrawer.value = true;
    await fetchQuote();
    startQuotePolling(() => showExpiredPaymentDrawer.value && paymentState.value === 'idle' && !isSubmitting.value);
};

const closeDrawer = () => {
    if (autoReloadTimer.value) {
        clearInterval(autoReloadTimer.value);
        autoReloadTimer.value = null;
    }
    stopQuotePolling();
    stopPolling();
    showExpiredPaymentDrawer.value = false;
    if (paymentState.value === 'completed') {
        window.location.reload();
    }
};

const submitExpiredPayment = async () => {
    if (!expiredInvoice.value || isSubmitting.value || quoteLoading.value) return;

    paymentError.value = '';
    amountChangedNotice.value = '';
    isSubmitting.value = true;

    const payload = {
        payment_method: expiredPaymentMethod.value,
        phone_number: expiredPhoneNumber.value,
        quoted_total_kes: quoteData.value?.quoted_total_kes ?? expiredInvoice.value.total_amount_kes,
        _token: document.querySelector('meta[name="csrf-token"]')?.content,
    };

    try {
        const response = await fetch(route('platform.invoices.pay', expiredInvoice.value.id), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
            },
            body: JSON.stringify(payload),
        });

        const data = await response.json();

        if (response.status === 409 && data.code === 'amount_changed') {
            applyAmountChangedQuote(data.quote, data.message);
            paymentState.value = 'idle';
            return;
        }

        if (!response.ok || !data.success) {
            paymentError.value = data.message || 'Payment initiation failed. Please try again.';
            paymentState.value = 'failed';
            return;
        }

        // Demo or instant completed payment
        if (expiredPaymentMethod.value === 'demo' || data.status === 'completed') {
            paymentState.value = 'completed';
            completedReceipt.value = data.transaction_ref || '';
            stkMessage.value = data.message || 'License renewed successfully!';
            triggerAutoReload();
            return;
        }

        // STK push initiated — start polling
        if (data.checkout_request_id) {
            paymentState.value = 'pending_stk';
            stkMessage.value = data.message || 'Please enter your M-Pesa PIN on your phone.';
            startPolling();
        } else {
            paymentState.value = 'failed';
            paymentError.value = data.message || 'Unexpected response from payment provider.';
        }

    } catch (err) {
        paymentError.value = 'Network error. Please check your connection and try again.';
        paymentState.value = 'failed';
    } finally {
        isSubmitting.value = false;
    }
};

const startPolling = () => {
    paymentState.value = 'polling';
    let attempts = 0;
    const maxAttempts = 24; // 2 minutes at 5s intervals

    pollingInterval = setInterval(async () => {
        attempts++;

        try {
            const response = await fetch(route('platform.invoices.payment_status', expiredInvoice.value.id), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await response.json();

            if (data.status === 'completed' || data.invoice_status === 'complete') {
                stopPolling();
                paymentState.value = 'completed';
                completedReceipt.value = data.mpesa_receipt_number || '';
                stkMessage.value = 'License renewed successfully via M-Pesa!';
                triggerAutoReload();
            } else if (data.status === 'failed') {
                stopPolling();
                paymentState.value = 'failed';
                paymentError.value = data.provider_result_desc || 'Payment was not successful. Please try again.';
            } else if (data.status === 'cancelled') {
                stopPolling();
                paymentState.value = 'cancelled';
                paymentError.value = 'Payment was cancelled. Please try again.';
            }
        } catch (err) {
            // Silently continue polling on transient network hitch
        }

        if (attempts >= maxAttempts) {
            stopPolling();
            if (!['completed', 'failed', 'cancelled'].includes(paymentState.value)) {
                paymentState.value = 'failed';
                paymentError.value = 'Payment confirmation timed out. If you entered your M-Pesa PIN, please reload the page.';
            }
        }
    }, 5000);
};

const stopPolling = () => {
    if (pollingInterval) {
        clearInterval(pollingInterval);
        pollingInterval = null;
    }
};

const drawerTitle = computed(() => {
    if (paymentState.value === 'completed') return 'Plan renewed';
    if (paymentState.value === 'pending_stk' || paymentState.value === 'polling') return 'Approve the M-Pesa payment';
    if (paymentState.value === 'failed') return 'Payment Failed';
    if (paymentState.value === 'cancelled') return 'Payment Cancelled';
    return 'Pay to restore access';
});

const formatCurrency = (amount) => {
    return 'KES ' + Number(amount || 0).toLocaleString('en-KE', { minimumFractionDigits: 2 });
};

// Period filter tab state
const selectedPeriod = ref('month');

const filterPeriods = [
    { id: 'today', label: 'Today' },
    { id: 'week', label: 'Week' },
    { id: 'month', label: 'Month' },
    { id: 'year', label: 'Year' },
];

const statsSafe = computed(() => props.stats || {});
const activeCustomers = computed(() => statsSafe.value.active_customers ?? 0);
const totalCustomers = computed(() => statsSafe.value.total_customers ?? ((activeCustomers.value + (statsSafe.value.suspended_customers ?? 0) + (statsSafe.value.pending_customers ?? 0)) || 1));
const suspendedCustomers = computed(() => statsSafe.value.suspended_customers ?? 0);
const pendingCustomers = computed(() => statsSafe.value.pending_customers ?? 0);
const monthlyRevenue = computed(() => statsSafe.value.monthly_revenue ?? 150);
const todayRevenue = computed(() => statsSafe.value.today_revenue ?? 10);
const weekRevenue = computed(() => statsSafe.value.week_revenue ?? 35);
const yearRevenue = computed(() => statsSafe.value.year_revenue ?? 1600);
const yesterdayRevenue = computed(() => statsSafe.value.yesterday_revenue ?? 8);
const arpu = computed(() => statsSafe.value.arpu ?? 0);

const totalStatusCount = computed(() => {
    return (activeCustomers.value + suspendedCustomers.value + pendingCustomers.value) || 1;
});

const activePercent = computed(() => Math.round((activeCustomers.value / totalStatusCount.value) * 100));
const suspendedPercent = computed(() => Math.round((suspendedCustomers.value / totalStatusCount.value) * 100));
const pendingPercent = computed(() => Math.round((pendingCustomers.value / totalStatusCount.value) * 100));

// Active selected period data
const activePeriodRevenue = computed(() => {
    switch (selectedPeriod.value) {
        case 'today':
            return todayRevenue.value;
        case 'week':
            return weekRevenue.value;
        case 'year':
            return yearRevenue.value;
        case 'month':
        default:
            return monthlyRevenue.value;
    }
});

const activePeriodLabel = computed(() => {
    switch (selectedPeriod.value) {
        case 'today':
            return 'TODAY';
        case 'week':
            return 'THIS WEEK';
        case 'year':
            return 'THIS YEAR';
        case 'month':
        default:
            return 'THIS MONTH';
    }
});

const activePeriodSubtitle = computed(() => {
    switch (selectedPeriod.value) {
        case 'today':
            return `Compared with yesterday: KES ${Number(yesterdayRevenue.value || 3400).toLocaleString()}`;
        case 'week':
            return 'Total for the past 7 days';
        case 'year':
            return 'Total for this year';
        case 'month':
        default:
            return `${activeCustomers.value} active customers · Average KES ${Number(arpu.value).toLocaleString()} per customer`;
    }
});

const activeChartData = computed(() => {
    if (props.revenueCharts && props.revenueCharts[selectedPeriod.value]) {
        return props.revenueCharts[selectedPeriod.value];
    }
    return (props.revenueChart || []).map(item => ({
        label: item.month || item.label,
        revenue: item.revenue,
        target: item.target || 200,
    }));
});

// Theme Variable extraction helper for Apache ECharts
const getThemeColor = (varName, fallback) => {
    if (typeof window === 'undefined') return fallback;
    const val = getComputedStyle(document.documentElement).getPropertyValue(varName).trim();
    return val || fallback;
};

// 1. Monthly Revenue Performance ECharts Options
const revenueChartOptions = computed(() => {
    const brand = getThemeColor('--brand', '#f59e0b');
    const textMain = getThemeColor('--text-main', '#f8fafc');
    const textMuted = getThemeColor('--text-muted', '#94a3b8');
    const surfaceHover = getThemeColor('--surface-hover', 'rgba(148, 163, 184, 0.1)');
    const borderCard = getThemeColor('--border-card', 'rgba(148, 163, 184, 0.15)');

    const chartList = activeChartData.value;
    const labels = chartList.map(item => item.label || item.month);
    const revenues = chartList.map(item => item.revenue);
    const targets = chartList.map(item => item.target || 45000);

    return {
        backgroundColor: 'transparent',
        tooltip: {
            trigger: 'axis',
            axisPointer: {
                type: 'shadow',
                shadowStyle: {
                    color: surfaceHover,
                }
            },
            backgroundColor: 'rgba(3, 7, 18, 0.92)',
            borderColor: borderCard,
            textStyle: {
                color: textMain,
                fontSize: 12,
                fontFamily: 'JetBrains Mono',
            },
            formatter: (params) => {
                let res = `<div style="font-weight:bold;margin-bottom:4px;">${params[0].name} (${activePeriodLabel.value})</div>`;
                params.forEach(item => {
                    const color = item.color;
                    const val = 'KES ' + Number(item.value).toLocaleString('en-KE');
                    res += `<div style="display:flex;justify-content:space-between;gap:12px;font-size:11px;">
                        <span><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${color};margin-right:6px;"></span>${item.seriesName}:</span>
                        <strong style="color:#fff;">${val}</strong>
                    </div>`;
                });
                return res;
            }
        },
        grid: {
            left: '3%',
            right: '4%',
            bottom: '3%',
            top: '12%',
            containLabel: true,
        },
        xAxis: {
            type: 'category',
            data: labels.length ? labels : ['May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct'],
            axisLine: { lineStyle: { color: borderCard } },
            axisTick: { show: false },
            axisLabel: {
                color: textMuted,
                fontSize: 11,
                fontFamily: 'JetBrains Mono',
            },
        },
        yAxis: {
            type: 'value',
            splitLine: {
                lineStyle: {
                    color: borderCard,
                    type: 'dashed',
                }
            },
            axisLabel: {
                color: textMuted,
                fontSize: 10,
                fontFamily: 'JetBrains Mono',
                formatter: (val) => (val >= 1000 ? `${(val / 1000).toFixed(0)}k` : val),
            },
        },
        series: [
            {
                name: 'Actual Revenue',
                type: 'bar',
                barWidth: '38%',
                itemStyle: {
                    borderRadius: [6, 6, 0, 0],
                    color: brand,
                },
                data: revenues,
            },
            {
                name: 'Target Volume',
                type: 'line',
                smooth: true,
                showSymbol: false,
                lineStyle: {
                    color: '#10b981',
                    width: 2,
                    type: 'dashed',
                },
                data: targets,
            }
        ]
    };
});

// 2. Subscriber Status Donut ECharts Options
const subscriberDonutOptions = computed(() => {
    const brand = getThemeColor('--brand', '#f59e0b');
    const textMain = getThemeColor('--text-main', '#f8fafc');
    const textMuted = getThemeColor('--text-muted', '#94a3b8');
    const borderCard = getThemeColor('--border-card', 'rgba(148, 163, 184, 0.15)');

    return {
        backgroundColor: 'transparent',
        tooltip: {
            trigger: 'item',
            backgroundColor: 'rgba(3, 7, 18, 0.92)',
            borderColor: borderCard,
            textStyle: {
                color: textMain,
                fontSize: 12,
                fontFamily: 'JetBrains Mono',
            },
            formatter: '{b}: <b>{c}</b> ({d}%)'
        },
        legend: {
            show: false,
        },
        series: [
            {
                name: 'Subscribers',
                type: 'pie',
                radius: ['60%', '82%'],
                center: ['50%', '50%'],
                avoidLabelOverlap: false,
                itemStyle: {
                    borderRadius: 6,
                    borderColor: 'rgba(3, 7, 18, 0.8)',
                    borderWidth: 2,
                },
                label: {
                    show: false,
                },
                emphasis: {
                    scale: true,
                    scaleSize: 6,
                    label: {
                        show: false,
                    }
                },
                data: [
                    { value: activeCustomers.value || 1, name: 'Active Subscribers', itemStyle: { color: brand } },
                    { value: suspendedCustomers.value || 0, name: 'Suspended Accounts', itemStyle: { color: '#ef4444' } },
                    { value: pendingCustomers.value || 0, name: 'Pending Onboarding', itemStyle: { color: '#64748b' } },
                ]
            }
        ]
    };
});

// Defer heavy secondary charts off critical render frame so LCP (hero heading) paints immediately
const showDashboardCharts = ref(false);
const isTrialPillDismissed = ref(false);

const dismissTrialPill = () => {
    isTrialPillDismissed.value = true;
    if (typeof window !== 'undefined') {
        localStorage.setItem('alpha_trial_pill_dismissed', 'true');
    }
};

onMounted(() => {
    if (typeof window !== 'undefined') {
        if (localStorage.getItem('alpha_trial_pill_dismissed') === 'true') {
            isTrialPillDismissed.value = true;
        } else {
            // Auto-dismiss the evaluation trial banner after 8 seconds so it does not permanently clutter the top
            setTimeout(() => {
                isTrialPillDismissed.value = true;
                localStorage.setItem('alpha_trial_pill_dismissed', 'true');
            }, 8000);
        }

        if ('requestIdleCallback' in window) {
            window.requestIdleCallback(() => {
                showDashboardCharts.value = true;
            }, { timeout: 350 });
        } else {
            setTimeout(() => {
                showDashboardCharts.value = true;
            }, 80);
        }
    } else {
        showDashboardCharts.value = true;
    }
});
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Dashboard" />
        <TenantProvisioningStatus :status="onboardingStatus" />

        <!-- ─── EXPIRED LICENSE BLOCKING CARD GATE ────────────────────── -->
        <div v-if="licenseState?.is_expired" class="min-h-[75vh] flex items-center justify-center py-10 px-4">
            <div class="max-w-xl w-full">
                <!-- Gentle Floating Signal Pill (appears gracefully if user tries to navigate elsewhere) -->
                <div 
                    v-if="wasNavigationBlocked" 
                    class="mb-4 flex items-center justify-center animate-fade-in"
                >
                    <div class="px-4 py-2 rounded-full bg-gradient-to-r from-amber-500/20 via-indigo-500/25 to-cyan-500/20 border border-amber-400/40 text-amber-100 text-xs shadow-xl shadow-amber-500/10 backdrop-blur-xl flex items-center gap-2.5">
                        <Sparkles class="w-4 h-4 text-amber-300 animate-spin-slow shrink-0" />
                        <span><strong>Your platform licence has expired.</strong> Renew it below to restore access to subscriber, router, and billing tools.</span>
                    </div>
                </div>

                <!-- Aurora Fluid Glassmorphism Card with Dynamic Splash Signal -->
                <div 
                    :class="[
                        'aurora-fluid-card rounded-3xl p-8 sm:p-9 border border-white/10 shadow-2xl relative overflow-hidden backdrop-blur-2xl transition-all duration-700',
                        { 'card-splash-signal': wasNavigationBlocked }
                    ]"
                >
                    <!-- Aurora Fluid Lighting Orbs -->
                    <div class="aurora-orb aurora-orb-1"></div>
                    <div class="aurora-orb aurora-orb-2"></div>
                    <div class="aurora-orb aurora-orb-3"></div>

                    <!-- Header with Icon and Ambient Status Badge -->
                    <div class="flex items-center gap-4 mb-6 relative z-10">
                        <div class="p-3.5 rounded-2xl bg-gradient-to-br from-amber-500/25 via-indigo-500/20 to-cyan-500/20 text-amber-300 border border-amber-400/30 shadow-lg shadow-amber-500/10">
                            <ShieldCheck class="w-8 h-8 text-[var(--brand)]" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="relative flex h-2 w-2">
                                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                                    <span class="relative inline-flex rounded-full h-2 w-2 bg-amber-500"></span>
                                </span>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-500/15 text-amber-300 border border-amber-500/30">
                                    {{ licenseState?.status === 'trial' ? 'Trial ended' : 'Plan renewal' }}
                                </span>
                                <span class="text-xs text-slate-400 font-mono-code">Plan and billing</span>
                            </div>
                            <h2 class="text-xl sm:text-2xl font-black text-white mt-1.5 tracking-tight">
                                {{ licenseState?.status === 'trial' ? 'Choose an AlphaConnect plan' : 'Renew your AlphaConnect platform licence' }}
                            </h2>
                        </div>
                    </div>

                    <p class="text-xs text-slate-300 mb-6 leading-relaxed relative z-10">
                        {{ licenseState?.status === 'trial' 
                            ? 'Your 14-day free trial has ended. Choose an AlphaConnect platform licence below to continue using subscriber, router, and billing tools.'
                            : 'Your 30-day platform licence needs renewal. Pay the invoice below to continue using AlphaConnect.' 
                        }}
                    </p>

                    <!-- Uninterrupted Services Badge Guarantee -->
                    <div class="p-3.5 rounded-2xl bg-emerald-500/10 border border-emerald-500/30 flex items-center gap-3 mb-6 relative z-10 shadow-inner">
                        <div class="p-1.5 rounded-xl bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 shrink-0">
                            <CheckCircle2 class="w-4 h-4" />
                        </div>
                        <div class="text-[11px] text-emerald-700 dark:text-emerald-300 leading-tight">
                            Your hotspot portals, voucher logins, and active PPPoE connections continue running while you renew.
                        </div>
                    </div>

                    <!-- Invoice Details Box with Glassmorphic Inset -->
                    <div v-if="expiredInvoice" class="invoice-summary-box p-4 rounded-2xl mb-6 space-y-2.5 relative z-10 shadow-lg">
                        <div class="flex justify-between items-center text-xs">
                            <span class="text-[var(--text-muted)]">Renewal Invoice:</span>
                            <span class="font-mono-code font-bold text-[var(--text-main)]">#{{ expiredInvoice.invoice_number }}</span>
                        </div>
                        <div class="flex justify-between items-center text-xs">
                            <span class="text-[var(--text-muted)]">Billing Cycle:</span>
                            <span class="font-mono-code text-[var(--text-main)]">{{ expiredInvoice.billing_cycle_start }} &rarr; {{ expiredInvoice.billing_cycle_end }}</span>
                        </div>
                        <div class="flex justify-between items-center text-xs">
                            <span class="text-[var(--text-muted)]">Exchange rate:</span>
                            <span class="font-mono-code text-[var(--text-muted)]">1 USD = KES {{ Number(expiredInvoice.exchange_rate).toFixed(2) }}</span>
                        </div>
                        <div class="flex justify-between items-center border-t border-[var(--border-card)] pt-2.5 mt-2.5">
                            <span class="text-xs font-semibold text-[var(--text-main)]">Total Renewal Due:</span>
                            <span class="text-2xl font-black font-mono-code text-[var(--brand)]">
                                {{ formatCurrency(expiredInvoice.total_amount_kes) }}
                            </span>
                        </div>
                    </div>

                    <!-- Action CTAs with Glowing Shimmer Button -->
                    <div class="flex flex-col sm:flex-row items-center gap-3 relative z-10">
                        <button 
                            @click="openExpiredPayment"
                            class="oled-btn-primary w-full py-3.5 text-xs flex items-center justify-center gap-2.5 font-black shadow-xl shadow-[var(--brand)]/25 relative overflow-hidden group hover:scale-[1.01] transition-all"
                        >
                            <CreditCard class="w-4 h-4" />
                            <span>Pay now and restore access</span>
                            <span class="relative flex h-2 w-2 ml-1">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-white opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2 w-2 bg-white"></span>
                            </span>
                        </button>

                        <a 
                            :href="route('billing.index')" 
                            class="oled-btn-secondary w-full sm:w-auto px-5 py-3.5 text-xs flex items-center justify-center gap-2 text-[var(--text-muted)] hover:text-[var(--text-main)]"
                        >
                            <Calendar class="w-4 h-4 text-[var(--brand)]" />
                            <span>View billing details</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- ─── ACTIVE DASHBOARD (UNLOCKED) ────────────────────────── -->
        <div v-else>
            <!-- Free Trial Info Pill if Trial is Active -->
            <div 
                v-if="licenseState?.is_trial_active && !isTrialPillDismissed" 
                class="mb-6 p-3.5 rounded-xl bg-[var(--surface-card)] border border-amber-500/30 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-md relative group transition-all duration-300"
            >
                <div class="flex items-center gap-3 pr-8 sm:pr-0">
                    <div class="p-2 rounded-lg bg-amber-500/20 text-amber-500">
                        <Sparkles class="w-4 h-4" />
                    </div>
                    <div>
                        <div class="text-xs font-bold text-[var(--text-main)] flex items-center gap-2">
                            <span>Free Evaluation Trial Active</span>
                            <span class="text-amber-500 font-mono-code font-bold">({{ licenseState.days_remaining_trial }} days left)</span>
                        </div>
                        <div class="text-[11px] text-[var(--text-muted)] mt-0.5">
                            Your first monthly payment is due on {{ licenseState.expiry_date }}.
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <a 
                        :href="route('billing.index')" 
                        class="oled-btn-secondary px-3.5 py-1.5 text-xs flex items-center gap-1.5 font-semibold"
                    >
                        <span>View plan and payment dates</span>
                        <ChevronRight class="w-3.5 h-3.5" />
                    </a>

                    <button
                        type="button"
                        @click="dismissTrialPill"
                        class="p-1.5 rounded-lg text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)] focus:outline-none transition-colors"
                        title="Dismiss notification"
                        aria-label="Dismiss notification"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>
            </div>

            <!-- 1. Top Hero Command Center Card -->
            <DashboardHeroCard 
                :stats="statsSafe"
                :activeCustomers="activeCustomers"
                :totalCustomers="totalCustomers"
                :userName="$page.props.auth?.user?.name || 'Operator'"
                :tenantName="tenantName || $page.props.auth?.tenant?.name || ''"
            />

        <!-- Filter Tab Toolbar Right Below Hero Card 1 -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
            <div class="flex items-center gap-2">
                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                <span class="text-xs font-extrabold uppercase tracking-wider text-[var(--text-main)] font-mono-code">
                    Revenue and network activity ({{ activePeriodLabel }})
                </span>
            </div>

            <!-- Top-Right Period Filter Tabs with Microinteractions -->
            <div class="flex items-center p-1 rounded-xl bg-[var(--surface-hover)] border border-[var(--border-card)] shadow-inner self-start sm:self-auto">
                <button
                    v-for="p in filterPeriods"
                    :key="p.id"
                    @click="selectedPeriod = p.id"
                    :class="[
                        'px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all duration-200 cursor-pointer flex items-center gap-1.5',
                        selectedPeriod === p.id
                            ? 'bg-[var(--brand)] text-slate-950 shadow-md shadow-[var(--brand)]/20 font-extrabold scale-[1.02]'
                            : 'text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-card)]'
                    ]"
                >
                    <span>{{ p.label }}</span>
                </button>
            </div>
        </div>

        <!-- 2. Deduplicated 6 High-Impact Telecom KPI Insight Tiles -->
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 mb-6">
            <!-- Metric 1: Revenue Today -->
            <StatCard
                title="REVENUE TODAY"
                :value="formatCurrency(todayRevenue)"
                subtitle="payments received"
                iconName="DollarSign"
                trend="+14.2%"
                trendType="up"
            />

            <!-- Metric 2: Revenue This Month (Replaces ACTIVE SUBSCRIBERS) -->
            <StatCard
                :title="`REVENUE ${activePeriodLabel}`"
                :value="formatCurrency(activePeriodRevenue)"
                :subtitle="activePeriodSubtitle"
                iconName="CreditCard"
                trend="+18.4%"
                trendType="up"
            />

            <!-- Metric 3: ARPU (Average Revenue Per User) -->
            <StatCard
                title="AVERAGE CUSTOMER REVENUE"
                :value="formatCurrency(arpu || (monthlyRevenue / (activeCustomers || 1)))"
                subtitle="per customer, per month"
                iconName="TrendingUp"
                trend="+8.5%"
                trendType="up"
            />

            <!-- Metric 4: Unpaid & Overdue Invoices -->
            <StatCard
                title="UNPAID INVOICES"
                :value="formatCurrency(statsSafe.unpaid_amount)"
                :subtitle="`${statsSafe.unpaid_count || 0} invoices need payment`"
                iconName="FileText"
                :trend="statsSafe.unpaid_count > 0 ? 'Pending' : 'Cleared'"
                :trendType="statsSafe.unpaid_count > 0 ? 'down' : 'up'"
            />

            <!-- Metric 5: Operational Routers / NAS -->
            <StatCard
                title="ROUTERS"
                :value="`${statsSafe.routers_count || 1} routers`"
                subtitle="registered network devices"
                iconName="Server"
                trend="Online"
                trendType="up"
            />

            <!-- Metric 6: Available Hotspot Vouchers -->
            <StatCard
                title="HOTSPOT VOUCHERS"
                :value="`${statsSafe.available_vouchers || 0} Stock`"
                subtitle="available for distribution"
                iconName="Wifi"
                trend="Ready"
                trendType="neutral"
            />
        </div>

        <!-- Network and customer activity -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
            
            <!-- Column 1: Monthly Revenue Performance (Apache ECharts) -->
            <div class="oled-card p-6 flex flex-col justify-between border border-[var(--border-card)] bg-[var(--surface-card)]">
                <div>
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-sm font-bold text-[var(--text-main)] flex items-center gap-2">
                            <BarChart3 class="w-4 h-4 text-[var(--brand)]" />
                            <span>{{ activePeriodLabel === 'TODAY' ? 'Hourly' : activePeriodLabel === 'THIS WEEK' ? 'Daily' : activePeriodLabel === 'THIS YEAR' ? 'Quarterly' : 'Monthly' }} Revenue Performance</span>
                        </h2>
                        <span class="px-2 py-0.5 rounded bg-[var(--brand)]/10 text-[10px] font-mono-code text-[var(--brand)] border border-[var(--brand)]/30 font-bold">
                            {{ activePeriodLabel }}
                        </span>
                    </div>

                    <!-- ECharts Container -->
                    <div class="h-48 w-full my-2 flex items-center justify-center">
                        <EChart v-if="showDashboardCharts" :options="revenueChartOptions" height="100%" width="100%" />
                        <div v-else class="h-full w-full bg-[var(--surface-hover)]/30 rounded-xl animate-pulse"></div>
                    </div>
                </div>

                <div class="pt-4 mt-4 border-t border-[var(--border-card)] flex items-center justify-between text-xs text-[var(--text-muted)]">
                    <span>Target: <strong class="text-[var(--text-main)] font-mono-code">KES 200.00</strong></span>
                    <span class="text-emerald-400 font-semibold font-mono-code flex items-center gap-1">
                        <CheckCircle2 class="w-3.5 h-3.5" /> +18% Target Achieved
                    </span>
                </div>
            </div>

            <!-- Column 2: Subscriber Status Breakdown (Apache ECharts Donut) -->
            <div class="oled-card p-6 flex flex-col justify-between border border-[var(--border-card)] bg-[var(--surface-card)]">
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <h2 class="text-sm font-bold text-[var(--text-main)] flex items-center gap-2">
                            <PieChart class="w-4 h-4 text-[var(--brand)]" />
                            Subscriber Status Distribution
                        </h2>
                        <span class="text-xs text-[var(--text-muted)] font-mono-code">{{ totalStatusCount }} total</span>
                    </div>

                    <!-- ECharts Donut Chart with Center Percentage -->
                    <div class="relative h-44 w-full flex items-center justify-center my-2">
                        <EChart v-if="showDashboardCharts" :options="subscriberDonutOptions" height="100%" width="100%" />
                        <div v-else class="h-32 w-32 rounded-full border-2 border-dashed border-[var(--border-card)] animate-spin-slow opacity-25"></div>
                        <div class="absolute inset-0 flex flex-col items-center justify-center text-center pointer-events-none">
                            <span class="text-2xl font-extrabold font-mono-code text-[var(--text-main)]">{{ activePercent }}%</span>
                            <span class="text-[10px] text-[var(--brand)] font-bold uppercase tracking-wider">Active</span>
                        </div>
                    </div>

                    <!-- Status Legend -->
                    <div class="space-y-2 mt-2">
                        <div class="flex justify-between items-center text-xs p-2 rounded-lg bg-[var(--surface-hover)] border border-[var(--border-card)]">
                            <div class="flex items-center gap-2">
                                <span class="w-2.5 h-2.5 rounded-full bg-[var(--brand)]"></span>
                                <span class="text-[var(--text-main)] font-medium">Active Subscribers</span>
                            </div>
                            <span class="font-bold font-mono-code text-[var(--brand)]">{{ activeCustomers }} ({{ activePercent }}%)</span>
                        </div>

                        <div class="flex justify-between items-center text-xs p-2 rounded-lg bg-[var(--surface-hover)] border border-[var(--border-card)]">
                            <div class="flex items-center gap-2">
                                <span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span>
                                <span class="text-[var(--text-main)] font-medium">Suspended Accounts</span>
                            </div>
                            <span class="font-bold font-mono-code text-rose-400">{{ suspendedCustomers }} ({{ suspendedPercent }}%)</span>
                        </div>

                        <div class="flex justify-between items-center text-xs p-2 rounded-lg bg-[var(--surface-hover)] border border-[var(--border-card)]">
                            <div class="flex items-center gap-2">
                                <span class="w-2.5 h-2.5 rounded-full bg-slate-500"></span>
                                <span class="text-[var(--text-main)] font-medium">Pending Onboarding</span>
                            </div>
                            <span class="font-bold font-mono-code text-[var(--text-muted)]">{{ pendingCustomers }} ({{ pendingPercent }}%)</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Column 3: Chronological Activity Feed (Replaces 24h Bandwidth) -->
            <div class="h-full">
                <ActivityFeedCard :activities="activityFeed" />
            </div>
        </div>

        <!-- Recent invoices and payments -->
        <div class="oled-card p-6 border border-[var(--border-card)] bg-[var(--surface-card)]">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="text-sm font-bold text-[var(--text-main)] flex items-center gap-2">
                        <FileText class="w-4 h-4 text-[var(--brand)]" />
                        Recent invoices and payments
                    </h2>
                    <p class="text-xs text-[var(--text-muted)] mt-0.5">
                        Recent charges for broadband and hotspot customers.
                    </p>
                </div>
                <Link 
                    :href="route('payments.index')" 
                    class="flex items-center gap-1 text-xs font-mono-code text-[var(--brand)] hover:underline font-bold"
                >
                    <span>View all payments</span>
                    <ChevronRight class="w-3.5 h-3.5" />
                </Link>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-[var(--border-card)] text-[var(--text-muted)] uppercase tracking-wider font-mono-code text-[11px]">
                            <th class="py-3 px-3">Invoice #</th>
                            <th class="py-3 px-3">Subscriber</th>
                            <th class="py-3 px-3">Plan / Package</th>
                            <th class="py-3 px-3">Amount</th>
                            <th class="py-3 px-3">Due Date</th>
                            <th class="py-3 px-3">Payment method</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--border-card)] font-mono-code">
                        <tr 
                            v-for="inv in recentInvoices" 
                            :key="inv.id" 
                            class="hover:bg-[var(--surface-hover)] transition-colors group"
                        >
                            <td class="py-3 px-3 font-bold text-[var(--text-main)]">
                                {{ inv.invoice_number }}
                            </td>
                            <td class="py-3 px-3 text-[var(--text-main)] font-ui font-medium">
                                {{ inv.customer?.name || 'Direct Subscriber' }}
                            </td>
                            <td class="py-3 px-3 text-[var(--text-muted)] font-ui">
                                {{ inv.plan_name || 'Broadband Plan' }}
                            </td>
                            <td class="py-3 px-3 font-bold text-[var(--brand)]">
                                {{ formatCurrency(inv.total_amount || inv.amount) }}
                            </td>
                            <td class="py-3 px-3 text-[var(--text-muted)]">
                                {{ inv.due_date || '—' }}
                            </td>
                            <td class="py-3 px-3">
                                <div v-if="inv.payment_method" class="flex flex-col gap-0.5">
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 w-fit">
                                        {{ inv.payment_method }}
                                    </span>
                                    <span v-if="inv.receipt_number" class="text-[10px] text-[var(--text-muted)] font-mono-code truncate max-w-[90px]" :title="inv.receipt_number">
                                        {{ inv.receipt_number }}
                                    </span>
                                </div>
                                <span v-else class="text-[var(--text-muted)]">—</span>
                            </td>
                            <td class="py-3 px-3">
                                <StatusBadge :status="inv.status" />
                            </td>
                            <td class="py-3 px-3 text-right">
                                <Link 
                                    :href="inv.customer_id ? route('customers.show', inv.customer_id) : route('payments.index')" 
                                    class="inline-flex items-center gap-1 text-[11px] text-[var(--text-muted)] group-hover:text-[var(--brand)] transition-colors"
                                >
                                    <span>Details</span>
                                    <ArrowUpRight class="w-3 h-3" />
                                </Link>
                            </td>
                        </tr>

                        <tr v-if="!recentInvoices || recentInvoices.length === 0">
                            <td colspan="8" class="py-10 text-center">
                                <div class="flex flex-col items-center gap-3">
                                    <FileText class="w-8 h-8 text-[var(--text-muted)] opacity-40" />
                                    <p class="text-xs text-[var(--text-muted)]">No invoices have been generated yet for this billing cycle.</p>
                                    <Link :href="route('payments.index')" class="text-[11px] font-bold text-[var(--brand)] hover:underline">
                                        View Payments &rarr;
                                    </Link>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        </div>

        <!-- Plan renewal payment -->
        <Sidepanel 
            :show="showExpiredPaymentDrawer && !!expiredInvoice" 
            :title="drawerTitle"
            :subtitle="expiredInvoice ? `Pay invoice #${expiredInvoice.invoice_number} to restore access` : ''"
            width="max-w-md"
            position="center"
            @close="closeDrawer"
        >
            <template #icon>
                <div class="p-2.5 rounded-xl bg-[var(--brand)]/20 text-[var(--brand)] border border-[var(--brand)]/30">
                    <CreditCard class="w-5 h-5" />
                </div>
            </template>

            <div v-if="expiredInvoice" class="space-y-5">
                <!-- Renewal Invoice Summary Card -->
                <div class="invoice-summary-box p-4 rounded-xl">
                    <div class="flex justify-between items-center text-xs mb-2">
                        <span class="text-[var(--text-muted)]">Invoice:</span>
                        <span class="font-mono-code text-[var(--text-main)] font-semibold">#{{ expiredInvoice.invoice_number }}</span>
                    </div>
                    <div class="flex justify-between items-center text-xs mb-2">
                        <span class="text-[var(--text-muted)]">Billing Cycle:</span>
                        <span class="text-[var(--text-main)] font-mono-code">{{ expiredInvoice.billing_cycle_start }} &rarr; {{ expiredInvoice.billing_cycle_end }}</span>
                    </div>
                    <div v-if="quoteLoading" class="flex items-center gap-2 text-xs text-amber-500 py-2 border-t border-[var(--border-card)] mt-2">
                        <Loader2 class="w-3.5 h-3.5 animate-spin" />
                        <span>Checking latest AI usage...</span>
                    </div>
                    <template v-else-if="quoteData">
                        <div class="flex justify-between items-center text-xs pt-2 mt-2 border-t border-[var(--border-card)]">
                            <span class="text-[var(--text-muted)]">Base license:</span>
                            <span class="font-mono-code text-[var(--text-main)]">{{ formatCurrency(quoteData.base_license_kes) }}</span>
                        </div>
                        <div class="flex justify-between items-center text-xs mt-1">
                            <span class="text-[var(--text-muted)]">ELARA AI usage (to cutoff):</span>
                            <span class="font-mono-code text-[var(--text-main)]">{{ formatCurrency(quoteData.total_ai_kes) }}</span>
                        </div>
                    </template>
                    <div class="flex justify-between items-center border-t border-[var(--border-card)] pt-2 mt-2">
                        <span class="text-xs text-[var(--text-muted)]">Total Renewal Due:</span>
                        <span class="text-lg font-bold font-mono-code text-[var(--brand)]">
                            {{ formatCurrency(expiredInvoice.total_amount_kes) }}
                        </span>
                    </div>
                </div>

                <div v-if="amountChangedNotice" class="p-3 rounded-lg bg-amber-500/10 border border-amber-500/30 text-xs text-amber-500">
                    {{ amountChangedNotice }}
                </div>
                <div v-if="quoteError" class="p-3 rounded-lg bg-rose-500/10 border border-rose-500/30 text-xs text-rose-500">
                    {{ quoteError }}
                </div>

                <!-- STATE 1: IDLE / METHOD SELECTION -->
                <div v-if="paymentState === 'idle'" class="space-y-4">
                    <label class="block text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
                        Select Payment Method
                    </label>

                    <div class="space-y-3">
                        <div 
                            @click="expiredPaymentMethod = 'mpesa'" 
                            :class="[
                                'payment-option p-3.5 rounded-xl border flex items-center justify-between cursor-pointer transition-all',
                                expiredPaymentMethod === 'mpesa' 
                                    ? 'selected' 
                                    : ''
                            ]"
                        >
                            <div class="flex items-center gap-3">
                                <div class="p-2 rounded-lg bg-emerald-500/10 text-emerald-500">
                                    <Smartphone class="w-5 h-5" />
                                </div>
                                <div>
                                    <div class="text-sm font-bold text-[var(--text-main)]">M-Pesa phone prompt</div>
                                    <div class="text-[11px] text-[var(--text-muted)]">Prompt sent directly to your phone</div>
                                </div>
                            </div>
                            <div v-if="expiredPaymentMethod === 'mpesa'" class="w-4 h-4 rounded-full bg-emerald-500 flex items-center justify-center text-black">
                                <ShieldCheck class="w-3 h-3 stroke-[3]" />
                            </div>
                        </div>

                        <div 
                            @click="expiredPaymentMethod = 'demo'" 
                            :class="[
                                'payment-option p-3.5 rounded-xl border flex items-center justify-between cursor-pointer transition-all',
                                expiredPaymentMethod === 'demo' 
                                    ? 'selected' 
                                    : ''
                            ]"
                        >
                            <div class="flex items-center gap-3">
                                <div class="p-2 rounded-lg bg-cyan-500/10 text-cyan-500">
                                    <CreditCard class="w-5 h-5" />
                                </div>
                                <div>
                                    <div class="text-sm font-bold text-[var(--text-main)]">Test payment</div>
                                    <div class="text-[11px] text-[var(--text-muted)]">No money will be charged</div>
                                </div>
                            </div>
                            <div v-if="expiredPaymentMethod === 'demo'" class="w-4 h-4 rounded-full bg-[var(--brand)] flex items-center justify-center text-black">
                                <ShieldCheck class="w-3 h-3 stroke-[3]" />
                            </div>
                        </div>
                    </div>

                    <div v-if="expiredPaymentMethod === 'mpesa'">
                        <label class="block text-xs font-semibold text-[var(--text-main)] mb-1">
                            M-Pesa Phone Number <span class="text-rose-400">*</span>
                        </label>
                        <input 
                            v-model="expiredPhoneNumber" 
                            type="text" 
                            placeholder="e.g. 0712345678 or 254712345678" 
                            class="oled-input w-full px-3 py-2 text-xs font-mono-code"
                        />
                        <p class="text-[10px] text-[var(--text-muted)] mt-1">A prompt will pop up on this phone asking for your M-Pesa PIN.</p>
                    </div>

                    <div v-else class="p-3 rounded-xl bg-cyan-950/20 border border-cyan-500/20 text-xs text-cyan-600 dark:text-cyan-300">
                        A test payment renews the plan without charging you.
                    </div>
                </div>

                <!-- STATE 2: PENDING STK / POLLING -->
                <div v-else-if="paymentState === 'pending_stk' || paymentState === 'polling'" class="py-6 text-center space-y-4">
                    <div class="relative w-16 h-16 mx-auto flex items-center justify-center">
                        <div class="absolute inset-0 rounded-full bg-emerald-500/20 animate-ping"></div>
                        <div class="w-14 h-14 rounded-full bg-emerald-500/20 border border-emerald-500 flex items-center justify-center text-emerald-500">
                            <Smartphone class="w-7 h-7 animate-bounce" />
                        </div>
                    </div>

                    <div>
                        <h3 class="text-base font-bold text-[var(--text-main)]">M-Pesa Prompt Sent!</h3>
                        <p class="text-xs text-[var(--text-muted)] mt-1 max-w-xs mx-auto">
                            {{ stkMessage || 'Check your phone and enter your M-Pesa PIN to complete payment.' }}
                        </p>
                    </div>

                    <div class="p-3 rounded-xl bg-[var(--surface-hover)] border border-[var(--border-card)] flex items-center justify-center gap-2 text-xs text-[var(--text-muted)]">
                        <Loader2 class="w-4 h-4 animate-spin text-[var(--brand)]" />
                        <span>Awaiting payment confirmation...</span>
                    </div>
                </div>

                <!-- STATE 3: PAYMENT COMPLETED -->
                <div v-else-if="paymentState === 'completed'" class="py-6 text-center space-y-4">
                    <div class="w-16 h-16 mx-auto rounded-full bg-emerald-500/20 border border-emerald-500 flex items-center justify-center text-emerald-500">
                        <CheckCircle2 class="w-8 h-8" />
                    </div>

                    <div>
                        <h3 class="text-base font-bold text-emerald-600 dark:text-emerald-400">Plan renewed</h3>
                        <p class="text-xs text-[var(--text-muted)] mt-1 max-w-xs mx-auto">
                            {{ stkMessage || 'Your plan is active again. Access has been restored.' }}
                        </p>
                    </div>

                    <div v-if="completedReceipt" class="p-3 rounded-xl bg-emerald-950/20 border border-emerald-500/30 text-xs">
                        <span class="text-[var(--text-muted)]">Receipt / Ref: </span>
                        <strong class="text-emerald-600 dark:text-emerald-400 font-mono-code">{{ completedReceipt }}</strong>
                    </div>
                </div>

                <!-- STATE 4: FAILED OR CANCELLED -->
                <div v-else-if="paymentState === 'failed' || paymentState === 'cancelled'" class="py-4 space-y-4">
                    <div class="p-4 rounded-xl bg-rose-950/20 border border-rose-500/30 text-center space-y-2">
                        <div class="w-10 h-10 mx-auto rounded-full bg-rose-500/20 flex items-center justify-center text-rose-500">
                            <AlertTriangle class="w-5 h-5" />
                        </div>
                        <h3 class="text-sm font-bold text-rose-600 dark:text-rose-400">
                            {{ paymentState === 'cancelled' ? 'Payment Cancelled' : 'Payment Failed' }}
                        </h3>
                        <p class="text-xs text-rose-600/80 dark:text-rose-200">
                            {{ paymentError || 'We could not complete your transaction. Please try again.' }}
                        </p>
                    </div>
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-3">
                    <button 
                        v-if="paymentState !== 'completed'"
                        type="button" 
                        @click="closeDrawer" 
                        class="px-4 py-2 text-xs font-semibold text-[var(--text-muted)] hover:text-[var(--text-main)] rounded-lg"
                    >
                        {{ paymentState === 'pending_stk' || paymentState === 'polling' ? 'Dismiss' : 'Cancel' }}
                    </button>

                    <!-- Button in IDLE state -->
                    <button 
                        v-if="paymentState === 'idle'"
                        type="button" 
                        @click="submitExpiredPayment" 
                        :disabled="isSubmitting || quoteLoading"
                        class="oled-btn-primary px-5 py-2.5 text-xs flex items-center gap-2 font-bold disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <Loader2 v-if="isSubmitting" class="w-3.5 h-3.5 animate-spin" />
                        <span>{{ expiredPaymentMethod === 'demo' ? 'Confirm test payment' : 'Send M-Pesa prompt' }}</span>
                    </button>

                    <!-- Button in FAILED or CANCELLED state -->
                    <button 
                        v-else-if="paymentState === 'failed' || paymentState === 'cancelled'"
                        type="button" 
                        @click="paymentState = 'idle'" 
                        class="oled-btn-primary px-5 py-2.5 text-xs flex items-center gap-2 font-bold"
                    >
                        <span>Try Again</span>
                    </button>

                    <!-- Button in COMPLETED state -->
                    <button 
                        v-else-if="paymentState === 'completed'"
                        type="button" 
                        @click="closeDrawer" 
                        class="oled-btn-primary px-5 py-2.5 text-xs flex items-center gap-2 font-bold bg-emerald-600 hover:bg-emerald-500 shadow-lg shadow-emerald-500/25"
                    >
                        <CheckCircle2 class="w-4 h-4" />
                        <span>Unlock & Enter Dashboard ({{ autoReloadSeconds }}s)</span>
                    </button>
                </div>
            </template>
        </Sidepanel>

        <ElaraChatWidget />
    </AuthenticatedLayout>
</template>

<style scoped>
/* ─── Aurora Fluid Glassmorphism Card ────────────────────────────── */
.aurora-fluid-card {
    background: linear-gradient(135deg, rgba(15, 23, 42, 0.92) 0%, rgba(30, 27, 75, 0.85) 50%, rgba(2, 6, 23, 0.95) 100%);
    box-shadow: 
        0 25px 50px -12px rgba(0, 0, 0, 0.7),
        0 0 45px -10px rgba(244, 63, 94, 0.25),
        0 0 35px -10px rgba(99, 102, 241, 0.25),
        inset 0 1px 1px 0 rgba(255, 255, 255, 0.15);
}

/* ─── Aurora Floating Ambient Light Orbs ─────────────────────────── */
.aurora-orb {
    position: absolute;
    border-radius: 9999px;
    pointer-events: none;
    mix-blend-mode: screen;
}

.aurora-orb-1 {
    top: -30%;
    left: -20%;
    width: 320px;
    height: 320px;
    background: radial-gradient(circle, rgba(244, 63, 94, 0.22) 0%, rgba(168, 85, 247, 0.12) 60%, transparent 80%);
    filter: blur(55px);
    animation: aurora-drift-1 14s infinite alternate ease-in-out;
}

.aurora-orb-2 {
    bottom: -35%;
    right: -25%;
    width: 360px;
    height: 360px;
    background: radial-gradient(circle, rgba(16, 185, 129, 0.20) 0%, rgba(59, 130, 246, 0.15) 50%, transparent 80%);
    filter: blur(65px);
    animation: aurora-drift-2 18s infinite alternate-reverse ease-in-out;
}

.aurora-orb-3 {
    top: 40%;
    right: 15%;
    width: 220px;
    height: 220px;
    background: radial-gradient(circle, rgba(245, 158, 11, 0.15) 0%, transparent 70%);
    filter: blur(45px);
    animation: aurora-pulse 6s infinite ease-in-out;
}

@keyframes aurora-drift-1 {
    0% {
        transform: translate(0, 0) scale(1);
    }
    50% {
        transform: translate(40px, 30px) scale(1.15);
    }
    100% {
        transform: translate(-30px, 50px) scale(0.9);
    }
}

@keyframes aurora-drift-2 {
    0% {
        transform: translate(0, 0) scale(1);
    }
    50% {
        transform: translate(-50px, -30px) scale(1.1);
    }
    100% {
        transform: translate(30px, -40px) scale(0.95);
    }
}

/* ─── Card Splash Signal on Unauthorized Navigation Attempt ───────── */
.card-splash-signal {
    animation: splash-glow-wave 2.4s ease-out;
    border-color: rgba(245, 158, 11, 0.4) !important;
}

@keyframes splash-glow-wave {
    0% {
        box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.7), 0 0 50px 10px rgba(99, 102, 241, 0.5);
        transform: scale(0.99);
    }
    40% {
        box-shadow: 0 0 60px 15px rgba(245, 158, 11, 0.4), 0 0 90px 25px rgba(99, 102, 241, 0.35);
        transform: scale(1.01);
    }
    100% {
        box-shadow: 
            0 25px 50px -12px rgba(0, 0, 0, 0.7),
            0 0 45px -10px rgba(244, 63, 94, 0.25),
            0 0 35px -10px rgba(99, 102, 241, 0.25),
            inset 0 1px 1px 0 rgba(255, 255, 255, 0.15);
        transform: scale(1);
    }
}

.animate-spin-slow {
    animation: spin 8s linear infinite;
}

@keyframes spin {
    from {
        transform: rotate(0deg);
    }
    to {
        transform: rotate(360deg);
    }
}
</style>
