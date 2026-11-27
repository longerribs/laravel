<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { TrendingDown, Plus, X, Trash2, Edit2 } from 'lucide-vue-next';

const props = defineProps({
    expenses: Object, categories: Object, breakdown: Object,
    monthTotal: Number, filters: Object,
});

const showModal = ref(false);
const editing  = ref(null);

const form = useForm({
    title: '', description: '', amount: '',
    category: 'other', expense_date: new Date().toISOString().split('T')[0],
    receipt_ref: '',
});

const openEdit = (exp) => {
    editing.value = exp;
    form.title        = exp.title;
    form.amount       = exp.amount;
    form.category     = exp.category;
    form.expense_date = exp.expense_date;
    form.receipt_ref  = exp.receipt_ref || '';
    form.description  = exp.description || '';
    showModal.value   = true;
};

const closeModal = () => { showModal.value = false; editing.value = null; form.reset(); };

const submit = () => {
    if (editing.value) {
        form.put(route('expenses.update', editing.value.id), { onSuccess: closeModal });
    } else {
        form.post(route('expenses.store'), { onSuccess: closeModal });
    }
};

const destroy = (exp) => {
    if (confirm(`Delete expense "${exp.title}"?`)) {
        router.delete(route('expenses.destroy', exp.id), { preserveScroll: true });
    }
};

const catColor = {
    infrastructure: 'text-cyan-400', equipment: 'text-blue-400', bandwidth: 'text-purple-400',
    personnel: 'text-amber-400', rent: 'text-rose-400', utilities: 'text-yellow-400',
    transport: 'text-emerald-400', marketing: 'text-pink-400', software: 'text-indigo-400', other: 'text-slate-400',
};
</script>

