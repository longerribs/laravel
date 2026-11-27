<script setup>
import { ref, onMounted } from 'vue';
import { Palette, Check } from 'lucide-vue-next';
import { applyThemeColors } from '@/utils/themeColors';

const themes = [
    { name: 'Cyan Teal', hex: '#0ea5a4' },
    { name: 'Emerald OLED', hex: '#10b981' },
    { name: 'Electric Blue', hex: '#3b82f6' },
    { name: 'Cyber Purple', hex: '#8b5cf6' },
    { name: 'Amber Glow', hex: '#f59e0b' },
    { name: 'Neon Rose', hex: '#f43f5e' },
];

const activeHex = ref('#f59e0b');
const isOpen = ref(false);

const applyTheme = (hex) => {
    activeHex.value = hex;
    applyThemeColors(hex);
    localStorage.setItem('alpha_brand_theme', hex);
};

onMounted(() => {
    const saved = localStorage.getItem('alpha_brand_theme');
    if (saved) {
        applyTheme(saved);
    }
});
</script>

<template>
    <div class="relative">
        <button 
            @click="isOpen = !isOpen"
            class="flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-900/80 text-slate-300 border border-slate-700/60 hover:border-slate-500 hover:text-white transition-all shadow-sm"
            title="Switch Theme Accent"
        >
            <Palette class="w-3.5 h-3.5 text-[var(--brand)]" />
            <span>Theme Accent</span>
            <span class="w-2.5 h-2.5 rounded-full shadow-inner" :style="{ backgroundColor: activeHex }"></span>
        </button>

        <!-- Dropdown Swatch Picker -->
        <div 
            v-if="isOpen" 
            class="absolute right-0 mt-2 w-48 p-2 rounded-xl bg-slate-950/95 border border-slate-800 shadow-2xl backdrop-blur-md z-50 animate-in fade-in zoom-in-95 duration-150"
        >
            <div class="text-[11px] font-semibold tracking-wider uppercase text-slate-400 px-2 py-1 mb-1 border-b border-slate-800/80">
                Choose Accent Color
            </div>
            <div class="space-y-1">
                <button
                    v-for="t in themes"
                    :key="t.hex"
                    @click="applyTheme(t.hex); isOpen = false"
                    class="w-full flex items-center justify-between px-2.5 py-1.5 rounded-lg text-xs hover:bg-slate-900 transition-colors text-slate-200"
                >
                    <div class="flex items-center gap-2.5">
                        <span class="w-3.5 h-3.5 rounded-full border border-white/20 shadow-sm" :style="{ backgroundColor: t.hex }"></span>
                        <span>{{ t.name }}</span>
                    </div>
                    <Check v-if="activeHex === t.hex" class="w-3.5 h-3.5 text-emerald-400" />
                </button>
            </div>
        </div>
    </div>
</template>
