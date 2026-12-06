<script setup>
import { computed, onMounted, onUnmounted, watch } from 'vue';
import ReceiptPrinter from './ReceiptPrinter.vue';
import { usePlatformInvoiceQuote } from '@/composables/usePlatformInvoiceQuote';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    invoice: {
        type: Object,
        default: null,
    },
    company: {
        type: Object,
        default: () => ({}),
    },
    feedMotion: {
        type: String,
        default: 'stepped',
    },
});

const emit = defineEmits(['close', 'pay']);

const {
    invoice: liveInvoice,
    quoteData,
    fetchQuote,
    startQuotePolling,
    stopQuotePolling,
} = usePlatformInvoiceQuote(() => props.invoice);

watch(
    () => [props.show, props.invoice?.id, props.invoice?.status],
    async ([isShown, , status]) => {
        if (isShown && status === 'pending') {
            await fetchQuote({ silent: true });
            startQuotePolling(() => props.show && liveInvoice.value?.status === 'pending');
        } else {
            stopQuotePolling();
        }
    },
    { immediate: true }
);

const receiptInvoice = computed(() => {
    if (!liveInvoice.value) return null;

    const baseItems = Array.isArray(liveInvoice.value.items) ? [...liveInvoice.value.items] : [];
    const trueUpKes = Number(quoteData.value?.ai_true_up_kes ?? 0);

    if (liveInvoice.value.status === 'pending' && trueUpKes > 0) {
        baseItems.push({
            id: 'live-ai-true-up',
            service_type: 'elara_ai',
            description: 'ELARA AI Usage (Live True-Up to Cutoff)',
            amount_kes: trueUpKes,
        });
    }

    return {
        ...liveInvoice.value,
        items: baseItems,
    };
});

const handleKeyDown = (e) => {
    if (e.key === 'Escape' && props.show) {
        emit('close');
    }
};

onMounted(() => {
    window.addEventListener('keydown', handleKeyDown);
});

onUnmounted(() => {
    stopQuotePolling();
    window.removeEventListener('keydown', handleKeyDown);
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div 
                v-if="show && receiptInvoice" 
                class="fixed inset-0 z-50 overflow-y-auto bg-black/80 backdrop-blur-md flex items-center justify-center p-4 sm:p-6"
                @click.self="emit('close')"
            >
                <div class="w-full max-w-md my-auto transform transition-all animate-in zoom-in-95 duration-200">
                    <ReceiptPrinter 
                        :invoice="receiptInvoice"
                        :company="company"
                        :feed-motion="feedMotion"
                        :auto-start="true"
                        :show-close="true"
                        @close="emit('close')"
                        @pay="(inv) => emit('pay', inv)"
                    />
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
