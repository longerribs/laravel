<script setup>
import { ref, computed, onUnmounted } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import {
    Building2, User, Mail, Phone, Lock, Eye, EyeOff,
    CheckCircle2, Loader2, AlertTriangle, RefreshCw, ShieldAlert,
    Sparkles, ArrowRight, ArrowLeft, Clock, Check
} from 'lucide-vue-next';

const props = defineProps({
    registrationRoute: {
        type: String,
        default: 'register',
    },
    tenantBaseDomain: {
        type: String,
        default: 'alphaconnect.co.ke',
    },
});

const showPassword = ref(false);
const showPasswordConfirmation = ref(false);

// Multi-stage backend telemetry state
const provisioningActive = ref(false);
const provisioningFailed = ref(false);
const failureMessage = ref('');
const isRetrying = ref(false);
let pollingInterval = null;

const liveStages = ref([
    {
        key: 'identity',
        title: 'Tenant & Account Identity',
        desc: 'Creating isolated tenant workspace and admin account',
        status: 'completed',
    },
    {
        key: 'domain',
        title: 'Subdomain & Tenant Routing',
        desc: 'Binding dedicated ISP subdomain and tenant resolver cache',
        status: 'pending',
    },
    {
        key: 'workspace',
        title: 'Starter Network Workspace',
        desc: 'Deploying default Hotspot & PPPoE packages and preview portal',
        status: 'pending',
    },
    {
        key: 'sms',
        title: 'SMS Allowance Ledger',
        desc: 'Allocating 10 welcome SMS credits to your wallet',
        status: 'pending',
    },
    {
        key: 'license',
        title: 'Evaluation Trial License',
        desc: 'Activating your 14-day full feature trial license',
        status: 'pending',
    },
    {
        key: 'ai',
        title: 'ELARA AI Welcome Tier',
        desc: 'Seeding 20 free welcome AI credits & safety budget ceiling',
        status: 'pending',
    },
]);

const form = useForm({
    business_name: '',
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    hp_company_website: '', // Hidden honeypot
});

// Real-time tenant slug preview
const tenantSlug = computed(() => {
    if (!form.business_name) return 'isp-preview';
    return form.business_name
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '') || 'isp-preview';
});

// Password strength calculation & rules checklist
const hasMinLength = computed(() => (form.password || '').length >= 8);
const hasUppercase = computed(() => /[A-Z]/.test(form.password || ''));
const hasNumber = computed(() => /[0-9]/.test(form.password || ''));
const hasSymbol = computed(() => /[^A-Za-z0-9]/.test(form.password || ''));

const passwordStrength = computed(() => {
    let score = 0;
    if (hasMinLength.value) score++;
    if (hasUppercase.value) score++;
    if (hasNumber.value) score++;
    if (hasSymbol.value) score++;
    return score;
});

const passwordStrengthLabel = computed(() => {
    switch (passwordStrength.value) {
        case 0:
        case 1:
            return { text: 'Weak', color: 'text-rose-500', bar: 'bg-rose-500', width: 'w-1/4' };
        case 2:
            return { text: 'Fair', color: 'text-amber-500', bar: 'bg-amber-500', width: 'w-2/4' };
        case 3:
            return { text: 'Good', color: 'text-blue-500', bar: 'bg-blue-500', width: 'w-3/4' };
        case 4:
            return { text: 'Strong', color: 'text-emerald-500', bar: 'bg-emerald-500', width: 'w-full' };
        default:
            return { text: '', color: '', bar: '', width: 'w-0' };
    }
});

const stopPolling = () => {
    if (pollingInterval) {
        clearInterval(pollingInterval);
        pollingInterval = null;
    }
};

