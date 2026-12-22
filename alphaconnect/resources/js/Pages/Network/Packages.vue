<script setup>
import { ref, watch, computed } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Sidepanel from '@/Components/Sidepanel.vue';
import PackageCreatedModal from '@/Components/Network/PackageCreatedModal.vue';
import { Package, Plus, X, Pencil, Copy, Trash2, Eye, EyeOff, Zap, ShieldAlert, Sparkles, Check, Tv, Users, Star, Flame, Award, TrendingUp } from 'lucide-vue-next';

const props = defineProps({
    packages: Object,
    filters: Object,
    counts: Object,
    accessTypes: Object,
    billingCycles: Object,
});

const page = usePage();
const showModal = ref(false);
const editing = ref(null);
const showCreatedModal = ref(false);
const createdPackageData = ref(null);
const packageSuccessMessage = ref('Package created successfully');

const form = useForm({
    name: '',
    access_type: 'hotspot',
    shared_users: 1,
    speed_download_mbps: 10,
    speed_upload_mbps: 5,
    mikrotik_rate_limit: '',
    pppoe_password: '',
    data_limit_mb: '',
    price: '',
    billing_cycle: 'monthly',
    time_policy: 'fixed',
    cumulative_quota_hours: 1,
    validity_hours: 24,
    cumulative_quota_seconds: 3600,
    validity_seconds: 86400,
    duration_hours: 720,
    status: 'active',
    is_public: true,
    is_featured: false,
    is_hotspot_visible: true,
});

const speedPresets = [
    { label: '5 Mbps', dl: 5, ul: 2 },
    { label: '10 Mbps', dl: 10, ul: 5 },
    { label: '20 Mbps', dl: 20, ul: 10 },
    { label: '50 Mbps', dl: 50, ul: 25 },
    { label: '100 Mbps', dl: 100, ul: 50 },
];

const sharedUsersPresets = [
    { label: '1 Device (Solo)', count: 1 },
    { label: '2 Devices (Duo)', count: 2 },
    { label: '4 Devices (Family)', count: 4 },
    { label: '8 Devices (Office)', count: 8 },
];

const applySpeedPreset = (preset) => {
    form.speed_download_mbps = preset.dl;
    form.speed_upload_mbps = preset.ul;
    form.mikrotik_rate_limit = `${preset.ul}M/${preset.dl}M`;
};

const applySharedPreset = (preset) => {
    form.shared_users = preset.count;
};

watch(() => form.billing_cycle, (newCycle) => {
    const defaults = {
        hourly: 1,
        daily: 24,
        weekly: 168,
        monthly: 720,
    };
    if (defaults[newCycle]) {
        form.duration_hours = defaults[newCycle];
    }
});

const durationPreview = computed(() => {
    const hours = Number(form.duration_hours);
    if (!hours || hours <= 0) return '';
    if (hours === 1) return '1 Hour';
    if (hours === 24) return '24 Hours (1 Day)';
    if (hours === 168) return '168 Hours (7 Days / 1 Week)';
    if (hours === 720) return '720 Hours (30 Days / 1 Month)';
    if (hours < 24) return `${hours} Hours`;
    const days = (hours / 24).toFixed(hours % 24 === 0 ? 0 : 1);
    return `${hours} Hours (~${days} Days)`;
});

const isCumulativeHotspot = computed(() => form.access_type === 'hotspot' && form.time_policy === 'cumulative');

watch(isCumulativeHotspot, (enabled) => {
    if (enabled) form.shared_users = 1;
});

watch(() => form.access_type, (accessType) => {
    if (accessType !== 'hotspot') form.time_policy = 'fixed';
});

const fupPreview = computed(() => {
    const mb = Number(form.data_limit_mb);
    if (!mb || mb <= 0) return 'Unlimited / No FUP cap';
    if (mb >= 1024) {
        return `${(mb / 1024).toFixed(1)} GB Cap`;
    }
    return `${mb} MB Cap`;
});

const openCreateModal = () => {
    editing.value = null;
    form.reset();
    form.clearErrors();
    form.name = '';
    form.access_type = 'hotspot';
    form.shared_users = 1;
    form.speed_download_mbps = 10;
    form.speed_upload_mbps = 5;
    form.mikrotik_rate_limit = '5M/10M';
    form.pppoe_password = '';
    form.data_limit_mb = '';
    form.price = '';
    form.billing_cycle = 'monthly';
    form.time_policy = 'fixed';
    form.cumulative_quota_hours = 1;
    form.validity_hours = 24;
    form.cumulative_quota_seconds = 3600;
    form.validity_seconds = 86400;
    form.duration_hours = 720;
    form.status = 'active';
    form.is_public = true;
    form.is_featured = false;
    form.is_hotspot_visible = true;
    showModal.value = true;
};

