<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { X, CreditCard, Smartphone, ShieldCheck, Loader2 } from 'lucide-vue-next';

const props = defineProps({
    invoice: {
        type: Object,
        default: null,
    },
    show: Boolean,
});

const emit = defineEmits(['close']);

const paymentMethod = ref('demo_mpesa');

const form = useForm({
    payment_method: 'demo_mpesa',
});

const submitPayment = () => {
    if (!props.invoice) return;
    
    form.payment_method = paymentMethod.value;
    form.post(route('invoices.pay', props.invoice.id), {
        onSuccess: () => {
            emit('close');
        },
    });
};
</script>

<template>
    <div v-if="show && invoice" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm animate-in fade-in duration-200">
        <div class="oled-modal-surface w-full max-w-md rounded-3xl p-6 relative">
            <button 
                @click="$emit('close')" 
                class="panel-close-btn absolute top-4 right-4"
            >
                <X class="w-4 h-4" />
            </button>

            <div class="flex items-center gap-3 mb-5">
                <div class="p-2.5 rounded-xl bg-[var(--brand)]/15 border border-[var(--brand)]/30 text-[var(--brand)]">
                    <CreditCard class="w-6 h-6" />
                </div>
                <div>
                    <h3 class="text-lg font-bold text-[var(--text-main)] tracking-tight">Process Demo Payment</h3>
                    <p class="text-xs text-[var(--text-muted)]">Settle invoice {{ invoice.invoice_number }}</p>
                </div>
            </div>

            <!-- Invoice Summary Box -->
            <div class="invoice-summary-box p-4 rounded-xl mb-5">
                <div class="flex justify-between items-center text-xs mb-2">
                    <span class="text-[var(--text-muted)]">Customer Account:</span>
                    <span class="font-mono-code text-[var(--text-main)] font-semibold">{{ invoice.customer?.account_number }}</span>
                </div>
                <div class="flex justify-between items-center text-xs mb-2">
                    <span class="text-[var(--text-muted)]">Customer Name:</span>
                    <span class="text-[var(--text-main)] font-medium">{{ invoice.customer?.name }}</span>
                </div>
                <div class="flex justify-between items-center border-t border-[var(--border-card)] pt-2 mt-2">
                    <span class="text-xs text-[var(--text-muted)]">Total Due:</span>
                    <span class="text-lg font-bold font-mono-code text-[var(--brand)]">
                        KES {{ Number(invoice.amount).toLocaleString('en-KE', { minimumFractionDigits: 2 }) }}
                    </span>
                </div>
            </div>

            <!-- Payment Method Selection -->
            <div class="space-y-3 mb-6">
                <label class="block text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)] mb-2">
                    Select Payment Gateway
                </label>
                
                <div 
                    @click="paymentMethod = 'demo_mpesa'" 
                    :class="[
                        'payment-option p-3.5 rounded-xl border flex items-center justify-between cursor-pointer transition-all',
                        paymentMethod === 'demo_mpesa' 
                            ? 'selected' 
                            : ''
                    ]"
                >
                    <div class="flex items-center gap-3">
                        <div class="p-2 rounded-lg bg-emerald-500/10 text-emerald-500">
                            <Smartphone class="w-5 h-5" />
                        </div>
                        <div>
                            <div class="text-sm font-bold text-[var(--text-main)]">M-Pesa STK Push (Demo)</div>
                            <div class="text-[11px] text-[var(--text-muted)]">Instant mobile money settlement</div>
                        </div>
                    </div>
                    <div v-if="paymentMethod === 'demo_mpesa'" class="w-4 h-4 rounded-full bg-emerald-500 flex items-center justify-center text-black">
                        <ShieldCheck class="w-3 h-3 stroke-[3]" />
                    </div>
                </div>

                <div 
                    @click="paymentMethod = 'demo_card'" 
                    :class="[
                        'payment-option p-3.5 rounded-xl border flex items-center justify-between cursor-pointer transition-all',
                        paymentMethod === 'demo_card' 
                            ? 'selected' 
                            : ''
                    ]"
                >
                    <div class="flex items-center gap-3">
                        <div class="p-2 rounded-lg bg-cyan-500/10 text-cyan-500">
                            <CreditCard class="w-5 h-5" />
                        </div>
                        <div>
                            <div class="text-sm font-bold text-[var(--text-main)]">Credit / Debit Card (Demo)</div>
                            <div class="text-[11px] text-[var(--text-muted)]">Visa / Mastercard test environment</div>
                        </div>
                    </div>
                    <div v-if="paymentMethod === 'demo_card'" class="w-4 h-4 rounded-full bg-[var(--brand)] flex items-center justify-center text-black">
                        <ShieldCheck class="w-3 h-3 stroke-[3]" />
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-3">
                <button 
                    type="button" 
                    @click="$emit('close')" 
                    class="px-4 py-2 text-xs font-semibold text-[var(--text-muted)] hover:text-[var(--text-main)] rounded-lg transition-colors"
                >
                    Cancel
                </button>
                <button 
                    type="button" 
                    @click="submitPayment" 
                    :disabled="form.processing"
                    class="oled-btn-primary px-5 py-2.5 text-xs flex items-center gap-2"
                >
                    <Loader2 v-if="form.processing" class="w-3.5 h-3.5 animate-spin" />
                    <span>Confirm Settlement</span>
                </button>
            </div>
        </div>
    </div>
</template>
