<script setup>
import { ref, onMounted } from 'vue';
import Sidepanel from '@/Components/Sidepanel.vue';
import { applyThemeColors } from '@/utils/themeColors';
import { 
    Settings, 
    Sun, 
    Moon, 
    Palette, 
    Type, 
    Check, 
    Sparkles, 
    RotateCcw 
} from 'lucide-vue-next';

const props = defineProps({
    show: Boolean,
});

const emit = defineEmits(['close']);

// Theme States
const mode = ref('dark'); // 'dark' | 'light'
const activeBrandHex = ref('#f59e0b');
const activeUiFont = ref('plus-jakarta');
const activeMonoFont = ref('jetbrains');

const brandPresets = [
    { name: 'Cyan Teal', hex: '#0ea5a4' },
    { name: 'Emerald Green', hex: '#10b981' },
    { name: 'Electric Blue', hex: '#3b82f6' },
    { name: 'Cyber Purple', hex: '#8b5cf6' },
    { name: 'Amber Gold', hex: '#f59e0b' },
    { name: 'Neon Rose', hex: '#f43f5e' },
    { name: 'Crimson Red', hex: '#e11d48' },
];

const uiFonts = [
    { id: 'plus-jakarta', name: 'Plus Jakarta Sans', class: 'font-plus-jakarta', family: "'Plus Jakarta Sans', sans-serif" },
    { id: 'outfit', name: 'Outfit', class: 'font-outfit', family: "'Outfit', sans-serif" },
    { id: 'space-grotesk', name: 'Space Grotesk', class: 'font-space-grotesk', family: "'Space Grotesk', sans-serif" },
    { id: 'inter', name: 'Inter UI', class: 'font-inter', family: "'Inter', sans-serif" },
];

const monoFonts = [
    { id: 'jetbrains', name: 'JetBrains Mono', class: 'font-mono-jetbrains', family: "'JetBrains Mono', monospace" },
    { id: 'space-mono', name: 'Space Mono', class: 'font-mono-space', family: "'Space Mono', monospace" },
    { id: 'fira-code', name: 'Fira Code', class: 'font-mono-fira', family: "'Fira Code', monospace" },
];

// Apply Settings functions
const setMode = (newMode) => {
    mode.value = newMode;
    document.documentElement.setAttribute('data-theme', newMode);
    applyThemeColors(activeBrandHex.value);
    localStorage.setItem('alpha_theme_mode', newMode);
};

const setBrandHex = (hex) => {
    activeBrandHex.value = hex;
    applyThemeColors(hex);
    localStorage.setItem('alpha_brand_theme', hex);
};

const setUiFont = (fontId) => {
    activeUiFont.value = fontId;
    const fontObj = uiFonts.find(f => f.id === fontId);
    if (fontObj) {
        document.documentElement.style.setProperty('--font-ui', fontObj.family);
        localStorage.setItem('alpha_font_ui', fontId);
    }
};

const setMonoFont = (monoId) => {
    activeMonoFont.value = monoId;
    const monoObj = monoFonts.find(m => m.id === monoId);
    if (monoObj) {
        document.documentElement.style.setProperty('--font-mono', monoObj.family);
        localStorage.setItem('alpha_font_mono', monoId);
    }
};

const resetToDefaults = () => {
    setMode('dark');
    setBrandHex('#f59e0b');
    setUiFont('plus-jakarta');
    setMonoFont('jetbrains');
};

onMounted(() => {
    const savedMode = localStorage.getItem('alpha_theme_mode') || 'dark';
    const savedBrand = localStorage.getItem('alpha_brand_theme') || '#f59e0b';
    const savedUiFont = localStorage.getItem('alpha_font_ui') || 'plus-jakarta';
    const savedMonoFont = localStorage.getItem('alpha_font_mono') || 'jetbrains';

    setMode(savedMode);
    setBrandHex(savedBrand);
    setUiFont(savedUiFont);
    setMonoFont(savedMonoFont);
});
</script>

