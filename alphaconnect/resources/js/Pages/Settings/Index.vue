<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    Wrench,
    Users,
    Plus,
    Search,
    CheckCircle2,
    XCircle,
    Phone,
    Calendar,
    ArrowRight,
    Shield,
    Sliders,
    Building2,
    HeadphonesIcon,
    Edit2,
    Power,
    Trash2,
    X,
    Filter,
    Check,
} from 'lucide-vue-next';

const props = defineProps({
    tenant: Object,
    technicians: Object,
    stats: Object,
    filters: Object,
});

const activeTab = ref(props.filters.tab || 'technicians');
const search = ref(props.filters.search || '');
const statusFilter = ref(props.filters.status || 'all');

const showCreateModal = ref(false);
const editingTechnician = ref(null);

// Forms
const createForm = useForm({
    name: '',
    phone: '',
    status: 'active',
    notes: '',
});

const editForm = useForm({
    name: '',
    phone: '',
    status: 'active',
    notes: '',
});

const openCreateModal = () => {
    createForm.reset();
    createForm.clearErrors();
    showCreateModal.value = true;
};

const openEditModal = (technician) => {
    editingTechnician.value = technician;
    editForm.reset();
    editForm.clearErrors();
    editForm.name = technician.name;
    editForm.phone = technician.phone;
    editForm.status = technician.status;
    editForm.notes = technician.notes || '';
};

const closeModals = () => {
    showCreateModal.value = false;
    editingTechnician.value = null;
};

const submitCreate = () => {
    createForm.post(route('technicians.store'), {
        preserveScroll: true,
        onSuccess: () => {
            closeModals();
            createForm.reset();
        },
    });
};

const submitEdit = () => {
    if (!editingTechnician.value) return;
    editForm.put(route('technicians.update', editingTechnician.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeModals();
        },
    });
};

const toggleTechnicianStatus = (technician) => {
    const action = technician.status === 'active' ? 'deactivate' : 'activate';
    if (confirm(`Are you sure you want to ${action} technician ${technician.name}?`)) {
        router.patch(route('technicians.toggleStatus', technician.id), {}, { preserveScroll: true });
    }
};

const deleteTechnician = (technician) => {
    if (confirm(`Are you sure you want to remove technician ${technician.name}? If they have assigned tickets, they will be deactivated instead.`)) {
        router.delete(route('technicians.destroy', technician.id), { preserveScroll: true });
    }
};

let searchDebounce = null;
const handleSearch = () => {
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        router.get(
            route('settings.index'),
            { search: search.value, status: statusFilter.value, tab: activeTab.value },
            { preserveState: true, replace: true }
        );
    }, 300);
};

const filterByStatus = (status) => {
    statusFilter.value = status;
    router.get(
        route('settings.index'),
        { search: search.value, status, tab: activeTab.value },
        { preserveState: true, replace: true }
    );
};

const switchTab = (tab) => {
    activeTab.value = tab;
    router.get(
        route('settings.index'),
        { search: search.value, status: statusFilter.value, tab },
        { preserveState: true, replace: true }
    );
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    const date = new Date(dateStr);
    return date.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
};

