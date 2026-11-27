<script setup>
import { ref } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Mail, Lock, Eye, EyeOff, KeyRound, Loader2 } from 'lucide-vue-next';

const props = defineProps({
    email: {
        type: String,
        required: true,
    },
    token: {
        type: String,
        required: true,
    },
});

const showPassword = ref(false);
const showPasswordConfirmation = ref(false);

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('password.store'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout maxWidth="md" subtitle="Secure Password Reset">
        <Head title="Reset Password — ALPHACONNECT" />

        <div class="mb-6 text-center">
            <h1 class="text-xl sm:text-2xl font-extrabold text-[var(--text-main)] font-space-grotesk tracking-tight">
                Set New Password
            </h1>
            <p class="text-xs sm:text-sm text-[var(--text-muted)] mt-1.5">
                Choose a strong password to secure your administrator credentials.
            </p>
        </div>

        <div
            v-if="$page.props.flash?.error"
            class="mb-4 p-3 rounded-xl bg-rose-500/15 border border-rose-500/30 text-xs font-semibold text-rose-400"
        >
            {{ $page.props.flash.error }}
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
                        :disabled="form.processing"
                    />
                    <Mail class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none z-10" />
                </div>
                <InputError class="mt-1" :message="form.errors.email" />
            </div>

            <div>
                <InputLabel for="password" value="New Password" />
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
                    >
                        <EyeOff v-if="showPassword" class="w-4 h-4" />
                        <Eye v-else class="w-4 h-4" />
                    </button>
                </div>
                <InputError class="mt-1" :message="form.errors.password" />
            </div>

            <div>
                <InputLabel for="password_confirmation" value="Confirm New Password" />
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
                    >
                        <EyeOff v-if="showPasswordConfirmation" class="w-4 h-4" />
                        <Eye v-else class="w-4 h-4" />
                    </button>
                </div>
                <InputError class="mt-1" :message="form.errors.password_confirmation" />
            </div>

            <div class="pt-2">
                <PrimaryButton
                    class="w-full flex items-center justify-center gap-2 py-3"
                    :disabled="form.processing"
                >
                    <Loader2 v-if="form.processing" class="w-4 h-4 animate-spin" />
                    <KeyRound v-else class="w-4 h-4" />
                    <span>Update Password & Sign In</span>
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>
