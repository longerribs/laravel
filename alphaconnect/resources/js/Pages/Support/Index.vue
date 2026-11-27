<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    HeadphonesIcon,
    Plus,
    X,
    Trash2,
    Search,
    Filter,
    Users,
    Wrench,
    CheckCircle2,
    Clock,
    AlertCircle,
    ArrowUpRight,
    Send,
    Bell,
    Download,
    Layers,
    BarChart3,
    Activity,
    ExternalLink,
    ChevronDown,
} from 'lucide-vue-next';

const props = defineProps({
    tickets: Object,
    customers: Array,
    technicians: Array,
    statuses: Object,
    priorities: Object,
    filters: Object,
    counts: Object,
    analytics: Object,
});

const currentView = ref(props.filters.view || 'inbox'); // 'inbox' or 'analytics'
const search = ref(props.filters.search || '');
const showModal = ref(false);
const assigningTicketId = ref(null);

// Form for New Ticket
const form = useForm({
    customer_id: null,
    technician_id: null,
    subject: '',
    description: '',
    priority: 'normal',
    category: 'connectivity',
    status: 'open',
    notify_customer: true,
    notify_technician: true,
});

// Issue pills from reference design (ticket.png)
const issuePills = [
    { label: 'No internet', category: 'connectivity', priority: 'high' },
    { label: 'Slow speed', category: 'connectivity', priority: 'normal' },
    { label: 'Red light (LOS)', category: 'equipment', priority: 'urgent' },
    { label: 'Paid but still off', category: 'billing', priority: 'urgent' },
    { label: 'Router / Wi-Fi', category: 'equipment', priority: 'normal' },
    { label: 'Moving house', category: 'installation', priority: 'normal' },
    { label: 'New installation', category: 'installation', priority: 'high' },
];

const selectedIssue = ref(null);

const selectIssuePill = (pill) => {
    selectedIssue.value = pill.label;
    form.subject = pill.label;
    form.category = pill.category;
    form.priority = pill.priority;
};

const openCreateModal = () => {
    form.reset();
    form.clearErrors();
    form.priority = 'normal';
    form.category = 'connectivity';
    form.notify_customer = true;
    form.notify_technician = true;
    selectedIssue.value = null;
    showModal.value = true;
};

const submitTicket = () => {
    form.post(route('support.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false;
            form.reset();
        },
    });
};

const updateStatus = (ticket, status) => {
    router.patch(route('support.status', ticket.id), { status }, { preserveScroll: true });
};

const assignTechnician = (ticket, technicianId) => {
    assigningTicketId.value = ticket.id;
    router.patch(
        route('support.assign', ticket.id),
        { technician_id: technicianId ? Number(technicianId) : null },
        {
            preserveScroll: true,
            onFinish: () => {
                assigningTicketId.value = null;
            },
        }
    );
};

const destroy = (ticket) => {
    if (confirm(`Delete ticket #${ticket.ticket_number}?`)) {
        router.delete(route('support.destroy', ticket.id), { preserveScroll: true });
    }
};

let searchDebounce = null;
const handleSearch = () => {
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        router.get(
            route('support.index'),
            { search: search.value, status: props.filters.status, priority: props.filters.priority, view: currentView.value },
            { preserveState: true, replace: true }
        );
    }, 300);
};

const setView = (view) => {
    currentView.value = view;
    router.get(
        route('support.index'),
        { search: search.value, status: props.filters.status, priority: props.filters.priority, view },
        { preserveState: true, replace: true }
    );
};

const priorityColor = {
    low: 'text-slate-400 bg-slate-800/40 border-slate-700/40',
    normal: 'text-blue-400 bg-blue-500/10 border-blue-500/30',
    high: 'text-amber-400 bg-amber-500/10 border-amber-500/30',
    urgent: 'text-rose-400 bg-rose-500/10 border-rose-500/30',
};

