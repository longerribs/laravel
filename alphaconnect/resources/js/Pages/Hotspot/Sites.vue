<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import SuccessToast from '@/Components/Network/PackageCreatedModal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import { 
    Radio, 
    Plus, 
    Edit, 
    Trash2, 
    Download, 
    Server, 
    Palette, 
    ExternalLink, 
    Globe, 
    Phone, 
    ShieldCheck, 
    ShieldAlert, 
    CheckCircle2, 
    XCircle,
    Eye,
    Layers,
    Wifi
} from 'lucide-vue-next';

const props = defineProps({
    sites: Object,
    themes: {
        type: Array,
        default: () => [],
    },
    routers: {
        type: Array,
        default: () => [],
    },
});

const showModal = ref(false);
const isEditing = ref(false);
const showDeleteModal = ref(false);
const siteToDelete = ref(null);
const activeTab = ref('general');

// Toast notification state
const toast = ref({ show: false, type: 'success', message: '' });

function showToast(message, type = 'success') {
    toast.value = { show: true, type, message };
    window.clearTimeout(showToast._timer);
    showToast._timer = window.setTimeout(() => {
        toast.value.show = false;
    }, 4000);
}

const form = useForm({
    id: null,
    name: '',
    site_code: '',
    router_id: '',
    active_theme_id: '',
    hotspot_server_name: '',
    public_portal_url: '',
    status: 'active',
    brand_name: '',
    contact_phone: '',
    portal_mode: 'live',
    custom_css: '',
});

const openCreateModal = () => {
    isEditing.value = false;
    activeTab.value = 'general';
    form.reset();
    form.clearErrors();
    form.status = 'active';
    form.portal_mode = 'live';
    if (props.themes.length > 0) {
        form.active_theme_id = props.themes[0].id;
    }
    showModal.value = true;
};

const openEditModal = (site) => {
    isEditing.value = true;
    activeTab.value = 'general';
    form.clearErrors();
    form.id = site.id;
    form.name = site.name || '';
    form.site_code = site.site_code || '';
    form.router_id = site.router_id || '';
    form.active_theme_id = site.active_theme_id || '';
    form.hotspot_server_name = site.hotspot_server_name || '';
    form.public_portal_url = site.public_portal_url || '';
    form.status = site.status || 'active';
    form.brand_name = site.brand_name || '';
    form.contact_phone = site.contact_phone || '';
    form.portal_mode = site.portal_mode || 'live';
    form.custom_css = site.custom_css || '';
    showModal.value = true;
};

const submitForm = () => {
    if (isEditing.value) {
        form.put(route('hotspot.sites.update', { site: form.id }), {
            preserveScroll: true,
            onSuccess: () => {
                showModal.value = false;
                showToast('Hotspot site updated successfully.', 'success');
            },
            onError: () => {
                showToast('Failed to update site. Check the form for errors.', 'error');
            },
        });
    } else {
        form.post(route('hotspot.sites.store'), {
            preserveScroll: true,
            onSuccess: () => {
                showModal.value = false;
                showToast('Hotspot site created successfully.', 'success');
            },
            onError: () => {
                showToast('Failed to create site. Check the form for errors.', 'error');
            },
        });
    }
};

const confirmDelete = (site) => {
    siteToDelete.value = site;
    showDeleteModal.value = true;
};

const executeDelete = () => {
    if (!siteToDelete.value) return;
    const name = siteToDelete.value.name;
    router.delete(route('hotspot.sites.destroy', { site: siteToDelete.value.id }), {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteModal.value = false;
            siteToDelete.value = null;
            showToast(`"${name}" has been deleted.`, 'success');
        },
        onError: () => {
            showToast('Failed to delete site. Please try again.', 'error');
        },
    });
};

const activeSitesCount = computed(() => {
    return (props.sites?.data || []).filter(s => s.status === 'active').length;
});

const connectedRoutersCount = computed(() => {
    return (props.sites?.data || []).filter(s => s.router_id !== null).length;
});
</script>

