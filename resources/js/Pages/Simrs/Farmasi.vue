<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ConfirmActionModal from '@/Components/Simrs/ConfirmActionModal.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    prescriptions: { type: Array, default: () => [] },
    medicines: { type: Array, default: () => [] },
    batches: { type: Array, default: () => [] },
    movements: { type: Array, default: () => [] },
    suppliers: { type: Array, default: () => [] },
    alerts: { type: Object, default: () => ({ low_stock: [], near_expiry: [] }) },
    purchaseOrders: { type: Array, default: () => [] },
    transfers: { type: Array, default: () => [] },
    sipnapSummary: { type: Object, default: () => ({ narcotics_count: 0, high_alert_count: 0, lasa_count: 0, items: [] }) },
});

const transferForm = useForm({
    medicine_id: props.medicines[0]?.id || '',
    from_warehouse: 'DEPO_FARMASI',
    to_warehouse: 'DEPO_IGD',
    qty: 10,
    notes: 'Distribusi stok depo',
});

const poForm = useForm({
    supplier_id: props.suppliers[0]?.id || '',
    warehouse: 'GUDANG_UTAMA',
    notes: '',
    items: [{ medicine_id: props.medicines[0]?.id || '', qty: 100, unit_cost: props.medicines[0]?.cost_price || 500 }],
});

const page = usePage();
const activeTab = ref('resep');
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);
const userPerms = computed(() => page.props.auth?.user?.permissions ?? []);
const isSuperadmin = computed(() => Boolean(page.props.auth?.user?.is_superadmin));
const can = (perm) => isSuperadmin.value || userPerms.value.includes(perm);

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

const dispenseTarget = ref(null);
const returnTarget = ref(null);
const processingAction = ref(false);

const confirmDispense = () => {
    if (!dispenseTarget.value) return;
    processingAction.value = true;
    router.post(`/simrs/farmasi/prescription/${dispenseTarget.value.id}/dispense`, {}, {
        onFinish: () => { processingAction.value = false; dispenseTarget.value = null; },
    });
};

const confirmReturn = (reason) => {
    if (!returnTarget.value) return;
    processingAction.value = true;
    router.post(`/simrs/farmasi/prescription/${returnTarget.value.id}/return`, { reason }, {
        onFinish: () => { processingAction.value = false; returnTarget.value = null; },
    });
};

const opnameTarget = ref(null);
const opnameForm = useForm({ actual_qty: 0, notes: '' });
const openOpname = (batch) => {
    opnameTarget.value = batch;
    opnameForm.actual_qty = batch.stock_qty;
    opnameForm.notes = '';
};
const submitOpname = () => {
    if (!opnameTarget.value) return;
    opnameForm.post(`/simrs/farmasi/batch/${opnameTarget.value.id}/opname`, {
        onSuccess: () => { opnameTarget.value = null; opnameForm.reset('notes'); },
    });
};

const daysUntilExpiry = (dateStr) => {
    if (!dateStr) return 999;
    const diff = new Date(dateStr).getTime() - Date.now();
    return Math.ceil(diff / (1000 * 60 * 60 * 24));
};
</script>

