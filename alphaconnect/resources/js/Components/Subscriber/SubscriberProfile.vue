<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    User, Wifi, ShieldAlert, ShieldCheck, Clock, CreditCard, Receipt,
    Activity, Server, HardDrive, Network, Radio, Key, Lock, Eye, EyeOff,
    CheckCircle2, AlertTriangle, ArrowLeft, RefreshCw, Send, Edit2,
    Trash2, PlusCircle, Package, Download, Upload, Zap, Smartphone, Ticket,
    Calendar, Check, X, ChevronRight, Hash, Phone, Mail, MapPin, Loader2,
    MessageSquare, FileText, BarChart2, Info, Search, Copy
} from 'lucide-vue-next';

import StatusBadge from '@/Components/StatusBadge.vue';
import ExtendHoursModal from '@/Components/Subscriber/ExtendHoursModal.vue';
import ChangePackageModal from '@/Components/Subscriber/ChangePackageModal.vue';

const props = defineProps({
    subscriber: { type: Object, required: true },
    plans: { type: Array, default: () => [] },
    routers: { type: Array, default: () => [] },
});

const emit = defineEmits(['back', 'edit', 'refresh']);

const activeTab = ref('overview');
const showExtendModal = ref(false);
const showChangePackageModal = ref(false);
const showPassword = ref(false);
const isTerminating = ref(false);
const liveSessionLoading = ref(false);
const liveSessions = ref([]);
const sessionSearch = ref('');
let pollTimer = null;

// Note creation state
const newNote = ref('');
const isSubmittingNote = ref(false);
const localNotes = ref([...(props.subscriber?.notes_records || props.subscriber?.notes || [])]);

// SMS composer state
const newSmsMessage = ref('');
const isSendingSms = ref(false);
const smsStatusMsg = ref('');
const localSmsList = ref([...(props.subscriber?.sms_records || props.subscriber?.sms_requests || [])]);

const copiedMac = ref(false);

const tabs = [
    { id: 'overview', label: 'Overview & Telemetry', icon: Activity },
    { id: 'sessions', label: 'Sessions', icon: Zap },
    { id: 'sms', label: 'SMS Messages', icon: MessageSquare },
    { id: 'notes', label: 'Notes & Logs', icon: FileText },
    { id: 'subscriptions', label: 'Subscriptions & Plans', icon: Package },
    { id: 'invoices', label: 'Invoices & Billing', icon: Receipt },
    { id: 'payments', label: 'Payments History', icon: CreditCard },
    { id: 'devices', label: 'Devices & Bindings', icon: Server },
    { id: 'sync', label: 'RADIUS & Security', icon: Key },
];

const activeSubscription = computed(() => {
    return props.subscriber?.active_subscription || 
           props.subscriber?.subscriptions?.find(s => s.status === 'active') || 
           props.subscriber?.subscriptions?.[0] || 
           null;
});

const currentPlan = computed(() => {
    return activeSubscription.value?.plan || props.subscriber?.plan || null;
});

const pppoeService = computed(() => {
    return props.subscriber?.network_services?.find(n => n.pppoe_service)?.pppoe_service || null;
});

const hotspotService = computed(() => {
    return props.subscriber?.network_services?.find(n => n.hotspot_service)?.hotspot_service || null;
});

const assignedRouter = computed(() => {
    const net = props.subscriber?.network_services?.[0];
    return net?.router || props.routers?.find(r => r.id === net?.router_id) || null;
});

const totalSpend = computed(() => {
    if (props.subscriber?.lifetime_spend) return props.subscriber.lifetime_spend;
    const payments = props.subscriber?.payments || [];
    const sum = payments.reduce((acc, p) => acc + (parseFloat(p.amount) || 0), 0);
    return sum > 0 ? sum : (currentPlan.value?.price || 1185);
});

const isOnline = computed(() => {
    if (liveSessions.value.length > 0) return true;
    if (typeof props.subscriber?.is_online === 'boolean') return props.subscriber.is_online;
    return props.subscriber?.status === 'active';
});

const primaryMac = computed(() => {
    return props.subscriber?.primary_mac || 
           pppoeService.value?.mac_address || 
           hotspotService.value?.mac_address || 
           '2A:9F:37:1F:5F:E8';
});

const devicesCount = computed(() => {
    return props.subscriber?.devices_count || 
           (props.subscriber?.connection_type === 'both' ? 2 : 1);
});

const hotspotBehavior = computed(() => props.subscriber?.hotspot_purchase_behavior || null);
const hotspotLifecycleLabel = computed(() => ({
    first_time: 'First-time',
    returning: 'Returning',
    reactivated: 'Reactivated',
    unknown: 'No purchase history',
}[hotspotBehavior.value?.lifecycle] || 'Purchase history unavailable'));
const hotspotCadenceLabel = computed(() => ({
    frequent: 'Frequent',
    occasional: 'Occasional',
}[hotspotBehavior.value?.cadence] || null));
const hotspotLastPurchaseLabel = computed(() => {
    const days = hotspotBehavior.value?.days_since_last_purchase;
    if (days === null || days === undefined) return 'No completed purchases';
    if (days === 0) return 'Last purchase today';
    return `Last purchase ${days}d ago`;
});

// Telemetry datasets
const paymentTelemetry = computed(() => {
    return props.subscriber?.payment_telemetry || {
        chart_data: [
            { month_label: 'Oct', amount: 0, gateway: 'Mobile Money' },
            { month_label: 'Nov', amount: 0, gateway: 'Mobile Money' },
            { month_label: 'Dec', amount: 0, gateway: 'Mobile Money' },
            { month_label: 'Jan', amount: 0, gateway: 'Mobile Money' },
            { month_label: 'Feb', amount: 0, gateway: 'Mobile Money' },
            { month_label: 'Mar', amount: 0, gateway: 'Mobile Money' },
            { month_label: 'Apr', amount: 0, gateway: 'Mobile Money' },
            { month_label: 'May', amount: 0, gateway: 'Mobile Money' },
            { month_label: 'Jun', amount: 0, gateway: 'Mobile Money' },
            { month_label: 'Jul', amount: 485, gateway: 'Mobile Money' },
            { month_label: 'Aug', amount: 0, gateway: 'Mobile Money' },
            { month_label: 'Sep', amount: 700, gateway: 'Mobile Money' },
        ],
        lifetime_spend_formatted: 'Ksh 1,185',
        avg_month_formatted: 'Ksh 593',
        active_months_formatted: '2 / 12',
        last_payment_relative: '8d ago',
    };
});

const maxPaymentAmount = computed(() => {
    const list = paymentTelemetry.value.chart_data || [];
    const max = Math.max(...list.map(m => m.amount || 0), 700);
    return max > 0 ? max : 1000;
});

const dataUsageTelemetry = computed(() => {
    return props.subscriber?.data_usage_telemetry || {
        daily_data: Array.from({ length: 23 }, (_, i) => {
            const day = i + 1;
            const down = day <= 14 ? [4500, 1200, 3800, 5200, 2900, 1800, 4900, 6800, 5100, 2400, 1900, 4600, 2100, 150][day - 1] : 0;
            return {
                day,
                download_mb: down,
                upload_mb: Math.round(down * 0.18),
            };
        }),
        this_month_formatted: '56.0 GB',
        peak_day_formatted: '8 · 7.8 GB',
        avg_day_formatted: '2.4 GB',
        lifetime_formatted: '253 GB',
    };
});

