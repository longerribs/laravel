<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Cpu, Plus, X, Trash2, Edit2 } from 'lucide-vue-next';

const props = defineProps({
    equipment: Object, types: Object, statuses: Object,
    customers: Array, routers: Array, filters: Object, counts: Object,
});

const showModal = ref(false);
const editing  = ref(null);

const form = useForm({
    name: '', serial_number: '', mac_address: '', type: 'router',
    brand: '', model: '', status: 'available',
    customer_id: null, router_id: null, location: '',
    purchase_price: '', purchased_at: '', notes: '',
});

const openEdit = (item) => {
    editing.value = item;
    form.name           = item.name ?? '';
    form.serial_number  = item.serial_number ?? '';
    form.mac_address    = item.mac_address ?? '';
    form.type           = item.type ?? 'router';
    form.brand          = item.brand ?? '';
    form.model          = item.model ?? '';
    form.status         = item.status ?? 'available';
    form.customer_id    = item.customer_id ?? null;
    form.router_id      = item.router_id ?? null;
    form.location       = item.location ?? '';
    form.notes          = item.notes ?? '';
    showModal.value     = true;
};

const closeModal = () => { showModal.value = false; editing.value = null; form.reset(); };

const submit = () => {
    if (editing.value) {
        form.put(route('equipment.update', editing.value.id), { onSuccess: closeModal });
    } else {
        form.post(route('equipment.store'), { onSuccess: closeModal });
    }
};

const destroy = (item) => {
    if (confirm(`Remove "${item.name}" from inventory?`)) {
        router.delete(route('equipment.destroy', item.id), { preserveScroll: true });
    }
};

const statusColor = {
    available: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
    deployed:  'bg-blue-500/15 text-blue-300 border-blue-500/30',
    faulty:    'bg-rose-500/15 text-rose-300 border-rose-500/30',
    retired:   'bg-slate-500/15 text-slate-400 border-slate-500/30',
};
</script>

