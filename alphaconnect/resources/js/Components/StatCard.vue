<script setup>
import { computed } from 'vue';
import * as icons from 'lucide-vue-next';

const props = defineProps({
    title: String,
    value: [String, Number],
    subtitle: String,
    iconName: String,
    trend: String,
    trendType: {
        type: String,
        default: 'up', // 'up' | 'down' | 'neutral'
    },
});

const IconComponent = computed(() => {
    return icons[props.iconName] || icons.Activity;
});
</script>

<template>
    <div class="oled-card p-5 relative overflow-hidden group transition-all duration-200">
        <div class="flex items-center justify-between mb-3">
            <span class="text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
                {{ title }}
            </span>
            <div class="p-2 rounded-xl bg-[var(--surface-hover)] border border-[var(--border-card)] text-[var(--brand)] shadow-inner">
                <component :is="IconComponent" class="w-4 h-4" />
            </div>
        </div>

        <div class="flex items-baseline justify-between mt-1">
            <div class="stat-value font-mono-code text-[var(--text-main)] text-2xl font-extrabold">
                {{ value }}
            </div>
            <div v-if="trend" :class="[
                'text-xs font-semibold flex items-center gap-1 font-mono-code',
                trendType === 'up' ? 'text-emerald-400' : trendType === 'down' ? 'text-rose-400' : 'text-[var(--text-muted)]'
            ]">
                <span>{{ trend }}</span>
            </div>
        </div>

        <div v-if="subtitle" class="mt-2 text-xs text-[var(--text-muted)] flex items-center gap-1">
            <span>{{ subtitle }}</span>
        </div>
    </div>
</template>
