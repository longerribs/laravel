<script setup>
import { ref, onMounted } from 'vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { Link } from '@inertiajs/vue3';
import { Sun, Moon } from 'lucide-vue-next';
import { applyThemeColors } from '@/utils/themeColors';

const props = defineProps({
    maxWidth: {
        type: String,
        default: 'md',
    },
    subtitle: {
        type: String,
        default: 'ISP Workspace & Broadband Provisioning',
    },
});

const isDark = ref(true);

const toggleTheme = () => {
    isDark.value = !isDark.value;
    const mode = isDark.value ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', mode);
    localStorage.setItem('alpha_theme_mode', mode);
};

onMounted(() => {
    const savedMode = localStorage.getItem('alpha_theme_mode') || 'dark';
    const savedBrand = localStorage.getItem('alpha_brand_theme') || '#f59e0b';
    isDark.value = savedMode === 'dark';
    document.documentElement.setAttribute('data-theme', savedMode);
    applyThemeColors(savedBrand);
});
</script>

<template>
    <div class="relative min-h-screen flex flex-col justify-center items-center py-10 px-4 sm:px-6 transition-colors duration-300"
         style="background-color: var(--bg-oled); color: var(--text-main);">

        <!-- Ambient Animated Aurora Mesh Background Layer -->
        <div class="aurora-bg-mesh">
            <div class="aurora-blob-1"></div>
            <div class="aurora-blob-2"></div>
        </div>

        <!-- Top Navigation / Theme Toggle bar -->
        <div class="fixed top-4 right-4 z-50 flex items-center gap-2">
            <button
                type="button"
                @click="toggleTheme"
                class="p-2.5 rounded-xl border border-[var(--border-card)] bg-[var(--surface-card)]/80 text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)] shadow-sm backdrop-blur-md transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand)]/40"
                :title="isDark ? 'Switch to Light Theme' : 'Switch to Dark Theme'"
                aria-label="Toggle theme mode"
            >
                <Sun v-if="isDark" class="w-4 h-4 text-amber-400 transition-transform hover:rotate-45" />
                <Moon v-else class="w-4 h-4 text-indigo-400 transition-transform hover:-rotate-12" />
            </button>
        </div>

        <!-- Brand Header -->
        <div class="relative z-10 mb-6 text-center">
            <Link :href="route('login')" class="inline-block group focus:outline-none">
                <ApplicationLogo :subtitle="subtitle" />
            </Link>
        </div>

        <!-- Main Card Container -->
        <div
            class="relative z-10 w-full rounded-2xl border border-[var(--border-card)] p-6 sm:p-8 backdrop-blur-xl transition-all duration-300"
            :class="{
                'sm:max-w-md': maxWidth === 'md',
                'sm:max-w-lg': maxWidth === 'lg',
                'sm:max-w-xl': maxWidth === 'xl',
                'sm:max-w-2xl': maxWidth === '2xl',
            }"
            style="background-color: var(--surface-card); box-shadow: var(--shadow-card);"
        >
            <slot />
        </div>

        <!-- Footer -->
        <div class="relative z-10 mt-8 text-center text-xs font-mono text-[var(--text-muted)]/70 select-none">
            <p>&copy; {{ new Date().getFullYear() }} ALPHACONNECT Platform. All rights reserved.</p>
        </div>
    </div>
</template>
