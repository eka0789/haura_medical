<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ConfirmActionModal from '@/Components/Simrs/ConfirmActionModal.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref } from 'vue';

const props = defineProps({
    visits: { type: Array, default: () => [] },
    doctors: { type: Array, default: () => [] },
    insurers: { type: Array, default: () => [] },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error || page.props.errors?.emergency_reason);
const userPerms = computed(() => page.props.auth?.user?.permissions ?? []);
const isSuperadmin = computed(() => Boolean(page.props.auth?.user?.is_superadmin));
const can = (perm) => isSuperadmin.value || userPerms.value.includes(perm);

const form = useForm({
    name: '',
    nik: '',
    gender: 'unknown',
    triage_level: 'MERAH',
    chief_complaint: '',
    doctor_id: props.doctors[0]?.id || '',
    insurer_id: props.insurers[0]?.id || '',
    is_unidentified: false,
});

const triageBadge = (level) => {
    switch (level) {
        case 'MERAH': return 'bg-rose-600 text-white border-rose-700';
        case 'KUNING': return 'bg-amber-400 text-slate-950 border-amber-500';
        case 'HIJAU': return 'bg-emerald-600 text-white border-emerald-700';
        default: return 'bg-slate-900 text-white border-slate-950';
    }
};

const triageRail = (level) => {
    switch (level) {
        case 'MERAH': return 'border-l-4 border-l-rose-600';
        case 'KUNING': return 'border-l-4 border-l-amber-400';
        case 'HIJAU': return 'border-l-4 border-l-emerald-600';
        default: return 'border-l-4 border-l-slate-800';
    }
};

const triageTarget = ref(null);
const triageForm = useForm({
    triage_level: 'KUNING',
    status: 'OBSERVATION',
    disposition: 'PULANG',
});

const openTriageModal = (v, presetStatus = 'OBSERVATION') => {
    triageTarget.value = v;
    triageForm.triage_level = v.triage_level || 'KUNING';
    triageForm.status = presetStatus;
    triageForm.disposition = v.disposition || 'PULANG';
};

const submitTriageUpdate = () => {
    if (!triageTarget.value) return;
    triageForm.post(`/simrs/igd/${triageTarget.value.id}/triage`, {
        onSuccess: () => { triageTarget.value = null; },
    });
};

const breakGlassTarget = ref(null);
const breakingGlass = ref(false);
const confirmBreakGlass = (reason) => {
    if (!breakGlassTarget.value?.patient_id) return;
    breakingGlass.value = true;
    router.post('/simrs/privasi-keamanan/break-glass', {
        patient_id: breakGlassTarget.value.patient_id,
        visit_id: breakGlassTarget.value.id,
        emergency_reason: reason,
    }, {
        preserveScroll: true,
        onFinish: () => {
            breakingGlass.value = false;
            breakGlassTarget.value = null;
        },
    });
};

// AI Triase & Skor NEWS2 EWS Helper
const ewsVitals = ref({ bp_systolic: 110, heart_rate: 95, respiratory_rate: 20, temperature: 37.5, spo2: 96, avpu: 'A' });
const aiTriageLoading = ref(false);
const aiTriageResult = ref(null);
const aiTriageError = ref('');

const runAiTriage = async () => {
    if (!form.chief_complaint.trim()) {
        aiTriageError.value = 'Isi keluhan / kondisi masuk pasien terlebih dahulu untuk evaluasi AI Triase.';
        return;
    }
    aiTriageLoading.value = true;
    aiTriageError.value = '';
    try {
        const res = await axios.post('/simrs/ai/triage-ews', {
            chief_complaint: form.chief_complaint,
            vitals: ewsVitals.value,
        });
        aiTriageResult.value = res.data;
        if (res.data?.data?.recommended_triage) {
            form.triage_level = res.data.data.recommended_triage;
        }
    } catch (err) {
        aiTriageError.value = err.response?.data?.message || 'Gagal menghitung rekomendasi AI Triase.';
    } finally {
        aiTriageLoading.value = false;
    }
};
</script>

<template>
    <Head title="IGD & Triase Kegawatdaruratan" />
    <AdminLayout
        title="Instalasi Gawat Darurat (IGD)"
        subtitle="Registrasi darurat tanpa hambatan administrasi (Mr/Ms X), prioritas triase, dan pemantauan observasi."
    >
        <div class="space-y-6">
            <ToastBanner :success="flashSuccess" :error="flashError" />

            <form @submit.prevent="form.post('/simrs/igd/register', { onSuccess: () => form.reset('name','nik','chief_complaint') })" class="hospital-card border-rose-200/90 p-6 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-rose-100 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full bg-rose-600 animate-pulse"></span>
                        <h2 class="text-sm font-bold text-rose-950">Registrasi Darurat IGD (Zero Administrative Blocking)</h2>
                    </div>
                    <span class="text-[11px] font-semibold text-rose-700 bg-rose-50 px-2.5 py-0.5 rounded-md">Prioritas Penyelamatan</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5 text-xs">
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Nama Pasien</label>
                        <input v-model="form.name" type="text" placeholder="Kosongkan jika Mr/Ms X" class="hospital-input" />
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">NIK (Opsional di IGD)</label>
                        <input v-model="form.nik" type="text" placeholder="NIK jika tersedia" class="hospital-input font-mono" />
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Kategori Triase <span class="text-rose-600">*</span></label>
                        <select v-model="form.triage_level" class="hospital-input font-bold">
                            <option value="MERAH">MERAH (Resusitasi / Gawat Darurat)</option>
                            <option value="KUNING">KUNING (Urgent / Mendesak)</option>
                            <option value="HIJAU">HIJAU (Non-Urgent)</option>
                            <option value="HITAM">HITAM (DOA / Meninggal)</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2 space-y-1">
                        <label class="block font-semibold text-slate-700">Keluhan / Kondisi Masuk <span class="text-rose-600">*</span></label>
                        <input v-model="form.chief_complaint" type="text" placeholder="Kondisi klinis masuk IGD..." required class="hospital-input" />
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Dokter Jaga IGD</label>
                        <select v-model="form.doctor_id" class="hospital-input">
                            <option v-for="d in doctors" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                        <input v-model="form.is_unidentified" type="checkbox" class="rounded text-rose-700" />
                        <span>Pasien Tanpa Identitas (Mr/Ms X)</span>
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" :disabled="aiTriageLoading" @click="runAiTriage" class="rounded-xl border border-slate-300 bg-slate-900 px-4 py-2.5 text-xs font-bold text-white hover:bg-slate-800 disabled:opacity-50">
                            {{ aiTriageLoading ? 'Menilai EWS...' : 'AI Hitung EWS & Rekomendasi Triase' }}
                        </button>
                        <button type="submit" :disabled="form.processing" class="rounded-xl bg-rose-700 px-5 py-2.5 text-xs font-bold text-white hover:bg-rose-800 transition disabled:opacity-50">
                            {{ form.processing ? 'Mencatat...' : 'Catat & Layani Segera' }}
                        </button>
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-2.5 text-xs">
                    <div class="font-bold text-slate-800">Parameter Cepat EWS Triase (Opsional untuk AI Screener)</div>
                    <div class="grid grid-cols-3 sm:grid-cols-6 gap-2 tabular-nums">
                        <div><label class="block text-[10px] text-slate-500">Sistol</label><input v-model="ewsVitals.bp_systolic" type="number" class="hospital-input font-mono py-1" /></div>
                        <div><label class="block text-[10px] text-slate-500">Nadi</label><input v-model="ewsVitals.heart_rate" type="number" class="hospital-input font-mono py-1" /></div>
                        <div><label class="block text-[10px] text-slate-500">RR</label><input v-model="ewsVitals.respiratory_rate" type="number" class="hospital-input font-mono py-1" /></div>
                        <div><label class="block text-[10px] text-slate-500">Suhu</label><input v-model="ewsVitals.temperature" type="number" step="0.1" class="hospital-input font-mono py-1" /></div>
                        <div><label class="block text-[10px] text-slate-500">SpO2</label><input v-model="ewsVitals.spo2" type="number" class="hospital-input font-mono py-1" /></div>
                        <div><label class="block text-[10px] text-slate-500">AVPU</label><select v-model="ewsVitals.avpu" class="hospital-input font-mono py-1"><option value="A">A (Sadar)</option><option value="V">V</option><option value="P">P</option><option value="U">U</option></select></div>
                    </div>
                    <div v-if="aiTriageError" class="text-rose-700 font-semibold">{{ aiTriageError }}</div>
                    <div v-if="aiTriageResult" class="rounded-lg border border-teal-200 bg-white p-3 space-y-1">
                        <div class="font-bold text-slate-900">Rekomendasi Triase: <span class="text-rose-700">{{ aiTriageResult.data.recommended_triage }}</span> &bull; Skor NEWS2: {{ aiTriageResult.data.ews_score }} ({{ aiTriageResult.data.ews_level }})</div>
                        <div class="text-slate-700">Tindakan: {{ (aiTriageResult.data.immediate_actions || []).join(' | ') }}</div>
                        <div class="text-[10px] text-slate-500">{{ aiTriageResult.disclaimer }}</div>
                    </div>
                </div>
            </form>

            <div class="hospital-card overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 font-bold text-sm text-slate-900">Antrean &amp; Observasi Pasien IGD</div>
                <EmptyState v-if="visits.length === 0" title="Belum ada pasien IGD aktif" description="Pasien gawat darurat yang dicatat akan tampil sesuai prioritas triase." />
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                            <tr><th class="px-4 py-3 text-left">Triase</th><th class="px-4 py-3 text-left">Kunjungan / Pasien</th><th class="px-4 py-3 text-left">Keluhan</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="v in visits" :key="v.id" :class="triageRail(v.triage_level)" class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="rounded-md border px-2.5 py-1 text-[11px] font-black" :class="triageBadge(v.triage_level)">{{ v.triage_level || 'KUNING' }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-mono font-bold text-slate-900">{{ v.visit_no }}</div>
                                    <div class="font-semibold text-slate-700">{{ v.patient?.name }} ({{ v.patient?.medical_record_no }})</div>
                                </td>
                                <td class="px-4 py-3 text-slate-700">{{ v.chief_complaint || '-' }}</td>
                                <td class="px-4 py-3"><StatusBadge :status="v.status" /></td>
                                <td class="px-4 py-3 text-right whitespace-nowrap space-x-3">
                                    <Link :href="`/simrs/rme?visit_id=${v.id}`" class="text-teal-700 font-bold hover:underline">RME</Link>
                                    <a
                                        v-if="can('simrs.print.clinical') && v.patient_id"
                                        :href="`/simrs/print/wristband/${v.patient_id}`"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-slate-700 font-bold hover:underline"
                                    >
                                        Gelang SKP 1
                                    </a>
                                    <button
                                        v-if="(can('simrs.igd.view') || can('simrs.rme.view')) && v.patient_id"
                                        type="button"
                                        @click="breakGlassTarget = v"
                                        class="text-rose-700 font-bold hover:underline"
                                    >
                                        Break-the-Glass
                                    </button>
                                    <button v-if="v.status !== 'COMPLETED' && v.status !== 'CANCELLED'" type="button" @click="openTriageModal(v, 'OBSERVATION')" class="text-amber-700 font-bold hover:underline">
                                        Update Triase / Observasi
                                    </button>
                                    <button v-if="v.status !== 'COMPLETED' && v.status !== 'CANCELLED'" type="button" @click="openTriageModal(v, 'COMPLETED')" class="text-emerald-700 font-bold hover:underline">
                                        Selesai / Disposisi
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <ConfirmActionModal
                :open="Boolean(triageTarget)"
                :title="`Perbarui Triase & Status IGD — ${triageTarget?.visit_no || ''}`"
                :description="`Pasien: ${triageTarget?.patient?.name || '-'}`"
                confirm-label="Simpan Perubahan IGD"
                variant="teal"
                :processing="triageForm.processing"
                @close="triageTarget = null"
                @confirm="submitTriageUpdate"
            >
                <div class="space-y-3 text-xs">
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Level Triase</label>
                        <select v-model="triageForm.triage_level" class="hospital-input font-bold">
                            <option value="MERAH">MERAH</option>
                            <option value="KUNING">KUNING</option>
                            <option value="HIJAU">HIJAU</option>
                            <option value="HITAM">HITAM</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Status Layanan</label>
                        <select v-model="triageForm.status" class="hospital-input">
                            <option value="TRIAGE">TRIAGE</option>
                            <option value="IN_EXAMINATION">IN_EXAMINATION</option>
                            <option value="OBSERVATION">OBSERVATION</option>
                            <option value="COMPLETED">COMPLETED (Selesai IGD)</option>
                        </select>
                    </div>
                    <div v-if="triageForm.status === 'COMPLETED'" class="space-y-1">
                        <label class="block font-semibold text-slate-700">Disposisi Pasien</label>
                        <select v-model="triageForm.disposition" class="hospital-input">
                            <option value="PULANG">Pulang / Rawat Jalan</option>
                            <option value="RAWAT_INAP">Alih Rawat Inap</option>
                            <option value="RUJUK">Rujuk RS Lain</option>
                            <option value="MENINGGAL">Meninggal</option>
                        </select>
                    </div>
                </div>
            </ConfirmActionModal>

            <ConfirmActionModal
                :open="Boolean(breakGlassTarget)"
                :title="`Akses Darurat Break-the-Glass — ${breakGlassTarget?.patient?.name || ''}`"
                :description="`Kunjungan IGD ${breakGlassTarget?.visit_no || ''} (${breakGlassTarget?.patient?.medical_record_no || '-'}). Akses darurat PHI dicatat permanen ke log audit ISO 27799.`"
                confirm-label="Catat Akses Darurat"
                variant="rose"
                require-reason
                reason-label="Alasan Klinis Darurat (min. 10 karakter)"
                reason-placeholder="Contoh: Pasien trauma tidak sadar di IGD, perlu cek riwayat medis segera"
                :processing="breakingGlass"
                @close="breakGlassTarget = null"
                @confirm="confirmBreakGlass"
            />
        </div>
    </AdminLayout>
</template>
