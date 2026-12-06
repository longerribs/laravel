<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Sidepanel from '@/Components/Sidepanel.vue';
import ReceiptPrinterModal from '@/Components/Billing/ReceiptPrinterModal.vue';
import { usePlatformInvoiceQuote } from '@/composables/usePlatformInvoiceQuote';
import { 
    ShieldCheck, 
    Calendar, 
    Clock, 
    CreditCard, 
    Smartphone, 
    Receipt, 
    AlertCircle, 
    CheckCircle2, 
    ArrowRight, 
    Layers, 
    Sparkles,
    Loader2,
    Download,
    HelpCircle,
    RefreshCw,
    Wifi
} from 'lucide-vue-next';

const props = defineProps({
    license: Object,
    pendingInvoice: Object,
    recentInvoices: Array,
    timeline: Array,
    config: Object,
    usdToKesRate: Object,
    elaraAiLiveAmountKes: {
        type: Number,
        default: 0,
    },
});

// ─── Payment State Machine ─────────────────────────────────────────────────
const {
    invoice,
    quoteLoading,
    quoteError,
    quoteData,
    amountChangedNotice,
    fetchQuote,
    startQuotePolling,
    stopQuotePolling,
    applyAmountChangedQuote,
} = usePlatformInvoiceQuote(() => props.pendingInvoice);

const showPaymentDrawer  = ref(false);
const paymentMethod      = ref('mpesa');
const phoneNumber        = ref('');
const isSubmitting       = ref(false);
const paymentState       = ref('idle'); // idle | pending_stk | polling | completed | failed | cancelled
const stkMessage         = ref('');
const paymentError       = ref('');
const completedReceipt   = ref('');
let   pollingInterval    = null;

const formatCurrency = (amount) => {
    return 'KES ' + Number(amount || 0).toLocaleString('en-KE', { minimumFractionDigits: 2 });
};
const formatShillings = (amount) => {
    return 'KSh ' + Number(amount || 0).toLocaleString('en-KE', { minimumFractionDigits: 2 });
};

const subscriptionPriceUsd = computed(() => Number(invoice.value?.base_amount_usd ?? props.config.base_price_usd ?? 0));
const currentUsdToKesRate = computed(() => Number(props.usdToKesRate?.rate ?? invoice.value?.exchange_rate ?? 0));
const subscriptionPriceKes = computed(() => subscriptionPriceUsd.value * currentUsdToKesRate.value);
const elaraAiServiceAmountKes = computed(() => Number(quoteData.value?.total_ai_kes ?? invoice.value?.ai_metered_amount_kes ?? props.elaraAiLiveAmountKes ?? 0));

const openPaymentDrawer = async () => {
    if (!invoice.value) return;
    paymentMethod.value  = 'mpesa';
    phoneNumber.value    = '';
    paymentState.value   = 'idle';
    paymentError.value   = '';
    stkMessage.value     = '';
    completedReceipt.value = '';
    showPaymentDrawer.value = true;
    await fetchQuote();
    startQuotePolling(() => showPaymentDrawer.value && paymentState.value === 'idle' && !isSubmitting.value);
};

const closeDrawer = () => {
    stopQuotePolling();
    stopPolling();
    showPaymentDrawer.value = false;
    // If payment was completed, reload the page to reflect new license state
    if (paymentState.value === 'completed') {
        router.reload({ only: ['license', 'pendingInvoice', 'recentInvoices', 'timeline'] });
    }
};