const openEditModal = (pkg) => {
    editing.value = pkg;
    form.clearErrors();
    form.name = pkg.name;
    form.access_type = pkg.access_type;
    form.shared_users = pkg.shared_users || 1;
    form.speed_download_mbps = pkg.speed_download_mbps;
    form.speed_upload_mbps = pkg.speed_upload_mbps;
    form.mikrotik_rate_limit = pkg.mikrotik_rate_limit || '';
    form.pppoe_password = '';
    form.data_limit_mb = pkg.data_limit_mb || '';
    form.price = pkg.price;
    form.billing_cycle = pkg.billing_cycle;
    form.time_policy = pkg.time_policy || 'fixed';
    if (form.access_type === 'hotspot' && form.time_policy === 'cumulative') {
        form.shared_users = 1;
    }
    form.cumulative_quota_hours = pkg.cumulative_quota_seconds ? Number((pkg.cumulative_quota_seconds / 3600).toFixed(2)) : 1;
    form.validity_hours = pkg.validity_seconds ? Number((pkg.validity_seconds / 3600).toFixed(2)) : 24;
    form.cumulative_quota_seconds = pkg.cumulative_quota_seconds || 3600;
    form.validity_seconds = pkg.validity_seconds || 86400;
    form.duration_hours = pkg.duration_hours || '';
    form.status = pkg.status;
    form.is_public = Boolean(pkg.is_public);
    form.is_featured = Boolean(pkg.is_featured);
    form.is_hotspot_visible = pkg.is_hotspot_visible !== undefined ? Boolean(pkg.is_hotspot_visible) : true;
    showModal.value = true;
};

const closeModal = () => {
    showModal.value = false;
    editing.value = null;
    form.reset();
};

const submitForm = () => {
    if (form.access_type === 'hotspot' && form.time_policy === 'cumulative') {
        form.cumulative_quota_seconds = Math.round(Number(form.cumulative_quota_hours || 0) * 3600);
        form.validity_seconds = Math.round(Number(form.validity_hours || 0) * 3600);
    }
    if (editing.value) {
        form.put(route('packages.update', editing.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                createdPackageData.value = { name: editing.value.name };
                packageSuccessMessage.value = 'Package updated successfully';
                showCreatedModal.value = true;
                closeModal();
            },
        });
        return;
    }

    const payloadSnapshot = { ...form.data() };

    form.post(route('packages.store'), {
        preserveScroll: true,
        onSuccess: (pageResp) => {
            const returnedPlan = pageResp?.props?.flash?.created_plan || payloadSnapshot;
            closeModal();
            createdPackageData.value = returnedPlan;
            packageSuccessMessage.value = 'Package created successfully';
            showCreatedModal.value = true;
        },
    });
};

const duplicate = (pkg) => {
    if (confirm(`Duplicate package "${pkg.name}"?`)) {
        router.post(route('packages.duplicate', pkg.id), {}, { preserveScroll: true });
    }
};

const toggleVisibility = (pkg) => {
    router.patch(route('packages.visibility', pkg.id), {}, { preserveScroll: true, preserveState: true });
};

const toggleStatus = (pkg) => {
    const nextStatus = pkg.status === 'active' ? 'inactive' : 'active';
    router.put(route('packages.update', pkg.id), { status: nextStatus }, { preserveScroll: true, preserveState: true });
};

const destroy = (pkg) => {
    if (confirm(`Delete package "${pkg.name}"?`)) {
        router.delete(route('packages.destroy', pkg.id), { preserveScroll: true });
    }
};

const filterByAccess = (type) => {
    router.get(route('packages.index'), { access_type: type, status: props.filters.status, search: props.filters.search }, { preserveState: true });
};

const filterByStatus = (status) => {
    router.get(route('packages.index'), { access_type: props.filters.access_type, status, search: props.filters.search }, { preserveState: true });
};
</script>