<template>
    <Head title="Equipment Inventory" />
    <AuthenticatedLayout>
        <div class="space-y-6">

            <!-- Header -->
            <div class="oled-card p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="text-[10px] font-mono-code font-bold uppercase tracking-widest text-[var(--text-muted)] mb-1 flex items-center gap-2">
                        <span class="text-[var(--brand)]">● ALPHACONNECT</span> — NETWORK INVENTORY
                    </div>
                    <h1 class="text-2xl font-extrabold text-[var(--text-main)]">Equipment Inventory</h1>
                    <p class="text-xs text-[var(--text-muted)] mt-1">Track all ISP hardware — Routers (NAS), ONTs, CPEs, Switches, and more.</p>
                </div>
                <button @click="showModal = true"
                    class="flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-[var(--brand)] text-slate-950 hover:brightness-110 transition-all shadow-lg shadow-[var(--brand)]/20 shrink-0">
                    <Plus class="w-4 h-4" /> Add Equipment
                </button>
            </div>

            <!-- Stats -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div class="oled-card p-4 text-center"><div class="text-2xl font-extrabold text-[var(--text-main)]">{{ counts.total }}</div><div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wide mt-1">Total</div></div>
                <div class="oled-card p-4 text-center border border-emerald-500/20"><div class="text-2xl font-extrabold text-emerald-400">{{ counts.available }}</div><div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wide mt-1">Available</div></div>
                <div class="oled-card p-4 text-center border border-blue-500/20"><div class="text-2xl font-extrabold text-blue-400">{{ counts.deployed }}</div><div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wide mt-1">Deployed</div></div>
                <div class="oled-card p-4 text-center border border-rose-500/20"><div class="text-2xl font-extrabold text-rose-400">{{ counts.faulty }}</div><div class="text-[10px] font-bold text-[var(--text-muted)] uppercase tracking-wide mt-1">Faulty</div></div>
            </div>

            <!-- Table -->
            <div class="oled-card overflow-hidden">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="border-b border-[var(--border-card)] bg-slate-950/50">
                            <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Name</th>
                            <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Type</th>
                            <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Status</th>
                            <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden sm:table-cell">Brand / Model</th>
                            <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden md:table-cell">Subscriber</th>
                            <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden lg:table-cell">Serial / MAC</th>
                            <th class="px-4 py-3 text-right font-bold text-[var(--text-muted)] uppercase tracking-widest">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--border-card)]">
                        <tr v-for="item in equipment.data" :key="item.id" class="hover:bg-[var(--surface-hover)] transition-colors group">
                            <td class="px-4 py-3 font-semibold text-[var(--text-main)]">{{ item.name }}</td>
                            <td class="px-4 py-3 text-[var(--text-muted)]">{{ types[item.type] || item.type }}</td>
                            <td class="px-4 py-3">
                                <span :class="['px-2 py-0.5 rounded-lg text-[10px] font-bold border', statusColor[item.status]]">{{ item.status }}</span>
                            </td>
                            <td class="px-4 py-3 hidden sm:table-cell text-[var(--text-muted)]">{{ [item.brand, item.model].filter(Boolean).join(' ') || '—' }}</td>
                            <td class="px-4 py-3 hidden md:table-cell text-[var(--text-muted)]">{{ item.customer?.name || '—' }}</td>
                            <td class="px-4 py-3 hidden lg:table-cell font-mono text-[11px] text-[var(--text-muted)]">{{ item.serial_number || item.mac_address || '—' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-2 opacity-0 group-hover:opacity-100 transition-opacity">
                                    <button @click="openEdit(item)" class="p-1.5 rounded-lg text-[var(--brand)] hover:bg-[var(--brand)]/10 transition-colors"><Edit2 class="w-3.5 h-3.5" /></button>
                                    <button @click="destroy(item)" class="p-1.5 rounded-lg text-rose-400 hover:bg-rose-500/10 transition-colors"><Trash2 class="w-3.5 h-3.5" /></button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!equipment.data.length">
                            <td colspan="7" class="px-4 py-16 text-center text-[var(--text-muted)]">No equipment found. <button @click="showModal = true" class="text-[var(--brand)] underline ml-1">Add first item.</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Modal -->
        <Teleport to="body">
            <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm">
                <div class="w-full max-w-lg oled-card rounded-2xl shadow-2xl p-6 space-y-4 max-h-[90vh] overflow-y-auto">
                    <div class="flex items-center justify-between">
                        <h3 class="font-extrabold text-[var(--text-main)] text-lg">{{ editing ? 'Edit Equipment' : 'Add Equipment' }}</h3>
                        <button @click="closeModal" class="p-1.5 rounded-lg hover:bg-[var(--surface-hover)] text-[var(--text-muted)]"><X class="w-4 h-4" /></button>
                    </div>
                    <form @submit.prevent="submit" class="grid grid-cols-2 gap-3">
                        <div class="col-span-2">
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Name *</label>
                            <input v-model="form.name" required class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/50 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]" />
                        </div>
                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Type *</label>
                            <select v-model="form.type" class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/80 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]">
                                <option v-for="(label, key) in types" :key="key" :value="key">{{ label }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Status</label>
                            <select v-model="form.status" class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/80 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]">
                                <option v-for="(color, key) in statuses" :key="key" :value="key" class="capitalize">{{ key }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Brand</label>
                            <input v-model="form.brand" placeholder="e.g. MikroTik" class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/50 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]" />
                        </div>
                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Model</label>
                            <input v-model="form.model" placeholder="e.g. hAP ax3" class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/50 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]" />
                        </div>
                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Serial #</label>
                            <input v-model="form.serial_number" class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/50 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]" />
                        </div>
                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">MAC Address</label>
                            <input v-model="form.mac_address" placeholder="AA:BB:CC:DD:EE:FF" class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/50 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]" />
                        </div>
                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Assign to Subscriber</label>
                            <select v-model="form.customer_id" class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/80 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]">
                                <option :value="null">— None —</option>
                                <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }} ({{ c.account_number }})</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Assign to NAS / Router</label>
                            <select v-model="form.router_id" class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/80 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]">
                                <option :value="null">— None —</option>
                                <option v-for="r in routers" :key="r.id" :value="r.id">{{ r.name }}</option>
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Location / PoP</label>
                            <input v-model="form.location" placeholder="e.g. Site A - Eastlands PoP" class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/50 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]" />
                        </div>
                        <div class="col-span-2 flex justify-end gap-3 pt-2">
                            <button type="button" @click="closeModal" class="px-4 py-2 rounded-xl text-xs font-bold border border-[var(--border-card)] text-[var(--text-muted)]">Cancel</button>
                            <button type="submit" :disabled="form.processing" class="px-4 py-2 rounded-xl text-xs font-bold bg-[var(--brand)] text-slate-950 hover:brightness-110 disabled:opacity-50">{{ editing ? 'Update' : 'Add' }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
    </AuthenticatedLayout>
</template>