<template>
    <Head title="Farmasi & Inventori Obat (FEFO)" />
    <AdminLayout
        title="Instalasi Farmasi & Inventori FEFO"
        subtitle="Dispensing E-Resep First-Expired-First-Out, retur obat terintegrasi HPP/billing, penerimaan batch, dan stok opname."
    >
        <div class="space-y-6">
            <ToastBanner :success="flashSuccess" :error="flashError" />

            <div v-if="(alerts.low_stock || []).length || (alerts.near_expiry || []).length" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-xs">
                    <div class="font-bold text-amber-950 mb-1.5">Stok Obat Menipis (&le; Min. Stock): {{ alerts.low_stock.length }}</div>
                    <div v-for="m in alerts.low_stock" :key="m.id" class="text-amber-900 py-0.5">&bull; {{ m.name }} (Sisa: <strong>{{ m.batches_sum_stock_qty || 0 }}</strong> / Min: {{ m.min_stock }})</div>
                </div>
                <div class="rounded-2xl border border-rose-300 bg-rose-50 p-4 text-xs">
                    <div class="font-bold text-rose-950 mb-1.5">Batch Mendekati Kedaluwarsa (&le; 60 Hari): {{ alerts.near_expiry.length }}</div>
                    <div v-for="b in alerts.near_expiry" :key="b.id" class="text-rose-900 py-0.5">&bull; {{ b.medicine?.name }} Batch <span class="font-mono">{{ b.batch_no }}</span> (ED: {{ b.expired_date }}, Stok: {{ b.stock_qty }})</div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
                <button
                    v-for="t in [['resep','Antrean E-Resep'],['stok','Batch & Stok Opname'],['terima','Penerimaan Obat'],['mutasi','Mutasi & PO Supplier'],['sipnap','High-Alert / LASA / SIPNAP'],['log','Kartu Stok (Audit)']]"
                    :key="t[0]"
                    type="button"
                    @click="activeTab = t[0]"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === t[0] ? 'bg-teal-700 text-white shadow-2xs' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                >
                    {{ t[1] }}
                </button>
            </div>

            <!-- Tab Resep -->
            <div v-if="activeTab === 'resep'" class="hospital-card overflow-hidden">
                <EmptyState v-if="prescriptions.length === 0" title="Belum ada antrean E-Resep" description="Resep yang dikirim dokter dari RME akan muncul di sini untuk dispensing FEFO." />
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                            <tr><th class="px-4 py-3 text-left">No. Resep</th><th class="px-4 py-3 text-left">Pasien</th><th class="px-4 py-3 text-left">Item Obat</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="rx in prescriptions" :key="rx.id" class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-mono font-bold whitespace-nowrap">{{ rx.prescription_no }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900">{{ rx.patient?.name }}</div>
                                    <div class="text-[10px] font-mono text-slate-500">{{ rx.patient?.medical_record_no }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div v-for="it in rx.items" :key="it.id">{{ it.medicine?.name }} &times; {{ it.qty }} <span class="text-slate-500">({{ it.dosage }})</span></div>
                                </td>
                                <td class="px-4 py-3"><StatusBadge :status="rx.status" /></td>
                                <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                                    <a
                                        v-if="can('simrs.print.clinical')"
                                        :href="`/simrs/print/pharmacy-labels/${rx.id}`"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-[11px] font-bold text-slate-700 hover:bg-slate-50 transition"
                                    >
                                        Cetak E-Etiket
                                    </a>
                                    <button v-if="rx.status === 'ORDERED'" type="button" @click="dispenseTarget = rx" class="hospital-btn-primary px-3 py-1.5">
                                        Dispense (FEFO)
                                    </button>
                                    <button v-if="rx.status === 'DISPENSED'" type="button" @click="returnTarget = rx" class="text-rose-700 font-bold hover:underline">
                                        Retur Obat
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tab Stok & Batch + Opname -->
            <div v-if="activeTab === 'stok'" class="hospital-card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                            <tr><th class="px-4 py-3 text-left">Obat</th><th class="px-4 py-3 text-left">Batch</th><th class="px-4 py-3 text-left">Expired Date</th><th class="px-4 py-3 text-left">Gudang</th><th class="px-4 py-3 text-right">Stok</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="b in batches" :key="b.id" class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ b.medicine?.name }}</td>
                                <td class="px-4 py-3 font-mono">{{ b.batch_no }}</td>
                                <td class="px-4 py-3 font-mono whitespace-nowrap">
                                    <span>{{ b.expired_date }}</span>
                                    <span v-if="daysUntilExpiry(b.expired_date) <= 30" class="ml-2 rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-bold text-rose-800">≤30h</span>
                                    <span v-else-if="daysUntilExpiry(b.expired_date) <= 60" class="ml-2 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-800">≤60h</span>
                                </td>
                                <td class="px-4 py-3">{{ b.warehouse }}</td>
                                <td class="px-4 py-3 text-right font-mono font-bold">{{ b.stock_qty }} {{ b.medicine?.unit }}</td>
                                <td class="px-4 py-3 text-right">
                                    <button type="button" @click="openOpname(b)" class="text-teal-700 font-bold hover:underline">Stok Opname</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tab Terima Obat -->
            <form v-if="activeTab === 'terima'" @submit.prevent="receiveForm.post('/simrs/farmasi/receive-stock', { onSuccess: () => receiveForm.reset('batch_no','notes') })" class="max-w-xl hospital-card p-6 space-y-4 text-xs">
                <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2.5">Penerimaan Stok Obat Baru (Masuk Batch &amp; Jurnal Persediaan)</h2>
                <div class="space-y-1">
                    <label class="block font-semibold text-slate-700">Nama Obat <span class="text-rose-600">*</span></label>
                    <select v-model="receiveForm.medicine_id" required class="hospital-input">
                        <option v-for="m in medicines" :key="m.id" :value="m.id">{{ m.name }}</option>
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Supplier</label>
                        <select v-model="receiveForm.supplier_id" class="hospital-input">
                            <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Gudang Tujuan</label>
                        <select v-model="receiveForm.warehouse" class="hospital-input">
                            <option value="DEPO_FARMASI">Depo Farmasi</option>
                            <option value="GUDANG_UTAMA">Gudang Utama</option>
                            <option value="DEPO_IGD">Depo IGD</option>
                            <option value="DEPO_OK">Depo Kamar Operasi (OK)</option>
                            <option value="DEPO_RANAP">Depo Rawat Inap</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Nomor Batch <span class="text-rose-600">*</span></label>
                        <input v-model="receiveForm.batch_no" type="text" placeholder="cth: PCT-27C" required class="hospital-input font-mono" />
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Tanggal Kedaluwarsa <span class="text-rose-600">*</span></label>
                        <input v-model="receiveForm.expired_date" type="date" required class="hospital-input" />
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Jumlah Terima <span class="text-rose-600">*</span></label>
                        <input v-model="receiveForm.qty" type="number" min="1" required class="hospital-input font-mono" />
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Harga Pokok Satuan (Rp) <span class="text-rose-600">*</span></label>
                        <input v-model="receiveForm.cost_price" type="number" min="0" required class="hospital-input font-mono" />
                    </div>
                </div>
                <button type="submit" :disabled="receiveForm.processing" class="hospital-btn-primary px-5 py-2.5">
                    {{ receiveForm.processing ? 'Menyimpan...' : 'Terima Stok & Catat Jurnal' }}
                </button>
            </form>

            <!-- Tab Mutasi Antar-Depo & PO Supplier -->
            <div v-if="activeTab === 'mutasi'" class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
                <form @submit.prevent="transferForm.post('/simrs/farmasi/transfer')" class="hospital-card p-5 space-y-3">
                    <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">Mutasi Antar-Gudang / Depo (FEFO)</h2>
                    <select v-model="transferForm.medicine_id" class="hospital-input">
                        <option v-for="m in medicines" :key="m.id" :value="m.id">{{ m.name }}</option>
                    </select>
                    <div class="grid grid-cols-2 gap-2.5">
                        <select v-model="transferForm.from_warehouse" class="hospital-input">
                            <option value="GUDANG_UTAMA">Gudang Utama</option>
                            <option value="DEPO_FARMASI">Depo Farmasi</option>
                            <option value="DEPO_IGD">Depo IGD</option>
                            <option value="DEPO_OK">Depo OK</option>
                            <option value="DEPO_RANAP">Depo Ranap</option>
                        </select>
                        <select v-model="transferForm.to_warehouse" class="hospital-input">
                            <option value="DEPO_IGD">Depo IGD</option>
                            <option value="DEPO_OK">Depo OK</option>
                            <option value="DEPO_RANAP">Depo Ranap</option>
                            <option value="DEPO_FARMASI">Depo Farmasi</option>
                            <option value="GUDANG_UTAMA">Gudang Utama</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <input v-model="transferForm.qty" type="number" min="1" class="hospital-input font-mono" />
                        <input v-model="transferForm.notes" type="text" required placeholder="Alasan mutasi..." class="hospital-input" />
                    </div>
                    <button type="submit" :disabled="transferForm.processing" class="hospital-btn-primary w-full py-2">Kirim Mutasi Stok</button>
                </form>

                <div class="hospital-card p-5 space-y-4">
                    <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">Purchase Order (PO) Supplier</h2>
                    <form @submit.prevent="poForm.post('/simrs/farmasi/purchase-orders')" class="space-y-2.5">
                        <div class="grid grid-cols-2 gap-2">
                            <select v-model="poForm.supplier_id" class="hospital-input">
                                <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                            </select>
                            <select v-model="poForm.warehouse" class="hospital-input">
                                <option value="GUDANG_UTAMA">Gudang Utama</option>
                                <option value="DEPO_FARMASI">Depo Farmasi</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <select v-model="poForm.items[0].medicine_id" class="col-span-2 hospital-input">
                                <option v-for="m in medicines" :key="m.id" :value="m.id">{{ m.name }}</option>
                            </select>
                            <input v-model="poForm.items[0].qty" type="number" min="1" class="hospital-input font-mono" />
                        </div>
                        <button type="submit" :disabled="poForm.processing" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white hover:bg-slate-800">Buat PO Supplier</button>
                    </form>
                    <div class="divide-y divide-slate-100">
                        <div v-for="po in purchaseOrders" :key="po.id" class="py-2 flex items-center justify-between gap-2">
                            <div>
                                <div class="font-mono font-bold">{{ po.po_no }} &bull; {{ po.supplier?.name }}</div>
                                <div class="text-[11px] text-slate-500">Total: Rp {{ Number(po.total_amount).toLocaleString('id-ID') }} &bull; {{ po.status }}</div>
                            </div>
                            <button v-if="po.status === 'ORDERED'" type="button" @click="router.post(`/simrs/farmasi/purchase-orders/${po.id}/receive`)" class="text-teal-700 font-bold hover:underline">
                                Terima Barang
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab SIPNAP / High-Alert / LASA -->
            <div v-if="activeTab === 'sipnap'" class="hospital-card p-5 space-y-4 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Pelaporan Narkotika &amp; Keselamatan Obat (SKP 3)</h2>
                        <p class="text-[11px] text-slate-500">Format CSV resmi pelaporan SIPNAP Kemenkes beserta inventori High-Alert &amp; LASA.</p>
                    </div>
                    <a
                        v-if="can('simrs.farmasi.view')"
                        href="/simrs/farmasi/sipnap-export"
                        class="hospital-btn-primary shrink-0"
                    >
                        Unduh CSV SIPNAP
                    </a>
                </div>
                <div class="grid grid-cols-3 gap-3 tabular-nums">
                    <div class="rounded-xl bg-rose-50 border border-rose-200 p-3 font-bold text-rose-900">Narkotika (SIPNAP): {{ sipnapSummary.narcotics_count }}</div>
                    <div class="rounded-xl bg-amber-50 border border-amber-200 p-3 font-bold text-amber-900">Obat High-Alert: {{ sipnapSummary.high_alert_count }}</div>
                    <div class="rounded-xl bg-sky-50 border border-sky-200 p-3 font-bold text-sky-900">Obat LASA: {{ sipnapSummary.lasa_count }}</div>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 tabular-nums">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                            <tr><th class="px-4 py-2.5 text-left">Obat</th><th class="px-4 py-2.5 text-left">Klasifikasi Keselamatan</th><th class="px-4 py-2.5 text-right">Stok Total</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="m in sipnapSummary.items || []" :key="m.id">
                                <td class="px-4 py-2.5 font-semibold">{{ m.name }}</td>
                                <td class="px-4 py-2.5 space-x-1">
                                    <span v-if="m.is_narcotic" class="rounded bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800">NARKOTIKA</span>
                                    <span v-if="m.is_high_alert" class="rounded bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900">HIGH-ALERT</span>
                                    <span v-if="m.is_lasa" class="rounded bg-sky-100 px-2 py-0.5 text-[10px] font-bold text-sky-800">LASA</span>
                                </td>
                                <td class="px-4 py-2.5 text-right font-mono font-bold">{{ m.batches_sum_stock_qty || 0 }} {{ m.unit }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tab Log Pergerakan -->
            <div v-if="activeTab === 'log'" class="hospital-card overflow-hidden">
                <EmptyState v-if="movements.length === 0" title="Belum ada pergerakan stok" description="Penerimaan batch, dispensing, retur, dan opname akan tercatat permanen di sini." />
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                            <tr><th class="px-4 py-3 text-left">Tipe</th><th class="px-4 py-3 text-left">Obat / Batch</th><th class="px-4 py-3 text-right">Delta</th><th class="px-4 py-3 text-right">Saldo</th><th class="px-4 py-3 text-left">Keterangan</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="mv in movements" :key="mv.id" class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-mono font-bold">{{ mv.movement_type }}</td>
                                <td class="px-4 py-3">{{ mv.medicine?.name }} ({{ mv.batch?.batch_no }})</td>
                                <td class="px-4 py-3 text-right font-mono font-bold" :class="mv.qty_delta < 0 ? 'text-rose-700' : 'text-emerald-700'">{{ mv.qty_delta > 0 ? `+${mv.qty_delta}` : mv.qty_delta }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ mv.balance_after }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ mv.notes }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Modals -->
            <ConfirmActionModal
                :open="Boolean(dispenseTarget)"
                :title="`Dispense Resep ${dispenseTarget?.prescription_no || ''} (FEFO)?`"
                :description="`Pasien: ${dispenseTarget?.patient?.name || '-'}. Stok batch paling cepat kedaluwarsa akan dipotong, tagihan & jurnal HPP dicatat otomatis.`"
                confirm-label="Ya, Serahkan Obat (FEFO)"
                variant="teal"
                :processing="processingAction"
                @close="dispenseTarget = null"
                @confirm="confirmDispense"
            />

            <ConfirmActionModal
                :open="Boolean(returnTarget)"
                :title="`Retur Obat Resep ${returnTarget?.prescription_no || ''}`"
                :description="`Stok akan dikembalikan ke batch asal, jurnal HPP dibalik, dan tagihan obat pada invoice terbuka dikreditkan.`"
                confirm-label="Proses Retur Obat"
                variant="rose"
                require-reason
                reason-label="Alasan Retur Resmi"
                reason-placeholder="Contoh: Pasien batal menebus / penggantian terapi dokter"
                :processing="processingAction"
                @close="returnTarget = null"
                @confirm="confirmReturn"
            />

            <ConfirmActionModal
                :open="Boolean(opnameTarget)"
                :title="`Stok Opname Batch ${opnameTarget?.batch_no || ''}`"
                :description="`${opnameTarget?.medicine?.name || ''} — Stok sistem saat ini: ${opnameTarget?.stock_qty ?? 0} ${opnameTarget?.medicine?.unit || ''}`"
                confirm-label="Simpan Hasil Opname"
                variant="amber"
                :processing="opnameForm.processing"
                @close="opnameTarget = null"
                @confirm="submitOpname"
            >
                <div class="space-y-3 text-xs">
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Jumlah Fisik Aktual <span class="text-rose-600">*</span></label>
                        <input v-model="opnameForm.actual_qty" type="number" min="0" required class="hospital-input font-mono font-bold" />
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Catatan / Berita Acara Opname <span class="text-rose-600">*</span></label>
                        <input v-model="opnameForm.notes" type="text" required placeholder="Alasan selisih fisik / hasil SO rutin" class="hospital-input" />
                    </div>
                </div>
            </ConfirmActionModal>
        </div>
    </AdminLayout>
</template>
