<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    ChevronLeft,
    HardDrive,
    CheckCircle2,
    ArrowRight,
    ArrowLeft,
    Wifi,
    Radio,
    Shield,
    Server,
    Layers,
    Cpu,
    Info,
    AlertTriangle,
} from 'lucide-vue-next';

const props = defineProps({
    tenantName: String,
    modelPresets: Array,
});

const currentStep = ref(1);

const form = useForm({
    name: '',
    identity: '',
    model: 'RB951Ui-2HnD',
    routeros_version: '7.15.2',
    architecture: 'mipsbe',
    location: '',
    is_simulated: true, // Default to true so user can test without real hardware
    services: {
        hotspot: true,
        pppoe: false,
    },
    interfaces: [
        { name: 'ether1', role: 'WAN', bridge: null, running: true },
        { name: 'ether2', role: 'Hotspot LAN', bridge: 'bridge-lan', running: true },
        { name: 'ether3', role: 'Hotspot LAN', bridge: 'bridge-lan', running: true },
        { name: 'ether4', role: 'PPPoE', bridge: 'bridge-pppoe', running: true },
        { name: 'ether5', role: 'Reserved', bridge: null, running: false },
    ],
    hotspot_config: {
        server_name: 'alphaconnect-hotspot',
        ip_pool: '10.5.50.2-10.5.50.254',
        interim_interval: '5m',
    },
    pppoe_config: {
        service_name: 'alphaconnect-pppoe',
        local_ip: '10.0.0.1',
        remote_pool: '10.0.1.2-10.0.1.254',
        mtu: 1480,
    },
});

const selectModelPreset = (preset) => {
    form.model = preset.name;
    form.architecture = preset.arch;

    // Generate ports dynamically based on preset
    const ports = [];
    for (let i = 1; i <= preset.ports; i++) {
        let role = 'Hotspot LAN';
        let bridge = 'bridge-lan';
        if (i === 1) { role = 'WAN'; bridge = null; }
        else if (i === 4 && form.services.pppoe) { role = 'PPPoE'; bridge = 'bridge-pppoe'; }
        else if (i > 5) { role = 'Reserved'; bridge = null; }

        ports.push({
            name: `ether${i}`,
            role,
            bridge,
            running: i <= 4,
        });
    }
    form.interfaces = ports;
};

const selectServiceType = (type) => {
    if (type === 'hotspot') {
        form.services.hotspot = true;
        form.services.pppoe = false;
    } else if (type === 'pppoe') {
        form.services.hotspot = false;
        form.services.pppoe = true;
    } else {
        form.services.hotspot = true;
        form.services.pppoe = true;
    }
};

const serviceSelection = computed(() => {
    if (form.services.hotspot && form.services.pppoe) return 'both';
    if (form.services.pppoe) return 'pppoe';
    return 'hotspot';
});

const nextStep = () => {
    if (currentStep.value < 6) {
        currentStep.value++;
    }
};

const prevStep = () => {
    if (currentStep.value > 1) {
        currentStep.value--;
    }
};

