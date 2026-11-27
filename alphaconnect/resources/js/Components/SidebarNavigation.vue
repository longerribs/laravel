<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import {
    LayoutDashboard, Users, UserCheck, Radio, Wifi, HardDrive, Network,
    Receipt, TicketPercent, MessageSquare, BarChart3, HelpCircle,
    ChevronLeft, ChevronRight, Settings, Activity, BookOpen, Globe,
    Zap, ShieldCheck, HeadphonesIcon, TrendingDown, TrendingUp, Package, Cpu, Send,
    CreditCard
} from 'lucide-vue-next';

const props = defineProps({
    collapsed:       { type: Boolean, default: false },
    subscriberCount: { type: [Number, String], default: 0 },
});

const emit = defineEmits(['toggle-collapse', 'open-settings']);
const isCollapsed = ref(props.collapsed);

const toggleSidebar = () => {
    isCollapsed.value = !isCollapsed.value;
    emit('toggle-collapse', isCollapsed.value);
};

const openHotspotPreview = (item, event) => {
    // Use Inertia navigation to avoid full page reloads
    event?.preventDefault();
    try {
        router.visit(route(item.routeName, item.params ?? {}));
    } catch (e) {
        // fallback to normal navigation if router unavailable
        window.location.href = route(item.routeName, item.params ?? {});
    }
};

const navigation = [
    {
        title: null,
        items: [{ name: 'Overview', routeName: 'dashboard', icon: LayoutDashboard }],
    },
    {
        title: 'SUBSCRIBERS',
        items: [
            { name: 'All Subscribers', routeName: 'subscribers.index', params: {}, icon: Users, badge: props.subscriberCount || null },
            { name: 'PPPoE Broadband', routeName: 'subscribers.index', params: { connection_type: 'pppoe' }, icon: Network },
            { name: 'Hotspot Vouchers', routeName: 'subscribers.index', params: { connection_type: 'hotspot' }, icon: Radio },
            { name: 'IP & MAC Bindings', routeName: 'subscribers.index', params: {}, icon: ShieldCheck },
            { name: 'Leads', routeName: 'leads.index', icon: UserCheck },
            { name: 'Support Tickets', routeName: 'support.index', icon: HeadphonesIcon },
        ],
    },
    {
        title: 'NETWORK & ACCESS',
        items: [
            { name: 'Routers & NAS', routeName: 'routers.index', icon: HardDrive },
            { name: 'Packages', routeName: 'packages.index', icon: Package },
            { name: 'Vouchers', routeName: 'vouchers.index', icon: TicketPercent },
            { name: 'Hotspot Themes', routeName: 'hotspot.themes.index', icon: Globe },
            { name: 'Hotspot Sites', routeName: 'hotspot.sites.index', icon: Wifi },
            { name: 'Active Sessions', routeName: 'hotspot.sessions.index', icon: Zap },
            { name: 'Captive Portal', routeName: 'hotspot.preview', icon: Globe, useRouter: true },
            { name: 'Equipment Inventory', routeName: 'equipment.index', icon: Cpu },
        ],
    },
    {
        title: 'BILLING & FINANCE',
        items: [
            { name: 'Platform Billing', routeName: 'billing.index', icon: ShieldCheck },
            { name: 'Platform Invoices', routeName: 'platform.invoices.index', icon: Receipt },
            { name: 'Subscriber Payments', routeName: 'payments.index', icon: CreditCard },
            { name: 'Expenses', routeName: 'expenses.index', icon: TrendingDown },
        ],
    },
    {
        title: 'OUTREACH',
        items: [
            { name: 'SMS Outbox',    routeName: 'outreach.index',    icon: MessageSquare },
            { name: 'Compose SMS',   routeName: 'outreach.create',   icon: Send },
            { name: 'SMS Settings',  routeName: 'outreach.settings', icon: Settings },
        ],
    },
    {
        title: 'INSIGHTS',
        items: [
            { name: 'Insights', routeName: 'insights.index', icon: Activity },
            { name: 'Retention & Growth', routeName: 'analytics.retention', icon: BarChart3 },
        ],
    },
    {
        title: 'CENTIPID DOCS',
        items: [
            { name: 'Docs Center & Sync', routeName: 'docs.index', icon: BookOpen, badge: 'LIVE' },
        ],
    },
    {
        title: 'SYSTEM',
        items: [
            { name: 'Settings & Technicians', routeName: 'settings.index', icon: Settings },
        ],
    },
];

const isActive = (item) => {
    try {
        if (item.params?.connection_type) {
            const urlParams = new URLSearchParams(window.location.search);
            return route().current(item.routeName) && urlParams.get('connection_type') === item.params.connection_type;
        }
        return route().current(item.routeName) && !new URLSearchParams(window.location.search).get('connection_type');
    } catch { return false; }
};
</script>

