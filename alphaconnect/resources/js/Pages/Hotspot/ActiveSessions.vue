<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { 
    Activity, 
    Wifi, 
    RefreshCw, 
    Search, 
    UserX, 
    AlertTriangle, 
    Server, 
    Clock, 
    ArrowDownUp, 
    ShieldAlert, 
    CheckCircle2, 
    Radio,
    HardDriveDownload,
    HardDriveUpload
} from 'lucide-vue-next';

const props = defineProps({
    sites: {
        type: Array,
        default: () => [],
    },
    selectedSite: {
        type: Object,
        default: null,
    },
    sessions: {
        type: Array,
        default: () => [],
    },
    error: {
        type: String,
        default: null,
    },
    filters: {
        type: Object,
        default: () => ({ site_id: null, search: '' }),
    },
});

const searchQuery = ref(props.filters.search || '');
const isAutoRefresh = ref(false);
const refreshInterval = ref(null);
const isRefreshing = ref(false);

// Kick Modal State
const showKickModal = ref(false);
const sessionToKick = ref(null);
const isKicking = ref(false);

const changeSite = (siteId) => {
    router.get(route('hotspot.sessions.index'), { site_id: siteId }, { preserveState: false });
};

const refreshData = () => {
    isRefreshing.value = true;
    router.reload({
        only: ['sessions', 'error'],
        preserveScroll: true,
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
};

const toggleAutoRefresh = () => {
    isAutoRefresh.value = !isAutoRefresh.value;
    if (isAutoRefresh.value) {
        refreshInterval.value = setInterval(() => {
            refreshData();
        }, 10000); // 10 seconds
    } else if (refreshInterval.value) {
        clearInterval(refreshInterval.value);
        refreshInterval.value = null;
    }
};

onMounted(() => {
    // Clean initial state
});

onUnmounted(() => {
    if (refreshInterval.value) {
        clearInterval(refreshInterval.value);
    }
});

// Client-side search and filtering
const filteredSessions = computed(() => {
    if (!searchQuery.value.trim()) {
        return props.sessions;
    }
    const q = searchQuery.value.toLowerCase().trim();
    return props.sessions.filter(s => 
        (s.user && s.user.toLowerCase().includes(q)) ||
        (s.address && s.address.toLowerCase().includes(q)) ||
        (s.mac_address && s.mac_address.toLowerCase().includes(q)) ||
        (s.server && s.server.toLowerCase().includes(q)) ||
        (s.login_by && s.login_by.toLowerCase().includes(q))
    );
});

// Telemetry aggregates
const totalBytesIn = computed(() => {
    const sum = props.sessions.reduce((acc, s) => acc + (s.bytes_in || 0), 0);
    return formatBytes(sum);
});

const totalBytesOut = computed(() => {
    const sum = props.sessions.reduce((acc, s) => acc + (s.bytes_out || 0), 0);
    return formatBytes(sum);
});

function formatBytes(bytes) {
    if (bytes >= 1073741824) return (bytes / 1073741824).toFixed(2) + ' GB';
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB';
    return bytes + ' B';
}

const confirmKick = (session) => {
    sessionToKick.value = session;
    showKickModal.value = true;
};

const executeKick = () => {
    if (!props.selectedSite || !sessionToKick.value) return;

    isKicking.value = true;
    router.delete(route('hotspot.sessions.destroy', {
        site: props.selectedSite.id,
        sessionId: sessionToKick.value.id,
    }), {
        preserveScroll: true,
        onSuccess: () => {
            showKickModal.value = false;
            sessionToKick.value = null;
            refreshData();
        },
        onFinish: () => {
            isKicking.value = false;
        },
    });
};
</script>

<template>
    <Head title="Live HotSpot Sessions" />

    <AuthenticatedLayout>
        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <div class="p-2.5 rounded-xl bg-[var(--brand)]/15 border border-[var(--brand)]/30 text-[var(--brand)]">
                            <Activity class="w-6 h-6 animate-pulse" />
                        </div>
                        <div>
                            <h1 class="text-2xl font-black tracking-tight text-[var(--text-main)] flex items-center gap-2">
                                Live Active Sessions
                            </h1>
                            <p class="text-xs text-[var(--text-muted)] mt-0.5">
                                Real-time MikroTik RouterOS captive portal sessions, bandwidth consumption, and client control.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <!-- Auto-refresh button -->
                    <button 
                        @click="toggleAutoRefresh" 
                        :class="[
                            'px-3 py-2 rounded-xl text-xs font-bold border transition-all flex items-center gap-2',
                            isAutoRefresh 
                                ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30 ring-1 ring-emerald-500/20' 
                                : 'bg-slate-900/80 text-[var(--text-muted)] border-[var(--border-card)] hover:text-white'
                        ]"
                    >
                        <Radio class="w-3.5 h-3.5" :class="{ 'animate-pulse text-emerald-400': isAutoRefresh }" />
                        <span>{{ isAutoRefresh ? 'Auto (10s)' : 'Auto-refresh Off' }}</span>
                    </button>

                    <!-- Refresh Button -->
                    <button 
                        @click="refreshData" 
                        :disabled="isRefreshing"
                        class="oled-btn-primary px-3.5 py-2 text-xs font-bold flex items-center gap-2 disabled:opacity-50"
                    >
                        <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': isRefreshing }" />
                        <span>{{ isRefreshing ? 'Refreshing...' : 'Refresh Now' }}</span>
                    </button>
                </div>
            </div>

            <!-- Site Switcher & Diagnostics Banner -->
            <div class="oled-card p-4">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div class="flex flex-col sm:flex-row sm:items-center gap-3 flex-1">
                        <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wider whitespace-nowrap">
                            Select Hotspot Site:
                        </label>
                        <select 
                            :value="selectedSite?.id || ''" 
                            @change="changeSite($event.target.value)"
                            class="oled-input text-xs font-semibold py-2 px-3 w-full sm:w-80 bg-slate-950 border-[var(--border-card)] rounded-xl"
                        >
                            <option v-if="!sites.length" value="" disabled>No active sites found</option>
                            <option v-for="s in sites" :key="s.id" :value="s.id">
                                {{ s.name }} ({{ s.site_code }}) - Router: {{ s.router_name }}
                            </option>
                        </select>
                    </div>

                    <div v-if="selectedSite" class="flex flex-wrap items-center gap-3 text-xs">
                        <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-900 border border-slate-800">
                            <Server class="w-3.5 h-3.5 text-slate-400" />
                            <span class="text-slate-400 font-medium">Router:</span>
                            <span class="font-bold text-white">{{ selectedSite.router_name }}</span>
                        </div>
                        <div v-if="selectedSite.server_name" class="flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-900 border border-slate-800">
                            <Wifi class="w-3.5 h-3.5 text-[var(--brand)]" />
                            <span class="text-slate-400 font-medium">Server:</span>
                            <span class="font-bold text-[var(--brand)]">{{ selectedSite.server_name }}</span>
                        </div>
                    </div>
                </div>

                <!-- Router Connection Error Alert -->
                <div v-if="error" class="mt-4 p-3.5 rounded-xl bg-rose-500/10 border border-rose-500/30 flex items-start gap-3">
                    <AlertTriangle class="w-5 h-5 text-rose-400 shrink-0 mt-0.5" />
                    <div class="text-xs space-y-1">
                        <p class="font-bold text-rose-300">Router Connectivity Error</p>
                        <p class="text-rose-200/80">{{ error }}</p>
                        <p class="text-[11px] text-slate-400 pt-1">
                            Ensure the MikroTik router is online, port 8728 (or SSL 8729) is accessible, and credentials match the Router profile settings.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Metric Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="oled-card p-4 flex items-center justify-between">
                    <div>
                        <div class="text-2xl font-black text-white tracking-tight">
                            {{ sessions.length }}
                        </div>
                        <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wider mt-1">
                            Active HotSpot Clients
                        </div>
                    </div>
                    <div class="p-3 rounded-xl bg-[var(--brand)]/10 text-[var(--brand)] border border-[var(--brand)]/20">
                        <Wifi class="w-5 h-5" />
                    </div>
                </div>

                <div class="oled-card p-4 flex items-center justify-between">
                    <div>
                        <div class="text-2xl font-black text-emerald-400 tracking-tight">
                            {{ totalBytesOut }}
                        </div>
                        <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wider mt-1">
                            Total Download (Rx)
                        </div>
                    </div>
                    <div class="p-3 rounded-xl bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                        <HardDriveDownload class="w-5 h-5" />
                    </div>
                </div>

                <div class="oled-card p-4 flex items-center justify-between">
                    <div>
                        <div class="text-2xl font-black text-cyan-400 tracking-tight">
                            {{ totalBytesIn }}
                        </div>
                        <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wider mt-1">
                            Total Upload (Tx)
                        </div>
                    </div>
                    <div class="p-3 rounded-xl bg-cyan-500/10 text-cyan-400 border border-cyan-500/20">
                        <HardDriveUpload class="w-5 h-5" />
                    </div>
                </div>

                <div class="oled-card p-4 flex items-center justify-between">
                    <div>
                        <div class="text-2xl font-black tracking-tight" :class="error ? 'text-rose-400' : 'text-emerald-400'">
                            {{ error ? 'Disconnected' : (selectedSite ? 'Connected' : 'N/A') }}
                        </div>
                        <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wider mt-1">
                            RouterOS Link Status
                        </div>
                    </div>
                    <div class="p-3 rounded-xl border" :class="error ? 'bg-rose-500/10 text-rose-400 border-rose-500/20' : 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20'">
                        <CheckCircle2 v-if="!error" class="w-5 h-5" />
                        <ShieldAlert v-else class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Search & Table Card -->
            <div class="oled-card overflow-hidden">
                <div class="p-4 border-b border-[var(--border-card)] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <h2 class="text-sm font-extrabold text-[var(--text-main)] uppercase tracking-wider">
                            Active User Sessions
                        </h2>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30">
                            {{ filteredSessions.length }}
                        </span>
                    </div>

                    <div class="relative w-full sm:w-72">
                        <Search class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2" />
                        <input 
                            v-model="searchQuery" 
                            type="text" 
                            placeholder="Search user, IP, MAC address..." 
                            class="oled-input pl-9 text-xs w-full py-1.5 rounded-xl"
                        />
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="border-b border-[var(--border-card)] bg-slate-950/60">
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">User / Code</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">IP Address</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">MAC Address</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Uptime</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Time Left</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Downloaded (Rx)</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Uploaded (Tx)</th>
                                <th class="px-4 py-3 text-right font-bold text-[var(--text-muted)] uppercase tracking-widest">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--border-card)]">
                            <tr v-for="session in filteredSessions" :key="session.id" class="hover:bg-[var(--surface-hover)] transition-colors">
                                <td class="px-4 py-3.5">
                                    <div class="font-extrabold text-[var(--text-main)] tracking-wide flex items-center gap-1.5">
                                        <span>{{ session.user || 'Anonymous' }}</span>
                                        <span v-if="session.login_by" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-800 text-slate-400 border border-slate-700">
                                            {{ session.login_by }}
                                        </span>
                                    </div>
                                    <div v-if="session.server" class="text-[10px] text-slate-500 mt-0.5">
                                        Server: {{ session.server }}
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 font-mono text-slate-300">
                                    {{ session.address || '—' }}
                                </td>
                                <td class="px-4 py-3.5 font-mono text-slate-400 text-[11px]">
                                    {{ session.mac_address || '—' }}
                                </td>
                                <td class="px-4 py-3.5 text-slate-300 flex items-center gap-1">
                                    <Clock class="w-3 h-3 text-slate-500" />
                                    <span>{{ session.uptime }}</span>
                                </td>
                                <td class="px-4 py-3.5 text-[var(--brand)] font-semibold">
                                    {{ session.session_time_left }}
                                </td>
                                <td class="px-4 py-3.5 text-emerald-400 font-semibold font-mono">
                                    {{ session.bytes_out_formatted }}
                                </td>
                                <td class="px-4 py-3.5 text-cyan-400 font-semibold font-mono">
                                    {{ session.bytes_in_formatted }}
                                </td>
                                <td class="px-4 py-3.5 text-right">
                                    <button 
                                        @click="confirmKick(session)" 
                                        class="px-2.5 py-1.5 rounded-lg text-[10px] font-bold bg-rose-500/15 text-rose-300 border border-rose-500/30 hover:bg-rose-500/25 transition-all inline-flex items-center gap-1"
                                    >
                                        <UserX class="w-3 h-3" />
                                        <span>Kick</span>
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!filteredSessions.length">
                                <td colspan="8" class="px-4 py-16 text-center text-[var(--text-muted)] space-y-2">
                                    <Wifi class="w-8 h-8 mx-auto text-slate-600 mb-2" />
                                    <div class="font-bold text-slate-400">No active HotSpot sessions</div>
                                    <p class="text-xs text-slate-600 max-w-sm mx-auto">
                                        {{ error ? 'Could not retrieve active sessions due to router connection issues.' : 'There are currently no authenticated users connected to this hotspot gateway.' }}
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Kick Confirmation Modal -->
        <div v-if="showKickModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm">
            <div class="oled-card max-w-md w-full p-6 space-y-4 border border-rose-500/30 shadow-2xl animate-in fade-in zoom-in-95">
                <div class="flex items-center gap-3 text-rose-400">
                    <div class="p-2.5 rounded-xl bg-rose-500/10 border border-rose-500/20">
                        <UserX class="w-6 h-6" />
                    </div>
                    <div>
                        <h3 class="text-base font-black text-white">Disconnect Session</h3>
                        <p class="text-xs text-slate-400">Force disconnect user from HotSpot</p>
                    </div>
                </div>

                <div v-if="sessionToKick" class="p-3.5 rounded-xl bg-slate-950 border border-slate-800 text-xs space-y-2 font-mono">
                    <div class="flex justify-between">
                        <span class="text-slate-500">Username/Code:</span>
                        <span class="text-white font-bold">{{ sessionToKick.user }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500">IP Address:</span>
                        <span class="text-cyan-300">{{ sessionToKick.address }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500">MAC Address:</span>
                        <span class="text-slate-300">{{ sessionToKick.mac_address }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500">Uptime:</span>
                        <span class="text-slate-300">{{ sessionToKick.uptime }}</span>
                    </div>
                </div>

                <p class="text-xs text-slate-400">
                    Are you sure you want to terminate this session? The user will be immediately logged off and must re-authenticate on the captive portal to regain internet access.
                </p>

                <div class="flex justify-end gap-3 pt-2">
                    <button 
                        @click="showKickModal = false" 
                        type="button" 
                        class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-800 text-slate-400 hover:text-white"
                    >
                        Cancel
                    </button>
                    <button 
                        @click="executeKick" 
                        :disabled="isKicking"
                        type="button" 
                        class="px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-500 text-white flex items-center gap-2 disabled:opacity-50"
                    >
                        <UserX class="w-3.5 h-3.5" />
                        <span>{{ isKicking ? 'Disconnecting...' : 'Disconnect User' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
