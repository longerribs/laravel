<script setup>
import { X } from 'lucide-vue-next';
import { ref, computed, watch, onBeforeUnmount } from 'vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: '',
    },
    subtitle: {
        type: String,
        default: '',
    },
    width: {
        type: String,
        default: '',
    },
    position: {
        type: String,
        default: 'right', // 'right' | 'left' | 'center'
    },
    size: {
        type: String,
        default: 'medium', // small | medium | large
    },
});

const emit = defineEmits(['close']);

const panelRef = ref(null);

const sizeToWidth = {
    small: 'max-w-sm',
    medium: 'max-w-md',
    large: 'max-w-lg',
};

const panelWidth = computed(() => {
    if (props.width) return props.width;
    return sizeToWidth[props.size] || sizeToWidth.medium;
});

const titleId = `sidepanel-title-${Math.random().toString(36).slice(2,8)}`;

function onKeydown(e) {
    if (e.key === 'Escape') emit('close');
}

watch(() => props.show, (val) => {
    if (val) {
        window.addEventListener('keydown', onKeydown);
        // focus the panel for better A11y
        setTimeout(() => panelRef.value && panelRef.value.focus(), 50);
    } else {
        window.removeEventListener('keydown', onKeydown);
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <Teleport to="body">
        <div :aria-hidden="!show" v-show="show" class="fixed inset-0 z-50 overflow-y-auto">
            <!-- Backdrop Overlay -->
            <div 
                @click="$emit('close')"
                class="fixed inset-0 bg-black/75 backdrop-blur-sm transition-opacity animate-in fade-in duration-200"
            ></div>

            <!-- CENTER MODAL POPUP MODE -->
            <div v-if="position === 'center'" class="fixed inset-0 z-50 flex items-center justify-center p-4 pointer-events-none">
                <div 
                    ref="panelRef"
                    role="dialog"
                    :aria-labelledby="titleId"
                    aria-modal="true"
                    tabindex="-1"
                    :class="[
                        'w-full oled-card oled-modal-surface rounded-2xl flex flex-col justify-between overflow-hidden pointer-events-auto transform transition-all animate-in zoom-in-95 fade-in duration-200 max-h-[90vh]',
                        panelWidth
                    ]"
                    :style="{ boxShadow: 'var(--shadow-modal)' }"
                >
                    <!-- Header -->
                        <div class="p-4 border-b flex items-start justify-between panel-chrome">
                        <div class="flex items-center gap-3">
                            <slot name="icon" />
                            <div>
                                <h3 :id="titleId" v-if="title" class="text-base font-bold text-[var(--text-main)] tracking-tight">
                                    {{ title }}
                                </h3>
                                <p v-if="subtitle" class="text-xs text-[var(--text-muted)] mt-0.5">
                                    {{ subtitle }}
                                </p>
                            </div>
                        </div>

                        <button 
                            @click="$emit('close')"
                            class="panel-close-btn"
                            title="Close Window"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <!-- Body -->
                    <div class="flex-1 overflow-y-auto p-4 space-y-5">
                        <keep-alive>
                            <slot />
                        </keep-alive>
                    </div>

                    <!-- Footer -->
                    <div v-if="$slots.footer" class="p-4 border-t panel-chrome">
                        <slot name="footer" />
                    </div>
                </div>
            </div>

                    <!-- LEFT OR RIGHT SLIDEOVER PANEL MODE -->
            <div v-else :class="['fixed inset-y-0 flex max-w-full z-50', position === 'right' ? 'right-0 pl-10' : 'left-0 pr-10']">
                <div 
                    ref="panelRef"
                    role="dialog"
                    :aria-labelledby="titleId"
                    aria-modal="true"
                    tabindex="-1"
                    :class="[
                        'w-screen oled-card oled-modal-surface border-y-0 rounded-none flex flex-col justify-between transform transition-transform duration-300 ease-in-out',
                        panelWidth,
                        position === 'right' ? 'animate-in slide-in-from-right' : 'animate-in slide-in-from-left'
                    ]"
                    :style="{ boxShadow: 'var(--shadow-modal)' }"
                >
                    <!-- Sidepanel Header -->
                    <div class="p-4 border-b flex items-start justify-between panel-chrome">
                        <div class="flex items-center gap-3">
                            <slot name="icon" />
                            <div>
                                <h3 :id="titleId" v-if="title" class="text-base font-bold text-[var(--text-main)] tracking-tight">
                                    {{ title }}
                                </h3>
                                <p v-if="subtitle" class="text-xs text-[var(--text-muted)] mt-0.5">
                                    {{ subtitle }}
                                </p>
                            </div>
                        </div>

                        <button 
                            @click="$emit('close')"
                            class="panel-close-btn"
                            title="Close Panel"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <!-- Sidepanel Body -->
                    <div class="flex-1 overflow-y-auto p-4 space-y-6">
                        <keep-alive>
                            <slot />
                        </keep-alive>
                    </div>

                    <!-- Sidepanel Footer -->
                    <div v-if="$slots.footer" class="p-4 border-t panel-chrome">
                        <slot name="footer" />
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
