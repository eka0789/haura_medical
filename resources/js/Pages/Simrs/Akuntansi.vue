<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    accounts: { type: Array, default: () => [] },
    periods: { type: Array, default: () => [] },
    journals: { type: Array, default: () => [] },
    reports: { type: Object, required: true },
});

const page = usePage();
const activeTab = ref('laporan');
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);

const journalForm = useForm({
    journal_date: new Date().toISOString().slice(0, 10),
    description: '',
    lines: [
        { account_id: props.accounts[0]?.id || '', debit: 0, credit: 0 },
        { account_id: props.accounts[1]?.id || '', debit: 0, credit: 0 },
    ],
});

const formatRp = (v) => 'Rp ' + Number(v || 0).toLocaleString('id-ID');
</script>

<template>
    <Head title="Akuntansi & Keuangan Rumah Sakit" />
    <AdminLayout>
        <div class="space-y-6 tabular-nums">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Akuntansi Double-Entry &amp; Laporan Keuangan</h1>
                <p class="text-sm text-slate-600 mt-1">Neraca, Laba Rugi, Arus Kas, Buku Besar, Jurnal Umum/Otomatis, Reversal permanen, dan Closing Period.</p>
            </div>

            <div v-if="flashSuccess" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-900">{{ flashSuccess }}</div>
            <div v-if="flashError" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-900">{{ flashError }}</div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-4"><div class="text-xs text-slate-500">Total Pendapatan</div><div class="text-xl font-black text-emerald-800 mt-1">{{ formatRp(reports.income_statement?.total_revenue) }}</div></div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4"><div class="text-xs text-slate-500">Total Beban (HPP &amp; Ops)</div><div class="text-xl font-black text-rose-800 mt-1">{{ formatRp(reports.income_statement?.total_expense) }}</div></div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4"><div class="text-xs text-slate-500">Laba Bersih Berjalan</div><div class="text-xl font-black text-slate-900 mt-1">{{ formatRp(reports.income_statement?.net_income) }}</div></div>
                <div class="rounded-2xl border border-slate-200 bg-white p-4"><div class="text-xs text-slate-500">Kas &amp; Bank / Neraca</div><div class="text-xl font-black text-teal-800 mt-1">{{ formatRp(reports.cash_flow_summary?.cash_and_bank_balance) }}</div><div class="text-[11px] text-emerald-700 font-bold mt-1">{{ reports.balance_sheet?.balanced ? 'Neraca Seimbang (Balanced)' : 'Perlu Cek' }}</div></div>
            </div>

            <div class="flex gap-2 border-b border-slate-200 pb-3">
                <button v-for="t in [['laporan','Neraca Saldo & Buku Besar'],['jurnal','Jurnal Umum & Reversal'],['periode','Tutup Periode (Closing)']]" :key="t[0]" type="button" @click="activeTab = t[0]" class="rounded-xl px-4 py-2 text-xs font-bold cursor-pointer" :class="activeTab === t[0] ? 'bg-teal-800 text-white' : 'bg-white border border-slate-200 text-slate-700'">
                    {{ t[1] }}
                </button>
            </div>

            <!-- Neraca Saldo -->
            <div v-if="activeTab === 'laporan'" class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                <table class="min-w-full divide-y divide-slate-100 text-xs">
                    <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Kode Akun</th><th class="px-4 py-3 text-left">Nama Akun</th><th class="px-4 py-3 text-left">Tipe</th><th class="px-4 py-3 text-right">Debit</th><th class="px-4 py-3 text-right">Kredit</th><th class="px-4 py-3 text-right">Saldo Akhir</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="row in reports.trial_balance" :key="row.code">
                            <td class="px-4 py-2.5 font-mono font-bold">{{ row.code }}</td>
                            <td class="px-4 py-2.5 font-semibold">{{ row.name }}</td>
                            <td class="px-4 py-2.5 text-slate-500">{{ row.type }}</td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ formatRp(row.debit) }}</td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ formatRp(row.credit) }}</td>
                            <td class="px-4 py-2.5 text-right font-mono font-bold">{{ formatRp(row.ending_balance) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Jurnal -->
            <div v-if="activeTab === 'jurnal'" class="space-y-6">
                <form @submit.prevent="journalForm.post('/simrs/akuntansi/journal', { onSuccess: () => journalForm.reset('description') })" class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3 text-xs">
                    <h2 class="text-sm font-bold text-slate-900">Input Jurnal Umum (Validasi Total Debit == Total Kredit)</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <input v-model="journalForm.journal_date" type="date" required class="rounded-lg border border-slate-300 px-3 py-2" />
                        <input v-model="journalForm.description" type="text" placeholder="Deskripsi transaksi *" required class="sm:col-span-2 rounded-lg border border-slate-300 px-3 py-2" />
                    </div>
                    <div v-for="(line, idx) in journalForm.lines" :key="idx" class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                        <select v-model="line.account_id" class="sm:col-span-2 rounded-lg border border-slate-300 px-3 py-2">
                            <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.code }} - {{ a.name }}</option>
                        </select>
                        <input v-model="line.debit" type="number" step="0.01" min="0" placeholder="Debit" class="rounded-lg border border-slate-300 px-3 py-2 font-mono" />
                        <input v-model="line.credit" type="number" step="0.01" min="0" placeholder="Kredit" class="rounded-lg border border-slate-300 px-3 py-2 font-mono" />
                    </div>
                    <button type="submit" :disabled="journalForm.processing" class="rounded-xl bg-teal-800 px-5 py-2 font-bold text-white cursor-pointer">Posting Jurnal Permanen</button>
                </form>

                <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">No. Jurnal</th><th class="px-4 py-3 text-left">Deskripsi</th><th class="px-4 py-3 text-right">Total Debit / Kredit</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="j in journals" :key="j.id">
                                <td class="px-4 py-2.5 font-mono font-bold">{{ j.journal_no }} <div class="text-[10px] text-slate-500">{{ j.journal_date }}</div></td>
                                <td class="px-4 py-2.5">{{ j.description }}</td>
                                <td class="px-4 py-2.5 text-right font-mono font-bold">{{ formatRp(j.total_debit) }}</td>
                                <td class="px-4 py-2.5 text-right">
                                    <span v-if="j.reversed_by" class="text-[11px] font-bold text-slate-400">Dibalik ({{ j.reversed_by.journal_no }})</span>
                                    <button v-else-if="!j.reversal_of_id" type="button" @click="router.post(`/simrs/akuntansi/journal/${j.id}/reverse`, { reason: 'Koreksi akuntansi' })" class="text-rose-700 font-bold hover:underline cursor-pointer">Reverse Jurnal</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Periode -->
            <div v-if="activeTab === 'periode'" class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                <table class="min-w-full divide-y divide-slate-100 text-xs">
                    <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Periode</th><th class="px-4 py-3 text-left">Rentang</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="p in periods" :key="p.id">
                            <td class="px-4 py-2.5 font-mono font-bold">{{ p.period_code }}</td>
                            <td class="px-4 py-2.5 font-mono">{{ p.start_date }} s/d {{ p.end_date }}</td>
                            <td class="px-4 py-2.5"><span class="rounded px-2 py-0.5 font-bold" :class="p.status === 'OPEN' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700'">{{ p.status }}</span></td>
                            <td class="px-4 py-2.5 text-right">
                                <button v-if="p.status === 'OPEN'" type="button" @click="router.post(`/simrs/akuntansi/period/${p.id}/close`)" class="rounded-lg bg-rose-700 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">Tutup Periode (Closing)</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AdminLayout>
</template>
