<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ConfirmActionModal from '@/Components/Simrs/ConfirmActionModal.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    invoices: { type: Array, default: () => [] },
});

const page = usePage();
const appName = computed(() => page.props.app_name || 'HAURA MEDICAL');
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);

// Reactive active invoice tracking (fixes stale state after payment/void/refund/discount)
const selectedInvoiceId = ref(props.invoices[0]?.id || null);
const activeInvoice = computed(() => {
    if (!props.invoices.length) return null;
    return props.invoices.find((i) => i.id === selectedInvoiceId.value) || props.invoices[0];
});

const payForm = useForm({ amount: 0, method: 'CASH', idempotency_key: '', notes: '' });
const itemForm = useForm({ item_type: 'ACTION', description: '', qty: 1, unit_price: 50000 });
const discountForm = useForm({ discount_amount: 0, deposit_amount: 0 });
const formatRp = (v) => 'Rp ' + Number(v || 0).toLocaleString('id-ID');

const syncFormsToActive = (inv) => {
    if (!inv) return;
    const rem = Math.max(0, Number(inv.total_amount) - Number(inv.paid_amount) - Number(inv.deposit_amount));
    payForm.amount = Number(rem.toFixed(2));
    payForm.idempotency_key = `PAY-${inv.id}-${Date.now()}`;
    discountForm.discount_amount = Number(inv.discount_amount || 0);
    discountForm.deposit_amount = 0;
};

watch(activeInvoice, (inv) => {
    syncFormsToActive(inv);
}, { immediate: true });

const selectInvoice = (inv) => {
    selectedInvoiceId.value = inv.id;
    syncFormsToActive(inv);
};

// Void & Refund Modals
const showVoidModal = ref(false);
const showRefundModal = ref(false);
const refundMethod = ref('CASH');
const processingModal = ref(false);

const confirmVoid = (reason) => {
    if (!activeInvoice.value) return;
    processingModal.value = true;
    router.post(`/simrs/kasir/invoice/${activeInvoice.value.id}/void`, { reason }, {
        onFinish: () => { processingModal.value = false; showVoidModal.value = false; },
    });
};

const confirmRefund = (reason) => {
    if (!activeInvoice.value) return;
    processingModal.value = true;
    router.post(`/simrs/kasir/invoice/${activeInvoice.value.id}/refund`, {
        amount: activeInvoice.value.paid_amount,
        method: refundMethod.value,
        reason,
    }, {
        onFinish: () => { processingModal.value = false; showRefundModal.value = false; },
    });
};

const remainingBalance = computed(() => {
    if (!activeInvoice.value) return 0;
    return Math.max(0, Number(activeInvoice.value.total_amount) - Number(activeInvoice.value.paid_amount) - Number(activeInvoice.value.deposit_amount));
});

const printInvoice = () => window.print();
</script>

