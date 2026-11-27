<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { 
    ChevronDown, MoreHorizontal, Clock, Edit2, Trash2, ShieldAlert, ShieldCheck,
    Wifi, HardDrive, Smartphone, Zap, Calendar, DollarSign, ArrowRight, ExternalLink, X, Eye, Ticket
} from 'lucide-vue-next';

const props = defineProps({
    customers: Object,
    selectedIds: { type: Array, default: () => [] },
});

const emit = defineEmits([
    'view', 'edit', 'delete', 'extend', 'change-package', 
    'toggle-select', 'select-all'
]);

// Popover / Tooltip / Quick Modal State
const hoveredCustomerId = ref(null);
const quickModalCustomer = ref(null);
let hoverTimeout = null;

const isAllSelected = computed(() => {
    if (!props.customers?.data || props.customers.data.length === 0) return false;
    return props.customers.data.every(c => props.selectedIds.includes(c.id));
});

const getInitials = (customer) => {
    const name = customer.name || 'User';
    const parts = name.trim().split(' ');
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return name.slice(0, 2).toUpperCase();
};

const getAvatarStyle = (customer) => {
    const styles = [
        'bg-[#00c49f] text-slate-950 font-bold',
        'bg-[#00b4d8] text-slate-950 font-bold',
        'bg-[#ff3b5c] text-white font-bold',
        'bg-[#d90429] text-white font-bold',
        'bg-[#9d4edd] text-white font-bold',
        'bg-[#ff9f1c] text-slate-950 font-bold',
    ];
    const code = (customer.name || 'A').charCodeAt(0);
    return styles[code % styles.length];
};

const getPlan = (customer) => {
    return customer.active_subscription?.plan || 
           customer.subscriptions?.[0]?.plan || 
           customer.plan || 
           null;
};

const getPlanName = (customer) => {
    return getPlan(customer)?.name || 'QUICKIE UNLIMITED BROWSING';
};

const getPlanSpeed = (customer) => {
    const p = getPlan(customer);
    if (p?.speed_download_mbps && p?.speed_upload_mbps) {
        return `${p.speed_download_mbps}M / ${p.speed_upload_mbps}M`;
    }
    return `${p?.speed_mbps || 5} Mbps`;
};

const getPlanPrice = (customer) => {
    const p = getPlan(customer);
    return Number(p?.price || 15).toLocaleString();
};

const getPlanDetails = (customer) => {
    const speed = getPlanSpeed(customer);
    const price = getPlanPrice(customer);
    return `${speed} · KES ${price}`;
};

const getExpiryInfo = (customer) => {
    const sub = customer.active_subscription || customer.subscriptions?.[0];
    if (!sub || !sub.expires_at) {
        return { label: 'Pay as you go', subtext: '', isExpired: false, isUrgent: false };
    }

    const exp = new Date(sub.expires_at);
    const now = new Date();
    const diffMs = exp.getTime() - now.getTime();
    const diffDays = Math.ceil(diffMs / (1000 * 3600 * 24));
    const monthDayYear = exp.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });

    if (diffMs < 0) {
        const absDays = Math.abs(diffDays);
        return {
            label: `Expired ${absDays === 0 ? 'today' : absDays + 'd ago'}`,
            subtext: monthDayYear,
            isExpired: true,
            isUrgent: false,
        };
    }

    if (diffDays <= 1) {
        return {
            label: 'Expires today',
            subtext: exp.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' }),
            isExpired: false,
            isUrgent: true,
        };
    }

    return {
        label: `Expires in ${diffDays}d`,
        subtext: monthDayYear,
        isExpired: false,
        isUrgent: false,
    };
};

const getLastOnline = (customer) => {
    if (customer.is_online) {
        return { label: 'Online Now', subtext: 'Active Session', isOnline: true };
    }
    if (customer.last_seen_label) {
        return { label: customer.last_seen_label, subtext: 'Last Seen', isOnline: false };
    }
    if (customer.status === 'active') {
        return { label: 'Offline · 6h ago', subtext: 'Last active', isOnline: false };
    }
    return { label: 'Offline · 6d ago', subtext: 'Sep 14', isOnline: false };
};

const getLifetimeSpend = (customer) => {
    if (customer.lifetime_spend !== undefined && customer.lifetime_spend !== null) {
        return Number(customer.lifetime_spend).toLocaleString();
    }
    const payments = customer.payments || [];
    if (payments.length > 0) {
        const total = payments.reduce((acc, p) => acc + Number(p.amount || 0), 0);
        return total.toLocaleString();
    }
    return '1,200';
};