const submit = () => {
    form.post(route('routers.store'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Add MikroTik Router — Wizard" />

    <AuthenticatedLayout>
        <div class="max-w-4xl mx-auto space-y-6 pb-20">
            <!-- Header -->
            <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-4">
                <div class="flex items-center gap-3">
                    <Link
                        :href="route('routers.index')"
                        class="p-2 rounded-xl bg-[#12141a] border border-[#232733] text-slate-400 hover:text-white"
                    >
                        <ChevronLeft class="h-4 w-4" />
                    </Link>
                    <div>
                        <h1 class="text-2xl font-black text-white flex items-center gap-2">
                            Add MikroTik Router
                        </h1>
                        <p class="text-xs text-slate-400 mt-0.5">
                            Step {{ currentStep }} of 6: Guided Provisioning & Hardware Configuration
                        </p>
                    </div>
                </div>

                <!-- Simulation Mode Badge -->
                <div class="flex items-center gap-2 px-3 py-1.5 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-300 text-xs font-semibold">
                    <div class="h-2 w-2 rounded-full bg-amber-400 animate-pulse"></div>
                    Hardware Simulation Lab Mode Active
                </div>
            </div>

            <!-- Wizard Step Stepper -->
            <div class="grid grid-cols-6 gap-2 bg-[#0d0f14] p-3 rounded-2xl border border-[var(--border-card)] text-center text-xs font-bold">
                <div :class="['py-2 rounded-xl transition-all', currentStep === 1 ? 'bg-[#F59E0B] text-black' : currentStep > 1 ? 'text-emerald-400 bg-emerald-950/20' : 'text-slate-500']">
                    1. Identity
                </div>
                <div :class="['py-2 rounded-xl transition-all', currentStep === 2 ? 'bg-[#F59E0B] text-black' : currentStep > 2 ? 'text-emerald-400 bg-emerald-950/20' : 'text-slate-500']">
                    2. Services
                </div>
                <div :class="['py-2 rounded-xl transition-all', currentStep === 3 ? 'bg-[#F59E0B] text-black' : currentStep > 3 ? 'text-emerald-400 bg-emerald-950/20' : 'text-slate-500']">
                    3. Interfaces
                </div>
                <div :class="['py-2 rounded-xl transition-all', currentStep === 4 ? 'bg-[#F59E0B] text-black' : currentStep > 4 ? 'text-emerald-400 bg-emerald-950/20' : 'text-slate-500']">
                    4. Hotspot
                </div>
                <div :class="['py-2 rounded-xl transition-all', currentStep === 5 ? 'bg-[#F59E0B] text-black' : currentStep > 5 ? 'text-emerald-400 bg-emerald-950/20' : 'text-slate-500']">
                    5. PPPoE
                </div>
                <div :class="['py-2 rounded-xl transition-all', currentStep === 6 ? 'bg-[#F59E0B] text-black' : 'text-slate-500']">
                    6. Provision
                </div>
            </div>

            <!-- Form Cards by Step -->
            <div class="bg-[#0b0d12] border border-[#1b1f2b] p-6 rounded-2xl space-y-6">
                <!-- STEP 1: Router Identification -->
                <div v-if="currentStep === 1" class="space-y-5">
                    <div>
                        <h2 class="text-lg font-bold text-white">Step 1 — Router Identification</h2>
                        <p class="text-xs text-slate-400 mt-1">Specify device name, identity label, and target hardware architecture.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-300 mb-1">Router Name *</label>
                            <input
                                v-model="form.name"
                                required
                                placeholder="e.g. Alpha1, Molo-Station-1"
                                class="w-full px-3.5 py-2.5 bg-[#12141a] border border-[#232733] rounded-xl text-xs text-white focus:outline-none focus:border-amber-500"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-300 mb-1">Router Identity (Host Name)</label>
                            <input
                                v-model="form.identity"
                                placeholder="e.g. ALPHA1 (Auto-derived if empty)"
                                class="w-full px-3.5 py-2.5 bg-[#12141a] border border-[#232733] rounded-xl text-xs text-white focus:outline-none focus:border-amber-500"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-300 mb-1.5">Hardware Model Preset</label>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <button
                                v-for="p in modelPresets"
                                :key="p.name"
                                type="button"
                                @click="selectModelPreset(p)"
                                :class="[
                                    'p-3 rounded-xl border text-left text-xs font-mono transition-all',
                                    form.model === p.name
                                        ? 'border-amber-500 bg-amber-500/10 text-amber-300 shadow-md'
                                        : 'border-[#232733] bg-[#12141a] text-slate-400 hover:text-white'
                                ]"
                            >
                                <div class="font-bold">{{ p.name }}</div>
                                <div class="text-[10px] text-slate-500 mt-1">{{ p.ports }} Ethernet Ports · {{ p.arch }}</div>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-300 mb-1">RouterOS Version</label>
                            <input
                                v-model="form.routeros_version"
                                class="w-full px-3.5 py-2.5 bg-[#12141a] border border-[#232733] rounded-xl text-xs text-white focus:outline-none focus:border-amber-500"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-300 mb-1">Site / Physical Location</label>
                            <input
                                v-model="form.location"
                                placeholder="e.g. Nairobi Central Node, Tower 2"
                                class="w-full px-3.5 py-2.5 bg-[#12141a] border border-[#232733] rounded-xl text-xs text-white focus:outline-none focus:border-amber-500"
                            />
                        </div>
                    </div>

                    <div class="p-3 rounded-xl bg-slate-900/60 border border-slate-800 flex items-center justify-between text-xs">
                        <span class="text-slate-300 font-medium">Operate in Virtual Router Simulation Lab (No physical router needed)</span>
                        <input type="checkbox" v-model="form.is_simulated" class="h-4 w-4 rounded accent-amber-500" />
                    </div>
                </div>

                <!-- STEP 2: Service Type Selection -->
                <div v-else-if="currentStep === 2" class="space-y-5">
                    <div>
                        <h2 class="text-lg font-bold text-white">Step 2 — Choose Service Type</h2>
                        <p class="text-xs text-slate-400 mt-1">Select which subscriber authentication mechanisms this router will enforce.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <button
                            type="button"
                            @click="selectServiceType('hotspot')"
                            :class="[
                                'p-5 rounded-2xl border text-left transition-all flex flex-col justify-between h-44',
                                serviceSelection === 'hotspot'
                                    ? 'border-amber-500 bg-amber-500/10 text-white shadow-xl shadow-amber-500/10'
                                    : 'border-[#232733] bg-[#12141a] text-slate-400 hover:text-white'
                            ]"
                        >
                            <Radio class="h-7 w-7 text-amber-500" />
                            <div>
                                <div class="font-black text-sm">Option A: Hotspot Only</div>
                                <div class="text-[11px] text-slate-400 mt-1">Prepaid vouchers, captive portals, and guest WiFi logins.</div>
                            </div>
                        </button>

                        <button
                            type="button"
                            @click="selectServiceType('pppoe')"
                            :class="[
                                'p-5 rounded-2xl border text-left transition-all flex flex-col justify-between h-44',
                                serviceSelection === 'pppoe'
                                    ? 'border-amber-500 bg-amber-500/10 text-white shadow-xl shadow-amber-500/10'
                                    : 'border-[#232733] bg-[#12141a] text-slate-400 hover:text-white'
                            ]"
                        >
                            <Server class="h-7 w-7 text-emerald-400" />
                            <div>
                                <div class="font-black text-sm">Option B: PPPoE Only</div>
                                <div class="text-[11px] text-slate-400 mt-1">Fixed broadband subscribers, CPE authentication, and queues.</div>
                            </div>
                        </button>

                        <button
                            type="button"
                            @click="selectServiceType('both')"
                            :class="[
                                'p-5 rounded-2xl border text-left transition-all flex flex-col justify-between h-44',
                                serviceSelection === 'both'
                                    ? 'border-amber-500 bg-amber-500/10 text-white shadow-xl shadow-amber-500/10'
                                    : 'border-[#232733] bg-[#12141a] text-slate-400 hover:text-white'
                            ]"
                        >
                            <Layers class="h-7 w-7 text-indigo-400" />
                            <div>
                                <div class="font-black text-sm">Option C: Hotspot + PPPoE</div>
                                <div class="text-[11px] text-slate-400 mt-1">Unified hybrid router serving both captive portals and fixed subscribers.</div>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- STEP 3: Interface & Bridge Mapping -->
                <div v-else-if="currentStep === 3" class="space-y-5">
                    <div>
                        <h2 class="text-lg font-bold text-white">Step 3 — Ethernet Discovery & Port Mapping</h2>
                        <p class="text-xs text-slate-400 mt-1">Map physical ports to roles and bridges. WAN ports are strictly protected from LAN bridge grouping.</p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs font-mono">
                            <thead class="border-b border-slate-800 text-slate-400">
                                <tr>
                                    <th class="py-2 px-3">Port</th>
                                    <th class="py-2 px-3">Role</th>
                                    <th class="py-2 px-3">Bridge</th>
                                    <th class="py-2 px-3">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/60">
                                <tr v-for="(iface, idx) in form.interfaces" :key="iface.name">
                                    <td class="py-2.5 px-3 font-bold text-white">{{ iface.name }}</td>
                                    <td class="py-2.5 px-3">
                                        <select
                                            v-model="iface.role"
                                            class="bg-[#12141a] border border-[#232733] rounded-lg px-2.5 py-1 text-xs text-white"
                                        >
                                            <option value="WAN">WAN / Uplink</option>
                                            <option value="Hotspot LAN">Hotspot LAN</option>
                                            <option value="PPPoE">PPPoE</option>
                                            <option value="Trunk">VLAN Trunk</option>
                                            <option value="Reserved">Reserved / Disabled</option>
                                        </select>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <input
                                            v-if="iface.role !== 'WAN' && iface.role !== 'Reserved'"
                                            v-model="iface.bridge"
                                            class="bg-[#12141a] border border-[#232733] rounded-lg px-2 py-1 text-xs text-slate-300 w-32"
                                        />
                                        <span v-else class="text-slate-500">—</span>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <span :class="['px-2 py-0.5 rounded text-[10px] font-bold', iface.role === 'WAN' ? 'bg-amber-950 text-amber-300' : 'bg-emerald-950 text-emerald-300']">
                                            {{ iface.role === 'WAN' ? 'UPLINK' : 'MEMBER' }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- STEP 4: Hotspot Configuration -->
                <div v-else-if="currentStep === 4" class="space-y-5">
                    <div>
                        <h2 class="text-lg font-bold text-white">Step 4 — Hotspot & Captive Portal Setup</h2>
                        <p class="text-xs text-slate-400 mt-1">Configure captive portal server profile and RADIUS accounting update frequency.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-300 mb-1">Hotspot Server Name</label>
                            <input
                                v-model="form.hotspot_config.server_name"
                                class="w-full px-3.5 py-2.5 bg-[#12141a] border border-[#232733] rounded-xl text-xs text-white"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-300 mb-1">Address Pool Range</label>
                            <input
                                v-model="form.hotspot_config.ip_pool"
                                class="w-full px-3.5 py-2.5 bg-[#12141a] border border-[#232733] rounded-xl text-xs text-white"
                            />
                        </div>
                    </div>
                </div>

                <!-- STEP 5: PPPoE Configuration -->
                <div v-else-if="currentStep === 5" class="space-y-5">
                    <div>
                        <h2 class="text-lg font-bold text-white">Step 5 — PPPoE Server Configuration</h2>
                        <p class="text-xs text-slate-400 mt-1">Configure subscriber access pools, MTU/MRU, and AAA integration.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-300 mb-1">PPPoE Service Name</label>
                            <input
                                v-model="form.pppoe_config.service_name"
                                class="w-full px-3.5 py-2.5 bg-[#12141a] border border-[#232733] rounded-xl text-xs text-white"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-300 mb-1">Local Gateway IP</label>
                            <input
                                v-model="form.pppoe_config.local_ip"
                                class="w-full px-3.5 py-2.5 bg-[#12141a] border border-[#232733] rounded-xl text-xs text-white"
                            />
                        </div>
                    </div>
                </div>

                <!-- STEP 6: Review & Finalize -->
                <div v-else-if="currentStep === 6" class="space-y-5">
                    <div>
                        <h2 class="text-lg font-bold text-white">Step 6 — Review & Provision Router</h2>
                        <p class="text-xs text-slate-400 mt-1">Finalize onboarding. The system will register the NAS and generate your custom RouterOS .rsc script.</p>
                    </div>

                    <div class="bg-[#12141a] p-4 rounded-xl border border-slate-800 space-y-2 text-xs font-mono">
                        <div class="flex justify-between"><span class="text-slate-500">Router Name:</span> <span class="text-white font-bold">{{ form.name }}</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Hardware Model:</span> <span class="text-amber-400">{{ form.model }}</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Services:</span> <span class="text-emerald-400">{{ form.services.hotspot ? 'Hotspot' : '' }} {{ form.services.pppoe ? '· PPPoE' : '' }}</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Simulation Lab:</span> <span class="text-amber-300">{{ form.is_simulated ? 'Enabled' : 'Disabled' }}</span></div>
                    </div>
                </div>

                <!-- Wizard Navigation Buttons -->
                <div class="flex items-center justify-between pt-4 border-t border-slate-800">
                    <button
                        v-if="currentStep > 1"
                        type="button"
                        @click="prevStep"
                        class="px-4 py-2 rounded-xl bg-[#12141a] border border-[#232733] text-xs font-bold text-slate-300 hover:text-white"
                    >
                        ← Back
                    </button>
                    <div v-else></div>

                    <button
                        v-if="currentStep < 6"
                        type="button"
                        @click="nextStep"
                        :disabled="!form.name && currentStep === 1"
                        class="px-5 py-2 rounded-xl bg-amber-500 text-black font-bold text-xs hover:bg-amber-400 disabled:opacity-40"
                    >
                        Next Step →
                    </button>
                    <button
                        v-else
                        type="button"
                        @click="submit"
                        :disabled="form.processing"
                        class="px-6 py-2.5 rounded-xl bg-amber-500 text-black font-bold text-xs hover:bg-amber-400 shadow-lg shadow-amber-500/20 disabled:opacity-50"
                    >
                        {{ form.processing ? 'Provisioning...' : 'Provision Router & Generate .rsc' }}
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

