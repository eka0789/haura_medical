<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ConfirmActionModal from '@/Components/Simrs/ConfirmActionModal.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    filters: { type: Object, default: () => ({ type: 'ALL', critical: false }) },
    orders: { type: Array, default: () => [] },
    activeVisits: { type: Array, default: () => [] },
    tariffs: { type: Array, default: () => [] },
    stats: { type: Object, default: () => ({}) },
});

const page = usePage();
const appName = computed(() => page.props.app_name || 'HAURA MEDICAL');
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);
const userPerms = computed(() => page.props.auth?.user?.permissions ?? []);
const isSuperadmin = computed(() => Boolean(page.props.auth?.user?.is_superadmin));
const can = (perm) => isSuperadmin.value || userPerms.value.includes(perm);

const orderForm = useForm({
    visit_id: props.activeVisits[0]?.id || '',
    order_type: 'LAB',
    priority: 'ROUTINE',
    tariff_id: '',
    test_name: '',
    clinical_notes: '',
});

const filteredTariffs = computed(() =>
    props.tariffs.filter((t) => t.category === orderForm.order_type)
);

const syncTariffName = () => {
    const chosen = props.tariffs.find((t) => Number(t.id) === Number(orderForm.tariff_id));
    if (chosen) {
        orderForm.test_name = chosen.name;
    }
};

const applyFilter = (type, critical = false) => {
    router.get('/simrs/penunjang', { type, critical: critical ? 1 : 0 }, { preserveState: true });
};

// Result modal state
const resultTarget = ref(null);
const resultForm = useForm({
    result_summary: '',
    is_critical: false,
    result_items: [
        { parameter: 'Hemoglobin', value: '', unit: 'g/dL', reference_range: '12.0 - 16.0', flag: 'NORMAL' },
    ],
});

const openResultModal = (order) => {
    resultTarget.value = order;
    resultForm.result_summary = order.result_summary || '';
    resultForm.is_critical = Boolean(order.is_critical);
    resultForm.result_items = Array.isArray(order.result_items) && order.result_items.length
        ? order.result_items.map((x) => ({ ...x }))
        : [
            order.order_type === 'LAB'
                ? { parameter: 'Hemoglobin', value: '', unit: 'g/dL', reference_range: '12.0 - 16.0', flag: 'NORMAL' }
                : { parameter: 'Kesan Radiologi', value: '', unit: '-', reference_range: 'Cor & Pulmo Normal', flag: 'NORMAL' },
        ];
};

const addResultRow = () => {
    resultForm.result_items.push({ parameter: '', value: '', unit: '', reference_range: '', flag: 'NORMAL' });
};

const removeResultRow = (idx) => {
    if (resultForm.result_items.length > 1) {
        resultForm.result_items.splice(idx, 1);
    }
};

const submitResult = () => {
    if (!resultTarget.value) return;
    resultForm.post(`/simrs/penunjang/orders/${resultTarget.value.id}/result`, {
        onSuccess: () => {
            resultTarget.value = null;
        },
    });
};

// Cancel / Verify confirmation
const cancelTarget = ref(null);
const cancelling = ref(false);
const confirmCancel = (reason) => {
    if (!cancelTarget.value) return;
    cancelling.value = true;
    router.post(`/simrs/penunjang/orders/${cancelTarget.value.id}/cancel`, { reason }, {
        onFinish: () => {
            cancelling.value = false;
            cancelTarget.value = null;
        },
    });
};

const verifyTarget = ref(null);
const verifying = ref(false);
const confirmVerify = () => {
    if (!verifyTarget.value) return;
    verifying.value = true;
    router.post(`/simrs/penunjang/orders/${verifyTarget.value.id}/verify`, {}, {
        onFinish: () => {
            verifying.value = false;
            verifyTarget.value = null;
        },
    });
};

// Print view
const printOrder = ref(null);
const triggerPrint = (order) => {
    printOrder.value = order;
    setTimeout(() => window.print(), 80);
};

