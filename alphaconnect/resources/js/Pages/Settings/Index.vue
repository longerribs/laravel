<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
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
    CreditCard,
    Palette,
    Sparkles,
    ChevronRight,
    LockKeyhole,
    RadioTower,
} from 'lucide-vue-next';

import axios from 'axios';

const props = defineProps({
    tenant: Object,
    technicians: Object,
    stats: Object,
    filters: Object,
    settingsCapabilities: { type: Object, default: () => ({ canAdministrate: false }) },
    smsSettings: { type: Object, default: null },
    smsWallet: { type: Object, default: null },
    smsApiKey: { type: Object, default: null },
    aiBillingStatus: { type: Object, default: null },
    billingSummary: { type: Object, default: null },
    mustVerifyEmail: { type: Boolean, default: false },
    status: { type: String, default: null },
});

const activeTab = ref(props.filters.section === 'workspace' || props.filters.tab === 'general'
    ? 'general'
    : props.filters.section === 'account' || props.filters.tab === 'account'
        ? 'account'
        : props.filters.section === 'appearance'
            ? 'appearance'
            : 'technicians');
const search = ref(props.filters.search || '');
const settingsSearch = ref('');
const settingsSections = [
    { id: 'technicians', label: 'Support Staff', keywords: 'staff support technicians tickets', adminOnly: false },
    { id: 'general', label: 'Organization', keywords: 'organization tenant workspace', adminOnly: false },
    { id: 'communications', label: 'Communications & SMS', keywords: 'sms sender api key wallet outreach', adminOnly: true },
    { id: 'ai', label: 'ELARA AI', keywords: 'ai budget credits metered elara', adminOnly: true },
    { id: 'account', label: 'Account & Security', keywords: 'profile password delete account', adminOnly: false },
    { id: 'billing', label: 'Billing & Subscription', keywords: 'billing invoices payments license', adminOnly: true },
    { id: 'appearance', label: 'Appearance', keywords: 'theme dark light brand color', adminOnly: false },
];
const filteredSettingsSections = computed(() => {
    const q = settingsSearch.value.trim().toLowerCase();
    return settingsSections.filter((s) => {
        if (s.adminOnly && !props.settingsCapabilities?.canAdministrate) return false;
        if (!q) return true;
        return s.label.toLowerCase().includes(q) || s.keywords.toLowerCase().includes(q);
    });
});
const statusFilter = ref(props.filters.status || 'all');
const appearance = ref({
    mode: typeof localStorage !== 'undefined' ? (localStorage.getItem('alpha_theme_mode') || 'dark') : 'dark',
    brand: typeof localStorage !== 'undefined' ? (localStorage.getItem('alpha_brand_theme') || '#f59e0b') : '#f59e0b',
});

const brandPresets = ['#f59e0b', '#10b981', '#3b82f6', '#8b5cf6', '#f43f5e'];

const setAppearanceMode = (mode) => {
    appearance.value.mode = mode;
    if (typeof localStorage !== 'undefined') {
        localStorage.setItem('alpha_theme_mode', mode);
    }
    if (typeof document !== 'undefined') {
        document.documentElement.setAttribute('data-theme', mode);
    }
};

const setBrandColor = (color) => {
    appearance.value.brand = color;
    if (typeof localStorage !== 'undefined') {
        localStorage.setItem('alpha_brand_theme', color);
    }
    if (typeof document !== 'undefined') {
        document.documentElement.style.setProperty('--brand', color);
    }
};

const resetAppearance = () => {
    setAppearanceMode('dark');
    setBrandColor('#f59e0b');
};

// Communications / SMS state
const smsSenderId = ref(props.smsSettings?.default_sender_id || 'TALKSASA');
const smsAutoExpiry = ref(Boolean(props.smsSettings?.auto_notify_subscription_expiry));
const smsAutoPayment = ref(Boolean(props.smsSettings?.auto_notify_payment_received));
const smsAutoInvoice = ref(Boolean(props.smsSettings?.auto_notify_invoice));
const smsKeyName = ref(props.smsApiKey?.key_name || 'AlphaConnect Tenant Key');
const smsApiKeyInput = ref('');
const smsSaving = ref(false);
const smsKeySaving = ref(false);
const smsMessage = ref('');
const smsError = ref('');

const saveSmsSettings = async () => {
    smsSaving.value = true;
    smsMessage.value = '';
    smsError.value = '';
    try {
        await axios.post(route('api.outreach.settings.update'), {
            default_sender_id: smsSenderId.value,
            auto_notify_subscription_expiry: smsAutoExpiry.value,
            auto_notify_payment_received: smsAutoPayment.value,
            auto_notify_invoice: smsAutoInvoice.value,
        });
        smsMessage.value = 'SMS settings saved.';
    } catch (e) {
        smsError.value = e.response?.data?.message || 'Failed to save SMS settings.';
    } finally {
        smsSaving.value = false;
    }
};

