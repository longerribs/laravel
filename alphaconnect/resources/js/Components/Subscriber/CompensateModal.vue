<script setup>
import { ref, computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Gift, Clock, Users, Search, CheckCircle2, AlertTriangle, Loader2, Check } from 'lucide-vue-next';
import Modal from '@/Components/Modal.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    selectedCustomerIds: { type: Array, default: () => [] },
    allCustomers: { type: Array, default: () => [] },
    counts: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['close', 'success']);

const localSelectedIds = ref([...props.selectedCustomerIds]);
const target = ref(props.selectedCustomerIds.length > 0 ? 'selected' : 'at_risk');
const selectedHours = ref(24);
const customHours = ref('');
const reason = ref('');
const userSearch = ref('');

watch(() => props.selectedCustomerIds, (newIds) => {
    localSelectedIds.value = [...newIds];
    if (newIds.length > 0) {
        target.value = 'selected';
    }
}, { immediate: true });

const form = useForm({
    target: 'at_risk',
    hours: 24,
    customer_ids: [],
    reason: '',
});

const presets = [
    { label: '+1 Hour', hours: 1 },
    { label: '+3 Hours', hours: 3 },
    { label: '+12 Hours', hours: 12 },
    { label: '+24 Hours (1 Day)', hours: 24 },
    { label: '+48 Hours (2 Days)', hours: 48 },
    { label: '+7 Days (1 Week)', hours: 168 },
    { label: 'Custom', hours: 'custom' },
];

const effectiveHours = computed(() => {
    if (selectedHours.value === 'custom') {
        return parseFloat(customHours.value) || 0;
    }
    return selectedHours.value;
});

const filteredUserList = computed(() => {
    if (!props.allCustomers) return [];
    if (!userSearch.value.trim()) return props.allCustomers;
    const q = userSearch.value.toLowerCase();
    return props.allCustomers.filter(c => 
        (c.name && c.name.toLowerCase().includes(q)) ||
        (c.account_number && c.account_number.toLowerCase().includes(q)) ||
        (c.phone && c.phone.includes(q))
    );
});

const toggleUserSelection = (id) => {
    const idx = localSelectedIds.value.indexOf(id);
    if (idx >= 0) {
        localSelectedIds.value.splice(idx, 1);
    } else {
        localSelectedIds.value.push(id);
    }
};

const targetCount = computed(() => {
    if (target.value === 'selected') return localSelectedIds.value.length;
    if (target.value === 'at_risk') return props.counts?.at_risk || 0;
    if (target.value === 'expiring_soon') return props.counts?.expiring_7_days || 0;
    if (target.value === 'hotspot') return props.counts?.hotspot || 0;
    if (target.value === 'pppoe') return props.counts?.pppoe || 0;
    if (target.value === 'all_active') return props.counts?.active || props.counts?.total || 0;
    return 0;
});

const submit = () => {
    form.target = target.value;
    form.hours = effectiveHours.value;
    form.customer_ids = localSelectedIds.value;
    form.reason = reason.value;

    form.post(route('customers.compensate'), {
        preserveScroll: true,
        onSuccess: () => {
            emit('success');
            emit('close');
        },
    });
};
</script>

