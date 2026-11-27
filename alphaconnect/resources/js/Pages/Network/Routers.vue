<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    Activity,
    Plus,
    RotateCw,
    Search,
    ChevronDown,
    MoreVertical,
    HardDrive,
    Wifi,
    Radio,
    Shield,
    CheckCircle2,
    XCircle,
    AlertTriangle,
    Layers,
    Clock,
    ArrowUpRight,
    Play,
    Zap,
    Cpu,
    ExternalLink,
    Trash2,
    Settings,
} from 'lucide-vue-next';

const props = defineProps({
    routers: Object,
    filters: Object,
    statuses: Array,
    counts: Object,
    headerSummary: Object,
    tenantName: String,
});

const search = ref(props.filters.search || '');
const status = ref(props.filters.status || 'all');
const service = ref(props.filters.service || 'all');
const activeTab = ref('routers'); // 'routers' or 'payments'
const isRefreshing = ref(false);
const activeDropdownId = ref(null);
const simulationLoading = ref(false);

const toggleDropdown = (id, event) => {
    event?.stopPropagation();
    activeDropdownId.value = activeDropdownId.value === id ? null : id;
};

const closeDropdowns = () => {
    activeDropdownId.value = null;
};

const applyFilters = () => {
    router.get(route('routers.index'), {
        search: search.value,
        status: status.value,
        service: service.value,
    }, {
        preserveState: true,
        replace: true,
    });
};

const refreshData = () => {
    isRefreshing.value = true;
    router.reload({
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
};

const triggerSimulation = async (routerItem, action) => {
    simulationLoading.value = true;
    try {
        const response = await fetch(route('routers.simulate', routerItem.id), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            },
            body: JSON.stringify({ action }),
        });
        const data = await response.json();
        router.reload({ preserveScroll: true });
    } catch (e) {
        console.error('Simulation error:', e);
    } finally {
        simulationLoading.value = false;
        closeDropdowns();
    }
};

const confirmDelete = (routerItem) => {
    if (confirm(`Are you sure you want to remove router "${routerItem.name}"? This cannot be undone.`)) {
        router.delete(route('routers.destroy', routerItem.id), {
            preserveScroll: true,
        });
    }
};

const switchViewTab = (tab) => {
    activeTab.value = tab;
    if (tab === 'payments') {
        router.visit(route('payments.index'));
    }
};
</script>

