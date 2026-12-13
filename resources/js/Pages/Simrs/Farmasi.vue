<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    prescriptions: { type: Array, default: () => [] },
    medicines: { type: Array, default: () => [] },
    batches: { type: Array, default: () => [] },
    movements: { type: Array, default: () => [] },
    suppliers: { type: Array, default: () => [] },
    alerts: { type: Object, default: () => ({ low_stock: [], near_expiry: [] }) },
});

const page = usePage();
const activeTab = ref('resep');
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);

const receiveForm = useForm({
    medicine_id: props.medicines[0]?.id || '',
    supplier_id: props.suppliers[0]?.id || '',
    batch_no: '',
    expired_date: '',
    qty: 100,
    cost_price: 500,
    warehouse: 'DEPO_FARMASI',
    notes: '',
});
</script>

<template>
    <Head title="Farmasi & Inventori Obat (FEFO)" />
    <AdminLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Farmasi, Dispensing Resep &amp; Stok Obat FEFO</h1>
                <p class="text-sm text-slate-600 mt-1">Validasi E-Resep, dispensing First-Expired-First-Out (FEFO) anti-stok negatif &amp; anti-double dispense, penerimaan batch, dan stok opname.</p>
            </div>

            <div v-if="flashSuccess" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-900">{{ flashSuccess }}</div>
            <div v-if="flashError" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-900">{{ flashError }}</div>

            <div v-if="(alerts.low_stock || []).length || (alerts.near_expiry || []).length" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-xs">
                    <div class="font-bold text-amber-950 mb-1">Stok Obat Menipis (&le; Min. Stock): {{ alerts.low_stock.length }}</div>
                    <div v-for="m in alerts.low_stock" :key="m.id" class="text-amber-900">&bull; {{ m.name }} (Sisa: {{ m.batches_sum_stock_qty || 0 }} / Min: {{ m.min_stock }})</div>
                </div>
                <div class="rounded-2xl border border-rose-300 bg-rose-50 p-4 text-xs">
                    <div class="font-bold text-rose-950 mb-1">Batch Mendekati Kedaluwarsa (&le; 60 Hari): {{ alerts.near_expiry.length }}</div>
                    <div v-for="b in alerts.near_expiry" :key="b.id" class="text-rose-900">&bull; {{ b.medicine?.name }} Batch {{ b.batch_no }} (ED: {{ b.expired_date }}, Stok: {{ b.stock_qty }})</div>
                </div>
            </div>

            <div class="flex gap-2 border-b border-slate-200 pb-3">
                <button v-for="t in [['resep','Antrean E-Resep'],['stok','Batch & Stok FEFO'],['terima','Penerimaan Obat'],['log','Kartu Stok (Audit)']]" :key="t[0]" type="button" @click="activeTab = t[0]" class="rounded-xl px-4 py-2 text-xs font-bold cursor-pointer" :class="activeTab === t[0] ? 'bg-teal-800 text-white' : 'bg-white border border-slate-200 text-slate-700'">
                    {{ t[1] }}
                </button>
            </div>

            <!-- Tab Resep -->
            <div v-if="activeTab === 'resep'" class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                <div v-if="prescriptions.length === 0" class="p-8 text-center text-xs text-slate-500">Belum ada antrean resep elektronik.</div>
                <table v-else class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                    <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">No. Resep</th><th class="px-4 py-3 text-left">Pasien</th><th class="px-4 py-3 text-left">Item Obat</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="rx in prescriptions" :key="rx.id">
                            <td class="px-4 py-2.5 font-mono font-bold">{{ rx.prescription_no }}</td>
                            <td class="px-4 py-2.5 font-semibold">{{ rx.patient?.name }}</td>
                            <td class="px-4 py-2.5">
                                <div v-for="it in rx.items" :key="it.id">{{ it.medicine?.name }} &times; {{ it.qty }} ({{ it.dosage }})</div>
                            </td>
                            <td class="px-4 py-2.5"><span class="rounded bg-slate-100 px-2 py-0.5 font-bold">{{ rx.status }}</span></td>
                            <td class="px-4 py-2.5 text-right space-x-2">
                                <button v-if="rx.status === 'ORDERED'" type="button" @click="router.post(`/simrs/farmasi/prescription/${rx.id}/dispense`)" class="rounded-lg bg-teal-800 px-3 py-1.5 text-xs font-bold text-white cursor-pointer">Dispense (FEFO)</button>
                                <button v-if="rx.status === 'DISPENSED'" type="button" @click="router.post(`/simrs/farmasi/prescription/${rx.id}/return`, { reason: 'Retur pasien dari depo' })" class="text-rose-700 font-bold hover:underline cursor-pointer">Retur Obat</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Tab Stok & Batch -->
            <div v-if="activeTab === 'stok'" class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                    <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Obat</th><th class="px-4 py-3 text-left">Batch</th><th class="px-4 py-3 text-left">Expired Date</th><th class="px-4 py-3 text-left">Gudang</th><th class="px-4 py-3 text-right">Stok</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="b in batches" :key="b.id">
                            <td class="px-4 py-2.5 font-semibold">{{ b.medicine?.name }}</td>
                            <td class="px-4 py-2.5 font-mono">{{ b.batch_no }}</td>
                            <td class="px-4 py-2.5 font-mono">{{ b.expired_date }}</td>
                            <td class="px-4 py-2.5">{{ b.warehouse }}</td>
                            <td class="px-4 py-2.5 text-right font-mono font-bold">{{ b.stock_qty }} {{ b.medicine?.unit }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Tab Terima Obat -->
            <form v-if="activeTab === 'terima'" @submit.prevent="receiveForm.post('/simrs/farmasi/receive-stock', { onSuccess: () => receiveForm.reset('batch_no','notes') })" class="max-w-xl rounded-2xl border border-slate-200 bg-white p-6 space-y-3 text-xs">
                <h2 class="text-sm font-bold text-slate-900">Penerimaan Stok Obat Baru (Masuk Batch &amp; Jurnal Persediaan)</h2>
                <select v-model="receiveForm.medicine_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    <option v-for="m in medicines" :key="m.id" :value="m.id">{{ m.name }}</option>
                </select>
                <div class="grid grid-cols-2 gap-3">
                    <input v-model="receiveForm.batch_no" type="text" placeholder="Nomor Batch *" required class="rounded-lg border border-slate-300 px-3 py-2 font-mono" />
                    <input v-model="receiveForm.expired_date" type="date" required class="rounded-lg border border-slate-300 px-3 py-2" />
                    <input v-model="receiveForm.qty" type="number" min="1" placeholder="Jumlah *" required class="rounded-lg border border-slate-300 px-3 py-2" />
                    <input v-model="receiveForm.cost_price" type="number" min="0" placeholder="Harga Pokok Satuan *" required class="rounded-lg border border-slate-300 px-3 py-2" />
                </div>
                <button type="submit" :disabled="receiveForm.processing" class="rounded-xl bg-teal-800 px-5 py-2.5 font-bold text-white cursor-pointer">Terima Stok &amp; Catat Jurnal</button>
            </form>

            <!-- Tab Log Pergerakan -->
            <div v-if="activeTab === 'log'" class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                    <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Tipe</th><th class="px-4 py-3 text-left">Obat / Batch</th><th class="px-4 py-3 text-right">Delta</th><th class="px-4 py-3 text-right">Saldo</th><th class="px-4 py-3 text-left">Keterangan</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="mv in movements" :key="mv.id">
                            <td class="px-4 py-2.5 font-mono font-bold">{{ mv.movement_type }}</td>
                            <td class="px-4 py-2.5">{{ mv.medicine?.name }} ({{ mv.batch?.batch_no }})</td>
                            <td class="px-4 py-2.5 text-right font-mono font-bold" :class="mv.qty_delta < 0 ? 'text-rose-700' : 'text-emerald-700'">{{ mv.qty_delta > 0 ? `+${mv.qty_delta}` : mv.qty_delta }}</td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ mv.balance_after }}</td>
                            <td class="px-4 py-2.5 text-slate-600">{{ mv.notes }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AdminLayout>
</template>
