<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import axios from 'axios';
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Activity, RefreshCw, Search, Wifi, Radio, Ticket, Smartphone, XCircle } from 'lucide-vue-next';

const sessions = ref([]);
const loading = ref(true);
const refreshing = ref(false);
const error = ref('');
const search = ref('');
const type = ref('live');
const metaCounts = ref({
    live_total: 0,
    pppoe_count: 0,
    hotspot_count: 0,
    voucher_count: 0,
    voucher_connected_count: 0,
    voucher_offline_count: 0,
    mpesa_count: 0,
    mpesa_connected_count: 0,
    mpesa_offline_count: 0,
});
let pollTimer;

const visibleSessions = computed(() => {
    const term = search.value.trim().toLowerCase();
    if (!term) return sessions.value;

    return sessions.value.filter((session) => [
        session.username,
        session.voucher_code,
        session.msisdn,
        session.client_ip,
        session.client_mac,
        session.router_name,
        session.site_name,
        session.package_name,
        session.access_type,
        session.session_source,
    ].some((value) => String(value || '').toLowerCase().includes(term)));
});

const loadSessions = async (silent = false) => {
    if (!silent) loading.value = true;
    refreshing.value = true;
    error.value = '';

    try {
        const response = await axios.get('/api/sessions/active', { params: { type: type.value } });
        sessions.value = response.data.sessions || [];
        metaCounts.value = {
            live_total: response.data.live_total ?? 0,
            pppoe_count: response.data.pppoe_count ?? 0,
            hotspot_count: response.data.hotspot_count ?? 0,
            voucher_count: response.data.voucher_count ?? 0,
            voucher_connected_count: response.data.voucher_connected_count ?? 0,
            voucher_offline_count: response.data.voucher_offline_count ?? 0,
            mpesa_count: response.data.mpesa_count ?? 0,
            mpesa_connected_count: response.data.mpesa_connected_count ?? 0,
            mpesa_offline_count: response.data.mpesa_offline_count ?? 0,
        };
        if (response.data.errors?.length) error.value = response.data.errors.join(' ');
    } catch (requestError) {
        error.value = requestError.response?.data?.message || 'Unable to load active sessions.';
    } finally {
        loading.value = false;
        refreshing.value = false;
    }
};

const setType = (nextType) => {
    type.value = nextType;
    loadSessions();
};

const terminate = async (session) => {
    if (!session.can_terminate) return;
    if (!window.confirm(`Terminate the ${session.access_type} session for ${session.username || 'this user'}?`)) return;

    try {
        const endpoint = session.access_type === 'pppoe'
            ? '/api/sessions/pppoe/terminate'
            : '/api/sessions/hotspot/terminate';
        const payload = session.access_type === 'pppoe'
            ? { acctuniqueid: session.acctuniqueid || session.termination_key }
            : { site_id: session.site_id, session_id: session.session_id };

        await axios.post(endpoint, payload);
        await loadSessions(true);
    } catch (requestError) {
        error.value = requestError.response?.data?.message || 'Unable to terminate this session.';
    }
};

const formatDuration = (seconds) => {
    if (seconds === null || seconds === undefined) return '—';
    const total = Number(seconds);
    if (isNaN(total) || total < 0) return '—';
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    return hours ? `${hours}h ${minutes}m` : `${minutes}m`;
};

const formatBytes = (bytes) => {
    if (bytes === null || bytes === undefined) return '—';
    const value = Number(bytes);
    if (isNaN(value)) return '—';
    if (value < 1024 * 1024) return `${Math.round(value / 1024)} KB`;
    return `${(value / 1024 / 1024).toFixed(1)} MB`;
};

const badgeClass = (accessType) => ({
    pppoe: 'bg-cyan-500/15 text-cyan-300 border-cyan-500/30',
    hotspot: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
    voucher: 'bg-violet-500/15 text-violet-300 border-violet-500/30',
    mpesa: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
}[accessType] || 'bg-slate-500/15 text-slate-300 border-slate-500/30');

onMounted(() => {
    loadSessions();
    pollTimer = window.setInterval(() => loadSessions(true), 10000);
});

onBeforeUnmount(() => window.clearInterval(pollTimer));
</script>

