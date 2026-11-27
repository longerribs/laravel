<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import Paginate from '@/Components/Paginate.vue';
import { 
    UserCheck, 
    Plus, 
    Edit, 
    Trash2, 
    X, 
    AlertTriangle, 
    CheckCircle2, 
    ArrowRight, 
    Phone, 
    Mail, 
    MapPin, 
    Tag, 
    Filter,
    Users
} from 'lucide-vue-next';

const props = defineProps({
    leads: Object,
    plans: {
        type: Array,
        default: () => [],
    },
    stages: {
        type: Object,
        default: () => ({}),
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    counts: {
        type: Object,
        default: () => ({}),
    },
});

// Modal states
const showFormModal = ref(false);
const isEditing = ref(false);
const showDeleteModal = ref(false);
const leadToDelete = ref(null);
const showConvertModal = ref(false);
const leadToConvert = ref(null);
const activeStage = ref(props.filters.stage ?? 'all');

const form = useForm({
    id: null,
    name: '',
    phone: '',
    email: '',
    address: '',
    id_number: '',
    stage: 'new',
    preferred_connection_type: 'pppoe',
    interested_plan_id: null,
    notes: '',
    source: '',
});

const openCreateModal = () => {
    isEditing.value = false;
    form.reset();
    form.clearErrors();
    form.id = null;
    form.stage = 'new';
    form.preferred_connection_type = 'pppoe';
    form.interested_plan_id = null;
    showFormModal.value = true;
};

const openEditModal = (lead) => {
    isEditing.value = true;
    form.clearErrors();
    form.id = lead.id;
    form.name = lead.name || '';
    form.phone = lead.phone || '';
    form.email = lead.email || '';
    form.address = lead.address || '';
    form.id_number = lead.id_number || '';
    form.stage = lead.stage || 'new';
    form.preferred_connection_type = lead.preferred_connection_type || 'pppoe';
    form.interested_plan_id = lead.interested_plan_id || null;
    form.notes = lead.notes || '';
    form.source = lead.source || '';
    showFormModal.value = true;
};

const submitForm = () => {
    if (isEditing.value) {
        form.put(route('leads.update', form.id), {
            preserveScroll: true,
            onSuccess: () => {
                showFormModal.value = false;
                form.reset();
            },
        });
    } else {
        form.post(route('leads.store'), {
            preserveScroll: true,
            onSuccess: () => {
                showFormModal.value = false;
                form.reset();
            },
        });
    }
};

const updateStage = (lead, stage) => {
    router.put(route('leads.update', lead.id), { stage }, { preserveScroll: true });
};

// Convert Modal Flow
const openConvertModal = (lead) => {
    leadToConvert.value = lead;
    showConvertModal.value = true;
};

const confirmConvert = () => {
    if (!leadToConvert.value) return;
    router.post(route('leads.convert', leadToConvert.value.id), {}, {
        onSuccess: () => {
            showConvertModal.value = false;
            leadToConvert.value = null;
        },
    });
};

// Delete Modal Flow
const openDeleteModal = (lead) => {
    leadToDelete.value = lead;
    showDeleteModal.value = true;
};

const confirmDelete = () => {
    if (!leadToDelete.value) return;
    router.delete(route('leads.destroy', leadToDelete.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteModal.value = false;
            leadToDelete.value = null;
        },
    });
};

const filterByStage = (s) => {
    activeStage.value = s;
    router.get(route('leads.index'), { stage: s }, { preserveState: true });
};

const stageColor = {
    new:        'bg-slate-500/20 text-slate-300 border-slate-500/30',
    contacted:  'bg-blue-500/20 text-blue-300 border-blue-500/30',
    interested: 'bg-amber-500/20 text-amber-300 border-amber-500/30',
    quoted:     'bg-purple-500/20 text-purple-300 border-purple-500/30',
    converted:  'bg-emerald-500/20 text-emerald-300 border-emerald-500/30',
    lost:       'bg-rose-500/20 text-rose-300 border-rose-500/30',
};
</script>