// HL7 ORM^O01 Preview Modal
const hl7Modal = ref(null);
const openHl7Orm = async (order) => {
    hl7Modal.value = { order, order_no: order.order_no, payload: '', loading: true, error: '', copied: false };
    try {
        const res = await axios.get(`/simrs/penunjang/orders/${order.id}/hl7-orm`);
        if (hl7Modal.value) {
            hl7Modal.value.payload = String(res.data?.hl7_payload || '').replace(/\r/g, '\n');
            hl7Modal.value.loading = false;
        }
    } catch (err) {
        if (hl7Modal.value) {
            hl7Modal.value.error = err.response?.data?.message || 'Gagal memuat pesan HL7 ORM^O01.';
            hl7Modal.value.loading = false;
        }
    }
};

const copyHl7Payload = async () => {
    if (!hl7Modal.value?.payload) return;
    try {
        await navigator.clipboard?.writeText(hl7Modal.value.payload);
        hl7Modal.value.copied = true;
        setTimeout(() => {
            if (hl7Modal.value) hl7Modal.value.copied = false;
        }, 1800);
    } catch {
        // ignore clipboard unavailability
    }
};

const handleEsc = (e) => {
    if (e.key === 'Escape') {
        hl7Modal.value = null;
        resultTarget.value = null;
    }
};

onMounted(() => window.addEventListener('keydown', handleEsc));
onBeforeUnmount(() => window.removeEventListener('keydown', handleEsc));
</script>

