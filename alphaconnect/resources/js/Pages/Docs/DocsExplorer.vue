<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { 
    BookOpen, 
    RefreshCw, 
    Search, 
    ExternalLink, 
    Layers, 
    Tag, 
    CheckCircle2, 
    Clock, 
    FileText, 
    ShieldCheck,
    Globe,
    HelpCircle,
    ChevronRight,
    Sparkles
} from 'lucide-vue-next';
import axios from 'axios';

const props = defineProps({
    docs: {
        type: Array,
        default: () => [],
    },
    categories: {
        type: Array,
        default: () => [],
    },
    selectedCategory: {
        type: String,
        default: 'All',
    },
    searchQuery: {
        type: String,
        default: '',
    },
    lastScrapedAt: {
        type: String,
        default: 'Just now',
    },
    totalDocs: {
        type: Number,
        default: 0,
    }
});

const activeDoc = ref(props.docs[0] || null);
const search = ref(props.searchQuery);
const activeCategory = ref(props.selectedCategory);
const isSyncing = ref(false);
const syncMessage = ref('');
const showCheatsheet = ref(false);

const filteredDocs = computed(() => {
    return props.docs.filter(doc => {
        const matchCat = activeCategory.value === 'All' || doc.category === activeCategory.value;
        const q = search.value.toLowerCase();
        const matchQuery = !q || 
            doc.title.toLowerCase().includes(q) || 
            (doc.description && doc.description.toLowerCase().includes(q)) ||
            (doc.content_markdown && doc.content_markdown.toLowerCase().includes(q));
        return matchCat && matchQuery;
    });
});

const selectDoc = (doc) => {
    activeDoc.value = doc;
};

const filterCategory = (category) => {
    activeCategory.value = category;
    const matching = filteredDocs.value;
    if (matching.length > 0 && (!activeDoc.value || !matching.includes(activeDoc.value))) {
        activeDoc.value = matching[0];
    }
};

const triggerSync = async () => {
    isSyncing.value = true;
    syncMessage.value = 'Connecting to docs.centipidbilling.com and syncing documentation...';
    try {
        const response = await axios.post(route('docs.sync'));
        if (response.data.success) {
            syncMessage.value = response.data.message;
            router.reload({
                only: ['docs', 'totalDocs', 'lastScrapedAt'],
                onSuccess: () => {
                    if (props.docs.length > 0) {
                        activeDoc.value = props.docs[0];
                    }
                }
            });
        }
    } catch (e) {
        syncMessage.value = 'Failed to scrape docs directly. Using cached Centipid catalog.';
    } finally {
        setTimeout(() => {
            isSyncing.value = false;
        }, 800);
    }
};
</script>