<template>
    <Head title="Packages" />
    <AuthenticatedLayout>
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-extrabold tracking-tight text-[var(--text-main)] flex items-center gap-2">
                        <Package class="w-6 h-6 text-[var(--brand)]" />
                        Package Catalog
                    </h1>
                    <p class="text-xs text-[var(--text-muted)] mt-1">
                        Configure Hotspot, Smart TV, and PPPoE tariffs with speed limits and shared device policies.
                    </p>
                </div>

                <button @click="openCreateModal" class="oled-btn-primary px-4 py-2.5 text-xs flex items-center gap-2 self-start md:self-auto shadow-lg shadow-[var(--brand)]/20">
                    <Plus class="w-4 h-4" />
                    <span>Create Package</span>
                </button>
            </div>

            <!-- Filter Navigation Pills matching auto.png -->
            <div class="flex flex-wrap items-center justify-between gap-3 bg-slate-950/80 p-2.5 rounded-2xl border border-slate-800/80">
                <div class="flex flex-wrap items-center gap-2">
                    <button @click="filterByAccess('all')"
                        :class="['px-4 py-2 rounded-xl text-xs font-extrabold flex items-center gap-2 transition-all', props.filters.access_type === 'all' || !props.filters.access_type ? 'bg-amber-500 text-slate-950 shadow-md shadow-amber-500/20' : 'bg-slate-900/80 text-slate-300 hover:text-white border border-slate-800']">
                        <span>All</span>
                        <span class="px-1.5 py-0.2 text-[10px] rounded-full" :class="props.filters.access_type === 'all' || !props.filters.access_type ? 'bg-slate-950/20 text-slate-950 font-black' : 'bg-slate-800 text-slate-400'">
                            {{ counts?.total || 0 }}
                        </span>
                    </button>

                    <button @click="filterByAccess('hotspot')"
                        :class="['px-4 py-2 rounded-xl text-xs font-extrabold flex items-center gap-2 transition-all', props.filters.access_type === 'hotspot' ? 'bg-amber-500 text-slate-950 shadow-md shadow-amber-500/20' : 'bg-slate-900/80 text-slate-300 hover:text-white border border-slate-800']">
                        <span>Hotspot</span>
                        <span class="px-1.5 py-0.2 text-[10px] rounded-full" :class="props.filters.access_type === 'hotspot' ? 'bg-slate-950/20 text-slate-950 font-black' : 'bg-slate-800 text-slate-400'">
                            {{ counts?.hotspot || 0 }}
                        </span>
                    </button>

                    <button @click="filterByAccess('tv')"
                        :class="['px-4 py-2 rounded-xl text-xs font-extrabold flex items-center gap-2 transition-all', props.filters.access_type === 'tv' ? 'bg-amber-500 text-slate-950 shadow-md shadow-amber-500/20' : 'bg-slate-900/80 text-slate-300 hover:text-white border border-slate-800']">
                        <Tv class="w-3.5 h-3.5" />
                        <span>TV + Hotspot</span>
                        <span class="px-1.5 py-0.2 text-[10px] rounded-full" :class="props.filters.access_type === 'tv' ? 'bg-slate-950/20 text-slate-950 font-black' : 'bg-slate-800 text-slate-400'">
                            {{ counts?.tv || 0 }}
                        </span>
                    </button>

                    <button @click="filterByAccess('pppoe')"
                        :class="['px-4 py-2 rounded-xl text-xs font-extrabold flex items-center gap-2 transition-all', props.filters.access_type === 'pppoe' ? 'bg-amber-500 text-slate-950 shadow-md shadow-amber-500/20' : 'bg-slate-900/80 text-slate-300 hover:text-white border border-slate-800']">
                        <span>PPPoE</span>
                        <span class="px-1.5 py-0.2 text-[10px] rounded-full" :class="props.filters.access_type === 'pppoe' ? 'bg-slate-950/20 text-slate-950 font-black' : 'bg-slate-800 text-slate-400'">
                            {{ counts?.pppoe || 0 }}
                        </span>
                    </button>
                </div>

                <!-- Status Filter -->
                <div class="flex items-center gap-2">
                    <button v-for="(label, key) in { all: 'All Status', active: 'Active Only', inactive: 'Inactive' }" :key="key" @click="filterByStatus(key)"
                        :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition-all border', props.filters.status === key ? 'bg-slate-800 text-white border-slate-600' : 'bg-transparent text-slate-400 border-transparent hover:text-slate-200']">
                        {{ label }}
                    </button>
                </div>
            </div>

            <!-- Packages Table matching auto.png -->
            <div class="oled-card overflow-hidden border border-slate-800/90 rounded-2xl bg-slate-950/60 shadow-xl">
                <table class="w-full text-xs text-left">
                    <thead>
                        <tr class="border-b border-slate-800/80 bg-slate-900/50 text-[11px] uppercase tracking-wider font-extrabold text-slate-400">
                            <th class="px-5 py-4">Plan</th>
                            <th class="px-5 py-4">Speed</th>
                            <th class="px-5 py-4">Price</th>
                            <th class="px-5 py-4 flex items-center gap-1">
                                <span>Sold This Month</span>
                                <span class="text-amber-400 font-black">↓</span>
                            </th>
                            <th class="px-5 py-4">Status</th>
                            <th class="px-5 py-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        <tr v-for="pkg in packages.data" :key="pkg.id" class="hover:bg-slate-900/40 transition-colors group">
                            <!-- Plan Name & Tags Column -->
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <!-- Status Dot Indicator -->
                                    <span class="w-2.5 h-2.5 rounded-full" :class="pkg.status === 'active' ? 'bg-emerald-400 shadow-sm shadow-emerald-400/50' : 'bg-slate-600'"></span>
                                    
                                    <span class="font-extrabold text-white text-sm tracking-tight">{{ pkg.name }}</span>

                                    <!-- Auto Tag Badges matching auto.png -->
                                    <span v-if="pkg.auto_tag === 'BEST SELLER'" class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-amber-500 text-slate-950 shadow-md shadow-amber-500/30 uppercase flex items-center gap-1">
                                        <span>★</span> BEST SELLER
                                    </span>

                                    <span v-else-if="pkg.auto_tag === 'POPULAR'" class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-500/20 text-amber-300 border border-amber-500/40 uppercase">
                                        POPULAR
                                    </span>

                                    <span v-else-if="pkg.auto_tag === 'BEST VALUE'" class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 uppercase">
                                        BEST VALUE
                                    </span>

                                    <span v-if="pkg.is_featured" class="px-1.5 py-0.5 rounded text-[9px] font-extrabold bg-purple-500/20 text-purple-300 border border-purple-500/30 uppercase">
                                        Featured
                                    </span>
                                </div>

                                <!-- Subtitle / Access & Device Badges -->
                                <div class="flex items-center gap-2 mt-1.5 text-[11px] text-slate-400 flex-wrap font-medium">
                                    <span>{{ pkg.speed_download_mbps }}/{{ pkg.speed_upload_mbps }} Mbps</span>
                                    <span>·</span>
                                    <span v-if="pkg.time_policy === 'cumulative'" class="text-sky-300">
                                        Connected time {{ Math.round((pkg.cumulative_quota_seconds || 0) / 60) }}m · use within {{ Math.round((pkg.validity_seconds || 0) / 3600) }}h of activation
                                    </span>
                                    <span v-else>{{ pkg.duration_label }}</span>
                                    <span v-if="pkg.time_policy === 'cumulative'" class="text-slate-400">
                                        · {{ pkg.data_limit_mb ? `${pkg.data_limit_mb} MB data cap` : 'no data cap' }}
                                    </span>

                                    <!-- Access Type Badge -->
                                    <span class="px-1.5 py-0.2 rounded bg-slate-900 border border-slate-700 text-[9px] font-extrabold uppercase"
                                        :class="pkg.access_type === 'tv' ? 'text-amber-400 border-amber-500/30' : (pkg.access_type === 'hotspot' ? 'text-slate-300' : 'text-blue-400 border-blue-500/30')">
                                        {{ pkg.access_type === 'tv' ? 'TV + HOTSPOT' : (pkg.access_type === 'hotspot' ? 'HOTSPOT' : (pkg.access_type === 'pppoe' ? 'PPPOE' : 'BOTH')) }}
                                    </span>

                                    <!-- Shared Devices Badge -->
                                    <span v-if="pkg.shared_users && pkg.shared_users > 1" class="px-2 py-0.5 rounded-md bg-slate-800 text-slate-200 text-[10px] font-extrabold flex items-center gap-1 border border-slate-700">
                                        <Users class="w-3 h-3 text-amber-400" />
                                        {{ pkg.shared_users }} DEVICES
                                        <span v-if="pkg.shared_users >= 4" class="text-[9px] font-normal text-slate-400 ml-0.5">Beta users</span>
                                    </span>
                                </div>
                            </td>

                            <!-- Speed Column -->
                            <td class="px-5 py-4 font-bold text-slate-200 text-xs whitespace-nowrap">
                                {{ pkg.speed_download_mbps }} / {{ pkg.speed_upload_mbps }} Mbps
                            </td>

                            <!-- Price Column -->
                            <td class="px-5 py-4 whitespace-nowrap">
                                <div class="font-black text-amber-400 text-sm">KES {{ Number(pkg.price).toLocaleString() }}</div>
                                <div v-if="pkg.time_policy === 'cumulative'" class="text-[11px] text-sky-300 mt-0.5">
                                    Connected time {{ Math.round((pkg.cumulative_quota_seconds || 0) / 60) }}m · valid for {{ Math.round((pkg.validity_seconds || 0) / 3600) }}h from activation
                                </div>
                                <div v-else class="text-[11px] text-slate-400 mt-0.5">{{ pkg.duration_label }}</div>
                            </td>

                            <!-- Sold This Month Column matching auto.png -->
                            <td class="px-5 py-4 whitespace-nowrap">
                                <div class="font-extrabold text-slate-200 flex items-center gap-1">
                                    <span class="text-amber-400">{{ pkg.sold_this_month || 0 }}</span> vouchers
                                </div>
                                <div class="text-[10px] text-slate-400 mt-0.5">
                                    KES {{ Number(pkg.revenue_this_month || 0).toLocaleString() }} · {{ pkg.percent_of_tab || 0 }}% of the tab
                                </div>
                            </td>

                            <!-- Status Switch Toggle Column -->
                            <td class="px-5 py-4 whitespace-nowrap">
                                <button type="button" @click="toggleStatus(pkg)"
                                    class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full border text-xs font-extrabold transition-all"
                                    :class="pkg.status === 'active' ? 'bg-emerald-950/60 text-emerald-400 border-emerald-500/50' : 'bg-slate-900 text-slate-500 border-slate-800'">
                                    <span class="w-2 h-2 rounded-full" :class="pkg.status === 'active' ? 'bg-emerald-400 animate-pulse' : 'bg-slate-600'"></span>
                                    <span>{{ pkg.status === 'active' ? 'Active' : 'Inactive' }}</span>
                                </button>
                            </td>

                            <!-- Actions Column -->
                            <td class="px-5 py-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-1.5">
                                    <!-- Hotspot Visibility Eye Toggle -->
                                    <button @click="toggleVisibility(pkg)"
                                        :title="pkg.is_hotspot_visible ? 'Hotspot Portal: Visible (click to hide)' : 'Hotspot Portal: Hidden (click to show)'"
                                        class="p-2 rounded-xl transition-all"
                                        :class="pkg.is_hotspot_visible ? 'text-amber-400 bg-amber-500/10 hover:bg-amber-500/20' : 'text-slate-500 bg-slate-900 hover:text-slate-300'">
                                        <Eye v-if="pkg.is_hotspot_visible" class="w-4 h-4" />
                                        <EyeOff v-else class="w-4 h-4" />
                                    </button>

                                    <!-- Duplicate -->
                                    <button @click="duplicate(pkg)" title="Duplicate Package" class="p-2 rounded-xl text-slate-400 hover:text-white bg-slate-900 hover:bg-slate-800 transition-all">
                                        <Copy class="w-4 h-4" />
                                    </button>

                                    <!-- Edit -->
                                    <button @click="openEditModal(pkg)" title="Edit Package" class="p-2 rounded-xl text-blue-400 bg-blue-500/10 hover:bg-blue-500/20 transition-all">
                                        <Pencil class="w-4 h-4" />
                                    </button>

                                    <!-- Delete -->
                                    <button @click="destroy(pkg)" title="Delete Package" class="p-2 rounded-xl text-rose-400 bg-rose-500/10 hover:bg-rose-500/20 transition-all">
                                        <Trash2 class="w-4 h-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="!packages.data || !packages.data.length">
                            <td colspan="6" class="px-5 py-16 text-center text-slate-400">
                                <Package class="w-8 h-8 text-slate-600 mx-auto mb-2" />
                                <p class="text-sm font-semibold text-slate-300">No packages found.</p>
                                <p class="text-xs text-slate-500 mt-1">Create your first package to make it available on the captive portal.</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Create / Edit Drawer Sidepanel -->
        <Sidepanel :show="showModal" position="right" width="w-full max-w-2xl" @close="closeModal" :title="editing ? 'Edit Package' : 'Create Package'" :subtitle="editing ? 'Update package details, device sharing limits, and speeds.' : 'Add a new access package to the billing catalog.'">
            <form @submit.prevent="submitForm" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                    <!-- Name -->
                    <div class="md:col-span-2">
                        <label class="text-xs font-bold uppercase tracking-wide text-slate-400">Package Name <span class="text-rose-400">*</span></label>
                        <input v-model="form.name" required placeholder="e.g. 4 Days Unlimited, 1 Hour Express, TV Flix Moviebox" class="oled-input mt-1 w-full text-sm font-semibold" :class="{ 'border-rose-500': form.errors.name }" />
                        <span v-if="form.errors.name" class="text-[11px] text-rose-400 mt-1 block font-medium">{{ form.errors.name }}</span>
                    </div>

                    <!-- Access Type -->
                    <div>
                        <label class="text-xs font-bold uppercase tracking-wide text-slate-400">Access Category <span class="text-rose-400">*</span></label>
                        <select v-model="form.access_type" class="oled-input mt-1 w-full text-xs" :class="{ 'border-rose-500': form.errors.access_type }">
                            <option value="hotspot">Hotspot (Captive Portal / Vouchers)</option>
                            <option value="tv">Smart TV / Streaming Device</option>
                            <option value="pppoe">PPPoE (Home Fiber / Fixed Line)</option>
                            <option value="both">Both (Hotspot & PPPoE Legacy)</option>
                        </select>
                        <span v-if="form.errors.access_type" class="text-[11px] text-rose-400 mt-1 block font-medium">{{ form.errors.access_type }}</span>
                    </div>

                    <!-- Status -->
                    <div>
                        <label class="text-xs font-bold uppercase tracking-wide text-slate-400">Status</label>
                        <select v-model="form.status" class="oled-input mt-1 w-full text-xs">
                            <option value="active">Active (Available for Purchase)</option>
                            <option value="inactive">Inactive (Archived / Hidden)</option>
                        </select>
                    </div>

                    <!-- Number of Shared Users / Devices -->
                    <div class="md:col-span-2 bg-slate-900/80 border border-slate-800 p-3.5 rounded-2xl">
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-xs font-extrabold uppercase tracking-wide text-amber-400 flex items-center gap-1.5">
                                <Users class="w-4 h-4" />
                                Number of Shared Users (Simultaneous Devices)
                            </label>
                            <span class="text-[11px] font-bold text-white bg-slate-950 px-2.5 py-0.5 rounded-lg border border-slate-700">
                                {{ form.shared_users || 1 }} Device{{ form.shared_users > 1 ? 's' : '' }}
                            </span>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 mb-2.5">
                            <button v-for="preset in sharedUsersPresets" :key="preset.count" type="button" @click="applySharedPreset(preset)" :disabled="isCumulativeHotspot"
                                class="px-2.5 py-2 rounded-xl text-xs font-extrabold border transition-all text-center"
                                :class="[form.shared_users === preset.count ? 'bg-amber-500 text-slate-950 border-amber-500 shadow-md shadow-amber-500/20' : 'bg-slate-950 border-slate-800 text-slate-300 hover:border-slate-700', isCumulativeHotspot ? 'opacity-50 cursor-not-allowed' : '']">
                                {{ preset.label }}
                            </button>
                        </div>
                        <input v-model.number="form.shared_users" type="number" min="1" :max="isCumulativeHotspot ? 1 : 100" :disabled="isCumulativeHotspot" placeholder="Custom device count (e.g. 1, 2, 4)" class="oled-input w-full text-xs font-mono" />
                        <span class="text-[10px] text-slate-500 mt-1 block">
                            {{ isCumulativeHotspot ? 'Cumulative packages allow one connected device at a time in v1.' : 'Each account can be used on up to this many devices at the same time.' }}
                        </span>
                    </div>

                    <!-- Speed Quick Presets -->
                    <div class="md:col-span-2 bg-slate-900/60 border border-slate-800 p-3 rounded-xl">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider flex items-center gap-1">
                                <Zap class="w-3.5 h-3.5 text-amber-400" />
                                Speed Presets
                            </span>
                            <span class="text-[10px] text-slate-400">Click to set download & upload speeds</span>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="preset in speedPresets" :key="preset.label" type="button" @click="applySpeedPreset(preset)"
                                class="px-2.5 py-1 rounded-lg text-xs font-mono font-bold bg-slate-950 border border-slate-700 hover:border-amber-400 hover:text-white text-slate-300 transition-colors">
                                {{ preset.label }}
                            </button>
                        </div>
                    </div>

                    <!-- Download Speed -->
                    <div>
                        <label class="text-xs font-bold uppercase tracking-wide text-slate-400">Download Speed (Mbps) <span class="text-rose-400">*</span></label>
                        <input v-model.number="form.speed_download_mbps" type="number" min="1" required class="oled-input mt-1 w-full" :class="{ 'border-rose-500': form.errors.speed_download_mbps }" />
                    </div>

                    <!-- Upload Speed -->
                    <div>
                        <label class="text-xs font-bold uppercase tracking-wide text-slate-400">Upload Speed (Mbps) <span class="text-rose-400">*</span></label>
                        <input v-model.number="form.speed_upload_mbps" type="number" min="1" required class="oled-input mt-1 w-full" :class="{ 'border-rose-500': form.errors.speed_upload_mbps }" />
                    </div>

                    <!-- Price -->
                    <div>
                        <label class="text-xs font-bold uppercase tracking-wide text-slate-400">Price (KES) <span class="text-rose-400">*</span></label>
                        <input v-model.number="form.price" type="number" min="0" step="0.01" required placeholder="e.g. 100" class="oled-input mt-1 w-full font-bold text-amber-400" :class="{ 'border-rose-500': form.errors.price }" />
                    </div>

                    <!-- Billing Cycle (Fixed policy only) -->
                    <div v-if="form.access_type !== 'hotspot' || form.time_policy !== 'cumulative'">
                        <label class="text-xs font-bold uppercase tracking-wide text-slate-400">Billing Cycle <span class="text-rose-400">*</span></label>
                        <select v-model="form.billing_cycle" class="oled-input mt-1 w-full" :class="{ 'border-rose-500': form.errors.billing_cycle }">
                            <option value="hourly">Hourly (1 Hour)</option>
                            <option value="daily">Daily (24 Hours)</option>
                            <option value="weekly">Weekly (7 Days)</option>
                            <option value="monthly">Monthly (30 Days)</option>
                            <option value="custom">Custom Duration</option>
                        </select>
                    </div>

                    <!-- Time Policy (Hotspot only) -->
                    <div v-if="form.access_type === 'hotspot'">
                        <label class="text-xs font-bold uppercase tracking-wide text-slate-400">Time Policy</label>
                        <select v-model="form.time_policy" class="oled-input mt-1 w-full" :class="{ 'border-rose-500': form.errors.time_policy }">
                            <option value="fixed">Fixed Validity (Wall-clock)</option>
                            <option value="cumulative">Metered Package (Cumulative Connected Time)</option>
                        </select>
                        <p v-if="form.errors.time_policy" class="mt-1 text-xs text-rose-400">{{ form.errors.time_policy }}</p>
                    </div>

                    <!-- Cumulative Quota & Hard Validity (in Hours, decimals allowed) -->
                    <div v-if="form.access_type === 'hotspot' && form.time_policy === 'cumulative'" class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="text-xs font-bold uppercase tracking-wide text-slate-400">Connected Quota (Hours) <span class="text-rose-400">*</span></label>
                            <input v-model.number="form.cumulative_quota_hours" type="number" step="0.01" min="0.02" required placeholder="e.g. 1.5" class="oled-input mt-1 w-full" :class="{ 'border-rose-500': form.errors.cumulative_quota_seconds }" />
                            <p class="mt-1 text-[11px] text-slate-500">Decimals allowed (1.5 = 1h 30m)</p>
                            <p v-if="form.errors.cumulative_quota_seconds" class="mt-1 text-xs text-rose-400">{{ form.errors.cumulative_quota_seconds }}</p>
                        </div>
                        <div>
                            <label class="text-xs font-bold uppercase tracking-wide text-slate-400">Hard Validity (Hours) <span class="text-rose-400">*</span></label>
                            <input v-model.number="form.validity_hours" type="number" step="0.01" min="0.02" max="24" required placeholder="e.g. 24" class="oled-input mt-1 w-full" :class="{ 'border-rose-500': form.errors.validity_seconds }" />
                            <p class="mt-1 text-[11px] text-slate-500">Max 24 hours from activation</p>
                            <p v-if="form.errors.validity_seconds" class="mt-1 text-xs text-rose-400">{{ form.errors.validity_seconds }}</p>
                        </div>
                    </div>

                    <!-- Duration Hours -->
                    <div v-if="!isCumulativeHotspot">
                        <div class="flex items-center justify-between">
                            <label class="text-xs font-bold uppercase tracking-wide text-slate-400">Duration (Hours)</label>
                            <span v-if="durationPreview" class="text-[10px] font-bold text-amber-400">{{ durationPreview }}</span>
                        </div>
                        <input v-model.number="form.duration_hours" type="number" min="1" placeholder="e.g. 720" class="oled-input mt-1 w-full" :class="{ 'border-rose-500': form.errors.duration_hours }" />
                    </div>

                    <!-- FUP Data Limit -->
                    <div>
                        <div class="flex items-center justify-between">
                            <label class="text-xs font-bold uppercase tracking-wide text-slate-400">FUP Data Cap (MB)</label>
                            <span class="text-[10px] font-bold" :class="form.data_limit_mb ? 'text-amber-400' : 'text-emerald-400'">{{ fupPreview }}</span>
                        </div>
                        <input v-model.number="form.data_limit_mb" type="number" min="0" placeholder="Optional (0 or blank for unlimited)" class="oled-input mt-1 w-full" />
                    </div>

                    <!-- MikroTik Rate Limit -->
                    <div class="md:col-span-2">
                        <div class="flex items-center justify-between">
                            <label class="text-xs font-bold uppercase tracking-wide text-slate-400">Speed limit (upload / download)</label>
                            <span class="text-[10px] text-slate-500">Use values such as 5M/10M for 5 Mbps upload and 10 Mbps download</span>
                        </div>
                        <input v-model="form.mikrotik_rate_limit" class="oled-input mt-1 w-full font-mono" placeholder="Leave blank to use the plan default (e.g. 5M/10M)" />
                    </div>

                    <!-- PPPoE Default Password -->
                    <div v-if="form.access_type === 'pppoe' || form.access_type === 'both'" class="md:col-span-2">
                        <label class="text-xs font-bold uppercase tracking-wide text-slate-400">PPPoE Default Password</label>
                        <input v-model="form.pppoe_password" type="password" autocomplete="new-password" class="oled-input mt-1 w-full font-mono" placeholder="Optional package default password" />
                    </div>

                    <!-- Checkboxes -->
                    <div class="md:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2">
                        <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-900/60 border border-slate-800 cursor-pointer hover:border-slate-700 transition-colors">
                            <input v-model="form.is_hotspot_visible" type="checkbox" class="h-4 w-4 rounded accent-amber-500" />
                            <span class="text-xs font-semibold text-slate-200">Show on Hotspot Portal</span>
                        </label>

                        <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-900/60 border border-slate-800 cursor-pointer hover:border-slate-700 transition-colors">
                            <input v-model="form.is_public" type="checkbox" class="h-4 w-4 rounded accent-amber-500" />
                            <span class="text-xs font-semibold text-slate-200">Public Catalog</span>
                        </label>

                        <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-900/60 border border-slate-800 cursor-pointer hover:border-slate-700 transition-colors">
                            <input v-model="form.is_featured" type="checkbox" class="h-4 w-4 rounded accent-amber-500" />
                            <span class="text-xs font-semibold text-slate-200">Featured Badge</span>
                        </label>
                    </div>
                </div>

                <!-- Footer Buttons -->
                <div class="flex justify-end gap-3 pt-4 border-t border-slate-800 mt-4">
                    <button type="button" @click="closeModal" class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-700 text-slate-400 hover:text-white transition-colors">
                        Cancel
                    </button>
                    <button type="submit" :disabled="form.processing" class="oled-btn-primary px-5 py-2.5 text-xs font-bold flex items-center gap-2">
                        <span v-if="form.processing">Saving...</span>
                        <span v-else>{{ editing ? 'Update Package' : 'Create Package' }}</span>
                    </button>
                </div>
            </form>
        </Sidepanel>

        <!-- Package Created Celebration Pop-up Modal -->
        <PackageCreatedModal
            :show="showCreatedModal"
            :package="createdPackageData"
            :message="packageSuccessMessage"
            @close="showCreatedModal = false"
            @createAnother="showCreatedModal = false; openCreateModal()"
        />
    </AuthenticatedLayout>
</template>
