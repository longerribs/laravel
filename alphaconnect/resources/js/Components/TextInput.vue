<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({
    type: String,
    required: true,
});

defineProps({
    hasLeadingIcon: {
        type: Boolean,
        default: false,
    },
    hasTrailingIcon: {
        type: Boolean,
        default: false,
    },
});

const input = ref(null);

onMounted(() => {
    if (input.value && input.value.hasAttribute('autofocus')) {
        input.value.focus();
    }
});

defineExpose({ focus: () => input.value && input.value.focus() });
</script>

<template>
    <input
        class="form-control-saas rounded-md shadow-sm focus:ring-2 focus:ring-opacity-20"
        :class="{
            'has-leading-icon': hasLeadingIcon,
            'has-trailing-icon': hasTrailingIcon,
        }"
        v-model="model"
        ref="input"
    />
</template>