<template>
    <Modal :show="show" max-width="xl" @close="$emit('close')">
        <div class="oled-modal-surface p-6 rounded-2xl">
            <!-- Header -->
            <div class="flex items-center justify-between pb-4 mb-4 border-b border-[var(--border-card)]">
                <div class="flex items-center gap-3">
                    <div class="p-2.5 rounded-xl bg-amber-500/15 text-amber-500 border border-amber-500/30">
                        <Gift class="w-5 h-5" />
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-[var(--text-main)]">Compensate Subscribers</h3>
                        <p class="text-xs text-[var(--text-muted)]">
                            Select subscribers or choose target groups to credit compensation service time.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Target Selection Filters -->
            <div class="mb-4">
                <label class="block text-xs font-bold text-[var(--text-main)] uppercase tracking-wider mb-2">
                    1. Choose Audience / Filter
                </label>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-xs">
                    <button
                        type="button"
                        @click="target = 'selected'"
                        :class="[
                            'p-2.5 rounded-xl border text-left transition-all',
                            target === 'selected'
                                ? 'bg-amber-950/20 border-amber-500 text-amber-600 dark:text-amber-300 shadow-sm ring-1 ring-amber-500'
                                : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'
                        ]"
                    >
                        <div class="font-bold">Selected Users</div>
                        <div class="text-[11px] font-mono-code text-[var(--text-muted)] mt-0.5">
                            {{ localSelectedIds.length }} selected
                        </div>
                    </button>

                    <button
                        type="button"
                        @click="target = 'at_risk'"
                        :class="[
                            'p-2.5 rounded-xl border text-left transition-all',
                            target === 'at_risk'
                                ? 'bg-amber-950/20 border-amber-500 text-amber-600 dark:text-amber-300 shadow-sm ring-1 ring-amber-500'
                                : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'
                        ]"
                    >
                        <div class="font-bold">At Risk</div>
                        <div class="text-[11px] font-mono-code text-[var(--text-muted)] mt-0.5">
                            {{ counts.at_risk || 0 }} users
                        </div>
                    </button>

                    <button
                        type="button"
                        @click="target = 'expiring_soon'"
                        :class="[
                            'p-2.5 rounded-xl border text-left transition-all',
                            target === 'expiring_soon'
                                ? 'bg-amber-950/20 border-amber-500 text-amber-600 dark:text-amber-300 shadow-sm ring-1 ring-amber-500'
                                : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'
                        ]"
                    >
                        <div class="font-bold">Expiring in 7d</div>
                        <div class="text-[11px] font-mono-code text-[var(--text-muted)] mt-0.5">
                            {{ counts.expiring_7_days || 0 }} users
                        </div>
                    </button>

                    <button
                        type="button"
                        @click="target = 'hotspot'"
                        :class="[
                            'p-2.5 rounded-xl border text-left transition-all',
                            target === 'hotspot'
                                ? 'bg-amber-950/20 border-amber-500 text-amber-600 dark:text-amber-300 shadow-sm ring-1 ring-amber-500'
                                : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'
                        ]"
                    >
                        <div class="font-bold">All Hotspot</div>
                        <div class="text-[11px] font-mono-code text-[var(--text-muted)] mt-0.5">
                            {{ counts.hotspot || 0 }} users
                        </div>
                    </button>

                    <button
                        type="button"
                        @click="target = 'pppoe'"
                        :class="[
                            'p-2.5 rounded-xl border text-left transition-all',
                            target === 'pppoe'
                                ? 'bg-amber-950/20 border-amber-500 text-amber-600 dark:text-amber-300 shadow-sm ring-1 ring-amber-500'
                                : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'
                        ]"
                    >
                        <div class="font-bold">All PPPoE</div>
                        <div class="text-[11px] font-mono-code text-[var(--text-muted)] mt-0.5">
                            {{ counts.pppoe || 0 }} users
                        </div>
                    </button>

                    <button
                        type="button"
                        @click="target = 'all_active'"
                        :class="[
                            'p-2.5 rounded-xl border text-left transition-all',
                            target === 'all_active'
                                ? 'bg-amber-950/20 border-amber-500 text-amber-600 dark:text-amber-300 shadow-sm ring-1 ring-amber-500'
                                : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'
                        ]"
                    >
                        <div class="font-bold">All Active</div>
                        <div class="text-[11px] font-mono-code text-[var(--text-muted)] mt-0.5">
                            {{ counts.active || counts.total || 0 }} users
                        </div>
                    </button>
                </div>
            </div>

            <!-- User Selector Table (Shown if target is 'selected') -->
            <div v-if="target === 'selected'" class="mb-4">
                <div class="flex items-center justify-between mb-1.5">
                    <label class="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider">
                        Select / Unselect Subscribers
                    </label>
                    <span class="text-[11px] text-cyan-600 dark:text-cyan-400 font-mono-code font-bold">
                        {{ localSelectedIds.length }} selected
                    </span>
                </div>

                <div class="relative mb-2">
                    <Search class="w-3.5 h-3.5 text-[var(--text-muted)] absolute left-3 top-2.5" />
                    <input
                        v-model="userSearch"
                        type="text"
                        placeholder="Filter by subscriber name, phone or account number..."
                        class="oled-input w-full pl-9 pr-3 py-1.5 text-xs bg-[var(--surface-card)] rounded-lg"
                    />
                </div>

                <div class="max-h-40 overflow-y-auto rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] divide-y divide-[var(--border-card)] text-xs">
                    <div
                        v-for="c in filteredUserList"
                        :key="c.id"
                        @click="toggleUserSelection(c.id)"
                        class="p-2.5 flex items-center justify-between hover:bg-[var(--surface-card)] cursor-pointer transition-colors"
                    >
                        <div class="flex items-center gap-2.5">
                            <input
                                type="checkbox"
                                :checked="localSelectedIds.includes(c.id)"
                                class="rounded border-[var(--border-card)] bg-[var(--surface-card)] text-[var(--brand)] focus:ring-[var(--brand)]/30 w-3.5 h-3.5"
                                @click.stop="toggleUserSelection(c.id)"
                            />
                            <div>
                                <div class="font-bold text-[var(--text-main)] text-xs">{{ c.name }}</div>
                                <div class="text-[10px] text-[var(--text-muted)] font-mono-code">
                                    {{ c.account_number }} • {{ c.phone || 'No phone' }}
                                </div>
                            </div>
                        </div>
                        <span 
                            :class="[
                                'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase font-mono-code',
                                c.connection_type === 'hotspot' ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400' : 'bg-cyan-500/15 text-cyan-600 dark:text-cyan-400'
                            ]"
                        >
                            {{ c.connection_type || 'pppoe' }}
                        </span>
                    </div>

                    <div v-if="filteredUserList.length === 0" class="py-6 text-center text-[var(--text-muted)] text-xs">
                        No subscribers matching search.
                    </div>
                </div>
            </div>

            <!-- Hours Presets -->
            <div class="mb-4">
                <label class="block text-xs font-bold text-[var(--text-main)] uppercase tracking-wider mb-2">
                    2. Select Duration to Credit
                </label>
                <div class="grid grid-cols-3 sm:grid-cols-4 gap-2">
                    <button
                        v-for="p in presets"
                        :key="p.label"
                        type="button"
                        @click="selectedHours = p.hours"
                        :class="[
                            'p-2 rounded-xl border text-xs font-bold font-mono-code transition-all text-center',
                            selectedHours === p.hours
                                ? 'bg-emerald-950/20 border-emerald-500 text-emerald-600 dark:text-emerald-300 shadow-sm ring-1 ring-emerald-500'
                                : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'
                        ]"
                    >
                        {{ p.label }}
                    </button>
                </div>
            </div>

            <!-- Custom Hours Input -->
            <div v-if="selectedHours === 'custom'" class="mb-4">
                <label class="block text-xs font-bold text-[var(--text-main)] mb-1">Custom Hours</label>
                <input
                    v-model="customHours"
                    type="number"
                    min="0.5"
                    step="0.5"
                    placeholder="e.g. 72"
                    class="oled-input w-full px-3.5 py-2 text-xs font-mono-code"
                />
            </div>

            <!-- Reason -->
            <div class="mb-6">
                <label class="block text-xs font-bold text-[var(--text-main)] mb-1">Reason / Operator Memo</label>
                <input
                    v-model="reason"
                    type="text"
                    placeholder="e.g. Network maintenance compensation / Goodwill promo"
                    class="oled-input w-full px-3.5 py-2 text-xs"
                />
            </div>

            <!-- Footer -->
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
                    :disabled="form.processing || effectiveHours <= 0 || targetCount <= 0"
                    class="oled-btn-primary px-5 py-2 text-xs font-bold flex items-center gap-2"
                >
                    <Loader2 v-if="form.processing" class="w-4 h-4 animate-spin" />
                    <Gift v-else class="w-4 h-4" />
                    <span>Credit {{ effectiveHours }}h to {{ targetCount }} User(s)</span>
                </button>
            </div>
        </div>
    </Modal>
</template>
