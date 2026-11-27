<script setup>
import { ref, onMounted, onUnmounted, computed } from 'vue';
import { usePage, Link } from '@inertiajs/vue3';
import SidebarNavigation from '@/Components/SidebarNavigation.vue';
import SettingsDrawer from '@/Components/SettingsDrawer.vue';
import Sidepanel from '@/Components/Sidepanel.vue';
import { applyThemeColors } from '@/utils/themeColors';
import { 
    Search, 
    Sparkles, 
    Bell, 
    LogOut, 
    Activity,
    MessageSquare,
    Settings,
    X,
} from 'lucide-vue-next';

const page = usePage();
const showSettings = ref(false);
const showHotspotPreview = ref(false);
const isSidebarCollapsed = ref(false);
const liveNotifications = ref([]);
const hotspotPreviewUrl = computed(() => route('hotspot.preview.embed'));
const globalSearchInput = ref(null);
const globalSearchQuery = ref('');
const globalSearchResults = ref([]);
const globalSearchOpen = ref(false);
const globalSearchLoading = ref(false);
let globalSearchTimer = null;
let globalSearchRequest = null;

const globalSearchTypeLabels = {
    subscriber: 'Subscriber',
    pppoe: 'PPPoE',
    hotspot: 'Hotspot',
    router: 'Router/NAS',
    invoice: 'Invoice',
    payment: 'Payment',
    transaction: 'M-Pesa',
    operator: 'User',
};

const searchGlobally = () => {
    globalSearchOpen.value = true;
    clearTimeout(globalSearchTimer);
    globalSearchRequest?.abort();

    if (globalSearchQuery.value.trim().length < 2) {
        globalSearchResults.value = [];
        globalSearchLoading.value = false;
        return;
    }

    globalSearchLoading.value = true;
    globalSearchTimer = setTimeout(async () => {
        globalSearchRequest = new AbortController();

        try {
            const response = await fetch(route('global.search', { q: globalSearchQuery.value.trim() }), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: globalSearchRequest.signal,
            });

            if (!response.ok) throw new Error('Global search failed');

            globalSearchResults.value = (await response.json()).results || [];
        } catch (error) {
            if (error.name !== 'AbortError') globalSearchResults.value = [];
        } finally {
            globalSearchLoading.value = false;
        }
    }, 250);
};

const focusGlobalSearch = () => {
    globalSearchInput.value?.focus();
    globalSearchOpen.value = true;
};

const closeGlobalSearch = () => {
    globalSearchOpen.value = false;
};

const handleGlobalSearchKeydown = (event) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        focusGlobalSearch();
    }

    if (event.key === 'Escape') closeGlobalSearch();
};

const pageTitle = computed(() => {
    try {
        if (route().current('dashboard')) return 'Overview & Telemetry';
        if (route().current('settings.*')) return 'System Settings & Technicians';
        if (route().current('support.*')) return 'Support Desk & Ticket Queue';
        if (route().current('customers.*')) return 'Subscriber Directory';
        if (route().current('billing.*')) return 'Platform License & SaaS Billing';
        if (route().current('platform.invoices.*')) return 'Platform Invoices';
        if (route().current('payments.*') || route().current('invoices.*')) return 'Subscriber Payments & Settlements';
        return 'Overview';
    } catch (e) {
        return 'Overview';
    }
});

onMounted(() => {
    document.addEventListener('keydown', handleGlobalSearchKeydown);
    // Apply saved theme preferences on boot
    const savedMode = localStorage.getItem('alpha_theme_mode') || 'dark';
    const savedBrand = localStorage.getItem('alpha_brand_theme') || '#f59e0b';
    const savedUiFont = localStorage.getItem('alpha_font_ui') || 'plus-jakarta';
    const savedMonoFont = localStorage.getItem('alpha_font_mono') || 'jetbrains';

    document.documentElement.setAttribute('data-theme', savedMode);
    applyThemeColors(savedBrand);

    const uiFontsMap = {
        'plus-jakarta': "'Plus Jakarta Sans', sans-serif",
        'outfit': "'Outfit', sans-serif",
        'space-grotesk': "'Space Grotesk', sans-serif",
        'inter': "'Inter', sans-serif",
    };
    const monoFontsMap = {
        'jetbrains': "'JetBrains Mono', monospace",
        'space-mono': "'Space Mono', monospace",
        'fira-code': "'Fira Code', monospace",
    };

    if (uiFontsMap[savedUiFont]) {
        document.documentElement.style.setProperty('--font-ui', uiFontsMap[savedUiFont]);
    }
    if (monoFontsMap[savedMonoFont]) {
        document.documentElement.style.setProperty('--font-mono', monoFontsMap[savedMonoFont]);
    }

    // Listen to real-time status updates via Echo WebSockets
    if (window.Echo) {
        window.Echo.channel('customers')
            .listen('.status.updated', (e) => {
                liveNotifications.value.unshift({
                    id: Date.now(),
                    text: `Subscriber ${e.account_number} status changed to ${e.status.toUpperCase()}`,
                    time: new Date().toLocaleTimeString(),
                });
                
                setTimeout(() => {
                    liveNotifications.value.pop();
                }, 5000);
            });
    }
});

