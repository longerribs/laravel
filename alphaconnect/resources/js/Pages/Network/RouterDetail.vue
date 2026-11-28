<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    ChevronLeft,
    HardDrive,
    RotateCw,
    Stethoscope,
    Wrench,
    MoreVertical,
    Activity,
    Users,
    TrendingUp,
    Clock,
    Shield,
    Wifi,
    Radio,
    Zap,
    Download,
    Copy,
    Check,
    AlertCircle,
    Server,
    Layers,
    Cpu,
    ArrowDownRight,
    ArrowUpRight,
} from 'lucide-vue-next';

const props = defineProps({
    router: Object,
    kpis: Object,
    sparklines: Object,
    cliCommands: Object,
    events: Array,
});

const activeTab = ref('System');
const timeWindow = ref('24h');
const copied = ref(false);
const isRefreshing = ref(false);

const tabs = [
    { name: 'System' },
    { name: 'Reports' },
    { name: 'Users', count: props.kpis.active_users || 7 },
    { name: 'Events', count: props.events?.length || 49 },
    { name: 'Logs' },
    { name: 'Diagnosis' },
    { name: 'Backups', count: 0 },
    { name: 'Scheduler' },
    { name: 'Script' },
];

const copyCommand = (text) => {
    navigator.clipboard.writeText(text);
    copied.value = true;
    setTimeout(() => { copied.value = false; }, 2000);
};

const refreshRouter = () => {
    isRefreshing.value = true;
    router.reload({
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
};

const triggerAction = async (action) => {
    try {
        await fetch(route('routers.simulate', props.router.id), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            },
            body: JSON.stringify({ action }),
        });
        router.reload({ preserveScroll: true });
    } catch (e) {
        console.error(e);
    }
};
</script>

