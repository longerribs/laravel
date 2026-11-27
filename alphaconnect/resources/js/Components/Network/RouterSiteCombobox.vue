<script setup>
import { computed } from 'vue';
import {
    ComboboxAnchor,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxInput,
    ComboboxItem,
    ComboboxItemIndicator,
    ComboboxRoot,
    ComboboxTrigger,
    ComboboxViewport,
} from 'reka-ui';
import { Check, ChevronsUpDown } from 'lucide-vue-next';

const props = defineProps({
    routers: {
        type: Array,
        default: () => [],
    },
    modelValue: {
        type: [String, Number],
        default: '',
    },
    placeholder: {
        type: String,
        default: 'Search routers...',
    },
});

const emit = defineEmits(['update:modelValue']);

const selectedRouter = computed(() =>
    props.routers.find((router) => String(router.id) === String(props.modelValue)),
);

const displayValue = (value) => {
    if (!value) return '';

    const router = props.routers.find((item) => String(item.id) === String(value));
    return router ? router.name : '';
};

const updateValue = (value) => {
    emit('update:modelValue', value || '');
};
</script>

<template>
    <ComboboxRoot
        :model-value="modelValue"
        class="relative w-full"
        @update:model-value="updateValue"
    >
        <ComboboxAnchor class="flex w-full items-center rounded-lg border border-[var(--border-card)] bg-[var(--input-bg)] focus-within:border-[var(--brand)] focus-within:ring-2 focus-within:ring-[var(--primary-glow)]">
            <ComboboxInput
                :display-value="displayValue"
                :placeholder="placeholder"
                aria-label="Search and select router"
                class="min-w-0 flex-1 bg-transparent px-3 py-2 text-xs text-[var(--text-main)] outline-none placeholder:text-[var(--text-muted)]"
            />
            <ComboboxTrigger
                aria-label="Open router search"
                class="px-3 text-[var(--text-muted)] transition-colors hover:text-[var(--text-main)]"
            >
                <ChevronsUpDown class="h-4 w-4" />
            </ComboboxTrigger>
        </ComboboxAnchor>

        <ComboboxContent class="absolute left-0 z-50 mt-2 w-full min-w-[220px] overflow-hidden rounded-lg border border-[var(--border-card)] bg-[var(--surface-card)] shadow-2xl">
            <ComboboxViewport class="max-h-60 p-1">
                <ComboboxEmpty class="px-3 py-2 text-xs text-[var(--text-muted)]">
                    No routers found.
                </ComboboxEmpty>

                <ComboboxItem
                    value=""
                    text-value="All routers"
                    class="flex cursor-pointer items-center rounded-md px-3 py-2 text-xs text-[var(--text-muted)] outline-none data-[highlighted]:bg-[var(--surface-hover)] data-[highlighted]:text-[var(--text-main)]"
                >
                    <ComboboxItemIndicator class="mr-2 w-4">
                        <Check v-if="!selectedRouter" class="h-3.5 w-3.5 text-[var(--brand)]" />
                    </ComboboxItemIndicator>
                    All routers
                </ComboboxItem>

                <ComboboxItem
                    v-for="router in routers"
                    :key="router.id"
                    :value="String(router.id)"
                    :text-value="`${router.name} ${router.management_ip || router.hostname || ''}`"
                    class="flex cursor-pointer items-center rounded-md px-3 py-2 text-xs text-[var(--text-main)] outline-none data-[highlighted]:bg-[var(--surface-hover)]"
                >
                    <ComboboxItemIndicator class="mr-2 w-4">
                        <Check v-if="String(modelValue) === String(router.id)" class="h-3.5 w-3.5 text-[var(--brand)]" />
                    </ComboboxItemIndicator>
                    <span class="min-w-0">
                        <span class="block truncate font-semibold">{{ router.name }}</span>
                        <span class="block truncate text-[10px] text-[var(--text-muted)]">
                            {{ router.management_ip || router.hostname || 'No endpoint configured' }}
                        </span>
                    </span>
                </ComboboxItem>
            </ComboboxViewport>
        </ComboboxContent>
    </ComboboxRoot>
</template>