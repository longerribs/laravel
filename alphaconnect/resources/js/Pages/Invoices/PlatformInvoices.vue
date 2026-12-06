<script setup>
import { ref, computed, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Sidepanel from '@/Components/Sidepanel.vue';
import ReceiptPrinterModal from '@/Components/Billing/ReceiptPrinterModal.vue';
import { usePlatformInvoiceQuote } from '@/composables/usePlatformInvoiceQuote';
import { 
    Receipt, 
    Search, 
    CreditCard, 
    Smartphone, 
    CheckCircle2, 
    Clock, 
    AlertCircle,
    Download,
    FileText,
    ShieldCheck,
    Loader2,
    Calendar,
    RefreshCw
} from 'lucide-vue-next';

const props = defineProps({
    invoices: Object,
    filters: Object,
    summary: Object,
    company: Object,
});

const searchQuery  = ref(props.filters?.search || '');
const selectedStatus = ref(props.filters?.status || '');
const selectedInvoiceForPayment = ref(null);
const {
    invoice: drawerInvoice,
    quoteLoading,
    quoteError,
    quoteData,
    amountChangedNotice,
    fetchQuote,
    startQuotePolling,
    stopQuotePolling,
    applyAmountChangedQuote,
} = usePlatformInvoiceQuote(() => selectedInvoiceForPayment.value);

const showPaymentDrawer = ref(false);
const paymentMethod    = ref('mpesa');
const phoneNumber      = ref('');
const isSubmitting     = ref(false);
const paymentState     = ref('idle'); // idle | pending_stk | polling | completed | failed | cancelled
const stkMessage       = ref('');
const paymentError     = ref('');
const completedReceipt = ref('');
let   pollingInterval  = null;

watch([searchQuery, selectedStatus], () => {
    router.get(
        route('platform.invoices.index'),
        { search: searchQuery.value, status: selectedStatus.value },
        { preserveState: true, replace: true }
    );
});

const openPaymentDrawer = async (invoice) => {
    selectedInvoiceForPayment.value = invoice;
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
    if (paymentState.value === 'completed') {
        router.reload({ only: ['invoices', 'summary'] });
    }
};

const submitPayment = async () => {
    if (!drawerInvoice.value || isSubmitting.value || quoteLoading.value) return;
    paymentError.value = '';
    amountChangedNotice.value = '';
    isSubmitting.value = true;

    const payload = {
        payment_method: paymentMethod.value,
        phone_number: phoneNumber.value,
        quoted_total_kes: quoteData.value?.quoted_total_kes ?? drawerInvoice.value.total_amount_kes,
    };

    try {
        const response = await fetch(route('platform.invoices.pay', drawerInvoice.value.id), {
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
            paymentError.value = data.message || 'Payment initiation failed.';
            paymentState.value = 'failed';
            return;
        }

        if (paymentMethod.value === 'demo' || data.status === 'completed') {
            paymentState.value = 'completed';
            completedReceipt.value = data.transaction_ref || '';
            stkMessage.value = data.message || 'License renewed successfully!';
            return;
        }

        if (data.checkout_request_id) {
            paymentState.value = 'pending_stk';
            stkMessage.value   = data.message || 'Please enter your M-Pesa PIN on your phone.';
            startPolling();
        } else {
            paymentState.value = 'failed';
            paymentError.value = data.message || 'Unexpected response.';
        }
    } catch (err) {
        paymentError.value = 'Network error. Please try again.';
        paymentState.value = 'failed';
    } finally {
        isSubmitting.value = false;
    }
};

const startPolling = () => {
    paymentState.value = 'polling';
    let attempts = 0;
    const maxAttempts = 24;

    pollingInterval = setInterval(async () => {
        attempts++;
        try {
            const response = await fetch(route('platform.invoices.payment_status', drawerInvoice.value.id), {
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
                paymentError.value = data.provider_result_desc || 'Payment failed.';
            } else if (data.status === 'cancelled') {
                stopPolling();
                paymentState.value = 'cancelled';
                paymentError.value = 'Payment was cancelled.';
            }
        } catch {}

        if (attempts >= maxAttempts) {
            stopPolling();
            if (!['completed','failed','cancelled'].includes(paymentState.value)) {
                paymentState.value = 'failed';
                paymentError.value = 'Timed out. If you completed the M-Pesa prompt, wait a moment and refresh.';
            }
        }
    }, 5000);
};

const stopPolling = () => {
    if (pollingInterval) { clearInterval(pollingInterval); pollingInterval = null; }
};

const formatCurrency = (amount) => {
    return 'KES ' + Number(amount || 0).toLocaleString('en-KE', { minimumFractionDigits: 2 });
};

const aiInvoiceItems = (invoice) => (invoice.items || []).filter((item) => item.service_type === 'elara_ai');

// ── Human-Readable Date Formatters ────────────────────────────
const parseDate = (val) => {
    if (!val) return null;
    const str = String(val).trim();
    const datePart = str.split('T')[0];
    const parts = datePart.split('-');
    if (parts.length === 3 && parts[0].length === 4) {
        return new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
    }
    const d = new Date(val);
    return isNaN(d.getTime()) ? null : d;
};

const formatDate = (val) => {
    const d = parseDate(val);
    if (!d) return '—';
    return d.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
};

const formatCycleRange = (start, end) => {
    const dStart = parseDate(start);
    const dEnd   = parseDate(end);
    if (!dStart && !dEnd) return '—';
    if (!dStart) return formatDate(end);
    if (!dEnd) return formatDate(start);

    const startStr = dStart.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: dStart.getFullYear() !== dEnd.getFullYear() ? 'numeric' : undefined,
    });
    const endStr = dEnd.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });

    return `${startStr} – ${endStr}`;
};

