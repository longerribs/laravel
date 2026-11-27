<script setup>
import { Activity } from 'lucide-vue-next';

defineProps({
    showText: {
        type: Boolean,
        default: true,
    },
    subtitle: {
        type: String,
        default: 'ISP Workspace & Broadband Provisioning',
    },
});
</script>

<template>
    <div class="flex flex-col items-center gap-3 select-none">
        <div class="relative group">
            <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-[var(--brand)] via-amber-600 to-teal-800 flex items-center justify-center text-white shadow-xl shadow-[var(--brand)]/25 transition-transform duration-300 group-hover:scale-105">
                <Activity class="w-7 h-7 stroke-[2.5]" />
            </div>
            <div class="absolute -inset-1 rounded-2xl bg-gradient-to-r from-[var(--brand)] to-teal-500 opacity-20 blur group-hover:opacity-40 transition-opacity pointer-events-none"></div>
        </div>
        <div v-if="showText" class="text-center">
            <span class="block font-extrabold text-xl tracking-wider text-[var(--text-main)] uppercase font-space-grotesk">
                ALPHACONNECT
            </span>
            <span v-if="subtitle" class="block text-xs font-medium text-[var(--text-muted)] tracking-normal mt-0.5">
                {{ subtitle }}
            </span>
        </div>
    </div>
</template>