const saveSmsApiKey = async () => {
    if (!smsApiKeyInput.value.trim()) {
        smsError.value = 'Enter a new API key to save.';
        return;
    }
    smsKeySaving.value = true;
    smsMessage.value = '';
    smsError.value = '';
    try {
        await axios.post(route('api.outreach.apikey.save'), {
            api_key: smsApiKeyInput.value,
            key_name: smsKeyName.value,
        });
        smsApiKeyInput.value = '';
        smsMessage.value = 'Tenant API key updated.';
        router.reload({ only: ['smsApiKey'] });
    } catch (e) {
        smsError.value = e.response?.status === 423
            ? 'Password confirmation required. Please confirm your password and try again.'
            : (e.response?.data?.message || 'Failed to save API key.');
    } finally {
        smsKeySaving.value = false;
    }
};

const regenerateSmsApiKey = async () => {
    if (!confirm('Regenerate your Tenant API Key? External integrations using the old key will stop working.')) {
        return;
    }
    smsKeySaving.value = true;
    smsMessage.value = '';
    smsError.value = '';
    try {
        await axios.post(route('api.outreach.apikey.regenerate'));
        smsMessage.value = 'Tenant API key regenerated.';
        router.reload({ only: ['smsApiKey'] });
    } catch (e) {
        smsError.value = e.response?.status === 423
            ? 'Password confirmation required. Please confirm your password and try again.'
            : (e.response?.data?.message || 'Failed to regenerate API key.');
    } finally {
        smsKeySaving.value = false;
    }
};

const orgForm = useForm({
    name: props.tenant?.name || '',
    email: props.tenant?.email || '',
    phone: props.tenant?.phone || '',
});

const saveOrganization = () => {
    orgForm.patch(route('settings.organization.update'), { preserveScroll: true });
};

// Account & Security forms
const authUser = usePage().props.auth?.user;
const accountProfileForm = useForm({
    name: authUser?.name || '',
    email: authUser?.email || '',
});
const accountPasswordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});
const accountDeleteForm = useForm({
    password: '',
});

const saveAccountProfile = () => {
    accountProfileForm.patch(route('profile.update'), { preserveScroll: true });
};

const saveAccountPassword = () => {
    accountPasswordForm.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => accountPasswordForm.reset(),
        onError: () => {
            if (accountPasswordForm.errors.password) {
                accountPasswordForm.reset('password', 'password_confirmation');
            }
            if (accountPasswordForm.errors.current_password) {
                accountPasswordForm.reset('current_password');
            }
        },
    });
};

const deleteAccount = () => {
    if (!confirm('Are you sure you want to permanently delete your account?')) {
        return;
    }
    accountDeleteForm.delete(route('profile.destroy'), {
        preserveScroll: true,
        onFinish: () => accountDeleteForm.reset(),
    });
};
const aiBudget = ref(props.aiBillingStatus?.monthly_budget_ceiling_kes ?? 0);
const aiFreeCredits = ref(props.aiBillingStatus?.free_tier_credits ?? 0);
const aiMeteredEnabled = ref(Boolean(props.aiBillingStatus?.metered_billing_enabled));
const aiSaving = ref(false);
const aiMessage = ref('');
const aiError = ref('');

const saveAiSettings = async () => {
    aiSaving.value = true;
    aiMessage.value = '';
    aiError.value = '';
    try {
        await axios.patch(route('ai.tenant.settings'), {
            ai_monthly_budget_ceiling_kes: aiBudget.value,
            ai_free_tier_credits: aiFreeCredits.value,
            ai_metered_billing_enabled: aiMeteredEnabled.value,
        });
        aiMessage.value = 'ELARA AI settings saved.';
        router.reload({ only: ['aiBillingStatus'] });
    } catch (e) {
        aiError.value = e.response?.data?.message || 'Failed to save ELARA AI settings.';
    } finally {
        aiSaving.value = false;
    }
};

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
            route('settings.section', { section: activeTab.value === 'general' ? 'workspace' : activeTab.value }),
            { search: search.value, status: statusFilter.value },
            { preserveState: true, replace: true }
        );
    }, 300);
};

const filterByStatus = (status) => {
    statusFilter.value = status;
    router.get(
        route('settings.section', { section: activeTab.value === 'general' ? 'workspace' : activeTab.value }),
        { search: search.value, status },
        { preserveState: true, replace: true }
    );
};

