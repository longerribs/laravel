<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import SuccessToast from '@/Components/Network/PackageCreatedModal.vue';
import { 
    TicketPercent, 
    Plus, 
    Search, 
    CheckCircle2, 
    Clock, 
    AlertCircle, 
    XCircle,
    Sparkles,
    ChevronLeft,
    ChevronRight,
    Trash2
} from 'lucide-vue-next';

const props = defineProps({
    vouchers: Object,
    packages: Array,
    routers: Array,
    filters: Object,
    counts: Object,
    statuses: Object,
});

const form = useForm({
    plan_id: '',
    agent_id: '',
    router_id: '',
    sms_phone: '',
    send_sms: true,
});

const showSuccessToast = ref(false);
const successMessage = ref('');
const successSubject = ref(null);
const showDeleteModal = ref(false);
const voucherToDelete = ref(null);

const notifySuccess = (message, voucher = null) => {
    successMessage.value = message;
    successSubject.value = voucher ? { name: voucher.code } : null;
    showSuccessToast.value = true;
};

const selectedPackage = () => props.packages.find((pkg) => String(pkg.id) === String(form.plan_id));

const packageExpiration = computed(() => {
    const pkg = selectedPackage();
    if (!pkg) return '';

    const hours = Number(pkg.duration_hours || 0);
    if (!hours) return 'Calculated from package duration';

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(Date.now() + hours * 60 * 60 * 1000));
});

watch(() => form.plan_id, () => {
    form.clearErrors('plan_id');
});

const durationLabel = (pkg) => {
    if (!pkg) return '';
    if (pkg.billing_cycle === 'hourly') return `${pkg.duration_hours || 1} hour${pkg.duration_hours === 1 ? '' : 's'}`;
    if (pkg.billing_cycle === 'daily') return '1 day';
    if (pkg.billing_cycle === 'weekly') return '7 days';
    if (pkg.billing_cycle === 'monthly') return '30 days';
    return pkg.duration_hours ? `${pkg.duration_hours} hours` : 'Custom duration';
};

const routerStatusLabel = (status) => ({
    online: 'Online',
    offline: 'Offline',
    pending: 'Pending',
    disabled: 'Disabled',
}[status] || status || 'Unknown');

const routerStatusClass = (status) => ({
    online: 'text-emerald-400',
    offline: 'text-amber-400',
    pending: 'text-slate-400',
    disabled: 'text-rose-400',
}[status] || 'text-slate-400');

const filterStatus = (status) => {
    router.get(route('vouchers.index'), { 
        status, 
        package_id: props.filters.package_id, 
        search: props.filters.search 
    }, { preserveState: true });
};

const search = ref(props.filters.search || '');
const submitSearch = () => {
    router.get(route('vouchers.index'), {
        status: props.filters.status,
        package_id: props.filters.package_id,
        search: search.value,
    }, { preserveState: true });
};

const generate = () => {
    form.post(route('vouchers.generate'), {
        onSuccess: () => {
            notifySuccess('Voucher generated successfully');
            form.reset('sms_phone');
            form.send_sms = true;
        }
    });
};

const extend = (voucher) => {
    const hours = window.prompt(`Extend voucher ${voucher.code} by how many hours?`, '24');
    if (!hours || !/^\d+$/.test(hours) || Number(hours) < 1) return;

    router.post(route('vouchers.extend', voucher.id), { hours: Number(hours) }, {
        preserveScroll: true,
        onSuccess: () => notifySuccess(`Voucher ${voucher.code} extended by ${hours} hours`, voucher),
    });
};

const openDeleteModal = (voucher) => {
    voucherToDelete.value = voucher;
    showDeleteModal.value = true;
};

const confirmDelete = () => {
    if (!voucherToDelete.value) return;

    router.delete(route('vouchers.destroy', voucherToDelete.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteModal.value = false;
            notifySuccess(`Voucher ${voucherToDelete.value.code} deleted from system and MikroTik`, voucherToDelete.value);
            voucherToDelete.value = null;
        },
    });
};

const redeem = (code) => {
    if (!code) return;
    router.post(route('vouchers.redeem'), { code, customer_id: null, phone: '' });
};

const getStatusBadge = (status) => {
    switch (status) {
        case 'unused':
        case 'available':
            return {
                label: 'Available for use',
                class: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30'
            };
        case 'used':
            return {
                label: 'Redeemed',
                class: 'bg-blue-500/15 text-blue-300 border-blue-500/30'
            };
        case 'expired':
            return {
                label: 'Expired',
                class: 'bg-amber-500/15 text-amber-300 border-amber-500/30'
            };
        case 'disabled':
            return {
                label: 'Disabled',
                class: 'bg-slate-500/15 text-slate-300 border-slate-500/30'
            };
        case 'errored':
        default:
            return {
                label: status === 'errored' ? 'Error' : status,
                class: 'bg-rose-500/15 text-rose-300 border-rose-500/30'
            };
    }
};