<template>
    <Head title="MikroTik Routers — ALPHACONNECT" />

    <AuthenticatedLayout @click="closeDropdowns">
        <div class="space-y-6 max-w-7xl mx-auto pb-12">
            <!-- Top Header Matching routers.png & routerstab.png -->
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between border-b border-[var(--border-card)] pb-5">
                <div>
                    <h1 class="text-3xl font-extrabold tracking-tight text-[var(--text-main)] flex items-center gap-3">
                        MikroTik Routers
                    </h1>
                    <!-- Inline metric subtitle -->
                    <div class="mt-2 flex items-center gap-2 text-xs text-[var(--text-muted)] font-mono">
                        <span class="inline-flex items-center gap-1.5 text-emerald-400 font-semibold">
                            <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                            {{ headerSummary?.online ?? 1 }} online
                        </span>
                        <span class="text-slate-600">·</span>
                        <span class="text-slate-400 font-medium">{{ headerSummary?.offline ?? 0 }} offline</span>
                        <span class="text-slate-600">·</span>
                        <span class="text-slate-300 font-semibold">{{ headerSummary?.live_sessions ?? 7 }} live sessions</span>
                        <span class="text-slate-600">·</span>
                        <span class="text-slate-300 font-semibold">{{ headerSummary?.down_mbps ?? 3.1 }} Mbps down across uplinks</span>
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    <!-- Refresh Button -->
                    <button
                        @click="refreshData"
                        :disabled="isRefreshing"
                        title="Refresh router metrics"
                        class="p-2.5 rounded-xl border border-[var(--border-card)] bg-[#12141a] hover:bg-[#1c202a] text-[var(--text-muted)] hover:text-white transition-all duration-200"
                    >
                        <RotateCw :class="['h-4 w-4', isRefreshing ? 'animate-spin text-[var(--brand)]' : '']" />
                    </button>

                    <!-- Add Router Gold CTA Button -->
                    <Link
                        :href="route('routers.create')"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#F59E0B] hover:bg-[#D97706] text-black font-bold text-xs tracking-wide shadow-lg shadow-amber-500/20 hover:scale-[1.02] active:scale-[0.98] transition-all"
                    >
                        <Plus class="h-4 w-4 stroke-[2.5]" /> Add Router
                    </Link>

                    <!-- Tenant Selector Pill -->
                    <div class="hidden sm:flex items-center gap-2 px-3 py-2 rounded-xl bg-[#12141a] border border-[var(--border-card)] text-xs text-slate-300">
                        <div class="h-5 w-5 rounded-full bg-amber-500/20 text-amber-400 font-bold text-[10px] flex items-center justify-center">
                            {{ tenantName?.charAt(0) || 'A' }}
                        </div>
                        <span class="font-semibold">{{ tenantName || 'AlphaConnect' }}</span>
                    </div>
                </div>
            </div>

            <!-- Tab Switcher: Routers / Payments -->
            <div class="flex items-center gap-2">
                <button
                    @click="switchViewTab('routers')"
                    :class="[
                        'px-5 py-2 rounded-xl text-xs font-bold transition-all',
                        activeTab === 'routers'
                            ? 'bg-[#F59E0B] text-black shadow-md shadow-amber-500/20'
                            : 'bg-[#12141a] text-slate-400 border border-[var(--border-card)] hover:text-white'
                    ]"
                >
                    Routers
                </button>
                <button
                    @click="switchViewTab('payments')"
                    :class="[
                        'px-5 py-2 rounded-xl text-xs font-bold transition-all',
                        activeTab === 'payments'
                            ? 'bg-[#F59E0B] text-black shadow-md shadow-amber-500/20'
                            : 'bg-[#12141a] text-slate-400 border border-[var(--border-card)] hover:text-white'
                    ]"
                >
                    Payments
                </button>
            </div>

            <!-- Filter and Search Bar -->
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 bg-[#0d0f14] p-3 rounded-2xl border border-[var(--border-card)]">
                <div class="relative flex-1">
                    <Search class="absolute left-3.5 top-3 h-4 w-4 text-slate-500" />
                    <input
                        v-model="search"
                        @input="applyFilters"
                        placeholder="Search by router name, identity, IP, or model..."
                        class="w-full pl-10 pr-4 py-2.5 bg-[#12141a] border border-[#232733] rounded-xl text-xs text-white placeholder-slate-500 focus:outline-none focus:border-amber-500/60"
                    />
                </div>

                <div class="flex items-center gap-2">
                    <select
                        v-model="status"
                        @change="applyFilters"
                        class="bg-[#12141a] border border-[#232733] rounded-xl px-3 py-2.5 text-xs text-slate-300 focus:outline-none focus:border-amber-500"
                    >
                        <option value="all">All Statuses</option>
                        <option value="online">Online</option>
                        <option value="offline">Offline</option>
                        <option value="pending">Pending</option>
                        <option value="disabled">Disabled</option>
                    </select>

                    <select
                        v-model="service"
                        @change="applyFilters"
                        class="bg-[#12141a] border border-[#232733] rounded-xl px-3 py-2.5 text-xs text-slate-300 focus:outline-none focus:border-amber-500"
                    >
                        <option value="all">All Services</option>
                        <option value="hotspot">Hotspot Only</option>
                        <option value="pppoe">PPPoE Only</option>
                    </select>
                </div>
            </div>

            <!-- Router Cards Grid (Matching routers.png & routerstab.png) -->
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
                <div
                    v-for="item in routers.data"
                    :key="item.id"
                    class="group relative bg-[#0b0d12] border border-[#1b1f2b] hover:border-amber-500/30 rounded-2xl p-5 shadow-xl transition-all duration-300 flex flex-col justify-between"
                >
                    <!-- Card Header -->
                    <div>
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <!-- Hardware Thumbnail Visual -->
                                <div class="h-12 w-14 rounded-xl bg-gradient-to-br from-slate-800 to-slate-900 border border-slate-700/60 p-1 flex items-center justify-center shadow-inner">
                                    <div class="relative w-full h-full bg-[#1e2330] rounded-lg flex flex-col items-center justify-center p-1">
                                        <div class="flex gap-1 mb-1">
                                            <span class="h-1 w-1 rounded-full bg-emerald-400"></span>
                                            <span class="h-1 w-1 rounded-full bg-amber-400"></span>
                                            <span class="h-1 w-1 rounded-full bg-slate-500"></span>
                                        </div>
                                        <span class="text-[7px] font-mono font-bold text-slate-300 tracking-tighter">MikroTik</span>
                                    </div>
                                </div>

                                <div>
                                    <div class="flex items-center gap-2">
                                        <h2 class="text-base font-bold text-white group-hover:text-amber-400 transition-colors">
                                            {{ item.name }}
                                        </h2>
                                        <span v-if="item.is_default" class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase bg-slate-800 text-slate-400 border border-slate-700">
                                            DEFAULT
                                        </span>
                                    </div>
                                    <div class="text-[11px] font-mono text-slate-400 mt-0.5">
                                        {{ item.tunnel_ip || item.management_ip || '10.16.6.2' }} · {{ item.model }}
                                    </div>
                                    <div class="text-[10px] font-mono text-slate-500 mt-0.5">
                                        · {{ item.architecture }} · <span class="text-emerald-400 font-semibold">{{ item.routeros_version }}</span> · {{ item.license_level }}
                                    </div>
                                </div>
                            </div>

                            <!-- Right Status Pill & 3-dots Menu -->
                            <div class="flex items-center gap-2">
                                <span
                                    v-if="item.status === 'online'"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-500/15 text-emerald-300 border border-emerald-500/30"
                                >
                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                                    ONLINE
                                </span>
                                <span
                                    v-else-if="item.status === 'offline'"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-rose-500/15 text-rose-300 border border-rose-500/30"
                                >
                                    <span class="h-1.5 w-1.5 rounded-full bg-rose-400"></span>
                                    OFFLINE
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-amber-500/15 text-amber-300 border border-amber-500/30"
                                >
                                    <span class="h-1.5 w-1.5 rounded-full bg-amber-400"></span>
                                    PENDING
                                </span>

                                <!-- 3-dots action dropdown button -->
                                <div class="relative">
                                    <button
                                        @click="toggleDropdown(item.id, $event)"
                                        class="p-1 rounded-lg hover:bg-slate-800 text-slate-400 hover:text-white transition-colors"
                                    >
                                        <MoreVertical class="h-4 w-4" />
                                    </button>

                                    <!-- Dropdown Menu -->
                                    <div
                                        v-if="activeDropdownId === item.id"
                                        class="absolute right-0 mt-1 w-44 rounded-xl bg-[#12151e] border border-[#232738] shadow-2xl z-50 py-1 text-xs"
                                        @click.stop
                                    >
                                        <Link
                                            :href="route('routers.show', item.id)"
                                            class="flex items-center gap-2 px-3.5 py-2 text-slate-200 hover:bg-slate-800 hover:text-white"
                                        >
                                            <ExternalLink class="h-3.5 w-3.5 text-amber-400" /> Open Router
                                        </Link>
                                        <button
                                            @click="triggerSimulation(item, 'reprovision')"
                                            class="w-full flex items-center gap-2 px-3.5 py-2 text-left text-slate-200 hover:bg-slate-800 hover:text-white"
                                        >
                                            <RotateCw class="h-3.5 w-3.5 text-blue-400" /> Reprovision
                                        </button>
                                        <button
                                            @click="triggerSimulation(item, 'ping')"
                                            class="w-full flex items-center gap-2 px-3.5 py-2 text-left text-slate-200 hover:bg-slate-800 hover:text-white"
                                        >
                                            <Zap class="h-3.5 w-3.5 text-emerald-400" /> Simulate Heartbeat
                                        </button>
                                        <button
                                            @click="triggerSimulation(item, 'disconnect')"
                                            class="w-full flex items-center gap-2 px-3.5 py-2 text-left text-slate-200 hover:bg-slate-800 hover:text-white"
                                        >
                                            <Activity class="h-3.5 w-3.5 text-amber-400" /> Simulate Disconnect
                                        </button>
                                        <div class="my-1 border-t border-slate-800"></div>
                                        <button
                                            @click="confirmDelete(item)"
                                            class="w-full flex items-center gap-2 px-3.5 py-2 text-left text-rose-400 hover:bg-rose-500/10"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" /> Delete
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 5-Metric Grid Matching routers.png -->
                        <div class="grid grid-cols-5 gap-2 mt-5 py-3 border-y border-[#181c26] text-left">
                            <!-- LIVE -->
                            <div>
                                <div class="text-[9px] uppercase font-bold text-slate-500">LIVE</div>
                                <div class="text-base font-extrabold text-white mt-0.5">{{ item.metrics.live_sessions }}</div>
                                <div class="text-[8px] text-slate-500 truncate mt-0.5">{{ item.metrics.pppoe_sessions }} PPPoE · {{ item.metrics.hotspot_sessions }} hs</div>
                            </div>

                            <!-- CPU -->
                            <div>
                                <div class="text-[9px] uppercase font-bold text-slate-500">CPU</div>
                                <div class="text-base font-extrabold text-white mt-0.5">{{ item.metrics.cpu_pct }}<span class="text-[10px] text-slate-400">%</span></div>
                                <div class="w-full bg-slate-800 h-1 rounded-full mt-1.5 overflow-hidden">
                                    <div class="bg-emerald-400 h-full rounded-full" :style="{ width: `${item.metrics.cpu_pct}%` }"></div>
                                </div>
                            </div>

                            <!-- RAM -->
                            <div>
                                <div class="text-[9px] uppercase font-bold text-slate-500">RAM</div>
                                <div class="text-base font-extrabold text-white mt-0.5">{{ item.metrics.ram_pct }}<span class="text-[10px] text-slate-400">%</span></div>
                                <div class="w-full bg-slate-800 h-1 rounded-full mt-1.5 overflow-hidden">
                                    <div class="bg-emerald-400 h-full rounded-full" :style="{ width: `${item.metrics.ram_pct}%` }"></div>
                                </div>
                            </div>

                            <!-- UPTIME -->
                            <div>
                                <div class="text-[9px] uppercase font-bold text-slate-500">UPTIME</div>
                                <div class="text-sm font-extrabold text-white mt-0.5 truncate">{{ item.metrics.uptime }}</div>
                                <div class="text-[8px] text-slate-500 truncate mt-0.5">{{ item.last_seen_label }}</div>
                            </div>

                            <!-- UPLINK -->
                            <div>
                                <div class="text-[9px] uppercase font-bold text-slate-500">UPLINK</div>
                                <div class="text-sm font-extrabold text-white mt-0.5 truncate">{{ item.metrics.down_mbps }} <span class="text-[9px] text-emerald-400">↓</span></div>
                                <div class="text-[8px] text-slate-500 truncate mt-0.5">↑ {{ item.metrics.up_mbps }}M · {{ item.metrics.uplink_port }}</div>
                            </div>
                        </div>

                        <!-- Status Pills Row Matching routers.png -->
                        <div class="space-y-1.5 mt-3 text-xs">
                            <div class="flex items-center justify-between text-[11px]">
                                <span class="text-[10px] font-bold uppercase text-slate-500">HOTSPOT</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-medium bg-[#1e2333] text-indigo-300">
                                    {{ item.services.hotspot ? 'hotspot active' : 'no hotspot' }}
                                </span>
                            </div>
                            <div class="flex items-center justify-between text-[11px]">
                                <span class="text-[10px] font-bold uppercase text-slate-500">PPPOE</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-medium bg-emerald-950/40 text-emerald-300 border border-emerald-900/40 flex items-center gap-1">
                                    {{ item.services.pppoe ? 'active subscribers >' : 'no expired online >' }}
                                </span>
                            </div>
                            <div class="flex items-center justify-between text-[11px]">
                                <span class="text-[10px] font-bold uppercase text-slate-500">ALERTS</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-medium bg-emerald-950/40 text-emerald-300 border border-emerald-900/40">
                                    none open >
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Card Footer Matching routers.png -->
                    <div class="mt-5 pt-3 border-t border-[#181c26] flex items-center justify-between">
                        <div class="flex items-center gap-1.5">
                            <span v-if="item.services.hotspot" class="px-2 py-0.5 rounded bg-slate-900 text-[9px] font-bold text-slate-400 border border-slate-800">
                                HOTSPOT
                            </span>
                            <span v-if="item.services.pppoe" class="px-2 py-0.5 rounded bg-slate-900 text-[9px] font-bold text-slate-400 border border-slate-800">
                                PPPOE
                            </span>
                        </div>

                        <Link
                            :href="route('routers.show', item.id)"
                            class="text-xs font-semibold text-amber-400 hover:text-amber-300 flex items-center gap-1 group-hover:translate-x-0.5 transition-transform"
                        >
                            Open router →
                        </Link>
                    </div>
                </div>

                <!-- Empty State -->
                <div v-if="!routers.data.length" class="col-span-full bg-[#0d0f14] border border-[#1b1f2b] rounded-2xl p-12 text-center">
                    <HardDrive class="h-10 w-10 text-slate-600 mx-auto mb-3" />
                    <h3 class="text-base font-bold text-white">No routers registered</h3>
                    <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">
                        Add your first MikroTik router to start automated provisioning, captive portal management, and subscriber tracking.
                    </p>
                    <Link
                        :href="route('routers.create')"
                        class="inline-flex items-center gap-2 mt-5 px-4 py-2 rounded-xl bg-amber-500 text-black font-bold text-xs"
                    >
                        <Plus class="h-4 w-4" /> Add Router
                    </Link>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
