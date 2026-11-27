<script setup>
import { computed } from 'vue';
import { 
    Activity, 
    DollarSign, 
    UserCheck, 
    Wifi, 
    LifeBuoy, 
    Server, 
    ArrowUpRight, 
    Clock, 
    CheckCircle2, 
    AlertCircle 
} from 'lucide-vue-next';

const props = defineProps({
    activities: {
        type: Array,
        default: () => [],
    },
});

const getEventIcon = (type) => {
    switch (type) {
        case 'payment':
            return DollarSign;
        case 'subscriber':
            return UserCheck;
        case 'voucher':
            return Wifi;
        case 'ticket':
            return LifeBuoy;
        case 'network':
            return Server;
        default:
            return Activity;
    }
};

const getBadgeClasses = (badgeType) => {
    switch (badgeType) {
        case 'success':
            return 'bg-emerald-500/15 text-emerald-400 border-emerald-500/20';
        case 'warning':
            return 'bg-amber-500/15 text-amber-400 border-amber-500/20';
        case 'danger':
            return 'bg-rose-500/15 text-rose-400 border-rose-500/20';
        case 'info':
            return 'bg-[var(--brand)]/15 text-[var(--brand)] border-[var(--brand)]/30';
        case 'accent':
            return 'bg-[var(--brand)]/20 text-[var(--brand)] border-[var(--brand)]/40';
        default:
            return 'bg-slate-800 text-slate-300 border-slate-700';
    }
};
</script>

<template>
    <div class="oled-card p-6 flex flex-col justify-between h-full">
        <div>
            <!-- Header -->
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-sm font-bold text-[var(--text-main)] flex items-center gap-2">
                    <Activity class="w-4 h-4 text-[var(--brand)]" />
                    Live Activity Feed
                </h2>
                <span class="flex items-center gap-1.5 px-2 py-0.5 rounded text-[10px] font-mono-code bg-[var(--surface-hover)] text-[var(--brand)] border border-[var(--border-card)] font-bold">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-ping"></span>
                    Realtime
                </span>
            </div>

            <!-- Feed Timeline Stream -->
            <div class="space-y-3 max-h-[310px] overflow-y-auto pr-1 select-none">
                <div 
                    v-for="item in activities" 
                    :key="item.id" 
                    class="p-2.5 rounded-xl bg-[var(--surface-hover)] border border-[var(--border-card)] hover:border-[var(--brand)]/40 transition-all flex items-start gap-3 group"
                >
                    <!-- Icon Bubble -->
                    <div class="p-2 rounded-lg bg-[var(--surface-card)] border border-[var(--border-card)] text-[var(--brand)] flex-shrink-0 group-hover:scale-105 transition-transform">
                        <component :is="getEventIcon(item.type)" class="w-3.5 h-3.5" />
                    </div>

                    <!-- Event Content -->
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-xs font-bold text-[var(--text-main)] truncate">
                                {{ item.title }}
                            </span>
                            <span v-if="item.badge" :class="['px-1.5 py-0.5 rounded text-[9px] font-mono-code font-bold border', getBadgeClasses(item.badge_type)]">
                                {{ item.badge }}
                            </span>
                        </div>

                        <p class="text-[11px] text-[var(--text-muted)] mt-0.5 line-clamp-1 leading-relaxed">
                            {{ item.description }}
                        </p>

                        <div class="flex items-center justify-between mt-1 text-[10px] font-mono-code text-[var(--text-muted)]">
                            <span v-if="item.meta" class="text-[var(--text-muted)] opacity-80 truncate">{{ item.meta }}</span>
                            <span class="flex items-center gap-1 ml-auto flex-shrink-0 text-[var(--brand)]">
                                <Clock class="w-2.5 h-2.5" />
                                {{ item.time_ago }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Empty State -->
                <div v-if="!activities || activities.length === 0" class="py-8 text-center text-xs text-[var(--text-muted)]">
                    No recent events recorded in the activity stream.
                </div>
            </div>
        </div>

        <!-- Footer -->
        <div class="pt-4 mt-4 border-t border-[var(--border-card)] flex items-center justify-between text-xs text-[var(--text-muted)]">
            <span>Chronological Operations</span>
            <span class="text-[var(--brand)] font-semibold font-mono-code flex items-center gap-1">
                <CheckCircle2 class="w-3.5 h-3.5 text-emerald-400" /> Auto-Sync Active
            </span>
        </div>
    </div>
</template>

<style scoped>
/* Custom subtle scrollbar */
::-webkit-scrollbar {
    width: 4px;
}
::-webkit-scrollbar-thumb {
    background: var(--border-card);
    border-radius: 4px;
}
::-webkit-scrollbar-thumb:hover {
    background: var(--brand);
}
</style>
