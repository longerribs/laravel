<script setup>
import { ref, onMounted } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { AlertTriangle, CheckCircle2, Loader2, RotateCw, X } from 'lucide-vue-next';

const props = defineProps({
    status: {
        type: Object,
        default: null,
    },
});

const isDismissed = ref(false);

onMounted(() => {
    if (props.status?.status === 'ready') {
        const key = 'alpha_onboarding_ready_dismissed';
        if (localStorage.getItem(key) === 'true') {
            isDismissed.value = true;
        } else {
            // Auto-dismiss the completed banner after 6 seconds to eliminate dashboard clutter
            setTimeout(() => {
                isDismissed.value = true;
                localStorage.setItem(key, 'true');
            }, 6000);
        }
    }
});

const dismiss = () => {
    isDismissed.value = true;
    localStorage.setItem('alpha_onboarding_ready_dismissed', 'true');
};

const form = useForm({});
const stageLabels = {
    domain: 'Subdomain and tenant routing',
    workspace: 'Workspace and preview portal',
    sms: 'SMS wallet and settings',
    license: 'Evaluation license',
    ai: 'ELARA AI welcome credits',
};

const retry = () => {
    form.post(route('tenant.onboarding.retry'), { preserveScroll: true });
};
</script>

<template>
    <section
        v-if="status && (!isDismissed || status.status !== 'ready')"
        class="mb-6 border-l-4 px-4 py-3 sm:px-5 bg-[var(--surface-card)] border-[var(--border-card)] rounded-r-xl shadow-sm transition-all duration-300 relative group"
        :class="{
            'border-l-emerald-500 bg-emerald-500/5': status.status === 'ready',
            'border-l-amber-500 bg-amber-500/5': status.status === 'provisioning',
            'border-l-rose-500 bg-rose-500/5': status.status === 'failed',
            'border-l-slate-400': status.status === 'pending',
        }"
        aria-live="polite"
    >
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between pr-8">
            <div class="flex items-start gap-3">
                <CheckCircle2 v-if="status.status === 'ready'" class="mt-0.5 h-5 w-5 shrink-0 text-emerald-500" />
                <Loader2 v-else-if="status.status === 'provisioning'" class="mt-0.5 h-5 w-5 shrink-0 animate-spin text-amber-500" />
                <AlertTriangle v-else class="mt-0.5 h-5 w-5 shrink-0 text-rose-500" />
                <div>
                    <h2 class="text-sm font-bold text-[var(--text-main)]">
                        {{ status.status === 'ready' ? 'Workspace setup complete' : status.status === 'provisioning' ? 'Workspace setup in progress' : 'Workspace setup needs attention' }}
                    </h2>
                    <p v-if="status.status === 'provisioning'" class="mt-1 text-xs text-[var(--text-muted)]">
                        Current step: {{ stageLabels[status.current_stage] || 'Preparing tenant workspace' }}.
                    </p>
                    <p v-else-if="status.status === 'failed'" class="mt-1 text-xs text-[var(--text-muted)]">
                        {{ status.failure_message || 'Setup could not finish. Please retry setup.' }}
                    </p>
                    <p v-else-if="status.status === 'ready'" class="mt-1 text-xs text-[var(--text-muted)]">
                        {{ (status.completed_steps || []).map((step) => stageLabels[step] || step).join(' · ') }}
                    </p>
                    <p v-if="status.welcome_sms_error" class="mt-2 text-xs text-amber-600 dark:text-amber-400">
                        {{ status.welcome_sms_error }}
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <button
                    v-if="status.can_retry"
                    type="button"
                    :disabled="form.processing"
                    class="oled-btn-secondary inline-flex items-center justify-center gap-2 px-3 py-2 text-xs font-semibold disabled:cursor-not-allowed disabled:opacity-60"
                    @click="retry"
                >
                    <RotateCw v-if="!form.processing" class="h-4 w-4" />
                    <Loader2 v-else class="h-4 w-4 animate-spin" />
                    <span>{{ form.processing ? 'Retrying setup' : 'Retry setup' }}</span>
                </button>
            </div>
        </div>

        <!-- One-click Dismiss Button -->
        <button
            v-if="status.status === 'ready' || !status.can_retry"
            type="button"
            @click="dismiss"
            class="absolute top-3 right-3 p-1.5 rounded-lg text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)] focus:outline-none transition-colors"
            title="Dismiss notice"
            aria-label="Dismiss notice"
        >
            <X class="w-4 h-4" />
        </button>

        <ul v-if="status.status !== 'ready' && status.completed_steps?.length" class="mt-3 flex flex-wrap gap-x-4 gap-y-1 pl-8 text-xs text-[var(--text-muted)]">
            <li v-for="step in status.completed_steps" :key="step" class="inline-flex items-center gap-1.5">
                <CheckCircle2 class="h-3.5 w-3.5 text-emerald-500" />
                {{ stageLabels[step] || step }}
            </li>
        </ul>
    </section>
</template>