<template>
    <Head title="Centipid Billing Docs & Naming Conventions Explorer" />

    <AuthenticatedLayout>
        <div class="space-y-6">

            <!-- Top Header & Live Sync Banner -->
            <div class="rounded-2xl p-6 border border-[var(--border-card)] bg-gradient-to-r from-teal-950/40 via-slate-900/60 to-slate-950/80 backdrop-blur-xl relative overflow-hidden shadow-xl">
                <div class="absolute -right-12 -top-12 w-64 h-64 bg-[var(--brand)]/10 rounded-full blur-3xl pointer-events-none"></div>
                
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 relative z-10">
                    <div>
                        <div class="flex items-center gap-3 mb-2">
                            <span class="px-2.5 py-1 rounded-full text-xs font-mono-code font-bold bg-[var(--brand)]/20 text-[var(--brand)] border border-[var(--brand)]/40 flex items-center gap-1.5">
                                <Sparkles class="w-3.5 h-3.5" />
                                Centipid Billing Docs Sync
                            </span>
                            <span class="text-xs font-mono-code text-[var(--text-muted)] flex items-center gap-1">
                                <Clock class="w-3.5 h-3.5" />
                                Last Synced: {{ lastScrapedAt }}
                            </span>
                        </div>
                        <h1 class="text-2xl font-extrabold font-space-grotesk tracking-tight text-[var(--text-main)]">
                            Centipid Documentation & Naming Conventions
                        </h1>
                        <p class="text-xs text-[var(--text-muted)] mt-1 max-w-2xl">
                            Live web-scraped knowledge base from <a href="https://docs.centipidbilling.com" target="_blank" class="text-[var(--brand)] underline hover:opacity-80">docs.centipidbilling.com</a>. Access exact terminology for Subscribers, Packages, Routers, RADIUS, and Payments.
                        </p>
                    </div>

                    <div class="flex items-center gap-3 shrink-0">
                        <button 
                            @click="showCheatsheet = !showCheatsheet"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold border border-[var(--border-card)] bg-[var(--surface-card)] text-[var(--text-main)] hover:bg-[var(--surface-hover)] transition-all flex items-center gap-2"
                        >
                            <ShieldCheck class="w-4 h-4 text-emerald-400" />
                            Naming Conventions Cheatsheet
                        </button>

                        <button 
                            @click="triggerSync"
                            :disabled="isSyncing"
                            class="px-4 py-2 rounded-xl text-xs font-bold bg-[var(--brand)] text-slate-950 hover:brightness-110 transition-all flex items-center gap-2 shadow-lg shadow-[var(--brand)]/20 disabled:opacity-50"
                        >
                            <RefreshCw :class="['w-4 h-4', isSyncing ? 'animate-spin' : '']" />
                            {{ isSyncing ? 'Syncing Docs...' : 'Web Scrape & Sync Docs' }}
                        </button>
                    </div>
                </div>

                <!-- Sync Notification Message -->
                <div v-if="syncMessage" class="mt-4 p-3 rounded-xl bg-[var(--brand)]/15 border border-[var(--brand)]/30 text-xs font-mono-code text-[var(--text-main)] flex items-center gap-2">
                    <CheckCircle2 class="w-4 h-4 text-[var(--brand)] shrink-0" />
                    {{ syncMessage }}
                </div>
            </div>

            <!-- Naming Conventions Cheatsheet Drawer -->
            <div v-if="showCheatsheet" class="rounded-2xl p-5 border border-emerald-500/30 bg-emerald-950/20 backdrop-blur-xl space-y-4">
                <div class="flex items-center justify-between border-b border-emerald-500/20 pb-3">
                    <div class="flex items-center gap-2">
                        <ShieldCheck class="w-5 h-5 text-emerald-400" />
                        <h3 class="font-extrabold text-sm font-space-grotesk text-emerald-300 uppercase tracking-wide">
                            Centipid Billing Naming Conventions Matrix
                        </h3>
                    </div>
                    <button @click="showCheatsheet = false" class="text-xs font-mono text-emerald-400 hover:underline">Close ✕</button>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                    <div class="p-3 rounded-xl bg-slate-900/60 border border-slate-800 space-y-1">
                        <div class="font-bold text-[var(--brand)] font-mono">Subscriber (not "Customer")</div>
                        <p class="text-[var(--text-muted)]">Types: <code class="text-amber-300">Hotspot</code>, <code class="text-cyan-300">PPPoE</code>, <code class="text-emerald-300">Binding</code>. Identified by <code class="text-slate-300">account_number</code>.</p>
                    </div>

                    <div class="p-3 rounded-xl bg-slate-900/60 border border-slate-800 space-y-1">
                        <div class="font-bold text-[var(--brand)] font-mono">Package (not "Plan")</div>
                        <p class="text-[var(--text-muted)]">Commercial terms: price, duration, bandwidth limits (<code class="text-cyan-300">speed_upload_mbps</code>, <code class="text-cyan-300">speed_download_mbps</code>), device limits.</p>
                    </div>

                    <div class="p-3 rounded-xl bg-slate-900/60 border border-slate-800 space-y-1">
                        <div class="font-bold text-[var(--brand)] font-mono">Router & NAS</div>
                        <p class="text-[var(--text-muted)]">Network Access Server (<code class="text-amber-300">MikroTik</code>). Handles RADIUS authentication, health, reachability.</p>
                    </div>
                </div>
            </div>

            <!-- Search Bar & Category Tabs -->
            <div class="space-y-4">
                <div class="flex flex-col sm:flex-row items-center gap-3">
                    <div class="relative flex-1 w-full">
                        <Search class="w-4 h-4 absolute left-3.5 top-3 text-[var(--text-muted)]" />
                        <input 
                            v-model="search"
                            type="text" 
                            placeholder="Search scraped Centipid documentation (e.g. RADIUS, PPPoE, Vouchers, Payments)..." 
                            class="w-full pl-10 pr-4 py-2.5 rounded-xl text-xs bg-[var(--surface-card)] border border-[var(--border-card)] text-[var(--text-main)] placeholder-[var(--text-muted)] focus:outline-none focus:border-[var(--brand)] transition-all"
                        />
                    </div>
                    <span class="text-xs font-mono-code text-[var(--text-muted)] shrink-0">
                        Showing {{ filteredDocs.length }} of {{ totalDocs }} pages
                    </span>
                </div>

                <!-- Category Tabs -->
                <div class="flex items-center gap-2 overflow-x-auto pb-2 scrollbar-none">
                    <button 
                        v-for="cat in categories"
                        :key="cat"
                        @click="filterCategory(cat)"
                        :class="[
                            'px-3 py-1.5 rounded-xl text-xs font-bold transition-all shrink-0 border',
                            activeCategory === cat 
                                ? 'bg-[var(--brand)]/20 text-[var(--brand)] border-[var(--brand)]/40 shadow-sm' 
                                : 'bg-[var(--surface-card)] text-[var(--text-muted)] border-[var(--border-card)] hover:text-[var(--text-main)]'
                        ]"
                    >
                        {{ cat }}
                    </button>
                </div>
            </div>

            <!-- Master-Detail Documentation Viewer -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 min-h-[550px]">
                
                <!-- Left Navigation List -->
                <div class="lg:col-span-4 space-y-2 max-h-[600px] overflow-y-auto pr-1">
                    <div 
                        v-for="doc in filteredDocs"
                        :key="doc.slug"
                        @click="selectDoc(doc)"
                        :class="[
                            'p-3.5 rounded-xl border transition-all cursor-pointer space-y-1 relative group',
                            activeDoc && activeDoc.slug === doc.slug
                                ? 'bg-[var(--brand)]/10 border-[var(--brand)]/40 text-[var(--text-main)] shadow-md'
                                : 'bg-[var(--surface-card)] border-[var(--border-card)] text-[var(--text-muted)] hover:bg-[var(--surface-hover)] hover:text-[var(--text-main)]'
                        ]"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="px-2 py-0.5 rounded text-[10px] font-mono-code font-bold bg-slate-900/60 text-[var(--brand)] border border-[var(--border-card)]">
                                {{ doc.category }}
                            </span>
                            <ExternalLink class="w-3 h-3 opacity-40 group-hover:opacity-100 transition-opacity" />
                        </div>
                        <h4 class="font-bold text-xs font-space-grotesk text-[var(--text-main)] line-clamp-1">
                            {{ doc.title }}
                        </h4>
                        <p class="text-[11px] text-[var(--text-muted)] line-clamp-2 leading-relaxed">
                            {{ doc.description || 'No description provided.' }}
                        </p>
                    </div>

                    <div v-if="filteredDocs.length === 0" class="p-8 text-center border border-dashed border-[var(--border-card)] rounded-xl text-xs text-[var(--text-muted)]">
                        No documentation found matching "{{ search }}".
                    </div>
                </div>

                <!-- Right Document Details Reader -->
                <div class="lg:col-span-8 rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-6 space-y-6 flex flex-col justify-between backdrop-blur-xl">
                    <div v-if="activeDoc" class="space-y-6">
                        
                        <!-- Doc Header -->
                        <div class="border-b border-[var(--border-card)] pb-4 space-y-2">
                            <div class="flex items-center justify-between gap-4">
                                <span class="px-2.5 py-1 rounded-full text-xs font-mono-code font-bold bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30">
                                    {{ activeDoc.category }}
                                </span>

                                <a 
                                    :href="activeDoc.url" 
                                    target="_blank" 
                                    class="text-xs font-mono-code text-[var(--brand)] hover:underline flex items-center gap-1"
                                >
                                    Open on docs.centipidbilling.com
                                    <ExternalLink class="w-3.5 h-3.5" />
                                </a>
                            </div>

                            <h2 class="text-xl font-extrabold font-space-grotesk text-[var(--text-main)]">
                                {{ activeDoc.title }}
                            </h2>

                            <p class="text-xs text-[var(--text-muted)] italic">
                                {{ activeDoc.description }}
                            </p>
                        </div>

                        <!-- Markdown Content Box -->
                        <div class="prose prose-invert max-w-none text-xs text-[var(--text-main)] space-y-4 leading-relaxed font-sans">
                            <div class="whitespace-pre-wrap font-mono-code text-[11.5px] bg-slate-950/80 p-4 rounded-xl border border-[var(--border-card)] text-slate-200 overflow-x-auto">
                                {{ activeDoc.content_markdown }}
                            </div>
                        </div>

                    </div>

                    <div v-else class="flex flex-col items-center justify-center h-full py-16 text-center space-y-3">
                        <BookOpen class="w-12 h-12 text-[var(--text-muted)] opacity-40" />
                        <p class="text-xs text-[var(--text-muted)]">Select a document from the left list to read its contents.</p>
                    </div>

                    <!-- Footer Note -->
                    <div class="border-t border-[var(--border-card)] pt-3 text-[11px] text-[var(--text-muted)] flex items-center justify-between font-mono-code">
                        <span>Source: {{ activeDoc?.url || 'https://docs.centipidbilling.com' }}</span>
                        <span>Auto-scraped & cached</span>
                    </div>
                </div>

            </div>

        </div>
    </AuthenticatedLayout>
</template>