const getInitials = (name) => {
    if (!name) return 'TC';
    return name
        .split(' ')
        .map((n) => n[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();
};
</script>

<template>
    <Head title="Settings & Technician Management" />
    <AuthenticatedLayout>
        <div class="space-y-6 max-w-7xl mx-auto">
            <!-- Header Banner -->
            <div class="oled-card p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="text-[10px] font-mono-code font-bold uppercase tracking-widest text-[var(--text-muted)] mb-1 flex items-center gap-2">
                        <span class="text-[var(--brand)]">● ALPHACONNECT</span> — SYSTEM SETTINGS
                    </div>
                    <h1 class="text-2xl font-extrabold text-[var(--text-main)] font-space-grotesk tracking-tight">
                        Settings & Staff Management
                    </h1>
                    <p class="text-xs text-[var(--text-muted)] mt-1">
                        Configure tenant preferences and manage support technicians assignable to tickets.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        v-if="activeTab === 'technicians'"
                        @click="openCreateModal"
                        class="flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-[var(--brand)] text-slate-950 hover:brightness-110 transition-all shadow-lg shadow-[var(--brand)]/20 shrink-0 cursor-pointer"
                    >
                        <Plus class="w-4 h-4" /> Register Technician
                    </button>
                </div>
            </div>

            <!-- Tab Navigation Bar -->
            <div class="flex items-center gap-2 border-b border-[var(--border-card)] pb-2 text-xs font-bold">
                <button
                    @click="switchTab('technicians')"
                    :class="[
                        'flex items-center gap-2 px-4 py-2 rounded-xl transition-all cursor-pointer',
                        activeTab === 'technicians'
                            ? 'bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30 font-bold'
                            : 'text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)]'
                    ]"
                >
                    <Wrench class="w-4 h-4" />
                    <span>Technician Management</span>
                    <span class="ml-1 px-1.5 py-0.2 rounded-md bg-[var(--brand)]/20 text-[var(--brand)] text-[10px] font-mono">
                        {{ stats.total }}
                    </span>
                </button>

                <button
                    @click="switchTab('general')"
                    :class="[
                        'flex items-center gap-2 px-4 py-2 rounded-xl transition-all cursor-pointer',
                        activeTab === 'general'
                            ? 'bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30 font-bold'
                            : 'text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)]'
                    ]"
                >
                    <Sliders class="w-4 h-4" />
                    <span>General Settings</span>
                </button>
            </div>

            <!-- ========================================== -->
            <!-- TAB 1: TECHNICIAN MANAGEMENT               -->
            <!-- ========================================== -->
            <div v-if="activeTab === 'technicians'" class="space-y-6">
                <!-- Metric Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="oled-card p-4 flex items-center justify-between">
                        <div>
                            <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wide">Total Technicians</div>
                            <div class="text-2xl font-extrabold text-[var(--text-main)] mt-1 font-space-grotesk">{{ stats.total }}</div>
                        </div>
                        <div class="w-10 h-10 rounded-xl bg-[var(--brand)]/10 text-[var(--brand)] flex items-center justify-center">
                            <Users class="w-5 h-5" />
                        </div>
                    </div>

                    <div class="oled-card p-4 flex items-center justify-between border border-emerald-500/20">
                        <div>
                            <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wide">Active Support Staff</div>
                            <div class="text-2xl font-extrabold text-emerald-400 mt-1 font-space-grotesk">{{ stats.active }}</div>
                        </div>
                        <div class="w-10 h-10 rounded-xl bg-emerald-500/10 text-emerald-400 flex items-center justify-center">
                            <CheckCircle2 class="w-5 h-5" />
                        </div>
                    </div>

                    <div class="oled-card p-4 flex items-center justify-between border border-slate-700/30">
                        <div>
                            <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wide">Inactive Staff</div>
                            <div class="text-2xl font-extrabold text-slate-400 mt-1 font-space-grotesk">{{ stats.inactive }}</div>
                        </div>
                        <div class="w-10 h-10 rounded-xl bg-slate-800/40 text-slate-400 flex items-center justify-center">
                            <XCircle class="w-5 h-5" />
                        </div>
                    </div>
                </div>

                <!-- Filters & Search Toolbar -->
                <div class="oled-card p-4 flex flex-col md:flex-row items-center justify-between gap-3">
                    <div class="relative w-full md:w-80">
                        <Search class="w-4 h-4 text-[var(--text-muted)] absolute left-3 top-2.5" />
                        <input
                            v-model="search"
                            @input="handleSearch"
                            type="text"
                            placeholder="Search technicians by name or phone..."
                            class="oled-input w-full pl-9 pr-3 py-2 text-xs rounded-xl focus:outline-none"
                        />
                    </div>

                    <div class="flex items-center gap-1.5 w-full md:w-auto overflow-x-auto">
                        <span class="text-[10px] font-bold uppercase text-[var(--text-muted)] mr-2 flex items-center gap-1">
                            <Filter class="w-3 h-3" /> Status:
                        </span>
                        <button
                            v-for="st in ['all', 'active', 'inactive']"
                            :key="st"
                            @click="filterByStatus(st)"
                            :class="[
                                'px-3 py-1.5 rounded-lg text-xs font-semibold uppercase tracking-wider transition-colors cursor-pointer',
                                statusFilter === st
                                    ? 'bg-[var(--brand)] text-slate-950 font-bold'
                                    : 'bg-slate-900/40 text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-slate-800'
                            ]"
                        >
                            {{ st }}
                        </button>
                    </div>
                </div>

                <!-- Technicians Table -->
                <div class="oled-card overflow-hidden">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="border-b border-[var(--border-card)] bg-slate-950/50">
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Technician</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Phone Number</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Status</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden sm:table-cell">Open Tickets</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden md:table-cell">Total Assigned</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden lg:table-cell">Date Added</th>
                                <th class="px-4 py-3 text-right font-bold text-[var(--text-muted)] uppercase tracking-widest">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--border-card)]">
                            <tr
                                v-for="tech in technicians.data"
                                :key="tech.id"
                                class="hover:bg-[var(--surface-hover)] transition-colors group"
                            >
                                <!-- Name & Avatar -->
                                <td class="px-4 py-3 font-semibold text-[var(--text-main)]">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-xl bg-gradient-to-br from-[var(--brand)]/30 to-slate-800 border border-[var(--brand)]/30 text-[var(--brand)] font-extrabold text-[11px] flex items-center justify-center shrink-0">
                                            {{ getInitials(tech.name) }}
                                        </div>
                                        <div>
                                            <div class="font-bold text-[var(--text-main)] flex items-center gap-2">
                                                <span>{{ tech.name }}</span>
                                            </div>
                                            <div v-if="tech.notes" class="text-[10px] text-[var(--text-muted)] truncate max-w-xs">
                                                {{ tech.notes }}
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Phone -->
                                <td class="px-4 py-3 font-mono font-bold text-slate-300">
                                    <div class="flex items-center gap-1.5">
                                        <Phone class="w-3.5 h-3.5 text-slate-400" />
                                        <span>+{{ tech.phone }}</span>
                                    </div>
                                </td>

                                <!-- Status Badge -->
                                <td class="px-4 py-3">
                                    <span
                                        :class="[
                                            'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider border',
                                            tech.status === 'active'
                                                ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30'
                                                : 'bg-slate-800/40 text-slate-400 border-slate-700/40'
                                        ]"
                                    >
                                        <span :class="['w-1.5 h-1.5 rounded-full', tech.status === 'active' ? 'bg-emerald-400' : 'bg-slate-500']"></span>
                                        {{ tech.status }}
                                    </span>
                                </td>

                                <!-- Open Tickets -->
                                <td class="px-4 py-3 hidden sm:table-cell">
                                    <Link
                                        :href="route('support.index', { search: tech.name, status: 'open' })"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-blue-500/10 text-blue-400 border border-blue-500/20 font-mono font-bold hover:bg-blue-500/20 transition-colors"
                                        title="Click to view open tickets"
                                    >
                                        <HeadphonesIcon class="w-3 h-3" />
                                        <span>{{ tech.open_tickets_count ?? 0 }}</span>
                                    </Link>
                                </td>

                                <!-- Total Tickets -->
                                <td class="px-4 py-3 hidden md:table-cell font-mono text-[var(--text-muted)]">
                                    {{ tech.tickets_count ?? 0 }} tickets
                                </td>

                                <!-- Date Added -->
                                <td class="px-4 py-3 hidden lg:table-cell text-[var(--text-muted)] font-mono text-[11px]">
                                    {{ formatDate(tech.created_at) }}
                                </td>

                                <!-- Actions -->
                                <td class="px-4 py-3 text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        <!-- Edit -->
                                        <button
                                            @click="openEditModal(tech)"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition-colors"
                                            title="Edit technician details"
                                        >
                                            <Edit2 class="w-3.5 h-3.5" />
                                        </button>

                                        <!-- Toggle Active / Inactive -->
                                        <button
                                            @click="toggleTechnicianStatus(tech)"
                                            :class="[
                                                'p-1.5 rounded-lg transition-colors',
                                                tech.status === 'active'
                                                    ? 'text-amber-400 hover:bg-amber-500/10'
                                                    : 'text-emerald-400 hover:bg-emerald-500/10'
                                            ]"
                                            :title="tech.status === 'active' ? 'Deactivate technician' : 'Activate technician'"
                                        >
                                            <Power class="w-3.5 h-3.5" />
                                        </button>

                                        <!-- Delete -->
                                        <button
                                            @click="deleteTechnician(tech)"
                                            class="p-1.5 rounded-lg text-rose-400 hover:bg-rose-500/10 transition-colors"
                                            title="Delete technician"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="!technicians.data || !technicians.data.length">
                                <td colspan="7" class="px-4 py-16 text-center text-[var(--text-muted)]">
                                    <div class="flex flex-col items-center justify-center space-y-2">
                                        <Wrench class="w-8 h-8 text-slate-600 mb-1" />
                                        <div class="font-bold text-[var(--text-main)] text-sm">No technicians found</div>
                                        <p class="text-xs text-[var(--text-muted)] max-w-sm">
                                            Register your first technician to start assigning support tickets directly from the Support module.
                                        </p>
                                        <button
                                            @click="openCreateModal"
                                            class="mt-2 px-3.5 py-2 rounded-xl bg-[var(--brand)] text-slate-950 font-bold text-xs hover:brightness-110 transition-all cursor-pointer"
                                        >
                                            Register Technician Now
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ========================================== -->
            <!-- TAB 2: GENERAL SETTINGS                    -->
            <!-- ========================================== -->
            <div v-if="activeTab === 'general'" class="space-y-6">
                <div class="oled-card p-6 space-y-4">
                    <div class="flex items-center gap-3 pb-3 border-b border-[var(--border-card)]">
                        <div class="w-10 h-10 rounded-xl bg-[var(--brand)]/10 text-[var(--brand)] flex items-center justify-center">
                            <Building2 class="w-5 h-5" />
                        </div>
                        <div>
                            <h2 class="text-base font-extrabold text-[var(--text-main)]">Tenant Configuration</h2>
                            <p class="text-xs text-[var(--text-muted)]">Current ISP instance details and system telemetry.</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 text-xs">
                        <div class="p-4 rounded-xl bg-slate-950/40 border border-[var(--border-card)]">
                            <span class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wider">Tenant Name</span>
                            <div class="font-bold text-sm text-[var(--text-main)] mt-1">{{ tenant?.name || 'Default ISP' }}</div>
                        </div>

                        <div class="p-4 rounded-xl bg-slate-950/40 border border-[var(--border-card)]">
                            <span class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wider">Account Number</span>
                            <div class="font-bold font-mono text-sm text-[var(--brand)] mt-1">{{ tenant?.account_number || 'TEN-001' }}</div>
                        </div>

                        <div class="p-4 rounded-xl bg-slate-950/40 border border-[var(--border-card)]">
                            <span class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wider">Contact Phone</span>
                            <div class="font-bold font-mono text-sm text-slate-300 mt-1">{{ tenant?.phone || '—' }}</div>
                        </div>
                    </div>
                </div>

                <!-- Fast Links to related modules -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <Link
                        :href="route('outreach.settings')"
                        class="oled-card p-5 hover:border-[var(--brand)]/40 transition-all flex items-center justify-between group"
                    >
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-amber-500/10 text-amber-400 flex items-center justify-center group-hover:scale-105 transition-transform">
                                <Phone class="w-5 h-5" />
                            </div>
                            <div>
                                <div class="font-bold text-sm text-[var(--text-main)]">SMS Gateway & Wallet Settings</div>
                                <div class="text-xs text-[var(--text-muted)] mt-0.5">Configure TalkSasa sender ID, wallet balance, and top-up rules.</div>
                            </div>
                        </div>
                        <ArrowRight class="w-4 h-4 text-[var(--text-muted)] group-hover:text-[var(--brand)] group-hover:translate-x-1 transition-all" />
                    </Link>

                    <Link
                        :href="route('billing.index')"
                        class="oled-card p-5 hover:border-[var(--brand)]/40 transition-all flex items-center justify-between group"
                    >
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-emerald-500/10 text-emerald-400 flex items-center justify-center group-hover:scale-105 transition-transform">
                                <Shield class="w-5 h-5" />
                            </div>
                            <div>
                                <div class="font-bold text-sm text-[var(--text-main)]">Platform Licensing & Billing</div>
                                <div class="text-xs text-[var(--text-muted)] mt-0.5">Manage subscription tier, invoices, and feature limits.</div>
                            </div>
                        </div>
                        <ArrowRight class="w-4 h-4 text-[var(--text-muted)] group-hover:text-[var(--brand)] group-hover:translate-x-1 transition-all" />
                    </Link>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- REGISTER TECHNICIAN MODAL                  -->
        <!-- ========================================== -->
        <Teleport to="body">
            <div v-if="showCreateModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/75 backdrop-blur-sm">
                <div class="w-full max-w-md oled-card rounded-2xl shadow-2xl p-6 space-y-4 border border-[var(--border-card)] animate-in fade-in zoom-in-95 duration-150">
                    <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-3">
                        <div class="flex items-center gap-2.5">
                            <div class="w-7 h-7 rounded-lg bg-[var(--brand)]/15 text-[var(--brand)] flex items-center justify-center">
                                <Plus class="w-4 h-4" />
                            </div>
                            <h3 class="font-extrabold text-[var(--text-main)] text-base font-space-grotesk">Register New Technician</h3>
                        </div>
                        <button @click="closeModals" class="p-1 rounded-lg hover:bg-[var(--surface-hover)] text-[var(--text-muted)]">
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <form @submit.prevent="submitCreate" class="space-y-4 text-xs">
                        <!-- Full Name -->
                        <div>
                            <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1">
                                Full Name <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="createForm.name"
                                type="text"
                                required
                                placeholder="e.g. Kelvin Mwangi"
                                class="oled-input w-full px-3 py-2 rounded-xl focus:outline-none"
                            />
                            <div v-if="createForm.errors.name" class="text-rose-400 text-[11px] mt-1 font-semibold">
                                {{ createForm.errors.name }}
                            </div>
                        </div>

                        <!-- Phone Number -->
                        <div>
                            <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1">
                                Phone Number (Kenyan Format) <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <Phone class="w-4 h-4 text-[var(--text-muted)] absolute left-3 top-2.5" />
                                <input
                                    v-model="createForm.phone"
                                    type="text"
                                    required
                                    placeholder="0712345678 or +2547XXXXXXXX"
                                    class="oled-input w-full pl-9 pr-3 py-2 rounded-xl focus:outline-none font-mono"
                                />
                            </div>
                            <p class="text-[10px] text-[var(--text-muted)] mt-1">
                                Accepts 07XXXXXXXX, 01XXXXXXXX, or +2547XXXXXXXX. Will be normalized to 254XXXXXXXXX for SMS notifications.
                            </p>
                            <div v-if="createForm.errors.phone" class="text-rose-400 text-[11px] mt-1 font-semibold">
                                {{ createForm.errors.phone }}
                            </div>
                        </div>

                        <!-- Status -->
                        <div>
                            <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1">Status</label>
                            <select
                                v-model="createForm.status"
                                class="oled-input w-full px-3 py-2 rounded-xl focus:outline-none bg-slate-900"
                            >
                                <option value="active">Active (Available for Ticket Assignments)</option>
                                <option value="inactive">Inactive (Unavailable for Assignments)</option>
                            </select>
                            <div v-if="createForm.errors.status" class="text-rose-400 text-[11px] mt-1 font-semibold">
                                {{ createForm.errors.status }}
                            </div>
                        </div>

                        <!-- Notes -->
                        <div>
                            <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1">Specialization / Notes (Optional)</label>
                            <textarea
                                v-model="createForm.notes"
                                rows="2"
                                placeholder="e.g. Fiber splice specialist, Nairobi West coverage area..."
                                class="oled-input w-full px-3 py-2 rounded-xl focus:outline-none resize-none"
                            ></textarea>
                            <div v-if="createForm.errors.notes" class="text-rose-400 text-[11px] mt-1 font-semibold">
                                {{ createForm.errors.notes }}
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-[var(--border-card)]">
                            <button
                                type="button"
                                @click="closeModals"
                                class="px-4 py-2 rounded-xl font-bold text-slate-400 hover:text-white hover:bg-slate-800 transition-colors cursor-pointer"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                :disabled="createForm.processing"
                                class="px-4 py-2 rounded-xl font-bold bg-[var(--brand)] text-slate-950 hover:brightness-110 transition-all shadow-md shadow-[var(--brand)]/20 disabled:opacity-50 cursor-pointer"
                            >
                                {{ createForm.processing ? 'Registering...' : 'Save Technician' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- ========================================== -->
        <!-- EDIT TECHNICIAN MODAL                    -->
        <!-- ========================================== -->
        <Teleport to="body">
            <div v-if="editingTechnician" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/75 backdrop-blur-sm">
                <div class="w-full max-w-md oled-card rounded-2xl shadow-2xl p-6 space-y-4 border border-[var(--border-card)] animate-in fade-in zoom-in-95 duration-150">
                    <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-3">
                        <div class="flex items-center gap-2.5">
                            <div class="w-7 h-7 rounded-lg bg-[var(--brand)]/15 text-[var(--brand)] flex items-center justify-center">
                                <Edit2 class="w-4 h-4" />
                            </div>
                            <h3 class="font-extrabold text-[var(--text-main)] text-base font-space-grotesk">Edit Technician</h3>
                        </div>
                        <button @click="closeModals" class="p-1 rounded-lg hover:bg-[var(--surface-hover)] text-[var(--text-muted)]">
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <form @submit.prevent="submitEdit" class="space-y-4 text-xs">
                        <!-- Full Name -->
                        <div>
                            <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1">
                                Full Name <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="editForm.name"
                                type="text"
                                required
                                class="oled-input w-full px-3 py-2 rounded-xl focus:outline-none"
                            />
                            <div v-if="editForm.errors.name" class="text-rose-400 text-[11px] mt-1 font-semibold">
                                {{ editForm.errors.name }}
                            </div>
                        </div>

                        <!-- Phone Number -->
                        <div>
                            <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1">
                                Phone Number <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <Phone class="w-4 h-4 text-[var(--text-muted)] absolute left-3 top-2.5" />
                                <input
                                    v-model="editForm.phone"
                                    type="text"
                                    required
                                    class="oled-input w-full pl-9 pr-3 py-2 rounded-xl focus:outline-none font-mono"
                                />
                            </div>
                            <div v-if="editForm.errors.phone" class="text-rose-400 text-[11px] mt-1 font-semibold">
                                {{ editForm.errors.phone }}
                            </div>
                        </div>

                        <!-- Status -->
                        <div>
                            <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1">Status</label>
                            <select
                                v-model="editForm.status"
                                class="oled-input w-full px-3 py-2 rounded-xl focus:outline-none bg-slate-900"
                            >
                                <option value="active">Active (Available for Ticket Assignments)</option>
                                <option value="inactive">Inactive (Unavailable for Assignments)</option>
                            </select>
                            <div v-if="editForm.errors.status" class="text-rose-400 text-[11px] mt-1 font-semibold">
                                {{ editForm.errors.status }}
                            </div>
                        </div>

                        <!-- Notes -->
                        <div>
                            <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1">Specialization / Notes</label>
                            <textarea
                                v-model="editForm.notes"
                                rows="2"
                                class="oled-input w-full px-3 py-2 rounded-xl focus:outline-none resize-none"
                            ></textarea>
                            <div v-if="editForm.errors.notes" class="text-rose-400 text-[11px] mt-1 font-semibold">
                                {{ editForm.errors.notes }}
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-[var(--border-card)]">
                            <button
                                type="button"
                                @click="closeModals"
                                class="px-4 py-2 rounded-xl font-bold text-slate-400 hover:text-white hover:bg-slate-800 transition-colors cursor-pointer"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                :disabled="editForm.processing"
                                class="px-4 py-2 rounded-xl font-bold bg-[var(--brand)] text-slate-950 hover:brightness-110 transition-all shadow-md shadow-[var(--brand)]/20 disabled:opacity-50 cursor-pointer"
                            >
                                {{ editForm.processing ? 'Saving...' : 'Update Technician' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
    </AuthenticatedLayout>
</template>

