<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { 
    RotateCcw, 
    Printer, 
    CheckCircle2, 
    Loader2, 
    ShieldCheck, 
    Copy, 
    Check, 
    CreditCard,
    Smartphone,
    X,
    ExternalLink
} from 'lucide-vue-next';

const props = defineProps({
    invoice: {
        type: Object,
        required: true,
    },
    company: {
        type: Object,
        default: () => ({
            name: 'AlphaConnect',
            tagline: 'Internet Service Provider',
            email: 'billing@alphaconnect.co.ke',
            phone: '+254 700 000 000',
            address: 'Westlands Commercial Centre, Nairobi, Kenya',
        }),
    },
    feedMotion: {
        type: String,
        default: 'stepped', // 'stepped' | 'smooth'
    },
    autoStart: {
        type: Boolean,
        default: true,
    },
    showClose: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['close', 'pay']);

// ─── Machine Stage State Machine ───────────────────────────────────────────
// 'processing' | 'printing' | 'complete'
const stage = ref('processing');
const copiedRef = ref(false);
let timer1 = null;
let timer2 = null;

// ─── Procedural Serrated Receipt Teeth (40 teeth) ─────────────────────────
const receiptToothCount = 40;
const receiptToothDepth = 4; // px
const receiptToothPoints = Array.from(
    { length: receiptToothCount * 2 },
    (_, index) => {
        const x = 100 - ((index + 1) * 100) / (receiptToothCount * 2);
        const y = index % 2 === 0 ? '100%' : `calc(100% - ${receiptToothDepth}px)`;
        return `${x}% ${y}`;
    }
).join(', ');

const receiptClipPath = computed(() => {
    return `polygon(0 0, 100% 0, 100% calc(100% - ${receiptToothDepth}px), ${receiptToothPoints})`;
});

// ─── Animation Flow Controller ─────────────────────────────────────────────
const startPrintingFlow = () => {
    if (timer1) clearTimeout(timer1);
    if (timer2) clearTimeout(timer2);

    stage.value = 'processing';
    
    // Check user preference for motion
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (prefersReducedMotion) {
        stage.value = 'complete';
        return;
    }

    timer1 = setTimeout(() => {
        stage.value = 'printing';
        timer2 = setTimeout(() => {
            stage.value = 'complete';
        }, 1800);
    }, 450);
};

onMounted(() => {
    if (props.autoStart) {
        startPrintingFlow();
    } else {
        stage.value = 'complete';
    }
});

onUnmounted(() => {
    if (timer1) clearTimeout(timer1);
    if (timer2) clearTimeout(timer2);
});

// ─── Formatting Helpers ───────────────────────────────────────────────────
const formatCurrency = (amount) => {
    return 'KES ' + Number(amount || 0).toLocaleString('en-KE', { minimumFractionDigits: 2 });
};

const formatDate = (val) => {
    if (!val) return '—';
    const d = new Date(val);
    if (isNaN(d.getTime())) return String(val);
    return d.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
};

const formatFullTimestamp = (val) => {
    if (!val) return '';
    const d = new Date(val);
    if (isNaN(d.getTime())) return '';
    return d.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true,
    });
};

const isPaid = computed(() => {
    const s = String(props.invoice.status || '').toLowerCase();
    return s === 'complete' || s === 'completed' || s === 'paid';
});

const latestPayment = computed(() => {
    if (props.invoice.payments && props.invoice.payments.length > 0) {
        return props.invoice.payments[props.invoice.payments.length - 1];
    }
    return null;
});

const receiptCode = computed(() => {
    return latestPayment.value?.mpesa_receipt_number 
        || latestPayment.value?.transaction_ref 
        || (isPaid.value ? 'ALN-' + String(props.invoice.id).padStart(6, '0') : null);
});

const paymentMethodLabel = computed(() => {
    const m = latestPayment.value?.payment_method;
    if (m === 'mpesa') return 'M-Pesa';
    if (m === 'demo') return 'Test Payment';
    if (m === 'card') return 'Card';
    return isPaid.value ? 'Bank Transfer' : 'Unpaid';
});