const switchTab = (tab) => {
    if (tab === 'communications') {
        router.visit(route('outreach.settings'));
        return;
    }

    if (tab === 'ai') {
        router.visit(route('settings.section', { section: 'elara-ai' }));
        return;
    }

    if (tab === 'account') {
        activeTab.value = 'account';
        router.get(route('settings.section', { section: 'account' }), {}, { preserveState: true, replace: true });
        return;
    }

    if (tab === 'billing') {
        router.visit(route('billing.index'));
        return;
    }

    if (tab === 'appearance') {
        activeTab.value = 'appearance';
        router.get(route('settings.section', { section: 'appearance' }), {}, { preserveState: true, replace: true });
        return;
    }

    activeTab.value = tab;
    router.get(
        route('settings.section', { section: tab === 'general' ? 'workspace' : tab }),
        { search: search.value, status: statusFilter.value },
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
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-[var(--border-card)] pb-2 text-xs font-bold">
                <div class="flex flex-wrap items-center gap-2">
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
                    <span>Support Staff</span>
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
                    <span>Organization</span>
                </button>

                <button
                    v-if="settingsCapabilities?.canAdministrate"
                    @click="switchTab('communications')"
                    :class="[
                        'flex items-center gap-2 px-4 py-2 rounded-xl transition-all cursor-pointer',
                        activeTab === 'communications'
                            ? 'bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30 font-bold'
                            : 'text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)]'
                    ]"
                >
                    <RadioTower class="w-4 h-4" />
                    <span>Communications &amp; SMS</span>
                </button>

                <button
                    v-if="settingsCapabilities?.canAdministrate"
                    @click="switchTab('ai')"
                    :class="[
                        'flex items-center gap-2 px-4 py-2 rounded-xl transition-all cursor-pointer',
                        activeTab === 'ai'
                            ? 'bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30 font-bold'
                            : 'text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)]'
                    ]"
                >
                    <Sparkles class="w-4 h-4" />
                    <span>ELARA AI</span>
                </button>

                <button
                    @click="switchTab('account')"
                    :class="[
                        'flex items-center gap-2 px-4 py-2 rounded-xl transition-all cursor-pointer',
                        activeTab === 'account'
                            ? 'bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30 font-bold'
                            : 'text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)]'
                    ]"
                >
                    <Shield class="w-4 h-4" />
                    <span>Account &amp; Security</span>
                </button>

                <button
                    v-if="settingsCapabilities?.canAdministrate"
                    @click="switchTab('billing')"
                    :class="[
                        'flex items-center gap-2 px-4 py-2 rounded-xl transition-all cursor-pointer',
                        activeTab === 'billing'
                            ? 'bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30 font-bold'
                            : 'text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)]'
                    ]"
                >
                    <CreditCard class="w-4 h-4" />
                    <span>Billing &amp; Subscription</span>
                </button>

                <button
                    @click="switchTab('appearance')"
                    :class="[
                        'flex items-center gap-2 px-4 py-2 rounded-xl transition-all cursor-pointer',
                        activeTab === 'appearance'
                            ? 'bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30 font-bold'
                            : 'text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)]'
                    ]"
                >
                    <Palette class="w-4 h-4" />
                    <span>Appearance</span>
                </button>
                </div>

                <div class="relative w-full sm:w-56">
                    <Search class="w-3.5 h-3.5 text-[var(--text-muted)] absolute left-3 top-1/2 -translate-y-1/2" />
                    <input
                        v-model="settingsSearch"
                        type="text"
                        placeholder="Jump to setting..."
                        class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] pl-8 pr-3 py-1.5 text-xs font-normal text-[var(--text-main)]"
                    />
                    <div
                        v-if="settingsSearch.trim()"
                        class="absolute right-0 left-0 mt-1 rounded-xl border border-[var(--border-card)] bg-[var(--bg-card)] shadow-xl z-20 p-1 space-y-0.5"
                    >
                        <button
                            v-for="sec in filteredSettingsSections"
                            :key="sec.id"
                            @click="switchTab(sec.id); settingsSearch = ''"
                            class="w-full text-left px-3 py-1.5 rounded-lg text-xs text-[var(--text-main)] hover:bg-[var(--surface-hover)] cursor-pointer"
                        >
                            {{ sec.label }}
                        </button>
                        <div v-if="filteredSettingsSections.length === 0" class="px-3 py-1.5 text-[11px] text-[var(--text-muted)]">
                            No matching sections
                        </div>
                    </div>
                </div>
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
            <!-- TAB 2: WORKSPACE SETTINGS                 -->
            <!-- ========================================== -->
            <div v-if="activeTab === 'general'" class="space-y-5">
                <section v-if="settingsCapabilities?.canAdministrate" class="oled-card p-6 space-y-4">
                    <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-3">
                        <div>
                            <h3 class="text-sm font-bold text-[var(--text-main)]">Organization Details</h3>
                            <p class="text-[11px] text-[var(--text-muted)]">Update your tenant display name and primary contact details.</p>
                        </div>
                        <Building2 class="w-5 h-5 text-[var(--brand)]" />
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">Organization Name</label>
                            <input v-model="orgForm.name" type="text" class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                            <p v-if="orgForm.errors.name" class="mt-1 text-[11px] text-rose-400">{{ orgForm.errors.name }}</p>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">Contact Email</label>
                            <input v-model="orgForm.email" type="email" class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                            <p v-if="orgForm.errors.email" class="mt-1 text-[11px] text-rose-400">{{ orgForm.errors.email }}</p>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">Contact Phone</label>
                            <input v-model="orgForm.phone" type="text" class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                            <p v-if="orgForm.errors.phone" class="mt-1 text-[11px] text-rose-400">{{ orgForm.errors.phone }}</p>
                        </div>
                    </div>
                    <div class="pt-2 flex items-center justify-between">
                        <span v-if="orgForm.recentlySuccessful" class="text-xs text-emerald-400 font-medium">Organization updated.</span>
                        <span v-else></span>
                        <button @click="saveOrganization" :disabled="orgForm.processing" class="px-4 py-2 rounded-xl bg-[var(--brand)] text-black text-xs font-bold hover:opacity-90 disabled:opacity-50 cursor-pointer">
                            {{ orgForm.processing ? 'Saving...' : 'Save Organization' }}
                        </button>
                    </div>
                </section>
                <div class="oled-card p-5 sm:p-6">
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-5">
                        <div>
                            <div class="text-[10px] font-mono-code font-bold uppercase tracking-widest text-[var(--brand)]">Workspace settings</div>
                            <h2 class="mt-1 text-lg font-extrabold text-[var(--text-main)]">{{ tenant?.name || 'Tenant workspace' }}</h2>
                            <p class="mt-1 text-xs text-[var(--text-muted)]">
                                Review tenant identity, regional defaults, support coverage, and shortcuts to operational configuration.
                            </p>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 lg:min-w-[380px]">
                            <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2">
                                <div class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Status</div>
                                <div class="mt-1 text-xs font-bold capitalize" :class="tenant?.status === 'active' ? 'text-emerald-500' : 'text-amber-500'">{{ tenant?.status || 'unknown' }}</div>
                            </div>
                            <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2">
                                <div class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Currency</div>
                                <div class="mt-1 text-xs font-bold text-[var(--text-main)]">{{ tenant?.currency || '—' }}</div>
                            </div>
                            <div class="col-span-2 sm:col-span-1 rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2">
                                <div class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Timezone</div>
                                <div class="mt-1 truncate text-xs font-bold text-[var(--text-main)]">{{ tenant?.timezone || '—' }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
                    <section class="oled-card p-5 xl:col-span-2">
                        <div class="flex items-center gap-3 pb-4 border-b border-[var(--border-card)]">
                            <div class="w-10 h-10 rounded-xl bg-[var(--brand)]/10 text-[var(--brand)] flex items-center justify-center"><Building2 class="w-5 h-5" /></div>
                            <div>
                                <h3 class="font-bold text-sm text-[var(--text-main)]">Organization profile</h3>
                                <p class="text-[11px] text-[var(--text-muted)]">Current tenant information. Managed identity fields are read-only here.</p>
                            </div>
                        </div>
                        <dl class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-x-5 gap-y-4 text-xs">
                            <div><dt class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Organization name</dt><dd class="mt-1 font-bold text-[var(--text-main)]">{{ tenant?.name || '—' }}</dd></div>
                            <div><dt class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Account number</dt><dd class="mt-1 font-mono font-bold text-[var(--brand)]">{{ tenant?.account_number || 'Managed' }}</dd></div>
                            <div><dt class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Contact email</dt><dd class="mt-1 break-all text-[var(--text-main)]">{{ tenant?.email || 'Not configured' }}</dd></div>
                            <div><dt class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Contact phone</dt><dd class="mt-1 font-mono text-[var(--text-main)]">{{ tenant?.phone || 'Not configured' }}</dd></div>
                        </dl>
                        <div class="mt-4 flex items-center gap-2 text-[10px] text-[var(--text-muted)]">
                            <Shield class="w-3.5 h-3.5" />
                            <span>Tenant UUID, slug, account number, and status are platform-managed.</span>
                        </div>
                    </section>

                    <section class="oled-card p-5">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-violet-500/10 text-violet-500 flex items-center justify-center"><Users class="w-5 h-5" /></div>
                            <div><h3 class="font-bold text-sm text-[var(--text-main)]">Support coverage</h3><p class="text-[11px] text-[var(--text-muted)]">Technicians available for assignment.</p></div>
                        </div>
                        <div class="mt-5 grid grid-cols-2 gap-3">
                            <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-3">
                                <div class="text-2xl font-extrabold text-[var(--text-main)]">{{ stats.active }}</div>
                                <div class="text-[9px] uppercase tracking-wider text-emerald-500">Active</div>
                            </div>
                            <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-3">
                                <div class="text-2xl font-extrabold text-[var(--text-main)]">{{ stats.inactive }}</div>
                                <div class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Inactive</div>
                            </div>
                        </div>
                        <button @click="switchTab('technicians')" class="mt-4 w-full flex items-center justify-between rounded-xl border border-[var(--border-card)] px-3 py-2.5 text-left hover:border-[var(--brand)]/40 transition-colors">
                            <span class="text-xs font-bold text-[var(--text-main)]">Manage technicians</span>
                            <ChevronRight class="w-4 h-4 text-[var(--text-muted)]" />
                        </button>
                    </section>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <Link :href="route('outreach.settings')" class="oled-card p-5 hover:border-[var(--brand)]/40 transition-colors group">
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-amber-500/10 text-amber-500 flex items-center justify-center"><RadioTower class="w-5 h-5" /></div>
                                <div><h3 class="font-bold text-sm text-[var(--text-main)]">SMS &amp; Communications</h3><p class="mt-1 text-[11px] text-[var(--text-muted)]">Sender, notifications, API key, and wallet.</p></div>
                            </div>
                            <ChevronRight class="w-4 h-4 shrink-0 text-[var(--text-muted)] group-hover:text-[var(--brand)] transition-colors" />
                        </div>
                    </Link>

                    <Link :href="route('billing.index')" class="oled-card p-5 hover:border-[var(--brand)]/40 transition-colors group">
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-emerald-500/10 text-emerald-500 flex items-center justify-center"><CreditCard class="w-5 h-5" /></div>
                                <div><h3 class="font-bold text-sm text-[var(--text-main)]">Billing &amp; Subscription</h3><p class="mt-1 text-[11px] text-[var(--text-muted)]">License, invoices, payments, and plan status.</p></div>
                            </div>
                            <ChevronRight class="w-4 h-4 shrink-0 text-[var(--text-muted)] group-hover:text-[var(--brand)] transition-colors" />
                        </div>
                    </Link>

                    <Link :href="route('profile.edit')" class="oled-card p-5 hover:border-[var(--brand)]/40 transition-colors group">
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-rose-500/10 text-rose-500 flex items-center justify-center"><LockKeyhole class="w-5 h-5" /></div>
                                <div><h3 class="font-bold text-sm text-[var(--text-main)]">Account &amp; Security</h3><p class="mt-1 text-[11px] text-[var(--text-muted)]">Profile, password, and account deletion.</p></div>
                            </div>
                            <ChevronRight class="w-4 h-4 shrink-0 text-[var(--text-muted)] group-hover:text-[var(--brand)] transition-colors" />
                        </div>
                    </Link>

                    <div class="oled-card p-5">
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-indigo-500/10 text-indigo-500 flex items-center justify-center"><Palette class="w-5 h-5" /></div>
                                <div>
                                    <h3 class="font-bold text-sm text-[var(--text-main)]">Appearance</h3>
                                    <p class="mt-1 text-[11px] text-[var(--text-muted)]">Device preference: {{ appearance.mode }} mode.</p>
                                    <div class="mt-2 flex items-center gap-2 text-[10px] text-[var(--text-muted)]">
                                        <span class="w-3 h-3 rounded-full border border-white/20" :style="{ backgroundColor: appearance.brand }"></span>
                                        Brand {{ appearance.brand }}
                                    </div>
                                </div>
                            </div>
                        </div>
                        <p class="mt-3 text-[10px] text-[var(--text-muted)]">Use the sidebar “Theme &amp; Settings” drawer to change this device’s appearance.</p>
                    </div>
                </div>

                <section class="oled-card p-5">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-cyan-500/10 text-cyan-500 flex items-center justify-center"><Sparkles class="w-5 h-5" /></div>
                        <div><h3 class="font-bold text-sm text-[var(--text-main)]">ELARA AI policy</h3><p class="text-[11px] text-[var(--text-muted)]">Current tenant policy is shown below; central editing is not yet implemented.</p></div>
                    </div>
                    <dl class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-3"><dt class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Metered billing</dt><dd class="mt-1 text-xs font-bold" :class="tenant?.ai_metered_billing_enabled ? 'text-emerald-500' : 'text-[var(--text-muted)]'">{{ tenant?.ai_metered_billing_enabled ? 'Enabled' : 'Disabled' }}</dd></div>
                        <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-3"><dt class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Monthly ceiling</dt><dd class="mt-1 text-xs font-bold text-[var(--text-main)]">{{ tenant?.ai_monthly_budget_ceiling_kes ? `KES ${Number(tenant.ai_monthly_budget_ceiling_kes).toLocaleString()}` : 'Not set' }}</dd></div>
                        <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-3"><dt class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Free credits</dt><dd class="mt-1 text-xs font-bold text-[var(--text-main)]">{{ tenant?.ai_free_tier_credits ?? '—' }}</dd></div>
                    </dl>
                </section>
            </div>

            <!-- ========================================== -->
            <!-- TAB 3: COMMUNICATIONS & SMS                -->
            <!-- ========================================== -->
            <div v-if="activeTab === 'communications' && settingsCapabilities?.canAdministrate" class="space-y-6">
                <div v-if="smsMessage" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-xs font-medium text-emerald-400">{{ smsMessage }}</div>
                <div v-if="smsError" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-xs font-medium text-rose-400">{{ smsError }}</div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Sender & Notification Triggers -->
                    <section class="oled-card p-6 space-y-4">
                        <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-3">
                            <div>
                                <h3 class="text-sm font-bold text-[var(--text-main)]">Sender ID &amp; Notification Triggers</h3>
                                <p class="text-[11px] text-[var(--text-muted)]">Configure default SMS sender and automated billing alerts.</p>
                            </div>
                            <RadioTower class="w-5 h-5 text-[var(--brand)]" />
                        </div>

                        <div class="space-y-3">
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">Default Sender ID</label>
                                <input v-model="smsSenderId" type="text" class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                            </div>
                            <label class="flex items-center justify-between rounded-xl border border-[var(--border-card)] p-3 cursor-pointer">
                                <span class="text-xs font-medium text-[var(--text-main)]">Auto-notify subscription expiry</span>
                                <input v-model="smsAutoExpiry" type="checkbox" class="rounded border-[var(--border-card)] text-[var(--brand)]" />
                            </label>
                            <label class="flex items-center justify-between rounded-xl border border-[var(--border-card)] p-3 cursor-pointer">
                                <span class="text-xs font-medium text-[var(--text-main)]">Auto-notify payment received</span>
                                <input v-model="smsAutoPayment" type="checkbox" class="rounded border-[var(--border-card)] text-[var(--brand)]" />
                            </label>
                            <label class="flex items-center justify-between rounded-xl border border-[var(--border-card)] p-3 cursor-pointer">
                                <span class="text-xs font-medium text-[var(--text-main)]">Auto-notify invoice generated</span>
                                <input v-model="smsAutoInvoice" type="checkbox" class="rounded border-[var(--border-card)] text-[var(--brand)]" />
                            </label>
                        </div>

                        <div class="pt-2 flex justify-end">
                            <button @click="saveSmsSettings" :disabled="smsSaving" class="px-4 py-2 rounded-xl bg-[var(--brand)] text-black text-xs font-bold hover:opacity-90 disabled:opacity-50 cursor-pointer">
                                {{ smsSaving ? 'Saving...' : 'Save SMS Settings' }}
                            </button>
                        </div>
                    </section>

                    <!-- Tenant API Key & Wallet Summary -->
                    <section class="oled-card p-6 space-y-4">
                        <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-3">
                            <div>
                                <h3 class="text-sm font-bold text-[var(--text-main)]">Tenant API Key &amp; Wallet</h3>
                                <p class="text-[11px] text-[var(--text-muted)]">Manage API credentials and view SMS wallet balance.</p>
                            </div>
                            <LockKeyhole class="w-5 h-5 text-[var(--brand)]" />
                        </div>

                        <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-3 flex items-center justify-between">
                            <div>
                                <div class="text-[10px] uppercase tracking-wider text-[var(--text-muted)]">SMS Wallet Balance</div>
                                <div class="text-sm font-bold text-[var(--text-main)] mt-0.5">{{ smsWallet?.balance ?? '0.00' }} {{ smsWallet?.currency ?? 'KES' }}</div>
                            </div>
                            <Link :href="route('outreach.index')" class="text-xs font-bold text-[var(--brand)] hover:underline">Open Outreach →</Link>
                        </div>

                        <div class="space-y-3">
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">Key Name</label>
                                <input v-model="smsKeyName" type="text" class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">
                                    Current Key: <span class="font-mono text-[var(--text-main)]">{{ smsApiKey?.masked_key || 'Not configured' }}</span>
                                </label>
                                <input v-model="smsApiKeyInput" type="password" placeholder="Enter new API key to replace..." class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                            </div>
                        </div>

                        <div class="pt-2 flex items-center justify-between gap-2">
                            <button @click="regenerateSmsApiKey" :disabled="smsKeySaving" class="px-3 py-2 rounded-xl border border-[var(--border-card)] text-xs font-bold text-[var(--text-main)] hover:bg-[var(--surface-hover)] disabled:opacity-50 cursor-pointer">
                                Regenerate Key
                            </button>
                            <button @click="saveSmsApiKey" :disabled="smsKeySaving" class="px-4 py-2 rounded-xl bg-[var(--brand)] text-black text-xs font-bold hover:opacity-90 disabled:opacity-50 cursor-pointer">
                                {{ smsKeySaving ? 'Saving...' : 'Save API Key' }}
                            </button>
                        </div>
                    </section>
                </div>
            </div>

            <!-- ========================================== -->
            <!-- TAB 4: ELARA AI                            -->
            <!-- ========================================== -->
            <div v-if="activeTab === 'ai' && settingsCapabilities?.canAdministrate" class="space-y-6">
                <div v-if="aiMessage" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-xs font-medium text-emerald-400">{{ aiMessage }}</div>
                <div v-if="aiError" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-xs font-medium text-rose-400">{{ aiError }}</div>

                <section class="oled-card p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-3">
                        <div>
                            <h3 class="text-sm font-bold text-[var(--text-main)]">ELARA AI Budget &amp; Metered Controls</h3>
                            <p class="text-[11px] text-[var(--text-muted)]">Owner/admin controls for monthly spend ceiling, free-tier credits, and metered billing.</p>
                        </div>
                        <Sparkles class="w-5 h-5 text-[var(--brand)]" />
                    </div>

                    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-3">
                            <dt class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Current Month Usage</dt>
                            <dd class="mt-1 text-xs font-bold text-[var(--text-main)]">{{ aiBillingStatus?.current_month_usage_kes ?? 0 }} KES</dd>
                        </div>
                        <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-3">
                            <dt class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Remaining Free Credits</dt>
                            <dd class="mt-1 text-xs font-bold text-[var(--text-main)]">{{ aiBillingStatus?.free_tier_credits_remaining ?? aiBillingStatus?.free_tier_credits ?? 0 }}</dd>
                        </div>
                        <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-3">
                            <dt class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Status</dt>
                            <dd class="mt-1 text-xs font-bold text-[var(--text-main)]">{{ aiBillingStatus?.status_label ?? (aiMeteredEnabled ? 'Metered Active' : 'Free Tier Only') }}</dd>
                        </div>
                    </dl>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">Monthly Budget Ceiling (KES)</label>
                            <input v-model.number="aiBudget" type="number" min="0" max="500000" class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">Free Tier Credits</label>
                            <input v-model.number="aiFreeCredits" type="number" min="0" max="1000" class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                        </div>
                    </div>

                    <label class="flex items-center justify-between rounded-xl border border-[var(--border-card)] p-3 cursor-pointer">
                        <span class="text-xs font-medium text-[var(--text-main)]">Enable metered AI billing beyond free tier</span>
                        <input v-model="aiMeteredEnabled" type="checkbox" class="rounded border-[var(--border-card)] text-[var(--brand)]" />
                    </label>

                    <div class="pt-2 flex justify-end">
                        <button @click="saveAiSettings" :disabled="aiSaving" class="px-4 py-2 rounded-xl bg-[var(--brand)] text-black text-xs font-bold hover:opacity-90 disabled:opacity-50 cursor-pointer">
                            {{ aiSaving ? 'Saving...' : 'Save ELARA AI Settings' }}
                        </button>
                    </div>
                </section>
            </div>

            <!-- ========================================== -->
            <!-- TAB 5: ACCOUNT & SECURITY                  -->
            <!-- ========================================== -->
            <div v-if="activeTab === 'account'" class="space-y-6">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Personal Profile -->
                    <section class="oled-card p-6 space-y-4">
                        <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-3">
                            <div>
                                <h3 class="text-sm font-bold text-[var(--text-main)]">Profile Information</h3>
                                <p class="text-[11px] text-[var(--text-muted)]">Update your signed-in user name and email address.</p>
                            </div>
                            <Users class="w-5 h-5 text-[var(--brand)]" />
                        </div>

                        <div class="space-y-3">
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">Name</label>
                                <input v-model="accountProfileForm.name" type="text" class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                                <p v-if="accountProfileForm.errors.name" class="mt-1 text-[11px] text-rose-400">{{ accountProfileForm.errors.name }}</p>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">Email</label>
                                <input v-model="accountProfileForm.email" type="email" class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                                <p v-if="accountProfileForm.errors.email" class="mt-1 text-[11px] text-rose-400">{{ accountProfileForm.errors.email }}</p>
                            </div>
                        </div>

                        <div class="pt-2 flex items-center justify-between">
                            <span v-if="accountProfileForm.recentlySuccessful" class="text-xs text-emerald-400 font-medium">Saved.</span>
                            <span v-else></span>
                            <button @click="saveAccountProfile" :disabled="accountProfileForm.processing" class="px-4 py-2 rounded-xl bg-[var(--brand)] text-black text-xs font-bold hover:opacity-90 disabled:opacity-50 cursor-pointer">
                                {{ accountProfileForm.processing ? 'Saving...' : 'Save Profile' }}
                            </button>
                        </div>
                    </section>

                    <!-- Update Password -->
                    <section class="oled-card p-6 space-y-4">
                        <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-3">
                            <div>
                                <h3 class="text-sm font-bold text-[var(--text-main)]">Update Password</h3>
                                <p class="text-[11px] text-[var(--text-muted)]">Ensure your account uses a strong, unique password.</p>
                            </div>
                            <LockKeyhole class="w-5 h-5 text-[var(--brand)]" />
                        </div>

                        <div class="space-y-3">
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">Current Password</label>
                                <input v-model="accountPasswordForm.current_password" type="password" class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                                <p v-if="accountPasswordForm.errors.current_password" class="mt-1 text-[11px] text-rose-400">{{ accountPasswordForm.errors.current_password }}</p>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">New Password</label>
                                <input v-model="accountPasswordForm.password" type="password" class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                                <p v-if="accountPasswordForm.errors.password" class="mt-1 text-[11px] text-rose-400">{{ accountPasswordForm.errors.password }}</p>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">Confirm Password</label>
                                <input v-model="accountPasswordForm.password_confirmation" type="password" class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                            </div>
                        </div>

                        <div class="pt-2 flex items-center justify-between">
                            <span v-if="accountPasswordForm.recentlySuccessful" class="text-xs text-emerald-400 font-medium">Password updated.</span>
                            <span v-else></span>
                            <button @click="saveAccountPassword" :disabled="accountPasswordForm.processing" class="px-4 py-2 rounded-xl bg-[var(--brand)] text-black text-xs font-bold hover:opacity-90 disabled:opacity-50 cursor-pointer">
                                {{ accountPasswordForm.processing ? 'Updating...' : 'Update Password' }}
                            </button>
                        </div>
                    </section>
                </div>

                <!-- Delete Account -->
                <section class="oled-card p-6 border border-rose-500/30 space-y-4">
                    <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-3">
                        <div>
                            <h3 class="text-sm font-bold text-rose-400">Delete Account</h3>
                            <p class="text-[11px] text-[var(--text-muted)]">Permanently delete your personal user account. This action cannot be undone.</p>
                        </div>
                        <Trash2 class="w-5 h-5 text-rose-400" />
                    </div>

                    <div class="flex flex-col sm:flex-row items-stretch sm:items-end gap-3">
                        <div class="flex-1">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1">Confirm Password</label>
                            <input v-model="accountDeleteForm.password" type="password" placeholder="Enter your current password..." class="w-full rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] px-3 py-2 text-xs text-[var(--text-main)]" />
                            <p v-if="accountDeleteForm.errors.password" class="mt-1 text-[11px] text-rose-400">{{ accountDeleteForm.errors.password }}</p>
                        </div>
                        <button @click="deleteAccount" :disabled="accountDeleteForm.processing" class="px-4 py-2 rounded-xl bg-rose-600 text-white text-xs font-bold hover:bg-rose-500 disabled:opacity-50 cursor-pointer">
                            {{ accountDeleteForm.processing ? 'Deleting...' : 'Delete Account' }}
                        </button>
                    </div>
                </section>
            </div>

            <!-- ========================================== -->
            <!-- TAB 6: BILLING & SUBSCRIPTION              -->
            <!-- ========================================== -->
            <div v-if="activeTab === 'billing' && settingsCapabilities?.canAdministrate" class="space-y-6">
                <section class="oled-card p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-3">
                        <div>
                            <h3 class="text-sm font-bold text-[var(--text-main)]">Subscription &amp; Billing Summary</h3>
                            <p class="text-[11px] text-[var(--text-muted)]">Overview of your tenant plan, billing contacts, and canonical billing workflows.</p>
                        </div>
                        <CreditCard class="w-5 h-5 text-[var(--brand)]" />
                    </div>

                    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-3">
                            <dt class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Plan / Status</dt>
                            <dd class="mt-1 text-xs font-bold text-[var(--text-main)]">{{ billingSummary?.plan_name ?? 'Standard' }} ({{ billingSummary?.status ?? 'active' }})</dd>
                        </div>
                        <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-3">
                            <dt class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Billing Email</dt>
                            <dd class="mt-1 text-xs font-bold text-[var(--text-main)]">{{ billingSummary?.billing_email ?? '—' }}</dd>
                        </div>
                        <div class="rounded-xl border border-[var(--border-card)] bg-[var(--surface-hover)] p-3">
                            <dt class="text-[9px] uppercase tracking-wider text-[var(--text-muted)]">Billing Phone</dt>
                            <dd class="mt-1 text-xs font-bold text-[var(--text-main)]">{{ billingSummary?.billing_phone ?? '—' }}</dd>
                        </div>
                    </dl>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-2">
                        <Link :href="route('billing.index')" class="oled-card p-4 hover:border-[var(--brand)]/40 transition-colors flex items-center justify-between group">
                            <div>
                                <div class="text-xs font-bold text-[var(--text-main)]">Platform Billing</div>
                                <div class="text-[11px] text-[var(--text-muted)] mt-0.5">Licensing &amp; subscription plans</div>
                            </div>
                            <ChevronRight class="w-4 h-4 text-[var(--text-muted)] group-hover:text-[var(--brand)]" />
                        </Link>
                        <Link :href="route('platform.invoices.index')" class="oled-card p-4 hover:border-[var(--brand)]/40 transition-colors flex items-center justify-between group">
                            <div>
                                <div class="text-xs font-bold text-[var(--text-main)]">Platform Invoices</div>
                                <div class="text-[11px] text-[var(--text-muted)] mt-0.5">View &amp; pay platform invoices</div>
                            </div>
                            <ChevronRight class="w-4 h-4 text-[var(--text-muted)] group-hover:text-[var(--brand)]" />
                        </Link>
                        <Link :href="route('payments.index')" class="oled-card p-4 hover:border-[var(--brand)]/40 transition-colors flex items-center justify-between group">
                            <div>
                                <div class="text-xs font-bold text-[var(--text-main)]">Subscriber Payments</div>
                                <div class="text-[11px] text-[var(--text-muted)] mt-0.5">Settlements &amp; M-Pesa history</div>
                            </div>
                            <ChevronRight class="w-4 h-4 text-[var(--text-muted)] group-hover:text-[var(--brand)]" />
                        </Link>
                    </div>
                </section>
            </div>

            <!-- ========================================== -->
            <!-- TAB 7: APPEARANCE & PREFERENCES            -->
            <!-- ========================================== -->
            <div v-if="activeTab === 'appearance'" class="space-y-6">
                <section class="oled-card p-6 space-y-5">
                    <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-3">
                        <div>
                            <h3 class="text-sm font-bold text-[var(--text-main)]">Appearance &amp; Theme Preferences</h3>
                            <p class="text-[11px] text-[var(--text-muted)]">Browser-local preferences for theme mode and brand accent color.</p>
                        </div>
                        <Palette class="w-5 h-5 text-[var(--brand)]" />
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="space-y-2">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)]">Theme Mode</label>
                            <div class="flex items-center gap-3">
                                <button
                                    @click="setAppearanceMode('dark')"
                                    :class="[
                                        'flex-1 py-2.5 px-4 rounded-xl border text-xs font-bold cursor-pointer transition-all',
                                        appearance.mode === 'dark'
                                            ? 'border-[var(--brand)] bg-[var(--brand)]/15 text-[var(--brand)]'
                                            : 'border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'
                                    ]"
                                >
                                    Dark
                                </button>
                                <button
                                    @click="setAppearanceMode('light')"
                                    :class="[
                                        'flex-1 py-2.5 px-4 rounded-xl border text-xs font-bold cursor-pointer transition-all',
                                        appearance.mode === 'light'
                                            ? 'border-[var(--brand)] bg-[var(--brand)]/15 text-[var(--brand)]'
                                            : 'border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]'
                                    ]"
                                >
                                    Light
                                </button>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)]">Brand Accent Color</label>
                            <div class="flex items-center gap-3">
                                <button
                                    v-for="color in brandPresets"
                                    :key="color"
                                    @click="setBrandColor(color)"
                                    :style="{ backgroundColor: color }"
                                    :class="[
                                        'w-8 h-8 rounded-full cursor-pointer transition-transform',
                                        appearance.brand === color ? 'ring-2 ring-white scale-110' : 'opacity-80 hover:opacity-100'
                                    ]"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="pt-2 flex justify-end">
                        <button @click="resetAppearance" class="px-4 py-2 rounded-xl border border-[var(--border-card)] text-xs font-bold text-[var(--text-main)] hover:bg-[var(--surface-hover)] cursor-pointer">
                            Reset to Defaults
                        </button>
                    </div>
                </section>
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

