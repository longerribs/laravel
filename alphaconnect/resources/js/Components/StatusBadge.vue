<script setup>
import { computed } from 'vue';

const props = defineProps({
    status: {
        type: String,
        required: true,
    },
});

const badgeClasses = computed(() => {
    switch (props.status?.toLowerCase()) {
        case 'active':
            return 'badge-active';
        case 'pending':
            return 'badge-pending';
        case 'suspended':
            return 'badge-suspended';
        case 'paid':
        case 'complete':
        case 'completed':
            return 'badge-paid';
        case 'failed':
            return 'badge-suspended';
        default:
            return 'badge-neutral';
    }
});

const formattedStatus = computed(() => {
    if (!props.status) return '';
    const s = props.status.toLowerCase();
    if (s === 'complete' || s === 'completed' || s === 'paid') return 'Completed';
    if (s === 'pending') return 'Pending';
    return props.status.charAt(0).toUpperCase() + props.status.slice(1);
});
</script>

<template>
    <span :class="['badge-saas inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold tracking-wide border', badgeClasses]">
        <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
        {{ formattedStatus }}
    </span>
</template>