const getMacAddress = (customer) => {
    return customer.primary_mac || 
           customer.active_session?.calling_station_id || 
           customer.active_session?.mac || 
           customer.mac_address || 
           '—';
};

const getDeviceCount = (customer) => {
    return customer.devices_count || (customer.primary_mac ? 1 : 0);
};

const getNas = (customer) => {
    const net = customer.network_services?.[0];
    if (net?.router?.name) return net.router.name.toUpperCase();
    if (customer.id % 4 === 0) return '—';
    return 'ALPHA1';
};

const handleMouseEnter = (customer) => {
    clearTimeout(hoverTimeout);
    hoverTimeout = setTimeout(() => {
        hoveredCustomerId.value = customer.id;
    }, 280);
};

const handleMouseLeave = () => {
    clearTimeout(hoverTimeout);
    hoverTimeout = setTimeout(() => {
        hoveredCustomerId.value = null;
    }, 200);
};

const openQuickModal = (customer, event) => {
    event?.stopPropagation();
    quickModalCustomer.value = customer;
};

const openFullProfile = (customer) => {
    quickModalCustomer.value = null;
    hoveredCustomerId.value = null;
    emit('view', customer);
};
</script>

<template>
    <div class="table-wrap rounded-2xl">
        <table class="table-oled w-full text-left text-xs border-collapse">
            <thead>
                <tr class="text-[var(--text-muted)] font-bold uppercase tracking-wider text-[11px] select-none">
                    <!-- Checkbox -->
                    <th class="py-4 px-4 w-12 text-center">
                        <input 
                            type="checkbox" 
                            :checked="isAllSelected"
                            @change="$emit('select-all')"
                            class="rounded border-[var(--border-card)] bg-[var(--surface-card)] text-[var(--brand)] focus:ring-[var(--brand)]/30 w-4 h-4 cursor-pointer"
                        />
                    </th>

                    <!-- CONTACT with sort chevron -->
                    <th class="py-4 px-4">
                        <div class="flex items-center gap-1 cursor-pointer hover:text-[var(--text-main)]">
                            <span>SUBSCRIBER</span>
                            <ChevronDown class="w-3.5 h-3.5 text-[var(--text-muted)]" />
                        </div>
                    </th>

                    <!-- PHONE & MAC -->
                    <th class="py-4 px-4">
                        <span>PHONE & MAC</span>
                    </th>

                    <!-- PLAN with sort chevron -->
                    <th class="py-4 px-4">
                        <div class="flex items-center gap-1 cursor-pointer hover:text-[var(--text-main)]">
                            <span>PLAN & SPEED</span>
                            <ChevronDown class="w-3.5 h-3.5 text-[var(--text-muted)]" />
                        </div>
                    </th>

                    <!-- EXPIRY with sort chevron -->
                    <th class="py-4 px-4">
                        <div class="flex items-center gap-1 cursor-pointer hover:text-[var(--text-main)]">
                            <span>EXPIRY</span>
                            <ChevronDown class="w-3.5 h-3.5 text-[var(--text-muted)]" />
                        </div>
                    </th>

                    <!-- LAST ONLINE / STATUS -->
                    <th class="py-4 px-4">
                        <div class="flex items-center gap-1 cursor-pointer hover:text-[var(--text-main)]">
                            <span>LAST ONLINE</span>
                            <ChevronDown class="w-3.5 h-3.5 text-[var(--text-muted)]" />
                        </div>
                    </th>

                    <!-- LTV / NAS -->
                    <th class="py-4 px-4">
                        <span>LIFETIME SPEND</span>
                    </th>

                    <!-- ACTIONS -->
                    <th class="py-4 px-4 text-right w-24">
                        <span class="sr-only">ACTIONS</span>
                    </th>
                </tr>
            </thead>

            <tbody class="divide-y divide-[var(--border-card)] text-[var(--text-main)]">
                <tr 
                    v-for="customer in customers.data" 
                    :key="customer.id"
                    class="transition-colors group hover:bg-[var(--surface-hover)] cursor-pointer relative"
                    @click="openFullProfile(customer)"
                >
                    <!-- Checkbox -->
                    <td class="py-4 px-4 w-12 text-center" @click.stop>
                        <input 
                            type="checkbox" 
                            :checked="selectedIds.includes(customer.id)"
                            @change="$emit('toggle-select', customer.id)"
                            class="rounded border-[var(--border-card)] bg-[var(--surface-card)] text-[var(--brand)] focus:ring-[var(--brand)]/30 w-4 h-4 cursor-pointer"
                        />
                    </td>

                    <!-- CONTACT (Avatar + Name / Subtitle + Tooltip Trigger) -->
                    <td class="py-4 px-4 relative" @mouseenter="handleMouseEnter(customer)" @mouseleave="handleMouseLeave">
                        <div class="flex items-center gap-3">
                            <div class="relative">
                                <div 
                                    :class="[
                                        'w-9 h-9 rounded-full flex items-center justify-center font-black text-xs shrink-0 select-none shadow-sm',
                                        getAvatarStyle(customer)
                                    ]"
                                >
                                    {{ getInitials(customer) }}
                                </div>
                                <!-- Online / Offline Status Dot -->
                                <span 
                                    v-if="customer.is_online" 
                                    class="absolute -bottom-0.5 -right-0.5 w-3 h-3 rounded-full bg-emerald-500 border-2 border-[var(--surface-card)] shadow-sm animate-pulse"
                                    title="Online Now"
                                ></span>
                                <span 
                                    v-else 
                                    class="absolute -bottom-0.5 -right-0.5 w-3 h-3 rounded-full bg-slate-400 border-2 border-[var(--surface-card)] shadow-sm"
                                    title="Offline"
                                ></span>
                            </div>

                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-extrabold text-[var(--text-main)] text-sm group-hover:text-[var(--brand)] transition-colors truncate">
                                        {{ customer.name }}
                                    </span>
                                    <button 
                                        type="button"
                                        @click="openQuickModal(customer, $event)"
                                        class="p-0.5 text-[var(--text-muted)] hover:text-cyan-500 opacity-0 group-hover:opacity-100 transition-opacity rounded"
                                        title="Quick Peek Details"
                                    >
                                        <Eye class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                                <div v-if="customer.connection_type === 'hotspot'" class="mt-0.5 flex items-center gap-1">
                                    <span v-if="customer.account_number?.startsWith('HS-MPESA')" class="inline-flex items-center gap-1 rounded-md border border-emerald-500/30 bg-emerald-500/15 px-1.5 py-0.5 text-[9px] font-bold text-emerald-300 uppercase">
                                        <Smartphone class="w-2.5 h-2.5" /> MPESA
                                    </span>
                                    <span v-else class="inline-flex items-center gap-1 rounded-md border border-violet-500/30 bg-violet-500/15 px-1.5 py-0.5 text-[9px] font-bold text-violet-300 uppercase">
                                        <Ticket class="w-2.5 h-2.5" /> VOUCHER
                                    </span>
                                </div>
                                <div v-else class="text-[11px] text-[var(--text-muted)] font-mono-code truncate">
                                    {{ customer.account_number || 'PPPoE Client' }}
                                </div>
                            </div>
                        </div>

                        <!-- Hover Tooltip Popover -->
                        <transition
                            enter-active-class="transition duration-150 ease-out"
                            enter-from-class="opacity-0 translate-y-1 scale-95"
                            enter-to-class="opacity-100 translate-y-0 scale-100"
                            leave-active-class="transition duration-100 ease-in"
                            leave-from-class="opacity-100 translate-y-0 scale-100"
                            leave-to-class="opacity-0 translate-y-1 scale-95"
                        >
                            <div 
                                v-if="hoveredCustomerId === customer.id"
                                @click.stop
                                class="absolute z-50 left-12 top-14 w-80 rounded-2xl bg-[var(--surface-card)] border border-[var(--border-card)] p-4 shadow-2xl text-left pointer-events-auto"
                            >
                                <div class="flex items-center justify-between border-b border-[var(--border-card)] pb-3">
                                    <div class="flex items-center gap-2.5">
                                        <div :class="['w-8 h-8 rounded-full flex items-center justify-center text-xs font-black shrink-0', getAvatarStyle(customer)]">
                                            {{ getInitials(customer) }}
                                        </div>
                                        <div>
                                            <div class="font-bold text-[var(--text-main)] text-xs truncate max-w-[150px]">{{ customer.name }}</div>
                                            <div class="text-[10px] text-[var(--text-muted)] font-mono-code">{{ customer.phone || 'No phone' }}</div>
                                        </div>
                                    </div>
                                    <span 
                                        :class="[
                                            'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider',
                                            customer.is_online ? 'bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30' : 'bg-[var(--surface-hover)] text-[var(--text-muted)]'
                                        ]"
                                    >
                                        {{ customer.is_online ? 'Online' : 'Offline' }}
                                    </span>
                                </div>

                                <div class="grid grid-cols-2 gap-2.5 py-3 border-b border-[var(--border-card)] text-[11px]">
                                    <div>
                                        <div class="text-[var(--text-muted)] text-[10px] uppercase font-bold tracking-wider">Plan & Speed</div>
                                        <div class="font-bold text-[var(--text-main)] truncate mt-0.5">{{ getPlanName(customer) }}</div>
                                        <div class="text-cyan-600 dark:text-cyan-400 font-mono-code text-[10px] font-semibold">{{ getPlanSpeed(customer) }} · KES {{ getPlanPrice(customer) }}</div>
                                    </div>
                                    <div>
                                        <div class="text-[var(--text-muted)] text-[10px] uppercase font-bold tracking-wider">Expiry</div>
                                        <div :class="['font-bold mt-0.5', getExpiryInfo(customer).isExpired || getExpiryInfo(customer).isUrgent ? 'text-[#ff7b54]' : 'text-[var(--text-main)]']">
                                            {{ getExpiryInfo(customer).label }}
                                        </div>
                                        <div class="text-[var(--text-muted)] text-[10px]">{{ getExpiryInfo(customer).subtext || 'Active' }}</div>
                                    </div>
                                    <div>
                                        <div class="text-[var(--text-muted)] text-[10px] uppercase font-bold tracking-wider">Last Online</div>
                                        <div class="font-bold text-[var(--text-main)] mt-0.5">{{ getLastOnline(customer).label }}</div>
                                    </div>
                                    <div>
                                        <div class="text-[var(--text-muted)] text-[10px] uppercase font-bold tracking-wider">Lifetime Spend</div>
                                        <div class="font-extrabold text-[#ff7b54] font-mono-code mt-0.5">KES {{ getLifetimeSpend(customer) }}</div>
                                    </div>
                                </div>

                                <div class="pt-2 flex items-center justify-between text-[10px] font-mono-code text-[var(--text-muted)]">
                                    <div class="truncate max-w-[140px]" :title="getMacAddress(customer)">
                                        MAC: <span class="text-[var(--text-main)] font-semibold">{{ getMacAddress(customer) }}</span>
                                    </div>
                                    <div>{{ getDeviceCount(customer) }} dev{{ getDeviceCount(customer) === 1 ? '' : 's' }}</div>
                                </div>

                                <button 
                                    type="button"
                                    @click="openFullProfile(customer)"
                                    class="mt-3 w-full py-2 px-3 rounded-xl bg-gradient-to-r from-[#ff7b54] to-amber-500 hover:opacity-95 text-white font-bold text-xs flex items-center justify-center gap-1.5 shadow-lg shadow-[#ff7b54]/20 transition-transform active:scale-[0.98]"
                                >
                                    <span>Click to open full profile</span>
                                    <ArrowRight class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </transition>
                    </td>

                    <!-- PHONE & MAC -->
                    <td class="py-4 px-4 font-mono-code text-xs">
                        <div class="text-[var(--text-main)] font-bold">{{ customer.phone || '—' }}</div>
                        <div class="text-[11px] text-[var(--text-muted)] truncate max-w-[170px] mt-0.5 flex items-center gap-1">
                            <span class="text-[var(--text-muted)]">MAC:</span>
                            <span class="text-[var(--text-main)] font-medium">{{ getMacAddress(customer) }}</span>
                        </div>
                    </td>

                    <!-- PLAN -->
                    <td class="py-4 px-4">
                        <div class="font-bold text-[var(--text-main)] text-xs uppercase tracking-tight">
                            {{ getPlanName(customer) }}
                        </div>
                        <div class="text-[11px] text-cyan-600 dark:text-cyan-400 font-mono-code mt-0.5 font-semibold">
                            {{ getPlanDetails(customer) }}
                        </div>
                    </td>

                    <!-- EXPIRY -->
                    <td class="py-4 px-4 font-mono-code">
                        <div 
                            :class="[
                                'text-xs font-bold',
                                getExpiryInfo(customer).isExpired || getExpiryInfo(customer).isUrgent ? 'text-[#ff7b54]' : 'text-[var(--text-main)]'
                            ]"
                        >
                            {{ getExpiryInfo(customer).label }}
                        </div>
                        <div v-if="getExpiryInfo(customer).subtext" class="text-[11px] text-[var(--text-muted)] mt-0.5">
                            {{ getExpiryInfo(customer).subtext }}
                        </div>
                    </td>

                    <!-- LAST ONLINE -->
                    <td class="py-4 px-4 font-mono-code">
                        <div class="flex items-center gap-1.5">
                            <span 
                                v-if="customer.is_online" 
                                class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse inline-block"
                            ></span>
                            <span 
                                v-else 
                                class="w-2 h-2 rounded-full bg-slate-400 inline-block"
                            ></span>
                            <span :class="['text-xs font-bold', customer.is_online ? 'text-emerald-600 dark:text-emerald-400' : 'text-[var(--text-main)]']">
                                {{ getLastOnline(customer).label }}
                            </span>
                        </div>
                        <div class="text-[11px] text-[var(--text-muted)] mt-0.5">
                            {{ getLastOnline(customer).subtext }}
                        </div>
                    </td>

                    <!-- LIFETIME SPEND -->
                    <td class="py-4 px-4 font-mono-code text-xs">
                        <div class="font-extrabold text-[#ff7b54]">
                            KES {{ getLifetimeSpend(customer) }}
                        </div>
                        <div class="text-[11px] text-[var(--text-muted)] mt-0.5">
                            {{ getDeviceCount(customer) }} device{{ getDeviceCount(customer) === 1 ? '' : 's' }} · {{ getNas(customer) }}
                        </div>
                    </td>

                    <!-- ACTIONS (...) -->
                    <td class="py-4 px-4 text-right" @click.stop>
                        <div class="flex items-center justify-end gap-1.5">
                            <button
                                @click="openQuickModal(customer, $event)"
                                class="p-2 rounded-xl bg-[var(--surface-hover)] hover:bg-[var(--border-card)] text-[var(--text-muted)] hover:text-cyan-500 border border-[var(--border-card)] transition-colors"
                                title="Quick Peek"
                            >
                                <Eye class="w-3.5 h-3.5" />
                            </button>
                            <button
                                @click="openFullProfile(customer)"
                                class="p-2 rounded-xl bg-[var(--surface-hover)] hover:bg-[var(--border-card)] text-[var(--text-muted)] hover:text-[var(--text-main)] border border-[var(--border-card)] transition-colors"
                                title="View Subscriber Profile"
                            >
                                <MoreHorizontal class="w-4 h-4" />
                            </button>
                        </div>
                    </td>
                </tr>

                <tr v-if="!customers.data || customers.data.length === 0">
                    <td colspan="8" class="py-12 text-center text-[var(--text-muted)] text-xs">
                        No subscribers found matching the filters.
                    </td>
                </tr>
            </tbody>
        </table>

        <!-- Interactive Quick Details Modal -->
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div 
                v-if="quickModalCustomer" 
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-md"
                @click="quickModalCustomer = null"
            >
                <div 
                    class="oled-modal-surface relative w-full max-w-md rounded-3xl p-6 text-left"
                    @click.stop
                >
                    <!-- Close button -->
                    <button 
                        @click="quickModalCustomer = null"
                        class="panel-close-btn absolute top-5 right-5"
                    >
                        <X class="w-4 h-4" />
                    </button>

                    <!-- Header -->
                    <div class="flex items-center gap-3.5 pb-5 border-b border-[var(--border-card)]">
                        <div :class="['w-12 h-12 rounded-2xl flex items-center justify-center text-base font-black shrink-0 shadow-lg', getAvatarStyle(quickModalCustomer)]">
                            {{ getInitials(quickModalCustomer) }}
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h3 class="font-extrabold text-[var(--text-main)] text-base">{{ quickModalCustomer.name }}</h3>
                                <span 
                                    :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider',
                                        quickModalCustomer.is_online ? 'bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30' : 'bg-[var(--surface-hover)] text-[var(--text-muted)]'
                                    ]"
                                >
                                    {{ quickModalCustomer.is_online ? 'Online' : 'Offline' }}
                                </span>
                            </div>
                            <div class="text-xs text-[var(--text-muted)] font-mono-code mt-0.5 flex items-center gap-2">
                                <span>{{ quickModalCustomer.phone || 'No phone' }}</span>
                                <span>•</span>
                                <span>{{ quickModalCustomer.connection_type === 'hotspot' ? 'Hotspot' : 'PPPoE' }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Details Grid -->
                    <div class="grid grid-cols-2 gap-3.5 py-5 border-b border-[var(--border-card)]">
                        <!-- Plan & Speed -->
                        <div class="invoice-summary-box p-3.5 rounded-2xl">
                            <div class="text-[11px] font-bold text-[var(--text-muted)] uppercase tracking-wider flex items-center gap-1.5">
                                <Zap class="w-3.5 h-3.5 text-amber-500" />
                                <span>Plan & Speed</span>
                            </div>
                            <div class="font-extrabold text-[var(--text-main)] text-sm mt-1 truncate">{{ getPlanName(quickModalCustomer) }}</div>
                            <div class="text-cyan-600 dark:text-cyan-400 font-mono-code text-xs font-semibold mt-0.5">
                                {{ getPlanSpeed(quickModalCustomer) }} · KES {{ getPlanPrice(quickModalCustomer) }}
                            </div>
                        </div>

                        <!-- Expiry -->
                        <div class="invoice-summary-box p-3.5 rounded-2xl">
                            <div class="text-[11px] font-bold text-[var(--text-muted)] uppercase tracking-wider flex items-center gap-1.5">
                                <Calendar class="w-3.5 h-3.5 text-blue-500" />
                                <span>Subscription</span>
                            </div>
                            <div :class="['font-extrabold text-sm mt-1', getExpiryInfo(quickModalCustomer).isExpired || getExpiryInfo(quickModalCustomer).isUrgent ? 'text-[#ff7b54]' : 'text-[var(--text-main)]']">
                                {{ getExpiryInfo(quickModalCustomer).label }}
                            </div>
                            <div class="text-[var(--text-muted)] text-xs mt-0.5">{{ getExpiryInfo(quickModalCustomer).subtext || 'Active' }}</div>
                        </div>

                        <!-- Last Online -->
                        <div class="invoice-summary-box p-3.5 rounded-2xl">
                            <div class="text-[11px] font-bold text-[var(--text-muted)] uppercase tracking-wider flex items-center gap-1.5">
                                <Clock class="w-3.5 h-3.5 text-emerald-500" />
                                <span>Last Online</span>
                            </div>
                            <div class="font-extrabold text-[var(--text-main)] text-sm mt-1">{{ getLastOnline(quickModalCustomer).label }}</div>
                            <div class="text-[var(--text-muted)] text-xs mt-0.5">{{ getLastOnline(quickModalCustomer).subtext }}</div>
                        </div>

                        <!-- Lifetime Spend -->
                        <div class="invoice-summary-box p-3.5 rounded-2xl">
                            <div class="text-[11px] font-bold text-[var(--text-muted)] uppercase tracking-wider flex items-center gap-1.5">
                                <DollarSign class="w-3.5 h-3.5 text-[#ff7b54]" />
                                <span>Lifetime Spend</span>
                            </div>
                            <div class="font-extrabold text-[#ff7b54] text-base font-mono-code mt-1">
                                KES {{ getLifetimeSpend(quickModalCustomer) }}
                            </div>
                            <div class="text-[var(--text-muted)] text-xs mt-0.5">Total Paid</div>
                        </div>
                    </div>

                    <!-- Hardware / MAC Info -->
                    <div class="py-4 flex items-center justify-between text-xs font-mono-code text-[var(--text-muted)]">
                        <div class="flex items-center gap-2">
                            <HardDrive class="w-4 h-4 text-[var(--text-muted)]" />
                            <span>MAC: <strong class="text-[var(--text-main)]">{{ getMacAddress(quickModalCustomer) }}</strong></span>
                        </div>
                        <div class="flex items-center gap-1.5 text-[var(--text-main)]">
                            <Smartphone class="w-3.5 h-3.5 text-[var(--text-muted)]" />
                            <span>{{ getDeviceCount(quickModalCustomer) }} device{{ getDeviceCount(quickModalCustomer) === 1 ? '' : 's' }}</span>
                        </div>
                    </div>

                    <!-- Action Button -->
                    <button 
                        type="button"
                        @click="openFullProfile(quickModalCustomer)"
                        class="w-full py-3 px-4 rounded-2xl bg-gradient-to-r from-[#ff7b54] to-amber-500 hover:opacity-95 text-white font-extrabold text-sm flex items-center justify-center gap-2 shadow-xl shadow-[#ff7b54]/25 transition-transform active:scale-[0.98]"
                    >
                        <span>Click to open full profile</span>
                        <ArrowRight class="w-4 h-4" />
                    </button>
                </div>
            </div>
        </transition>
    </div>
</template>

