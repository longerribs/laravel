<script setup>
import { ref, computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Clock, PlusCircle, CheckCircle2, AlertCircle, Loader2 } from 'lucide-vue-next';
import Modal from '@/Components/Modal.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    subscriber: { type: Object, default: null },
});

const emit = defineEmits(['close', 'success']);

const selectedPreset = ref(24); // default 24 hours (1 day)
const customHours = ref('');
const reason = ref('');

const form = useForm({
    hours: 24,
    reason: '',
});

const presets = [
    { label: '+1 Hour', hours: 1, desc: 'Quick extension' },
    { label: '+3 Hours', hours: 3, desc: 'Temporary access' },
    { label: '+12 Hours', hours: 12, desc: 'Half-day pass' },
    { label: '+24 Hours', hours: 24, desc: '1 Day extension' },
    { label: '+7 Days', hours: 168, desc: '1 Week extension' },
    { label: '+30 Days', hours: 720, desc: '1 Month extension' },
    { label: 'Custom', hours: 'custom', desc: 'Specify hours/days' },
];

const effectiveHours = computed(() => {
    if (selectedPreset.value === 'custom') {
        return parseFloat(customHours.value) || 0;
    }
    return selectedPreset.value;
});

const currentExpiry = computed(() => {
    const sub = props.subscriber?.active_subscription || props.subscriber?.subscriptions?.[0];
    if (sub && sub.expires_at) {
        return new Date(sub.expires_at);
    }
    return new Date();
});

const newCalculatedExpiry = computed(() => {
    const base = currentExpiry.value > new Date() ? new Date(currentExpiry.value) : new Date();
    const futureMs = base.getTime() + (effectiveHours.value * 3600 * 1000);
    return new Date(futureMs);
});

const formatDate = (date) => {
    if (!date) return '—';
    return new Date(date).toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const selectPreset = (presetHours) => {
    selectedPreset.value = presetHours;
    if (presetHours !== 'custom') {
        form.hours = presetHours;
    }
};

const submit = () => {
    if (!props.subscriber) return;
    
    form.hours = effectiveHours.value;
    form.reason = reason.value;

    form.post(route('customers.extend', props.subscriber.id), {
        preserveScroll: true,
        onSuccess: () => {
            emit('success');
            emit('close');
            form.reset();
            reason.value = '';
            customHours.value = '';
        },
    });
};
</script>

<template>
    <Modal :show="show" max-width="lg" @close="$emit('close')">
        <div class="oled-modal-surface p-6 rounded-2xl">
            <!-- Modal Header -->
            <div class="flex items-center justify-between pb-4 mb-4 border-b border-[var(--border-card)]">
                <div class="flex items-center gap-3">
                    <div class="p-2.5 rounded-xl bg-cyan-500/15 text-cyan-500 border border-cyan-500/30">
                        <Clock class="w-5 h-5" />
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-[var(--text-main)]">Extend Access Validity</h3>
                        <p class="text-xs text-[var(--text-muted)]">
                            Add connection time to subscriber 
                            <span class="text-cyan-600 dark:text-cyan-400 font-bold font-mono-code">{{ subscriber?.account_number }}</span> 
                            ({{ subscriber?.name }})
                        </p>
                    </div>
                </div>
            </div>

            <!-- Current vs New Expiry Preview Box -->
            <div class="invoice-summary-box grid grid-cols-2 gap-3 p-3.5 mb-5 rounded-xl text-xs">
                <div>
                    <div class="text-[11px] font-semibold text-[var(--text-muted)] uppercase tracking-wider">Current Expiry</div>
                    <div class="mt-1 font-mono-code font-bold text-[var(--text-main)]">
                        {{ formatDate(currentExpiry) }}
                    </div>
                </div>
                <div class="border-l border-[var(--border-card)] pl-3">
                    <div class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">New Projected Expiry</div>
                    <div class="mt-1 font-mono-code font-bold text-emerald-600 dark:text-emerald-400">
                        {{ formatDate(newCalculatedExpiry) }}
                    </div>
                </div>
            </div>

            <!-- Preset Selection Grid -->
            <div class="mb-4">
                <label class="block text-xs font-bold text-[var(--text-main)] uppercase tracking-wider mb-2">
                    Choose Duration to Add
                </label>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                    <button
                        v-for="p in presets"
                        :key="p.label"
                        type="button"
                        @click="selectPreset(p.hours)"
                        :class="[
                            'p-2.5 rounded-xl text-left border transition-all flex flex-col justify-between',
                            selectedPreset === p.hours
                                ? 'bg-cyan-950/20 border-cyan-500 text-cyan-600 dark:text-cyan-300 shadow-md ring-1 ring-cyan-500'
                                : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:border-[var(--brand)]/60 hover:text-[var(--text-main)]'
                        ]"
                    >
                        <span class="font-bold text-xs font-mono-code">{{ p.label }}</span>
                        <span class="text-[10px] opacity-75 mt-0.5">{{ p.desc }}</span>
                    </button>
                </div>
            </div>

            <!-- Custom Hours Input (if selected) -->
            <div v-if="selectedPreset === 'custom'" class="mb-4">
                <label class="block text-xs font-bold text-[var(--text-main)] mb-1.5">
                    Custom Duration (in Hours)
                </label>
                <div class="relative">
                    <input
                        v-model="customHours"
                        type="number"
                        min="0.5"
                        step="0.5"
                        placeholder="e.g. 48 for 2 days"
                        class="oled-input w-full px-3.5 py-2 text-xs font-mono-code"
                        required
                    />
                    <span class="absolute right-3.5 top-2 text-xs text-[var(--text-muted)]">hours</span>
                </div>
            </div>

            <!-- Reason / Memo -->
            <div class="mb-6">
                <label class="block text-xs font-bold text-[var(--text-main)] mb-1.5">
                    Operator Note / Reason (Optional)
                </label>
                <input
                    v-model="reason"
                    type="text"
                    placeholder="e.g. Payment verified via cash / Network outage compensation"
                    class="oled-input w-full px-3.5 py-2 text-xs"
                />
            </div>

            <!-- Modal Footer -->
            <div class="flex items-center justify-end gap-3 pt-4 border-t border-[var(--border-card)]">
                <button
                    type="button"
                    @click="$emit('close')"
                    class="px-4 py-2 text-xs font-semibold text-[var(--text-muted)] hover:text-[var(--text-main)] rounded-lg transition-colors"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    @click="submit"
                    :disabled="form.processing || effectiveHours <= 0"
                    class="oled-btn-primary px-5 py-2 text-xs font-bold flex items-center gap-2"
                >
                    <Loader2 v-if="form.processing" class="w-4 h-4 animate-spin" />
                    <PlusCircle v-else class="w-4 h-4" />
                    <span>Confirm & Extend (+{{ effectiveHours }}h)</span>
                </button>
            </div>
        </div>
    </Modal>
</template>