const getCycleDays = (start, end) => {
    const dStart = parseDate(start);
    const dEnd   = parseDate(end);
    if (!dStart || !dEnd) return '';
    const diffMs = Math.abs(dEnd.getTime() - dStart.getTime());
    const days   = Math.round(diffMs / (1000 * 60 * 60 * 24)) + 1;
    return `${days}-day cycle`;
};

const getRelativeDate = (val) => {
    const d = parseDate(val);
    if (!d) return '';
    const now   = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const target = new Date(d.getFullYear(), d.getMonth(), d.getDate());
    const diffDays = Math.round((today.getTime() - target.getTime()) / (1000 * 60 * 60 * 24));

    if (diffDays === 0) return 'Today';
    if (diffDays === 1) return 'Yesterday';
    if (diffDays > 1) return `${diffDays} days ago`;
    return `In ${Math.abs(diffDays)} days`;
};

const getDueStatus = (inv) => {
    if (inv.status === 'complete' || inv.status === 'completed') {
        return {
            label: 'Settled',
            cls: 'text-emerald-400 bg-emerald-500/10 border-emerald-500/20',
        };
    }
    const d = parseDate(inv.due_date);
    if (!d) return null;
    const now   = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const target = new Date(d.getFullYear(), d.getMonth(), d.getDate());
    const diffDays = Math.round((target.getTime() - today.getTime()) / (1000 * 60 * 60 * 24));

    if (diffDays < 0) {
        const overdueDays = Math.abs(diffDays);
        return {
            label: overdueDays === 1 ? 'Overdue 1 day' : `Overdue ${overdueDays} days`,
            cls: 'text-rose-400 bg-rose-500/10 border-rose-500/25 font-bold',
            isOverdue: true,
        };
    }
    if (diffDays === 0) {
        return {
            label: 'Due today',
            cls: 'text-amber-400 bg-amber-500/10 border-amber-500/25 font-bold',
            isDueToday: true,
        };
    }
    return {
        label: diffDays === 1 ? 'Due tomorrow' : `Due in ${diffDays} days`,
        cls: 'text-amber-400/90 bg-amber-500/10 border-amber-500/20',
        isUpcoming: true,
    };
};

const formatExactTime = (val) => {
    if (!val) return '';
    const d = new Date(val);
    if (isNaN(d.getTime())) return '';
    return d.toLocaleTimeString('en-US', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true,
    });
};