const pollOnboardingStatus = async () => {
    try {
        const response = await fetch('/onboarding/status', {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (response.ok) {
            const data = await response.json();
            if (data.stages && Array.isArray(data.stages)) {
                liveStages.value = data.stages;
            }

            if (data.status === 'ready' || data.is_ready) {
                stopPolling();
                setTimeout(() => {
                    if (data.portal_url && data.portal_url.startsWith('http')) {
                        const targetUrl = new URL(data.portal_url);
                        if (targetUrl.host !== window.location.host) {
                            window.location.assign(data.portal_url);
                            return;
                        }
                    }
                    router.visit(route('dashboard'));
                }, 800);
            } else if (data.status === 'failed') {
                stopPolling();
                provisioningFailed.value = true;
                failureMessage.value = data.failure_message || 'Setup encountered an unexpected error. Please retry.';
            }
        }
    } catch (e) {
        // Network blip during polling - continue polling without crashing
        console.warn('Onboarding status polling network blip, retrying...', e);
    }
};

const startPolling = () => {
    stopPolling();
    // Poll immediately, then at 800ms intervals
    pollOnboardingStatus();
    pollingInterval = setInterval(pollOnboardingStatus, 800);
};

const retryProvisioning = async () => {
    isRetrying.value = true;
    provisioningFailed.value = false;
    failureMessage.value = '';

    try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        const response = await fetch('/onboarding/provisioning/retry', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken || '',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (response.ok) {
            startPolling();
        } else {
            const data = await response.json().catch(() => ({}));
            provisioningFailed.value = true;
            failureMessage.value = data.failure_message || 'Retry attempt failed. Please contact support.';
        }
    } catch (e) {
        provisioningFailed.value = true;
        failureMessage.value = 'Network error while attempting retry. Check your internet connection.';
    } finally {
        isRetrying.value = false;
    }
};

const submit = () => {
    if (form.processing) return;
    provisioningActive.value = true;
    provisioningFailed.value = false;
    failureMessage.value = '';

    form.post(route(props.registrationRoute), {
        onSuccess: () => {
            // User registered and authenticated; poll live status
            startPolling();
        },
        onError: () => {
            provisioningActive.value = false;
        },
        onFinish: () => {
            if (Object.keys(form.errors).length > 0) {
                provisioningActive.value = false;
            }
        },
    });
};

onUnmounted(() => {
    stopPolling();
});
</script>

<template>
    <GuestLayout maxWidth="xl" subtitle="Multi-Tenant ISP Workspace Provisioning">
        <Head title="Create your ISP workspace — ALPHACONNECT" />

        <div class="mb-6 text-center">
            <h1 class="text-xl sm:text-2xl font-extrabold text-[var(--text-main)] font-space-grotesk tracking-tight">
                Launch Your ISP Workspace
            </h1>
            <p class="text-xs sm:text-sm text-[var(--text-muted)] mt-1.5 max-w-md mx-auto">
                Set up automated subscriber billing, MikroTik gateway synchronization, captive portals, and M-Pesa integration.
            </p>
        </div>

        <!-- Validation Errors Summary Alert Banner -->
        <div
            v-if="Object.keys(form.errors).length > 0 && !provisioningActive"
            class="mb-6 p-4 rounded-xl bg-rose-500/15 border border-rose-500/30 text-rose-300 text-xs space-y-1.5"
        >
            <div class="flex items-center gap-2 font-bold text-rose-400">
                <ShieldAlert class="w-4 h-4 shrink-0" />
                <span>Please correct the errors below to continue:</span>
            </div>
            <ul class="list-disc list-inside space-y-0.5 pl-1 text-[11px] text-rose-300/90">
                <li v-for="(errMsg, errField) in form.errors" :key="errField">
                    {{ errMsg }}
                </li>
            </ul>
        </div>

        <!-- Provisioning Live Stepper Overlay -->
        <div v-if="provisioningActive" class="py-6 px-4 text-center">
            <div
                v-if="!provisioningFailed"
                class="inline-flex p-4 rounded-2xl bg-[var(--brand)]/15 border border-[var(--brand)]/30 text-[var(--brand)] mb-5 shadow-lg shadow-[var(--brand)]/20 animate-pulse"
            >
                <Loader2 class="w-8 h-8 animate-spin" />
            </div>
            <div
                v-else
                class="inline-flex p-4 rounded-2xl bg-rose-500/15 border border-rose-500/30 text-rose-400 mb-5 shadow-lg shadow-rose-500/20"
            >
                <AlertTriangle class="w-8 h-8" />
            </div>

            <h2 class="text-lg font-bold text-[var(--text-main)] font-space-grotesk">
                {{ provisioningFailed ? 'Provisioning Paused' : 'Provisioning Your ISP Workspace...' }}
            </h2>
            <p class="text-xs text-[var(--text-muted)] mt-1 max-w-sm mx-auto">
                {{ provisioningFailed ? failureMessage : 'Connecting database partitions, initializing starter packages, and activating your license.' }}
            </p>

            <!-- Dynamic Live Stages Telemetry -->
            <div class="mt-6 space-y-3 max-w-md mx-auto text-left">
                <div
                    v-for="(stage, idx) in liveStages"
                    :key="idx"
                    class="flex items-center gap-3 p-3 rounded-xl border text-xs transition-all duration-300"
                    :class="[
                        stage.status === 'completed'
                            ? 'border-emerald-500/30 bg-emerald-500/10'
                            : stage.status === 'in_progress'
                            ? 'border-[var(--brand)]/40 bg-[var(--brand)]/10 shadow-sm'
                            : stage.status === 'failed'
                            ? 'border-rose-500/40 bg-rose-500/10'
                            : 'border-[var(--border-card)] bg-[var(--surface-hover)]/30 opacity-70'
                    ]"
                >
                    <div
                        class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0"
                        :class="[
                            stage.status === 'completed'
                                ? 'bg-emerald-500/20 text-emerald-400'
                                : stage.status === 'in_progress'
                                ? 'bg-[var(--brand)]/20 text-[var(--brand)]'
                                : stage.status === 'failed'
                                ? 'bg-rose-500/20 text-rose-400'
                                : 'bg-[var(--surface-hover)] text-[var(--text-muted)]'
                        ]"
                    >
                        <CheckCircle2 v-if="stage.status === 'completed'" class="w-4 h-4" />
                        <Loader2 v-else-if="stage.status === 'in_progress'" class="w-4 h-4 animate-spin" />
                        <AlertTriangle v-else-if="stage.status === 'failed'" class="w-4 h-4" />
                        <Clock v-else class="w-3.5 h-3.5" />
                    </div>

                    <div class="flex-1 min-w-0">
                        <div class="font-semibold text-[var(--text-main)] truncate flex items-center justify-between">
                            <span>{{ stage.title }}</span>
                            <span
                                v-if="stage.status === 'completed'"
                                class="text-[10px] font-mono uppercase text-emerald-400"
                            >Done</span>
                            <span
                                v-else-if="stage.status === 'in_progress'"
                                class="text-[10px] font-mono uppercase text-[var(--brand)] animate-pulse"
                            >Active...</span>
                            <span
                                v-else-if="stage.status === 'failed'"
                                class="text-[10px] font-mono uppercase text-rose-400"
                            >Failed</span>
                        </div>
                        <div class="text-[11px] text-[var(--text-muted)] truncate">{{ stage.desc }}</div>
                    </div>
                </div>
            </div>

            <!-- Retry Controls on Failure -->
            <div v-if="provisioningFailed" class="mt-6 flex flex-col sm:flex-row items-center justify-center gap-3">
                <PrimaryButton
                    @click="retryProvisioning"
                    :disabled="isRetrying"
                    class="w-full sm:w-auto flex items-center justify-center gap-2 px-6 py-2.5"
                >
                    <Loader2 v-if="isRetrying" class="w-4 h-4 animate-spin" />
                    <RefreshCw v-else class="w-4 h-4" />
                    <span>Retry Provisioning</span>
                </PrimaryButton>

                <button
                    type="button"
                    @click="provisioningActive = false; provisioningFailed = false;"
                    class="text-xs text-[var(--text-muted)] hover:text-[var(--text-main)] underline underline-offset-4 focus:outline-none"
                >
                    Return to Form
                </button>
            </div>

            <div v-else class="mt-6 text-[11px] text-[var(--text-muted)] font-mono animate-pulse">
                Please wait, do not close or refresh this window...
            </div>
        </div>

        <!-- Registration Form -->
        <form v-else @submit.prevent="submit" class="space-y-5">
            <!-- Hidden Honeypot Anti-Bot Trap -->
            <input
                type="text"
                name="hp_company_website"
                v-model="form.hp_company_website"
                tabindex="-1"
                autocomplete="off"
                aria-hidden="true"
                style="display:none!important;position:absolute;left:-9999px;opacity:0;pointer-events:none;"
            />

            <!-- Organization Section -->
            <div class="p-4 rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)]/30 space-y-4">
                <div class="flex items-center gap-2 pb-2 border-b border-[var(--border-card)] text-xs font-bold uppercase tracking-wider text-[var(--brand)]">
                    <Building2 class="w-4 h-4" />
                    <span>Business & Network Identity</span>
                </div>

                <div>
                    <InputLabel for="business_name" value="ISP or Organization Name" />
                    <div class="relative">
                        <TextInput
                            id="business_name"
                            type="text"
                            class="block w-full"
                            :hasLeadingIcon="true"
                            v-model="form.business_name"
                            required
                            autofocus
                            autocomplete="organization"
                            placeholder="e.g. Skyline Broadband Networks"
                            :disabled="form.processing"
                        />
                        <Building2 class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none z-10" />
                    </div>
                    <div v-if="form.business_name" class="mt-1 text-[11px] text-[var(--text-muted)] flex items-center gap-1">
                        <span>Portal URL:</span>
                        <code class="px-1.5 py-0.2 rounded bg-[var(--surface-hover)] text-[var(--brand)] font-mono">
                            {{ tenantSlug }}.{{ tenantBaseDomain }}
                        </code>
                    </div>
                    <InputError class="mt-1" :message="form.errors.business_name" />
                </div>

                <div>
                    <InputLabel for="phone" value="Business Contact Phone (M-Pesa / SMS)" />
                    <div class="relative">
                        <TextInput
                            id="phone"
                            type="tel"
                            class="block w-full"
                            :hasLeadingIcon="true"
                            v-model="form.phone"
                            required
                            autocomplete="tel"
                            placeholder="e.g. 0712345678 or +254712345678"
                            :disabled="form.processing"
                        />
                        <Phone class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none z-10" />
                    </div>
                    <div class="mt-1 text-[11px] text-[var(--text-muted)]">
                        Format: Kenyan mobile phone (e.g. 07XX... or +2547XX...). Used for welcome SMS and gateway notifications.
                    </div>
                    <InputError class="mt-1" :message="form.errors.phone" />
                </div>
            </div>

            <!-- Administrator Account Section -->
            <div class="p-4 rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)]/30 space-y-4">
                <div class="flex items-center gap-2 pb-2 border-b border-[var(--border-card)] text-xs font-bold uppercase tracking-wider text-[var(--brand)]">
                    <User class="w-4 h-4" />
                    <span>Owner / Administrator Account</span>
                </div>

                <div>
                    <InputLabel for="name" value="Full Name" />
                    <div class="relative">
                        <TextInput
                            id="name"
                            type="text"
                            class="block w-full"
                            :hasLeadingIcon="true"
                            v-model="form.name"
                            required
                            autocomplete="name"
                            placeholder="e.g. John Mwangi"
                            :disabled="form.processing"
                        />
                        <User class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none z-10" />
                    </div>
                    <InputError class="mt-1" :message="form.errors.name" />
                </div>

                <div>
                    <InputLabel for="email" value="Business Email Address" />
                    <div class="relative">
                        <TextInput
                            id="email"
                            type="email"
                            class="block w-full"
                            :hasLeadingIcon="true"
                            v-model="form.email"
                            required
                            autocomplete="username"
                            placeholder="owner@skylinebroadband.co.ke"
                            :disabled="form.processing"
                        />
                        <Mail class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none z-10" />
                    </div>
                    <InputError class="mt-1" :message="form.errors.email" />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <InputLabel for="password" value="Password" />
                        <div class="relative">
                            <TextInput
                                id="password"
                                :type="showPassword ? 'text' : 'password'"
                                class="block w-full"
                                :hasLeadingIcon="true"
                                :hasTrailingIcon="true"
                                v-model="form.password"
                                required
                                autocomplete="new-password"
                                placeholder="••••••••"
                                :disabled="form.processing"
                            />
                            <Lock class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none z-10" />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                class="absolute right-3.5 top-1/2 -translate-y-1/2 text-[var(--text-muted)] hover:text-[var(--text-main)] focus:outline-none z-20"
                                aria-label="Toggle password visibility"
                            >
                                <EyeOff v-if="showPassword" class="w-4 h-4" />
                                <Eye v-else class="w-4 h-4" />
                            </button>
                        </div>
                        <InputError class="mt-1" :message="form.errors.password" />
                    </div>

                    <div>
                        <InputLabel for="password_confirmation" value="Confirm Password" />
                        <div class="relative">
                            <TextInput
                                id="password_confirmation"
                                :type="showPasswordConfirmation ? 'text' : 'password'"
                                class="block w-full"
                                :hasLeadingIcon="true"
                                :hasTrailingIcon="true"
                                v-model="form.password_confirmation"
                                required
                                autocomplete="new-password"
                                placeholder="••••••••"
                                :disabled="form.processing"
                            />
                            <Lock class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none z-10" />
                            <button
                                type="button"
                                @click="showPasswordConfirmation = !showPasswordConfirmation"
                                class="absolute right-3.5 top-1/2 -translate-y-1/2 text-[var(--text-muted)] hover:text-[var(--text-main)] focus:outline-none z-20"
                                aria-label="Toggle password confirmation visibility"
                            >
                                <EyeOff v-if="showPasswordConfirmation" class="w-4 h-4" />
                                <Eye v-else class="w-4 h-4" />
                            </button>
                        </div>
                        <InputError class="mt-1" :message="form.errors.password_confirmation" />
                    </div>
                </div>

                <!-- Password strength meter & live requirements checklist -->
                <div v-if="form.password" class="pt-1 space-y-2">
                    <div class="flex items-center justify-between text-[11px]">
                        <span class="text-[var(--text-muted)]">Password strength</span>
                        <span :class="['font-semibold', passwordStrengthLabel.color]">{{ passwordStrengthLabel.text }}</span>
                    </div>
                    <div class="h-1.5 w-full bg-[var(--surface-hover)] rounded-full overflow-hidden">
                        <div class="h-full transition-all duration-300 rounded-full" :class="[passwordStrengthLabel.bar, passwordStrengthLabel.width]"></div>
                    </div>

                    <!-- Checklist -->
                    <div class="grid grid-cols-2 gap-1 text-[10px] text-[var(--text-muted)] pt-1">
                        <div class="flex items-center gap-1.5" :class="{ 'text-emerald-400 font-semibold': hasMinLength }">
                            <Check v-if="hasMinLength" class="w-3 h-3 text-emerald-400" />
                            <span v-else class="w-1.5 h-1.5 rounded-full bg-slate-600"></span>
                            <span>8+ characters</span>
                        </div>
                        <div class="flex items-center gap-1.5" :class="{ 'text-emerald-400 font-semibold': hasUppercase }">
                            <Check v-if="hasUppercase" class="w-3 h-3 text-emerald-400" />
                            <span v-else class="w-1.5 h-1.5 rounded-full bg-slate-600"></span>
                            <span>Uppercase letter</span>
                        </div>
                        <div class="flex items-center gap-1.5" :class="{ 'text-emerald-400 font-semibold': hasNumber }">
                            <Check v-if="hasNumber" class="w-3 h-3 text-emerald-400" />
                            <span v-else class="w-1.5 h-1.5 rounded-full bg-slate-600"></span>
                            <span>Number</span>
                        </div>
                        <div class="flex items-center gap-1.5" :class="{ 'text-emerald-400 font-semibold': hasSymbol }">
                            <Check v-if="hasSymbol" class="w-3 h-3 text-emerald-400" />
                            <span v-else class="w-1.5 h-1.5 rounded-full bg-slate-600"></span>
                            <span>Special character</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Starter perks badge -->
            <div class="flex items-center gap-2 p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 text-xs">
                <Sparkles class="w-4 h-4 shrink-0 text-emerald-400" />
                <span>Includes a <strong>14-day full feature trial</strong> with 10 SMS credits, 20 free ELARA AI credits, and custom captive portal.</span>
            </div>

            <!-- Submit action -->
            <div class="flex flex-col sm:flex-row items-center justify-between gap-4 pt-2">
                <Link
                    :href="route('login')"
                    class="text-xs text-[var(--text-muted)] hover:text-[var(--text-main)] underline underline-offset-4 focus:outline-none transition-colors"
                >
                    Already have an account? Sign in
                </Link>

                <PrimaryButton
                    type="submit"
                    class="w-full sm:w-auto flex items-center justify-center gap-2 px-6 py-3"
                    :disabled="form.processing"
                >
                    <Loader2 v-if="form.processing" class="w-4 h-4 animate-spin" />
                    <span>Launch Workspace</span>
                    <ArrowRight v-if="!form.processing" class="w-4 h-4" />
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
