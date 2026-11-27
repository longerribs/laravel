<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    Settings,
    Key,
    Coins,
    Sliders,
    BellRing,
    CheckCircle2,
    Shield,
    Receipt,
    RefreshCw,
    Save,
    AlertCircle,
    Eye,
    EyeOff,
    Copy,
    Check
} from 'lucide-vue-next';
import axios from 'axios';

const props = defineProps({
    settings: { type: Object, default: () => ({}) },
    wallet:   { type: Object, default: () => ({}) },
    apiKey:   { type: Object, default: null },
    ledger:   { type: Object, default: () => ({ data: [] }) },
    topups:   { type: Object, default: () => ({ data: [] }) },
});

// Form state
const apiKeyInput = ref(props.apiKey?.api_key || '');
const keyNameInput = ref(props.apiKey?.key_name || 'AlphaConnect Tenant Key');
const defaultSenderId = ref(props.settings?.default_sender_id || 'TALKSASA');
const autoExpiry = ref(Boolean(props.settings?.auto_notify_subscription_expiry));
const autoPayment = ref(Boolean(props.settings?.auto_notify_payment_received));
const autoInvoice = ref(Boolean(props.settings?.auto_notify_invoice));

const showToken = ref(true);
const isCopied = ref(false);
const isSavingKey = ref(false);
const isRegeneratingKey = ref(false);
const isSavingSettings = ref(false);
const saveSuccess = ref('');

const copyToken = () => {
    if (!apiKeyInput.value) return;
    navigator.clipboard.writeText(apiKeyInput.value);
    isCopied.value = true;
    setTimeout(() => { isCopied.value = false; }, 2000);
};

const saveApiKey = async () => {
    isSavingKey.value = true;
    saveSuccess.value = '';
    try {
        const res = await axios.post(route('api.outreach.apikey.save'), {
            api_key:  apiKeyInput.value,
            key_name: keyNameInput.value,
        });
        if (res.data.success) {
            saveSuccess.value = 'Tenant API Key saved successfully!';
            setTimeout(() => { saveSuccess.value = ''; }, 4000);
        }
    } catch (e) {
        alert(e.response?.data?.message || 'Failed to save API key.');
    } finally {
        isSavingKey.value = false;
    }
};

const regenerateKey = async () => {
    if (!confirm('Are you sure you want to regenerate your Tenant API Key? Any external apps using the old key will need to be updated.')) {
        return;
    }
    isRegeneratingKey.value = true;
    saveSuccess.value = '';
    try {
        const res = await axios.post(route('api.outreach.apikey.regenerate'));
        if (res.data.success) {
            apiKeyInput.value = res.data.data.api_key;
            saveSuccess.value = 'New Tenant API Key generated successfully!';
            setTimeout(() => { saveSuccess.value = ''; }, 4000);
        }
    } catch (e) {
        alert(e.response?.data?.message || 'Failed to regenerate API key.');
    } finally {
        isRegeneratingKey.value = false;
    }
};

const saveGeneralSettings = async () => {
    isSavingSettings.value = true;
    saveSuccess.value = '';
    try {
        const res = await axios.post(route('api.outreach.settings.update'), {
            default_sender_id:                defaultSenderId.value,
            auto_notify_subscription_expiry: autoExpiry.value,
            auto_notify_payment_received:     autoPayment.value,
            auto_notify_invoice:              autoInvoice.value,
        });
        if (res.data.success) {
            saveSuccess.value = 'Settings updated successfully!';
            setTimeout(() => { saveSuccess.value = ''; }, 4000);
        }
    } catch (e) {
        alert(e.response?.data?.message || 'Failed to update settings.');
    } finally {
        isSavingSettings.value = false;
    }
};
</script>