onUnmounted(() => {
    document.removeEventListener('keydown', handleGlobalSearchKeydown);
    clearTimeout(globalSearchTimer);
    globalSearchRequest?.abort();
});
</script>

<template>
    <div class="min-h-screen bg-[var(--bg-oled)] text-[var(--text-main)] flex font-sans transition-colors duration-300 relative">
        <!-- Ambient Animated Aurora Mesh Background Layer -->
        <div class="aurora-bg-mesh">
            <div class="aurora-blob-1"></div>
            <div class="aurora-blob-2"></div>
        </div>

        <!-- Persistent Left Sidebar Navigation (Sidepanel) -->
        <SidebarNavigation 
            :collapsed="isSidebarCollapsed" 
            @toggle-collapse="isSidebarCollapsed = $event"
            @open-settings="showSettings = true"
            @open-hotspot-preview="showHotspotPreview = true" 
        />

        <!-- Right Main Application Content Container -->
        <div class="flex-1 flex flex-col min-w-0 z-10">
            <!-- Top Search & Operations Header Bar -->
            <header 
                class="h-16 border-b border-[var(--border-card)] backdrop-blur-xl px-6 flex items-center justify-between sticky top-0 z-30 transition-colors"
                :style="{ backgroundColor: 'color-mix(in srgb, var(--surface-card) 85%, transparent)' }"
            >
                <!-- Left: Page Title Breadcrumb -->
                <div class="flex items-center gap-3">
                    <h2 class="text-base font-bold text-[var(--text-main)] tracking-tight font-space-grotesk">
                        {{ pageTitle }}
                    </h2>
                </div>

                <!-- Center: Global Search Bar -->
                <div class="hidden md:flex items-center flex-1 max-w-md mx-8">
                    <div class="relative w-full">
                        <Search class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-2.5" />
                        <input 
                            ref="globalSearchInput"
                            v-model="globalSearchQuery"
                            type="text" 
                            placeholder="Search subscribers, routers, billing settlements..." 
                            role="combobox"
                            aria-label="Search AlphaConnect"
                            aria-controls="global-search-results"
                            :aria-expanded="globalSearchOpen"
                            autocomplete="off"
                            class="oled-input w-full pl-10 pr-16 py-1.5 text-xs focus:outline-none transition-colors"
                            @input="searchGlobally"
                            @focus="globalSearchOpen = true"
                            @keydown.escape="closeGlobalSearch"
                        />
                        <button
                            v-if="globalSearchQuery"
                            type="button"
                            aria-label="Clear global search"
                            class="absolute right-12 top-1.5 rounded p-1 text-[var(--text-muted)] hover:text-[var(--text-main)]"
                            @click="globalSearchQuery = ''; searchGlobally(); focusGlobalSearch()"
                        >
                            <X class="h-3 w-3" />
                        </button>
                        <div class="absolute right-2.5 top-1.5 rounded border border-[var(--brand)]/30 bg-[var(--brand)]/10 px-1.5 py-0.5 text-[10px] font-mono-code font-bold text-[var(--brand)]">
                            Ctrl+K
                        </div>

                        <div
                            v-if="globalSearchOpen && globalSearchQuery.trim().length >= 2"
                            id="global-search-results"
                            role="listbox"
                            class="absolute left-0 right-0 top-full z-50 mt-2 overflow-hidden rounded-xl border border-[var(--border-card)] bg-[var(--surface-card)] shadow-2xl"
                        >
                            <div v-if="globalSearchLoading" class="px-4 py-3 text-xs text-[var(--text-muted)]">Searching...</div>
                            <div v-else-if="globalSearchResults.length === 0" class="px-4 py-3 text-xs text-[var(--text-muted)]">No matching records found.</div>
                            <div v-else class="max-h-80 overflow-y-auto p-1">
                                <a
                                    v-for="result in globalSearchResults"
                                    :key="`${result.type}-${result.url}-${result.label}`"
                                    :href="result.url"
                                    role="option"
                                    class="block rounded-lg px-3 py-2 transition-colors hover:bg-[var(--surface-hover)] focus:bg-[var(--surface-hover)] focus:outline-none"
                                    @click="closeGlobalSearch"
                                >
                                    <div class="flex items-center justify-between gap-3">
                                        <span class="truncate text-xs font-semibold text-[var(--text-main)]">{{ result.label }}</span>
                                        <span class="shrink-0 text-[10px] font-bold uppercase tracking-wide text-[var(--brand)]">{{ globalSearchTypeLabels[result.type] || result.type }}</span>
                                    </div>
                                    <div class="truncate text-[10px] text-[var(--text-muted)]">{{ result.subtitle }}</div>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Controls: Magic Sparkles AI, Notifications, User Avatar Pill -->
                <div class="flex items-center gap-3">
                    <!-- SMS Units Balance Pill (replaces theme toggle button) -->
                    <Link 
                        :href="route('outreach.index')"
                        class="flex items-center gap-2 px-3 py-1.5 rounded-xl bg-amber-500/10 hover:bg-amber-500/20 border border-amber-500/30 text-amber-400 text-xs font-bold font-mono transition-all shadow-sm group cursor-pointer"
                        title="SMS Units Remaining • Click to open SMS Outbox"
                    >
                        <MessageSquare class="w-3.5 h-3.5 text-amber-400 group-hover:scale-110 transition-transform" />
                        <span>{{ Number(page.props.smsBalance ?? 0).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 1 }) }} <span class="hidden sm:inline opacity-80 text-[10px] font-normal uppercase">Units</span></span>
                    </Link>

                    <!-- Live Notification Indicator -->
                    <div class="relative">
                        <button class="p-2 rounded-xl bg-slate-900/10 dark:bg-slate-900/80 border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] transition-colors relative">
                            <Bell class="w-4 h-4" />
                            <span v-if="liveNotifications.length > 0" class="absolute top-1 right-1 w-2 h-2 rounded-full bg-[var(--brand)] animate-ping"></span>
                        </button>
                    </div>

                    <!-- Top Bar Settings Navigation Link -->
                    <Link 
                        :href="route('settings.index')"
                        :class="['p-2 rounded-xl border transition-all text-xs flex items-center justify-center', 
                            route().current('settings.*') 
                                ? 'bg-[var(--brand)]/15 border-[var(--brand)]/40 text-[var(--brand)] shadow-sm' 
                                : 'bg-slate-900/10 dark:bg-slate-900/80 border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] hover:border-[var(--brand)]/30'
                        ]"
                        title="Settings & Technician Management"
                    >
                        <Settings class="w-4 h-4" />
                    </Link>

                    <!-- User Profile Avatar Pill -->
                    <div class="flex items-center gap-2.5 pl-2 border-l border-[var(--border-card)]">
                        <div class="w-8 h-8 rounded-full bg-gradient-to-br from-[var(--brand)] to-teal-700 text-white font-extrabold text-xs flex items-center justify-center shadow-md">
                            {{ page.props.auth.user?.name ? page.props.auth.user.name.charAt(0).toUpperCase() : 'A' }}
                        </div>
                        <div class="hidden xl:flex flex-col">
                            <span class="text-xs font-bold text-[var(--text-main)] leading-tight">{{ page.props.auth.user?.name }}</span>
                            <span class="text-[10px] text-emerald-500 font-mono-code font-bold">Operator</span>
                        </div>

                        <Link 
                            :href="route('logout')" 
                            method="post" 
                            as="button"
                            class="p-1.5 rounded-lg text-[var(--text-muted)] hover:text-rose-400 transition-colors ml-1"
                            title="Sign Out"
                        >
                            <LogOut class="w-4 h-4" />
                        </Link>
                    </div>
                </div>
            </header>

            <!-- Live WebSocket Toast Notification Stack -->
            <div v-if="liveNotifications.length > 0" class="fixed top-20 right-6 z-50 space-y-2">
                <div 
                    v-for="n in liveNotifications" 
                    :key="n.id" 
                    class="p-3 rounded-xl bg-slate-900/95 border border-[var(--brand)]/40 shadow-2xl text-xs text-slate-200 flex items-center gap-3 backdrop-blur-md animate-in slide-in-from-right duration-200"
                >
                    <Activity class="w-4 h-4 text-[var(--brand)] animate-pulse" />
                    <div>
                        <div class="font-bold text-white">{{ n.text }}</div>
                        <div class="text-[10px] text-slate-500 font-mono-code">{{ n.time }} • Pusher Event</div>
                    </div>
                </div>
            </div>

            <!-- Flash Success Banner -->
            <div v-if="page.props.flash?.success" class="px-6 mt-4">
                <div class="p-3 rounded-xl bg-emerald-950/40 border border-emerald-500/40 text-emerald-300 text-xs font-semibold flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                    <span>{{ page.props.flash.success }}</span>
                </div>
            </div>

            <!-- Page Main Content Slot -->
            <main class="flex-1 p-6 overflow-y-auto">
                <slot />
            </main>
        </div>

        <!-- Theme & Aesthetic Settings Sidepanel Drawer -->
        <SettingsDrawer :show="showSettings" @close="showSettings = false" />

        <!-- Hotspot Captive Portal Preview Sidepanel -->
        <Sidepanel
            :show="showHotspotPreview"
            position="right"
            width="w-full max-w-2xl"
            title="Captive Portal Preview"
            subtitle="Live hotspot look, package pricing, and theme flow"
            @close="showHotspotPreview = false"
        >
            <div class="rounded-2xl border border-[var(--border-card)] bg-slate-950/40 p-2 shadow-inner shadow-black/20">
                <iframe
                    :src="hotspotPreviewUrl"
                    title="Captive Portal Preview"
                    class="w-full h-[72vh] min-h-[520px] rounded-xl border-0 bg-white"
                ></iframe>
            </div>
        </Sidepanel>
    </div>
</template>
