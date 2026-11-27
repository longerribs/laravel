<script setup>
defineProps({
    value: {
        type: String,
    },
});
</script>

<template>
    <label class="block text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)] mb-1.5 select-none">
        <span v-if="value">{{ value }}</span>
        <span v-else><slot /></span>
    </label>
</template>
