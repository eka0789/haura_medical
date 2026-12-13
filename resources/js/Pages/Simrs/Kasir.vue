<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    invoices: { type: Array, default: () => [] },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);

const activeInvoice = ref(props.invoices[0] || null);
const payForm = useForm({ amount: 0, method: 'CASH', idempotency_key: '', notes: '' });
const itemForm = useForm({ item_type: 'ACTION', description: '', qty: 1, unit_price: 50000 });
const formatRp = (v) => 'Rp ' + Number(v || 0).toLocaleString('id-ID');

const openPay = (inv) => {
    activeInvoice.value = inv;
    const rem = Math.max(0, Number(inv.total_amount) - Number(inv.paid_amount) - Number(inv.deposit_amount));
    payForm.amount = rem;
    payForm.idempotency_key = `PAY-${inv.id}-${Date.now()}`;
};

const printInvoice = () => window.print();
</script>

<template>
    <Head title="Kasir & Billing Pasien" />
    <AdminLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4 print:hidden">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Kasir &amp; Billing Terintegrasi</h1>
                    <p class="text-sm text-slate-600 mt-1">Konsolidasi tarif pendaftaran, konsultasi dokter, tindakan, kamar, farmasi, pembayaran idempoten, void, refund, dan jurnal otomatis.</p>
                </div>
                <button v-if="activeInvoice" type="button" @click="printInvoice" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold cursor-pointer">Cetak Bukti Invoice</button>
            </div>

            <div v-if="flashSuccess" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-900 print:hidden">{{ flashSuccess }}</div>
            <div v-if="flashError" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-900 print:hidden">{{ flashError }}</div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 tabular-nums">
                <div class="lg:col-span-5 rounded-2xl border border-slate-200 bg-white overflow-hidden print:hidden">
                    <div class="px-5 py-3 border-b border-slate-100 font-bold text-xs uppercase text-slate-600">Daftar Tagihan Pasien</div>
                    <div v-if="invoices.length === 0" class="p-8 text-center text-xs text-slate-500">Belum ada tagihan.</div>
                    <div v-else class="divide-y divide-slate-100 max-h-[70vh] overflow-y-auto">
                        <button v-for="inv in invoices" :key="inv.id" type="button" @click="openPay(inv)" class="w-full text-left px-5 py-3 hover:bg-slate-50 transition cursor-pointer" :class="activeInvoice?.id === inv.id ? 'bg-teal-50/70' : ''">
                            <div class="flex justify-between items-center text-xs font-bold">
                                <span class="font-mono text-slate-900">{{ inv.invoice_no }}</span>
                                <span class="rounded px-2 py-0.5 text-[10px]" :class="inv.status === 'PAID' ? 'bg-emerald-100 text-emerald-800' : inv.status === 'VOID' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800'">{{ inv.status }}</span>
                            </div>
                            <div class="text-xs text-slate-700 mt-0.5">{{ inv.patient?.name }} ({{ inv.visit?.visit_no }})</div>
                            <div class="flex justify-between text-[11px] font-mono text-slate-500 mt-1">
                                <span>Total: {{ formatRp(inv.total_amount) }}</span>
                                <span>Terbayar: {{ formatRp(inv.paid_amount) }}</span>
                            </div>
                        </button>
                    </div>
                </div>

                <div class="lg:col-span-7 space-y-4">
                    <div v-if="!activeInvoice" class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-xs text-slate-500">
                        Pilih salah satu invoice untuk melihat rincian dan memproses pembayaran.
                    </div>
                    <template v-else>
                        <div class="rounded-2xl border border-slate-200 bg-white p-6 space-y-4">
                            <div class="flex justify-between items-start border-b border-slate-200 pb-4">
                                <div>
                                    <div class="text-xs font-mono text-slate-500">{{ activeInvoice.invoice_no }}</div>
                                    <h2 class="text-lg font-bold text-slate-900">{{ activeInvoice.patient?.name }}</h2>
                                    <div class="text-xs text-slate-600">Penjamin: {{ activeInvoice.insurer?.name || 'Umum' }}</div>
                                </div>
                                <span class="rounded-lg bg-slate-900 px-3 py-1 text-xs font-bold text-white">{{ activeInvoice.status }}</span>
                            </div>

                            <table class="min-w-full divide-y divide-slate-100 text-xs">
                                <thead class="text-slate-500 font-bold uppercase"><tr><th class="py-2 text-left">Item</th><th class="py-2 text-right">Qty</th><th class="py-2 text-right">Subtotal</th></tr></thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="it in activeInvoice.items" :key="it.id"><td class="py-2">{{ it.description }} <span class="text-[10px] text-slate-400">({{ it.item_type }})</span></td><td class="py-2 text-right font-mono">{{ it.qty }}</td><td class="py-2 text-right font-mono">{{ formatRp(it.subtotal) }}</td></tr>
                                </tbody>
                            </table>

                            <div class="border-t border-slate-200 pt-3 space-y-1 text-xs font-mono">
                                <div class="flex justify-between"><span>Total Tagihan:</span><span class="font-bold">{{ formatRp(activeInvoice.total_amount) }}</span></div>
                                <div class="flex justify-between"><span>Deposit &amp; Terbayar:</span><span>{{ formatRp(Number(activeInvoice.paid_amount) + Number(activeInvoice.deposit_amount)) }}</span></div>
                                <div class="flex justify-between text-sm font-black text-teal-800 pt-1">
                                    <span>Sisa Tagihan:</span>
                                    <span>{{ formatRp(Math.max(0, Number(activeInvoice.total_amount) - Number(activeInvoice.paid_amount) - Number(activeInvoice.deposit_amount))) }}</span>
                                </div>
                            </div>

                            <form v-if="['OPEN','PARTIAL'].includes(activeInvoice.status)" @submit.prevent="payForm.post(`/simrs/kasir/invoice/${activeInvoice.id}/pay`)" class="border-t border-slate-100 pt-4 space-y-3 print:hidden">
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs">
                                    <input v-model="payForm.amount" type="number" step="0.01" min="0.01" required class="rounded-lg border border-slate-300 px-3 py-2 font-mono font-bold" />
                                    <select v-model="payForm.method" class="rounded-lg border border-slate-300 px-3 py-2">
                                        <option value="CASH">Tunai (CASH)</option><option value="TRANSFER">Transfer Bank</option><option value="QRIS">QRIS / Digital</option><option value="BPJS">Klaim BPJS</option>
                                    </select>
                                    <button type="submit" :disabled="payForm.processing" class="rounded-xl bg-teal-800 px-4 py-2 font-bold text-white hover:bg-teal-900 cursor-pointer">Proses Bayar</button>
                                </div>
                            </form>

                            <div v-if="activeInvoice.status !== 'VOID'" class="flex justify-end gap-2 pt-2 print:hidden">
                                <button v-if="Number(activeInvoice.paid_amount) === 0" type="button" @click="router.post(`/simrs/kasir/invoice/${activeInvoice.id}/void`, { reason: 'Void oleh kasir' })" class="text-xs font-bold text-rose-700 hover:underline cursor-pointer">Void Tagihan</button>
                                <button v-if="Number(activeInvoice.paid_amount) > 0" type="button" @click="router.post(`/simrs/kasir/invoice/${activeInvoice.id}/refund`, { amount: activeInvoice.paid_amount, reason: 'Refund kasir' })" class="text-xs font-bold text-amber-700 hover:underline cursor-pointer">Refund Penuh</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