// ─── STK Push Initiation ──────────────────────────────────────────────────
const submitPayment = async () => {
    if (!invoice.value || isSubmitting.value || quoteLoading.value) return;

    paymentError.value = '';
    amountChangedNotice.value = '';
    isSubmitting.value = true;

    const payload = {
        payment_method: paymentMethod.value,
        phone_number: phoneNumber.value,
        quoted_total_kes: quoteData.value?.quoted_total_kes ?? invoice.value.total_amount_kes,
        _token: document.querySelector('meta[name="csrf-token"]')?.content,
    };

    try {
        const response = await fetch(route('platform.invoices.pay', invoice.value.id), {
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
            paymentError.value = data.message || 'We couldn’t start the payment. Please try again.';
            paymentState.value = 'failed';
            return;
        }

        // Demo / direct payment resolved immediately
        if (paymentMethod.value === 'demo' || data.status === 'completed') {
            paymentState.value = 'completed';
            completedReceipt.value = data.transaction_ref || '';
            stkMessage.value = data.message || 'License renewed successfully!';
            return;
        }

        // STK push initiated — start polling
        if (data.checkout_request_id) {
            paymentState.value = 'pending_stk';
            stkMessage.value   = data.message || 'Please enter your M-Pesa PIN on your phone.';
            startPolling();
        } else {
            paymentState.value = 'failed';
            paymentError.value = data.message || 'We couldn’t start the payment. Please try again or choose another method.';
        }

    } catch (err) {
        paymentError.value = 'Couldn’t reach the payment service. Check your connection and try again.';
        paymentState.value = 'failed';
    } finally {
        isSubmitting.value = false;
    }
};

// ─── STK Push Polling ─────────────────────────────────────────────────────
const startPolling = () => {
    paymentState.value = 'polling';
    let attempts = 0;
    const maxAttempts = 24; // 2 minutes at 5s intervals

    pollingInterval = setInterval(async () => {
        attempts++;

        try {
            const response = await fetch(route('platform.invoices.payment_status', invoice.value.id), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await response.json();

            if (data.status === 'completed' || data.invoice_status === 'complete') {
                stopPolling();
                paymentState.value   = 'completed';
                completedReceipt.value = data.mpesa_receipt_number || '';
                stkMessage.value     = 'License renewed successfully via M-Pesa!';
            } else if (data.status === 'failed') {
                stopPolling();
                paymentState.value = 'failed';
                paymentError.value = data.provider_result_desc || 'Payment didn’t go through. Please try again.';
            } else if (data.status === 'cancelled') {
                stopPolling();
                paymentState.value = 'cancelled';
                paymentError.value = 'Payment was cancelled. Please try again.';
            }
        } catch (err) {
            // Network error during polling — continue polling
        }

        if (attempts >= maxAttempts) {
            stopPolling();
            if (!['completed', 'failed', 'cancelled'].includes(paymentState.value)) {
                paymentState.value = 'failed';
                paymentError.value = 'Payment confirmation timed out. If you completed the M-Pesa prompt, please wait a few minutes and refresh the page.';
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

const showReceiptModal = ref(false);
const selectedInvoiceForReceipt = ref(null);

const openReceiptPrinter = (invoice) => {
    selectedInvoiceForReceipt.value = invoice;
    showReceiptModal.value = true;
};

const closeReceiptPrinter = () => {
    showReceiptModal.value = false;
    selectedInvoiceForReceipt.value = null;
};

const handlePayFromReceipt = () => {
    closeReceiptPrinter();
    openPaymentDrawer();
};

const downloadPdf = (invoiceId) => {
    window.open(route('platform.invoices.pdf', invoiceId), '_blank');
};

// State UI helpers
const drawerTitle = computed(() => {
    if (paymentState.value === 'completed') return 'Payment confirmed';
    if (paymentState.value === 'pending_stk' || paymentState.value === 'polling') return 'Waiting for M-Pesa PIN';
    if (paymentState.value === 'failed') return 'Payment Failed';
    if (paymentState.value === 'cancelled') return 'Payment Cancelled';
    return 'Pay for your platform licence';
});
</script>

<template>
            <Head title="Platform Billing" />

    <AuthenticatedLayout>
        <!-- Header -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
            <div>
                <div class="flex items-center gap-3">
                    <h1 class="text-2xl font-extrabold tracking-tight text-[var(--text-main)] flex items-center gap-2">
                        <ShieldCheck class="w-6 h-6 text-[var(--brand)]" />
                        AlphaConnect Platform Billing
                    </h1>
                    <span 
                        v-if="license.is_trial_active" 
                        class="px-2.5 py-1 rounded-full text-xs font-bold bg-amber-500/10 text-amber-400 border border-amber-500/30 flex items-center gap-1.5"
                    >
                        <Sparkles class="w-3.5 h-3.5" />
                        Trial ends in {{ license.days_remaining_trial }} days
                    </span>
                    <span 
                        v-else-if="license.status === 'active'" 
                        class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/30 flex items-center gap-1.5"
                    >
                        <CheckCircle2 class="w-3.5 h-3.5" />
                        Licence active
                    </span>
                    <span 
                        v-else-if="license.is_expired" 
                        class="px-2.5 py-1 rounded-full text-xs font-bold bg-rose-500/10 text-rose-400 border border-rose-500/30 flex items-center gap-1.5 animate-pulse"
                    >
                        <AlertCircle class="w-3.5 h-3.5" />
                        Licence expired
                    </span>
                </div>
                <p class="text-xs text-[var(--text-muted)] mt-1">
                    View your plan, upcoming payment, and invoices.
                </p>
            </div>

            <div class="flex items-center gap-3">
                <a 
                    :href="route('platform.invoices.index')" 
                    class="oled-btn-secondary px-4 py-2 text-xs flex items-center gap-2"
                >
                    <Receipt class="w-4 h-4 text-[var(--brand)]" />
                    <span>View All Invoices</span>
                </a>
            </div>
        </div>

        <!-- Top Overview Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
            <!-- License Plan Card -->
            <div class="oled-card p-6 border-l-4 border-l-[var(--brand)] flex flex-col justify-between">
                <div>
                    <div class="flex justify-between items-start">
                        <div>
                            <span class="text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)]">Your platform licence</span>
                            <h2 class="text-xl font-black text-[var(--text-main)] mt-1">Platform licence</h2>
                        </div>
                        <div class="p-2 rounded-xl bg-[var(--brand)]/10 text-[var(--brand)]">
                            <Layers class="w-5 h-5" />
                        </div>
                    </div>

                    <div class="mt-4 flex items-baseline gap-2">
                        <span class="text-3xl font-extrabold text-[var(--text-main)] font-mono-code">${{ subscriptionPriceUsd.toFixed(2) }}</span>
                        <span class="text-xs text-[var(--text-muted)]">/ 30 days</span>
                    </div>
                    <p class="text-xs text-[var(--text-muted)] mt-1">
                        {{ formatShillings(subscriptionPriceKes) }}
                        <span class="text-[11px]">
                            {{ usdToKesRate?.is_invoice_rate ? 'at the rate used on your invoice' : 'approximate at the current exchange rate' }}
                        </span>
                    </p>
                    <p v-if="currentUsdToKesRate > 0" class="text-[10px] text-[var(--text-muted)] mt-1">
                        1 USD = KES {{ currentUsdToKesRate.toFixed(2) }}
                        <span v-if="usdToKesRate?.is_fallback">(backup rate)</span>
                    </p>
                </div>

                <div class="mt-6 pt-4 border-t border-[var(--border-card)] flex justify-between items-center text-xs">
                    <span class="text-[var(--text-muted)]">Licence renews on:</span>
                    <span class="font-mono-code font-bold text-[var(--text-main)]">{{ license.formatted_expiry }}</span>
                </div>
            </div>

            <!-- Current Billing Status / Action Card -->
            <div class="oled-card p-6 lg:col-span-2 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-amber-500 flex items-center gap-1.5">
                            <Clock class="w-4 h-4" /> Upcoming payment
                        </span>
                        <div class="flex items-center gap-2">
                            <span v-if="invoice" class="text-xs font-mono-code text-[var(--brand)] font-semibold">
                                #{{ invoice.invoice_number }}
                            </span>
                            <span 
                                v-if="invoice"
                                :class="[
                                    'px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider',
                                    invoice.status === 'complete' || invoice.status === 'completed'
                                        ? 'bg-emerald-500/15 text-emerald-500 border border-emerald-500/30'
                                        : 'bg-amber-500/15 text-amber-500 border border-amber-500/30'
                                ]"
                            >
                                {{ invoice.status === 'complete' || invoice.status === 'completed' ? 'Completed' : 'Pending' }}
                            </span>
                        </div>
                    </div>

                    <div v-if="invoice" class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div class="invoice-summary-box">
                            <div class="text-[10px] uppercase text-[var(--text-muted)] font-semibold">Amount Due (KES)</div>
                            <div class="text-lg font-bold font-mono-code text-[var(--brand)] mt-0.5">
                                {{ formatCurrency(invoice.total_amount_kes) }}
                            </div>
                            <div class="text-[10px] text-[var(--text-muted)] font-mono-code mt-0.5">
                                ${{ Number(invoice.base_amount_usd).toFixed(2) }} @ {{ Number(invoice.exchange_rate).toFixed(2) }} KES
                            </div>
                        </div>

                        <div class="invoice-summary-box">
                            <div class="text-[10px] uppercase text-[var(--text-muted)] font-semibold">Due Date</div>
                            <div class="text-base font-bold font-mono-code text-[var(--text-main)] mt-0.5">{{ invoice.due_date }}</div>
                            <div class="text-[10px] text-[var(--text-muted)] mt-0.5">Generated 5 days in advance</div>
                        </div>

                        <div class="invoice-summary-box">
                            <div class="text-[10px] uppercase text-[var(--text-muted)] font-semibold">Service period</div>
                            <div class="text-xs font-bold font-mono-code text-[var(--text-main)] mt-1">
                                {{ invoice.billing_cycle_start }} &rarr; {{ invoice.billing_cycle_end }}
                            </div>
                        </div>
                    </div>

                    <div v-else class="mt-4 p-4 rounded-xl surface-raised border text-xs text-[var(--text-muted)]">
                        No payment is due now. We’ll send your next invoice by SMS 5 days before your plan renews.
                    </div>
                </div>

                <div class="mt-6 pt-4 border-t border-[var(--border-card)] flex flex-col sm:flex-row items-center justify-between gap-4">
                    <div class="text-xs text-[var(--text-muted)] flex items-center gap-2">
                        <HelpCircle class="w-4 h-4 text-[var(--text-muted)]" />
                        <span>Your next 30-day period starts when your current plan ends.</span>
                    </div>

                    <div class="flex items-center gap-3 w-full sm:w-auto">
                        <button 
                            v-if="invoice"
                            @click="openReceiptPrinter(invoice)"
                            class="oled-btn-secondary px-3.5 py-2 text-xs flex items-center gap-1.5 hover:border-[var(--brand)] transition-all group"
                        >
                            <Receipt class="w-3.5 h-3.5 text-[var(--brand)] group-hover:scale-110 transition-transform" />
                            <span>Receipt Invoice</span>
                        </button>

                        <button 
                            v-if="invoice && invoice.status === 'pending'"
                            @click="openPaymentDrawer"
                            class="oled-btn-primary px-5 py-2 text-xs flex items-center justify-center gap-2 w-full sm:w-auto"
                        >
                            <CreditCard class="w-4 h-4" />
                            <span>Pay and renew licence</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Interactive Billing Lifecycle Timeline -->
        <div class="oled-card p-6 mb-6">
            <h3 class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] mb-6 flex items-center gap-2">
                <Calendar class="w-4 h-4 text-[var(--brand)]" />
                Platform licence and payment dates
            </h3>

            <div class="relative">
                <!-- Timeline track line -->
                <div class="hidden md:block absolute top-1/2 left-4 right-4 h-0.5 timeline-track -translate-y-1/2 z-0"></div>

                <div class="grid grid-cols-1 md:grid-cols-5 gap-4 relative z-10">
                    <div 
                        v-for="(step, idx) in timeline" 
                        :key="idx"
                        :class="[
                            'p-4 rounded-xl flex flex-col justify-between transition-all',
                            step.status === 'completed' ? 'timeline-step-completed shadow-sm' 
                                : step.status === 'current' ? 'timeline-step-current shadow-lg' 
                                : step.status === 'failed' ? 'timeline-step-failed' 
                                : 'timeline-step-upcoming'
                        ]"
                    >
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-[var(--text-muted)]">Step {{ idx + 1 }}</span>
                            
                            <div v-if="step.status === 'completed'" class="w-5 h-5 rounded-full bg-emerald-500/20 text-emerald-500 flex items-center justify-center">
                                <CheckCircle2 class="w-3.5 h-3.5" />
                            </div>
                            <div v-else-if="step.status === 'current'" class="w-5 h-5 rounded-full bg-[var(--brand)]/20 text-[var(--brand)] flex items-center justify-center animate-pulse">
                                <Clock class="w-3.5 h-3.5" />
                            </div>
                            <div v-else-if="step.status === 'failed'" class="w-5 h-5 rounded-full bg-rose-500/20 text-rose-500 flex items-center justify-center">
                                <AlertCircle class="w-3.5 h-3.5" />
                            </div>
                            <div v-else class="w-5 h-5 rounded-full surface-raised border flex items-center justify-center text-[10px] font-mono-code text-[var(--text-muted)]">
                                {{ idx + 1 }}
                            </div>
                        </div>

                        <div>
                            <div class="text-sm font-bold text-[var(--text-main)]">{{ step.title }}</div>
                            <div class="text-xs font-mono-code text-[var(--brand)] font-semibold mt-0.5">{{ step.date }}</div>
                            <div class="text-[11px] text-[var(--text-muted)] mt-1.5">{{ step.description }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

            <!-- Plan services and prices -->
        <div class="oled-card p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] flex items-center gap-2">
                    <Layers class="w-4 h-4 text-emerald-500" />
                    Plan services and prices
                </h3>
                <span class="text-xs text-[var(--text-muted)]">Optional services are free unless a price is shown</span>
            </div>

            <div class="table-wrap">
                <table class="table-oled">
                    <thead>
                        <tr>
                            <th>Service Name</th>
                            <th>Category</th>
                            <th>When it’s charged</th>
                            <th class="text-right">Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="font-bold">AlphaConnect platform licence</td>
                            <td class="td-muted">Platform access</td>
                            <td class="td-muted">Every 30 days after your free trial</td>
                            <td class="td-brand text-right">${{ subscriptionPriceUsd.toFixed(2) }} / 30 days</td>
                        </tr>
                        <tr v-for="(srv, key) in config.services" :key="key">
                            <td class="font-medium">{{ srv.name }}</td>
                            <td class="td-muted capitalize">{{ key.replace('_', ' ') }}</td>
                            <td class="td-muted">
                                {{ key === 'elara_ai' && elaraAiServiceAmountKes > 0 ? 'Metered (live usage to cutoff)' : 'Included in your plan' }}
                            </td>
                            <td :class="['text-right font-mono-code', key === 'elara_ai' && elaraAiServiceAmountKes > 0 ? 'td-brand font-semibold' : 'td-muted']">
                                {{ key === 'elara_ai' ? formatCurrency(elaraAiServiceAmountKes) : 'KES ' + Number(srv.amount_kes).toFixed(2) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Payment drawer -->
        <Sidepanel 
            :show="showPaymentDrawer && !!invoice" 
            :title="drawerTitle"
            :subtitle="`Pay invoice ${invoice?.invoice_number} to keep AlphaConnect active`"
            width="max-w-md"
            position="center"
            @close="closeDrawer"
        >
            <template #icon>
                <div class="p-2.5 rounded-xl bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30">
                    <Receipt class="w-5 h-5" />
                </div>
            </template>

            <div v-if="invoice" class="space-y-5">

                <!-- ── SUCCESS STATE ───────────────────────────────────────── -->
                <div v-if="paymentState === 'completed'" class="flex flex-col items-center py-8 gap-4 text-center">
                    <div class="w-16 h-16 rounded-full bg-emerald-500/20 flex items-center justify-center animate-in zoom-in duration-500">
                        <CheckCircle2 class="w-8 h-8 text-emerald-500" />
                    </div>
                    <div>
                        <div class="text-lg font-extrabold text-[var(--text-main)]">Platform licence renewed</div>
                        <div class="text-xs text-emerald-500 mt-1">{{ stkMessage }}</div>
                        <div v-if="completedReceipt" class="mt-3 px-3 py-1.5 rounded-lg invoice-summary-box text-xs font-mono-code text-[var(--brand)]">
                            Receipt: {{ completedReceipt }}
                        </div>
                    </div>
                    <div class="flex items-center gap-2 mt-2">
                        <button 
                            @click="() => { closeDrawer(); if (invoice) openReceiptPrinter(invoice); }" 
                            class="oled-btn-primary px-4 py-2 text-xs flex items-center gap-1.5"
                        >
                            <Receipt class="w-3.5 h-3.5" />
                            <span>View Printed Receipt</span>
                        </button>
                        <button @click="closeDrawer" class="oled-btn-secondary px-4 py-2 text-xs">
                            Close and refresh
                        </button>
                    </div>
                </div>

                <!-- ── POLLING / WAITING FOR PIN STATE ───────────────────── -->
                <div v-else-if="paymentState === 'pending_stk' || paymentState === 'polling'" class="flex flex-col items-center py-8 gap-4 text-center">
                    <div class="w-16 h-16 rounded-full bg-emerald-500/10 flex items-center justify-center">
                        <Smartphone class="w-8 h-8 text-emerald-500 animate-bounce" />
                    </div>
                    <div>
                        <div class="text-base font-bold text-[var(--text-main)]">Check Your Phone</div>
                        <div class="text-xs text-[var(--text-muted)] mt-1 max-w-xs">{{ stkMessage }}</div>
                    </div>
                    <div class="flex items-center gap-2 text-xs text-amber-500">
                        <Loader2 class="w-4 h-4 animate-spin" />
                        <span>Waiting for M-Pesa confirmation...</span>
                    </div>
                    <div class="text-[10px] text-[var(--text-muted)]">This dialog will update automatically once payment is received.</div>
                </div>

                <!-- ── FAILED / CANCELLED STATE ───────────────────────────── -->
                <div v-else-if="paymentState === 'failed' || paymentState === 'cancelled'">
                    <div class="flex flex-col items-center py-4 gap-3 text-center">
                        <div class="w-12 h-12 rounded-full bg-rose-500/20 flex items-center justify-center">
                            <AlertCircle class="w-6 h-6 text-rose-500" />
                        </div>
                        <div>
                            <div class="text-sm font-bold text-[var(--text-main)]">{{ paymentState === 'cancelled' ? 'Payment Cancelled' : 'Payment Failed' }}</div>
                            <div class="text-xs text-rose-500 mt-1">{{ paymentError }}</div>
                        </div>
                    </div>
                    <!-- Show form again to retry -->
                    <div class="mt-4 space-y-4">
                        <div class="space-y-3">
                            <label class="block text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">Choose Payment Method</label>
                            <div 
                                @click="paymentMethod = 'mpesa'" 
                                :class="['payment-option p-3.5 flex items-center justify-between', paymentMethod === 'mpesa' ? 'selected-mpesa' : '']"
                            >
                                <div class="flex items-center gap-3">
                                    <div class="p-2 rounded-lg bg-emerald-500/10 text-emerald-500"><Smartphone class="w-5 h-5" /></div>
                                    <div>
                                        <div class="text-sm font-bold text-[var(--text-main)]">M-Pesa phone prompt</div>
                                        <div class="text-[11px] text-[var(--text-muted)]">Instant renewal via Safaricom</div>
                                    </div>
                                </div>
                            </div>
                            <div 
                                @click="paymentMethod = 'demo'" 
                                :class="['payment-option p-3.5 flex items-center justify-between', paymentMethod === 'demo' ? 'selected-demo' : '']"
                            >
                                <div class="flex items-center gap-3">
                                    <div class="p-2 rounded-lg bg-cyan-500/10 text-cyan-500"><CreditCard class="w-5 h-5" /></div>
                                    <div>
                                        <div class="text-sm font-bold text-[var(--text-main)]">Test payment</div>
                                        <div class="text-[11px] text-[var(--text-muted)]">No money will be charged</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div v-if="paymentMethod === 'mpesa'">
                            <label class="block text-xs text-[var(--text-muted)] mb-1">M-Pesa Phone Number</label>
                            <input v-model="phoneNumber" type="text" placeholder="e.g. 0712345678" class="oled-input w-full px-3 py-2 text-xs" />
                        </div>
                    </div>
                </div>

                <!-- ── IDLE / INPUT STATE ──────────────────────────────────── -->
                <template v-else>
                    <!-- Invoice Summary -->
                    <div class="invoice-summary-box">
                        <div class="flex justify-between items-center text-xs mb-2">
                            <span class="text-[var(--text-muted)]">Invoice Number:</span>
                            <span class="font-mono-code text-[var(--text-main)] font-semibold">{{ invoice.invoice_number }}</span>
                        </div>
                        <div class="flex justify-between items-center text-xs mb-2">
                            <span class="text-[var(--text-muted)]">Billing Cycle:</span>
                            <span class="text-[var(--text-main)] font-medium font-mono-code">{{ invoice.billing_cycle_start }} &rarr; {{ invoice.billing_cycle_end }}</span>
                        </div>
                        <div class="flex justify-between items-center text-xs mb-2">
                            <span class="text-[var(--text-muted)]">Exchange rate used:</span>
                            <span class="text-[var(--text-main)] font-medium font-mono-code">1 USD = KES {{ Number(invoice.exchange_rate).toFixed(2) }}</span>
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
                            <span class="text-xs text-[var(--text-muted)]">Total Amount Due:</span>
                            <span class="text-lg font-bold font-mono-code text-[var(--brand)]">
                                {{ formatCurrency(invoice.total_amount_kes) }}
                            </span>
                        </div>
                    </div>

                    <div v-if="amountChangedNotice" class="p-3 rounded-lg bg-amber-500/10 border border-amber-500/30 text-xs text-amber-500">
                        {{ amountChangedNotice }}
                    </div>
                    <div v-if="quoteError" class="p-3 rounded-lg bg-rose-500/10 border border-rose-500/30 text-xs text-rose-500">
                        {{ quoteError }}
                    </div>

                    <!-- Payment Method Selector -->
                    <div class="space-y-3">
                        <label class="block text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
                            Choose Payment Method
                        </label>

                        <div 
                            @click="paymentMethod = 'mpesa'" 
                            :class="['payment-option p-3.5 flex items-center justify-between', paymentMethod === 'mpesa' ? 'selected-mpesa' : '']"
                        >
                            <div class="flex items-center gap-3">
                                <div class="p-2 rounded-lg bg-emerald-500/10 text-emerald-500">
                                    <Smartphone class="w-5 h-5" />
                                </div>
                                <div>
                                    <div class="text-sm font-bold text-[var(--text-main)]">M-Pesa phone prompt</div>
                                    <div class="text-[11px] text-[var(--text-muted)]">Approve the payment on your phone</div>
                                </div>
                            </div>
                            <div v-if="paymentMethod === 'mpesa'" class="w-4 h-4 rounded-full bg-emerald-500 flex items-center justify-center text-white">
                                <ShieldCheck class="w-3 h-3 stroke-[3]" />
                            </div>
                        </div>

                        <div 
                            @click="paymentMethod = 'demo'" 
                            :class="['payment-option p-3.5 flex items-center justify-between', paymentMethod === 'demo' ? 'selected-demo' : '']"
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
                            <div v-if="paymentMethod === 'demo'" class="w-4 h-4 rounded-full bg-[var(--brand)] flex items-center justify-center text-white">
                                <ShieldCheck class="w-3 h-3 stroke-[3]" />
                            </div>
                        </div>
                    </div>

                    <!-- Phone input for M-Pesa -->
                    <div v-if="paymentMethod === 'mpesa'">
                        <label class="block text-xs text-[var(--text-muted)] mb-1">M-Pesa Phone Number <span class="text-rose-500">*</span></label>
                        <input 
                            v-model="phoneNumber" 
                            type="text" 
                            placeholder="e.g. 0712345678" 
                            class="oled-input w-full px-3 py-2 text-xs"
                        />
                        <p class="text-[10px] text-[var(--text-muted)] mt-1">We’ll send a payment prompt to this number.</p>
                    </div>

                    <!-- Error display -->
                    <div v-if="paymentError" class="p-3 rounded-lg bg-rose-500/10 border border-rose-500/30 text-xs text-rose-600">
                        {{ paymentError }}
                    </div>
                </template>
            </div>

            <template #footer>
                <div class="flex justify-end gap-3">
                    <button 
                        v-if="paymentState !== 'completed' && paymentState !== 'polling' && paymentState !== 'pending_stk'"
                        type="button" 
                        @click="closeDrawer" 
                        class="px-4 py-2 text-xs font-semibold text-[var(--text-muted)] hover:text-[var(--text-main)] rounded-lg"
                    >
                        Cancel
                    </button>
                    <button 
                        v-if="paymentState === 'idle' || paymentState === 'failed' || paymentState === 'cancelled'"
                        type="button" 
                        @click="() => { paymentState = 'idle'; paymentError = ''; submitPayment(); }"
                        :disabled="isSubmitting || quoteLoading || (paymentMethod === 'mpesa' && !phoneNumber)"
                        class="oled-btn-primary px-5 py-2.5 text-xs flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <Loader2 v-if="isSubmitting" class="w-3.5 h-3.5 animate-spin" />
                        <RefreshCw v-else-if="paymentState === 'failed' || paymentState === 'cancelled'" class="w-3.5 h-3.5" />
                        <CreditCard v-else class="w-3.5 h-3.5" />
                        <span>{{ paymentState === 'failed' || paymentState === 'cancelled' ? 'Try payment again' : 'Pay and renew licence' }}</span>
                    </button>
                </div>
            </template>
        </Sidepanel>

        <!-- Tactile Receipt Printer Modal -->
        <ReceiptPrinterModal
            :show="showReceiptModal"
            :invoice="selectedInvoiceForReceipt"
            :company="config?.company"
            @close="closeReceiptPrinter"
            @pay="handlePayFromReceipt"
        />
    </AuthenticatedLayout>
</template>
