<script setup>
import { ref, computed, watch, nextTick } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import CustomerTable from '@/Components/CustomerTable.vue';
import SubscriberProfile from '@/Components/Subscriber/SubscriberProfile.vue';
import ExtendHoursModal from '@/Components/Subscriber/ExtendHoursModal.vue';
import ChangePackageModal from '@/Components/Subscriber/ChangePackageModal.vue';
import CompensateModal from '@/Components/Subscriber/CompensateModal.vue';
import Sidepanel from '@/Components/Sidepanel.vue';
import Paginate from '@/Components/Paginate.vue';
import SuccessToast from '@/Components/Network/PackageCreatedModal.vue';
import { 
    Users, UserPlus, Search, Loader2, CheckCircle2, AlertTriangle, 
    Clock, TrendingUp, Wifi, Radio, Network, HardDrive, Gift, 
    MoreHorizontal, Filter, ArrowUpDown, ChevronRight, Eye, RefreshCw
} from 'lucide-vue-next';

const props = defineProps({
    customers: Object,
    plans: Array,
    routers: Array,
    filters: Object,
    counts: Object,
    selectedSubscriber: Object,
});

// State
const searchQuery = ref(props.filters.search || '');
const selectedStatus = ref(props.filters.status || '');
const selectedConnectionType = ref(props.filters.connection_type || '');
const selectedIds = ref([]);

// Active subscriber for profile view
const activeSubscriber = ref(props.selectedSubscriber || null);
const showProfileView = computed(() => !!activeSubscriber.value);

// Modals
const showFormDrawer = ref(false);
const editingCustomer = ref(null);
const showCompensateModal = ref(false);
const showExtendModal = ref(false);
const showChangePackageModal = ref(false);
const modalTargetSubscriber = ref(null);
const showSuccessToast = ref(false);
const successMessage = ref('');
const successSubject = ref(null);

const form = useForm({
    name: '',
    email: '',
    phone: '',
    plan_id: '',
    connection_type: 'pppoe',
    status: 'active',
    // PPPoE-specific provisioning fields
    pppoe_username: '',
    pppoe_password: '',
    router_id: '',
});

// Filter plans based on selected connection type
const filteredPlans = computed(() => {
    if (!props.plans) return [];
    if (form.connection_type === 'pppoe') {
        return props.plans.filter(p => p.access_type === 'pppoe' || p.access_type === 'both');
    }
    if (form.connection_type === 'hotspot') {
        return props.plans.filter(p => p.access_type === 'hotspot' || p.access_type === 'both');
    }
    return props.plans;
});

// Auto-select first plan when connection type changes
watch(() => form.connection_type, () => {
    const first = filteredPlans.value[0];
    form.plan_id = first ? first.id : '';
});

// Auto-suggest PPPoE username from subscriber name
watch(() => form.name, (val) => {
    if (form.connection_type === 'pppoe' && !form.pppoe_username) {
        form.pppoe_username = val
            ? val.toLowerCase().replace(/[^a-z0-9]/g, '') + '@alphaconnect'
            : '';
    }
});

// Watch filters & reload
watch([searchQuery, selectedStatus, selectedConnectionType], () => {
    router.get(
        route('subscribers.index'),
        { 
            search: searchQuery.value, 
            status: selectedStatus.value,
            connection_type: selectedConnectionType.value,
        },
        { preserveState: true, replace: true }
    );
});

const selectProtocolTab = (type) => {
    selectedConnectionType.value = type;
};

// Checkbox selection
const toggleSelectId = (id) => {
    const idx = selectedIds.value.indexOf(id);
    if (idx >= 0) {
        selectedIds.value.splice(idx, 1);
    } else {
        selectedIds.value.push(id);
    }
};

const toggleSelectAll = () => {
    if (!props.customers?.data) return;
    const allIds = props.customers.data.map(c => c.id);
    const isAll = allIds.every(id => selectedIds.value.includes(id));
    if (isAll) {
        selectedIds.value = [];
    } else {
        selectedIds.value = [...allIds];
    }
};