const getDueExactTime = (inv) => {
    if (!inv) return '';
    if ((inv.status === 'complete' || inv.status === 'completed') && inv.paid_at) {
        return `Paid at ${formatExactTime(inv.paid_at)}`;
    }
    const d = new Date(inv.due_date);
    if (!isNaN(d.getTime()) && (d.getUTCHours() !== 0 || d.getUTCMinutes() !== 0 || d.getUTCSeconds() !== 0)) {
        return formatExactTime(inv.due_date);
    }
    return '23:59:59 (EOD)';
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

const handlePayFromReceipt = (invoice) => {
    closeReceiptPrinter();
    openPaymentDrawer(invoice);
};

const downloadPdf = (invoiceId) => {
    window.open(route('platform.invoices.pdf', invoiceId), '_blank');
};

const drawerTitle = computed(() => {
    if (paymentState.value === 'completed') return 'Payment Confirmed';
    if (['pending_stk','polling'].includes(paymentState.value)) return 'Waiting for M-Pesa PIN';
    if (paymentState.value === 'failed') return 'Payment Failed';
    if (paymentState.value === 'cancelled') return 'Payment Cancelled';
    return 'Settle Platform License Invoice';
});
</script>

<template>
    <Head title="Platform Invoices & Billing" />

    <AuthenticatedLayout>
        <!-- Title Bar -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-[var(--text-main)] flex items-center gap-2">
                    <Receipt class="w-6 h-6 text-[var(--brand)]" />
                    SaaS Platform Invoices & Billing Records
                </h1>
                <p class="text-xs text-[var(--text-muted)] mt-1">
                    Official billing statements for AlphaConnect core platform licensing and infrastructure services.
                </p>
            </div>
            <div>
                <a 
                    :href="route('billing.index')" 
                    class="oled-btn-secondary px-4 py-2 text-xs flex items-center gap-2"
                >
                    <Calendar class="w-4 h-4 text-[var(--brand)]" />
                    <span>View License Timeline</span>
                </a>
            </div>
        </div>

        <!-- Billing Summary KPI Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
            <div class="oled-card p-4">
                <div class="text-[11px] font-semibold uppercase text-[var(--text-muted)]">Total Platform Billed</div>
                <div class="text-xl font-bold text-[var(--text-main)] font-mono-code mt-1">{{ formatCurrency(summary.total_billed) }}</div>
            </div>

            <div class="oled-card p-4">
                <div class="text-[11px] font-semibold uppercase text-emerald-400 flex items-center gap-1">
                    <CheckCircle2 class="w-3.5 h-3.5" /> Completed Payments
                </div>
                <div class="text-xl font-bold text-emerald-400 font-mono-code mt-1">{{ formatCurrency(summary.total_paid) }}</div>
            </div>

            <div class="oled-card p-4">
                <div class="text-[11px] font-semibold uppercase text-amber-400 flex items-center gap-1">
                    <Clock class="w-3.5 h-3.5" /> Pending Invoices (Due)
                </div>
                <div class="text-xl font-bold text-amber-400 font-mono-code mt-1">{{ formatCurrency(summary.total_pending) }}</div>
            </div>
        </div>

        <!-- Filters & Search -->
        <div class="oled-card p-4 mb-6 flex flex-col sm:flex-row items-center gap-3">
            <div class="relative flex-1 w-full">
                <Search class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-3" />
                <input 
                    v-model="searchQuery" 
                    type="text" 
                    placeholder="Search by invoice number (e.g. ALN-INV-...)" 
                    class="oled-input w-full pl-10 pr-4 py-2 text-xs"
                />
            </div>

            <select v-model="selectedStatus" class="oled-input px-3 py-2 text-xs w-full sm:w-48">
                <option value="">All Statuses</option>
                <option value="pending">Pending</option>
                <option value="complete">Completed</option>
            </select>
        </div>

        <!-- Invoices Data Table -->
        <div class="table-wrap mb-6">
            <table class="table-oled">
                <thead>
                    <tr>
                        <th>Invoice #</th>
                        <th>Billing Cycle</th>
                        <th>Invoice Date</th>
                        <th>Billing Expiry (Due)</th>
                        <th>USD / FX Rate</th>
                        <th>Amount (KES)</th>
                        <th>Status</th>
                        <th class="text-right">Receipt Invoice</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="inv in invoices.data" :key="inv.id">
                        <td class="font-mono-code font-bold">
                            <div class="flex items-center gap-2">
                                <FileText class="w-3.5 h-3.5 text-[var(--brand)]" />
                                <span>{{ inv.invoice_number }}</span>
                            </div>
                        </td>
                        <td class="text-xs">
                            <div class="font-medium text-[var(--text-main)]">
                                {{ formatCycleRange(inv.billing_cycle_start, inv.billing_cycle_end) }}
                            </div>
                            <div class="text-[11px] text-[var(--text-muted)] font-mono-code flex items-center gap-1 mt-0.5">
                                <Clock class="w-3 h-3 text-[var(--text-muted)]" />
                                <span>00:00:00 &rarr; 23:59:59</span>
                            </div>
                            <div v-if="getCycleDays(inv.billing_cycle_start, inv.billing_cycle_end)" class="text-[10px] text-[var(--text-muted)] mt-0.5">
                                {{ getCycleDays(inv.billing_cycle_start, inv.billing_cycle_end) }}
                            </div>
                        </td>
                        <td class="text-xs">
                            <div class="font-medium text-[var(--text-main)]">
                                {{ formatDate(inv.invoice_date) }}
                            </div>
                            <div v-if="formatExactTime(inv.created_at || inv.invoice_date)" class="text-[11px] font-mono-code text-[var(--brand)] flex items-center gap-1 mt-0.5">
                                <Clock class="w-3 h-3 text-[var(--brand)]" />
                                <span>{{ formatExactTime(inv.created_at || inv.invoice_date) }}</span>
                            </div>
                            <div v-if="getRelativeDate(inv.created_at || inv.invoice_date)" class="text-[10px] text-[var(--text-muted)] mt-0.5">
                                {{ getRelativeDate(inv.created_at || inv.invoice_date) }}
                            </div>
                        </td>
                        <td class="text-xs">
                            <div class="font-bold" :class="inv.status === 'pending' ? 'text-amber-400' : 'text-[var(--text-main)]'">
                                {{ formatDate(inv.due_date) }}
                            </div>
                            <div class="text-[11px] font-mono-code flex items-center gap-1 mt-0.5" :class="inv.status === 'pending' ? 'text-amber-400/90' : 'text-[var(--text-muted)]'">
                                <Clock class="w-3 h-3" />
                                <span>{{ getDueExactTime(inv) }}</span>
                            </div>
                            <div v-if="getDueStatus(inv)" class="mt-1">
                                <span :class="['inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold border', getDueStatus(inv).cls]">
                                    {{ getDueStatus(inv).label }}
                                </span>
                            </div>
                        </td>
                        <td class="td-muted font-mono-code text-[11px]">
                            ${{ Number(inv.base_amount_usd).toFixed(2) }} @ {{ Number(inv.exchange_rate).toFixed(2) }}
                        </td>
                        <td class="td-brand">
                            {{ formatCurrency(inv.total_amount_kes) }}
                            <div v-for="item in aiInvoiceItems(inv)" :key="item.id" class="mt-1 text-[10px] font-normal leading-snug text-[var(--text-muted)]">
                                ELARA AI {{ item.metadata?.month_key || '' }}
                                <template v-if="item.metadata?.allocated_total_tokens">
                                    · +{{ Number(item.metadata.allocated_total_tokens).toLocaleString() }} tokens
                                </template>
                                · {{ formatCurrency(item.amount_kes) }}
                            </div>
                        </td>
                        <td>
                            <span 
                                :class="[
                                    'px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider',
                                    inv.status === 'complete' || inv.status === 'completed' 
                                        ? 'bg-emerald-500/10 text-emerald-600 border border-emerald-500/25' 
                                        : 'bg-amber-500/10 text-amber-600 border border-amber-500/25'
                                ]"
                            >
                                {{ inv.status === 'complete' || inv.status === 'completed' ? 'Completed' : 'Pending' }}
                            </span>
                        </td>
                        <td class="text-right">
                            <div class="flex items-center justify-end gap-2">
                                <button 
                                    @click="openReceiptPrinter(inv)"
                                    title="View & Print Tactile Thermal Receipt"
                                    class="oled-btn-secondary px-3 py-1.5 text-xs inline-flex items-center gap-1.5 hover:border-[var(--brand)] transition-all group"
                                >
                                    <Receipt class="w-3.5 h-3.5 text-[var(--brand)] group-hover:scale-110 transition-transform" />
                                    <span class="font-medium text-[var(--text-main)]">Receipt Invoice</span>
                                </button>
                                
                                <button 
                                    v-if="inv.status === 'pending'"
                                    @click="openPaymentDrawer(inv)"
                                    class="oled-btn-primary px-3 py-1.5 text-xs inline-flex items-center gap-1.5"
                                >
                                    <CreditCard class="w-3.5 h-3.5" />
                                    <span>Pay</span>
                                </button>
                            </div>
                        </td>
                    </tr>

                    <tr v-if="!invoices.data || invoices.data.length === 0">
                        <td colspan="8" class="py-8 text-center empty-state-text text-xs">
                            No platform license invoices found.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Payment Drawer (STK Push Flow) -->
        <Sidepanel 
            :show="showPaymentDrawer && !!drawerInvoice" 
            :title="drawerTitle"
            :subtitle="`Settle invoice ${drawerInvoice?.invoice_number} to renew AlphaConnect platform license`"
            width="max-w-md"
            position="center"
            @close="closeDrawer"
        >
            <template #icon>
                <div class="p-2.5 rounded-xl bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30">
                    <Receipt class="w-5 h-5" />
                </div>
            </template>

            <div v-if="drawerInvoice" class="space-y-5">

                <!-- SUCCESS STATE -->
                <div v-if="paymentState === 'completed'" class="flex flex-col items-center py-8 gap-4 text-center">
                    <div class="w-16 h-16 rounded-full bg-emerald-500/20 flex items-center justify-center">
                        <CheckCircle2 class="w-8 h-8 text-emerald-500" />
                    </div>
                    <div>
                        <div class="text-lg font-extrabold text-[var(--text-main)]">License Renewed!</div>
                        <div class="text-xs text-emerald-500 mt-1">{{ stkMessage }}</div>
                        <div v-if="completedReceipt" class="mt-3 px-3 py-1.5 rounded-lg invoice-summary-box text-xs font-mono-code text-[var(--brand)]">
                            Receipt: {{ completedReceipt }}
                        </div>
                    </div>
                    <div class="flex items-center gap-2 mt-2">
                        <button 
                            @click="() => { const inv = selectedInvoiceForPayment; closeDrawer(); if (inv) openReceiptPrinter(inv); }" 
                            class="oled-btn-primary px-4 py-2 text-xs flex items-center gap-1.5"
                        >
                            <Receipt class="w-3.5 h-3.5" />
                            <span>View Printed Receipt</span>
                        </button>
                        <button @click="closeDrawer" class="oled-btn-secondary px-4 py-2 text-xs">Close &amp; Refresh</button>
                    </div>
                </div>

                <!-- POLLING STATE -->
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
                </div>

                <!-- FAILED / CANCELLED STATE -->
                <template v-else-if="paymentState === 'failed' || paymentState === 'cancelled'">
                    <div class="flex flex-col items-center py-4 gap-3 text-center">
                        <div class="w-12 h-12 rounded-full bg-rose-500/20 flex items-center justify-center">
                            <AlertCircle class="w-6 h-6 text-rose-500" />
                        </div>
                        <div>
                            <div class="text-sm font-bold text-[var(--text-main)]">{{ paymentState === 'cancelled' ? 'Cancelled' : 'Payment Failed' }}</div>
                            <div class="text-xs text-rose-500 mt-1">{{ paymentError }}</div>
                        </div>
                    </div>
                    <!-- Show method selector to retry -->
                    <div class="space-y-3">
                        <div @click="paymentMethod = 'mpesa'" :class="['payment-option p-3.5 flex items-center gap-3', paymentMethod === 'mpesa' ? 'selected-mpesa' : '']">
                            <div class="p-2 rounded-lg bg-emerald-500/10 text-emerald-500"><Smartphone class="w-5 h-5" /></div>
                            <div><div class="text-sm font-bold text-[var(--text-main)]">M-Pesa STK Push</div><div class="text-[11px] text-[var(--text-muted)]">Safaricom M-Pesa</div></div>
                        </div>
                        <div @click="paymentMethod = 'demo'" :class="['payment-option p-3.5 flex items-center gap-3', paymentMethod === 'demo' ? 'selected-demo' : '']">
                            <div class="p-2 rounded-lg bg-cyan-500/10 text-cyan-500"><CreditCard class="w-5 h-5" /></div>
                            <div><div class="text-sm font-bold text-[var(--text-main)]">Sandbox / Test</div><div class="text-[11px] text-[var(--text-muted)]">Instant confirmation</div></div>
                        </div>
                        <div v-if="paymentMethod === 'mpesa'">
                            <label class="block text-xs text-[var(--text-muted)] mb-1">M-Pesa Phone Number <span class="text-rose-500">*</span></label>
                            <input v-model="phoneNumber" type="text" placeholder="e.g. 0712345678" class="oled-input w-full px-3 py-2 text-xs" />
                        </div>
                    </div>
                </template>

                <!-- IDLE STATE -->
                <template v-else>
                    <!-- Summary -->
                    <div class="invoice-summary-box">
                        <div class="flex justify-between items-center text-xs mb-2">
                            <span class="text-[var(--text-muted)]">Invoice:</span>
                            <span class="font-mono-code font-semibold text-[var(--text-main)]">{{ drawerInvoice.invoice_number }}</span>
                        </div>
                        <div class="flex justify-between items-start text-xs mb-2">
                            <span class="text-[var(--text-muted)] pt-0.5">Billing Cycle:</span>
                            <div class="text-right">
                                <div class="font-medium text-[var(--text-main)]">{{ formatCycleRange(drawerInvoice.billing_cycle_start, drawerInvoice.billing_cycle_end) }}</div>
                                <div class="text-[10px] font-mono-code text-[var(--text-muted)]">00:00:00 &rarr; 23:59:59</div>
                            </div>
                        </div>
                        <div class="flex justify-between items-start text-xs mb-2">
                            <span class="text-[var(--text-muted)] pt-0.5">Invoice Date:</span>
                            <div class="text-right">
                                <div class="font-medium text-[var(--text-main)]">{{ formatDate(drawerInvoice.invoice_date) }}</div>
                                <div v-if="formatExactTime(drawerInvoice.created_at || drawerInvoice.invoice_date)" class="text-[10px] font-mono-code text-[var(--brand)]">
                                    {{ formatExactTime(drawerInvoice.created_at || drawerInvoice.invoice_date) }}
                                </div>
                            </div>
                        </div>
                        <div class="flex justify-between items-start text-xs mb-2">
                            <span class="text-[var(--text-muted)] pt-0.5">Billing Expiry (Due):</span>
                            <div class="text-right">
                                <div class="font-bold text-amber-400">{{ formatDate(drawerInvoice.due_date) }}</div>
                                <div class="text-[10px] font-mono-code text-amber-400/80">{{ getDueExactTime(drawerInvoice) }}</div>
                            </div>
                        </div>
                        <div class="flex justify-between items-center text-xs mb-2">
                            <span class="text-[var(--text-muted)]">FX Rate:</span>
                            <span class="font-mono-code text-[var(--text-main)]">${{ Number(drawerInvoice.base_amount_usd).toFixed(2) }} @ {{ Number(drawerInvoice.exchange_rate).toFixed(2) }} KES</span>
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
                            <span class="text-xs text-[var(--text-muted)]">Total Due:</span>
                            <span class="text-lg font-bold font-mono-code text-[var(--brand)]">{{ formatCurrency(drawerInvoice.total_amount_kes) }}</span>
                        </div>
                    </div>

                    <div v-if="amountChangedNotice" class="p-3 rounded-lg bg-amber-500/10 border border-amber-500/30 text-xs text-amber-500">{{ amountChangedNotice }}</div>
                    <div v-if="quoteError" class="p-3 rounded-lg bg-rose-500/10 border border-rose-500/30 text-xs text-rose-500">{{ quoteError }}</div>

                    <!-- Method Selector -->
                    <div class="space-y-3">
                        <label class="block text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">Choose Payment Method</label>
                        <div @click="paymentMethod = 'mpesa'" :class="['payment-option p-3.5 flex items-center justify-between', paymentMethod === 'mpesa' ? 'selected-mpesa' : '']">
                            <div class="flex items-center gap-3">
                                <div class="p-2 rounded-lg bg-emerald-500/10 text-emerald-500"><Smartphone class="w-5 h-5" /></div>
                                <div><div class="text-sm font-bold text-[var(--text-main)]">M-Pesa STK Push</div><div class="text-[11px] text-[var(--text-muted)]">Instant via Safaricom</div></div>
                            </div>
                            <div v-if="paymentMethod === 'mpesa'" class="w-4 h-4 rounded-full bg-emerald-500 flex items-center justify-center text-white"><ShieldCheck class="w-3 h-3 stroke-[3]" /></div>
                        </div>
                        <div @click="paymentMethod = 'demo'" :class="['payment-option p-3.5 flex items-center justify-between', paymentMethod === 'demo' ? 'selected-demo' : '']">
                            <div class="flex items-center gap-3">
                                <div class="p-2 rounded-lg bg-cyan-500/10 text-cyan-500"><CreditCard class="w-5 h-5" /></div>
                                <div><div class="text-sm font-bold text-[var(--text-main)]">Sandbox / Test</div><div class="text-[11px] text-[var(--text-muted)]">Instant confirmation (no real payment)</div></div>
                            </div>
                            <div v-if="paymentMethod === 'demo'" class="w-4 h-4 rounded-full bg-[var(--brand)] flex items-center justify-center text-white"><ShieldCheck class="w-3 h-3 stroke-[3]" /></div>
                        </div>
                    </div>

                    <!-- Phone input -->
                    <div v-if="paymentMethod === 'mpesa'">
                        <label class="block text-xs text-[var(--text-muted)] mb-1">M-Pesa Phone Number <span class="text-rose-500">*</span></label>
                        <input v-model="phoneNumber" type="text" placeholder="e.g. 0712345678" class="oled-input w-full px-3 py-2 text-xs" />
                        <p class="text-[10px] text-[var(--text-muted)] mt-1">An STK push prompt will be sent to this number.</p>
                    </div>

                    <div v-if="paymentError" class="p-3 rounded-lg bg-rose-500/10 border border-rose-500/30 text-xs text-rose-600">{{ paymentError }}</div>
                </template>
            </div>

            <template #footer>
                <div class="flex justify-end gap-3">
                    <button 
                        v-if="!['completed','polling','pending_stk'].includes(paymentState)"
                        type="button" @click="closeDrawer"
                        class="px-4 py-2 text-xs font-semibold text-[var(--text-muted)] hover:text-[var(--text-main)] rounded-lg"
                    >Cancel</button>
                    <button 
                        v-if="['idle','failed','cancelled'].includes(paymentState)"
                        type="button"
                        @click="() => { paymentState = 'idle'; paymentError = ''; submitPayment(); }"
                        :disabled="isSubmitting || quoteLoading || (paymentMethod === 'mpesa' && !phoneNumber)"
                        class="oled-btn-primary px-5 py-2.5 text-xs flex items-center gap-2 disabled:opacity-50"
                    >
                        <Loader2 v-if="isSubmitting" class="w-3.5 h-3.5 animate-spin" />
                        <RefreshCw v-else-if="paymentState === 'failed' || paymentState === 'cancelled'" class="w-3.5 h-3.5" />
                        <CreditCard v-else class="w-3.5 h-3.5" />
                        <span>{{ (paymentState === 'failed' || paymentState === 'cancelled') ? 'Retry Payment' : 'Confirm & Pay' }}</span>
                    </button>
                </div>
            </template>
        </Sidepanel>

        <!-- Tactile Receipt Printer Modal -->
        <ReceiptPrinterModal
            :show="showReceiptModal"
            :invoice="selectedInvoiceForReceipt"
            :company="company"
            @close="closeReceiptPrinter"
            @pay="handlePayFromReceipt"
        />
    </AuthenticatedLayout>
</template>
