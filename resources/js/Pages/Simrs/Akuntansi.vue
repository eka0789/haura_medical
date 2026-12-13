<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ConfirmActionModal from '@/Components/Simrs/ConfirmActionModal.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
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

const totalDebit = computed(() => journalForm.lines.reduce((s, l) => s + Number(l.debit || 0), 0));
const totalCredit = computed(() => journalForm.lines.reduce((s, l) => s + Number(l.credit || 0), 0));
const isBalanced = computed(() => totalDebit.value > 0 && Math.abs(totalDebit.value - totalCredit.value) < 0.01);

const addJournalLine = () => {
    journalForm.lines.push({ account_id: props.accounts[0]?.id || '', debit: 0, credit: 0 });
};
const removeJournalLine = (idx) => {
    if (journalForm.lines.length > 2) journalForm.lines.splice(idx, 1);
};

const reverseTarget = ref(null);
const closePeriodTarget = ref(null);
const processingModal = ref(false);

const confirmReverse = (reason) => {
    if (!reverseTarget.value) return;
    processingModal.value = true;
    router.post(`/simrs/akuntansi/journal/${reverseTarget.value.id}/reverse`, { reason }, {
        onFinish: () => { processingModal.value = false; reverseTarget.value = null; },
    });
};

const confirmClosePeriod = () => {
    if (!closePeriodTarget.value) return;
    processingModal.value = true;
    router.post(`/simrs/akuntansi/period/${closePeriodTarget.value.id}/close`, {}, {
        onFinish: () => { processingModal.value = false; closePeriodTarget.value = null; },
    });
};

const formatRp = (v) => 'Rp ' + Number(v || 0).toLocaleString('id-ID');
</script>

