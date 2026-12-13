<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    slaTargetMinutes: { type: Number, default: 30 },
    handovers: { type: Array, default: () => [] },
    criticalOrders: { type: Array, default: () => [] },
    activeVisits: { type: Array, default: () => [] },
    recentPatients: { type: Array, default: () => [] },
    recentPrescriptions: { type: Array, default: () => [] },
    clinicians: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({ pending_tbak: 0, unacknowledged_critical: 0, within_sla_critical: 0 }) },
});

const page = usePage();
const userPerms = computed(() => page.props.auth?.user?.permissions ?? []);
const isSuperadmin = computed(() => Boolean(page.props.auth?.user?.is_superadmin));
const can = (perm) => isSuperadmin.value || userPerms.value.includes(perm);

const sbarForm = useForm({
    visit_id: props.activeVisits[0]?.id ?? '',
    receiver_id: '',
    handover_type: 'SHIFT_HANDOVER',
    situation: '',
    background: '',
    assessment: '',
    recommendation: '',
    tbak_required: true,
});

const tbakTarget = ref(null);
const tbakForm = useForm({
    tbak_readback_notes: '',
});

const ackForm = useForm({
    notified_to: '',
    create_sbar: true,
});

const submitSbar = () => {
    sbarForm.post('/simrs/keselamatan-pasien/sbar', {
        preserveScroll: true,
        onSuccess: () => {
            sbarForm.reset('situation', 'background', 'assessment', 'recommendation');
        },
    });
};

const submitTbak = (handoverId) => {
    tbakForm.post(`/simrs/keselamatan-pasien/sbar/${handoverId}/confirm-tbak`, {
        preserveScroll: true,
        onSuccess: () => {
            tbakTarget.value = null;
            tbakForm.reset();
        },
    });
};

const acknowledgeCritical = (orderId) => {
    ackForm.post(`/simrs/keselamatan-pasien/critical/${orderId}/acknowledge`, {
        preserveScroll: true,
        onSuccess: () => ackForm.reset('notified_to'),
    });
};
</script>