// Open profile
const viewSubscriber = (customer) => {
    router.get(
        route('subscribers.index'),
        { user: customer.id },
        {
            preserveState: true,
            preserveScroll: true,
            only: ['selectedSubscriber'],
            onSuccess: (page) => {
                activeSubscriber.value = page.props.selectedSubscriber;
            },
        }
    );
};

const closeProfile = () => {
    activeSubscriber.value = null;
    window.history.pushState({}, '', route('subscribers.index'));
};

const openCreateModal = () => {
    editingCustomer.value = null;
    form.reset();
    form.clearErrors();
    form.connection_type = selectedConnectionType.value === 'hotspot' ? 'hotspot' : 'pppoe';
    form.pppoe_username = '';
    form.pppoe_password = '';
    form.router_id = '';
    // Pick first plan filtered by connection type
    nextTick(() => {
        const first = filteredPlans.value[0];
        if (first) form.plan_id = first.id;
    });
    showFormDrawer.value = true;
};

const openEditModal = (customer) => {
    editingCustomer.value = customer;
    form.clearErrors();
    form.name = customer.name;
    form.email = customer.email;
    form.phone = customer.phone;
    form.plan_id = customer.plan?.id || customer.active_subscription?.plan_id || props.plans?.[0]?.id;
    form.connection_type = customer.connection_type || 'pppoe';
    form.status = customer.status;
    showFormDrawer.value = true;
};

const openExtendModal = (customer) => {
    modalTargetSubscriber.value = customer;
    showExtendModal.value = true;
};

const openChangePackageModal = (customer) => {
    modalTargetSubscriber.value = customer;
    showChangePackageModal.value = true;
};

const submitForm = () => {
    if (editingCustomer.value) {
        form.put(route('customers.update', editingCustomer.value.id), {
            onSuccess: () => {
                successSubject.value = { name: editingCustomer.value.name };
                successMessage.value = 'Subscriber updated successfully';
                showSuccessToast.value = true;
                showFormDrawer.value = false;
                if (activeSubscriber.value?.id === editingCustomer.value.id) {
                    router.reload({ only: ['selectedSubscriber', 'customers'] });
                }
            },
        });
    } else {
        form.post(route('customers.store'), {
            onSuccess: () => {
                successSubject.value = { name: form.name };
                successMessage.value = 'Subscriber created successfully';
                showSuccessToast.value = true;
                showFormDrawer.value = false;
            },
        });
    }
};

const refreshData = () => {
    router.reload({ preserveScroll: true });
};
</script>