<template>
    <Head title="Leads — Sales Pipeline" />
    <AuthenticatedLayout>
        <div class="space-y-6">

            <!-- Header -->
            <div class="oled-card p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border border-[var(--border-card)] bg-[var(--surface-card)]">
                <div>
                    <div class="text-[10px] font-mono-code font-bold uppercase tracking-widest text-[var(--text-muted)] mb-1 flex items-center gap-2">
                        <span class="text-[var(--brand)]">● ALPHACONNECT</span> — SALES PIPELINE
                    </div>
                    <h1 class="text-2xl font-extrabold text-[var(--text-main)]">Leads Pipeline</h1>
                    <p class="text-xs text-[var(--text-muted)] mt-1">Track prospects, manage onboarding stages, and convert verified leads into active subscribers.</p>
                </div>
                <button 
                    @click="openCreateModal"
                    class="flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-[var(--brand)] text-slate-950 hover:brightness-110 transition-all shadow-lg shadow-[var(--brand)]/20 shrink-0"
                >
                    <Plus class="w-4 h-4" /> Add Lead
                </button>
            </div>

            <!-- Stage Counts Filter Bar -->
            <div class="grid grid-cols-3 sm:grid-cols-6 gap-3">
                <button 
                    @click="filterByStage('all')"
                    :class="['oled-card p-3 text-center border-2 transition-all rounded-xl bg-[var(--surface-card)]', activeStage === 'all' ? 'border-[var(--brand)]' : 'border-[var(--border-card)]']"
                >
                    <div class="text-lg font-extrabold text-[var(--text-main)] font-mono-code">{{ counts.all ?? 0 }}</div>
                    <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wide">All Leads</div>
                </button>
                <button 
                    v-for="(info, key) in stages" 
                    :key="key" 
                    @click="filterByStage(key)"
                    :class="['oled-card p-3 text-center border-2 transition-all rounded-xl bg-[var(--surface-card)]', activeStage === key ? 'border-[var(--brand)]' : 'border-[var(--border-card)]']"
                >
                    <div class="text-lg font-extrabold text-[var(--text-main)] font-mono-code">{{ counts[key] ?? 0 }}</div>
                    <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wide">{{ info.label }}</div>
                </button>
            </div>

            <!-- Leads Table -->
            <div class="oled-card overflow-hidden border border-[var(--border-card)] bg-[var(--surface-card)]">
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="border-b border-[var(--border-card)] bg-[var(--surface-hover)]">
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Name & Address</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden sm:table-cell">Contact</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Stage</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden md:table-cell">Type & Plan</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden lg:table-cell">Source</th>
                                <th class="px-4 py-3 text-right font-bold text-[var(--text-muted)] uppercase tracking-widest">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--border-card)]">
                            <tr v-for="lead in (leads.data || leads)" :key="lead.id" class="hover:bg-[var(--surface-hover)] transition-colors group">
                                <td class="px-4 py-3">
                                    <div class="font-bold text-[var(--text-main)]">{{ lead.name }}</div>
                                    <div v-if="lead.address" class="text-[11px] text-[var(--text-muted)] flex items-center gap-1 mt-0.5">
                                        <MapPin class="w-3 h-3" /> {{ lead.address }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 hidden sm:table-cell text-[var(--text-muted)] font-mono-code">
                                    <div v-if="lead.phone">{{ lead.phone }}</div>
                                    <div v-if="lead.email" class="text-[11px] opacity-80">{{ lead.email }}</div>
                                    <div v-if="!lead.phone && !lead.email">—</div>
                                </td>
                                <td class="px-4 py-3">
                                    <select 
                                        @change="updateStage(lead, $event.target.value)" 
                                        :value="lead.stage"
                                        :class="['text-[10px] font-bold px-2 py-1 rounded-lg border cursor-pointer bg-transparent', stageColor[lead.stage]]"
                                    >
                                        <option v-for="(info, key) in stages" :key="key" :value="key" class="bg-slate-900 text-white">{{ info.label }}</option>
                                    </select>
                                </td>
                                <td class="px-4 py-3 hidden md:table-cell">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span :class="['px-2 py-0.5 rounded text-[10px] font-bold border', lead.preferred_connection_type === 'hotspot' ? 'bg-amber-500/10 text-amber-400 border-amber-500/20' : 'bg-cyan-500/10 text-cyan-400 border-cyan-500/20']">
                                            {{ lead.preferred_connection_type?.toUpperCase() || 'PPPOE' }}
                                        </span>
                                        <span v-if="lead.plan" class="text-[11px] text-[var(--text-muted)]">
                                            {{ lead.plan.name }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 hidden lg:table-cell text-[var(--text-muted)] capitalize">
                                    {{ lead.source || 'Direct' }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <!-- Convert Button -->
                                        <button 
                                            v-if="lead.stage !== 'converted'" 
                                            @click="openConvertModal(lead)"
                                            class="text-[10px] font-bold px-2.5 py-1 rounded-lg bg-emerald-500/15 text-emerald-400 border border-emerald-500/30 hover:bg-emerald-500/25 transition-colors flex items-center gap-1"
                                            title="Convert prospect into active subscriber"
                                        >
                                            <span>Convert</span>
                                            <ArrowRight class="w-3 h-3" />
                                        </button>

                                        <!-- Edit Button -->
                                        <button 
                                            @click="openEditModal(lead)" 
                                            class="p-1.5 rounded-lg text-[var(--text-muted)] hover:text-[var(--brand)] hover:bg-[var(--surface-hover)] border border-transparent hover:border-[var(--border-card)] transition-colors"
                                            title="Edit Lead Information"
                                        >
                                            <Edit class="w-3.5 h-3.5" />
                                        </button>

                                        <!-- Delete Button -->
                                        <button 
                                            @click="openDeleteModal(lead)" 
                                            class="p-1.5 rounded-lg text-rose-400 hover:bg-rose-500/15 transition-colors"
                                            title="Delete Lead"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!leads.data?.length && !leads.length">
                                <td colspan="6" class="px-4 py-16 text-center text-[var(--text-muted)]">
                                    No leads found in this stage. 
                                    <button @click="openCreateModal" class="text-[var(--brand)] underline ml-1 font-semibold">Add your first lead.</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <div v-if="leads.meta || leads.links" class="p-4 border-t border-[var(--border-card)] flex justify-between items-center">
                    <div class="text-xs text-[var(--text-muted)]">
                        Showing {{ leads.from ?? 1 }} to {{ leads.to ?? (leads.data?.length || 0) }} of {{ leads.total ?? (leads.data?.length || 0) }} leads
                    </div>
                    <Paginate :meta="leads.meta || leads" />
                </div>
            </div>
        </div>

        <!-- 1. Unified Create & Edit Lead Modal -->
        <Modal :show="showFormModal" @close="showFormModal = false" maxWidth="lg">
            <div class="p-6 bg-[var(--surface-card)] border border-[var(--border-card)] rounded-2xl text-[var(--text-main)]">
                <div class="flex items-center justify-between pb-4 border-b border-[var(--border-card)] mb-4">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-xl bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30">
                            <Users class="w-5 h-5" />
                        </div>
                        <div>
                            <h3 class="font-extrabold text-base">
                                {{ isEditing ? 'Edit Lead Information' : 'Add Lead to Pipeline' }}
                            </h3>
                            <p class="text-xs text-[var(--text-muted)]">
                                {{ isEditing ? 'Update prospect contact details and preferred package' : 'Capture prospect details for follow-up and subscriber onboarding' }}
                            </p>
                        </div>
                    </div>
                    <button @click="showFormModal = false" class="p-1.5 rounded-lg hover:bg-[var(--surface-hover)] text-[var(--text-muted)]">
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <form @submit.prevent="submitForm" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="sm:col-span-2">
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Full Name *</label>
                            <input 
                                v-model="form.name" 
                                required 
                                placeholder="e.g. John Mwangi" 
                                class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-[var(--surface-hover)] text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]" 
                            />
                            <div v-if="form.errors.name" class="text-[11px] text-rose-400 mt-1">{{ form.errors.name }}</div>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Phone Number</label>
                            <input 
                                v-model="form.phone" 
                                placeholder="+254 7..." 
                                class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-[var(--surface-hover)] text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)] font-mono-code" 
                            />
                            <div v-if="form.errors.phone" class="text-[11px] text-rose-400 mt-1">{{ form.errors.phone }}</div>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Email Address</label>
                            <input 
                                v-model="form.email" 
                                type="email" 
                                placeholder="client@example.com" 
                                class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-[var(--surface-hover)] text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]" 
                            />
                            <div v-if="form.errors.email" class="text-[11px] text-rose-400 mt-1">{{ form.errors.email }}</div>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Pipeline Stage</label>
                            <select 
                                v-model="form.stage" 
                                class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-[var(--surface-hover)] text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]"
                            >
                                <option v-for="(info, key) in stages" :key="key" :value="key" class="bg-slate-900">{{ info.label }}</option>
                            </select>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Connection Type</label>
                            <select 
                                v-model="form.preferred_connection_type" 
                                class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-[var(--surface-hover)] text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]"
                            >
                                <option value="pppoe" class="bg-slate-900">PPPoE Broadband</option>
                                <option value="hotspot" class="bg-slate-900">Hotspot Access</option>
                            </select>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Interested Package</label>
                            <select 
                                v-model="form.interested_plan_id" 
                                class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-[var(--surface-hover)] text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]"
                            >
                                <option :value="null" class="bg-slate-900">— None / Unspecified —</option>
                                <option v-for="plan in plans" :key="plan.id" :value="plan.id" class="bg-slate-900">{{ plan.name }}</option>
                            </select>
                        </div>

                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Acquisition Source</label>
                            <select 
                                v-model="form.source" 
                                class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-[var(--surface-hover)] text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]"
                            >
                                <option value="" class="bg-slate-900">— Select Source —</option>
                                <option value="referral" class="bg-slate-900">Referral</option>
                                <option value="walk-in" class="bg-slate-900">Walk-in Client</option>
                                <option value="online" class="bg-slate-900">Website / Portal</option>
                                <option value="call" class="bg-slate-900">Phone Call</option>
                                <option value="social" class="bg-slate-900">Social Media</option>
                                <option value="field" class="bg-slate-900">Field Marketing</option>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Physical Address / Location</label>
                            <input 
                                v-model="form.address" 
                                placeholder="e.g. Westlands, Block B, Apt 4" 
                                class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-[var(--surface-hover)] text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]" 
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Internal Notes</label>
                            <textarea 
                                v-model="form.notes" 
                                rows="2" 
                                placeholder="Additional requirements, installation dates, or discussion notes..." 
                                class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-[var(--surface-hover)] text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)] resize-none"
                            ></textarea>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2.5 pt-4 border-t border-[var(--border-card)]">
                        <button 
                            type="button" 
                            @click="showFormModal = false" 
                            class="px-4 py-2 rounded-xl text-xs font-bold border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] transition-colors"
                        >
                            Cancel
                        </button>
                        <button 
                            type="submit" 
                            :disabled="form.processing" 
                            class="px-5 py-2 rounded-xl text-xs font-bold bg-[var(--brand)] text-slate-950 hover:brightness-110 disabled:opacity-50 transition-all font-mono-code"
                        >
                            {{ isEditing ? 'Update Lead' : 'Save Lead' }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <!-- 2. Delete Confirmation Modal -->
        <Modal :show="showDeleteModal" @close="showDeleteModal = false" maxWidth="sm">
            <div class="p-6 bg-[var(--surface-card)] border border-[var(--border-card)] rounded-2xl text-[var(--text-main)]">
                <div class="flex items-center gap-3 text-rose-400 mb-3">
                    <div class="p-2.5 rounded-xl bg-rose-500/15 border border-rose-500/30">
                        <Trash2 class="w-5 h-5" />
                    </div>
                    <div>
                        <h3 class="font-extrabold text-base text-[var(--text-main)]">Remove Lead</h3>
                        <p class="text-xs text-[var(--text-muted)]">This action cannot be undone.</p>
                    </div>
                </div>
                
                <p class="text-xs text-[var(--text-muted)] mt-2">
                    Are you sure you want to remove <strong class="text-[var(--text-main)] font-bold">"{{ leadToDelete?.name }}"</strong> from the sales pipeline?
                </p>

                <div class="flex justify-end gap-2.5 mt-5">
                    <button 
                        @click="showDeleteModal = false" 
                        class="px-4 py-2 rounded-xl text-xs font-bold border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]"
                    >
                        Cancel
                    </button>
                    <button 
                        @click="confirmDelete" 
                        class="px-4 py-2 rounded-xl text-xs font-bold bg-rose-500 hover:bg-rose-600 text-white transition-colors"
                    >
                        Delete Lead
                    </button>
                </div>
            </div>
        </Modal>

        <!-- 3. Convert to Subscriber Confirmation Modal -->
        <Modal :show="showConvertModal" @close="showConvertModal = false" maxWidth="sm">
            <div class="p-6 bg-[var(--surface-card)] border border-[var(--border-card)] rounded-2xl text-[var(--text-main)]">
                <div class="flex items-center gap-3 text-emerald-400 mb-3">
                    <div class="p-2.5 rounded-xl bg-emerald-500/15 border border-emerald-500/30">
                        <UserCheck class="w-5 h-5" />
                    </div>
                    <div>
                        <h3 class="font-extrabold text-base text-[var(--text-main)]">Convert to Subscriber</h3>
                        <p class="text-xs text-[var(--text-muted)]">Generate subscriber account</p>
                    </div>
                </div>
                
                <p class="text-xs text-[var(--text-muted)] mt-2">
                    Convert prospect <strong class="text-[var(--text-main)] font-bold">"{{ leadToConvert?.name }}"</strong> into a verified subscriber? An account number and directory record will be generated automatically.
                </p>

                <div class="flex justify-end gap-2.5 mt-5">
                    <button 
                        @click="showConvertModal = false" 
                        class="px-4 py-2 rounded-xl text-xs font-bold border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)]"
                    >
                        Cancel
                    </button>
                    <button 
                        @click="confirmConvert" 
                        class="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-500 hover:bg-emerald-600 text-slate-950 font-bold transition-colors"
                    >
                        Confirm Conversion
                    </button>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