<template>
    <Head title="Keselamatan Pasien (SBAR, TBaK &amp; Nilai Kritis)" />

    <AdminLayout
        title="Keselamatan Pasien (SKP 1–3) &amp; Cetak Klinis"
        subtitle="Komunikasi efektif SBAR/TBaK, SLA nilai kritis, dan pusat cetak dokumen medis bertanda tangan QR."
    >
        <div class="space-y-6">
            <ToastBanner />

            <!-- Summary KPIs -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 tabular-nums">
                <div class="hospital-card p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Menunggu Konfirmasi TBaK</p>
                    <p class="mt-2 text-3xl font-black" :class="summary.pending_tbak > 0 ? 'text-amber-700' : 'text-slate-900'">
                        {{ summary.pending_tbak }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500">Target konfirmasi DPJP &le; 24 jam</p>
                </div>

                <div class="hospital-card p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Nilai Kritis Belum Ditindaklanjuti</p>
                    <p class="mt-2 text-3xl font-black" :class="summary.unacknowledged_critical > 0 ? 'text-rose-700' : 'text-emerald-700'">
                        {{ summary.unacknowledged_critical }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500">SLA pelaporan SKP 2 &le; {{ slaTargetMinutes }} menit</p>
                </div>

                <div class="hospital-card p-5 flex items-center justify-between gap-4">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Ekspor Pelaporan Narkotika</p>
                        <p class="mt-1 text-xs text-slate-600">Format CSV pelaporan SIPNAP Kemenkes.</p>
                    </div>
                    <a
                        v-if="can('simrs.farmasi.view')"
                        href="/simrs/farmasi/sipnap-export"
                        class="hospital-btn-primary shrink-0"
                    >
                        Unduh SIPNAP CSV
                    </a>
                </div>
            </div>

            <!-- Critical Value SLA Queue -->
            <section class="hospital-card p-5 sm:p-6 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Eskalasi Nilai Kritis Lab &amp; Radiologi (SKP 2)</h2>
                        <p class="text-xs text-slate-500">Konfirmasi pelaporan nilai kritis ke DPJP dengan penghitungan waktu respon otomatis.</p>
                    </div>
                </div>

                <EmptyState
                    v-if="criticalOrders.length === 0"
                    title="Tidak ada temuan nilai kritis aktif"
                    description="Hasil penunjang yang ditandai kritis akan otomatis muncul di daftar pemantauan SLA."
                />

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-slate-200 text-slate-500 uppercase">
                            <tr>
                                <th class="py-2.5 pr-4">No. Order &amp; Pasien</th>
                                <th class="py-2.5 pr-4">Pemeriksaan</th>
                                <th class="py-2.5 pr-4">Status SLA</th>
                                <th class="py-2.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="ord in criticalOrders" :key="ord.id">
                                <td class="py-3 pr-4">
                                    <span class="font-mono font-bold text-slate-900">{{ ord.order_no }}</span>
                                    <span class="block text-slate-500">{{ ord.patient?.name }} ({{ ord.patient?.medical_record_no }})</span>
                                </td>
                                <td class="py-3 pr-4">
                                    <span class="font-semibold text-slate-900">{{ ord.test_name }}</span>
                                    <span class="block text-rose-700">{{ ord.result_summary }}</span>
                                </td>
                                <td class="py-3 pr-4 tabular-nums">
                                    <template v-if="ord.critical_acknowledged_at">
                                        <StatusBadge :status="ord.critical_sla_minutes <= slaTargetMinutes ? 'VERIFIED' : 'PENDING'" />
                                        <span class="block text-[11px] text-slate-500 mt-1">
                                            {{ ord.critical_sla_minutes }} menit ({{ ord.critical_acknowledged_by?.name || 'Staf' }})
                                        </span>
                                    </template>
                                    <span v-else class="inline-flex rounded-lg bg-rose-100 px-2.5 py-1 text-[11px] font-bold text-rose-800">
                                        Menunggu Konfirmasi
                                    </span>
                                </td>
                                <td class="py-3 text-right space-x-2 whitespace-nowrap">
                                    <a
                                        v-if="can('simrs.print.clinical')"
                                        :href="`/simrs/print/diagnostic/${ord.id}`"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-[11px] font-bold text-slate-700 hover:bg-slate-50"
                                    >
                                        Cetak Hasil
                                    </a>
                                    <button
                                        v-if="!ord.critical_acknowledged_at && can('simrs.safety.manage')"
                                        type="button"
                                        :disabled="ackForm.processing"
                                        class="inline-flex rounded-lg bg-rose-700 px-3 py-1.5 text-[11px] font-bold text-white hover:bg-rose-800"
                                        @click="acknowledgeCritical(ord.id)"
                                    >
                                        Konfirmasi Lapor DPJP
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- SBAR Handover Form + List -->
            <div class="grid gap-6 lg:grid-cols-12">
                <section v-if="can('simrs.safety.manage')" class="lg:col-span-5 hospital-card p-5 sm:p-6 space-y-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Catat Handover SBAR Baru</h2>
                        <p class="text-xs text-slate-500">Dokumentasikan Situation, Background, Assessment, Recommendation dengan wajib TBaK.</p>
                    </div>

                    <form class="space-y-3" @submit.prevent="submitSbar">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Kunjungan Pasien</label>
                            <select v-model="sbarForm.visit_id" required class="hospital-input">
                                <option value="" disabled>Pilih kunjungan aktif...</option>
                                <option v-for="v in activeVisits" :key="v.id" :value="v.id">
                                    {{ v.visit_no }} — {{ v.patient?.name }} ({{ v.poliklinik?.name || 'Ranap/IGD' }})
                                </option>
                            </select>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Jenis Komunikasi</label>
                                <select v-model="sbarForm.handover_type" class="hospital-input">
                                    <option value="SHIFT_HANDOVER">Operan Shift</option>
                                    <option value="CONSULT_DPJP">Konsul DPJP</option>
                                    <option value="CRITICAL_VALUE">Nilai Kritis</option>
                                    <option value="TRANSFER_UNIT">Transfer Unit</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Penerima / DPJP</label>
                                <select v-model="sbarForm.receiver_id" class="hospital-input">
                                    <option value="">Semua Tim Terkait</option>
                                    <option v-for="c in clinicians" :key="c.id" :value="c.id">{{ c.name }}</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Situation</label>
                            <textarea v-model="sbarForm.situation" rows="2" required class="hospital-input" placeholder="Kondisi klinis pasien saat ini..."></textarea>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Background</label>
                            <textarea v-model="sbarForm.background" rows="2" required class="hospital-input" placeholder="Riwayat diagnosa, terapi, tanda vital terakhir..."></textarea>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Assessment</label>
                            <textarea v-model="sbarForm.assessment" rows="2" required class="hospital-input" placeholder="Penilaian masalah klinis..."></textarea>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Recommendation</label>
                            <textarea v-model="sbarForm.recommendation" rows="2" required class="hospital-input" placeholder="Saran tindakan / pemeriksaan / terapi..."></textarea>
                        </div>

                        <button type="submit" :disabled="sbarForm.processing" class="hospital-btn-primary w-full py-2.5">
                            {{ sbarForm.processing ? 'Menyimpan SBAR...' : 'Simpan Handover SBAR' }}
                        </button>
                    </form>
                </section>

                <section class="hospital-card p-5 sm:p-6 space-y-4" :class="can('simrs.safety.manage') ? 'lg:col-span-7' : 'lg:col-span-12'">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Daftar Komunikasi SBAR &amp; Verifikasi TBaK</h2>
                        <p class="text-xs text-slate-500">Konfirmasi read-back wajib dilakukan oleh klinisi penerima (Separation of Duties).</p>
                    </div>

                    <EmptyState
                        v-if="handovers.length === 0"
                        title="Belum ada catatan SBAR"
                        description="Catat handover antar-shift atau konsultasi DPJP melalui formulir di samping."
                    />

                    <div v-else class="space-y-3">
                        <article v-for="h in handovers" :key="h.id" class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="text-xs">
                                    <span class="font-bold text-slate-900">{{ h.patient?.name }}</span>
                                    <span class="text-slate-500"> &bull; {{ h.visit?.visit_no }} &bull; {{ h.handover_type }}</span>
                                </div>
                                <StatusBadge :status="h.status" />
                            </div>

                            <div class="grid sm:grid-cols-2 gap-2 text-xs text-slate-700">
                                <p><strong>S:</strong> {{ h.situation }}</p>
                                <p><strong>B:</strong> {{ h.background }}</p>
                                <p><strong>A:</strong> {{ h.assessment }}</p>
                                <p><strong>R:</strong> {{ h.recommendation }}</p>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-2.5 text-[11px] text-slate-500">
                                <span>Pengirim: <strong>{{ h.sender?.name }}</strong></span>
                                <span v-if="h.tbak_confirmed_at" class="text-emerald-700 font-semibold">
                                    TBaK dikonfirmasi {{ h.tbak_confirmed_by?.name }}: "{{ h.tbak_readback_notes }}"
                                </span>
                                <button
                                    v-else-if="h.tbak_required && can('simrs.safety.manage')"
                                    type="button"
                                    class="rounded-lg bg-teal-700 px-3 py-1 text-[11px] font-bold text-white hover:bg-teal-800"
                                    @click="tbakTarget = h.id"
                                >
                                    Konfirmasi TBaK
                                </button>
                            </div>

                            <form v-if="tbakTarget === h.id" class="mt-2 flex flex-col sm:flex-row gap-2" @submit.prevent="submitTbak(h.id)">
                                <input
                                    v-model="tbakForm.tbak_readback_notes"
                                    type="text"
                                    required
                                    placeholder="Catatan baca ulang & konfirmasi instruksi..."
                                    class="hospital-input flex-1"
                                />
                                <button type="submit" :disabled="tbakForm.processing" class="hospital-btn-primary shrink-0">
                                    Simpan TBaK
                                </button>
                            </form>
                        </article>
                    </div>
                </section>
            </div>

            <!-- Quick Clinical Print Center -->
            <section v-if="can('simrs.print.clinical')" class="hospital-card p-5 sm:p-6 space-y-4">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Pusat Cetak Dokumen Klinis &amp; Identifikasi Pasien</h2>
                    <p class="text-xs text-slate-500">Setiap pencetakan tercatat otomatis dalam audit log akses PHI.</p>
                </div>

                <div class="grid gap-4 md:grid-cols-3 text-xs">
                    <div class="rounded-xl border border-slate-200 p-4 space-y-2">
                        <p class="font-bold text-slate-900">Resume Medis (QR TTE) &amp; SEP</p>
                        <div v-for="v in activeVisits.slice(0, 4)" :key="v.id" class="flex items-center justify-between gap-2 border-t border-slate-100 pt-2">
                            <span class="truncate">{{ v.visit_no }} · {{ v.patient?.name }}</span>
                            <div class="flex gap-1.5 shrink-0">
                                <a :href="`/simrs/print/resume-medis/${v.id}`" target="_blank" rel="noopener noreferrer" class="font-bold text-teal-800 hover:underline">Resume</a>
                                <a :href="`/simrs/print/sep/${v.id}`" target="_blank" rel="noopener noreferrer" class="font-bold text-slate-700 hover:underline">SEP</a>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 p-4 space-y-2">
                        <p class="font-bold text-slate-900">Gelang Identitas Pasien (SKP 1)</p>
                        <div v-for="p in recentPatients.slice(0, 4)" :key="p.id" class="flex items-center justify-between gap-2 border-t border-slate-100 pt-2">
                            <span class="truncate">{{ p.medical_record_no }} · {{ p.name }}</span>
                            <a :href="`/simrs/print/wristband/${p.id}`" target="_blank" rel="noopener noreferrer" class="font-bold text-teal-800 hover:underline shrink-0">Cetak Gelang</a>
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 p-4 space-y-2">
                        <p class="font-bold text-slate-900">E-Etiket Obat Farmasi (SKP 3)</p>
                        <div v-for="rx in recentPrescriptions.slice(0, 4)" :key="rx.id" class="flex items-center justify-between gap-2 border-t border-slate-100 pt-2">
                            <span class="truncate">{{ rx.prescription_no }} · {{ rx.patient?.name }}</span>
                            <a :href="`/simrs/print/pharmacy-labels/${rx.id}`" target="_blank" rel="noopener noreferrer" class="font-bold text-teal-800 hover:underline shrink-0">Cetak Etiket</a>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </AdminLayout>
</template>
