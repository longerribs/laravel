<script setup>
import { ref, computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Package, CheckCircle2, ArrowRight, Loader2, Zap, ShieldCheck } from 'lucide-vue-next';
import Modal from '@/Components/Modal.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    subscriber: { type: Object, default: null },
    plans: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'success']);

const selectedPlanId = ref(null);
const applyMode = ref('immediate');

const form = useForm({
    plan_id: null,
    apply_mode: 'immediate',
});

const currentPlan = computed(() => {
    return props.subscriber?.plan || 
           props.subscriber?.active_subscription?.plan || 
           props.subscriber?.subscriptions?.[0]?.plan || 
           null;
});

const selectedPlan = computed(() => {
    return props.plans.find(p => p.id === selectedPlanId.value) || null;
});

const selectPlan = (planId) => {
    selectedPlanId.value = planId;
    form.plan_id = planId;
};

const submit = () => {
    if (!props.subscriber || !selectedPlanId.value) return;

    form.plan_id = selectedPlanId.value;
    form.apply_mode = applyMode.value;

    form.post(route('customers.change_package', props.subscriber.id), {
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
            <!-- Modal Header -->
            <div class="flex items-center justify-between pb-4 mb-4 border-b border-[var(--border-card)]">
                <div class="flex items-center gap-3">
                    <div class="p-2.5 rounded-xl bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30">
                        <Package class="w-5 h-5" />
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-[var(--text-main)]">Change Service Package</h3>
                        <p class="text-xs text-[var(--text-muted)]">
                            Upgrade or switch broadband package for 
                            <span class="text-[var(--brand)] font-bold font-mono-code">{{ subscriber?.account_number }}</span>
                            ({{ subscriber?.name }})
                        </p>
                    </div>
                </div>
            </div>

            <!-- Current vs Selected Comparison -->
            <div class="invoice-summary-box grid grid-cols-1 sm:grid-cols-2 gap-3 p-4 mb-5 rounded-xl text-xs">
                <div>
                    <div class="text-[11px] font-semibold text-[var(--text-muted)] uppercase tracking-wider">Current Package</div>
                    <div class="mt-1 font-bold text-[var(--text-main)] text-sm">
                        {{ currentPlan?.name || 'Standard Tier' }}
                    </div>
                    <div class="text-[var(--text-muted)] text-xs mt-0.5 font-mono-code">
                        Speed: {{ currentPlan?.speed_mbps || 15 }} Mbps • KES {{ Number(currentPlan?.price || 0).toLocaleString() }}
                    </div>
                </div>

                <div class="sm:border-l sm:border-[var(--border-card)] sm:pl-3">
                    <div class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">New Target Package</div>
                    <div v-if="selectedPlan" class="mt-1 font-bold text-emerald-600 dark:text-emerald-400 text-sm">
                        {{ selectedPlan.name }}
                    </div>
                    <div v-if="selectedPlan" class="text-emerald-600/80 dark:text-emerald-400/80 text-xs mt-0.5 font-mono-code">
                        Speed: {{ selectedPlan.speed_mbps }} Mbps • KES {{ Number(selectedPlan.price).toLocaleString() }}
                    </div>
                    <div v-else class="text-[var(--text-muted)] italic mt-1">
                        Select a package below...
                    </div>
                </div>
            </div>

            <!-- Available Packages Grid -->
            <div class="mb-5">
                <label class="block text-xs font-bold text-[var(--text-main)] uppercase tracking-wider mb-2">
                    Available Packages
                </label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 max-h-56 overflow-y-auto pr-1">
                    <div
                        v-for="p in plans"
                        :key="p.id"
                        @click="selectPlan(p.id)"
                        :class="[
                            'p-3 rounded-xl border cursor-pointer transition-all flex items-center justify-between',
                            selectedPlanId === p.id
                                ? 'bg-[var(--brand)]/15 border-[var(--brand)] text-[var(--text-main)] shadow-md ring-1 ring-[var(--brand)]'
                                : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:border-[var(--brand)]/60 hover:text-[var(--text-main)]'
                        ]"
                    >
                        <div>
                            <div class="font-bold text-xs">{{ p.name }}</div>
                            <div class="text-[11px] text-[var(--text-muted)] font-mono-code mt-0.5">
                                {{ p.speed_mbps }} Mbps • KES {{ Number(p.price).toLocaleString() }}
                            </div>
                        </div>
                        <div v-if="selectedPlanId === p.id" class="text-[var(--brand)]">
                            <CheckCircle2 class="w-4 h-4" />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Application Timing Mode -->
            <div class="mb-6">
                <label class="block text-xs font-bold text-[var(--text-main)] uppercase tracking-wider mb-2">
                    Activation Timing
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <label
                        :class="[
                            'p-3 rounded-xl border cursor-pointer flex items-center gap-2.5 transition-all text-xs',
                            applyMode === 'immediate'
                                ? 'bg-cyan-950/20 border-cyan-500 text-cyan-600 dark:text-cyan-300 ring-1 ring-cyan-500'
                                : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)]'
                        ]"
                    >
                        <input type="radio" v-model="applyMode" value="immediate" class="sr-only" />
                        <Zap class="w-4 h-4 text-cyan-500 shrink-0" />
                        <div>
                            <div class="font-bold text-[var(--text-main)]">Apply Immediately</div>
                            <div class="text-[10px] text-[var(--text-muted)]">Changes the speed limit immediately</div>
                        </div>
                    </label>

                    <label
                        :class="[
                            'p-3 rounded-xl border cursor-pointer flex items-center gap-2.5 transition-all text-xs',
                            applyMode === 'next_cycle'
                                ? 'bg-amber-950/20 border-amber-500 text-amber-600 dark:text-amber-300 ring-1 ring-amber-500'
                                : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)]'
                        ]"
                    >
                        <input type="radio" v-model="applyMode" value="next_cycle" class="sr-only" />
                        <ShieldCheck class="w-4 h-4 text-amber-500 shrink-0" />
                        <div>
                            <div class="font-bold text-[var(--text-main)]">Next Billing Cycle</div>
                            <div class="text-[10px] text-[var(--text-muted)]">Takes effect on next renewal</div>
                        </div>
                    </label>
                </div>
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
                    :disabled="form.processing || !selectedPlanId"
                    class="oled-btn-primary px-5 py-2 text-xs font-bold flex items-center gap-2"
                >
                    <Loader2 v-if="form.processing" class="w-4 h-4 animate-spin" />
                    <ArrowRight v-else class="w-4 h-4" />
                    <span>Apply Package Change</span>
                </button>
            </div>
        </div>
    </Modal>
</template>