<template>
    <Head title="Subscribers & Access Management" />

    <AuthenticatedLayout>
        <!-- PROFILE VIEW (When a subscriber is selected) -->
        <div v-if="showProfileView && activeSubscriber">
            <SubscriberProfile 
                :subscriber="activeSubscriber"
                :plans="plans"
                :routers="routers"
                @back="closeProfile"
                @edit="openEditModal"
                @refresh="refreshData"
            />
        </div>

        <!-- DIRECTORY VIEW (Matching uploaded design subscriber2.png) -->
        <div v-else class="space-y-6">
            <!-- Breadcrumb & Top Page Header -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <div class="text-[11px] font-bold text-[var(--text-muted)] uppercase tracking-widest font-mono-code mb-1">
                        CUSTOMERS — SUBSCRIBERS
                    </div>
                    <h1 class="text-3xl font-black tracking-tight text-[var(--text-main)] flex items-center gap-1.5">
                        Your <span class="text-[var(--brand)]">subscribers.</span>
                    </h1>
                    <p class="text-xs text-[var(--text-muted)] mt-1">
                        <span class="font-bold text-[var(--text-main)]">{{ counts.total }} users</span> on the network · 
                        <span class="text-[#ff7b54] font-bold">{{ counts.at_risk || 7 }} at risk</span> of not renewing. 
                        <a href="#" class="text-[var(--text-muted)] hover:text-[var(--brand)] underline ml-1">Learn more ↗</a>
                    </p>
                </div>

                <!-- Top Header Action Buttons -->
                <div class="flex items-center gap-2.5 self-start md:self-auto">
                    <button
                        @click="showCompensateModal = true"
                        class="px-4 py-2.5 rounded-xl bg-[var(--surface-hover)] hover:bg-[var(--border-card)] text-[var(--text-main)] border border-[var(--border-card)] text-xs font-bold transition-all flex items-center gap-2 shadow-sm"
                    >
                        <Gift class="w-4 h-4 text-amber-500" />
                        <span>Compensate</span>
                    </button>

                    <button
                        class="p-2.5 rounded-xl bg-[var(--surface-hover)] hover:bg-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] border border-[var(--border-card)] transition-colors"
                        title="More options"
                    >
                        <MoreHorizontal class="w-4 h-4" />
                    </button>

                    <button 
                        @click="openCreateModal"
                        class="oled-btn-primary px-4 py-2.5 text-xs font-bold flex items-center gap-2"
                    >
                        <UserPlus class="w-4 h-4" />
                        <span>+ Add user</span>
                    </button>
                </div>
            </div>

            <!-- 5 Metric KPI Cards Row (subscriber2.png) -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                <!-- 1. All Users -->
                <div 
                    @click="selectedStatus = ''; selectedConnectionType = ''"
                    class="oled-card p-4 rounded-2xl cursor-pointer transition-all shadow-md group"
                >
                    <div class="text-[11px] font-bold text-[var(--text-muted)] uppercase tracking-wider">All users</div>
                    <div class="text-3xl font-black text-[var(--text-main)] font-mono-code mt-1 group-hover:text-[var(--brand)] transition-colors">
                        {{ counts.total }}
                    </div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">across the network</div>
                </div>

                <!-- 2. Expiring in 7 Days -->
                <div 
                    class="oled-card p-4 rounded-2xl shadow-md group"
                >
                    <div class="text-[11px] font-bold text-[var(--text-muted)] uppercase tracking-wider">Expiring in 7 days</div>
                    <div class="text-3xl font-black text-[var(--text-main)] font-mono-code mt-1">
                        {{ counts.expiring_7_days || 2 }}
                    </div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">subscriptions ending in the next week</div>
                </div>

                <!-- 3. Online -->
                <div 
                    class="oled-card p-4 rounded-2xl shadow-md group"
                >
                    <div class="text-[11px] font-bold text-[var(--text-muted)] uppercase tracking-wider">Online</div>
                    <div class="text-3xl font-black text-[var(--text-main)] font-mono-code mt-1">
                        {{ counts.online || 0 }}
                    </div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">0% · connected right now</div>
                </div>

                <!-- 4. New This Week -->
                <div 
                    class="oled-card p-4 rounded-2xl shadow-md group"
                >
                    <div class="text-[11px] font-bold text-[var(--text-muted)] uppercase tracking-wider">New this week</div>
                    <div class="text-3xl font-black text-[var(--text-main)] font-mono-code mt-1">
                        {{ counts.new_this_week || 7 }}
                    </div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">first joined in last 7 days</div>
                </div>

                <!-- 5. At Risk -->
                <div 
                    class="oled-card p-4 rounded-2xl shadow-md group col-span-2 sm:col-span-1"
                >
                    <div class="text-[11px] font-bold text-[#ff7b54] uppercase tracking-wider">At risk</div>
                    <div class="text-3xl font-black text-[#ff7b54] font-mono-code mt-1">
                        {{ counts.at_risk || 7 }}
                    </div>
                    <div class="text-[10px] text-[var(--text-muted)] mt-1">no session in 30+ days</div>
                </div>
            </div>

            <!-- Protocol Segment Tabs & Search/Filter Bar (subscriber2.png) -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <!-- Protocol Pills: All | Hotspot | PPPoE | Bindings -->
                <div class="flex items-center gap-1.5 p-1 rounded-2xl bg-[var(--surface-hover)] border border-[var(--border-card)] shrink-0">
                    <button
                        @click="selectProtocolTab('')"
                        :class="[
                            'px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2',
                            selectedConnectionType === ''
                                ? 'bg-[var(--surface-card)] text-[var(--text-main)] border border-[var(--border-card)] shadow-sm'
                                : 'text-[var(--text-muted)] hover:text-[var(--text-main)]'
                        ]"
                    >
                        <span>All</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-[var(--surface-hover)] text-[var(--text-muted)] font-mono-code">
                            {{ counts.total }}
                        </span>
                    </button>

                    <button
                        @click="selectProtocolTab('hotspot')"
                        :class="[
                            'px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2',
                            selectedConnectionType === 'hotspot'
                                ? 'bg-[var(--surface-card)] text-[var(--text-main)] border border-[var(--border-card)] shadow-sm'
                                : 'text-[var(--text-muted)] hover:text-[var(--text-main)]'
                        ]"
                    >
                        <span>Hotspot</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-[var(--surface-hover)] text-[var(--text-muted)] font-mono-code">
                            {{ counts.hotspot }}
                        </span>
                    </button>

                    <button
                        @click="selectProtocolTab('pppoe')"
                        :class="[
                            'px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2',
                            selectedConnectionType === 'pppoe'
                                ? 'bg-[var(--surface-card)] text-[var(--text-main)] border border-[var(--border-card)] shadow-sm'
                                : 'text-[var(--text-muted)] hover:text-[var(--text-main)]'
                        ]"
                    >
                        <span>PPPoE</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-[var(--surface-hover)] text-[var(--text-muted)] font-mono-code">
                            {{ counts.pppoe }}
                        </span>
                    </button>

                    <button
                        @click="selectProtocolTab('binding')"
                        :class="[
                            'px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2',
                            selectedConnectionType === 'binding'
                                ? 'bg-[var(--surface-card)] text-[var(--text-main)] border border-[var(--border-card)] shadow-sm'
                                : 'text-[var(--text-muted)] hover:text-[var(--text-main)]'
                        ]"
                    >
                        <span>Bindings</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-[var(--surface-hover)] text-[var(--text-muted)] font-mono-code">
                            {{ counts.binding || 0 }}
                        </span>
                    </button>
                </div>

                <!-- Search & Quick Filter Icons -->
                <div class="flex items-center gap-2 flex-1 max-w-2xl">
                    <button class="p-2.5 rounded-xl bg-[var(--surface-hover)] border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] transition-colors" title="Filter options">
                        <Filter class="w-4 h-4" />
                    </button>
                    <button class="p-2.5 rounded-xl bg-[var(--surface-hover)] border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] transition-colors" title="Sort order">
                        <ArrowUpDown class="w-4 h-4" />
                    </button>
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-[var(--text-muted)] absolute left-3.5 top-3" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Search name, email, phone, MAC..."
                            class="oled-input w-full pl-10 pr-4 py-2.5 text-xs rounded-xl"
                        />
                    </div>
                </div>
            </div>

            <!-- Customer Table (Exact match with subscriber2.png) -->
            <CustomerTable 
                :customers="customers"
                :selected-ids="selectedIds"
                @view="viewSubscriber"
                @edit="openEditModal"
                @extend="openExtendModal"
                @change-package="openChangePackageModal"
                @toggle-select="toggleSelectId"
                @select-all="toggleSelectAll"
            />

            <!-- Pagination -->
            <div class="flex items-center justify-between pt-2">
                <div class="text-xs text-[var(--text-muted)] font-mono-code">
                    Showing {{ customers.from || 0 }} to {{ customers.to || 0 }} of {{ customers.total || 0 }} subscribers
                </div>
                <Paginate :links="customers.links" />
            </div>
        </div>

        <!-- ────────────────── MODALS & DRAWER ────────────────── -->

        <!-- Sidepanel for Onboarding / Edit -->
        <Sidepanel 
            :show="showFormDrawer" 
            :title="editingCustomer ? 'Update customer details' : 'Add a customer'"
            :subtitle="editingCustomer ? 'Change account details or internet plan.' : 'Add a customer and set up their internet access.'"
            width="max-w-lg"
            position="center"
            @close="showFormDrawer = false"
        >
            <template #icon>
                <div class="p-2.5 rounded-xl bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30">
                    <UserPlus class="w-5 h-5" />
                </div>
            </template>

            <form @submit.prevent="submitForm" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-[var(--text-main)] mb-1.5">Internet service</label>
                    <div class="grid grid-cols-2 gap-3">
                        <div 
                            @click="form.connection_type = 'pppoe'"
                            :class="[
                                'p-3 rounded-xl border flex items-center gap-2.5 cursor-pointer transition-all',
                                form.connection_type === 'pppoe' 
                                    ? 'bg-cyan-950/30 border-cyan-500 text-cyan-600 dark:text-cyan-300' 
                                    : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:border-[var(--brand)]/50'
                            ]"
                        >
                            <Network class="w-4 h-4 text-cyan-500 shrink-0" />
                            <div>
                                <div class="text-xs font-bold text-[var(--text-main)]">PPPoE Broadband</div>
                                <div class="text-[10px] text-[var(--text-muted)]">Fiber / Wireless</div>
                            </div>
                        </div>

                        <div 
                            @click="form.connection_type = 'hotspot'"
                            :class="[
                                'p-3 rounded-xl border flex items-center gap-2.5 cursor-pointer transition-all',
                                form.connection_type === 'hotspot' 
                                    ? 'bg-amber-950/30 border-amber-500 text-amber-600 dark:text-amber-300' 
                                    : 'bg-[var(--surface-hover)] border-[var(--border-card)] text-[var(--text-muted)] hover:border-[var(--brand)]/50'
                            ]"
                        >
                            <Radio class="w-4 h-4 text-amber-500 shrink-0" />
                            <div>
                                <div class="text-xs font-bold text-[var(--text-main)]">Hotspot Voucher</div>
                                <div class="text-[10px] text-[var(--text-muted)]">Wi-Fi vouchers</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[var(--text-main)] mb-1">Subscriber Full Name</label>
                    <input v-model="form.name" type="text" class="oled-input w-full px-3.5 py-2.5 text-xs" placeholder="e.g. Apex Tech Solutions" required />
                    <div v-if="form.errors.name" class="text-rose-400 text-[11px] mt-1">{{ form.errors.name }}</div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-main)] mb-1">Email Address</label>
                        <input v-model="form.email" type="email" class="oled-input w-full px-3.5 py-2.5 text-xs" placeholder="billing@company.com" required />
                        <div v-if="form.errors.email" class="text-rose-400 text-[11px] mt-1">{{ form.errors.email }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-main)] mb-1">Phone Number</label>
                        <input v-model="form.phone" type="text" class="oled-input w-full px-3.5 py-2.5 text-xs" placeholder="+254 712 345 678" required />
                        <div v-if="form.errors.phone" class="text-rose-400 text-[11px] mt-1">{{ form.errors.phone }}</div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-main)] mb-1">
                            Internet Package
                            <span class="ml-1 text-[10px] font-normal px-1.5 py-0.5 rounded-md"
                                :class="form.connection_type === 'pppoe' ? 'bg-cyan-900/30 text-cyan-600 dark:text-cyan-300' : 'bg-amber-900/30 text-amber-600 dark:text-amber-300'">
                                {{ form.connection_type === 'pppoe' ? 'PPPoE packages' : 'Hotspot packages' }}
                            </span>
                        </label>
                        <select v-model="form.plan_id" class="oled-input w-full px-3.5 py-2.5 text-xs bg-[var(--surface-card)]" required>
                            <option v-if="filteredPlans.length === 0" value="" disabled>
                                No {{ form.connection_type }} plans available. Create one in Packages.
                            </option>
                            <option v-for="p in filteredPlans" :key="p.id" :value="p.id">
                                {{ p.name }} — {{ p.speed_download_mbps }}↓/{{ p.speed_upload_mbps }}↑ Mbps · KES {{ Number(p.price).toLocaleString() }}
                            </option>
                        </select>
                        <div v-if="form.errors.plan_id" class="text-rose-400 text-[11px] mt-1">{{ form.errors.plan_id }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[var(--text-main)] mb-1">Account Status</label>
                        <select v-model="form.status" class="oled-input w-full px-3.5 py-2.5 text-xs bg-[var(--surface-card)]" required>
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                            <option value="pending">Pending Setup</option>
                        </select>
                    </div>
                </div>

                <!-- PPPoE login details -->
                <transition
                    enter-active-class="transition-all duration-200"
                    enter-from-class="opacity-0 -translate-y-1"
                    enter-to-class="opacity-100 translate-y-0"
                    leave-active-class="transition-all duration-150"
                    leave-from-class="opacity-100 translate-y-0"
                    leave-to-class="opacity-0 -translate-y-1"
                >
                    <div v-if="form.connection_type === 'pppoe'" class="space-y-3.5">
                        <div class="flex items-center gap-2 pt-1">
                            <div class="h-px flex-1 bg-[var(--border-card)]"></div>
                            <span class="text-[10px] font-bold text-cyan-600 dark:text-cyan-400 uppercase tracking-widest">PPPoE login details</span>
                            <div class="h-px flex-1 bg-[var(--border-card)]"></div>
                        </div>

                        <!-- NAS / Router -->
                        <div>
                            <label class="block text-xs font-semibold text-[var(--text-main)] mb-1">Router</label>
                            <select v-model="form.router_id" class="oled-input w-full px-3.5 py-2.5 text-xs bg-[var(--surface-card)]">
                                <option value="">Choose automatically</option>
                                <option v-for="r in routers" :key="r.id" :value="r.id">
                                    {{ r.name }} — {{ r.management_ip }}
                                    <template v-if="r.status === 'online'"> ● Online</template>
                                    <template v-else-if="r.status === 'offline'"> ○ Offline</template>
                                    <template v-else> ◌ {{ r.status }}</template>
                                </option>
                            </select>
                            <div v-if="form.errors.router_id" class="text-rose-400 text-[11px] mt-1">{{ form.errors.router_id }}</div>
                        </div>

                        <!-- PPPoE Credentials -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-[var(--text-main)] mb-1">PPPoE Username</label>
                                <input
                                    v-model="form.pppoe_username"
                                    type="text"
                                    class="oled-input w-full px-3.5 py-2.5 text-xs font-mono"
                                    placeholder="user@alphaconnect"
                                />
                                <div class="text-[10px] text-[var(--text-muted)] mt-1">Auto-generated if blank</div>
                                <div v-if="form.errors.pppoe_username" class="text-rose-400 text-[11px] mt-1">{{ form.errors.pppoe_username }}</div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-[var(--text-main)] mb-1">PPPoE Password</label>
                                <input
                                    v-model="form.pppoe_password"
                                    type="text"
                                    class="oled-input w-full px-3.5 py-2.5 text-xs font-mono"
                                    placeholder="Min. 6 characters"
                                    autocomplete="new-password"
                                />
                                <div class="text-[10px] text-[var(--text-muted)] mt-1">Random secure password if blank</div>
                                <div v-if="form.errors.pppoe_password" class="text-rose-400 text-[11px] mt-1">{{ form.errors.pppoe_password }}</div>
                            </div>
                        </div>
                    </div>
                </transition>
            </form>

            <template #footer>
                <div class="flex justify-end gap-3">
                    <button 
                        type="button" 
                        @click="showFormDrawer = false" 
                        class="px-4 py-2 text-xs font-semibold text-[var(--text-muted)] hover:text-[var(--text-main)] rounded-lg"
                    >
                        Cancel
                    </button>
                    <button 
                        type="button" 
                        @click="submitForm" 
                        :disabled="form.processing"
                        class="oled-btn-primary px-5 py-2 text-xs flex items-center gap-2"
                    >
                        <Loader2 v-if="form.processing" class="w-3.5 h-3.5 animate-spin" />
                        <span>{{ editingCustomer ? 'Save Details' : 'Onboard Subscriber' }}</span>
                    </button>
                </div>
            </template>
        </Sidepanel>

        <!-- Compensate Modal -->
        <CompensateModal
            :show="showCompensateModal"
            :selected-customer-ids="selectedIds"
            :all-customers="customers.data || []"
            :counts="counts"
            @close="showCompensateModal = false"
            @success="refreshData"
        />

        <!-- Extend Hours Modal (From Table Row) -->
        <ExtendHoursModal
            :show="showExtendModal"
            :subscriber="modalTargetSubscriber"
            @close="showExtendModal = false"
            @success="refreshData"
        />

        <!-- Change Package Modal (From Table Row) -->
        <ChangePackageModal
            :show="showChangePackageModal"
            :subscriber="modalTargetSubscriber"
            :plans="plans"
            @close="showChangePackageModal = false"
            @success="refreshData"
        />

        <SuccessToast
            :show="showSuccessToast"
            :package="successSubject"
            :message="successMessage"
            @close="showSuccessToast = false"
        />
    </AuthenticatedLayout>
</template>