<template>
    <Head title="Akuntansi & Keuangan Rumah Sakit" />
    <AdminLayout
        title="Akuntansi Double-Entry & Laporan Keuangan"
        subtitle="Neraca saldo, laba rugi, arus kas, jurnal umum multi-baris, jurnal pembalik (reversal), dan tutup buku periode."
    >
        <div class="space-y-6 tabular-nums">
            <ToastBanner :success="flashSuccess" :error="flashError" />

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="hospital-card p-4">
                    <div class="text-xs font-semibold text-slate-500">Total Pendapatan</div>
                    <div class="text-xl font-black text-emerald-800 mt-1">{{ formatRp(reports.income_statement?.total_revenue) }}</div>
                </div>
                <div class="hospital-card p-4">
                    <div class="text-xs font-semibold text-slate-500">Total Beban (HPP &amp; Ops)</div>
                    <div class="text-xl font-black text-rose-800 mt-1">{{ formatRp(reports.income_statement?.total_expense) }}</div>
                </div>
                <div class="hospital-card p-4">
                    <div class="text-xs font-semibold text-slate-500">Laba Bersih Berjalan</div>
                    <div class="text-xl font-black text-slate-900 mt-1">{{ formatRp(reports.income_statement?.net_income) }}</div>
                </div>
                <div class="hospital-card p-4">
                    <div class="text-xs font-semibold text-slate-500">Kas &amp; Bank / Neraca</div>
                    <div class="text-xl font-black text-teal-800 mt-1">{{ formatRp(reports.cash_flow_summary?.cash_and_bank_balance) }}</div>
                    <div class="text-[11px] font-bold mt-1" :class="reports.balance_sheet?.balanced ? 'text-emerald-700' : 'text-rose-700'">
                        {{ reports.balance_sheet?.balanced ? '✓ Neraca Seimbang (Balanced)' : '⚠ Perlu Rekonsiliasi' }}
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
                <button
                    v-for="t in [['laporan','Neraca Saldo & Buku Besar'],['jurnal','Jurnal Umum & Reversal'],['periode','Tutup Periode (Closing)']]"
                    :key="t[0]"
                    type="button"
                    @click="activeTab = t[0]"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === t[0] ? 'bg-teal-700 text-white shadow-2xs' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                >
                    {{ t[1] }}
                </button>
            </div>

            <!-- Neraca Saldo -->
            <div v-if="activeTab === 'laporan'" class="hospital-card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                            <tr><th class="px-4 py-3 text-left">Kode Akun</th><th class="px-4 py-3 text-left">Nama Akun</th><th class="px-4 py-3 text-left">Tipe</th><th class="px-4 py-3 text-right">Debit</th><th class="px-4 py-3 text-right">Kredit</th><th class="px-4 py-3 text-right">Saldo Akhir</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="row in reports.trial_balance" :key="row.code" class="hover:bg-slate-50/70">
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
            </div>

            <!-- Jurnal -->
            <div v-if="activeTab === 'jurnal'" class="space-y-6">
                <form @submit.prevent="journalForm.post('/simrs/akuntansi/journal', { onSuccess: () => journalForm.reset('description') })" class="hospital-card p-6 space-y-4 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                        <h2 class="text-sm font-bold text-slate-900">Input Jurnal Umum Multi-Baris</h2>
                        <button type="button" @click="addJournalLine" class="text-xs font-bold text-teal-700 hover:underline">+ Tambah Baris Akun</button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Tanggal Jurnal</label>
                            <input v-model="journalForm.journal_date" type="date" required class="hospital-input" />
                        </div>
                        <div class="sm:col-span-2 space-y-1">
                            <label class="block font-semibold text-slate-700">Deskripsi Transaksi <span class="text-rose-600">*</span></label>
                            <input v-model="journalForm.description" type="text" placeholder="Keterangan jurnal umum..." required class="hospital-input" />
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div v-for="(line, idx) in journalForm.lines" :key="idx" class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                            <select v-model="line.account_id" class="sm:col-span-5 hospital-input">
                                <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.code }} - {{ a.name }}</option>
                            </select>
                            <input v-model="line.debit" type="number" step="0.01" min="0" placeholder="Debit" class="sm:col-span-3 hospital-input font-mono" />
                            <input v-model="line.credit" type="number" step="0.01" min="0" placeholder="Kredit" class="sm:col-span-3 hospital-input font-mono" />
                            <button type="button" :disabled="journalForm.lines.length <= 2" @click="removeJournalLine(idx)" class="sm:col-span-1 text-rose-600 font-bold hover:underline disabled:opacity-30">Hapus</button>
                        </div>
                    </div>

                    <!-- Live Balance Meter -->
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-2.5" :class="isBalanced ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-amber-200 bg-amber-50 text-amber-950'">
                        <div class="font-mono text-xs space-x-4">
                            <span>Debit: <strong>{{ formatRp(totalDebit) }}</strong></span>
                            <span>Kredit: <strong>{{ formatRp(totalCredit) }}</strong></span>
                        </div>
                        <span class="font-bold text-xs">{{ isBalanced ? '✓ Seimbang (Siap Posting)' : 'Total Debit harus sama dengan Total Kredit' }}</span>
                    </div>

                    <button type="submit" :disabled="journalForm.processing || !isBalanced" class="hospital-btn-primary px-5 py-2.5">
                        {{ journalForm.processing ? 'Memposting...' : 'Posting Jurnal Permanen' }}
                    </button>
                </form>

                <div class="hospital-card overflow-hidden">
                    <EmptyState v-if="journals.length === 0" title="Belum ada jurnal tercatat" description="Jurnal otomatis dari Kasir & Farmasi maupun jurnal umum akan muncul di sini." />
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                                <tr><th class="px-4 py-3 text-left">No. Jurnal</th><th class="px-4 py-3 text-left">Deskripsi</th><th class="px-4 py-3 text-right">Total Debit / Kredit</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="j in journals" :key="j.id" class="hover:bg-slate-50/70">
                                    <td class="px-4 py-3 font-mono font-bold whitespace-nowrap">{{ j.journal_no }} <div class="text-[10px] font-normal text-slate-500">{{ j.journal_date }}</div></td>
                                    <td class="px-4 py-3">{{ j.description }}</td>
                                    <td class="px-4 py-3 text-right font-mono font-bold whitespace-nowrap">{{ formatRp(j.total_debit) }}</td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <span v-if="j.reversed_by" class="text-[11px] font-bold text-slate-400">Dibalik ({{ j.reversed_by.journal_no }})</span>
                                        <button v-else-if="!j.reversal_of_id" type="button" @click="reverseTarget = j" class="text-rose-700 font-bold hover:underline">Reverse Jurnal</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Periode -->
            <div v-if="activeTab === 'periode'" class="hospital-card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                            <tr><th class="px-4 py-3 text-left">Periode</th><th class="px-4 py-3 text-left">Rentang</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="p in periods" :key="p.id">
                                <td class="px-4 py-3 font-mono font-bold">{{ p.period_code }}</td>
                                <td class="px-4 py-3 font-mono">{{ p.start_date }} s/d {{ p.end_date }}</td>
                                <td class="px-4 py-3"><StatusBadge :status="p.status" /></td>
                                <td class="px-4 py-3 text-right">
                                    <button v-if="p.status === 'OPEN'" type="button" @click="closePeriodTarget = p" class="rounded-lg bg-rose-700 px-3 py-1.5 text-xs font-bold text-white hover:bg-rose-800">
                                        Tutup Periode (Closing)
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Confirmation Modals -->
            <ConfirmActionModal
                :open="Boolean(reverseTarget)"
                :title="`Reverse Jurnal ${reverseTarget?.journal_no || ''}`"
                description="Sistem akan membuat jurnal pembalik permanen dengan nominal berlawanan sesuai prinsip audit akuntansi."
                confirm-label="Posting Jurnal Pembalik"
                variant="rose"
                require-reason
                reason-label="Alasan Koreksi / Reversal"
                :processing="processingModal"
                @close="reverseTarget = null"
                @confirm="confirmReverse"
            />

            <ConfirmActionModal
                :open="Boolean(closePeriodTarget)"
                :title="`Tutup Periode Akuntansi ${closePeriodTarget?.period_code || ''}?`"
                description="Setelah periode berstatus CLOSED, tidak ada transaksi jurnal baru yang dapat diposting ke periode ini."
                confirm-label="Ya, Tutup Periode"
                variant="rose"
                :processing="processingModal"
                @close="closePeriodTarget = null"
                @confirm="confirmClosePeriod"
            />
        </div>
    </AdminLayout>
</template>
