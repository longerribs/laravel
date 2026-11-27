<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Mail, ArrowLeft, Loader2, Send } from 'lucide-vue-next';

defineProps({
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <GuestLayout maxWidth="md" subtitle="Password Recovery">
        <Head title="Forgot Password — ALPHACONNECT" />

        <div class="mb-6 text-center">
            <h1 class="text-xl sm:text-2xl font-extrabold text-[var(--text-main)] font-space-grotesk tracking-tight">
                Reset Password
            </h1>
            <p class="text-xs sm:text-sm text-[var(--text-muted)] mt-1.5">
                Enter your email address and we will send you a secure link to reset your administrator credentials.
            </p>
        </div>

        <div
            v-if="status"
            class="mb-4 p-3 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-xs font-semibold text-emerald-400"
        >
            {{ status }}
        </div>

        <div
            v-if="$page.props.flash?.error"
            class="mb-4 p-3 rounded-xl bg-rose-500/15 border border-rose-500/30 text-xs font-semibold text-rose-400"
        >
            {{ $page.props.flash.error }}
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <div>
                <InputLabel for="email" value="Account Email Address" />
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
                        :disabled="form.processing"
                    />
                    <Mail class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none z-10" />
                </div>
                <InputError class="mt-1" :message="form.errors.email" />
            </div>

            <div class="pt-2">
                <PrimaryButton
                    class="w-full flex items-center justify-center gap-2 py-3"
                    :disabled="form.processing"
                >
                    <Loader2 v-if="form.processing" class="w-4 h-4 animate-spin" />
                    <Send v-else class="w-4 h-4" />
                    <span>Send Password Reset Link</span>
                </PrimaryButton>
            </div>

            <div class="pt-4 border-t border-[var(--border-card)] text-center">
                <Link
                    :href="route('login')"
                    class="inline-flex items-center gap-1.5 text-xs text-[var(--text-muted)] hover:text-[var(--text-main)] transition-colors"
                >
                    <ArrowLeft class="w-3.5 h-3.5" />
                    <span>Back to sign in</span>
                </Link>
            </div>
        </form>
    </GuestLayout>
</template>
