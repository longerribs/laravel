<script setup>
import { onBeforeUnmount, watch } from 'vue';
import { CheckCircle2, X } from 'lucide-vue-next';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    package: {
        type: Object,
        default: null,
    },
    message: {
        type: String,
        default: 'Package created successfully',
    },
});

const emit = defineEmits(['close', 'createAnother']);
let dismissTimer;

const scheduleDismiss = (show) => {
    clearTimeout(dismissTimer);
    if (show) {
        dismissTimer = setTimeout(() => emit('close'), 3500);
    }
};

watch(() => [props.show, props.message, props.package?.name], ([show]) => scheduleDismiss(show), { immediate: true });

onBeforeUnmount(() => clearTimeout(dismissTimer));
</script>

<template>
    <Transition
        enter-active-class="transition duration-300 ease-out"
        enter-from-class="opacity-0 translate-x-5"
        enter-to-class="opacity-100 translate-x-0"
        leave-active-class="transition duration-200 ease-in"
        leave-from-class="opacity-100 translate-x-0"
        leave-to-class="opacity-0 translate-x-5"
    >
        <div
            v-if="show"
            role="status"
            aria-live="polite"
            class="fixed right-4 top-4 z-[60] flex w-[min(22rem,calc(100vw-2rem))] items-start gap-3 rounded-xl border border-emerald-500/30 bg-slate-950/95 px-4 py-3 shadow-xl shadow-black/25 backdrop-blur-md"
        >
            <CheckCircle2 class="mt-0.5 h-5 w-5 shrink-0 text-emerald-400" />
            <div class="min-w-0 flex-1">
                <p class="text-sm font-bold text-white">{{ message }}</p>
                <p v-if="package?.name" class="mt-0.5 truncate text-xs text-slate-400">{{ package.name }}</p>
            </div>
            <button
                type="button"
                title="Dismiss notification"
                aria-label="Dismiss notification"
                class="shrink-0 rounded-md p-1 text-slate-400 transition-colors hover:bg-slate-800 hover:text-white"
                @click="emit('close')"
            >
                <X class="h-4 w-4" />
            </button>
        </div>
    </Transition>
</template>