<template>
    <Head title="Penunjang Medis (Lab & Radiologi)" />
    <AdminLayout
        title="Instalasi Penunjang Medis (LIS / RIS)"
        subtitle="Permintaan pemeriksaan laboratorium & radiologi, input nilai terstruktur, peringatan nilai kritis, dan pengesahan hasil."
    >
        <div class="space-y-6">
            <ToastBanner :success="flashSuccess" :error="flashError" />

            <!-- KPI Cards (Hidden when printing) -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 print:hidden">
                <div class="hospital-card p-4">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Antrean Order</div>
                    <div class="mt-1 text-2xl font-black text-slate-900 tabular-nums">{{ stats.pending_count ?? 0 }}</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">Menunggu pemeriksaan</div>
                </div>
                <div class="hospital-card p-4">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Perlu Verifikasi</div>
                    <div class="mt-1 text-2xl font-black text-amber-700 tabular-nums">{{ stats.completed_unverified ?? 0 }}</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">Hasil diinput, belum dikunci</div>
                </div>
                <div class="hospital-card p-4 border-rose-200 bg-rose-50/40">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-rose-700">Nilai Kritis</div>
                    <div class="mt-1 text-2xl font-black text-rose-700 tabular-nums">{{ stats.critical_count ?? 0 }}</div>
                    <div class="text-[11px] text-rose-600 mt-0.5">Perlu eskalasi DPJP segera</div>
                </div>
                <div class="hospital-card p-4">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-teal-700">Terverifikasi Hari Ini</div>
                    <div class="mt-1 text-2xl font-black text-teal-800 tabular-nums">{{ stats.verified_today ?? 0 }}</div>
                    <div class="text-[11px] text-slate-500 mt-0.5">Hasil resmi sah &amp; terkunci</div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 print:hidden">
                <!-- Form Order Baru -->
                <form
                    v-if="can('simrs.penunjang.order')"
                    @submit.prevent="orderForm.post('/simrs/penunjang/orders', { onSuccess: () => orderForm.reset('tariff_id','test_name','clinical_notes') })"
                    class="lg:col-span-4 hospital-card p-5 space-y-3.5 h-fit text-xs"
                >
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                        <h2 class="text-sm font-bold text-slate-900">Buat Order Penunjang</h2>
                        <span class="rounded-md bg-teal-50 px-2 py-0.5 text-[10px] font-bold text-teal-800">Auto Tagih Kasir</span>
                    </div>

                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Kunjungan Pasien <span class="text-rose-600">*</span></label>
                        <select v-model="orderForm.visit_id" required class="hospital-input">
                            <option value="">-- Pilih Kunjungan Aktif --</option>
                            <option v-for="v in activeVisits" :key="v.id" :value="v.id">{{ v.visit_no }} &bull; {{ v.patient?.name }} ({{ v.visit_type }})</option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Instalasi</label>
                            <select v-model="orderForm.order_type" @change="orderForm.tariff_id = ''; orderForm.test_name = ''" class="hospital-input">
                                <option value="LAB">Laboratorium</option>
                                <option value="RADIOLOGY">Radiologi</option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Prioritas</label>
                            <select v-model="orderForm.priority" class="hospital-input">
                                <option value="ROUTINE">ROUTINE</option>
                                <option value="URGENT">URGENT</option>
                                <option value="STAT">STAT (CITO)</option>
                            </select>
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Pilih Tarif Layanan</label>
                        <select v-model="orderForm.tariff_id" @change="syncTariffName" class="hospital-input">
                            <option value="">-- Custom / Pilih Katalog --</option>
                            <option v-for="t in filteredTariffs" :key="t.id" :value="t.id">{{ t.name }} (Rp {{ Number(t.price).toLocaleString('id-ID') }})</option>
                        </select>
                    </div>

                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Nama Pemeriksaan <span class="text-rose-600">*</span></label>
                        <input v-model="orderForm.test_name" type="text" required placeholder="cth: Darah Lengkap / Foto Thorax PA" class="hospital-input" />
                    </div>

                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Indikasi Klinis / Catatan</label>
                        <textarea v-model="orderForm.clinical_notes" rows="2" placeholder="Demam H-3, suspek DBD..." class="hospital-input"></textarea>
                    </div>

                    <button type="submit" :disabled="orderForm.processing || activeVisits.length === 0" class="hospital-btn-primary w-full py-2.5">
                        {{ orderForm.processing ? 'Mengirim Order...' : 'Kirim Permintaan Penunjang' }}
                    </button>
                </form>

                <!-- Daftar Order & Hasil -->
                <div :class="can('simrs.penunjang.order') ? 'lg:col-span-8' : 'lg:col-span-12'" class="space-y-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            v-for="tab in [['ALL', false, 'Semua Order'],['LAB', false, 'Laboratorium'],['RADIOLOGY', false, 'Radiologi'],['ALL', true, 'Nilai Kritis']]"
                            :key="tab[2]"
                            type="button"
                            @click="applyFilter(tab[0], tab[1])"
                            class="rounded-xl px-3.5 py-2 text-xs font-bold transition"
                            :class="(filters.type === tab[0] && Boolean(filters.critical) === tab[1]) ? 'bg-teal-700 text-white shadow-2xs' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                        >
                            {{ tab[2] }}
                        </button>
                    </div>

                    <div class="hospital-card overflow-hidden">
                        <EmptyState v-if="orders.length === 0" title="Belum ada permintaan penunjang" description="Buat order Laboratorium atau Radiologi untuk pasien kunjungan aktif." />
                        <div v-else class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                                <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                                    <tr>
                                        <th class="px-4 py-3 text-left">Order / Prioritas</th>
                                        <th class="px-4 py-3 text-left">Pasien / Kunjungan</th>
                                        <th class="px-4 py-3 text-left">Pemeriksaan</th>
                                        <th class="px-4 py-3 text-left">Status</th>
                                        <th class="px-4 py-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="o in orders" :key="o.id" :class="o.is_critical ? 'bg-rose-50/40' : 'hover:bg-slate-50/70'">
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <div class="font-mono font-bold text-slate-900">{{ o.order_no }}</div>
                                            <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                                <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-700">{{ o.order_type }}</span>
                                                <StatusBadge v-if="o.priority !== 'ROUTINE'" :status="o.priority" />
                                                <StatusBadge v-if="o.is_critical" status="CRITICAL" />
                                                <span v-if="o.dicom_study_uid" class="rounded bg-indigo-50 border border-indigo-200 px-1.5 py-0.5 text-[10px] font-mono font-bold text-indigo-800">
                                                    DICOM Study
                                                </span>
                                                <span v-if="o.lis_external_id" class="rounded bg-sky-50 border border-sky-200 px-1.5 py-0.5 text-[10px] font-mono font-bold text-sky-800">
                                                    LIS: {{ o.lis_external_id }}
                                                </span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="font-semibold text-slate-900">{{ o.patient?.name }}</div>
                                            <div class="text-[10px] font-mono text-slate-500">{{ o.patient?.medical_record_no }} &bull; {{ o.visit?.visit_no }}</div>
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="font-bold text-slate-900">{{ o.test_name }}</div>
                                            <div v-if="o.result_summary" class="text-[11px] text-slate-600 line-clamp-2 mt-0.5">{{ o.result_summary }}</div>
                                            <div v-else-if="o.clinical_notes" class="text-[11px] text-slate-500 mt-0.5">Klinis: {{ o.clinical_notes }}</div>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <StatusBadge :status="o.status" />
                                            <div v-if="o.verified_by" class="text-[10px] text-emerald-700 mt-1">Sah: {{ o.verified_by.name }}</div>
                                        </td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap space-x-2.5">
                                            <button
                                                v-if="can('simrs.penunjang.result') && ['ORDERED','IN_PROGRESS','COMPLETED','RESULT_ENTERED'].includes(o.status)"
                                                type="button"
                                                @click="openResultModal(o)"
                                                class="text-teal-700 font-bold hover:underline"
                                            >
                                                {{ ['COMPLETED', 'RESULT_ENTERED'].includes(o.status) ? 'Edit Hasil' : 'Input Hasil' }}
                                            </button>
                                            <button
                                                v-if="can('simrs.penunjang.result') && ['COMPLETED','RESULT_ENTERED'].includes(o.status)"
                                                type="button"
                                                @click="verifyTarget = o"
                                                class="text-emerald-700 font-bold hover:underline"
                                            >
                                                Verifikasi
                                            </button>
                                            <a
                                                v-if="['COMPLETED','RESULT_ENTERED','VERIFIED'].includes(o.status) && can('simrs.print.clinical')"
                                                :href="`/simrs/print/diagnostic/${o.id}`"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="text-slate-800 font-bold hover:underline"
                                            >
                                                Cetak Hasil (QR)
                                            </a>
                                            <button
                                                v-else-if="['COMPLETED','RESULT_ENTERED','VERIFIED'].includes(o.status)"
                                                type="button"
                                                @click="triggerPrint(o)"
                                                class="text-slate-700 font-bold hover:underline"
                                            >
                                                Cetak
                                            </button>
                                            <a
                                                v-if="o.pacs_viewer_url"
                                                :href="o.pacs_viewer_url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="text-indigo-700 font-bold hover:underline"
                                            >
                                                DICOM PACS
                                            </a>
                                            <button
                                                v-if="o.order_type === 'LAB' && o.status !== 'CANCELLED'"
                                                type="button"
                                                @click="openHl7Orm(o)"
                                                class="text-sky-700 font-bold hover:underline"
                                            >
                                                HL7 ORM
                                            </button>
                                            <button
                                                v-if="can('simrs.penunjang.order') && ['ORDERED','IN_PROGRESS'].includes(o.status)"
                                                type="button"
                                                @click="cancelTarget = o"
                                                class="text-rose-700 font-bold hover:underline"
                                            >
                                                Batal
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Printable Diagnostic Result View -->
            <div v-if="printOrder" class="hidden print:block p-6 border border-slate-300 bg-white space-y-4">
                <div class="border-b-2 border-slate-900 pb-3 flex justify-between items-end">
                    <div>
                        <div class="text-lg font-black uppercase">{{ appName }}</div>
                        <div class="text-xs font-semibold text-slate-700">LAPORAN HASIL PEMERIKSAAN {{ printOrder.order_type === 'RADIOLOGY' ? 'RADIOLOGI' : 'LABORATORIUM KLINIK' }}</div>
                    </div>
                    <div class="text-right text-xs font-mono">
                        <div>No. Order: {{ printOrder.order_no }}</div>
                        <div>Status: {{ printOrder.status }}</div>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3 text-xs">
                    <div><strong>Pasien:</strong> {{ printOrder.patient?.name }} ({{ printOrder.patient?.medical_record_no }})</div>
                    <div><strong>Kunjungan:</strong> {{ printOrder.visit?.visit_no }}</div>
                    <div><strong>Pemeriksaan:</strong> {{ printOrder.test_name }}</div>
                    <div><strong>Pengorder:</strong> {{ printOrder.ordered_by?.name || '-' }}</div>
                </div>
                <table v-if="printOrder.result_items?.length" class="w-full border-collapse border border-slate-300 text-xs">
                    <thead>
                        <tr class="bg-slate-100">
                            <th class="border border-slate-300 px-2 py-1.5 text-left">Parameter</th>
                            <th class="border border-slate-300 px-2 py-1.5 text-left">Hasil</th>
                            <th class="border border-slate-300 px-2 py-1.5 text-left">Satuan</th>
                            <th class="border border-slate-300 px-2 py-1.5 text-left">Nilai Rujukan</th>
                            <th class="border border-slate-300 px-2 py-1.5 text-left">Flag</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, i) in printOrder.result_items" :key="i">
                            <td class="border border-slate-300 px-2 py-1">{{ row.parameter }}</td>
                            <td class="border border-slate-300 px-2 py-1 font-mono font-bold">{{ row.value }}</td>
                            <td class="border border-slate-300 px-2 py-1">{{ row.unit }}</td>
                            <td class="border border-slate-300 px-2 py-1">{{ row.reference_range }}</td>
                            <td class="border border-slate-300 px-2 py-1 font-bold">{{ row.flag }}</td>
                        </tr>
                    </tbody>
                </table>
                <div class="text-xs"><strong>Kesimpulan / Kesan:</strong> {{ printOrder.result_summary }}</div>
                <div class="text-xs pt-6 text-right">
                    <div>Diverifikasi oleh: <strong>{{ printOrder.verified_by?.name || 'Menunggu Verifikasi Dokter Penunjang' }}</strong></div>
                </div>
            </div>

            <!-- Modal Input Hasil -->
            <div v-if="resultTarget" role="dialog" aria-modal="true" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/55 backdrop-blur-xs p-4 print:hidden" @click.self="resultTarget = null">
                <form @submit.prevent="submitResult" class="w-full max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 space-y-4 shadow-2xl max-h-[90vh] overflow-y-auto text-xs">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">Input Hasil — {{ resultTarget.order_no }}</h3>
                            <p class="text-[11px] text-slate-600">{{ resultTarget.patient?.name }} &bull; {{ resultTarget.test_name }}</p>
                        </div>
                        <button type="button" @click="addResultRow" class="text-teal-700 font-bold hover:underline">+ Tambah Parameter</button>
                    </div>

                    <div class="space-y-2">
                        <div v-for="(row, idx) in resultForm.result_items" :key="idx" class="grid grid-cols-12 gap-2 items-center">
                            <input v-model="row.parameter" type="text" placeholder="Parameter" required class="col-span-3 hospital-input" />
                            <input v-model="row.value" type="text" placeholder="Hasil" required class="col-span-2 hospital-input font-mono" />
                            <input v-model="row.unit" type="text" placeholder="Satuan" class="col-span-2 hospital-input" />
                            <input v-model="row.reference_range" type="text" placeholder="Rujukan" class="col-span-2 hospital-input" />
                            <select v-model="row.flag" class="col-span-2 hospital-input font-bold">
                                <option value="NORMAL">NORMAL</option>
                                <option value="HIGH">HIGH</option>
                                <option value="LOW">LOW</option>
                                <option value="CRITICAL">CRITICAL</option>
                            </select>
                            <button type="button" :disabled="resultForm.result_items.length <= 1" @click="removeResultRow(idx)" class="col-span-1 text-rose-600 font-bold disabled:opacity-30">&times;</button>
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Kesan / Ringkasan Ekspertise <span class="text-rose-600">*</span></label>
                        <textarea v-model="resultForm.result_summary" rows="3" required placeholder="Kesan atau interpretasi hasil penunjang..." class="hospital-input"></textarea>
                    </div>

                    <label class="flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50/70 px-3.5 py-2.5 text-rose-900 font-semibold cursor-pointer">
                        <input v-model="resultForm.is_critical" type="checkbox" class="rounded text-rose-700" />
                        <span>Tandai sebagai NILAI KRITIS (butuh eskalasi segera ke DPJP)</span>
                    </label>

                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="resultTarget = null" class="rounded-xl border border-slate-300 px-4 py-2 font-semibold text-slate-700">Batal</button>
                        <button type="submit" :disabled="resultForm.processing" class="hospital-btn-primary">Simpan Hasil Penunjang</button>
                    </div>
                </form>
            </div>

            <ConfirmActionModal
                :open="Boolean(verifyTarget)"
                :title="`Verifikasi & Kunci Hasil ${verifyTarget?.order_no || ''}?`"
                :description="`Pasien: ${verifyTarget?.patient?.name || '-'}. Setelah diverifikasi, hasil resmi terkunci dan siap dicetak.`"
                confirm-label="Verifikasi & Kunci Hasil"
                variant="teal"
                :processing="verifying"
                @close="verifyTarget = null"
                @confirm="confirmVerify"
            />

            <ConfirmActionModal
                :open="Boolean(cancelTarget)"
                :title="`Batalkan Order ${cancelTarget?.order_no || ''}?`"
                :description="`Order ${cancelTarget?.test_name || ''} akan dibatalkan.`"
                confirm-label="Konfirmasi Pembatalan"
                variant="rose"
                require-reason
                :processing="cancelling"
                @close="cancelTarget = null"
                @confirm="confirmCancel"
            />

            <!-- Modal Preview HL7 v2 ORM^O01 -->
            <div
                v-if="hl7Modal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="hl7-modal-title"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/55 backdrop-blur-xs p-4 print:hidden"
                @click.self="hl7Modal = null"
            >
                <div class="w-full max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 space-y-4 shadow-2xl text-xs">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div>
                            <h3 id="hl7-modal-title" class="text-base font-bold text-slate-900">Payload HL7 v2 ORM^O01 — {{ hl7Modal.order_no }}</h3>
                            <p class="text-[11px] text-slate-500">Format pesan order LIS terde-identifikasi untuk analyzer laboratorium.</p>
                        </div>
                        <button type="button" @click="hl7Modal = null" class="rounded-lg px-2 py-1 text-slate-500 hover:bg-slate-100 font-bold">&times;</button>
                    </div>

                    <div v-if="hl7Modal.loading" class="space-y-2 py-4 animate-pulse motion-reduce:animate-none">
                        <div class="h-3.5 w-3/4 rounded bg-slate-200"></div>
                        <div class="h-3.5 w-full rounded bg-slate-200"></div>
                        <div class="h-3.5 w-5/6 rounded bg-slate-200"></div>
                    </div>

                    <div v-else-if="hl7Modal.error" class="rounded-xl border border-rose-200 bg-rose-50 p-4 space-y-2 text-rose-900">
                        <div class="font-bold">{{ hl7Modal.error }}</div>
                        <button type="button" @click="openHl7Orm(hl7Modal.order)" class="rounded-lg bg-rose-700 px-3 py-1.5 text-[11px] font-bold text-white hover:bg-rose-800">
                            Coba Lagi
                        </button>
                    </div>

                    <pre v-else class="rounded-xl border border-slate-200 bg-slate-950 p-4 font-mono text-[11px] leading-relaxed text-emerald-300 overflow-x-auto whitespace-pre-wrap break-all">{{ hl7Modal.payload }}</pre>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            v-if="hl7Modal.payload"
                            type="button"
                            @click="copyHl7Payload"
                            class="rounded-xl border border-teal-300 bg-teal-50 px-4 py-2 font-bold text-teal-800 hover:bg-teal-100 transition"
                        >
                            {{ hl7Modal.copied ? 'Tersalin!' : 'Salin Payload' }}
                        </button>
                        <button type="button" @click="hl7Modal = null" class="rounded-xl border border-slate-300 px-4 py-2 font-semibold text-slate-700 hover:bg-slate-50">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
