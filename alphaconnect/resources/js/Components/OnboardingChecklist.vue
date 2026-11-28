<script setup>
import { ref, computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    CheckCircle2, Circle, ChevronDown, ChevronUp,
    HardDrive, Package, MessageSquare, CreditCard, Users,
    Sparkles, ArrowRight, X
} from 'lucide-vue-next';

const props = defineProps({
    state: {
        type: Object,
        default: () => ({
            has_router: false,
            has_plan: false,
            has_customer: false,
            has_voucher: false,
            has_settings: false,
            is_complete: false,
        }),
    },
});

const isDismissed = ref(false);
const isCollapsed = ref(false);

const steps = computed(() => [
    {
        id: 'router',
        title: 'Connect Gateway Router / NAS',
        desc: 'Register your MikroTik RouterOS device or FreeRADIUS NAS to authenticate sessions.',
        completed: Boolean(props.state?.has_router),
        actionText: props.state?.has_router ? 'View Routers' : 'Add Router',
        routeName: 'routers.index',
        icon: HardDrive,
    },
    {
        id: 'plan',
        title: 'Create Internet Packages',
        desc: 'Define PPPoE broadband rate limits and hotspot vouchers with custom validity.',
        completed: Boolean(props.state?.has_plan),
        actionText: props.state?.has_plan ? 'View Packages' : 'Create Package',
        routeName: 'packages.index',
        icon: Package,
    },
    {
        id: 'sms',
        title: 'Review SMS Gateway & Welcome Allowance',
        desc: '10 welcome units credited to your wallet. Configure automated expiry reminders.',
        completed: true, // Seeder guarantees 10 welcome units
        actionText: 'SMS Settings',
        routeName: 'outreach.settings',
        icon: MessageSquare,
    },
    {
        id: 'ai',
        title: 'ELARA AI Copilot & Free Tier Allowance',
        desc: '20 free welcome AI credits activated. Get instant answers on network config, tickets, and revenue.',
        completed: true, // Auto-provisioned during onboarding
        actionText: 'Open ELARA AI',
        routeName: 'ai.index',
        icon: Sparkles,
    },
    {
        id: 'billing',
        title: 'Set Up Payment Gateway',
        desc: 'Connect your M-Pesa Paybill or Till number to enable automated subscriber payments.',
        completed: Boolean(props.state?.has_settings),
        actionText: 'Configure M-Pesa',
        routeName: 'settings.index',
        icon: CreditCard,
    },
    {
        id: 'subscriber',
        title: 'Add First Subscriber or Generate Vouchers',
        desc: 'Onboard your first broadband customer or print a batch of captive portal vouchers.',
        completed: Boolean(props.state?.has_customer || props.state?.has_voucher),
        actionText: props.state?.has_customer ? 'View Directory' : 'Add Subscriber',
        routeName: 'subscribers.index',
        icon: Users,
    },
]);

const completedCount = computed(() => steps.value.filter(s => s.completed).length);
const totalCount = computed(() => steps.value.length);
const completionPercentage = computed(() => Math.round((completedCount.value / totalCount.value) * 100));
</script>

<template>
    <div
        v-if="!isDismissed && (!state?.is_complete || !isCollapsed)"
        class="mb-6 rounded-2xl border border-[var(--border-card)] p-5 backdrop-blur-xl transition-all duration-300 shadow-md"
        style="background-color: var(--surface-card);"
    >
        <!-- Header -->
        <div class="flex items-start sm:items-center justify-between gap-4 pb-4 border-b border-[var(--border-card)]">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-[var(--brand)] to-teal-800 text-white flex items-center justify-center shrink-0 shadow-sm shadow-[var(--brand)]/20">
                    <Sparkles class="w-5 h-5" />
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <span class="text-[10px] font-bold font-mono px-2 py-0.5 rounded-full bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30 uppercase tracking-widest">
                            Workspace Setup
                        </span>
                        <span class="text-xs font-semibold text-[var(--text-muted)]">
                            {{ completedCount }} of {{ totalCount }} Completed ({{ completionPercentage }}%)
                        </span>
                    </div>
                    <h2 class="text-base font-bold text-[var(--text-main)] font-space-grotesk mt-0.5">
                        ISP Quick-Launch Setup Guide
                    </h2>
                </div>
            </div>

            <div class="flex items-center gap-1.5 shrink-0">
                <button
                    type="button"
                    @click="isCollapsed = !isCollapsed"
                    class="p-1.5 rounded-lg border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)] transition-colors"
                    :title="isCollapsed ? 'Expand setup guide' : 'Collapse setup guide'"
                >
                    <ChevronDown v-if="isCollapsed" class="w-4 h-4" />
                    <ChevronUp v-else class="w-4 h-4" />
                </button>
                <button
                    v-if="state?.is_complete"
                    type="button"
                    @click="isDismissed = true"
                    class="p-1.5 rounded-lg border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)] transition-colors"
                    title="Dismiss guide"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>
        </div>

        <!-- Progress Bar -->
        <div class="w-full bg-[var(--surface-hover)] h-1.5 rounded-full mt-3 overflow-hidden">
            <div
                class="h-full bg-gradient-to-r from-[var(--brand)] to-emerald-500 rounded-full transition-all duration-500"
                :style="{ width: `${completionPercentage}%` }"
            ></div>
        </div>

        <!-- Steps Body -->
        <div v-show="!isCollapsed" class="mt-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
            <div
                v-for="step in steps"
                :key="step.id"
                class="flex flex-col justify-between p-3.5 rounded-xl border transition-all duration-200"
                :class="step.completed
                    ? 'border-emerald-500/20 bg-emerald-500/5'
                    : 'border-[var(--border-card)] bg-[var(--surface-hover)]/30 hover:border-[var(--brand)]/30'"
            >
                <div class="space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <component
                                :is="step.icon"
                                class="w-4 h-4"
                                :class="step.completed ? 'text-emerald-400' : 'text-[var(--brand)]'"
                            />
                            <h3 class="text-xs font-bold text-[var(--text-main)]">
                                {{ step.title }}
                            </h3>
                        </div>
                        <CheckCircle2 v-if="step.completed" class="w-4 h-4 text-emerald-400 shrink-0" />
                        <Circle v-else class="w-4 h-4 text-[var(--text-muted)] shrink-0 opacity-40" />
                    </div>

                    <p class="text-[11px] text-[var(--text-muted)] leading-relaxed">
                        {{ step.desc }}
                    </p>
                </div>

                <div class="mt-3 pt-2 border-t border-[var(--border-card)]/40 flex items-center justify-between">
                    <span
                        class="text-[10px] font-mono font-semibold uppercase tracking-wider"
                        :class="step.completed ? 'text-emerald-400' : 'text-amber-400'"
                    >
                        {{ step.completed ? 'Completed' : 'Pending' }}
                    </span>

                    <Link
                        :href="route(step.routeName)"
                        class="inline-flex items-center gap-1 text-xs font-bold transition-colors"
                        :class="step.completed
                            ? 'text-[var(--text-muted)] hover:text-[var(--text-main)]'
                            : 'text-[var(--brand)] hover:underline'"
                    >
                        <span>{{ step.actionText }}</span>
                        <ArrowRight class="w-3 h-3" />
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>

