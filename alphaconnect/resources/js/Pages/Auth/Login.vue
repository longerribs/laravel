<script setup>
import { ref, computed, watch, onUnmounted } from 'vue';
import Checkbox from '@/Components/Checkbox.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Mail, Lock, Eye, EyeOff, LogIn, Loader2, ArrowRight, ShieldAlert } from 'lucide-vue-next';

defineProps({
    canResetPassword: {
        type: Boolean,
        default: true,
    },
    status: {
        type: String,
    },
});

const showPassword = ref(false);
const lockoutSeconds = ref(0);
let lockoutInterval = null;

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

watch(() => form.errors.email, (err) => {
    if (err) {
        // Match numbers from throttle string: "Too many login attempts. Please try again in 50 seconds."
        const match = err.match(/(\d+)\s*seconds?/i);
        if (match && match[1]) {
            lockoutSeconds.value = parseInt(match[1], 10);
            if (lockoutInterval) clearInterval(lockoutInterval);
            lockoutInterval = setInterval(() => {
                if (lockoutSeconds.value > 1) {
                    lockoutSeconds.value--;
                } else {
                    lockoutSeconds.value = 0;
                    clearInterval(lockoutInterval);
                    lockoutInterval = null;
                }
            }, 1000);
        }
    }
});

onUnmounted(() => {
    if (lockoutInterval) clearInterval(lockoutInterval);
});

const submit = () => {
    if (lockoutSeconds.value > 0) return;
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <GuestLayout maxWidth="md" subtitle="Sign in to your ISP Control Panel">
        <Head title="Sign In — ALPHACONNECT" />

        <div class="mb-6 text-center">
            <h1 class="text-xl sm:text-2xl font-extrabold text-[var(--text-main)] font-space-grotesk tracking-tight">
                Welcome Back
            </h1>
            <p class="text-xs sm:text-sm text-[var(--text-muted)] mt-1">
                Enter your credentials to access your broadband workspace.
            </p>
        </div>

        <!-- Session Status Flash -->
        <div
            v-if="status"
            class="mb-4 p-3 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-xs font-semibold text-emerald-400 flex items-center gap-2"
        >
            <span>{{ status }}</span>
        </div>

        <!-- Rate Limit Lockout Banner -->
        <div
            v-if="lockoutSeconds > 0"
            class="mb-4 p-3.5 rounded-xl bg-rose-500/15 border border-rose-500/30 text-xs font-semibold text-rose-400 flex items-center gap-2.5 animate-pulse"
        >
            <ShieldAlert class="w-4 h-4 shrink-0 text-rose-400" />
            <span>Account temporarily throttled. Please wait {{ lockoutSeconds }}s before retrying.</span>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <div>
                <InputLabel for="email" value="Email Address" />
                <div class="relative">
                    <TextInput
                        id="email"
                        type="email"
                        class="block w-full"
                        :hasLeadingIcon="true"
                        v-model="form.email"
                        required
                        autofocus
                        autocomplete="username"
                        placeholder="admin@your-isp.com"
                        :disabled="form.processing || lockoutSeconds > 0"
                    />
                    <Mail class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none z-10" />
                </div>
                <InputError class="mt-1" :message="form.errors.email" />
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <InputLabel for="password" value="Password" class="!mb-0" />
                    <Link
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="text-xs text-[var(--text-muted)] hover:text-[var(--text-main)] underline underline-offset-2 focus:outline-none transition-colors"
                    >
                        Forgot password?
                    </Link>
                </div>
                <div class="relative">
                    <TextInput
                        id="password"
                        :type="showPassword ? 'text' : 'password'"
                        class="block w-full"
                        :hasLeadingIcon="true"
                        :hasTrailingIcon="true"
                        v-model="form.password"
                        required
                        autocomplete="current-password"
                        placeholder="••••••••"
                        :disabled="form.processing || lockoutSeconds > 0"
                    />
                    <Lock class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none z-10" />
                    <button
                        type="button"
                        @click="showPassword = !showPassword"
                        class="absolute right-3.5 top-1/2 -translate-y-1/2 text-[var(--text-muted)] hover:text-[var(--text-main)] focus:outline-none z-20"
                        aria-label="Toggle password visibility"
                        :disabled="lockoutSeconds > 0"
                    >
                        <EyeOff v-if="showPassword" class="w-4 h-4" />
                        <Eye v-else class="w-4 h-4" />
                    </button>
                </div>
                <InputError class="mt-1" :message="form.errors.password" />
            </div>

            <div class="flex items-center justify-between pt-1">
                <label class="flex items-center gap-2 cursor-pointer select-none">
                    <Checkbox name="remember" v-model:checked="form.remember" :disabled="lockoutSeconds > 0" />
                    <span class="text-xs text-[var(--text-muted)]">Remember this device</span>
                </label>
            </div>

            <div class="pt-2">
                <PrimaryButton
                    type="submit"
                    class="w-full flex items-center justify-center gap-2 py-3"
                    :disabled="form.processing || lockoutSeconds > 0"
                >
                    <Loader2 v-if="form.processing" class="w-4 h-4 animate-spin" />
                    <LogIn v-else class="w-4 h-4" />
                    <span v-if="lockoutSeconds > 0">Throttled ({{ lockoutSeconds }}s)</span>
                    <span v-else>Sign In</span>
                </PrimaryButton>
            </div>

            <div class="pt-4 border-t border-[var(--border-card)] text-center">
                <p class="text-xs text-[var(--text-muted)]">
                    New to ALPHACONNECT?
                    <Link
                        :href="route('register')"
                        class="font-semibold text-[var(--brand)] hover:underline ml-1 inline-flex items-center gap-0.5"
                    >
                        Create your ISP workspace
                        <ArrowRight class="w-3 h-3" />
                    </Link>
                </p>
            </div>
        </form>
    </GuestLayout>
</template>