const statusColor = {
    open:        'bg-blue-500/15 text-blue-300 border-blue-500/30',
    in_progress: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
    waiting:     'bg-purple-500/15 text-purple-300 border-purple-500/30',
    resolved:    'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
    closed:      'bg-slate-500/15 text-slate-400 border-slate-500/30',
};

// Selected customer details display
const selectedCustomer = computed(() => {
    if (!form.customer_id) return null;
    return props.customers?.find((c) => c.id === form.customer_id) || null;
});

// Auto-fill customer info if subscriber is selected
const handleCustomerSelect = () => {
    // If subscriber selected and no custom subject, provide suggestion
    if (selectedCustomer.value && !form.subject) {
        form.subject = `Support: ${selectedCustomer.value.name}`;
    }
};
</script>

<template>
    <Head title="Support Desk & Tickets" />
    <AuthenticatedLayout>
        <div class="space-y-6 max-w-7xl mx-auto">
            <!-- Header Section (Inspired by Support Desk Reference media_1794052792800_5d91eae8.png) -->
            <div class="oled-card p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="text-[10px] font-mono-code font-bold uppercase tracking-widest text-[var(--text-muted)] mb-1 flex items-center gap-2">
                        <span>TICKETS</span>
                        <span class="opacity-40">—</span>
                        <span class="text-[var(--brand)] uppercase font-extrabold">{{ currentView === 'analytics' ? 'ANALYTICS' : 'INBOX' }}</span>
                    </div>
                    <h1 class="text-2xl font-extrabold text-[var(--text-main)] font-space-grotesk tracking-tight flex items-center gap-1.5">
                        <span>Support</span>
                        <span class="text-[var(--brand)]">desk.</span>
                    </h1>
                    <p class="text-xs text-[var(--text-muted)] mt-1">
                        Queue health at a glance. Drill into open, waiting, or closed tickets when you need the full inbox.
                    </p>
                </div>

                <div class="flex items-center gap-2.5 shrink-0">
                    <!-- Toggle View Buttons -->
                    <button
                        @click="setView('inbox')"
                        :class="[
                            'px-3.5 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer border',
                            currentView === 'inbox'
                                ? 'bg-[var(--brand)]/15 text-[var(--brand)] border-[var(--brand)]/30'
                                : 'bg-slate-900/40 text-[var(--text-muted)] border-[var(--border-card)] hover:text-white'
                        ]"
                    >
                        Browse inbox
                    </button>

                    <button
                        @click="setView('analytics')"
                        :class="[
                            'px-3.5 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer border',
                            currentView === 'analytics'
                                ? 'bg-[var(--brand)]/15 text-[var(--brand)] border-[var(--brand)]/30'
                                : 'bg-slate-900/40 text-[var(--text-muted)] border-[var(--border-card)] hover:text-white'
                        ]"
                    >
                        <BarChart3 class="w-3.5 h-3.5 inline mr-1" /> Analytics
                    </button>

                    <!-- New Ticket Button (Amber Glow) -->
                    <button
                        @click="openCreateModal"
                        class="flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold bg-[var(--brand)] text-slate-950 hover:brightness-110 transition-all shadow-lg shadow-[var(--brand)]/20 cursor-pointer"
                    >
                        <Plus class="w-4 h-4 stroke-[2.5]" />
                        <span>New ticket</span>
                    </button>
                </div>
            </div>

            <!-- KPI Metric Cards (Open, In Progress, Urgent, Resolved) -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <!-- Open -->
                <div class="oled-card p-4 border border-blue-500/20">
                    <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wide">OPEN</div>
                    <div class="text-2xl font-extrabold text-blue-400 mt-1 font-space-grotesk">{{ counts.open }}</div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">awaiting first response</div>
                </div>

                <!-- In Progress -->
                <div class="oled-card p-4 border border-amber-500/20">
                    <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wide">IN PROGRESS</div>
                    <div class="text-2xl font-extrabold text-amber-400 mt-1 font-space-grotesk">{{ counts.in_progress }}</div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">being worked on</div>
                </div>

                <!-- Urgent -->
                <div class="oled-card p-4 border border-rose-500/20">
                    <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wide">URGENT</div>
                    <div class="text-2xl font-extrabold text-rose-400 mt-1 font-space-grotesk">{{ counts.urgent }}</div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">active, highest priority</div>
                </div>

                <!-- Resolved -->
                <div class="oled-card p-4 border border-emerald-500/20">
                    <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wide">RESOLVED</div>
                    <div class="text-2xl font-extrabold text-emerald-400 mt-1 font-space-grotesk">{{ counts.resolved }}</div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">closed out</div>
                </div>
            </div>

            <!-- ======================================================== -->
            <!-- ANALYTICS DASHBOARD VIEW (from Reference 3)              -->
            <!-- ======================================================== -->
            <div v-if="currentView === 'analytics'" class="space-y-6">
                <!-- Ticket Flow 14-day card -->
                <div class="oled-card p-5">
                    <div class="flex items-center justify-between pb-3 border-b border-[var(--border-card)]">
                        <div>
                            <div class="text-sm font-extrabold text-[var(--text-main)]">Ticket flow · last 14 days</div>
                            <div class="text-xs text-[var(--text-muted)] mt-0.5">
                                {{ analytics.flow_opened }} opened · {{ analytics.flow_resolved }} resolved · {{ counts.all }} total in pipeline
                            </div>
                        </div>
                        <button @click="setView('inbox')" class="text-xs font-bold text-[var(--brand)] hover:underline flex items-center gap-1">
                            View inbox <ArrowUpRight class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <div class="h-28 flex items-center justify-center text-xs text-[var(--text-muted)]">
                        <div v-if="counts.all === 0">No ticket activity in the last 14 days</div>
                        <div v-else class="w-full flex items-center justify-around gap-4 py-4">
                            <div class="text-center">
                                <div class="text-xl font-bold font-mono text-blue-400">{{ analytics.flow_opened }}</div>
                                <div class="text-[10px] uppercase text-[var(--text-muted)] mt-1">Opened (14d)</div>
                            </div>
                            <div class="text-center">
                                <div class="text-xl font-bold font-mono text-emerald-400">{{ analytics.flow_resolved }}</div>
                                <div class="text-[10px] uppercase text-[var(--text-muted)] mt-1">Resolved (14d)</div>
                            </div>
                            <div class="text-center">
                                <div class="text-xl font-bold font-mono text-amber-400">{{ counts.open + counts.in_progress }}</div>
                                <div class="text-[10px] uppercase text-[var(--text-muted)] mt-1">Backlog Current</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Priority Mix & Status Pipeline Split -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <!-- Active Priority Mix -->
                    <div class="oled-card p-5 space-y-3">
                        <div>
                            <div class="text-sm font-extrabold text-[var(--text-main)]">Active priority mix</div>
                            <div class="text-xs text-[var(--text-muted)]">Open, in-progress, and waiting tickets by urgency.</div>
                        </div>

                        <div class="flex flex-col items-center justify-center py-6">
                            <div class="w-24 h-24 rounded-full border-4 border-[var(--brand)]/30 flex items-center justify-center relative">
                                <div class="text-center">
                                    <div class="text-xl font-extrabold text-[var(--text-main)] font-mono">
                                        {{ counts.open + counts.in_progress + counts.waiting }}
                                    </div>
                                    <div class="text-[9px] uppercase font-bold text-[var(--text-muted)] tracking-wider">ACTIVE</div>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-4 gap-2 pt-2 border-t border-[var(--border-card)] text-center text-xs">
                            <div><div class="text-slate-400 font-bold font-mono">{{ analytics.priorities.low }}</div><div class="text-[10px] text-[var(--text-muted)] uppercase">Low</div></div>
                            <div><div class="text-blue-400 font-bold font-mono">{{ analytics.priorities.normal }}</div><div class="text-[10px] text-[var(--text-muted)] uppercase">Normal</div></div>
                            <div><div class="text-amber-400 font-bold font-mono">{{ analytics.priorities.high }}</div><div class="text-[10px] text-[var(--text-muted)] uppercase">High</div></div>
                            <div><div class="text-rose-400 font-bold font-mono">{{ analytics.priorities.urgent }}</div><div class="text-[10px] text-[var(--text-muted)] uppercase">Urgent</div></div>
                        </div>
                    </div>

                    <!-- By Status -->
                    <div class="oled-card p-5 space-y-3">
                        <div>
                            <div class="text-sm font-extrabold text-[var(--text-main)]">By status</div>
                            <div class="text-xs text-[var(--text-muted)]">Proportional view of your full ticket pipeline.</div>
                        </div>

                        <div class="space-y-2.5 pt-2">
                            <div class="flex items-center justify-between text-xs">
                                <div class="flex items-center gap-2">
                                    <span class="w-2.5 h-2.5 rounded-full bg-blue-400"></span>
                                    <span class="font-bold text-[var(--text-main)]">Open</span>
                                    <span class="text-[10px] text-[var(--text-muted)]">Needs first response</span>
                                </div>
                                <span class="font-mono font-bold">{{ counts.open }}</span>
                            </div>

                            <div class="flex items-center justify-between text-xs">
                                <div class="flex items-center gap-2">
                                    <span class="w-2.5 h-2.5 rounded-full bg-amber-400"></span>
                                    <span class="font-bold text-[var(--text-main)]">In progress</span>
                                    <span class="text-[10px] text-[var(--text-muted)]">Assigned and underway</span>
                                </div>
                                <span class="font-mono font-bold">{{ counts.in_progress }}</span>
                            </div>

                            <div class="flex items-center justify-between text-xs">
                                <div class="flex items-center gap-2">
                                    <span class="w-2.5 h-2.5 rounded-full bg-purple-400"></span>
                                    <span class="font-bold text-[var(--text-main)]">Waiting</span>
                                    <span class="text-[10px] text-[var(--text-muted)]">Pending subscriber action</span>
                                </div>
                                <span class="font-mono font-bold">{{ counts.waiting }}</span>
                            </div>

                            <div class="flex items-center justify-between text-xs">
                                <div class="flex items-center gap-2">
                                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                                    <span class="font-bold text-[var(--text-main)]">Resolved</span>
                                    <span class="text-[10px] text-[var(--text-muted)]">Fixed and documented</span>
                                </div>
                                <span class="font-mono font-bold">{{ counts.resolved }}</span>
                            </div>

                            <div class="flex items-center justify-between text-xs">
                                <div class="flex items-center gap-2">
                                    <span class="w-2.5 h-2.5 rounded-full bg-slate-400"></span>
                                    <span class="font-bold text-[var(--text-main)]">Closed</span>
                                    <span class="text-[10px] text-[var(--text-muted)]">Archived tickets</span>
                                </div>
                                <span class="font-mono font-bold">{{ counts.closed }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ======================================================== -->
            <!-- INBOX / QUEUE VIEW (TABLE WITH INLINE ASSIGNMENT)         -->
            <!-- ======================================================== -->
            <div v-if="currentView === 'inbox'" class="space-y-4">
                <!-- Filters & Search Toolbar -->
                <div class="oled-card p-4 flex flex-col md:flex-row items-center justify-between gap-3">
                    <div class="relative w-full md:w-80">
                        <Search class="w-4 h-4 text-[var(--text-muted)] absolute left-3 top-2.5" />
                        <input
                            v-model="search"
                            @input="handleSearch"
                            type="text"
                            placeholder="Search by ticket #, subject, subscriber, technician..."
                            class="oled-input w-full pl-9 pr-3 py-2 text-xs rounded-xl focus:outline-none"
                        />
                    </div>

                    <div class="flex items-center gap-1.5 w-full md:w-auto overflow-x-auto text-xs">
                        <span class="text-[10px] font-bold uppercase text-[var(--text-muted)] mr-2 flex items-center gap-1">
                            <Filter class="w-3 h-3" /> Status:
                        </span>
                        <Link
                            v-for="st in ['all', 'open', 'in_progress', 'waiting', 'resolved', 'closed']"
                            :key="st"
                            :href="route('support.index', { status: st, priority: filters.priority, search, view: 'inbox' })"
                            :class="[
                                'px-3 py-1.5 rounded-lg text-xs font-semibold uppercase tracking-wider transition-colors cursor-pointer',
                                (filters.status || 'all') === st
                                    ? 'bg-[var(--brand)] text-slate-950 font-bold'
                                    : 'bg-slate-900/40 text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-slate-800'
                            ]"
                        >
                            {{ st.replace('_', ' ') }}
                        </Link>
                    </div>
                </div>

                <!-- Ticket Table -->
                <div class="oled-card overflow-hidden">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="border-b border-[var(--border-card)] bg-slate-950/50">
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">#</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Subject</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden sm:table-cell">Subscriber</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Assigned Technician</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Status</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden md:table-cell">Priority</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden lg:table-cell">Category</th>
                                <th class="px-4 py-3 text-right font-bold text-[var(--text-muted)] uppercase tracking-widest">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--border-card)]">
                            <tr
                                v-for="ticket in tickets.data"
                                :key="ticket.id"
                                class="hover:bg-[var(--surface-hover)] transition-colors group"
                            >
                                <!-- Ticket Number -->
                                <td class="px-4 py-3 font-mono text-[var(--brand)] font-bold whitespace-nowrap">
                                    {{ ticket.ticket_number }}
                                </td>

                                <!-- Subject -->
                                <td class="px-4 py-3 font-semibold text-[var(--text-main)] max-w-xs truncate">
                                    <div>{{ ticket.subject }}</div>
                                    <div class="text-[10px] text-[var(--text-muted)] truncate">{{ ticket.description }}</div>
                                </td>

                                <!-- Subscriber -->
                                <td class="px-4 py-3 hidden sm:table-cell text-[var(--text-muted)]">
                                    <div v-if="ticket.customer">
                                        <div class="font-bold text-[var(--text-main)]">{{ ticket.customer.name }}</div>
                                        <div class="text-[10px] font-mono text-slate-400">{{ ticket.customer.phone || ticket.customer.account_number }}</div>
                                    </div>
                                    <span v-else class="text-slate-500 italic">— Walk-in —</span>
                                </td>

                                <!-- Assigned Technician (Inline Dropdown with SMS trigger) -->
                                <td class="px-4 py-3">
                                    <div class="relative inline-block w-44">
                                        <select
                                            @change="assignTechnician(ticket, $event.target.value)"
                                            :value="ticket.technician_id || ''"
                                            :disabled="assigningTicketId === ticket.id"
                                            :class="[
                                                'w-full text-[11px] font-semibold px-2.5 py-1.5 rounded-lg border cursor-pointer appearance-none pr-6 transition-all',
                                                ticket.technician
                                                    ? 'bg-amber-500/10 text-amber-300 border-amber-500/30 font-bold'
                                                    : 'bg-slate-900/60 text-[var(--text-muted)] border-[var(--border-card)]'
                                            ]"
                                        >
                                            <option value="">Unassigned</option>
                                            <option
                                                v-for="tech in technicians"
                                                :key="tech.id"
                                                :value="tech.id"
                                            >
                                                {{ tech.name }} (+{{ tech.phone }})
                                            </option>
                                        </select>
                                        <ChevronDown class="w-3.5 h-3.5 text-[var(--text-muted)] absolute right-2 top-2.5 pointer-events-none" />
                                    </div>
                                </td>

                                <!-- Status Select -->
                                <td class="px-4 py-3">
                                    <select
                                        @change="updateStatus(ticket, $event.target.value)"
                                        :value="ticket.status"
                                        :class="['text-[10px] font-bold px-2.5 py-1 rounded-lg border cursor-pointer bg-transparent', statusColor[ticket.status]]"
                                    >
                                        <option v-for="(info, key) in statuses" :key="key" :value="key" class="bg-slate-900 text-slate-200">
                                            {{ info.label }}
                                        </option>
                                    </select>
                                </td>

                                <!-- Priority -->
                                <td class="px-4 py-3 hidden md:table-cell">
                                    <span :class="['font-bold uppercase text-[10px] px-2 py-0.5 rounded-md border', priorityColor[ticket.priority]]">
                                        {{ ticket.priority }}
                                    </span>
                                </td>

                                <!-- Category -->
                                <td class="px-4 py-3 hidden lg:table-cell text-[var(--text-muted)] capitalize">
                                    {{ ticket.category }}
                                </td>

                                <!-- Actions -->
                                <td class="px-4 py-3 text-right">
                                    <div class="flex items-center justify-end gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                                        <button
                                            @click="destroy(ticket)"
                                            class="p-1.5 rounded-lg text-rose-400 hover:bg-rose-500/10 transition-colors"
                                            title="Delete ticket"
                                        >
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="!tickets.data || !tickets.data.length">
                                <td colspan="8" class="px-4 py-16 text-center text-[var(--text-muted)]">
                                    <div class="flex flex-col items-center justify-center space-y-2">
                                        <HeadphonesIcon class="w-8 h-8 text-slate-600 mb-1" />
                                        <div class="font-bold text-[var(--text-main)] text-sm">No tickets found</div>
                                        <p class="text-xs text-[var(--text-muted)] max-w-sm">
                                            There are no support tickets matching your current query.
                                        </p>
                                        <button
                                            @click="openCreateModal"
                                            class="mt-2 px-3.5 py-2 rounded-xl bg-[var(--brand)] text-slate-950 font-bold text-xs hover:brightness-110 transition-all cursor-pointer"
                                        >
                                            Open a ticket
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ======================================================== -->
        <!-- NEW TICKET MODAL (EXACT INSPIRATION: ticket.png & open a ticket.png) -->
        <!-- ======================================================== -->
        <Teleport to="body">
            <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-md overflow-y-auto">
                <div class="w-full max-w-2xl oled-card rounded-2xl shadow-2xl p-6 space-y-5 border border-[var(--border-card)] animate-in fade-in zoom-in-95 duration-150 my-8">
                    <!-- Header -->
                    <div class="flex items-start justify-between border-b border-[var(--border-card)] pb-4">
                        <div>
                            <div class="text-[10px] font-mono-code font-bold uppercase tracking-widest text-[var(--text-muted)] mb-0.5">
                                TICKETS — NEW
                            </div>
                            <h2 class="text-xl font-extrabold text-[var(--text-main)] font-space-grotesk tracking-tight flex items-center gap-1.5">
                                <span>Open a</span>
                                <span class="text-[var(--brand)]">ticket.</span>
                            </h2>
                            <p class="text-xs text-[var(--text-muted)] mt-1">
                                Track an issue from first report to resolution. Assignees and customers receive SMS alerts on assignment.
                            </p>
                        </div>
                        <button @click="showModal = false" class="p-1 rounded-lg hover:bg-[var(--surface-hover)] text-[var(--text-muted)]">
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <form @submit.prevent="submitTicket" class="space-y-5 text-xs">
                        <!-- CARD 1: DETAILS -->
                        <div class="p-4 rounded-xl bg-slate-950/40 border border-[var(--border-card)] space-y-3.5">
                            <div class="border-b border-[var(--border-card)] pb-2">
                                <div class="font-extrabold text-[var(--text-main)] text-xs">Details</div>
                                <div class="text-[11px] text-[var(--text-muted)]">What's happening, who's affected, what they've already tried.</div>
                            </div>

                            <!-- Quick Issue Selector Pills (from ticket.png) -->
                            <div>
                                <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1.5 text-[10px]">
                                    Common Issue Presets
                                </label>
                                <div class="flex flex-wrap gap-1.5">
                                    <button
                                        v-for="pill in issuePills"
                                        :key="pill.label"
                                        type="button"
                                        @click="selectIssuePill(pill)"
                                        :class="[
                                            'px-3 py-1 rounded-full text-xs font-semibold transition-all border cursor-pointer',
                                            selectedIssue === pill.label
                                                ? 'bg-white text-slate-950 border-white font-bold shadow'
                                                : 'bg-slate-900/60 text-slate-300 border-[var(--border-card)] hover:border-slate-500'
                                        ]"
                                    >
                                        {{ pill.label }}
                                    </button>
                                </div>
                            </div>

                            <!-- Subject Field -->
                            <div>
                                <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1">
                                    Subject <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model="form.subject"
                                    type="text"
                                    required
                                    placeholder="e.g. No internet since morning"
                                    class="oled-input w-full px-3 py-2 rounded-xl focus:outline-none"
                                />
                                <div v-if="form.errors.subject" class="text-rose-400 text-[11px] mt-1 font-semibold">
                                    {{ form.errors.subject }}
                                </div>
                            </div>

                            <!-- Subscriber Select / Search -->
                            <div>
                                <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1">
                                    Subscriber <span class="text-[var(--text-muted)] font-normal text-[10px]">(Search by name, phone, or ID)</span>
                                </label>
                                <select
                                    v-model="form.customer_id"
                                    @change="handleCustomerSelect"
                                    class="oled-input w-full px-3 py-2 rounded-xl focus:outline-none bg-slate-900"
                                >
                                    <option :value="null">— Walk-in / Anonymous Subscriber —</option>
                                    <option
                                        v-for="c in customers"
                                        :key="c.id"
                                        :value="c.id"
                                    >
                                        {{ c.name }} ({{ c.account_number }}) • {{ c.phone || 'No phone' }}
                                    </option>
                                </select>
                                <div v-if="selectedCustomer" class="mt-1 text-[11px] text-amber-400 font-mono">
                                    Selected: {{ selectedCustomer.name }} · Phone: {{ selectedCustomer.phone || 'Not recorded' }} · Connection: {{ selectedCustomer.connection_type || 'broadband' }}
                                </div>
                            </div>

                            <!-- Description Textarea -->
                            <div>
                                <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1">
                                    Description / Customer Statement <span class="text-rose-500">*</span>
                                </label>
                                <textarea
                                    v-model="form.description"
                                    required
                                    rows="3"
                                    placeholder="What's going on, when did it start, what's already been tried..."
                                    class="oled-input w-full px-3 py-2 rounded-xl focus:outline-none resize-none"
                                ></textarea>
                                <div v-if="form.errors.description" class="text-rose-400 text-[11px] mt-1 font-semibold">
                                    {{ form.errors.description }}
                                </div>
                            </div>
                        </div>

                        <!-- CARD 2: TRIAGE -->
                        <div class="p-4 rounded-xl bg-slate-950/40 border border-[var(--border-card)] space-y-3.5">
                            <div class="border-b border-[var(--border-card)] pb-2">
                                <div class="font-extrabold text-[var(--text-main)] text-xs">Triage & Assignment</div>
                                <div class="text-[11px] text-[var(--text-muted)]">Set the urgency, assignee, and category.</div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                                <!-- Assignee (Technician) -->
                                <div>
                                    <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1">
                                        Assignee (Technician)
                                    </label>
                                    <select
                                        v-model="form.technician_id"
                                        class="oled-input w-full px-3 py-2 rounded-xl focus:outline-none bg-slate-900 font-semibold"
                                    >
                                        <option :value="null">Unassigned</option>
                                        <option
                                            v-for="tech in technicians"
                                            :key="tech.id"
                                            :value="tech.id"
                                        >
                                            {{ tech.name }} (+{{ tech.phone }})
                                        </option>
                                    </select>
                                    <p class="text-[10px] text-[var(--text-muted)] mt-1">
                                        Only active technicians are available for assignment.
                                    </p>
                                </div>

                                <!-- Category -->
                                <div>
                                    <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1">Category</label>
                                    <select
                                        v-model="form.category"
                                        class="oled-input w-full px-3 py-2 rounded-xl focus:outline-none bg-slate-900 capitalize"
                                    >
                                        <option value="connectivity">Connectivity</option>
                                        <option value="billing">Billing</option>
                                        <option value="equipment">Equipment</option>
                                        <option value="installation">Installation</option>
                                        <option value="hotspot">Hotspot</option>
                                        <option value="pppoe">PPPoE</option>
                                        <option value="voucher">Voucher</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Priority Selector (Pills inspired by ticket.png) -->
                            <div>
                                <label class="font-bold text-[var(--text-muted)] uppercase tracking-wider block mb-1.5 text-[10px]">
                                    Priority Level
                                </label>
                                <div class="grid grid-cols-4 gap-2">
                                    <button
                                        v-for="lvl in ['low', 'normal', 'high', 'urgent']"
                                        :key="lvl"
                                        type="button"
                                        @click="form.priority = lvl"
                                        :class="[
                                            'py-2 px-3 rounded-xl font-bold uppercase text-xs tracking-wider transition-all border cursor-pointer text-center',
                                            form.priority === lvl
                                                ? (lvl === 'low' ? 'bg-slate-700 text-white border-slate-500' :
                                                   lvl === 'normal' ? 'bg-blue-600 text-white border-blue-400' :
                                                   lvl === 'high' ? 'bg-amber-600 text-white border-amber-400' :
                                                   'bg-rose-600 text-white border-rose-400')
                                                : 'bg-slate-900/50 text-[var(--text-muted)] border-[var(--border-card)] hover:text-white'
                                        ]"
                                    >
                                        {{ lvl }}
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- CARD 3: NOTIFICATIONS -->
                        <div class="p-4 rounded-xl bg-slate-950/40 border border-[var(--border-card)] space-y-3">
                            <div class="border-b border-[var(--border-card)] pb-2 flex items-center justify-between">
                                <div>
                                    <div class="font-extrabold text-[var(--text-main)] text-xs">Notifications</div>
                                    <div class="text-[11px] text-[var(--text-muted)]">Automatic SMS alerts via ALPHACONNECT TalkSasa gateway.</div>
                                </div>
                                <span class="px-2 py-0.5 rounded bg-amber-500/10 text-amber-400 text-[10px] font-mono font-bold">TalkSasa SMS</span>
                            </div>

                            <div class="space-y-2">
                                <label class="flex items-center gap-3 cursor-pointer select-none">
                                    <input
                                        v-model="form.notify_customer"
                                        type="checkbox"
                                        class="rounded bg-slate-900 border-[var(--border-card)] text-[var(--brand)] focus:ring-0"
                                    />
                                    <div>
                                        <span class="font-bold text-[var(--text-main)]">SMS the customer the ticket number & assignment details</span>
                                        <p class="text-[10px] text-[var(--text-muted)]">Dispatches ticket details and technician contact info to the subscriber's phone.</p>
                                    </div>
                                </label>

                                <label class="flex items-center gap-3 cursor-pointer select-none">
                                    <input
                                        v-model="form.notify_technician"
                                        type="checkbox"
                                        class="rounded bg-slate-900 border-[var(--border-card)] text-[var(--brand)] focus:ring-0"
                                    />
                                    <div>
                                        <span class="font-bold text-[var(--text-main)]">SMS assigned technician immediately</span>
                                        <p class="text-[10px] text-[var(--text-muted)]">Sends ticket summary, subscriber name, and subscriber contact number to technician.</p>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="flex items-center justify-end gap-3 pt-2">
                            <button
                                type="button"
                                @click="showModal = false"
                                class="px-5 py-2.5 rounded-xl text-xs font-bold border border-[var(--border-card)] text-[var(--text-muted)] hover:text-white hover:bg-slate-800 transition-colors cursor-pointer"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="px-6 py-2.5 rounded-xl text-xs font-bold bg-[var(--brand)] text-slate-950 hover:brightness-110 transition-all shadow-lg shadow-[var(--brand)]/20 disabled:opacity-50 cursor-pointer"
                            >
                                {{ form.processing ? 'Creating Ticket...' : 'Create ticket' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
    </AuthenticatedLayout>
</template>