const isRedeemable = (status) => {
    return status === 'unused' || status === 'available';
};
</script>

<template>
    <Head title="Vouchers" />
    <AuthenticatedLayout>
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
                <div>
                    <h1 class="text-2xl font-extrabold tracking-tight text-[var(--text-main)] flex items-center gap-2">
                        <TicketPercent class="w-6 h-6 text-[var(--brand)]" />
                        Voucher Manager
                    </h1>
                    <p class="text-xs text-[var(--text-muted)] mt-1">
                        Generate, audit, and track captive-portal vouchers by package, router, and redemption lifecycle status.
                    </p>
                </div>
                <div class="flex items-center gap-2 text-[var(--brand)] font-bold text-sm bg-[var(--brand)]/10 px-3 py-1.5 rounded-xl border border-[var(--brand)]/20">
                    <Sparkles class="w-4 h-4" />
                    <span>Captive HotSpot Access</span>
                </div>
            </div>

            <!-- Stats Counts -->
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                <div v-for="(count, key) in counts" :key="key" class="oled-card p-4 text-center">
                    <div class="text-2xl font-extrabold text-[var(--text-main)]">{{ count }}</div>
                    <div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wider mt-1">{{ key }}</div>
                </div>
            </div>

            <!-- Generate Vouchers Form -->
            <div class="oled-card p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-black text-[var(--text-main)] uppercase tracking-[0.14em] flex items-center gap-2">
                        <Plus class="w-4 h-4 text-[var(--brand)]" />
                        Generate New Vouchers
                    </h2>
                </div>
                <form @submit.prevent="generate" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    <div>
                        <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Package</label>
                        <select v-model="form.plan_id" required class="oled-input mt-1 w-full text-xs">
                            <option value="">Select Hotspot package</option>
                            <option v-for="pkg in packages" :key="pkg.id" :value="pkg.id">
                                {{ pkg.name }} — KES {{ pkg.price }} · {{ pkg.access_type === 'both' ? 'Hotspot + PPPoE' : 'Hotspot' }}
                            </option>
                        </select>
                        <div v-if="selectedPackage()" class="mt-2 rounded-lg border border-amber-500/20 bg-amber-500/5 px-3 py-2 text-[10px] text-slate-300">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span class="font-bold text-amber-300">{{ selectedPackage().name }}</span>
                                <span>{{ selectedPackage().speed_download_mbps }}M down / {{ selectedPackage().speed_upload_mbps }}M up</span>
                                <span>{{ durationLabel(selectedPackage()) }}</span>
                                <span>{{ selectedPackage().data_limit_mb ? `${selectedPackage().data_limit_mb} MB cap` : 'Unlimited data' }}</span>
                            </div>
                        </div>
                        <div v-else-if="!packages.length" class="mt-2 rounded-lg border border-amber-500/20 bg-amber-500/5 px-3 py-2 text-[10px] text-amber-200">
                            No active Hotspot packages are available. <Link :href="route('packages.index')" class="font-bold underline hover:text-white">Create one in Packages</Link>.
                        </div>
                        <div v-if="form.errors.plan_id" class="mt-1 text-[11px] text-rose-400">{{ form.errors.plan_id }}</div>
                    </div>
                    <div>
                        <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Expires at</label>
                        <div class="oled-input mt-1 flex h-[38px] items-center text-xs text-slate-300">
                            {{ packageExpiration || 'Select a package to calculate expiration' }}
                        </div>
                    </div>
                    <div>
                        <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Voucher SMS</label>
                        <button type="button" @click="form.send_sms = !form.send_sms" class="mt-1 flex w-full items-center justify-between rounded-xl border border-[var(--border-card)] bg-slate-950/70 px-3 py-2 text-left text-xs text-slate-200">
                            <span>{{ form.send_sms ? 'Send SMS' : 'SMS disabled' }}</span>
                            <span :class="['inline-flex h-6 w-11 items-center rounded-full border transition-colors', form.send_sms ? 'border-emerald-500/50 bg-emerald-500/20' : 'border-slate-700 bg-slate-800']">
                                <span :class="['h-4 w-4 rounded-full bg-white shadow-sm transition-transform', form.send_sms ? 'translate-x-6' : 'translate-x-1']"></span>
                            </span>
                        </button>
                        <input
                            v-model="form.sms_phone"
                            type="tel"
                            :disabled="!form.send_sms"
                            placeholder="Phone number for voucher SMS"
                            class="oled-input mt-2 w-full text-xs disabled:opacity-50 disabled:cursor-not-allowed"
                        />
                        <div v-if="form.errors.sms_phone" class="mt-1 text-[11px] text-rose-400">{{ form.errors.sms_phone }}</div>
                    </div>
                    <div>
                        <label class="text-[10px] uppercase tracking-widest font-bold text-[var(--text-muted)]">Bound Router (Optional)</label>
                        <select v-model="form.router_id" class="oled-input mt-1 w-full text-xs">
                            <option value="">Any router / Global</option>
                            <option v-for="routerItem in routers" :key="routerItem.id" :value="routerItem.id">
                                {{ routerItem.name }} · {{ routerItem.management_ip || 'No management IP' }} · {{ routerStatusLabel(routerItem.status) }}
                            </option>
                        </select>
                        <div v-if="form.router_id" class="mt-2 text-[10px]">
                            <span :class="routerStatusClass(routers.find((item) => String(item.id) === String(form.router_id))?.status)">
                                {{ routerStatusLabel(routers.find((item) => String(item.id) === String(form.router_id))?.status) }} NAS selected
                            </span>
                        </div>
                        <div v-if="form.errors.router_id" class="mt-1 text-[11px] text-rose-400">{{ form.errors.router_id }}</div>
                    </div>
                    <div class="md:col-span-2 xl:col-span-3 flex justify-end gap-3 pt-2">
                        <button type="submit" :disabled="form.processing" class="oled-btn-primary px-5 py-2.5 text-xs font-bold flex items-center gap-2 disabled:opacity-50">
                            <Plus class="w-4 h-4" /> 
                            <span>{{ form.processing ? 'Generating...' : 'Generate Voucher' }}</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Filter & Search Bar -->
            <div class="oled-card p-4">
                <div class="flex flex-col lg:flex-row gap-3 items-center justify-between">
                    <div class="flex flex-wrap gap-2">
                        <button 
                            v-for="(label, key) in { all: 'All', ...statuses }" 
                            :key="key" 
                            @click="filterStatus(key)"
                            :class="[
                                'px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all border', 
                                (props.filters.status === key || (!props.filters.status && key === 'all')) 
                                    ? 'bg-[var(--brand)]/15 text-[var(--brand)] border-[var(--brand)]/40 shadow-sm' 
                                    : 'bg-slate-900 text-slate-400 border-slate-800 hover:text-white'
                            ]"
                        >
                            {{ label }}
                        </button>
                    </div>
                    <div class="flex w-full lg:max-w-md gap-2">
                        <div class="relative w-full">
                            <Search class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input 
                                v-model="search" 
                                @keyup.enter="submitSearch" 
                                placeholder="Search voucher code or phone number..." 
                                class="oled-input w-full pl-9 text-xs" 
                            />
                        </div>
                        <button @click="submitSearch" class="px-3 py-2 rounded-xl border border-[var(--border-card)] bg-slate-900/80 text-[var(--text-muted)] hover:text-white">
                            Search
                        </button>
                    </div>
                </div>
            </div>

            <!-- Vouchers Table -->
            <div class="oled-card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="border-b border-[var(--border-card)] bg-slate-950/60">
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Voucher Code</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Package</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Status</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Expiration</th>
                                <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden md:table-cell">Redeemed By</th>
                                <th class="px-4 py-3 text-right font-bold text-[var(--text-muted)] uppercase tracking-widest">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--border-card)]">
                            <tr v-for="voucher in vouchers.data" :key="voucher.id" class="hover:bg-[var(--surface-hover)] transition-colors">
                                <td class="px-4 py-3 font-mono font-black text-[var(--text-main)] tracking-widest">
                                    {{ voucher.code }}
                                </td>
                                <td class="px-4 py-3 text-slate-300 font-medium">
                                    {{ voucher.plan?.name || 'Standard Package' }}
                                    <span v-if="voucher.price" class="text-[10px] text-slate-500 block">
                                        KES {{ voucher.price }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <span :class="['px-2.5 py-0.5 rounded-lg text-[10px] font-bold border inline-block', getStatusBadge(voucher.status).class]">
                                        {{ getStatusBadge(voucher.status).label }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-400">
                                    {{ voucher.expires_at ? new Date(voucher.expires_at).toLocaleDateString() : 'Never' }}
                                </td>
                                <td class="px-4 py-3 hidden md:table-cell text-slate-400">
                                    <div v-if="voucher.used_at">
                                        <span class="text-slate-300">{{ voucher.used_by_phone || 'Direct Portal' }}</span>
                                        <span class="text-[10px] text-slate-500 block">{{ new Date(voucher.used_at).toLocaleString() }}</span>
                                    </div>
                                    <span v-else class="text-slate-600">—</span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="flex justify-end gap-2">
                                        <button 
                                            @click="redeem(voucher.code)" 
                                            :disabled="!isRedeemable(voucher.status)" 
                                            class="px-3 py-1 rounded-lg text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 hover:bg-emerald-500/25 transition-all disabled:opacity-30 disabled:pointer-events-none"
                                        >
                                            Redeem
                                        </button>
                                        <button
                                            @click="extend(voucher)"
                                            :disabled="voucher.status === 'used' || voucher.status === 'expired'"
                                            class="px-3 py-1 rounded-lg text-[10px] font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30 hover:bg-amber-500/25 transition-all disabled:opacity-30 disabled:pointer-events-none"
                                        >
                                            Extend
                                        </button>
                                        <button
                                            @click="openDeleteModal(voucher)"
                                            class="px-3 py-1 rounded-lg text-[10px] font-bold bg-rose-500/15 text-rose-300 border border-rose-500/30 hover:bg-rose-500/25 transition-all"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!vouchers.data.length">
                                <td colspan="6" class="px-4 py-16 text-center text-[var(--text-muted)] space-y-2">
                                    <TicketPercent class="w-8 h-8 mx-auto text-slate-600 mb-2" />
                                    <div class="font-bold text-slate-400">No vouchers found</div>
                                    <p class="text-xs text-slate-600 max-w-sm mx-auto">
                                        Try adjusting your filters or generate a new batch of captive portal vouchers using the form above.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="vouchers.links && vouchers.links.length > 3" class="p-4 border-t border-[var(--border-card)] flex items-center justify-between gap-3">
                    <div class="text-[11px] text-slate-400 font-mono-code">
                        Showing {{ vouchers.from || 0 }}–{{ vouchers.to || 0 }} of {{ vouchers.total }} vouchers
                        <span v-if="vouchers.last_page > 1"> · Page {{ vouchers.current_page }} of {{ vouchers.last_page }}</span>
                    </div>

                    <div class="flex items-center gap-1.5">
                        <button
                            @click="vouchers.prev_page_url && router.visit(vouchers.prev_page_url, { preserveState: true, preserveScroll: true })"
                            :disabled="!vouchers.prev_page_url"
                            class="p-1.5 rounded-lg border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--brand)] hover:border-[var(--brand)]/40 disabled:opacity-30 disabled:cursor-not-allowed transition-all"
                            title="Previous page"
                        >
                            <ChevronLeft class="w-4 h-4" />
                        </button>

                        <template v-for="(link, i) in vouchers.links" :key="i">
                            <button
                                v-if="!isNaN(Number(link.label))"
                                @click="link.url && router.visit(link.url, { preserveState: true, preserveScroll: true })"
                                :disabled="!link.url"
                                :class="[
                                    'px-2.5 py-1 rounded-lg text-[11px] font-bold border transition-all',
                                    link.active
                                        ? 'bg-[var(--brand)]/15 text-[var(--brand)] border-[var(--brand)]/40 shadow-sm'
                                        : 'border-[var(--border-card)] bg-slate-900 text-slate-400 hover:text-white hover:border-[var(--brand)]/30'
                                ]"
                            >
                                {{ link.label }}
                            </button>
                        </template>

                        <button
                            @click="vouchers.next_page_url && router.visit(vouchers.next_page_url, { preserveState: true, preserveScroll: true })"
                            :disabled="!vouchers.next_page_url"
                            class="p-1.5 rounded-lg border border-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--brand)] hover:border-[var(--brand)]/40 disabled:opacity-30 disabled:cursor-not-allowed transition-all"
                            title="Next page"
                        >
                            <ChevronRight class="w-4 h-4" />
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <Modal :show="showDeleteModal" @close="showDeleteModal = false" max-width="md">
            <div class="p-6 space-y-4">
                <div class="flex items-center gap-3 text-rose-400">
                    <div class="p-2.5 rounded-xl bg-rose-500/10 border border-rose-500/20">
                        <Trash2 class="w-6 h-6" />
                    </div>
                    <div>
                        <h3 class="text-base font-black text-white">Delete voucher</h3>
                        <p class="text-xs text-slate-400">This removes the voucher from the system and MikroTik</p>
                    </div>
                </div>

                <p class="text-xs text-slate-300">
                    Are you sure you want to delete <strong class="text-white">{{ voucherToDelete?.code }}</strong>? This action removes the voucher from the system and disconnects the Hotspot record in MikroTik.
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
                        @click="confirmDelete"
                        class="px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-500 text-white"
                    >
                        Delete Voucher
                    </button>
                </div>
            </div>
        </Modal>

        <SuccessToast
            :show="showSuccessToast"
            :package="successSubject"
            :message="successMessage"
            @close="showSuccessToast = false"
        />
    </AuthenticatedLayout>
</template>