const copyReceiptNumber = () => {
    const textToCopy = receiptCode.value || props.invoice.invoice_number;
    navigator.clipboard.writeText(textToCopy);
    copiedRef.value = true;
    setTimeout(() => {
        copiedRef.value = false;
    }, 2000);
};

const triggerPrint = () => {
    window.print();
};
</script>

<template>
    <div class="receipt-printer-wrapper flex flex-col items-center select-none w-full max-w-md mx-auto">
        <!-- ─── HARDWARE PRINTER CHASSIS ────────────────────────────────────── -->
        <div class="printer-chassis relative isolate w-full rounded-[1.75rem] p-3 pb-7 shadow-2xl transition-all">
            <!-- Hardware Top Header Bar -->
            <div class="relative z-10 flex h-11 items-center justify-between px-2 mb-2">
                <!-- Hardware Badge & Brand -->
                <div class="flex items-center gap-2">
                    <div class="w-6 h-6 rounded-lg bg-[var(--brand)]/20 border border-[var(--brand)]/40 flex items-center justify-center text-[var(--brand)] shadow-inner">
                        <ShieldCheck class="w-3.5 h-3.5" />
                    </div>
                    <div>
                        <div class="font-mono text-[10px] uppercase tracking-wider font-extrabold text-white leading-tight">
                            ALPHACONNECT
                        </div>
                        <div class="text-[8px] font-mono text-zinc-400 leading-none">
                            RECEIPT PRINTER
                        </div>
                    </div>
                </div>

                <!-- Tactile Hardware Buttons -->
                <div class="flex items-center gap-1.5 no-print">
                    <!-- Replay Button -->
                    <button 
                        @click="startPrintingFlow"
                        type="button"
                        title="Replay thermal print"
                        class="tactile-btn text-zinc-300 hover:text-white"
                    >
                        <RotateCcw class="w-3.5 h-3.5" />
                        <span class="text-[11px] font-mono font-medium hidden sm:inline">Feed</span>
                    </button>

                    <!-- Print Button -->
                    <button 
                        @click="triggerPrint"
                        type="button"
                        title="Print physical receipt"
                        class="tactile-btn text-emerald-400 hover:text-emerald-300"
                    >
                        <Printer class="w-3.5 h-3.5" />
                        <span class="text-[11px] font-mono font-medium hidden sm:inline">Print</span>
                    </button>

                    <!-- Close Button -->
                    <button 
                        v-if="showClose"
                        @click="emit('close')"
                        type="button"
                        title="Close terminal"
                        class="tactile-btn text-zinc-400 hover:text-rose-400"
                    >
                        <X class="w-3.5 h-3.5" />
                    </button>
                </div>
            </div>

            <!-- ─── INSET OLED / LCD DISPLAY ─────────────────────────────────── -->
            <div class="relative z-10 isolate overflow-hidden rounded-[1rem] border border-zinc-700/60 bg-zinc-950 p-3.5 text-zinc-100 shadow-[inset_0_2px_8px_rgba(0,0,0,0.85)]">
                <!-- LCD Screen Glow Overlay -->
                <div class="pointer-events-none absolute inset-0 rounded-[inherit] bg-gradient-to-b from-emerald-500/[0.03] to-transparent"></div>

                <div class="relative z-10 space-y-2">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full" :class="isPaid ? 'bg-emerald-400 shadow-[0_0_8px_rgba(52,211,153,0.8)]' : 'bg-amber-400 shadow-[0_0_8px_rgba(251,191,36,0.8)]'"></span>
                                <span class="font-mono text-xs font-bold text-zinc-200 truncate">
                                    {{ invoice.invoice_number }}
                                </span>
                            </div>
                            <p class="font-mono text-[10px] text-zinc-400 mt-0.5 truncate">
                                Cycle: {{ formatDate(invoice.billing_cycle_start) }} – {{ formatDate(invoice.billing_cycle_end) }}
                            </p>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="text-[9px] font-mono uppercase tracking-wider text-zinc-400">Total</div>
                            <div class="font-mono font-bold text-sm text-emerald-400 leading-tight mt-0.5">
                                {{ formatCurrency(invoice.total_amount_kes) }}
                            </div>
                        </div>
                    </div>

                    <!-- OLED Live Status Line -->
                    <div class="flex items-center gap-2 pt-1 border-t border-zinc-800/80 text-[11px] font-mono">
                        <template v-if="stage === 'processing'">
                            <Loader2 class="w-3.5 h-3.5 animate-spin text-amber-400 shrink-0" />
                            <span class="text-amber-300">Processing receipt buffer...</span>
                        </template>
                        <template v-else-if="stage === 'printing'">
                            <Loader2 class="w-3.5 h-3.5 animate-spin text-emerald-400 shrink-0" />
                            <span class="text-emerald-300">Printing thermal receipt...</span>
                        </template>
                        <template v-else>
                            <CheckCircle2 class="w-3.5 h-3.5 text-emerald-400 shrink-0" />
                            <span class="text-emerald-400 font-semibold">
                                {{ isPaid ? 'Order settled & verified' : 'Invoice ready for settlement' }}
                            </span>
                        </template>
                    </div>
                </div>
            </div>

            <!-- Inset Dispenser Slit (The mechanical mouth) -->
            <div 
                aria-hidden="true" 
                class="printer-slit absolute inset-x-6 bottom-2.5 z-40 h-2.5 rounded-[0.25rem] border border-zinc-900 bg-zinc-950 shadow-[inset_0_2px_4px_rgba(0,0,0,0.95)]"
            ></div>
        </div>

        <!-- ─── THERMAL RECEIPT PAPER EXTENSION ─────────────────────────────── -->
        <div class="relative z-50 -mt-3.5 w-[calc(100%-1.5rem)] overflow-hidden px-2 pb-6">
            <!-- Shadow line casting from inside the mouth onto the paper -->
            <div 
                v-if="stage !== 'processing'" 
                class="pointer-events-none absolute inset-x-4 top-0 z-20 h-2 bg-gradient-to-b from-black/60 to-transparent blur-[2px]"
            ></div>

            <!-- Paper Container with Stepped Feed Animation -->
            <div 
                :class="[
                    'paper-motion-container relative isolate transition-opacity duration-200',
                    stage === 'processing' ? 'opacity-0 translate-y-[-100%]' : 'opacity-100',
                    stage === 'printing' && feedMotion === 'stepped' ? 'animate-stepped-feed' : '',
                    stage === 'printing' && feedMotion === 'smooth' ? 'animate-smooth-feed' : '',
                    stage === 'complete' ? 'translate-y-0' : '',
                ]"
            >
                <!-- Actual Thermal Receipt Slip -->
                <article 
                    id="thermal-receipt-paper"
                    class="thermal-paper relative z-10 bg-white text-zinc-900 px-5 pt-6 pb-8 font-mono shadow-2xl transition-all"
                    :style="{ clipPath: receiptClipPath }"
                    aria-label="Order Receipt"
                >
                    <!-- Receipt Header -->
                    <div class="text-center">
                        <div class="inline-flex items-center justify-center p-1.5 rounded-lg bg-zinc-900 text-white mb-2 shadow-sm">
                            <ShieldCheck class="w-5 h-5 stroke-[2.5]" />
                        </div>
                        <h2 class="text-xs font-black tracking-widest uppercase text-zinc-900">
                            {{ company.name || 'ALPHACONNECT' }}
                        </h2>
                        <p class="text-[9px] uppercase tracking-wider text-zinc-500 font-semibold mt-0.5">
                            Internet Service Provider
                        </p>
                        <p class="text-[8px] text-zinc-500 mt-1 leading-tight">
                            {{ company.address }}<br>
                            {{ company.email }} | {{ company.phone }}
                        </p>
                    </div>

                    <!-- Dashed Divider -->
                    <div class="my-3.5 border-t border-dashed border-zinc-400"></div>

                    <!-- Verification Badge -->
                    <div class="flex items-center justify-between text-[10px] leading-tight">
                        <span class="font-bold uppercase tracking-wider text-zinc-500">Document:</span>
                        <span class="font-extrabold uppercase" :class="isPaid ? 'text-emerald-700' : 'text-amber-700'">
                            {{ isPaid ? '★ PAYMENT RECEIPT ★' : '★ INVOICE ★' }}
                        </span>
                    </div>

                    <div class="my-2 border-t border-dashed border-zinc-300"></div>

                    <!-- Key Metadata -->
                    <div class="space-y-1 text-[9px] leading-tight">
                        <div class="flex justify-between">
                            <span class="text-zinc-500">Invoice:</span>
                            <span class="font-bold text-zinc-900">{{ invoice.invoice_number }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-zinc-500">Account:</span>
                            <span class="font-bold text-zinc-900 truncate max-w-[170px] text-right">
                                {{ invoice.tenant?.name || 'AlphaConnect Account' }}
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-zinc-500">Period:</span>
                            <span class="text-zinc-900 text-right">
                                {{ formatDate(invoice.billing_cycle_start) }} &rarr; {{ formatDate(invoice.billing_cycle_end) }}
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-zinc-500">Date:</span>
                            <span class="text-zinc-900">
                                {{ formatFullTimestamp(invoice.invoice_date || invoice.created_at) || formatDate(invoice.invoice_date) }}
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-zinc-500">Due:</span>
                            <span class="font-bold" :class="isPaid ? 'text-zinc-700' : 'text-amber-700'">
                                {{ formatDate(invoice.due_date) }}
                            </span>
                        </div>
                    </div>

                    <div class="my-3 border-t border-dashed border-zinc-400"></div>

                    <!-- Line Items Table -->
                    <div class="space-y-1.5">
                        <div class="flex justify-between text-[8px] font-bold uppercase tracking-wider text-zinc-400 border-b border-zinc-200 pb-1">
                            <span>Item / Description</span>
                            <span>Amount (KES)</span>
                        </div>

                        <!-- Repeat over invoice items if loaded, or fallback to main line item -->
                        <template v-if="invoice.items && invoice.items.length > 0">
                            <div v-for="item in invoice.items" :key="item.id" class="flex justify-between items-start text-[9px] gap-2 pt-0.5">
                                <div class="min-w-0">
                                    <div class="font-bold text-zinc-900 leading-tight">{{ item.description }}</div>
                                    <div class="text-[8px] text-zinc-500 capitalize">
                                        {{ String(item.service_type || '').replace('_', ' ') }}
                                        <span v-if="item.currency === 'USD'">
                                            (${{ Number(item.base_amount).toFixed(2) }} @ {{ Number(item.exchange_rate).toFixed(2) }})
                                        </span>
                                    </div>
                                </div>
                                <div class="font-bold text-zinc-900 text-right shrink-0">
                                    {{ Number(item.amount_kes).toFixed(2) }}
                                </div>
                            </div>
                        </template>
                        <template v-else>
                            <div class="flex justify-between items-start text-[9px] gap-2 pt-0.5">
                                <div class="min-w-0">
                                    <div class="font-bold text-zinc-900 leading-tight">AlphaConnect 30-Day Platform License</div>
                                    <div class="text-[8px] text-zinc-500">
                                        ${{ Number(invoice.base_amount_usd || 0).toFixed(2) }} @ {{ Number(invoice.exchange_rate || 0).toFixed(2) }} KES/USD
                                    </div>
                                </div>
                                <div class="font-bold text-zinc-900 text-right shrink-0">
                                    {{ Number(invoice.total_amount_kes || 0).toFixed(2) }}
                                </div>
                            </div>
                        </template>
                    </div>

                    <div class="my-3 border-t border-dashed border-zinc-400"></div>

                    <!-- Totals Breakdown -->
                    <dl class="space-y-1 text-[9px]">
                        <div class="flex justify-between text-zinc-600">
                            <dt>Subtotal (USD):</dt>
                            <dd class="font-mono">${{ Number(invoice.base_amount_usd || 0).toFixed(2) }}</dd>
                        </div>
                        <div class="flex justify-between text-zinc-600">
                            <dt>Exchange Rate:</dt>
                            <dd class="font-mono">{{ Number(invoice.exchange_rate || 0).toFixed(2) }} KES</dd>
                        </div>
                        <div class="flex items-end justify-between pt-2 border-t border-zinc-800 text-zinc-900 font-extrabold">
                            <dt class="text-[10px] uppercase tracking-wider">
                                {{ isPaid ? 'Total Paid:' : 'Total Due:' }}
                            </dt>
                            <dd class="text-[15px] font-black tracking-tight leading-none text-emerald-800">
                                {{ formatCurrency(invoice.total_amount_kes) }}
                            </dd>
                        </div>
                    </dl>

                    <div class="my-3.5 border-t border-dashed border-zinc-400"></div>

                    <!-- Payment & Settlement Metadata -->
                    <div class="space-y-1 text-[8px] leading-tight bg-zinc-50 p-2 rounded border border-zinc-200">
                        <div class="flex justify-between">
                            <span class="text-zinc-500">Status:</span>
                            <span class="font-bold uppercase" :class="isPaid ? 'text-emerald-700' : 'text-amber-700'">
                                {{ isPaid ? 'PAID' : 'PENDING' }}
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-zinc-500">Payment:</span>
                            <span class="font-medium text-zinc-800">{{ paymentMethodLabel }}</span>
                        </div>
                        <div v-if="receiptCode" class="flex justify-between items-center">
                            <span class="text-zinc-500">Ref:</span>
                            <button 
                                @click="copyReceiptNumber" 
                                type="button" 
                                title="Click to copy receipt"
                                class="inline-flex items-center gap-1 font-bold text-zinc-900 bg-zinc-200/60 hover:bg-zinc-200 px-1 py-0.5 rounded cursor-pointer transition-colors"
                            >
                                <span>{{ receiptCode }}</span>
                                <Check v-if="copiedRef" class="w-2.5 h-2.5 text-emerald-600" />
                                <Copy v-else class="w-2.5 h-2.5 text-zinc-500" />
                            </button>
                        </div>
                        <div v-if="invoice.paid_at" class="flex justify-between">
                            <span class="text-zinc-500">Paid on:</span>
                            <span class="text-zinc-800">{{ formatFullTimestamp(invoice.paid_at) }}</span>
                        </div>
                    </div>

                    <!-- Procedural High-Contrast Barcode -->
                    <div class="mt-5 text-center">
                        <div class="procedural-barcode mx-auto h-7 w-48"></div>
                        <p class="mt-1 text-[7px] tracking-[0.25em] font-mono text-zinc-500 uppercase font-bold">
                            * {{ invoice.invoice_number }} *
                        </p>
                    </div>

                    <!-- Footer Microtext -->
                    <div class="mt-4 text-center border-t border-dashed border-zinc-300 pt-3 text-[7.5px] text-zinc-400 leading-tight">
                        <div>THANK YOU FOR YOUR BUSINESS</div>
                        <div class="mt-0.5 font-mono">ORDER COMPLETED · ALPHACONNECT</div>
                    </div>

                    <!-- Pay Now inline CTA if Pending -->
                    <div v-if="!isPaid" class="mt-4 pt-2 border-t border-dashed border-zinc-400 no-print">
                        <button 
                            @click="emit('pay', invoice)"
                            type="button" 
                            class="w-full py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-mono text-xs font-bold rounded-lg shadow-md flex items-center justify-center gap-2 cursor-pointer transition-colors"
                        >
                            <CreditCard class="w-3.5 h-3.5" />
                            <span>Pay Now</span>
                        </button>
                    </div>
                </article>
            </div>
        </div>
    </div>
</template>

<style scoped>
/* ─── Hardware Enclosure ──────────────────────────────────────────────────── */
.printer-chassis {
    background: linear-gradient(180deg, #1e2229 0%, #12151a 100%);
    border: 1px solid rgba(255, 255, 255, 0.08);
    box-shadow: 
        0 20px 40px -15px rgba(0, 0, 0, 0.7),
        0 6px 14px -6px rgba(0, 0, 0, 0.5),
        inset 0 1px 0 rgba(255, 255, 255, 0.12),
        inset 0 -1px 0 rgba(0, 0, 0, 0.8);
}

/* ─── Tactile Hardware Push Buttons ───────────────────────────────────────── */
.tactile-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    padding: 0.35rem 0.65rem;
    font-size: 0.75rem;
    font-family: inherit;
    border-radius: 0.5rem;
    background: linear-gradient(180deg, #2d333b 0%, #1e2227 100%);
    border: 1px solid #3d444d;
    box-shadow: 
        inset 0 1px 0 rgba(255, 255, 255, 0.1),
        0 2px 4px rgba(0, 0, 0, 0.4);
    cursor: pointer;
    transition: all 0.12s ease-out;
}

.tactile-btn:hover {
    background: linear-gradient(180deg, #373e48 0%, #22272e 100%);
    border-color: #4b535d;
}

.tactile-btn:active {
    transform: translateY(1.5px);
    box-shadow: 
        inset 0 2px 4px rgba(0, 0, 0, 0.5),
        0 0 1px rgba(0, 0, 0, 0.2);
}

/* ─── Thermal Paper Look ─────────────────────────────────────────────────── */
.thermal-paper {
    background-color: #fafaf9;
    background-image: radial-gradient(rgba(0, 0, 0, 0.03) 1px, transparent 0);
    background-size: 4px 4px;
}

/* ─── Stepped Mechanical Feed Keyframes ───────────────────────────────────── */
@keyframes steppedFeedAnimation {
    0%   { transform: translateY(calc(-100% + 2px)); }
    9%   { transform: translateY(-91%); }
    12%  { transform: translateY(-91%); }
    20%  { transform: translateY(-81%); }
    23%  { transform: translateY(-81%); }
    31%  { transform: translateY(-70%); }
    34%  { transform: translateY(-70%); }
    42%  { transform: translateY(-58%); }
    45%  { transform: translateY(-58%); }
    53%  { transform: translateY(-45%); }
    56%  { transform: translateY(-45%); }
    64%  { transform: translateY(-32%); }
    67%  { transform: translateY(-32%); }
    75%  { transform: translateY(-20%); }
    78%  { transform: translateY(-20%); }
    86%  { transform: translateY(-10%); }
    89%  { transform: translateY(-10%); }
    96%  { transform: translateY(-3%); }
    98%  { transform: translateY(-3%); }
    100% { transform: translateY(0%); }
}

@keyframes smoothFeedAnimation {
    0%   { transform: translateY(calc(-100% + 2px)); }
    100% { transform: translateY(0%); }
}

.animate-stepped-feed {
    animation: steppedFeedAnimation 1.8s linear forwards;
}

.animate-smooth-feed {
    animation: smoothFeedAnimation 1.6s cubic-bezier(0.23, 1, 0.32, 1) forwards;
}

/* ─── High-Contrast Procedural Thermal Barcode ────────────────────────────── */
.procedural-barcode {
    background: repeating-linear-gradient(
        90deg,
        currentColor 0 1.5px,
        transparent 1.5px 3px,
        currentColor 3px 5.5px,
        transparent 5.5px 7px,
        currentColor 7px 8px,
        transparent 8px 11px,
        currentColor 11px 13px,
        transparent 13px 14.5px,
        currentColor 14.5px 17px,
        transparent 17px 19.5px,
        currentColor 19.5px 20.5px,
        transparent 20.5px 23px
    );
}

/* ─── Print Styles Scoped to Receipt ─────────────────────────────────────── */
@media print {
    body * {
        visibility: hidden;
    }
    .thermal-paper,
    .thermal-paper * {
        visibility: visible;
    }
    .thermal-paper {
        position: absolute;
        left: 0;
        top: 0;
        width: 100% !important;
        max-width: 80mm !important;
        margin: 0 auto;
        padding: 10px !important;
        box-shadow: none !important;
        background: #ffffff !important;
        color: #000000 !important;
        clip-path: none !important;
    }
    .no-print {
        display: none !important;
    }
}
</style>