<template>
    <Head title="Hotspot Sites & Gateways" />

    <AuthenticatedLayout>
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <div class="p-2.5 rounded-xl bg-[var(--brand)]/15 border border-[var(--brand)]/30 text-[var(--brand)]">
                            <Radio class="w-6 h-6" />
                        </div>
                        <div>
                            <h1 class="text-2xl font-black tracking-tight text-[var(--text-main)] flex items-center gap-2">
                                Hotspot Sites & Gateways
                            </h1>
                            <p class="text-xs text-[var(--text-muted)] mt-0.5">
                                Manage physical hotspot venues, assign MikroTik routers, configure portal URLs, and export router bundles.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <Link 
                        :href="route('hotspot.themes.index')" 
                        class="px-3.5 py-2 rounded-xl text-xs font-bold border border-[var(--border-card)] bg-slate-900/80 text-[var(--text-muted)] hover:text-white flex items-center gap-2"
                    >
                        <Palette class="w-4 h-4" />
                        <span>Portal Themes</span>
                    </Link>

                    <Link 
                        :href="route('hotspot.preview')" 
                        class="px-3.5 py-2 rounded-xl text-xs font-bold border border-[var(--border-card)] bg-slate-900/80 text-[var(--text-muted)] hover:text-white flex items-center gap-2"
                    >
                        <Eye class="w-4 h-4" />
                        <span>Live Preview</span>
                    </Link>

                    <button 
                        @click="openCreateModal" 
                        class="oled-btn-primary px-4 py-2 text-xs font-bold flex items-center gap-2 shadow-lg"
                    >
                        <Plus class="w-4 h-4" />
                        <span>New Hotspot Site</span>
                    </button>
                </div>
            </div>

            <!-- Metric Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="oled-card p-4 flex items-center justify-between">
                    <div>
                        <div class="text-2xl font-black text-white tracking-tight">
                            {{ sites?.total || sites?.data?.length || 0 }}
                        </div>
                        <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wider mt-1">
                            Configured Sites
                        </div>
                    </div>
                    <div class="p-3 rounded-xl bg-[var(--brand)]/10 text-[var(--brand)] border border-[var(--brand)]/20">
                        <Radio class="w-5 h-5" />
                    </div>
                </div>

                <div class="oled-card p-4 flex items-center justify-between">
                    <div>
                        <div class="text-2xl font-black text-emerald-400 tracking-tight">
                            {{ activeSitesCount }}
                        </div>
                        <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wider mt-1">
                            Active Venues
                        </div>
                    </div>
                    <div class="p-3 rounded-xl bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                        <CheckCircle2 class="w-5 h-5" />
                    </div>
                </div>

                <div class="oled-card p-4 flex items-center justify-between">
                    <div>
                        <div class="text-2xl font-black text-cyan-400 tracking-tight">
                            {{ connectedRoutersCount }}
                        </div>
                        <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wider mt-1">
                            Routers Linked
                        </div>
                    </div>
                    <div class="p-3 rounded-xl bg-cyan-500/10 text-cyan-400 border border-cyan-500/20">
                        <Server class="w-5 h-5" />
                    </div>
                </div>
            </div>

            <!-- Sites Table Card -->
            <div class="oled-card overflow-hidden">
                <div class="p-4 border-b border-[var(--border-card)] flex items-center justify-between">
                    <h2 class="text-xs font-black text-[var(--text-main)] uppercase tracking-[0.14em] flex items-center gap-2">
                        <Layers class="w-4 h-4 text-[var(--brand)]" />
                        Configured HotSpot Venues
                    </h2>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="border-b border-[var(--border-card)] bg-slate-950/60">
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Site Name / Code</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Assigned Router</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Server / Theme</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Public Portal URL</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Status</th>
                                <th class="px-4 py-3 text-right font-bold text-[var(--text-muted)] uppercase tracking-widest">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--border-card)]">
                            <tr v-for="site in sites.data" :key="site.id" class="hover:bg-[var(--surface-hover)] transition-colors">
                                <td class="px-4 py-3.5">
                                    <div class="font-extrabold text-[var(--text-main)] text-sm">
                                        {{ site.name }}
                                    </div>
                                    <div class="font-mono text-[11px] text-[var(--brand)] mt-0.5 font-bold">
                                        {{ site.site_code }}
                                    </div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div v-if="site.router" class="flex items-center gap-1.5">
                                        <Server class="w-3.5 h-3.5 text-slate-400" />
                                        <span class="font-bold text-slate-200">{{ site.router.name }}</span>
                                    </div>
                                    <div v-if="site.router" class="text-[10px] text-slate-500 font-mono mt-0.5">
                                        {{ site.router.management_ip || 'No IP set' }}
                                    </div>
                                    <span v-else class="text-amber-400/80 font-semibold text-[11px] flex items-center gap-1">
                                        <ShieldAlert class="w-3.5 h-3.5" /> No Router Linked
                                    </span>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div class="font-medium text-slate-300 flex items-center gap-1.5">
                                        <Palette class="w-3.5 h-3.5 text-[var(--brand)]" />
                                        <span>{{ site.theme?.name || 'Default Theme' }}</span>
                                    </div>
                                    <div class="text-[10px] text-slate-500 font-mono mt-0.5">
                                        Server: {{ site.hotspot_server_name || 'all / default' }}
                                    </div>
                                </td>
                                <td class="px-4 py-3.5">
                                    <div v-if="site.public_portal_url" class="flex items-center gap-1 text-[11px] text-slate-300 font-mono">
                                        <Globe class="w-3 h-3 text-cyan-400 shrink-0" />
                                        <a :href="site.public_portal_url" target="_blank" class="hover:underline text-cyan-300 truncate max-w-xs">
                                            {{ site.public_portal_url }}
                                        </a>
                                    </div>
                                    <span v-else class="text-slate-600 text-[11px]">—</span>
                                </td>
                                <td class="px-4 py-3.5">
                                    <span :class="[
                                        'px-2.5 py-0.5 rounded-lg text-[10px] font-bold border inline-flex items-center gap-1',
                                        site.status === 'active' 
                                            ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30' 
                                            : 'bg-slate-500/15 text-slate-400 border-slate-500/30'
                                    ]">
                                        <span class="w-1.5 h-1.5 rounded-full" :class="site.status === 'active' ? 'bg-emerald-400' : 'bg-slate-500'"></span>
                                        {{ site.status === 'active' ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-right">
                                    <div class="flex justify-end gap-2">
                                        <!-- Download Bundle -->
                                        <a 
                                            :href="route('hotspot.sites.bundle', { site: site.id })" 
                                            title="Download RouterOS Flash Bundle"
                                            class="px-2.5 py-1.5 rounded-lg text-[10px] font-bold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30 hover:bg-cyan-500/25 transition-all inline-flex items-center gap-1.5"
                                        >
                                            <Download class="w-3 h-3" />
                                            <span>Bundle</span>
                                        </a>

                                        <!-- Edit -->
                                        <button 
                                            @click="openEditModal(site)" 
                                            class="px-2.5 py-1.5 rounded-lg text-[10px] font-bold bg-slate-800 text-slate-300 border border-slate-700 hover:bg-slate-700 transition-all inline-flex items-center gap-1"
                                        >
                                            <Edit class="w-3 h-3" />
                                            <span>Edit</span>
                                        </button>

                                        <!-- Delete -->
                                        <button 
                                            @click="confirmDelete(site)" 
                                            class="px-2.5 py-1.5 rounded-lg text-[10px] font-bold bg-rose-500/15 text-rose-300 border border-rose-500/30 hover:bg-rose-500/25 transition-all inline-flex items-center gap-1"
                                        >
                                            <Trash2 class="w-3 h-3" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!sites.data || !sites.data.length">
                                <td colspan="6" class="px-4 py-16 text-center text-[var(--text-muted)] space-y-2">
                                    <Radio class="w-8 h-8 mx-auto text-slate-600 mb-2" />
                                    <div class="font-bold text-slate-400">No HotSpot sites configured yet</div>
                                    <p class="text-xs text-slate-600 max-w-sm mx-auto">
                                        Click "New Hotspot Site" to link your first MikroTik router, assign a captive portal theme, and generate router flash files.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="sites.links && sites.links.length > 3" class="p-4 border-t border-[var(--border-card)] flex items-center justify-between">
                    <div class="text-xs text-slate-400">
                        Showing {{ sites.from || 0 }} to {{ sites.to || 0 }} of {{ sites.total }} sites
                    </div>
                    <div class="flex items-center gap-1">
                        <Link 
                            v-for="(link, i) in sites.links" 
                            :key="i"
                            :href="link.url || '#'"
                            :class="[
                                'px-2.5 py-1 rounded-lg text-xs font-bold border transition-all',
                                link.active 
                                    ? 'bg-[var(--brand)]/15 text-[var(--brand)] border-[var(--brand)]/40 shadow-sm' 
                                    : 'bg-slate-900 text-slate-400 border-slate-800 hover:text-white',
                                !link.url ? 'opacity-30 pointer-events-none' : ''
                            ]"
                            v-html="link.label"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- Create / Edit Site Modal -->
        <Modal :show="showModal" @close="showModal = false" max-width="2xl">
            <div class="p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-4">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-[var(--brand)]/15 border border-[var(--brand)]/30 text-[var(--brand)]">
                            <Radio class="w-5 h-5" />
                        </div>
                        <div>
                            <h3 class="text-base font-black text-white">
                                {{ isEditing ? 'Edit Hotspot Site' : 'Create Hotspot Site' }}
                            </h3>
                            <p class="text-xs text-[var(--text-muted)]">
                                Configure router bindings, captive portal URLs, and servlet bundle properties.
                            </p>
                        </div>
                    </div>
                </div>

                <form @submit.prevent="submitForm" class="space-y-4">
                    <!-- Tab Selector -->
                    <div class="flex border-b border-slate-800 gap-4 text-xs font-bold">
                        <button 
                            type="button" 
                            @click="activeTab = 'general'"
                            :class="['pb-2.5 border-b-2 transition-all', activeTab === 'general' ? 'border-[var(--brand)] text-[var(--brand)]' : 'border-transparent text-slate-400 hover:text-white']"
                        >
                            1. General & Hardware
                        </button>
                        <button 
                            type="button" 
                            @click="activeTab = 'branding'"
                            :class="['pb-2.5 border-b-2 transition-all', activeTab === 'branding' ? 'border-[var(--brand)] text-[var(--brand)]' : 'border-transparent text-slate-400 hover:text-white']"
                        >
                            2. Branding & Portal Settings
                        </button>
                    </div>

                    <!-- General & Hardware Tab -->
                    <div v-show="activeTab === 'general'" class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Site / Venue Name *</label>
                                <input v-model="form.name" required placeholder="e.g. Westlands Mall Food Court" class="oled-input mt-1 w-full text-xs" />
                                <span v-if="form.errors.name" class="text-rose-400 text-[10px] block mt-1">{{ form.errors.name }}</span>
                            </div>

                            <div>
                                <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Site Code (Unique) *</label>
                                <input v-model="form.site_code" required placeholder="e.g. WESTLANDS_MALL" class="oled-input mt-1 w-full text-xs font-mono uppercase" />
                                <span v-if="form.errors.site_code" class="text-rose-400 text-[10px] block mt-1">{{ form.errors.site_code }}</span>
                            </div>

                            <div>
                                <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Assigned MikroTik Router</label>
                                <select v-model="form.router_id" class="oled-input mt-1 w-full text-xs">
                                    <option :value="''">-- None / Unassigned --</option>
                                    <option v-for="r in routers" :key="r.id" :value="r.id">
                                        {{ r.name }} ({{ r.management_ip || 'No IP' }})
                                    </option>
                                </select>
                                <span v-if="form.errors.router_id" class="text-rose-400 text-[10px] block mt-1">{{ form.errors.router_id }}</span>
                            </div>

                            <div>
                                <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Active Theme</label>
                                <select v-model="form.active_theme_id" class="oled-input mt-1 w-full text-xs">
                                    <option :value="''">-- Default Theme --</option>
                                    <option v-for="t in themes" :key="t.id" :value="t.id">
                                        {{ t.name }} (Template: {{ t.template || 'classic' }})
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">RouterOS HotSpot Server Name</label>
                                <input v-model="form.hotspot_server_name" placeholder="e.g. hotspot1 or all" class="oled-input mt-1 w-full text-xs font-mono" />
                                <p class="text-[10px] text-slate-500 mt-1">Must match the HotSpot Server name configured in `/ip hotspot` on MikroTik.</p>
                            </div>

                            <div>
                                <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Public Portal FQDN / URL</label>
                                <input v-model="form.public_portal_url" placeholder="https://wifi.alphaconnect.ke" class="oled-input mt-1 w-full text-xs font-mono" />
                                <p class="text-[10px] text-slate-500 mt-1">Public hostname used in RouterOS `redirect.html` bundle files.</p>
                            </div>

                            <div class="md:col-span-2">
                                <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Site Status</label>
                                <div class="flex items-center gap-4 mt-1.5">
                                    <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-300">
                                        <input type="radio" v-model="form.status" value="active" class="text-[var(--brand)] focus:ring-0" />
                                        <span>Active (Serving Clients)</span>
                                    </label>
                                    <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-400">
                                        <input type="radio" v-model="form.status" value="inactive" class="text-[var(--brand)] focus:ring-0" />
                                        <span>Inactive (Disabled)</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Branding & Portal Settings Tab -->
                    <div v-show="activeTab === 'branding'" class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Venue Brand Name</label>
                                <input v-model="form.brand_name" placeholder="e.g. Java House Coffee" class="oled-input mt-1 w-full text-xs" />
                            </div>

                            <div>
                                <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Support Phone / Help Contact</label>
                                <input v-model="form.contact_phone" placeholder="e.g. +254 700 000000" class="oled-input mt-1 w-full text-xs" />
                            </div>

                            <div class="md:col-span-2">
                                <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Portal Mode</label>
                                <select v-model="form.portal_mode" class="oled-input mt-1 w-full text-xs">
                                    <option value="live">Live (Full M-Pesa STK & Voucher Authentication)</option>
                                    <option value="static">Static Servlets Only</option>
                                    <option value="preview">Preview / Sandbox Mode</option>
                                </select>
                            </div>

                            <div class="md:col-span-2">
                                <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Custom CSS (Optional Override)</label>
                                <textarea v-model="form.custom_css" rows="3" placeholder="/* Custom CSS overrides for this site portal */" class="oled-input mt-1 w-full text-xs font-mono"></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 pt-4 border-t border-[var(--border-card)]">
                        <button 
                            type="button" 
                            @click="showModal = false" 
                            class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-800 text-slate-400 hover:text-white"
                        >
                            Cancel
                        </button>
                        <button 
                            type="submit" 
                            :disabled="form.processing"
                            class="oled-btn-primary px-5 py-2 text-xs font-bold flex items-center gap-2 disabled:opacity-50"
                        >
                            <span>{{ form.processing ? 'Saving...' : (isEditing ? 'Save Changes' : 'Create Site') }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- Delete Confirmation Modal -->
        <Modal :show="showDeleteModal" @close="showDeleteModal = false" max-width="md">
            <div class="p-6 space-y-4">
                <div class="flex items-center gap-3 text-rose-400">
                    <div class="p-2.5 rounded-xl bg-rose-500/10 border border-rose-500/20">
                        <Trash2 class="w-6 h-6" />
                    </div>
                    <div>
                        <h3 class="text-base font-black text-white">Delete Hotspot Site</h3>
                        <p class="text-xs text-slate-400">Confirm venue site removal</p>
                    </div>
                </div>

                <p class="text-xs text-slate-300">
                    Are you sure you want to delete <strong class="text-white">{{ siteToDelete?.name }}</strong> (<code class="text-[var(--brand)]">{{ siteToDelete?.site_code }}</code>)? This will unlink the router and remove the venue configuration.
                </p>

                <div class="flex justify-end gap-3 pt-2">
                    <button 
                        type="button" 
                        @click="showDeleteModal = false" 
                        class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-800 text-slate-400 hover:text-white"
                    >
                        Cancel
                    </button>
                    <button 
                        type="button" 
                        @click="executeDelete" 
                        class="px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-500 text-white"
                    >
                        Delete Site
                    </button>
                </div>
            </div>
        </Modal>

        <!-- Success Toast Notification -->
        <SuccessToast
            :show="toast.show && toast.type === 'success'"
            :message="toast.message"
            @close="toast.show = false"
        />

        <!-- Error Toast Notification -->
        <Transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="opacity-0 translate-x-5"
            enter-to-class="opacity-100 translate-x-0"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="opacity-100 translate-x-0"
            leave-to-class="opacity-0 translate-x-5"
        >
            <div
                v-if="toast.show && toast.type === 'error'"
                role="alert"
                aria-live="assertive"
                class="fixed right-4 top-4 z-[60] flex w-[min(22rem,calc(100vw-2rem))] items-start gap-3 rounded-xl border border-rose-500/30 bg-slate-950/95 px-4 py-3 shadow-xl shadow-black/25 backdrop-blur-md"
            >
                <XCircle class="mt-0.5 h-5 w-5 shrink-0 text-rose-400" />
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-white">{{ toast.message }}</p>
                </div>
                <button
                    type="button"
                    title="Dismiss"
                    aria-label="Dismiss notification"
                    class="shrink-0 rounded-md p-1 text-slate-400 transition-colors hover:bg-slate-800 hover:text-white"
                    @click="toast.show = false"
                >
                    <XCircle class="h-4 w-4" />
                </button>
            </div>
        </Transition>
    </AuthenticatedLayout>
</template>
