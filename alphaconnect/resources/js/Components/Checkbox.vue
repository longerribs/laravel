<script setup>
import { computed } from 'vue';

const emit = defineEmits(['update:checked']);

const props = defineProps({
    checked: {
        type: [Array, Boolean],
        required: true,
    },
    value: {
        default: null,
    },
});

const proxyChecked = computed({
    get() {
        return props.checked;
    },

    set(val) {
        emit('update:checked', val);
    },
});
</script>

<template>
    <input
        type="checkbox"
        :value="value"
        v-model="proxyChecked"
        class="rounded border border-[var(--border-card)] bg-[var(--input-bg)] text-[var(--brand)] shadow-sm focus:ring-2 focus:ring-[var(--brand)]/30 focus:ring-offset-0 cursor-pointer transition-colors"
        style="accent-color: var(--brand);"
    />
</template>
