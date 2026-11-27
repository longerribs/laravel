<script setup>
import { onMounted, onUnmounted } from 'vue';
import ReceiptPrinter from './ReceiptPrinter.vue';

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

const handleKeyDown = (e) => {
    if (e.key === 'Escape' && props.show) {
        emit('close');
    }
};

onMounted(() => {
    window.addEventListener('keydown', handleKeyDown);
});

onUnmounted(() => {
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
                v-if="show && invoice" 
                class="fixed inset-0 z-50 overflow-y-auto bg-black/80 backdrop-blur-md flex items-center justify-center p-4 sm:p-6"
                @click.self="emit('close')"
            >
                <div class="w-full max-w-md my-auto transform transition-all animate-in zoom-in-95 duration-200">
                    <ReceiptPrinter 
                        :invoice="invoice"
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