<template>
    <Head title="Expenses" />
    <AuthenticatedLayout>
        <div class="space-y-6">

            <!-- Header -->
            <div class="oled-card p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="text-[10px] font-mono-code font-bold uppercase tracking-widest text-[var(--text-muted)] mb-1 flex items-center gap-2">
                        <span class="text-[var(--brand)]">● ALPHACONNECT</span> — FINANCE
                    </div>
                    <h1 class="text-2xl font-extrabold text-[var(--text-main)]">Expenses</h1>
                    <p class="text-xs text-[var(--text-muted)] mt-1">Record and track operational ISP expenses for reporting.</p>
                </div>
                <button @click="showModal = true"
                    class="flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-[var(--brand)] text-slate-950 hover:brightness-110 transition-all shadow-lg shadow-[var(--brand)]/20 shrink-0">
                    <Plus class="w-4 h-4" /> Record Expense
                </button>
            </div>

            <!-- Monthly Breakdown -->
            <div class="oled-card p-5">
                <div class="flex items-center justify-between mb-4">
                    <span class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-widest">This Month — Category Breakdown</span>
                    <span class="text-xl font-extrabold font-mono text-[var(--brand)]">KES {{ Number(monthTotal).toLocaleString() }}</span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <div v-for="(total, cat) in breakdown" :key="cat"
                        class="flex items-center gap-2 px-3 py-2 rounded-xl border border-[var(--border-card)] bg-slate-900/40">
                        <span :class="['text-[10px] font-bold uppercase', catColor[cat] || 'text-slate-400']">{{ categories[cat]?.label || cat }}</span>
                        <span class="text-sm font-extrabold text-[var(--text-main)]">{{ Number(total).toLocaleString() }}</span>
                    </div>
                    <div v-if="!Object.keys(breakdown).length" class="text-xs text-[var(--text-muted)] py-2">No expenses recorded this month yet.</div>
                </div>
            </div>

            <!-- Table -->
            <div class="oled-card overflow-hidden">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="border-b border-[var(--border-card)] bg-slate-950/50">
                            <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Title</th>
                            <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Category</th>
                            <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest">Amount</th>
                            <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden md:table-cell">Date</th>
                            <th class="px-4 py-3 text-left font-bold text-[var(--text-muted)] uppercase tracking-widest hidden lg:table-cell">Receipt Ref</th>
                            <th class="px-4 py-3 text-right font-bold text-[var(--text-muted)] uppercase tracking-widest">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--border-card)]">
                        <tr v-for="exp in expenses.data" :key="exp.id" class="hover:bg-[var(--surface-hover)] transition-colors group">
                            <td class="px-4 py-3 font-semibold text-[var(--text-main)]">{{ exp.title }}</td>
                            <td class="px-4 py-3">
                                <span :class="['text-[10px] font-bold uppercase', catColor[exp.category] || 'text-slate-400']">
                                    {{ categories[exp.category]?.label || exp.category }}
                                </span>
                            </td>
                            <td class="px-4 py-3 font-extrabold font-mono text-[var(--brand)]">KES {{ Number(exp.amount).toLocaleString() }}</td>
                            <td class="px-4 py-3 hidden md:table-cell text-[var(--text-muted)]">{{ exp.expense_date }}</td>
                            <td class="px-4 py-3 hidden lg:table-cell text-[var(--text-muted)] font-mono text-[11px]">{{ exp.receipt_ref || '—' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-2 opacity-0 group-hover:opacity-100 transition-opacity">
                                    <button @click="openEdit(exp)" class="p-1.5 rounded-lg text-[var(--brand)] hover:bg-[var(--brand)]/10 transition-colors"><Edit2 class="w-3.5 h-3.5" /></button>
                                    <button @click="destroy(exp)" class="p-1.5 rounded-lg text-rose-400 hover:bg-rose-500/10 transition-colors"><Trash2 class="w-3.5 h-3.5" /></button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!expenses.data.length">
                            <td colspan="6" class="px-4 py-16 text-center text-[var(--text-muted)]">No expenses recorded this month.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Modal -->
        <Teleport to="body">
            <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm">
                <div class="w-full max-w-md oled-card rounded-2xl shadow-2xl p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="font-extrabold text-[var(--text-main)] text-lg">{{ editing ? 'Edit Expense' : 'Record Expense' }}</h3>
                        <button @click="closeModal" class="p-1.5 rounded-lg hover:bg-[var(--surface-hover)] text-[var(--text-muted)]"><X class="w-4 h-4" /></button>
                    </div>
                    <form @submit.prevent="submit" class="space-y-3">
                        <div>
                            <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Title *</label>
                            <input v-model="form.title" required class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/50 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]" />
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Amount (KES) *</label>
                                <input v-model="form.amount" type="number" min="0" step="0.01" required class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/50 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]" />
                            </div>
                            <div>
                                <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Date *</label>
                                <input v-model="form.expense_date" type="date" required class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/50 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]" />
                            </div>
                            <div>
                                <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Category</label>
                                <select v-model="form.category" class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/80 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]">
                                    <option v-for="(info, key) in categories" :key="key" :value="key">{{ info.label }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wide">Receipt Ref</label>
                                <input v-model="form.receipt_ref" placeholder="e.g. RCP-001" class="mt-1 w-full px-3 py-2 rounded-xl text-xs border border-[var(--border-card)] bg-slate-900/50 text-[var(--text-main)] focus:outline-none focus:border-[var(--brand)]" />
                            </div>
                        </div>
                        <div class="flex justify-end gap-3 pt-2">
                            <button type="button" @click="closeModal" class="px-4 py-2 rounded-xl text-xs font-bold border border-[var(--border-card)] text-[var(--text-muted)]">Cancel</button>
                            <button type="submit" :disabled="form.processing" class="px-4 py-2 rounded-xl text-xs font-bold bg-[var(--brand)] text-slate-950 hover:brightness-110 disabled:opacity-50">{{ editing ? 'Update' : 'Record' }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
    </AuthenticatedLayout>
</template>