<template>
    <Head title="SMS Settings • Outreach" />

    <AuthenticatedLayout>
        <div class="space-y-6 max-w-6xl mx-auto pb-12">
            <!-- ─── Header ────────────────────────────────────────────── -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <Link :href="route('outreach.index')" class="text-[11px] font-extrabold uppercase tracking-widest text-[var(--brand)] font-mono hover:underline">
                            OUTREACH
                        </Link>
                        <span class="text-[var(--text-muted)] font-mono text-xs">/</span>
                        <span class="text-[11px] font-extrabold uppercase tracking-widest text-[var(--text-muted)] font-mono">
                            CONFIGURATION
                        </span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-[var(--text-main)] tracking-tight font-space-grotesk">
                        SMS <span class="text-[var(--brand)]">Settings.</span>
                    </h1>
                </div>

                <div class="flex items-center gap-3">
                    <Link
                        :href="route('outreach.index')"
                        class="px-4 py-2 rounded-xl bg-[var(--surface-hover)] hover:bg-[var(--surface-card)] text-[var(--text-main)] font-bold text-xs transition-all border border-[var(--border-card)]"
                    >
                        Back to Outbox
                    </Link>
                </div>
            </div>

            <!-- Success Alert Banner -->
            <div v-if="saveSuccess" class="p-3.5 rounded-xl bg-emerald-950/40 border border-emerald-500/40 text-emerald-300 text-xs font-semibold flex items-center gap-2">
                <CheckCircle2 class="w-4 h-4 text-emerald-400" />
                <span>{{ saveSuccess }}</span>
            </div>

            <!-- ─── Settings Grid ─────────────────────────────────────── -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- 1. AlphaConnect Tenant API Key -->
                <div class="rounded-2xl bg-[var(--surface-card)] border border-[var(--border-card)] backdrop-blur-xl p-5 space-y-4 shadow-xl">
                    <div class="flex items-center gap-2.5 pb-3 border-b border-[var(--border-card)]">
                        <div class="p-2 rounded-xl bg-[var(--brand)]/15 text-[var(--brand)] border border-[var(--brand)]/30">
                            <Key class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-[var(--text-main)] uppercase font-mono">
                                AlphaConnect Tenant API Key
                            </h3>
                            <p class="text-[11px] text-[var(--text-muted)]">Your dedicated Bearer authentication token for API dispatches</p>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <div>
                            <label class="block text-[11px] font-bold text-[var(--text-muted)] font-mono mb-1 uppercase">
                                Key Label:
                            </label>
                            <input
                                v-model="keyNameInput"
                                type="text"
                                class="oled-input w-full px-3 py-2 text-xs"
                                placeholder="AlphaConnect Tenant Key"
                            />
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-[11px] font-bold text-[var(--text-muted)] font-mono uppercase">
                                    Bearer API Token:
                                </label>
                                <button
                                    v-if="apiKeyInput"
                                    @click="copyToken"
                                    type="button"
                                    class="text-[10px] text-[var(--text-muted)] hover:text-[var(--brand)] font-mono flex items-center gap-1 transition-colors"
                                >
                                    <Check v-if="isCopied" class="w-3 h-3 text-emerald-400" />
                                    <Copy v-else class="w-3 h-3" />
                                    <span>{{ isCopied ? 'Copied!' : 'Copy Token' }}</span>
                                </button>
                            </div>
                            <div class="relative">
                                <input
                                    v-model="apiKeyInput"
                                    :type="showToken ? 'text' : 'password'"
                                    class="oled-input w-full pl-3 pr-10 py-2 text-xs font-mono text-emerald-400 select-all"
                                    placeholder="apk_live_..."
                                />
                                <button
                                    @click="showToken = !showToken"
                                    type="button"
                                    class="absolute right-2.5 top-2 text-[var(--text-muted)] hover:text-[var(--text-main)] p-0.5 rounded transition-colors"
                                    :title="showToken ? 'Hide Token' : 'Show Token'"
                                >
                                    <EyeOff v-if="showToken" class="w-4 h-4 text-[var(--brand)]" />
                                    <Eye v-else class="w-4 h-4" />
                                </button>
                            </div>
                            <p class="text-[10px] text-[var(--text-muted)] mt-1">
                                Pass in <code class="text-[var(--text-main)] font-mono">Authorization: Bearer &lt;token&gt;</code> header when calling <code class="text-[var(--text-main)] font-mono">POST /api/outreach/send</code>.
                            </p>
                        </div>

                        <div class="pt-2 flex items-center gap-2">
                            <button
                                @click="saveApiKey"
                                :disabled="isSavingKey || isRegeneratingKey"
                                class="px-4 py-2 rounded-xl bg-[var(--brand)] text-black font-bold text-xs hover:brightness-110 transition-all flex items-center gap-2 disabled:opacity-50"
                            >
                                <Save class="w-3.5 h-3.5" />
                                <span>Save Label</span>
                            </button>
                            <button
                                @click="regenerateKey"
                                :disabled="isSavingKey || isRegeneratingKey"
                                class="px-4 py-2 rounded-xl bg-[var(--surface-hover)] hover:bg-[var(--surface-card)] text-[var(--text-main)] font-bold text-xs border border-[var(--border-card)] transition-all flex items-center gap-2 disabled:opacity-50"
                            >
                                <RefreshCw class="w-3.5 h-3.5" :class="isRegeneratingKey ? 'animate-spin' : ''" />
                                <span>Regenerate Key</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- 2. Sender ID & Automation -->
                <div class="rounded-2xl bg-[var(--surface-card)] border border-[var(--border-card)] backdrop-blur-xl p-5 space-y-4 shadow-xl">
                    <div class="flex items-center gap-2.5 pb-3 border-b border-[var(--border-card)]">
                        <div class="p-2 rounded-xl bg-amber-500/15 text-amber-400 border border-amber-500/30">
                            <Sliders class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="text-sm font-extrabold text-[var(--text-main)] uppercase font-mono">
                                Sender ID & Notifications
                            </h3>
                            <p class="text-[11px] text-[var(--text-muted)]">Default brand name and event triggers</p>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <label class="block text-[11px] font-bold text-[var(--text-muted)] font-mono mb-1 uppercase">
                                Default Sender ID (Alphanumeric):
                            </label>
                            <input
                                v-model="defaultSenderId"
                                type="text"
                                class="oled-input w-full px-3 py-2 text-xs font-mono uppercase"
                                placeholder="TALKSASA"
                            />
                        </div>

                        <div class="space-y-2 pt-2 border-t border-[var(--border-card)]">
                            <label class="flex items-center gap-3 cursor-pointer select-none">
                                <input
                                    v-model="autoExpiry"
                                    type="checkbox"
                                    class="w-4 h-4 rounded text-[var(--brand)] bg-[var(--surface-hover)] border-[var(--border-card)]"
                                />
                                <span class="text-xs text-[var(--text-main)] font-medium">Auto-send SMS reminder 24h prior to subscriber expiry</span>
                            </label>

                            <label class="flex items-center gap-3 cursor-pointer select-none">
                                <input
                                    v-model="autoPayment"
                                    type="checkbox"
                                    class="w-4 h-4 rounded text-[var(--brand)] bg-[var(--surface-hover)] border-[var(--border-card)]"
                                />
                                <span class="text-xs text-[var(--text-main)] font-medium">Auto-send SMS confirmation upon successful M-Pesa payment</span>
                            </label>

                            <label class="flex items-center gap-3 cursor-pointer select-none">
                                <input
                                    v-model="autoInvoice"
                                    type="checkbox"
                                    class="w-4 h-4 rounded text-[var(--brand)] bg-[var(--surface-hover)] border-[var(--border-card)]"
                                />
                                <span class="text-xs text-[var(--text-main)] font-medium">Auto-send SMS for subscriber invoices and overdue reminders</span>
                            </label>
                        </div>

                        <div class="pt-2">
                            <button
                                @click="saveGeneralSettings"
                                :disabled="isSavingSettings"
                                class="px-4 py-2 rounded-xl bg-[var(--brand)] text-black font-bold text-xs hover:brightness-110 transition-all flex items-center gap-2 disabled:opacity-50"
                            >
                                <Save class="w-3.5 h-3.5" />
                                <span>Save Preferences</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ─── Ledger & Top-Up Audit Trail ────────────────────────── -->
            <div class="rounded-2xl bg-[var(--surface-card)] border border-[var(--border-card)] backdrop-blur-xl p-5 space-y-4 shadow-xl">
                <div class="flex items-center justify-between pb-3 border-b border-[var(--border-card)]">
                    <div class="flex items-center gap-2">
                        <Receipt class="w-4 h-4 text-amber-400" />
                        <h3 class="text-sm font-extrabold text-[var(--text-main)] uppercase font-mono">
                            Wallet Ledger & Top-Up Audit
                        </h3>
                    </div>
                    <span class="text-xs font-mono text-[var(--text-muted)]">
                        Balance: {{ Number(wallet.balance_units || 0).toLocaleString() }} units
                    </span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-[var(--border-card)] bg-[var(--surface-hover)] text-[var(--text-muted)] font-mono text-[10px] uppercase">
                                <th class="py-2.5 px-3">Type</th>
                                <th class="py-2.5 px-3">Units</th>
                                <th class="py-2.5 px-3">Reference</th>
                                <th class="py-2.5 px-3">Note / Description</th>
                                <th class="py-2.5 px-3">Timestamp</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--border-card)] font-mono">
                            <tr v-if="!ledger.data || ledger.data.length === 0">
                                <td colspan="5" class="py-6 text-center text-[var(--text-muted)]">
                                    No ledger entries recorded yet.
                                </td>
                            </tr>
                            <tr v-for="entry in ledger.data" :key="entry.id" class="hover:bg-[var(--surface-hover)]/30">
                                <td class="py-2.5 px-3">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase"
                                        :class="{
                                            'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30': entry.entry_type === 'credit',
                                            'bg-rose-500/15 text-rose-300 border border-rose-500/30': entry.entry_type === 'debit',
                                            'bg-amber-500/15 text-amber-300 border border-amber-500/30': entry.entry_type === 'reserved',
                                            'bg-sky-500/15 text-sky-300 border border-sky-500/30': entry.entry_type === 'refund',
                                        }"
                                    >
                                        {{ entry.entry_type }}
                                    </span>
                                </td>
                                <td class="py-2.5 px-3 font-bold"
                                    :class="entry.entry_type === 'credit' || entry.entry_type === 'refund' ? 'text-emerald-500 dark:text-emerald-400' : 'text-[var(--text-main)]'">
                                    {{ entry.entry_type === 'credit' || entry.entry_type === 'refund' ? '+' : '-' }}{{ Number(entry.units).toLocaleString() }}
                                </td>
                                <td class="py-2.5 px-3 text-[var(--text-muted)]">{{ entry.reference || '—' }}</td>
                                <td class="py-2.5 px-3 text-[var(--text-main)] max-w-xs truncate">{{ entry.note }}</td>
                                <td class="py-2.5 px-3 text-[var(--text-muted)] text-[11px]">{{ new Date(entry.created_at).toLocaleString() }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