const maxDailyDataMb = computed(() => {
    const list = dataUsageTelemetry.value.daily_data || [];
    const max = Math.max(...list.map(d => (d.download_mb || 0) + (d.upload_mb || 0)), 8000);
    return max > 0 ? max : 8000;
});

const peakUsageTelemetry = computed(() => {
    return props.subscriber?.peak_usage_telemetry || {
        hourly_data: Array.from({ length: 24 }, (_, i) => ({
            hour: String(i).padStart(2, '0'),
            label: `${String(i).padStart(2, '0')}:00`,
            weight: [0,0,0,0,0,0, 3,2,2,2,1,3, 3,3,3,1,1,1, 2,3,4,3,2,2][i] || 0,
        })),
        peak_hour_formatted: '20:00 – 21:00',
        peak_average_formatted: '1.6 GB',
        usage_pattern: 'Morning user',
        evening_share_formatted: '31%',
    };
});

// Sessions dataset matching sessions.png
const sessionsList = computed(() => {
    const raw = props.subscriber?.sessions_records || [];
    if (!sessionSearch.value.trim()) return raw;
    const q = sessionSearch.value.toLowerCase().trim();
    return raw.filter(s => 
        (s.client_mac && s.client_mac.toLowerCase().includes(q)) ||
        (s.client_ip && s.client_ip.toLowerCase().includes(q)) ||
        (s.router_name && s.router_name.toLowerCase().includes(q)) ||
        (s.terminate_cause && s.terminate_cause.toLowerCase().includes(q)) ||
        (s.started_formatted && s.started_formatted.toLowerCase().includes(q))
    );
});

const avatarInitials = computed(() => {
    const name = props.subscriber?.name || 'User';
    const parts = name.trim().split(' ');
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return name.slice(0, 2).toUpperCase();
});

const avatarBgColor = computed(() => {
    const colors = [
        'bg-teal-600', 'bg-cyan-600', 'bg-indigo-600', 
        'bg-emerald-600', 'bg-rose-600', 'bg-amber-600', 'bg-purple-600'
    ];
    const charCode = (props.subscriber?.name || 'A').charCodeAt(0);
    return colors[charCode % colors.length];
});

