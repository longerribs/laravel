<script setup>
import { ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import Sidepanel from '@/Components/Sidepanel.vue';
import { 
    Receipt, 
    Search, 
    CreditCard, 
    Smartphone, 
    CheckCircle2, 
    Clock, 
    AlertTriangle,
    PieChart,
    BarChart3,
    ShieldCheck,
    Loader2
} from 'lucide-vue-next';

const props = defineProps({
    invoices: Object,
    customers: Array,
    filters: Object,
    summary: Object,
});

const searchQuery = ref(props.filters.search || '');
const selectedStatus = ref(props.filters.status || '');
const selectedInvoiceForPayment = ref(null);
const showPaymentDrawer = ref(false);
const paymentMethod = ref('demo_mpesa');

const paymentForm = useForm({
    payment_method: 'demo_mpesa',
});

watch([searchQuery, selectedStatus], () => {
    router.get(
        route('invoices.index'),
        { search: searchQuery.value, status: selectedStatus.value },
        { preserveState: true, replace: true }
    );
});

const openPaymentDrawer = (invoice) => {
    selectedInvoiceForPayment.value = invoice;
    paymentMethod.value = 'demo_mpesa';
    showPaymentDrawer.value = true;
};

const submitPayment = () => {
    if (!selectedInvoiceForPayment.value) return;
    
    paymentForm.payment_method = paymentMethod.value;
    paymentForm.post(route('invoices.pay', selectedInvoiceForPayment.value.id), {
        onSuccess: () => {
            showPaymentDrawer.value = false;
        },
    });
};

const formatCurrency = (amount) => {
    return 'KES ' + Number(amount || 0).toLocaleString('en-KE', { minimumFractionDigits: 2 });
};

// Payment Gateway Volume Breakdown
const gatewayBreakdown = [
    { name: 'M-Pesa phone prompt', share: '68%', count: 42, color: 'bg-emerald-500' },
    { name: 'Visa / Mastercard', share: '24%', count: 15, color: 'bg-cyan-500' },
    { name: 'Direct Bank EFT', share: '8%', count: 5, color: 'bg-indigo-500' },
];
</script>

<template>
    <Head title="Invoices & Payments Management" />

    <AuthenticatedLayout>
        <!-- Title Bar -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-[var(--text-main)] flex items-center gap-2">
                    <Receipt class="w-6 h-6 text-[var(--brand)]" />
                    Invoices and payments
                </h1>
                <p class="text-xs text-[var(--text-muted)] mt-1">
                    View customer invoices, check what is due, and record payments.
                </p>
            </div>
        </div>

        <!-- Billing Summary KPI Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="oled-card p-4">
                <div class="text-[11px] font-semibold uppercase text-[var(--text-muted)]">Total invoiced</div>
                <div class="text-xl font-bold text-[var(--text-main)] font-mono-code mt-1">{{ formatCurrency(summary.total_amount) }}</div>
            </div>

            <div class="oled-card p-4">
                <div class="text-[11px] font-semibold uppercase text-emerald-400 flex items-center gap-1">
                    <CheckCircle2 class="w-3.5 h-3.5" /> Paid
                </div>
                <div class="text-xl font-bold text-emerald-400 font-mono-code mt-1">{{ formatCurrency(summary.paid_amount) }}</div>
            </div>

            <div class="oled-card p-4">
                <div class="text-[11px] font-semibold uppercase text-amber-400 flex items-center gap-1">
                    <Clock class="w-3.5 h-3.5" /> Awaiting payment
                </div>
                <div class="text-xl font-bold text-amber-400 font-mono-code mt-1">{{ formatCurrency(summary.pending_amount) }}</div>
            </div>

            <div class="oled-card p-4">
                <div class="text-[11px] font-semibold uppercase text-rose-400 flex items-center gap-1">
                    <AlertTriangle class="w-3.5 h-3.5" /> Total Failed / Overdue
                </div>
                <div class="text-xl font-bold text-rose-400 font-mono-code mt-1">{{ formatCurrency(summary.failed_amount) }}</div>
            </div>
        </div>

        <!-- Payment summaries -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <!-- Payment methods -->
            <div class="oled-card p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] flex items-center gap-2">
                        <PieChart class="w-4 h-4 text-emerald-500" /> Payments by method
                    </h3>
                    <span class="text-xs text-emerald-500 font-mono-code">Payment methods</span>
                </div>

                <div class="space-y-3">
                    <div v-for="gw in gatewayBreakdown" :key="gw.name" class="space-y-1">
                        <div class="flex justify-between text-xs">
                            <span class="text-[var(--text-main)] font-semibold">{{ gw.name }}</span>
                            <span class="font-mono-code text-[var(--text-main)] font-bold">{{ gw.share }} ({{ gw.count }} payments)</span>
                        </div>
                        <div class="progress-track flex">
                            <div 
                                :class="['h-full rounded-full transition-all duration-500', gw.color]"
                                :style="{ width: gw.share }"
                            ></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Collection vs Overdue Comparison Chart -->
            <div class="oled-card p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] flex items-center gap-2">
                        <BarChart3 class="w-4 h-4 text-[var(--brand)]" /> Paid and overdue invoices
                    </h3>
                    <span class="text-xs text-[var(--text-muted)] font-mono-code">Invoice status</span>
                </div>

                <div class="space-y-3 my-1">
                    <div>
                        <div class="flex justify-between text-xs mb-1">
                            <span class="text-emerald-500 font-semibold">Invoices paid</span>
                            <span class="font-mono-code text-emerald-500 font-bold">
                                {{ Math.round(((summary.paid_amount || 1) / (summary.total_amount || 1)) * 100) }}%
                            </span>
                        </div>
                        <div class="progress-track">
                            <div 
                                class="h-full bg-emerald-500 rounded-full transition-all duration-500"
                                :style="{ width: `${Math.min(((summary.paid_amount || 1) / (summary.total_amount || 1)) * 100, 100)}%` }"
                            ></div>
                        </div>
                    </div>

                    <div>
                        <div class="flex justify-between text-xs mb-1">
                            <span class="text-amber-500 font-semibold">Amount still due</span>
                            <span class="font-mono-code text-amber-500 font-bold">
                                {{ Math.round(((summary.pending_amount || 0) / (summary.total_amount || 1)) * 100) }}%
                            </span>
                        </div>
                        <div class="progress-track">
                            <div 
                                class="h-full bg-amber-500 rounded-full transition-all duration-500"
                                :style="{ width: `${Math.min(((summary.pending_amount || 0) / (summary.total_amount || 1)) * 100, 100)}%` }"
                            ></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters & Search -->
        <div class="oled-card p-4 mb-6 flex flex-col sm:flex-row items-center gap-3">
            <div class="relative flex-1 w-full">
                <Search class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-3" />
                <input 
                    v-model="searchQuery" 
                    type="text" 
                    placeholder="Search by invoice #, customer name, or account number..." 
                    class="oled-input w-full pl-10 pr-4 py-2 text-xs"
                />
            </div>

            <select v-model="selectedStatus" class="oled-input px-3 py-2 text-xs w-full sm:w-48">
                <option value="">All Statuses</option>
                <option value="pending">Pending</option>
                <option value="paid">Paid</option>
                <option value="failed">Failed / Overdue</option>
            </select>
        </div>

        <!-- Invoices Data Table -->
        <div class="table-wrap mb-6">
            <table class="table-oled">
                <thead>
                    <tr>
                        <th>Invoice #</th>
                        <th>Subscriber</th>
                        <th>Package</th>
                        <th>Amount</th>
                        <th>Due Date</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="inv in invoices.data" :key="inv.id">
                        <td class="font-mono-code font-bold">{{ inv.invoice_number }}</td>
                        <td>
                            <div class="font-bold text-[var(--text-main)]">{{ inv.customer?.name }}</div>
                            <div class="text-[11px] text-[var(--text-muted)] font-mono-code">{{ inv.customer?.account_number }}</div>
                        </td>
                        <td class="td-muted">{{ inv.customer?.plan?.name }}</td>
                        <td class="td-brand">{{ formatCurrency(inv.amount) }}</td>
                        <td class="td-muted font-mono-code">{{ inv.due_date }}</td>
                        <td>
                            <StatusBadge :status="inv.status" />
                        </td>
                        <td class="text-right">
                            <button 
                                v-if="inv.status !== 'paid'"
                                @click="openPaymentDrawer(inv)"
                                class="oled-btn-primary px-3 py-1.5 text-xs inline-flex items-center gap-1.5"
                            >
                                <CreditCard class="w-3.5 h-3.5" />
                                <span>Process Demo Pay</span>
                            </button>
                            <span v-else class="text-[11px] font-mono-code text-[var(--text-muted)] italic">
                                Paid · {{ inv.payments?.[0]?.transaction_ref }}
                            </span>
                        </td>
                    </tr>

                    <tr v-if="!invoices.data || invoices.data.length === 0">
                        <td colspan="7" class="py-8 text-center empty-state-text text-xs">
                            No billing statements found matching criteria.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Test payment -->
        <Sidepanel 
            :show="showPaymentDrawer && !!selectedInvoiceForPayment" 
            title="Record a test payment"
            :subtitle="`Choose a test payment method for invoice ${selectedInvoiceForPayment?.invoice_number}`"
            width="max-w-md"
            position="center"
            @close="showPaymentDrawer = false"
        >
            <template #icon>
                <div class="p-2.5 rounded-xl bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30">
                    <CreditCard class="w-5 h-5" />
                </div>
            </template>

            <div v-if="selectedInvoiceForPayment" class="space-y-5">
                <!-- Summary Card -->
                <div class="invoice-summary-box">
                    <div class="flex justify-between items-center text-xs mb-2">
                        <span class="text-[var(--text-muted)]">Subscriber Account:</span>
                        <span class="font-mono-code text-[var(--text-main)] font-semibold">{{ selectedInvoiceForPayment.customer?.account_number }}</span>
                    </div>
                    <div class="flex justify-between items-center text-xs mb-2">
                        <span class="text-[var(--text-muted)]">Subscriber Name:</span>
                        <span class="text-[var(--text-main)] font-medium">{{ selectedInvoiceForPayment.customer?.name }}</span>
                    </div>
                    <div class="flex justify-between items-center border-t border-[var(--border-card)] pt-2 mt-2">
                        <span class="text-xs text-[var(--text-muted)]">Total Amount Due:</span>
                        <span class="text-lg font-bold font-mono-code text-[var(--brand)]">
                            {{ formatCurrency(selectedInvoiceForPayment.amount) }}
                        </span>
                    </div>
                </div>

                <!-- Payment method selector -->
                <div class="space-y-3">
                    <label class="block text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
                        Choose Payment Method
                    </label>

                    <div 
                        @click="paymentMethod = 'demo_mpesa'" 
                        :class="[
                            'payment-option p-3.5 flex items-center justify-between',
                            paymentMethod === 'demo_mpesa' ? 'selected-demo_mpesa' : ''
                        ]"
                    >
                        <div class="flex items-center gap-3">
                            <div class="p-2 rounded-lg bg-emerald-500/10 text-emerald-500">
                                <Smartphone class="w-5 h-5" />
                            </div>
                            <div>
                                <div class="text-sm font-bold text-[var(--text-main)]">M-Pesa phone prompt (test)</div>
                                <div class="text-[11px] text-[var(--text-muted)]">Test the mobile payment flow; no money is charged</div>
                            </div>
                        </div>
                        <div v-if="paymentMethod === 'demo_mpesa'" class="w-4 h-4 rounded-full bg-emerald-500 flex items-center justify-center text-white">
                            <ShieldCheck class="w-3 h-3 stroke-[3]" />
                        </div>
                    </div>

                    <div 
                        @click="paymentMethod = 'demo_card'" 
                        :class="[
                            'payment-option p-3.5 flex items-center justify-between',
                            paymentMethod === 'demo_card' ? 'selected-demo_card' : ''
                        ]"
                    >
                        <div class="flex items-center gap-3">
                            <div class="p-2 rounded-lg bg-cyan-500/10 text-cyan-500">
                                <CreditCard class="w-5 h-5" />
                            </div>
                            <div>
                                <div class="text-sm font-bold text-[var(--text-main)]">Card payment (test)</div>
                                <div class="text-[11px] text-[var(--text-muted)]">Test the card payment flow; no money is charged</div>
                            </div>
                        </div>
                        <div v-if="paymentMethod === 'demo_card'" class="w-4 h-4 rounded-full bg-[var(--brand)] flex items-center justify-center text-white">
                            <ShieldCheck class="w-3 h-3 stroke-[3]" />
                        </div>
                    </div>
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-3">
                    <button 
                        type="button" 
                        @click="showPaymentDrawer = false" 
                        class="px-4 py-2 text-xs font-semibold text-[var(--text-muted)] hover:text-[var(--text-main)] rounded-lg"
                    >
                        Cancel
                    </button>
                    <button 
                        type="button" 
                        @click="submitPayment" 
                        :disabled="paymentForm.processing"
                        class="oled-btn-primary px-5 py-2.5 text-xs flex items-center gap-2"
                    >
                        <Loader2 v-if="paymentForm.processing" class="w-3.5 h-3.5 animate-spin" />
                        <span>Record test payment</span>
                    </button>
                </div>
            </template>
        </Sidepanel>
    </AuthenticatedLayout>
</template>