<template>
    <Head title="Active Sessions" />
    <AuthenticatedLayout>
        <div class="space-y-6">
            <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500">Network operations</p>
                    <h1 class="mt-1 flex items-center gap-2 text-2xl font-black text-white">
                        <Activity class="h-6 w-6 text-[var(--brand)]" /> Active Sessions
                    </h1>
                    <p class="mt-1 text-xs text-slate-400">Live PPPoE, Hotspot, voucher, and M-Pesa access visibility.</p>
                </div>
                <button @click="loadSessions()" :disabled="refreshing" class="oled-btn-primary flex items-center gap-2 px-4 py-2.5 text-xs">
                    <RefreshCw class="h-4 w-4" :class="refreshing ? 'animate-spin' : ''" /> Refresh
                </button>
            </div>

            <!-- KPI Cards: Truthful separation of live device connections from entitlements -->
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                <div class="oled-card p-4">
                    <div class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Live Connections</div>
                    <div class="mt-1 text-2xl font-black text-emerald-400">{{ metaCounts.live_total }}</div>
                    <div class="mt-1 text-[10px] text-slate-500">Online devices</div>
                </div>
                <div class="oled-card p-4">
                    <div class="text-[10px] font-bold uppercase tracking-widest text-slate-500">PPPoE (RADIUS)</div>
                    <div class="mt-1 text-2xl font-black text-cyan-400">{{ metaCounts.pppoe_count }}</div>
                    <div class="mt-1 text-[10px] text-slate-500">Live subscriber sessions</div>
                </div>
                <div class="oled-card p-4">
                    <div class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Hotspot (RouterOS)</div>
                    <div class="mt-1 text-2xl font-black text-amber-400">{{ metaCounts.hotspot_count }}</div>
                    <div class="mt-1 text-[10px] text-slate-500">Active router sessions</div>
                </div>
                <div class="oled-card p-4">
                    <div class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Vouchers</div>
                    <div class="mt-1 text-2xl font-black text-violet-400">{{ metaCounts.voucher_count }}</div>
                    <div class="mt-1 text-[10px] text-slate-500">
                        <span class="text-emerald-400 font-semibold">{{ metaCounts.voucher_connected_count }} live</span> · {{ metaCounts.voucher_offline_count }} offline
                    </div>
                </div>
                <div class="oled-card p-4 col-span-2 sm:col-span-1">
                    <div class="text-[10px] font-bold uppercase tracking-widest text-slate-500">M-Pesa Hotspot</div>
                    <div class="mt-1 text-2xl font-black text-emerald-400">{{ metaCounts.mpesa_count }}</div>
                    <div class="mt-1 text-[10px] text-slate-500">
                        <span class="text-emerald-400 font-semibold">{{ metaCounts.mpesa_connected_count }} live</span> · {{ metaCounts.mpesa_offline_count }} offline
                    </div>
                </div>
            </div>

            <!-- Filter Tabs & Search -->
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex flex-wrap gap-2">
                    <button v-for="option in [
                        ['live', 'Live Connections'],
                        ['all', 'All Records'],
                        ['pppoe', 'PPPoE'],
                        ['hotspot', 'Hotspot'],
                        ['voucher', 'Vouchers'],
                        ['mpesa', 'M-Pesa']
                    ]" :key="option[0]" @click="setType(option[0])" :class="['rounded-xl border px-3.5 py-2 text-xs font-bold transition-all', type === option[0] ? 'border-[var(--brand)]/40 bg-[var(--brand)]/15 text-[var(--brand)] shadow-sm' : 'border-slate-800 bg-slate-950 text-slate-400 hover:text-white']">
                        {{ option[1] }}
                    </button>
                </div>
                <div class="relative w-full lg:max-w-sm">
                    <Search class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" />
                    <input v-model="search" class="oled-input w-full pl-9 text-xs" placeholder="Search user, IP, MAC, router..." />
                </div>
            </div>

            <div v-if="error" class="flex items-start gap-2 rounded-xl border border-rose-500/30 bg-rose-500/10 p-3 text-xs text-rose-200">
                <XCircle class="h-4 w-4 shrink-0" /> {{ error }}
            </div>

            <!-- Sessions Table -->
            <div class="oled-card overflow-hidden">
                <div v-if="loading" class="p-12 text-center text-xs text-slate-500">Loading active sessions...</div>
                <div v-else-if="!visibleSessions.length" class="p-12 text-center text-xs text-slate-500">No sessions match the current filters.</div>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="border-b border-[var(--border-card)] bg-slate-950/60 text-left uppercase tracking-widest text-slate-500">
                                <th class="px-4 py-3">User & Presence</th>
                                <th class="px-4 py-3">Access & Source</th>
                                <th class="px-4 py-3">Endpoint</th>
                                <th class="px-4 py-3">Package / Router</th>
                                <th class="px-4 py-3">Usage & Traffic</th>
                                <th class="px-4 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--border-card)]">
                            <tr v-for="session in visibleSessions" :key="`${session.session_source}-${session.session_id}`" class="hover:bg-[var(--surface-hover)]">
                                <!-- User & Presence -->
                                <td class="px-4 py-3">
                                    <div class="font-bold text-white">{{ session.username || 'Unknown user' }}</div>
                                    <div v-if="session.msisdn && session.msisdn !== session.username" class="text-[10px] font-mono text-emerald-400/80">
                                        {{ session.msisdn }}
                                    </div>
                                    <div class="mt-0.5 flex items-center gap-1.5 text-[10px]">
                                        <span v-if="session.is_live" class="inline-flex items-center gap-1 text-emerald-400 font-medium">
                                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span> Live / Connected
                                        </span>
                                        <span v-else class="inline-flex items-center gap-1 text-slate-500 font-medium">
                                            <span class="h-1.5 w-1.5 rounded-full bg-slate-600"></span> Entitlement (Offline)
                                        </span>
                                        <span class="text-slate-600">·</span>
                                        <span class="text-slate-500">{{ session.site_name || session.nas_ip || 'Network session' }}</span>
                                    </div>
                                </td>

                                <!-- Access & Source -->
                                <td class="px-4 py-3">
                                    <div class="flex flex-col gap-1 items-start">
                                        <span :class="['inline-flex items-center gap-1 rounded-lg border px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider', badgeClass(session.access_type)]">
                                            <Wifi v-if="session.access_type === 'pppoe'" class="h-3 w-3" />
                                            <Radio v-else-if="session.access_type === 'hotspot'" class="h-3 w-3" />
                                            <Smartphone v-else-if="session.access_type === 'mpesa'" class="h-3 w-3" />
                                            <Ticket v-else class="h-3 w-3" />
                                            {{ session.access_type === 'mpesa' ? 'MPESA' : (session.access_type === 'voucher' ? 'VOUCHER' : session.access_type) }}
                                        </span>
                                        <span class="text-[9px] font-mono text-slate-500">
                                            source: {{ session.session_source || 'unknown' }}
                                        </span>
                                    </div>
                                </td>

                                <!-- Endpoint -->
                                <td class="px-4 py-3 text-slate-300">
                                    <div>{{ session.client_ip || '—' }}</div>
                                    <div class="text-[10px] text-slate-500">{{ session.client_mac || 'No device address' }}</div>
                                </td>

                                <!-- Package / Router -->
                                <td class="px-4 py-3 text-slate-300">
                                    <div>{{ session.package_name || '—' }}</div>
                                    <div class="text-[10px] text-slate-500">{{ session.router_name || 'Global / RADIUS' }}</div>
                                </td>

                                <!-- Usage & Traffic -->
                                <td class="px-4 py-3 text-slate-400">
                                    <div>{{ formatDuration(session.duration_seconds) }}</div>
                                    <div class="text-[10px] text-slate-500">
                                        <template v-if="session.bytes_downloaded !== null">
                                            {{ formatBytes(session.bytes_downloaded) }} down
                                        </template>
                                        <template v-else>
                                            <span class="text-slate-600">—</span>
                                        </template>
                                    </div>
                                </td>

                                <!-- Action -->
                                <td class="px-4 py-3 text-right">
                                    <button v-if="session.can_terminate" @click="terminate(session)" class="rounded-lg border border-rose-500/30 bg-rose-500/10 px-3 py-1.5 text-[10px] font-bold text-rose-300 hover:bg-rose-500/20">
                                        Terminate
                                    </button>
                                    <span v-else class="text-[10px] text-slate-600 font-medium">Entitlement</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