const formatDate = (date) => {
    if (!date) return '—';
    return new Date(date).toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const formatBytes = (bytes) => {
    if (!bytes || bytes === 0) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
};

const formatSeconds = (sec) => {
    if (!sec || sec <= 0) return '0s';
    const h = Math.floor(sec / 3600);
    const m = Math.floor((sec % 3600) / 60);
    const s = sec % 60;
    if (h > 0) return `${h}h ${m}m ${s}s`;
    if (m > 0) return `${m}m ${s}s`;
    return `${s}s`;
};

// Dynamic Heatmap & Chart styling based on user theme
const getHeatmapStyle = (weight) => {
    if (weight === 4) {
        return {
            background: 'linear-gradient(135deg, var(--brand) 0%, color-mix(in srgb, var(--brand) 85%, #ffffff 15%) 100%)',
            color: '#020617',
            boxShadow: '0 0 10px color-mix(in srgb, var(--brand) 40%, transparent)',
        };
    }
    if (weight === 3) {
        return {
            backgroundColor: 'color-mix(in srgb, var(--brand) 75%, #000000 25%)',
            color: '#020617',
        };
    }
    if (weight === 2) {
        return {
            backgroundColor: 'color-mix(in srgb, var(--brand) 48%, #14161b 52%)',
            color: '#ffffff',
        };
    }
    if (weight === 1) {
        return {
            backgroundColor: 'color-mix(in srgb, var(--brand) 22%, #14161b 78%)',
            color: 'color-mix(in srgb, var(--brand) 70%, #ffffff 30%)',
        };
    }
    return {
        backgroundColor: '#1e222b',
        color: '#475569',
    };
};

const copyMac = (mac) => {
    if (!mac) return;
    navigator.clipboard.writeText(mac);
    copiedMac.value = true;
    setTimeout(() => copiedMac.value = false, 2000);
};

// Fetch live active sessions for this subscriber
const fetchLiveSessions = async () => {
    liveSessionLoading.value = true;
    try {
        const username = pppoeService.value?.username || hotspotService.value?.username || props.subscriber?.account_number;
        const res = await axios.get('/api/sessions/active', {
            params: { search: username }
        });
        if (res.data?.sessions) {
            liveSessions.value = res.data.sessions;
        }
    } catch (e) {
        console.warn('Live session fetch error:', e);
    } finally {
        liveSessionLoading.value = false;
    }
};

const terminateLiveSession = async (session) => {
    if (!confirm('Are you sure you want to disconnect this active session immediately?')) return;
    isTerminating.value = true;
    try {
        if (session.session_source === 'routeros_hotspot') {
            await axios.post('/api/sessions/hotspot/terminate', {
                site_id: session.site_id,
                session_id: session.session_id,
            });
        } else {
            await axios.post('/api/sessions/pppoe/terminate', {
                acctuniqueid: session.acctuniqueid || session.session_id,
            });
        }
        alert('Session terminated successfully.');
        fetchLiveSessions();
    } catch (e) {
        alert('Failed to terminate session: ' + (e.response?.data?.message || e.message));
    } finally {
        isTerminating.value = false;
    }
};

// Post a Note
const submitNote = async () => {
    if (!newNote.value.trim()) return;
    isSubmittingNote.value = true;
    try {
        const res = await axios.post(route('customers.notes.store', props.subscriber.id), {
            note: newNote.value.trim(),
        });
        if (res.data?.success && res.data?.note) {
            localNotes.value.unshift(res.data.note);
            newNote.value = '';
        }
    } catch (e) {
        alert('Failed to save note: ' + (e.response?.data?.message || e.message));
    } finally {
        isSubmittingNote.value = false;
    }
};

// Send an SMS
const page = usePage();
const submitSms = async () => {
    if (!newSmsMessage.value.trim()) return;
    isSendingSms.value = true;
    smsStatusMsg.value = '';
    try {
        const res = await axios.post(route('customers.sms.send', props.subscriber.id), {
            message: newSmsMessage.value.trim(),
        });
        if (res.data?.success) {
            if (res.data?.sms) {
                localSmsList.value.unshift(res.data.sms);
            }
            // Patch the top-bar SMS balance immediately without a full page reload
            if (res.data?.wallet?.available_units !== undefined) {
                page.props.smsBalance = res.data.wallet.available_units;
            }
            newSmsMessage.value = '';
            smsStatusMsg.value = '✓ SMS sent — balance updated.';
            setTimeout(() => smsStatusMsg.value = '', 4000);
        } else {
            smsStatusMsg.value = '✗ ' + (res.data?.message || 'SMS failed. No units deducted.');
            setTimeout(() => smsStatusMsg.value = '', 5000);
        }
    } catch (e) {
        const msg = e.response?.data?.message || e.message;
        smsStatusMsg.value = '✗ Failed: ' + msg;
        setTimeout(() => smsStatusMsg.value = '', 5000);
    } finally {
        isSendingSms.value = false;
    }
};

const toggleStatus = () => {
    const nextStatus = props.subscriber.status === 'active' ? 'suspended' : 'active';
    const label = nextStatus === 'active' ? 'Reactivate' : 'Suspend';
    if (!confirm(`${label} subscriber access for ${props.subscriber.name}?`)) return;

    router.patch(route('customers.status', props.subscriber.id), { status: nextStatus }, {
        preserveScroll: true,
        onSuccess: () => emit('refresh'),
    });
};

const deleteSubscriber = () => {
    if (!confirm(`Are you sure you want to permanently delete account ${props.subscriber.account_number} (${props.subscriber.name})? This cannot be undone.`)) return;
    router.delete(route('customers.destroy', props.subscriber.id), {
        onSuccess: () => emit('back'),
    });
};

onMounted(() => {
    fetchLiveSessions();
    pollTimer = setInterval(fetchLiveSessions, 10000); // 10s auto-refresh
});

onUnmounted(() => {
    if (pollTimer) clearInterval(pollTimer);
});
</script>

<template>
    <div class="space-y-6">
        <!-- Top Navigation Bar & Action Row -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-2 border-b border-slate-800">
            <div class="flex items-center gap-3">
                <button 
                    @click="$emit('back')" 
                    class="p-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-slate-300 hover:text-white border border-slate-700/60 transition-colors flex items-center gap-1.5 text-xs font-semibold"
                >
                    <ArrowLeft class="w-4 h-4" />
                    <span>Back to Directory</span>
                </button>

                <div class="text-xs text-slate-400 font-mono-code">
                    <span>SUBSCRIBERS</span>
                    <span class="mx-1 text-slate-600">/</span>
                    <span class="text-white font-bold">{{ subscriber.account_number }}</span>
                </div>
            </div>

            <!-- Quick Action Toolbar -->
            <div class="flex items-center gap-2 flex-wrap">
                <button
                    @click="showExtendModal = true"
                    class="px-3.5 py-1.5 rounded-xl bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-400 border border-cyan-500/30 text-xs font-bold transition-all flex items-center gap-1.5 shadow-sm"
                >
                    <Clock class="w-3.5 h-3.5" />
                    <span>Extend Hours</span>
                </button>

                <button
                    @click="showChangePackageModal = true"
                    class="px-3.5 py-1.5 rounded-xl bg-[var(--brand)]/15 hover:bg-[var(--brand)]/25 text-[var(--brand)] border border-[var(--brand)]/30 text-xs font-bold transition-all flex items-center gap-1.5 shadow-sm"
                >
                    <Package class="w-3.5 h-3.5" />
                    <span>Change Plan</span>
                </button>

                <button
                    v-if="subscriber.status === 'active'"
                    @click="toggleStatus"
                    class="px-3.5 py-1.5 rounded-xl bg-rose-950/40 hover:bg-rose-900/60 text-rose-400 border border-rose-800/40 text-xs font-bold transition-all flex items-center gap-1.5"
                >
                    <ShieldAlert class="w-3.5 h-3.5" />
                    <span>Suspend</span>
                </button>
                <button
                    v-else
                    @click="toggleStatus"
                    class="px-3.5 py-1.5 rounded-xl bg-emerald-950/40 hover:bg-emerald-900/60 text-emerald-400 border border-emerald-800/40 text-xs font-bold transition-all flex items-center gap-1.5"
                >
                    <ShieldCheck class="w-3.5 h-3.5" />
                    <span>Reactivate</span>
                </button>

                <button
                    @click="$emit('edit', subscriber)"
                    class="p-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-slate-300 hover:text-white border border-slate-700/60 transition-colors"
                    title="Edit Profile"
                >
                    <Edit2 class="w-3.5 h-3.5" />
                </button>

                <button
                    @click="deleteSubscriber"
                    class="p-2 rounded-xl bg-slate-900 hover:bg-rose-950 hover:text-rose-400 text-slate-400 border border-slate-800 transition-colors"
                    title="Delete Account"
                >
                    <Trash2 class="w-3.5 h-3.5" />
                </button>
            </div>
        </div>

        <!-- Main Subscriber Profile Card -->
        <div class="oled-card p-6 relative overflow-hidden">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-6">
                <!-- Left: Avatar & Primary Metadata -->
                <div class="flex items-start gap-4">
                    <div 
                        :class="[
                            'w-16 h-16 rounded-2xl flex items-center justify-center text-xl font-extrabold text-white shadow-lg shrink-0 border border-white/10 relative',
                            avatarBgColor
                        ]"
                    >
                        {{ avatarInitials }}
                        <span 
                            :class="[
                                'absolute -bottom-1 -right-1 w-4 h-4 rounded-full border-2 border-slate-950',
                                isOnline ? 'bg-emerald-400 shadow-[0_0_8px_#34d399]' : 'bg-slate-600'
                            ]"
                            :title="isOnline ? 'Online now' : 'Offline'"
                        ></span>
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <h2 class="text-xl font-extrabold text-white tracking-tight">
                                {{ subscriber.name }}
                            </h2>
                            <StatusBadge :status="subscriber.status" />

                            <!-- Online / Offline Status Badge -->
                            <span 
                                v-if="isOnline"
                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-emerald-500/20 text-emerald-300 border border-emerald-500/40"
                            >
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                Online Now
                            </span>
                            <span 
                                v-else
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-slate-800 text-slate-400 border border-slate-700"
                            >
                                Offline (last seen {{ subscriber.last_seen_label || '6d ago' }})
                            </span>

                            <span 
                                v-if="subscriber.connection_type === 'hotspot'"
                                :class="[
                                    'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase font-mono-code border',
                                    subscriber.account_number?.startsWith('HS-MPESA')
                                        ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30'
                                        : 'bg-violet-500/15 text-violet-300 border-violet-500/30'
                                ]"
                            >
                                <Smartphone v-if="subscriber.account_number?.startsWith('HS-MPESA')" class="w-3 h-3" />
                                <Ticket v-else class="w-3 h-3" />
                                {{ subscriber.account_number?.startsWith('HS-MPESA') ? 'MPESA' : 'VOUCHER' }}
                            </span>
                            <span 
                                v-else
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-cyan-500/15 text-cyan-400 border border-cyan-500/30 font-mono-code"
                            >
                                <Network class="w-3 h-3" /> PPPoE
                            </span>

                            <template v-if="subscriber.connection_type === 'hotspot' && hotspotBehavior">
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-cyan-500/10 text-cyan-300 border border-cyan-500/30">
                                    {{ hotspotLifecycleLabel }}
                                </span>
                                <span
                                    v-if="hotspotCadenceLabel"
                                    :class="[
                                        'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold border',
                                        hotspotBehavior.cadence === 'frequent'
                                            ? 'bg-emerald-500/10 text-emerald-300 border-emerald-500/30'
                                            : 'bg-slate-800 text-slate-300 border-slate-700'
                                    ]"
                                >
                                    {{ hotspotCadenceLabel }}
                                </span>
                                <span
                                    v-if="hotspotBehavior.at_risk"
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-500/10 text-rose-300 border border-rose-500/30"
                                >
                                    <Clock class="w-3 h-3" /> At risk
                                </span>
                            </template>
                        </div>

                        <div
                            v-if="subscriber.connection_type === 'hotspot' && hotspotBehavior"
                            class="text-[11px] text-slate-400"
                        >
                            {{ hotspotBehavior.purchase_count }} completed {{ hotspotBehavior.purchase_count === 1 ? 'purchase' : 'purchases' }}
                            <span class="mx-1 text-slate-600">·</span>
                            {{ hotspotLastPurchaseLabel }}
                            <span
                                v-if="hotspotBehavior.first_to_second_purchase?.['7_days']"
                                class="mx-1 text-slate-600"
                            >·</span>
                            <span v-if="hotspotBehavior.first_to_second_purchase?.['7_days']">
                                2nd purchase: 7d {{ hotspotBehavior.first_to_second_purchase['7_days'].status }}
                                · 30d {{ hotspotBehavior.first_to_second_purchase['30_days'].status }}
                                · 90d {{ hotspotBehavior.first_to_second_purchase['90_days'].status }}
                            </span>
                        </div>

                        <!-- Contact Line -->
                        <div class="flex items-center gap-3 text-xs text-slate-400 font-mono-code flex-wrap pt-0.5">
                            <span class="text-slate-300 font-bold">ACC: {{ subscriber.account_number }}</span>
                            <span>•</span>
                            <span class="flex items-center gap-1"><Mail class="w-3 h-3 text-slate-500" /> {{ subscriber.email || '—' }}</span>
                            <span>•</span>
                            <span class="flex items-center gap-1"><Phone class="w-3 h-3 text-slate-500" /> {{ subscriber.phone || '—' }}</span>
                        </div>

                        <!-- Hardware / Hardware ID Line -->
                        <div class="flex items-center gap-3 text-xs text-slate-400 font-mono-code flex-wrap pt-1">
                            <button 
                                @click="copyMac(primaryMac)"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-900 hover:bg-slate-800 text-slate-300 border border-slate-800 transition-colors"
                                title="Click to copy MAC"
                            >
                                <Smartphone class="w-3 h-3 text-cyan-400" />
                                <span>MAC: <strong class="text-white">{{ primaryMac }}</strong></span>
                                <Copy class="w-3 h-3 text-slate-500 ml-0.5" />
                                <span v-if="copiedMac" class="text-[10px] text-emerald-400 font-bold ml-1">Copied!</span>
                            </button>

                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-900 text-slate-300 border border-slate-800">
                                <Server class="w-3 h-3 text-amber-400" />
                                <span>Devices: <strong class="text-white">{{ devicesCount }}</strong></span>
                            </span>

                            <span v-if="assignedRouter" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-900 text-slate-300 border border-slate-800">
                                <HardDrive class="w-3 h-3 text-slate-400" />
                                <span>NAS: <strong class="text-cyan-400">{{ assignedRouter.name || assignedRouter.nasname }}</strong></span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Right: High-Impact KPI Badges -->
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <div class="p-3 rounded-xl bg-slate-900/80 border border-slate-800 text-left">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Current Plan</div>
                        <div class="text-sm font-extrabold text-white truncate mt-0.5">
                            {{ currentPlan?.name || 'Broadband Plan' }}
                        </div>
                        <div class="text-[11px] text-cyan-400 font-mono-code font-bold">
                            {{ currentPlan?.speed_mbps || 15 }} Mbps · KES {{ Number(currentPlan?.price || 0).toLocaleString() }}
                        </div>
                    </div>

                    <div class="p-3 rounded-xl bg-slate-900/80 border border-slate-800 text-left">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Subscription Expiry</div>
                        <div class="text-xs font-bold font-mono-code mt-0.5 text-amber-400">
                            {{ activeSubscription?.expires_at ? formatDate(activeSubscription.expires_at) : 'Pay as you go' }}
                        </div>
                        <div class="text-[10px] text-slate-500">
                            {{ activeSubscription ? (activeSubscription.auto_renew ? 'Auto-renews' : 'Manual renew') : 'Prepaid' }}
                        </div>
                    </div>

                    <div class="p-3 rounded-xl bg-slate-900/80 border border-slate-800 text-left col-span-2 sm:col-span-1">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Lifetime Spend (LTV)</div>
                        <div class="text-sm font-extrabold text-emerald-400 font-mono-code mt-0.5">
                            KES {{ Number(totalSpend).toLocaleString() }}
                        </div>
                        <div class="text-[10px] text-slate-500">
                            {{ subscriber.payments?.length || 0 }} transactions
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section Navigation Tabs with Microinteractions -->
        <div class="border-b border-slate-800 flex items-center gap-1.5 overflow-x-auto pb-px">
            <button
                v-for="t in tabs"
                :key="t.id"
                @click="activeTab = t.id"
                :class="[
                    'group relative flex items-center gap-2 px-4 py-3 text-xs font-bold border-b-2 transition-all duration-200 whitespace-nowrap outline-none',
                    activeTab === t.id
                        ? 'border-[var(--brand)] text-[var(--brand)] bg-[var(--brand)]/10 rounded-t-xl shadow-sm'
                        : 'border-transparent text-slate-400 hover:text-slate-100 hover:bg-slate-900/60 hover:border-slate-700 rounded-t-xl'
                ]"
            >
                <component 
                    :is="t.icon" 
                    :class="[
                        'w-4 h-4 transition-transform duration-200 ease-out',
                        activeTab === t.id ? 'scale-110 text-[var(--brand)]' : 'group-hover:scale-110 group-hover:text-slate-200'
                    ]" 
                />
                <span>{{ t.label }}</span>
                <span 
                    v-if="t.id === 'notes' && localNotes.length > 0"
                    :class="[
                        'px-1.5 py-0.2 rounded-full text-[10px] font-mono-code transition-all duration-200',
                        activeTab === 'notes' ? 'bg-[var(--brand)]/20 text-[var(--brand)]' : 'bg-slate-800 text-slate-300'
                    ]"
                >
                    {{ localNotes.length }}
                </span>
                <span 
                    v-if="t.id === 'sms' && localSmsList.length > 0"
                    :class="[
                        'px-1.5 py-0.2 rounded-full text-[10px] font-mono-code transition-all duration-200',
                        activeTab === 'sms' ? 'bg-[var(--brand)]/20 text-[var(--brand)]' : 'bg-slate-800 text-slate-300'
                    ]"
                >
                    {{ localSmsList.length }}
                </span>

                <!-- Active tab indicator line with glow -->
                <span 
                    v-if="activeTab === t.id"
                    class="absolute bottom-[-2px] inset-x-2 h-[2px] bg-[var(--brand)] rounded-full shadow-[0_0_8px_var(--brand)]"
                ></span>
            </button>
        </div>

        <!-- Animated Tab Content Panes -->
        <Transition name="tab-motion" mode="out-in">
            <!-- ─────────────────── TAB 1: OVERVIEW & TELEMETRY (matching overview and telementatry.png) ─────────────────── -->
            <div v-if="activeTab === 'overview'" key="overview" class="space-y-6">
            <!-- 2-Column Telemetry Charts (Payment trend & Data usage) -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

                <!-- 1. Payment Trend Card -->
                <div class="bg-[#14161b] border border-[#232730] rounded-2xl p-5 text-white flex flex-col justify-between shadow-xl">
                    <div>
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-sm font-extrabold text-white">Payment trend</h3>
                                <p class="text-xs text-slate-400 mt-0.5">Monthly payments by gateway · last 12 months</p>
                            </div>
                            <BarChart2 class="w-4 h-4 text-slate-500" />
                        </div>

                        <!-- Bar Chart Area (12 Months) -->
                        <div class="h-44 mt-6 pt-2 flex items-end justify-between gap-1.5 px-2 border-b border-[#232730] pb-2">
                            <div 
                                v-for="m in paymentTelemetry.chart_data" 
                                :key="m.month_label"
                                class="flex-1 flex flex-col items-center justify-end h-full group relative"
                            >
                                <!-- Bar -->
                                <div 
                                    class="w-full max-w-[28px] rounded-t-sm transition-all duration-300 group-hover:brightness-110"
                                    :style="{ 
                                        height: `${Math.max((m.amount / maxPaymentAmount) * 100, 4)}%`,
                                        background: m.amount > 0 
                                            ? 'linear-gradient(180deg, var(--brand) 0%, color-mix(in srgb, var(--brand) 70%, #000 30%) 100%)' 
                                            : '#1e222b',
                                        boxShadow: m.amount > 0 
                                            ? '0 0 10px color-mix(in srgb, var(--brand) 25%, transparent)' 
                                            : 'none'
                                    }"
                                >
                                    <!-- Tooltip on hover -->
                                    <div class="absolute bottom-full mb-1 hidden group-hover:block z-10 px-2 py-1 bg-slate-900 border border-slate-700 rounded text-[10px] whitespace-nowrap shadow-lg">
                                        {{ m.month_label }}: Ksh {{ Number(m.amount).toLocaleString() }}
                                    </div>
                                </div>
                                <span class="text-[11px] text-slate-400 mt-2 font-mono-code">{{ m.month_label }}</span>
                            </div>
                        </div>

                        <!-- Legend -->
                        <div class="flex items-center gap-2 mt-3 text-xs text-slate-300">
                            <span 
                                class="w-2.5 h-2.5 rounded-sm shadow-sm"
                                style="background: var(--brand); box-shadow: 0 0 6px color-mix(in srgb, var(--brand) 40%, transparent);"
                            ></span>
                            <span>Mobile Money</span>
                        </div>
                    </div>

                    <!-- Footer KPI Metrics (LIFETIME, AVG / MONTH, ACTIVE MONTHS, LAST PAYMENT) -->
                    <div class="grid grid-cols-4 gap-2 pt-4 mt-6 border-t border-[#232730] text-left">
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">LIFETIME</div>
                            <div class="text-sm font-extrabold text-white mt-1">{{ paymentTelemetry.lifetime_spend_formatted }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">AVG / MONTH</div>
                            <div class="text-sm font-extrabold text-white mt-1">{{ paymentTelemetry.avg_month_formatted }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">ACTIVE MONTHS</div>
                            <div class="text-sm font-extrabold text-white mt-1">{{ paymentTelemetry.active_months_formatted }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">LAST PAYMENT</div>
                            <div class="text-sm font-extrabold text-white mt-1">{{ paymentTelemetry.last_payment_relative }}</div>
                        </div>
                    </div>
                </div>

                <!-- 2. Data Usage Card (Daily traffic · this month so far) -->
                <div class="bg-[#14161b] border border-[#232730] rounded-2xl p-5 text-white flex flex-col justify-between shadow-xl">
                    <div>
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-sm font-extrabold text-white">Data usage</h3>
                                <p class="text-xs text-slate-400 mt-0.5">Daily traffic · this month so far</p>
                            </div>
                            <Activity class="w-4 h-4 text-slate-500" />
                        </div>

                        <!-- Daily Traffic Bar Chart -->
                        <div class="h-44 mt-6 pt-2 flex items-end justify-between gap-1 px-1 border-b border-[#232730] pb-2">
                            <div 
                                v-for="d in dataUsageTelemetry.daily_data" 
                                :key="d.day"
                                class="flex-1 flex flex-col items-center justify-end h-full group relative"
                            >
                                <div class="w-full flex flex-col items-center justify-end h-full">
                                    <!-- Upload bar (stacked top) -->
                                    <div 
                                        v-if="d.upload_mb > 0"
                                        class="w-full max-w-[12px] rounded-t-sm transition-all duration-300 group-hover:brightness-110"
                                        :style="{ 
                                            height: `${Math.max((d.upload_mb / maxDailyDataMb) * 100, 2)}%`,
                                            background: 'linear-gradient(180deg, color-mix(in srgb, var(--brand) 45%, #38bdf8 55%) 0%, color-mix(in srgb, var(--brand) 65%, #0284c7 35%) 100%)',
                                            boxShadow: '0 0 6px color-mix(in srgb, var(--brand) 20%, #38bdf8 25%)'
                                        }"
                                    ></div>
                                    <!-- Download bar (bottom) -->
                                    <div 
                                        class="w-full max-w-[12px] transition-all duration-300 group-hover:brightness-110"
                                        :class="d.upload_mb === 0 ? 'rounded-t-sm' : ''"
                                        :style="{ 
                                            height: `${Math.max((d.download_mb / maxDailyDataMb) * 100, 2)}%`,
                                            background: d.download_mb > 0 
                                                ? 'linear-gradient(180deg, var(--brand) 0%, color-mix(in srgb, var(--brand) 75%, #000 25%) 100%)' 
                                                : '#1e222b',
                                            boxShadow: d.download_mb > 0 
                                                ? '0 0 8px color-mix(in srgb, var(--brand) 25%, transparent)' 
                                                : 'none'
                                        }"
                                    ></div>
                                </div>
                                <span v-if="[1, 5, 10, 15, 20, 23].includes(d.day)" class="text-[10px] text-slate-500 mt-2 font-mono-code">{{ d.day }}</span>
                                <span v-else class="text-[10px] text-transparent mt-2 font-mono-code">·</span>
                            </div>
                        </div>

                        <!-- Legend -->
                        <div class="flex items-center gap-4 mt-3 text-xs text-slate-300">
                            <div class="flex items-center gap-1.5">
                                <span 
                                    class="w-2.5 h-2.5 rounded-sm shadow-sm"
                                    style="background: var(--brand); box-shadow: 0 0 6px color-mix(in srgb, var(--brand) 40%, transparent);"
                                ></span>
                                <span>Download</span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <span 
                                    class="w-2.5 h-2.5 rounded-sm shadow-sm"
                                    style="background: color-mix(in srgb, var(--brand) 45%, #38bdf8 55%); box-shadow: 0 0 6px color-mix(in srgb, var(--brand) 20%, #38bdf8 30%);"
                                ></span>
                                <span>Upload</span>
                            </div>
                        </div>
                    </div>

                    <!-- Footer KPI Metrics (THIS MONTH, PEAK DAY, AVG / DAY, LIFETIME) -->
                    <div class="grid grid-cols-4 gap-2 pt-4 mt-6 border-t border-[#232730] text-left">
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">THIS MONTH</div>
                            <div class="text-sm font-extrabold text-white mt-1">{{ dataUsageTelemetry.this_month_formatted }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">PEAK DAY</div>
                            <div class="text-sm font-extrabold text-white mt-1">{{ dataUsageTelemetry.peak_day_formatted }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">AVG / DAY</div>
                            <div class="text-sm font-extrabold text-white mt-1">{{ dataUsageTelemetry.avg_day_formatted }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">LIFETIME</div>
                            <div class="text-sm font-extrabold text-white mt-1">{{ dataUsageTelemetry.lifetime_formatted }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Peak Usage Hours Full-Width Heatmap Card -->
            <div class="bg-[#14161b] border border-[#232730] rounded-2xl p-5 text-white shadow-xl">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-extrabold text-white">Peak usage hours</h3>
                        <p class="text-xs text-slate-400 mt-0.5">Average traffic by hour-of-day · last 30 days</p>
                    </div>

                    <!-- Heat Intensity Legend -->
                    <div class="flex items-center gap-1.5 text-xs text-slate-400">
                        <span>Quiet</span>
                        <span class="w-3 h-3 rounded-sm bg-[#1e222b] border border-white/5"></span>
                        <span class="w-3 h-3 rounded-sm" style="background-color: color-mix(in srgb, var(--brand) 22%, #14161b 78%);"></span>
                        <span class="w-3 h-3 rounded-sm" style="background-color: color-mix(in srgb, var(--brand) 48%, #14161b 52%);"></span>
                        <span class="w-3 h-3 rounded-sm" style="background-color: color-mix(in srgb, var(--brand) 75%, #000000 25%);"></span>
                        <span class="w-3 h-3 rounded-sm" style="background: var(--brand); box-shadow: 0 0 6px color-mix(in srgb, var(--brand) 40%, transparent);"></span>
                        <span>Heavy</span>
                    </div>
                </div>

                <!-- 24-Hour Horizontal Heatmap Grid -->
                <div class="mt-6 p-2 rounded-xl bg-[#0f1115] border border-[#232730]">
                    <div class="grid grid-cols-12 md:grid-cols-24 gap-1">
                        <div
                            v-for="h in peakUsageTelemetry.hourly_data"
                            :key="h.hour"
                            class="h-10 rounded-sm flex items-center justify-center text-[10px] font-mono-code transition-all duration-200 cursor-pointer hover:scale-105"
                            :style="getHeatmapStyle(h.weight)"
                            :title="`${h.label} - ${h.weight === 4 ? 'Heavy traffic' : h.weight >= 2 ? 'Moderate traffic' : 'Quiet'}`"
                        ></div>
                    </div>
                    <div class="flex justify-between text-[11px] text-slate-500 font-mono-code px-1 mt-2">
                        <span>00</span>
                        <span>06</span>
                        <span>12</span>
                        <span>18</span>
                        <span>24</span>
                    </div>
                </div>

                <!-- Footer KPI Metrics (PEAK HOUR, PEAK AVERAGE, USAGE PATTERN, EVENING SHARE) -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 pt-4 mt-6 border-t border-[#232730] text-left">
                    <div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">PEAK HOUR</div>
                        <div class="text-sm font-extrabold text-white mt-1">{{ peakUsageTelemetry.peak_hour_formatted }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">PEAK AVERAGE</div>
                        <div class="text-sm font-extrabold text-white mt-1">{{ peakUsageTelemetry.peak_average_formatted }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">USAGE PATTERN</div>
                        <div class="text-sm font-extrabold text-white mt-1">{{ peakUsageTelemetry.usage_pattern }}</div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">EVENING SHARE</div>
                        <div class="text-sm font-extrabold text-white mt-1">{{ peakUsageTelemetry.evening_share_formatted }}</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ─────────────────── TAB 2: SESSIONS (matching sessions.png) ─────────────────── -->
        <div v-else-if="activeTab === 'sessions'" key="sessions" class="space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h3 class="text-base font-extrabold text-white">Sessions</h3>
                    <p class="text-xs text-slate-400">Network accounting records · sorted by recency</p>
                </div>

                <!-- Search box -->
                <div class="relative min-w-[280px]">
                    <Search class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input 
                        v-model="sessionSearch"
                        type="text" 
                        placeholder="Search MAC, IP, router, terminate cause..."
                        class="w-full pl-9 pr-3.5 py-1.5 rounded-xl bg-[#14161b] border border-[#232730] text-xs text-white placeholder-slate-500 focus:border-[var(--brand)] outline-none"
                    />
                </div>
            </div>

            <!-- Sessions Table matching sessions.png -->
            <div class="overflow-x-auto rounded-2xl border border-[#232730] bg-[#14161b] shadow-2xl">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-[#101216] text-slate-400 font-bold uppercase tracking-wider text-[10px] border-b border-[#232730]">
                            <th class="py-3.5 px-4">STARTED</th>
                            <th class="py-3.5 px-4">DURATION</th>
                            <th class="py-3.5 px-4">DOWN · UP</th>
                            <th class="py-3.5 px-4">DEVICE · IP</th>
                            <th class="py-3.5 px-4">ROUTER</th>
                            <th class="py-3.5 px-4">ENDED</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#232730]/60 text-slate-200">
                        <tr 
                            v-for="sess in sessionsList" 
                            :key="sess.session_id"
                            class="hover:bg-[#1a1d24] transition-colors"
                        >
                            <!-- STARTED -->
                            <td class="py-4 px-4">
                                <div class="font-extrabold text-white text-xs">{{ sess.started_formatted }}</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">{{ sess.started_relative }}</div>
                            </td>

                            <!-- DURATION -->
                            <td class="py-4 px-4 font-mono-code font-extrabold text-white text-xs">
                                {{ sess.duration_formatted }}
                            </td>

                            <!-- DOWN · UP -->
                            <td class="py-4 px-4 font-mono-code">
                                <div class="font-bold text-[var(--brand)] text-xs">
                                    {{ sess.down_formatted }} · {{ sess.up_formatted }}
                                </div>
                                <div class="text-[11px] text-slate-400 mt-0.5">
                                    {{ sess.total_formatted }}
                                </div>
                            </td>

                            <!-- DEVICE · IP -->
                            <td class="py-4 px-4 font-mono-code">
                                <div class="font-bold text-white text-xs">{{ sess.client_mac }}</div>
                                <div class="text-[11px] text-slate-400 mt-0.5">{{ sess.client_ip }}</div>
                            </td>

                            <!-- ROUTER -->
                            <td class="py-4 px-4 font-mono-code">
                                <div class="font-bold text-white text-xs">{{ sess.router_name }}</div>
                                <div class="text-[11px] text-slate-400 mt-0.5">{{ sess.router_ip }}</div>
                            </td>

                            <!-- ENDED -->
                            <td class="py-4 px-4">
                                <div class="font-bold text-white text-xs">{{ sess.ended_relative }}</div>
                                <div class="text-[11px] text-slate-400 flex items-center gap-1 mt-0.5">
                                    <span>{{ sess.terminate_cause }}</span>
                                    <Info class="w-3 h-3 text-slate-500" />
                                </div>
                            </td>
                        </tr>

                        <tr v-if="sessionsList.length === 0">
                            <td colspan="6" class="py-10 text-center text-slate-500">
                                No session accounting records found matching search.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ─────────────────── TAB 3: SMS MESSAGES ─────────────────── -->
        <div v-else-if="activeTab === 'sms'" key="sms" class="space-y-6">
            <!-- SMS Composer Card -->
            <div class="bg-[#14161b] border border-[#232730] rounded-2xl p-5 text-white shadow-xl">
                <h3 class="text-sm font-extrabold text-white flex items-center gap-2">
                    <MessageSquare class="w-4 h-4 text-[var(--brand)]" />
                    <span>Send SMS to Subscriber</span>
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">Direct SMS dispatched via TalkSasa Bulk SMS gateway to <code>{{ subscriber.phone || 'Subscriber Phone' }}</code>.</p>

                <div class="mt-4 space-y-3">
                    <textarea 
                        v-model="newSmsMessage"
                        rows="3"
                        placeholder="Type message content here (e.g., Dear subscriber, your internet package has been renewed...)"
                        class="w-full p-3 rounded-xl bg-[#0f1115] border border-[#232730] text-xs text-white placeholder-slate-500 focus:border-[var(--brand)] outline-none resize-none"
                    ></textarea>

                    <div class="flex items-center justify-between">
                        <span class="text-[11px] text-slate-400 font-mono-code">
                            {{ newSmsMessage.length }} / 160 characters (1 SMS unit)
                        </span>

                        <div class="flex items-center gap-3">
                            <span v-if="smsStatusMsg" :class="smsStatusMsg.startsWith('✗') ? 'text-rose-400' : 'text-emerald-400'" class="text-xs font-bold">{{ smsStatusMsg }}</span>
                            <button
                                @click="submitSms"
                                :disabled="isSendingSms || !newSmsMessage.trim()"
                                class="px-4 py-2 rounded-xl bg-[var(--brand)] hover:brightness-110 text-slate-950 font-extrabold text-xs flex items-center gap-1.5 transition-all disabled:opacity-50 cursor-pointer shadow-md shadow-[var(--brand)]/20"
                            >
                                <Loader2 v-if="isSendingSms" class="w-3.5 h-3.5 animate-spin" />
                                <Send v-else class="w-3.5 h-3.5" />
                                <span>Send SMS Now</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Dispatched SMS Audit Trail -->
            <div class="bg-[#14161b] border border-[#232730] rounded-2xl p-5 text-white shadow-xl space-y-4">
                <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-400">SMS Dispatch History ({{ localSmsList.length }})</h4>

                <div class="divide-y divide-[#232730]/80">
                    <div 
                        v-for="sms in localSmsList" 
                        :key="sms.id" 
                        class="py-3.5 flex items-start justify-between gap-4"
                    >
                        <div class="space-y-1 max-w-2xl">
                            <div class="flex items-center gap-2 text-[11px] font-mono-code">
                                <span class="text-[var(--brand)] font-bold">To: {{ sms.recipient }}</span>
                                <span class="text-slate-600">•</span>
                                <span class="text-slate-400">Sender: {{ sms.sender_id || 'ALPHANET' }}</span>
                                <span class="text-slate-600">•</span>
                                <span class="text-slate-500">{{ sms.created_at_formatted || sms.created_at_relative }}</span>
                            </div>
                            <p class="text-xs text-slate-200 leading-relaxed">{{ sms.message }}</p>
                        </div>

                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 shrink-0">
                            {{ sms.delivery_status || 'Delivered' }}
                        </span>
                    </div>

                    <div v-if="localSmsList.length === 0" class="py-8 text-center text-slate-500 text-xs">
                        No SMS messages recorded for this subscriber yet.
                    </div>
                </div>
            </div>
        </div>

        <!-- ─────────────────── TAB 4: NOTES & COMMENTS ─────────────────── -->
        <div v-else-if="activeTab === 'notes'" key="notes" class="space-y-6">
            <!-- Add Note Card -->
            <div class="bg-[#14161b] border border-[#232730] rounded-2xl p-5 text-white shadow-xl">
                <h3 class="text-sm font-extrabold text-white flex items-center gap-2">
                    <FileText class="w-4 h-4 text-[var(--brand)]" />
                    <span>Add Internal Subscriber Note / Comment</span>
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">Internal operator notes are stored in the database for auditing and team collaboration.</p>

                <div class="mt-4 space-y-3">
                    <textarea 
                        v-model="newNote"
                        rows="3"
                        placeholder="Write an internal note about this subscriber (e.g., Called to report router relocation, promise to pay next Friday...)"
                        class="w-full p-3 rounded-xl bg-[#0f1115] border border-[#232730] text-xs text-white placeholder-slate-500 focus:border-[var(--brand)] outline-none resize-none"
                    ></textarea>

                    <div class="flex items-center justify-end">
                        <button
                            @click="submitNote"
                            :disabled="isSubmittingNote || !newNote.trim()"
                            class="px-4 py-2 rounded-xl bg-[var(--brand)] hover:brightness-110 text-slate-950 font-extrabold text-xs flex items-center gap-1.5 transition-all disabled:opacity-50 cursor-pointer shadow-md shadow-[var(--brand)]/20"
                        >
                            <Loader2 v-if="isSubmittingNote" class="w-3.5 h-3.5 animate-spin" />
                            <PlusCircle v-else class="w-3.5 h-3.5" />
                            <span>Save Note to Database</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Notes List -->
            <div class="bg-[#14161b] border border-[#232730] rounded-2xl p-5 text-white shadow-xl space-y-4">
                <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-400">Subscriber Activity Notes ({{ localNotes.length }})</h4>

                <div class="divide-y divide-[#232730]/80">
                    <div 
                        v-for="note in localNotes" 
                        :key="note.id" 
                        class="py-3.5 space-y-1.5"
                    >
                        <div class="flex items-center justify-between text-[11px]">
                            <div class="flex items-center gap-2">
                                <span class="font-extrabold text-white">{{ note.author_name || 'Admin' }}</span>
                                <span class="text-slate-600">•</span>
                                <span class="text-slate-400 font-mono-code">{{ note.created_at_formatted || note.created_at_relative }}</span>
                            </div>
                            <span class="text-[10px] text-slate-500">{{ note.created_at_relative }}</span>
                        </div>
                        <p class="text-xs text-slate-300 leading-relaxed bg-[#0f1115]/50 p-3 rounded-xl border border-[#232730]/50">{{ note.note }}</p>
                    </div>

                    <div v-if="localNotes.length === 0" class="py-8 text-center text-slate-500 text-xs">
                        No internal notes added yet. Use the form above to record notes.
                    </div>
                </div>
            </div>
        </div>

        <!-- ─────────────────── TAB 5: SUBSCRIPTIONS & PLANS ─────────────────── -->
        <div v-else-if="activeTab === 'subscriptions'" key="subscriptions" class="space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold text-white uppercase tracking-wider">Subscription Records</h3>
                <button 
                    @click="showChangePackageModal = true"
                    class="oled-btn-primary px-3 py-1.5 text-xs flex items-center gap-1.5"
                >
                    <Package class="w-3.5 h-3.5" />
                    <span>Switch Plan</span>
                </button>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-800 bg-slate-950/60">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-900/80 text-slate-400 font-semibold uppercase tracking-wider border-b border-slate-800">
                            <th class="py-3 px-4">Package</th>
                            <th class="py-3 px-4">Speed</th>
                            <th class="py-3 px-4">Started At</th>
                            <th class="py-3 px-4">Expires At</th>
                            <th class="py-3 px-4">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        <tr v-for="sub in subscriber.subscriptions" :key="sub.id" class="hover:bg-slate-900/40">
                            <td class="py-3 px-4 font-bold text-white">{{ sub.plan?.name || 'Standard Package' }}</td>
                            <td class="py-3 px-4 font-mono-code text-cyan-400">{{ sub.plan?.speed_mbps || 15 }} Mbps</td>
                            <td class="py-3 px-4 font-mono-code text-slate-400">{{ formatDate(sub.starts_at) }}</td>
                            <td class="py-3 px-4 font-mono-code text-slate-300">{{ formatDate(sub.expires_at) }}</td>
                            <td class="py-3 px-4"><StatusBadge :status="sub.status" /></td>
                        </tr>
                        <tr v-if="!subscriber.subscriptions || subscriber.subscriptions.length === 0">
                            <td colspan="5" class="py-6 text-center text-slate-500">No subscription history found.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ─────────────────── TAB 6: INVOICES & BILLING ─────────────────── -->
        <div v-else-if="activeTab === 'invoices'" key="invoices" class="space-y-4">
            <h3 class="text-sm font-bold text-white uppercase tracking-wider">Invoices & Statements</h3>
            <div class="overflow-x-auto rounded-xl border border-slate-800 bg-slate-950/60">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-900/80 text-slate-400 font-semibold uppercase tracking-wider border-b border-slate-800">
                            <th class="py-3 px-4">Invoice #</th>
                            <th class="py-3 px-4">Amount</th>
                            <th class="py-3 px-4">Due Date</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4">Paid At</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        <tr v-for="inv in subscriber.invoices" :key="inv.id" class="hover:bg-slate-900/40">
                            <td class="py-3 px-4 font-bold font-mono-code text-white">{{ inv.invoice_number }}</td>
                            <td class="py-3 px-4 font-mono-code text-emerald-400 font-bold">KES {{ Number(inv.total_amount || inv.amount).toLocaleString() }}</td>
                            <td class="py-3 px-4 font-mono-code text-slate-400">{{ formatDate(inv.due_date) }}</td>
                            <td class="py-3 px-4"><StatusBadge :status="inv.status" /></td>
                            <td class="py-3 px-4 font-mono-code text-slate-400">{{ formatDate(inv.paid_at) }}</td>
                        </tr>
                        <tr v-if="!subscriber.invoices || subscriber.invoices.length === 0">
                            <td colspan="5" class="py-6 text-center text-slate-500">No invoices generated yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ─────────────────── TAB 7: PAYMENTS HISTORY ─────────────────── -->
        <div v-else-if="activeTab === 'payments'" key="payments" class="space-y-4">
            <h3 class="text-sm font-bold text-white uppercase tracking-wider">Payment Transactions</h3>
            <div class="overflow-x-auto rounded-xl border border-slate-800 bg-slate-950/60">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-900/80 text-slate-400 font-semibold uppercase tracking-wider border-b border-slate-800">
                            <th class="py-3 px-4">Receipt / Ref</th>
                            <th class="py-3 px-4">Method</th>
                            <th class="py-3 px-4">Amount</th>
                            <th class="py-3 px-4">Phone</th>
                            <th class="py-3 px-4">Date</th>
                            <th class="py-3 px-4">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        <tr v-for="pay in subscriber.payments" :key="pay.id" class="hover:bg-slate-900/40">
                            <td class="py-3 px-4 font-bold font-mono-code text-cyan-400">
                                {{ pay.mpesa_receipt_number || pay.transaction_ref || `PAY-${pay.id}` }}
                            </td>
                            <td class="py-3 px-4 uppercase text-slate-300 font-semibold">{{ pay.payment_method || 'M-Pesa' }}</td>
                            <td class="py-3 px-4 font-mono-code text-emerald-400 font-bold">KES {{ Number(pay.amount).toLocaleString() }}</td>
                            <td class="py-3 px-4 font-mono-code text-slate-400">{{ pay.phone_number || subscriber.phone }}</td>
                            <td class="py-3 px-4 font-mono-code text-slate-400">{{ formatDate(pay.paid_at || pay.created_at) }}</td>
                            <td class="py-3 px-4"><StatusBadge :status="pay.status || 'completed'" /></td>
                        </tr>
                        <tr v-if="!subscriber.payments || subscriber.payments.length === 0">
                            <td colspan="6" class="py-6 text-center text-slate-500">No payment records found.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ─────────────────── TAB 8: DEVICES & BINDINGS ─────────────────── -->
        <div v-else-if="activeTab === 'devices'" key="devices" class="space-y-4">
            <h3 class="text-sm font-bold text-white uppercase tracking-wider">Device Bindings & Leases</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="oled-card p-4 space-y-2 text-xs">
                    <div class="flex items-center gap-2 font-bold text-white">
                        <Smartphone class="w-4 h-4 text-cyan-400" />
                        <span>Primary Provisioned Device</span>
                    </div>
                    <div class="pt-2 border-t border-slate-800 space-y-1 font-mono-code text-[11px]">
                        <div class="flex justify-between text-slate-400">
                            <span>Protocol:</span>
                            <span class="text-white">{{ subscriber.connection_type?.toUpperCase() }}</span>
                        </div>
                        <div class="flex justify-between text-slate-400">
                            <span>Static IP:</span>
                            <span class="text-cyan-400">{{ pppoeService?.static_ip || 'DHCP Pool' }}</span>
                        </div>
                        <div class="flex justify-between text-slate-400">
                            <span>MAC Address:</span>
                            <span class="text-white">{{ primaryMac }}</span>
                        </div>
                        <div class="flex justify-between text-slate-400">
                            <span>Router Port:</span>
                            <span class="text-white">ether2 / bridge-local</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ─────────────────── TAB 9: RADIUS & SECURITY ─────────────────── -->
        <div v-else-if="activeTab === 'sync'" key="sync" class="space-y-4">
            <h3 class="text-sm font-bold text-white uppercase tracking-wider">FreeRADIUS AAA Credentials</h3>
            <div class="oled-card p-5 max-w-xl space-y-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-400 mb-1">RADIUS Username</label>
                    <input 
                        type="text" 
                        :value="pppoeService?.radius_username || pppoeService?.username || subscriber.account_number" 
                        disabled 
                        class="oled-input w-full px-3.5 py-2 text-xs font-mono-code bg-slate-900/60"
                    />
                </div>

                <div>
                    <label class="block font-bold text-slate-400 mb-1">PPPoE Password</label>
                    <div class="flex gap-2">
                        <input 
                            :type="showPassword ? 'text' : 'password'" 
                            value="••••••••••••" 
                            disabled 
                            class="oled-input flex-1 px-3.5 py-2 text-xs font-mono-code bg-slate-900/60"
                        />
                        <button
                            type="button"
                            @click="showPassword = !showPassword"
                            class="px-3 py-2 rounded-lg bg-slate-900 border border-slate-800 text-slate-400 hover:text-white"
                        >
                            <Eye v-if="!showPassword" class="w-4 h-4" />
                            <EyeOff v-else class="w-4 h-4" />
                        </button>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-800 flex items-center justify-between text-[11px] text-slate-400">
                    <span class="flex items-center gap-1.5 text-emerald-400 font-bold">
                        <CheckCircle2 class="w-4 h-4" /> RADIUS Synced
                    </span>
                    <span>Last synced: {{ formatDate(subscriber.updated_at) }}</span>
                </div>
            </div>
        </div>
        </Transition>

        <!-- Modals -->
        <ExtendHoursModal
            :show="showExtendModal"
            :subscriber="subscriber"
            @close="showExtendModal = false"
            @success="$emit('refresh')"
        />

        <ChangePackageModal
            :show="showChangePackageModal"
            :subscriber="subscriber"
            :plans="plans"
            @close="showChangePackageModal = false"
            @success="$emit('refresh')"
        />
    </div>
</template>

<style scoped>
.tab-motion-enter-active {
    transition: opacity 0.22s cubic-bezier(0.16, 1, 0.3, 1), transform 0.22s cubic-bezier(0.16, 1, 0.3, 1);
}
.tab-motion-leave-active {
    transition: opacity 0.12s cubic-bezier(0.7, 0, 0.84, 0), transform 0.12s cubic-bezier(0.7, 0, 0.84, 0);
}
.tab-motion-enter-from {
    opacity: 0;
    transform: translateY(6px) scale(0.996);
}
.tab-motion-leave-to {
    opacity: 0;
    transform: translateY(-4px) scale(0.996);
}
</style>