<template>
    <Head title="Kasir & Billing Pasien" />
    <AdminLayout
        title="Kasir & Billing Terintegrasi"
        subtitle="Rincian biaya layanan, diskon & uang muka deposit, pembayaran idempoten, void, refund, dan kwitansi rumah sakit."
    >
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4 print:hidden">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-900">Loket Kasir &amp; Penyelesaian Tagihan</h1>
                    <p class="text-xs sm:text-sm text-slate-600 mt-0.5">Setiap pembayaran otomatis memposting jurnal double-entry dan menyelesaikan status kunjungan Rawat Jalan.</p>
                </div>
                <button v-if="activeInvoice" type="button" @click="printInvoice" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-800 hover:bg-slate-50 transition">
                    Cetak Kwitansi / Invoice
                </button>
            </div>

            <ToastBanner :success="flashSuccess" :error="flashError" />

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 tabular-nums">
                <!-- Daftar Tagihan -->
                <div class="lg:col-span-5 hospital-card overflow-hidden print:hidden h-fit">
                    <div class="px-5 py-3.5 border-b border-slate-100 font-bold text-xs uppercase tracking-wider text-slate-600 flex justify-between items-center">
                        <span>Daftar Tagihan Pasien</span>
                        <span class="font-mono text-slate-500">{{ invoices.length }}</span>
                    </div>
                    <EmptyState v-if="invoices.length === 0" title="Belum ada tagihan" description="Tagihan otomatis dibuat saat kunjungan pasien didaftarkan." />
                    <div v-else class="divide-y divide-slate-100 max-h-[72vh] overflow-y-auto">
                        <button
                            v-for="inv in invoices"
                            :key="inv.id"
                            type="button"
                            @click="selectInvoice(inv)"
                            class="w-full text-left px-5 py-3.5 hover:bg-slate-50 transition"
                            :class="activeInvoice?.id === inv.id ? 'bg-teal-50/75 border-l-4 border-l-teal-700' : ''"
                        >
                            <div class="flex justify-between items-center text-xs font-bold">
                                <span class="font-mono text-slate-900">{{ inv.invoice_no }}</span>
                                <StatusBadge :status="inv.status" />
                            </div>
                            <div class="text-xs font-semibold text-slate-800 mt-1">{{ inv.patient?.name }} <span class="font-mono text-slate-500 font-normal">({{ inv.visit?.visit_no }})</span></div>
                            <div class="flex justify-between text-[11px] font-mono text-slate-500 mt-1.5">
                                <span>Total: {{ formatRp(inv.total_amount) }}</span>
                                <span>Terbayar: {{ formatRp(Number(inv.paid_amount) + Number(inv.deposit_amount)) }}</span>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- Detail Invoice & Pembayaran -->
                <div class="lg:col-span-7 space-y-5">
                    <div v-if="!activeInvoice" class="hospital-card p-10">
                        <EmptyState title="Pilih Invoice" description="Pilih salah satu tagihan pasien di panel sebelah kiri untuk memproses pembayaran." />
                    </div>

                    <template v-else>
                        <div class="hospital-card p-6 space-y-5">
                            <!-- Print Header -->
                            <div class="hidden print:block border-b-2 border-slate-900 pb-3 mb-2">
                                <div class="text-base font-black uppercase">{{ appName }}</div>
                                <div class="text-xs text-slate-700">BUKTI PEMBAYARAN &amp; RINCIAN TAGIHAN PASIEN</div>
                            </div>

                            <div class="flex justify-between items-start border-b border-slate-200 pb-4">
                                <div>
                                    <div class="text-xs font-mono text-slate-500">{{ activeInvoice.invoice_no }}</div>
                                    <h2 class="text-lg font-bold text-slate-900">{{ activeInvoice.patient?.name }}</h2>
                                    <div class="text-xs text-slate-600 mt-0.5">
                                        No. RM: <span class="font-mono">{{ activeInvoice.patient?.medical_record_no }}</span> &bull; Penjamin: {{ activeInvoice.insurer?.name || 'Umum' }}
                                    </div>
                                </div>
                                <StatusBadge :status="activeInvoice.status" />
                            </div>

                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-slate-100 text-xs">
                                    <thead class="text-slate-500 font-bold uppercase bg-slate-50">
                                        <tr><th class="px-3 py-2 text-left">Item Layanan</th><th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2 text-right">Subtotal</th></tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <tr v-for="it in activeInvoice.items" :key="it.id">
                                            <td class="px-3 py-2.5">
                                                <span class="font-medium text-slate-900">{{ it.description }}</span>
                                                <span class="ml-1.5 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-mono text-slate-500">{{ it.item_type }}</span>
                                            </td>
                                            <td class="px-3 py-2.5 text-right font-mono">{{ it.qty }}</td>
                                            <td class="px-3 py-2.5 text-right font-mono font-semibold">{{ formatRp(it.subtotal) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="border-t border-slate-200 pt-3.5 space-y-1.5 text-xs font-mono">
                                <div class="flex justify-between text-slate-600"><span>Subtotal:</span><span>{{ formatRp(activeInvoice.subtotal) }}</span></div>
                                <div v-if="Number(activeInvoice.discount_amount) > 0" class="flex justify-between text-emerald-700"><span>Diskon:</span><span>- {{ formatRp(activeInvoice.discount_amount) }}</span></div>
                                <div class="flex justify-between text-slate-900 font-bold"><span>Total Tagihan:</span><span>{{ formatRp(activeInvoice.total_amount) }}</span></div>
                                <div class="flex justify-between text-slate-600"><span>Deposit &amp; Terbayar:</span><span>{{ formatRp(Number(activeInvoice.paid_amount) + Number(activeInvoice.deposit_amount)) }}</span></div>
                                <div class="flex justify-between text-sm font-black text-teal-800 pt-1.5 border-t border-slate-100">
                                    <span>Sisa Tagihan:</span>
                                    <span>{{ formatRp(remainingBalance) }}</span>
                                </div>
                            </div>

                            <!-- Form Pembayaran -->
                            <form
                                v-if="['OPEN', 'PARTIAL'].includes(activeInvoice.status)"
                                @submit.prevent="payForm.post(`/simrs/kasir/invoice/${activeInvoice.id}/pay`)"
                                class="border-t border-slate-100 pt-4 space-y-3 print:hidden"
                            >
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600">Proses Pelunasan / Cicilan</h3>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 text-xs">
                                    <div class="space-y-1">
                                        <label class="block text-[11px] font-semibold text-slate-600">Nominal Bayar (Rp)</label>
                                        <input v-model="payForm.amount" type="number" step="0.01" min="0.01" required class="hospital-input font-mono font-bold" />
                                    </div>
                                    <div class="space-y-1">
                                        <label class="block text-[11px] font-semibold text-slate-600">Metode Pembayaran</label>
                                        <select v-model="payForm.method" class="hospital-input">
                                            <option value="CASH">Tunai (CASH)</option>
                                            <option value="TRANSFER">Transfer Bank</option>
                                            <option value="QRIS">QRIS / Digital</option>
                                            <option value="BPJS">Klaim BPJS</option>
                                        </select>
                                    </div>
                                    <div class="flex items-end">
                                        <button type="submit" :disabled="payForm.processing" class="hospital-btn-primary w-full py-2.5">
                                            {{ payForm.processing ? 'Memproses...' : 'Proses Bayar' }}
                                        </button>
                                    </div>
                                </div>
                            </form>

                            <!-- Void & Refund Actions -->
                            <div v-if="activeInvoice.status !== 'VOID'" class="flex justify-end gap-4 pt-2 border-t border-slate-100 print:hidden">
                                <button v-if="Number(activeInvoice.paid_amount) === 0" type="button" @click="showVoidModal = true" class="text-xs font-bold text-rose-700 hover:underline">
                                    Void Tagihan
                                </button>
                                <button v-if="Number(activeInvoice.paid_amount) > 0" type="button" @click="showRefundModal = true" class="text-xs font-bold text-amber-700 hover:underline">
                                    Refund Pembayaran
                                </button>
                            </div>
                        </div>

                        <!-- Tambah Item & Diskon/Deposit (untuk tagihan OPEN/PARTIAL) -->
                        <div v-if="['OPEN', 'PARTIAL'].includes(activeInvoice.status)" class="grid grid-cols-1 md:grid-cols-2 gap-4 print:hidden">
                            <form @submit.prevent="itemForm.post(`/simrs/kasir/invoice/${activeInvoice.id}/item`, { onSuccess: () => itemForm.reset('description') })" class="hospital-card p-5 space-y-3 text-xs">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Tambah Item Biaya Tambahan</h3>
                                <select v-model="itemForm.item_type" class="hospital-input">
                                    <option value="ACTION">Tindakan Medis</option>
                                    <option value="LAB">Laboratorium</option>
                                    <option value="RADIOLOGY">Radiologi</option>
                                    <option value="ROOM">Tambahan Kamar</option>
                                    <option value="ADMIN">Administrasi</option>
                                </select>
                                <input v-model="itemForm.description" type="text" required placeholder="Nama layanan / tindakan *" class="hospital-input" />
                                <div class="grid grid-cols-2 gap-2">
                                    <input v-model="itemForm.qty" type="number" min="1" required placeholder="Qty" class="hospital-input font-mono" />
                                    <input v-model="itemForm.unit_price" type="number" min="0" required placeholder="Harga satuan" class="hospital-input font-mono" />
                                </div>
                                <button type="submit" :disabled="itemForm.processing" class="w-full rounded-xl bg-slate-900 py-2 text-xs font-bold text-white hover:bg-slate-800">
                                    + Tambah ke Invoice
                                </button>
                            </form>

                            <form @submit.prevent="discountForm.post(`/simrs/kasir/invoice/${activeInvoice.id}/discount`, { onSuccess: () => discountForm.reset('deposit_amount') })" class="hospital-card p-5 space-y-3 text-xs">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Diskon &amp; Uang Muka Deposit</h3>
                                <div class="space-y-1">
                                    <label class="block text-[11px] font-semibold text-slate-600">Diskon Total (Rp)</label>
                                    <input v-model="discountForm.discount_amount" type="number" min="0" required class="hospital-input font-mono" />
                                </div>
                                <div class="space-y-1">
                                    <label class="block text-[11px] font-semibold text-slate-600">Tambah Deposit Pasien (Rp)</label>
                                    <input v-model="discountForm.deposit_amount" type="number" min="0" class="hospital-input font-mono" />
                                </div>
                                <button type="submit" :disabled="discountForm.processing" class="w-full rounded-xl border border-teal-700 bg-teal-50 py-2 text-xs font-bold text-teal-900 hover:bg-teal-100">
                                    Terapkan Diskon / Deposit
                                </button>
                            </form>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Modals Void & Refund -->
            <ConfirmActionModal
                :open="showVoidModal"
                :title="`Void Tagihan ${activeInvoice?.invoice_no || ''}`"
                description="Tagihan akan dibatalkan permanen dan tidak dapat menerima pembayaran lagi."
                confirm-label="Ya, Void Tagihan"
                variant="rose"
                require-reason
                reason-label="Alasan Void Resmi"
                :processing="processingModal"
                @close="showVoidModal = false"
                @confirm="confirmVoid"
            />

            <ConfirmActionModal
                :open="showRefundModal"
                :title="`Refund Pembayaran ${activeInvoice?.invoice_no || ''}`"
                :description="`Total terbayar yang akan dikembalikan: ${formatRp(activeInvoice?.paid_amount)}. Jurnal reversal akan otomatis diposting.`"
                confirm-label="Proses Refund"
                variant="amber"
                require-reason
                reason-label="Alasan Refund Resmi"
                :processing="processingModal"
                @close="showRefundModal = false"
                @confirm="confirmRefund"
            >
                <div class="space-y-1 text-xs">
                    <label class="block font-semibold text-slate-700">Rekening / Metode Pengembalian</label>
                    <select v-model="refundMethod" class="hospital-input">
                        <option value="CASH">Kas Tunai (1101)</option>
                        <option value="TRANSFER">Transfer Bank (1102)</option>
                        <option value="QRIS">QRIS / Bank Operasional (1102)</option>
                        <option value="BPJS">Koreksi Piutang BPJS (1103)</option>
                    </select>
                </div>
            </ConfirmActionModal>
        </div>
    </AdminLayout>
</template>