<template>
    <Sidepanel 
        :show="show" 
        title="Theme & Aesthetic Settings" 
        subtitle="Customize primary brand accents, dark/light mode, and UI typography."
        width="max-w-md"
        position="left"
        @close="$emit('close')"
    >
        <template #icon>
            <div class="p-2.5 rounded-xl bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30">
                <Settings class="w-5 h-5" />
            </div>
        </template>

        <!-- 1. Light Mode / Dark Mode Switch -->
        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] flex items-center gap-1.5">
                    <Sun class="w-4 h-4 text-amber-500" /> Color Mode
                </span>
                <span class="text-[11px] font-mono-code text-[var(--text-muted)]">
                    {{ mode === 'dark' ? 'Dark OLED' : 'Light Luxury' }}
                </span>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <button 
                    @click="setMode('dark')"
                    :class="[
                        'p-3.5 rounded-xl border flex items-center justify-center gap-2.5 transition-all text-xs font-semibold',
                        mode === 'dark' 
                            ? 'bg-[var(--surface-card)] border-[var(--brand)] text-[var(--text-main)] shadow-lg shadow-[var(--brand)]/10 ring-1 ring-[var(--brand)]' 
                            : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'
                    ]"
                >
                    <Moon class="w-4 h-4 text-cyan-400" />
                    <span>Dark OLED</span>
                    <Check v-if="mode === 'dark'" class="w-3.5 h-3.5 text-emerald-400 ml-auto" />
                </button>

                <button 
                    @click="setMode('light')"
                    :class="[
                        'p-3.5 rounded-xl border flex items-center justify-center gap-2.5 transition-all text-xs font-semibold',
                        mode === 'light' 
                            ? 'bg-[var(--surface-card)] border-[var(--brand)] text-[var(--text-main)] shadow-lg shadow-[var(--brand)]/10 ring-1 ring-[var(--brand)]' 
                            : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'
                    ]"
                >
                    <Sun class="w-4 h-4 text-amber-500" />
                    <span>Light Luxury</span>
                    <Check v-if="mode === 'light'" class="w-3.5 h-3.5 text-emerald-500 ml-auto" />
                </button>
            </div>
        </div>

        <div class="h-px bg-[var(--border-card)] my-4"></div>

        <!-- 2. Primary Brand Accent Palette -->
        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] flex items-center gap-1.5">
                    <Palette class="w-4 h-4 text-[var(--brand)]" /> Primary Brand Color
                </span>
                <span class="text-[11px] font-mono-code font-bold text-[var(--brand)]">
                    {{ activeBrandHex }}
                </span>
            </div>

            <div class="grid grid-cols-7 gap-2">
                <button
                    v-for="b in brandPresets"
                    :key="b.hex"
                    @click="setBrandHex(b.hex)"
                    :class="[
                        'h-9 rounded-xl border flex items-center justify-center transition-all shadow-sm relative group',
                        activeBrandHex === b.hex ? 'border-white scale-110 shadow-md ring-2 ring-[var(--brand)]' : 'border-transparent opacity-80 hover:opacity-100'
                    ]"
                    :style="{ backgroundColor: b.hex }"
                    :title="b.name"
                >
                    <Check v-if="activeBrandHex === b.hex" class="w-4 h-4 text-white stroke-[3]" />
                </button>
            </div>
        </div>

        <div class="h-px bg-[var(--border-card)] my-4"></div>

        <!-- 3. Diversified UI Font Selector -->
        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] flex items-center gap-1.5">
                    <Type class="w-4 h-4 text-indigo-400" /> Primary UI Typography
                </span>
            </div>

            <div class="space-y-2">
                <button 
                    v-for="f in uiFonts"
                    :key="f.id"
                    @click="setUiFont(f.id)"
                    :class="[
                        'w-full p-3 rounded-xl border flex items-center justify-between transition-all text-xs font-medium',
                        f.class,
                        activeUiFont === f.id 
                            ? 'bg-[var(--brand)]/15 border-[var(--brand)] text-[var(--text-main)] shadow-md' 
                            : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'
                    ]"
                >
                    <span class="text-sm font-semibold">{{ f.name }}</span>
                    <Check v-if="activeUiFont === f.id" class="w-4 h-4 text-[var(--brand)] stroke-[2.5]" />
                </button>
            </div>
        </div>

        <div class="h-px bg-[var(--border-card)] my-4"></div>

        <!-- 4. Monospace Code Font Selector -->
        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] flex items-center gap-1.5">
                    <Sparkles class="w-4 h-4 text-emerald-400" /> Data & Monospace Font
                </span>
            </div>

            <div class="space-y-2">
                <button 
                    v-for="m in monoFonts"
                    :key="m.id"
                    @click="setMonoFont(m.id)"
                    :class="[
                        'w-full p-3 rounded-xl border flex items-center justify-between transition-all text-xs font-mono-code',
                        activeMonoFont === m.id 
                            ? 'bg-emerald-950/20 border-emerald-500 text-emerald-600 dark:text-emerald-300 shadow-md' 
                            : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'
                    ]"
                >
                    <span>{{ m.name }} — ALP-90412</span>
                    <Check v-if="activeMonoFont === m.id" class="w-4 h-4 text-emerald-500 stroke-[2.5]" />
                </button>
            </div>
        </div>

        <!-- Footer -->
        <template #footer>
            <div class="flex items-center justify-between">
                <button 
                    @click="resetToDefaults"
                    class="px-3 py-2 text-xs font-semibold text-[var(--text-muted)] hover:text-[var(--text-main)] flex items-center gap-1.5 transition-colors"
                >
                    <RotateCcw class="w-3.5 h-3.5" />
                    <span>Reset Defaults</span>
                </button>

                <button 
                    @click="$emit('close')"
                    class="oled-btn-primary px-4 py-2 text-xs"
                >
                    Done & Apply
                </button>
            </div>
        </template>
    </Sidepanel>
</template>