<template>
    <aside :class="['h-screen sticky top-0 z-40 border-r border-[var(--border-card)] flex flex-col justify-between transition-all duration-300 select-none overflow-hidden backdrop-blur-xl', isCollapsed ? 'w-16' : 'w-60']"
           :style="{ backgroundColor: 'var(--surface-card)' }">

        <div>
            <!-- Brand -->
            <div class="h-16 px-4 flex items-center justify-between border-b border-[var(--border-card)]">
                <Link :href="route('dashboard')" class="flex items-center gap-3 overflow-hidden">
                    <div class="w-8 h-8 rounded-xl bg-gradient-to-br from-[var(--brand)] to-teal-800 flex items-center justify-center text-white shrink-0 shadow-md shadow-[var(--brand)]/20">
                        <Activity class="w-4 h-4 stroke-[2.5]" />
                    </div>
                    <span v-if="!isCollapsed" class="font-extrabold text-sm tracking-wider text-[var(--text-main)] uppercase font-space-grotesk whitespace-nowrap">ALPHACONNECT</span>
                </Link>
                <button @click="toggleSidebar" class="p-1.5 rounded-lg bg-slate-900/10 dark:bg-slate-900/80 text-[var(--text-muted)] hover:text-[var(--text-main)] border border-[var(--border-card)] transition-colors">
                    <ChevronLeft v-if="!isCollapsed" class="w-4 h-4" />
                    <ChevronRight v-else class="w-4 h-4" />
                </button>
            </div>

            <!-- Nav -->
            <div class="p-3 overflow-y-auto max-h-[calc(100vh-8rem)] space-y-4">
                <div v-for="(section, idx) in navigation" :key="idx" class="space-y-0.5">
                    <div v-if="section.title && !isCollapsed" class="px-2 pt-3 pb-1 text-[9px] font-bold text-[var(--text-muted)] opacity-70 uppercase tracking-widest font-mono">
                        {{ section.title }}
                    </div>
                    <Link v-for="item in section.items" :key="item.name"
                        :href="route(item.routeName, item.params ?? {})"
                        @click="item.useRouter ? openHotspotPreview(item, $event) : undefined"
                        :class="['flex items-center gap-3 px-2.5 py-2 rounded-xl text-xs font-semibold transition-all relative group',
                            isActive(item)
                                ? 'bg-[var(--brand)]/15 text-[var(--text-main)] font-bold border border-[var(--brand)]/30 shadow-sm'
                                : 'text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)]']">
                        <div v-if="isActive(item)" class="absolute left-0 top-2 bottom-2 w-1 rounded-r-full" :style="{ backgroundColor: 'var(--brand)' }"></div>
                        <component :is="item.icon" :class="['w-4 h-4 shrink-0', isActive(item) ? 'text-[var(--brand)]' : 'text-[var(--text-muted)] group-hover:text-[var(--text-main)]']" />
                        <span v-if="!isCollapsed" class="truncate flex-1 whitespace-nowrap">{{ item.name }}</span>
                        <span v-if="item.badge && !isCollapsed"
                            :class="['px-1.5 py-0.5 rounded-full text-[9px] font-bold border',
                                item.badge === 'LIVE' ? 'bg-emerald-500/20 text-emerald-400 border-emerald-500/40 animate-pulse' : 'bg-[var(--brand)]/10 text-[var(--brand)] border-[var(--brand)]/30']">
                            {{ item.badge }}
                        </span>
                    </Link>
                </div>
            </div>
        </div>

        <!-- Bottom -->
        <div class="p-3 border-t border-[var(--border-card)] space-y-1">
            <button @click="$emit('open-settings')"
                :class="['w-full flex items-center gap-3 px-2.5 py-2 rounded-xl text-xs font-semibold text-[var(--text-muted)] hover:text-[var(--text-main)] hover:bg-[var(--surface-hover)] transition-colors', isCollapsed ? 'justify-center' : '']">
                <Settings class="w-4 h-4 text-[var(--brand)]" />
                <span v-if="!isCollapsed" class="truncate">Theme & Settings</span>
            </button>
            <Link :href="route('docs.index')"
                :class="['flex items-center gap-3 px-2.5 py-2 rounded-xl text-xs font-semibold hover:bg-[var(--surface-hover)] transition-colors', isCollapsed ? 'justify-center' : '']">
                <BookOpen class="w-4 h-4 text-[var(--brand)]" />
                <span v-if="!isCollapsed" class="truncate text-[var(--text-muted)] hover:text-[var(--text-main)] font-bold">Centipid Docs</span>
            </Link>
        </div>
    </aside>
</template>