<template>
    <Head :title="`${router.name} — Router & NAS Detail`" />

    <AuthenticatedLayout>
        <div class="space-y-6 max-w-7xl mx-auto pb-16">
            <!-- Top Breadcrumb & Actions Banner -->
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between border-b border-[var(--border-card)] pb-4">
                <div class="flex items-center gap-3">
                    <Link
                        :href="route('routers.index')"
                        class="p-2 rounded-xl bg-[var(--surface-card)] border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] hover:border-amber-500/40 transition-all"
                    >
                        <ChevronLeft class="h-4 w-4" />
                    </Link>

                    <div>
                        <div class="flex items-center gap-3">
                            <h1 class="text-2xl font-black uppercase tracking-tight text-[var(--text-main)] flex items-center gap-2">
                                <HardDrive class="h-6 w-6 text-amber-500" />
                                {{ router.name }}
                            </h1>
                            <span
                                :class="[
                                    'px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase border',
                                    router.status === 'online'
                                        ? 'bg-emerald-500/15 text-emerald-500 border-emerald-500/30'
                                        : 'bg-rose-500/15 text-rose-500 border-rose-500/30'
                                ]"
                            >
                                {{ router.status }}
                            </span>
                        </div>

                        <!-- Meta Info Row -->
                        <div class="flex flex-wrap items-center gap-2.5 mt-1.5 text-xs font-mono text-[var(--text-muted)]">
                            <span class="bg-[var(--surface-card)] px-2 py-0.5 rounded border border-[var(--border-card)] text-[var(--text-main)]">
                                # {{ router.management_ip || '10.16.6.2' }}:{{ router.api_port || 8728 }}
                            </span>
                            <span class="bg-[var(--surface-card)] px-2 py-0.5 rounded border border-[var(--border-card)]">
                                {{ router.model }}
                            </span>
                            <span class="bg-[var(--surface-card)] px-2 py-0.5 rounded border border-[var(--border-card)] text-emerald-500 font-semibold">
                                RouterOS {{ router.routeros_version }}
                            </span>
                            <span class="bg-[var(--surface-card)] px-2 py-0.5 rounded border border-[var(--border-card)]">
                                Up {{ router.telemetry_live?.uptime || '1d 3h' }}
                            </span>
                            <span class="bg-[var(--surface-card)] px-2 py-0.5 rounded border border-[var(--border-card)] text-amber-500">
                                {{ router.identity }}
                            </span>
                            <span class="bg-[var(--surface-card)] px-2 py-0.5 rounded border border-[var(--border-card)] text-indigo-500">
                                WINBOX vpn.alphaconnect.ke:8408
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Right Action Buttons -->
                <div class="flex items-center gap-2.5">
                    <span class="text-[11px] text-[var(--text-muted)] font-mono hidden sm:inline">
                        auto every 20 min
                    </span>

                    <button
                        @click="refreshRouter"
                        :disabled="isRefreshing"
                        class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-amber-500 text-black font-bold text-xs hover:bg-amber-400 transition-all shadow-md shadow-amber-500/20"
                    >
                        <RotateCw :class="['h-3.5 w-3.5', isRefreshing ? 'animate-spin' : '']" /> Refresh
                    </button>

                    <button
                        @click="triggerAction('ping')"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-[var(--surface-card)] border border-[var(--border-card)] text-xs font-semibold text-[var(--text-main)] hover:border-amber-500/40 transition-all"
                    >
                        <Stethoscope class="h-3.5 w-3.5 text-blue-400" /> Diagnose
                    </button>

                    <button
                        @click="triggerAction('reprovision')"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-[var(--surface-card)] border border-[var(--border-card)] text-xs font-semibold text-[var(--text-main)] hover:border-amber-500/40 transition-all"
                    >
                        <RotateCw class="h-3.5 w-3.5 text-amber-400" /> Reprovision
                    </button>
                </div>
            </div>

            <!-- 6 Top Summary KPI Cards -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                <div class="bg-[var(--surface-card)] border border-[var(--border-card)] p-4 rounded-2xl">
                    <div class="text-[9px] uppercase font-bold text-[var(--text-muted)]">REGISTERED USERS</div>
                    <div class="text-2xl font-black text-[var(--text-main)] mt-1">{{ kpis.registered_users }}</div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">have used this router</div>
                </div>
                <div class="bg-[var(--surface-card)] border border-[var(--border-card)] p-4 rounded-2xl">
                    <div class="text-[9px] uppercase font-bold text-[var(--text-muted)]">ACTIVE USERS</div>
                    <div class="text-2xl font-black text-[var(--text-main)] mt-1">{{ kpis.active_users }}</div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">online now</div>
                </div>
                <div class="bg-[var(--surface-card)] border border-[var(--border-card)] p-4 rounded-2xl">
                    <div class="text-[9px] uppercase font-bold text-[var(--text-muted)]">DATA THIS MONTH</div>
                    <div class="text-2xl font-black text-[var(--text-main)] mt-1">{{ kpis.data_this_month }}</div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">upload + download</div>
                </div>
                <div class="bg-[var(--surface-card)] border border-[var(--border-card)] p-4 rounded-2xl">
                    <div class="text-[9px] uppercase font-bold text-[var(--text-muted)]">REVENUE MTD</div>
                    <div class="text-2xl font-black text-amber-500 mt-1">{{ kpis.revenue_mtd }}</div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">Ksh · this month</div>
                </div>
                <div class="bg-[var(--surface-card)] border border-[var(--border-card)] p-4 rounded-2xl">
                    <div class="text-[9px] uppercase font-bold text-[var(--text-muted)]">UPTIME · 30D</div>
                    <div class="text-2xl font-black text-[var(--text-main)] mt-1">{{ kpis.uptime_30d }}</div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">ICMP availability</div>
                </div>
                <div class="bg-[var(--surface-card)] border border-[var(--border-card)] p-4 rounded-2xl">
                    <div class="text-[9px] uppercase font-bold text-[var(--text-muted)]">HEALTH</div>
                    <div class="text-2xl font-black text-emerald-500 mt-1">{{ kpis.health_score }}</div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">excellent</div>
                </div>
            </div>

            <!-- Live Sparkline Metric Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 bg-[var(--surface-card)] p-3 rounded-2xl border border-[var(--border-card)]">
                <!-- CPU LOAD -->
                <div class="bg-[var(--border-card)] p-3.5 rounded-xl border border-[var(--border-card)]">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] uppercase font-bold text-[var(--text-muted)]">CPU LOAD</span>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-500/10 text-emerald-500 border border-emerald-500/20">NORMAL</span>
                    </div>
                    <div class="text-xl font-black text-[var(--text-main)] mt-1">{{ sparklines.cpu.current }}%</div>
                    <div class="text-[9px] text-[var(--text-muted)] mt-0.5">peak {{ sparklines.cpu.peak }}% · avg {{ sparklines.cpu.avg }}%</div>
                    <!-- Sparkline line -->
                    <div class="mt-2 w-full bg-[var(--surface-card)] h-1 rounded-full overflow-hidden">
                        <div class="bg-emerald-400 h-full rounded-full" :style="{ width: `${sparklines.cpu.current}%` }"></div>
                    </div>
                </div>

                <!-- MEMORY -->
                <div class="bg-[var(--border-card)] p-3.5 rounded-xl border border-[var(--border-card)]">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] uppercase font-bold text-[var(--text-muted)]">MEMORY</span>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-500/10 text-emerald-500 border border-emerald-500/20">NORMAL</span>
                    </div>
                    <div class="text-xl font-black text-[var(--text-main)] mt-1">{{ sparklines.memory.current }}%</div>
                    <div class="text-[9px] text-[var(--text-muted)] mt-0.5">{{ sparklines.memory.used_mb }} MB / {{ sparklines.memory.total_mb }} MB</div>
                    <div class="mt-2 w-full bg-[var(--surface-card)] h-1 rounded-full overflow-hidden">
                        <div class="bg-emerald-400 h-full rounded-full" :style="{ width: `${sparklines.memory.current}%` }"></div>
                    </div>
                </div>

                <!-- PPPOE ONLINE -->
                <div class="bg-[var(--border-card)] p-3.5 rounded-xl border border-[var(--border-card)]">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] uppercase font-bold text-[var(--text-muted)]">PPPOE ONLINE</span>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-[var(--surface-card)] text-[var(--text-muted)] border border-[var(--border-card)]">PEAK 0</span>
                    </div>
                    <div class="text-xl font-black text-[var(--text-main)] mt-1">{{ sparklines.pppoe.current }}</div>
                    <div class="text-[9px] text-[var(--text-muted)] mt-0.5">avg 0 over the window</div>
                    <div class="mt-2 w-full bg-[var(--surface-card)] h-1 rounded-full"></div>
                </div>

                <!-- HOTSPOT LIVE -->
                <div class="bg-[var(--border-card)] p-3.5 rounded-xl border border-[var(--border-card)]">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] uppercase font-bold text-[var(--text-muted)]">HOTSPOT LIVE</span>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-500/10 text-emerald-500 border border-emerald-500/20">PEAK 5</span>
                    </div>
                    <div class="text-xl font-black text-[var(--text-main)] mt-1">{{ sparklines.hotspot.current }}</div>
                    <div class="text-[9px] text-[var(--text-muted)] mt-0.5">avg 5 over the window</div>
                    <div class="mt-2 w-full bg-[var(--surface-card)] h-1 rounded-full overflow-hidden">
                        <div class="bg-emerald-400 h-full rounded-full w-full"></div>
                    </div>
                </div>

                <!-- UPTIME -->
                <div class="bg-[var(--border-card)] p-3.5 rounded-xl border border-[var(--border-card)]">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] uppercase font-bold text-[var(--text-muted)]">UPTIME</span>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-500/10 text-emerald-500 border border-emerald-500/20">STABLE</span>
                    </div>
                    <div class="text-xl font-black text-[var(--text-main)] mt-1 truncate">{{ sparklines.uptime.label }}</div>
                    <div class="text-[9px] text-[var(--text-muted)] mt-0.5">since last reboot</div>
                    <div class="mt-2 w-full bg-[var(--surface-card)] h-1 rounded-full overflow-hidden">
                        <div class="bg-emerald-400 h-full rounded-full w-full"></div>
                    </div>
                </div>
            </div>

            <!-- Tab Navigation Bar -->
            <div class="flex items-center gap-1.5 border-b border-[var(--border-card)] pb-2 overflow-x-auto">
                <button
                    v-for="t in tabs"
                    :key="t.name"
                    @click="activeTab = t.name"
                    :class="[
                        'px-4 py-2 rounded-xl text-xs font-bold whitespace-nowrap transition-all flex items-center gap-1.5',
                        activeTab === t.name
                            ? 'bg-amber-500 text-black shadow-md shadow-amber-500/20'
                            : 'text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--border-card)]'
                    ]"
                >
                    {{ t.name }}
                    <span
                        v-if="t.count !== undefined"
                        :class="[
                            'px-1.5 py-0.5 rounded-full text-[9px]',
                            activeTab === t.name ? 'bg-black text-amber-400' : 'bg-[var(--border-card)] text-[var(--text-muted)]'
                        ]"
                    >
                        {{ t.count }}
                    </span>
                </button>
            </div>

            <!-- Dual-Column Content Split: System Tab -->
            <div v-if="activeTab === 'System'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Left 2/3: Time Filter + 4 Diagnostic Waveform Cards -->
                <div class="lg:col-span-2 space-y-4">
                    <!-- Time Filters -->
                    <div class="flex justify-end gap-1.5">
                        <button
                            v-for="w in ['1h', '24h', '7d', '1m']"
                            :key="w"
                            @click="timeWindow = w"
                            :class="[
                                'px-3 py-1 rounded-lg text-xs font-bold transition-all',
                                timeWindow === w
                                    ? 'bg-[var(--border-card)] text-[var(--text-main)] border border-[var(--border-card)]'
                                    : 'bg-[var(--surface-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] border border-[var(--border-card)]'
                            ]"
                        >
                            {{ w }}
                        </button>
                    </div>

                    <!-- 1. Bandwidth Card -->
                    <div class="bg-[var(--surface-card)] border border-[var(--border-card)] p-5 rounded-2xl">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-[var(--text-main)] flex items-center gap-2">
                                <Radio class="h-4 w-4 text-amber-500" /> Bandwidth
                            </span>
                            <span class="text-[11px] font-mono text-[var(--text-muted)]">
                                <span class="text-amber-500">● ↓ 3.1 Mbps</span> · <span class="text-emerald-500">↑ 0.2 Mbps live</span> · last 24 hours
                            </span>
                        </div>
                        <div class="mt-6 h-28 flex items-center justify-center border border-dashed border-[var(--border-card)] rounded-xl bg-[var(--border-card)]/30 text-xs text-[var(--text-muted)] font-mono">
                            Live Uplink Activity: ether1 [Rx: 3.1 Mbps / Tx: 0.2 Mbps]
                        </div>
                    </div>

                    <!-- 2. CPU, Memory & Disk Utilisation -->
                    <div class="bg-[var(--surface-card)] border border-[var(--border-card)] p-5 rounded-2xl">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-[var(--text-main)] flex items-center gap-2">
                                <Cpu class="h-4 w-4 text-emerald-400" /> CPU, memory & disk
                            </span>
                            <span class="text-[11px] font-mono text-[var(--text-muted)]">
                                Utilisation · last 24 hours
                            </span>
                        </div>
                        <div class="mt-6 h-28 flex items-center justify-center border border-dashed border-[var(--border-card)] rounded-xl bg-[var(--border-card)]/30 text-xs text-[var(--text-muted)] font-mono">
                            CPU Load: 8% (Stable) · RAM: 54.79 MB / 128 MB (42.8%)
                        </div>
                    </div>

                    <!-- 3. SNMP Availability -->
                    <div class="bg-[var(--surface-card)] border border-[var(--border-card)] p-5 rounded-2xl">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-[var(--text-main)] flex items-center gap-2">
                                <Activity class="h-4 w-4 text-blue-400" /> SNMP availability
                            </span>
                            <span class="text-[11px] font-mono text-[var(--text-muted)]">
                                Agent reachability · last 24 hours
                            </span>
                        </div>
                        <div class="mt-6 h-28 flex items-center justify-center border border-dashed border-[var(--border-card)] rounded-xl bg-[var(--border-card)]/30 text-xs text-[var(--text-muted)] font-mono">
                            SNMP Polling Active (Simulated Agent OK)
                        </div>
                    </div>

                    <!-- 4. Packet Loss Card -->
                    <div class="bg-[var(--surface-card)] border border-[var(--border-card)] p-5 rounded-2xl">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-[var(--text-main)] flex items-center gap-2">
                                <AlertCircle class="h-4 w-4 text-amber-500" /> Packet loss
                            </span>
                            <span class="text-[11px] font-mono text-[var(--text-muted)]">
                                ICMP loss · last 24 hours
                            </span>
                        </div>
                        <div class="mt-6 h-28 flex items-center justify-center border border-dashed border-[var(--border-card)] rounded-xl bg-[var(--border-card)]/30 text-xs text-[var(--text-muted)] font-mono">
                            0.0% Packet Loss across 1,440 Probes
                        </div>
                    </div>
                </div>

                <!-- Right 1/3: Health Circular Radial Card -->
                <div class="space-y-4">
                    <div class="bg-[var(--surface-card)] border border-[var(--border-card)] p-6 rounded-2xl flex flex-col justify-between">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-[var(--text-main)] flex items-center gap-2">
                                <Shield class="h-4 w-4 text-amber-400" /> Health
                            </span>
                            <span class="text-[11px] font-mono text-amber-500 font-bold">
                                100 / 100 live
                            </span>
                        </div>

                        <!-- Radial Circle Gauge -->
                        <div class="my-8 flex items-center justify-center">
                            <div class="relative h-40 w-40 flex items-center justify-center">
                                <svg class="h-full w-full -rotate-90" viewBox="0 0 100 100">
                                    <circle
                                        cx="50"
                                        cy="50"
                                        r="40"
                                        class="stroke-[var(--border-card)]"
                                        stroke-width="8"
                                        fill="transparent"
                                    />
                                    <circle
                                        cx="50"
                                        cy="50"
                                        r="40"
                                        class="stroke-amber-500"
                                        stroke-width="8"
                                        stroke-dasharray="251.2"
                                        stroke-dashoffset="0"
                                        stroke-linecap="round"
                                        fill="transparent"
                                    />
                                </svg>
                                <div class="absolute flex flex-col items-center">
                                    <span class="text-3xl font-black text-[var(--text-main)]">100</span>
                                    <span class="text-[10px] text-[var(--text-muted)]">/ 100</span>
                                </div>
                            </div>
                        </div>

                        <!-- Realtime Telemetry Spec List -->
                        <div class="divide-y divide-[var(--border-card)] text-xs font-mono">
                            <div class="flex justify-between py-2">
                                <span class="text-[var(--text-muted)]">CPU load</span>
                                <span class="text-[var(--text-main)] font-semibold">{{ sparklines.cpu.current }}%</span>
                            </div>
                            <div class="flex justify-between py-2">
                                <span class="text-[var(--text-muted)]">Memory</span>
                                <span class="text-[var(--text-main)] font-semibold">{{ sparklines.memory.current }}%</span>
                            </div>
                            <div class="flex justify-between py-2">
                                <span class="text-[var(--text-muted)]">Disk</span>
                                <span class="text-[var(--text-muted)]">—</span>
                            </div>
                            <div class="flex justify-between py-2">
                                <span class="text-[var(--text-muted)]">Temperature</span>
                                <span class="text-[var(--text-muted)]">—</span>
                            </div>
                            <div class="flex justify-between py-2">
                                <span class="text-[var(--text-muted)]">Uptime</span>
                                <span class="text-[var(--text-main)]">{{ router.telemetry_live?.uptime || '1d 3h' }}</span>
                            </div>
                            <div class="flex justify-between py-2">
                                <span class="text-[var(--text-muted)]">RouterOS</span>
                                <span class="text-emerald-500">{{ router.routeros_version }}</span>
                            </div>
                            <div class="flex justify-between py-2">
                                <span class="text-[var(--text-muted)]">ICMP</span>
                                <span class="text-[var(--text-muted)]">—</span>
                            </div>
                            <div class="flex justify-between py-2">
                                <span class="text-[var(--text-muted)]">SNMP</span>
                                <span class="text-emerald-500">Available</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Script & Provisioning Tab -->
            <div v-else-if="activeTab === 'Script'" class="space-y-5 bg-[var(--surface-card)] border border-[var(--border-card)] p-6 rounded-2xl">
                <div>
                    <h3 class="text-base font-bold text-[var(--text-main)] flex items-center gap-2">
                        <Download class="h-5 w-5 text-amber-500" /> RouterOS v7 Automated Provisioning (.rsc)
                    </h3>
                    <p class="text-xs text-[var(--text-muted)] mt-1">
                        Run this command inside the MikroTik Terminal to fetch and import the generated configuration.
                    </p>
                </div>

                <div v-if="cliCommands?.combined_cmd" class="bg-[var(--border-card)] p-4 rounded-xl border border-[var(--border-card)] space-y-3 font-mono text-xs">
                    <div class="flex items-center justify-between">
                        <span class="text-[var(--text-muted)]">One-Line Terminal Import Command</span>
                        <button
                            @click="copyCommand(cliCommands.combined_cmd)"
                            class="px-2.5 py-1 rounded bg-amber-500 text-black font-bold text-[11px] flex items-center gap-1.5"
                        >
                            <Check v-if="copied" class="h-3 w-3" />
                            <Copy v-else class="h-3 w-3" />
                            {{ copied ? 'Copied' : 'Copy Command' }}
                        </button>
                    </div>
                    <pre class="bg-black/60 p-3 rounded-lg text-emerald-400 overflow-x-auto select-all whitespace-pre-wrap">{{ cliCommands.combined_cmd }}</pre>
                </div>

                <div class="flex gap-3 pt-2">
                    <a
                        v-if="cliCommands?.url"
                        :href="cliCommands.url"
                        download
                        class="px-4 py-2.5 rounded-xl bg-amber-500 text-black font-bold text-xs hover:bg-amber-400 inline-flex items-center gap-2"
                    >
                        <Download class="h-4 w-4" /> Download .rsc File
                    </a>
                </div>
            </div>

            <!-- Events & Audit Log Tab -->
            <div v-else-if="activeTab === 'Events'" class="bg-[var(--surface-card)] border border-[var(--border-card)] p-6 rounded-2xl">
                <h3 class="text-base font-bold text-[var(--text-main)] mb-4">Router Lifecycle & Audit Events</h3>
                <div class="divide-y divide-[var(--border-card)]">
                    <div v-for="evt in events" :key="evt.id" class="py-3 flex items-start justify-between gap-4 text-xs font-mono">
                        <div>
                            <div class="text-[var(--text-main)] font-semibold">{{ evt.message }}</div>
                            <div class="text-[10px] text-[var(--text-muted)] mt-0.5">Type: {{ evt.event_type }} · Severity: {{ evt.severity }}</div>
                        </div>
                        <span class="text-[var(--text-muted)] text-[10px] whitespace-nowrap">{{ new Date(evt.created_at).toLocaleString() }}</span>
                    </div>
                    <div v-if="!events?.length" class="py-8 text-center text-[var(--text-muted)] text-xs">
                        No events recorded yet.
                    </div>
                </div>
            </div>

            <!-- Diagnosis / Interfaces Tab -->
            <div v-else-if="activeTab === 'Diagnosis'" class="bg-[var(--surface-card)] border border-[var(--border-card)] p-6 rounded-2xl">
                <h3 class="text-base font-bold text-[var(--text-main)] mb-4">Interface Discovery & Bridge Port Mapping</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs font-mono">
                        <thead class="border-b border-[var(--border-card)] text-[var(--text-muted)]">
                            <tr>
                                <th class="py-2.5 px-3">Port</th>
                                <th class="py-2.5 px-3">Role</th>
                                <th class="py-2.5 px-3">Bridge</th>
                                <th class="py-2.5 px-3">Status</th>
                                <th class="py-2.5 px-3">MAC Address</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--border-card)]">
                            <tr v-for="iface in router.interfaces_config" :key="iface.name">
                                <td class="py-2.5 px-3 text-[var(--text-main)] font-bold">{{ iface.name }}</td>
                                <td class="py-2.5 px-3 text-amber-500">{{ iface.role || 'LAN' }}</td>
                                <td class="py-2.5 px-3 text-[var(--text-muted)]">{{ iface.bridge || 'None' }}</td>
                                <td class="py-2.5 px-3">
                                    <span :class="['px-2 py-0.5 rounded text-[10px] font-bold', iface.running === 'true' || iface.running === true ? 'bg-emerald-500/10 text-emerald-500 border border-emerald-500/20' : 'bg-[var(--border-card)] text-[var(--text-muted)]']">
                                        {{ iface.running === 'true' || iface.running === true ? 'LINK UP' : 'DISABLED' }}
                                    </span>
                                </td>
                                <td class="py-2.5 px-3 text-[var(--text-muted)]">{{ iface['mac-address'] || '48:8F:5A:21:B3:01' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
