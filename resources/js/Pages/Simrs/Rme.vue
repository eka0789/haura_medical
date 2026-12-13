<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ConfirmActionModal from '@/Components/Simrs/ConfirmActionModal.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    visits: { type: Array, default: () => [] },
    activeVisit: { type: Object, default: null },
    icd10List: { type: Array, default: () => [] },
    icd9List: { type: Array, default: () => [] },
    tariffs: { type: Array, default: () => [] },
    medicines: { type: Array, default: () => [] },
});

const page = usePage();
const appName = computed(() => page.props.app_name || 'HAURA MEDICAL');
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error || page.props.errors?.emergency_reason);
const userPerms = computed(() => page.props.auth?.user?.permissions ?? []);
const isSuperadmin = computed(() => Boolean(page.props.auth?.user?.is_superadmin));
const can = (perm) => isSuperadmin.value || userPerms.value.includes(perm);

const buildSoapState = (v) => ({
    subjective: v?.medical_record?.subjective || '',
    objective: v?.medical_record?.objective || '',
    assessment: v?.medical_record?.assessment || '',
    plan: v?.medical_record?.plan || '',
    primary_icd10: v?.medical_record?.primary_icd10 || (props.icd10List[0]?.code || 'J06.9'),
    primary_icd10_display: v?.medical_record?.primary_icd10_display || '',
    procedures_icd9: v?.medical_record?.procedures_icd9 || [],
    nursing_notes: v?.medical_record?.nursing_notes || '',
    allergy_notes: v?.medical_record?.allergy_notes || '',
    referral_note: v?.medical_record?.referral_note || '',
    informed_consent_signed: Boolean(v?.medical_record?.informed_consent_signed),
    tariff_codes: [],
    vital_signs: v?.medical_record?.vital_signs || { bp_systolic: 120, bp_diastolic: 80, heart_rate: 80, temperature: 36.6, spo2: 98 },
});

const soapForm = useForm(buildSoapState(props.activeVisit));
const addendumForm = useForm({ reason: '', note: '' });
const rxForm = useForm({
    allergy_override_reason: '',
    items: [{ medicine_id: props.medicines[0]?.id || '', qty: 10, dosage: '3x1 tablet sesudah makan' }],
});

watch(() => props.activeVisit, (v) => {
    Object.assign(soapForm, buildSoapState(v));
});

const isLocked = computed(() => Boolean(props.activeVisit?.medical_record?.is_locked));
const showSignConfirm = ref(false);
const signing = ref(false);

const confirmSignAndLock = () => {
    if (!props.activeVisit?.medical_record) return;
    signing.value = true;
    router.post(`/simrs/rme/record/${props.activeVisit.medical_record.id}/sign`, {}, {
        onFinish: () => {
            signing.value = false;
            showSignConfirm.value = false;
        },
    });
};

const toggleTariff = (code) => {
    const idx = soapForm.tariff_codes.indexOf(code);
    if (idx === -1) soapForm.tariff_codes.push(code);
    else soapForm.tariff_codes.splice(idx, 1);
};

const toggleIcd9 = (code) => {
    const idx = soapForm.procedures_icd9.indexOf(code);
    if (idx === -1) soapForm.procedures_icd9.push(code);
    else soapForm.procedures_icd9.splice(idx, 1);
};

const removeRxRow = (idx) => {
    if (rxForm.items.length > 1) rxForm.items.splice(idx, 1);
};

const printResume = () => window.print();

const showBreakGlass = ref(false);
const breakingGlass = ref(false);
const confirmBreakGlass = (reason) => {
    if (!props.activeVisit?.patient_id) return;
    breakingGlass.value = true;
    router.post('/simrs/privasi-keamanan/break-glass', {
        patient_id: props.activeVisit.patient_id,
        visit_id: props.activeVisit.id,
        emergency_reason: reason,
    }, {
        preserveScroll: true,
        onFinish: () => {
            breakingGlass.value = false;
            showBreakGlass.value = false;
        },
    });
};

const syncingSatuSehat = ref(false);
const triggerSatuSehatSync = () => {
    if (!props.activeVisit) return;
    syncingSatuSehat.value = true;
    router.post(`/simrs/bridging/visits/${props.activeVisit.id}/sync-satusehat`, {}, {
        preserveScroll: true,
        onFinish: () => { syncingSatuSehat.value = false; },
    });
};

// Async ICD-10 & Medicine Search (Scalable for 70k+ ICD codes)
const icdQuery = ref('');
const icdOptions = ref(props.icd10List || []);
const searchIcd = async () => {
    const res = await axios.get('/simrs/lookup/icd', { params: { system: 'ICD-10', q: icdQuery.value } });
    icdOptions.value = res.data?.items || [];
};

const medQuery = ref('');
const medicineOptions = ref(props.medicines || []);
const searchMedicines = async () => {
    const res = await axios.get('/simrs/lookup/medicines', { params: { q: medQuery.value } });
    medicineOptions.value = res.data?.items || [];
};

// AI Clinical Assistant (SOAP Scribe, Discharge Resume, CDSS Safety Check)
const showAiPanel = ref(true);
const aiNotes = ref('');
const aiBusy = ref(false);
const aiError = ref('');
const aiResume = ref(null);
const aiCdss = ref(null);

const runAiSoapDraft = async () => {
    if (!props.activeVisit || !aiNotes.value.trim()) return;
    aiBusy.value = true;
    aiError.value = '';
    try {
        const res = await axios.post(`/simrs/ai/visits/${props.activeVisit.id}/soap-draft`, { notes: aiNotes.value });
        const d = res.data?.data || {};
        if (d.subjective) soapForm.subjective = d.subjective;
        if (d.objective) soapForm.objective = d.objective;
        if (d.assessment) soapForm.assessment = d.assessment;
        if (d.plan) soapForm.plan = d.plan;
    } catch (err) {
        aiError.value = err.response?.data?.message || 'Gagal membuat draf SOAP AI.';
    } finally {
        aiBusy.value = false;
    }
};

const runAiResume = async () => {
    if (!props.activeVisit) return;
    aiBusy.value = true;
    aiError.value = '';
    try {
        const res = await axios.post(`/simrs/ai/visits/${props.activeVisit.id}/discharge-resume`);
        aiResume.value = res.data;
    } catch (err) {
        aiError.value = err.response?.data?.message || 'Gagal menyusun Resume Medis AI.';
    } finally {
        aiBusy.value = false;
    }
};

const runAiCdss = async () => {
    if (!props.activeVisit) return;
    const ids = rxForm.items.map((i) => Number(i.medicine_id)).filter(Boolean);
    if (!ids.length) return;
    aiBusy.value = true;
    aiError.value = '';
    try {
        const res = await axios.post(`/simrs/ai/visits/${props.activeVisit.id}/cdss-safety`, { medicine_ids: ids });
        aiCdss.value = res.data;
    } catch (err) {
        aiError.value = err.response?.data?.message || 'Gagal menjalankan CDSS Safety Check.';
    } finally {
        aiBusy.value = false;
    }
};
</script>

<template>
    <Head title="Rekam Medis Elektronik (RME)" />
    <AdminLayout
        title="Rekam Medis Elektronik (RME)"
        subtitle="Catatan SOAP klinis, tanda vital, pengkodean ICD-10/ICD-9-CM, tindakan tarif, pengesahan TTE, dan E-Resep."
    >
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 print:hidden">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-900">Workspace Klinis &amp; E-Resep Terintegrasi</h1>
                    <p class="text-xs sm:text-sm text-slate-600 mt-0.5">Setelah disahkan secara elektronik (TTE), rekam medis dikunci permanen dan hanya dapat ditambah melalui Addendum.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="activeVisit && can('simrs.bridging.sync')"
                        type="button"
                        :disabled="syncingSatuSehat"
                        @click="triggerSatuSehatSync"
                        class="rounded-xl bg-teal-700 px-4 py-2 text-xs font-bold text-white hover:bg-teal-800 transition disabled:opacity-50"
                    >
                        {{ syncingSatuSehat ? 'Menyinkronkan...' : 'Sync SATUSEHAT FHIR' }}
                    </button>
                    <a
                        v-if="activeVisit && can('simrs.penunjang.order')"
                        href="/simrs/penunjang"
                        class="rounded-xl border border-teal-300 bg-teal-50 px-3.5 py-2 text-xs font-bold text-teal-800 hover:bg-teal-100 transition"
                    >
                        Order Lab / Radiologi
                    </a>
                    <a
                        v-if="activeVisit && can('simrs.print.clinical')"
                        :href="`/simrs/print/resume-medis/${activeVisit.id}`"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-800 hover:bg-slate-50 transition"
                    >
                        Cetak Resume Medis (QR TTE)
                    </a>
                    <button v-else-if="activeVisit" type="button" @click="printResume" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-800 hover:bg-slate-50 transition">
                        Cetak Resume Medis
                    </button>
                    <a
                        v-if="activeVisit?.patient_id && can('simrs.print.clinical')"
                        :href="`/simrs/print/wristband/${activeVisit.patient_id}`"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 transition"
                    >
                        Gelang SKP 1
                    </a>
                    <button
                        v-if="activeVisit?.patient_id && (can('simrs.rme.view') || can('simrs.igd.view'))"
                        type="button"
                        @click="showBreakGlass = true"
                        class="rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-2 text-xs font-bold text-rose-800 hover:bg-rose-100 transition"
                    >
                        Break-the-Glass
                    </button>
                </div>
            </div>

            <ToastBanner :success="flashSuccess" :error="flashError" />

            <!-- Print-only Hospital Letterhead -->
            <div class="hidden print:block border-b-2 border-slate-900 pb-3 mb-4">
                <div class="text-lg font-black uppercase">{{ appName }}</div>
                <div class="text-xs text-slate-700">RESUME MEDIS ELEKTRONIK PASIEN</div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Sidebar daftar kunjungan -->
                <div class="lg:col-span-4 hospital-card p-4 space-y-2.5 max-h-[78vh] overflow-y-auto print:hidden">
                    <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Antrean Pasien Aktif</h2>
                        <span class="text-[11px] font-mono font-bold text-slate-500">{{ visits.length }}</span>
                    </div>
                    <EmptyState v-if="visits.length === 0" title="Tidak ada kunjungan" description="Pasien yang didaftarkan akan muncul di sini." />
                    <button
                        v-for="v in visits"
                        :key="v.id"
                        type="button"
                        @click="router.get('/simrs/rme', { visit_id: v.id })"
                        class="w-full text-left rounded-xl border p-3.5 transition"
                        :class="activeVisit?.id === v.id ? 'border-teal-700 bg-teal-50/75 ring-1 ring-teal-700/20' : 'border-slate-200 hover:bg-slate-50'"
                    >
                        <div class="flex items-center justify-between text-xs font-bold">
                            <span class="text-slate-900 truncate">{{ v.patient?.name }}</span>
                            <span class="font-mono text-[11px] text-teal-800 shrink-0">{{ v.queue_no || v.visit_type }}</span>
                        </div>
                        <div class="text-[11px] text-slate-500 font-mono mt-0.5">{{ v.patient?.medical_record_no }} &bull; {{ v.visit_no }}</div>
                        <div class="mt-2 flex flex-wrap items-center gap-1.5">
                            <StatusBadge :status="v.status" />
                            <span v-if="v.medical_record?.is_locked" class="rounded-md bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">TTE Terkunci</span>
                        </div>
                    </button>
                </div>

                <!-- Area Kerja RME -->
                <div class="lg:col-span-8 space-y-6">
                    <div v-if="!activeVisit" class="hospital-card p-12">
                        <EmptyState title="Pilih Pasien" description="Klik salah satu kunjungan di panel sebelah kiri untuk membuka Rekam Medis Elektronik." />
                    </div>

                    <template v-else>
                        <!-- Banner Identitas Pasien & Peringatan Alergi -->
                        <div class="hospital-card p-5 flex flex-wrap items-center justify-between gap-4">
                            <div>
                                <div class="text-lg font-bold text-slate-900">{{ activeVisit.patient?.name }}</div>
                                <div class="text-xs font-mono text-slate-600 mt-0.5">
                                    No. RM: {{ activeVisit.patient?.medical_record_no }} &bull; {{ activeVisit.visit_no }} &bull; {{ activeVisit.poliklinik?.name || activeVisit.visit_type }}
                                </div>
                                <div class="mt-2 flex flex-wrap gap-1.5 text-[10px] font-mono">
                                    <span class="rounded-md border px-2 py-0.5" :class="activeVisit.patient?.satusehat_patient_id ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-50 text-slate-500'">
                                        IHS Pasien: {{ activeVisit.patient?.satusehat_patient_id || 'Belum Sync' }}
                                    </span>
                                    <span class="rounded-md border px-2 py-0.5" :class="activeVisit.satusehat_encounter_id ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-50 text-slate-500'">
                                        Encounter: {{ activeVisit.satusehat_encounter_id || 'Belum Sync' }}
                                    </span>
                                    <span class="rounded-md border px-2 py-0.5" :class="activeVisit.medical_record?.satusehat_condition_id ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-50 text-slate-500'">
                                        Condition: {{ activeVisit.medical_record?.satusehat_condition_id || 'Belum Sync' }}
                                    </span>
                                </div>
                                <div v-if="(activeVisit.patient?.allergies || []).length" class="mt-2.5 inline-flex items-center gap-1.5 rounded-lg border border-rose-300 bg-rose-50 px-3 py-1 text-xs font-bold text-rose-900">
                                    <span>⚠ Peringatan Alergi:</span>
                                    <span>{{ activeVisit.patient.allergies.join(', ') }}</span>
                                </div>
                            </div>
                            <div v-if="isLocked" class="rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-950">
                                <div class="font-bold">✓ Disahkan Elektronik (TTE)</div>
                                <div class="text-[11px] font-mono mt-0.5">Oleh: {{ activeVisit.medical_record?.signer?.name }}</div>
                            </div>
                        </div>

                        <!-- AI Clinical Assistant (UU PDP De-identified) -->
                        <div v-if="can('simrs.ai.clinical')" class="hospital-card p-5 space-y-3 border-teal-200 print:hidden">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="rounded-md bg-teal-700 px-2 py-0.5 text-[10px] font-bold text-white">AI ASSISTANT</span>
                                    <h3 class="text-xs font-bold text-slate-900">AI Clinical Scribe, Auto-Resume Medis &amp; CDSS (De-identified UU PDP)</h3>
                                </div>
                                <div class="flex gap-2">
                                    <button type="button" :disabled="aiBusy" @click="runAiResume" class="rounded-lg border border-slate-300 bg-white px-3 py-1 text-[11px] font-bold text-slate-800 hover:bg-slate-50">
                                        Auto-Resume Pulang
                                    </button>
                                    <button type="button" @click="showAiPanel = !showAiPanel" class="text-[11px] font-bold text-teal-700 hover:underline">
                                        {{ showAiPanel ? 'Sembunyikan' : 'Tampilkan' }}
                                    </button>
                                </div>
                            </div>
                            <div v-if="showAiPanel" class="space-y-2.5 text-xs">
                                <div class="flex flex-col sm:flex-row gap-2">
                                    <input v-model="aiNotes" type="text" placeholder="Ketik catatan singkat dokter (mis: Demam batuk 3 hari, TD 120/80, rencana PCT)..." class="hospital-input flex-1" />
                                    <button type="button" :disabled="aiBusy || isLocked" @click="runAiSoapDraft" class="hospital-btn-primary px-4 py-2">
                                        {{ aiBusy ? 'Memproses...' : 'Susun Draf SOAP AI' }}
                                    </button>
                                </div>
                                <div v-if="aiError" class="text-rose-700 font-semibold">{{ aiError }}</div>
                                <div v-if="aiResume" class="rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-1 text-[11px]">
                                    <div class="font-bold text-slate-900">Draf Resume Medis Pulang:</div>
                                    <div><strong>Masuk:</strong> {{ aiResume.data.ringkasan_masuk }}</div>
                                    <div><strong>Diagnosis:</strong> {{ aiResume.data.diagnosis_akhir }}</div>
                                    <div><strong>Terapi:</strong> {{ aiResume.data.terapi_pulang }}</div>
                                    <div><strong>Kontrol:</strong> {{ aiResume.data.instruksi_kontrol }}</div>
                                    <div class="text-[10px] text-slate-500">{{ aiResume.disclaimer }}</div>
                                </div>
                            </div>
                        </div>

                        <!-- Form SOAP & Tanda Vital -->
                        <form @submit.prevent="soapForm.post(`/simrs/rme/visit/${activeVisit.id}/soap`)" class="hospital-card p-6 space-y-5">
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                                <h2 class="text-sm font-bold text-slate-900">Catatan Perkembangan Klinis (SOAP &amp; TTV)</h2>
                                <button
                                    v-if="activeVisit.medical_record && !isLocked && can('simrs.rme.sign')"
                                    type="button"
                                    @click="showSignConfirm = true"
                                    class="rounded-xl bg-emerald-700 px-3.5 py-2 text-xs font-bold text-white hover:bg-emerald-800 transition print:hidden"
                                >
                                    Sahkan &amp; Kunci (TTE)
                                </button>
                            </div>

                            <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs tabular-nums">
                                <div class="space-y-1">
                                    <label class="block text-[11px] font-semibold text-slate-600">TD Sistol (mmHg)</label>
                                    <input v-model="soapForm.vital_signs.bp_systolic" :disabled="isLocked" type="number" class="hospital-input font-mono" />
                                </div>
                                <div class="space-y-1">
                                    <label class="block text-[11px] font-semibold text-slate-600">TD Diastol (mmHg)</label>
                                    <input v-model="soapForm.vital_signs.bp_diastolic" :disabled="isLocked" type="number" class="hospital-input font-mono" />
                                </div>
                                <div class="space-y-1">
                                    <label class="block text-[11px] font-semibold text-slate-600">Nadi (/mnt)</label>
                                    <input v-model="soapForm.vital_signs.heart_rate" :disabled="isLocked" type="number" class="hospital-input font-mono" />
                                </div>
                                <div class="space-y-1">
                                    <label class="block text-[11px] font-semibold text-slate-600">Suhu (&deg;C)</label>
                                    <input v-model="soapForm.vital_signs.temperature" :disabled="isLocked" type="number" step="0.1" class="hospital-input font-mono" />
                                </div>
                                <div class="space-y-1">
                                    <label class="block text-[11px] font-semibold text-slate-600">SpO2 (%)</label>
                                    <input v-model="soapForm.vital_signs.spo2" :disabled="isLocked" type="number" class="hospital-input font-mono" />
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                                <div class="space-y-1">
                                    <label class="block font-semibold text-slate-700">Subjective (Anamnesis) <span class="text-rose-600">*</span></label>
                                    <textarea v-model="soapForm.subjective" :disabled="isLocked" rows="3" required placeholder="Keluhan utama, riwayat penyakit..." class="hospital-input"></textarea>
                                </div>
                                <div class="space-y-1">
                                    <label class="block font-semibold text-slate-700">Objective (Pemeriksaan Fisik) <span class="text-rose-600">*</span></label>
                                    <textarea v-model="soapForm.objective" :disabled="isLocked" rows="3" required placeholder="Hasil pemeriksaan fisik & penunjang..." class="hospital-input"></textarea>
                                </div>
                                <div class="space-y-1">
                                    <label class="block font-semibold text-slate-700">Assessment (Diagnosa Kerja) <span class="text-rose-600">*</span></label>
                                    <textarea v-model="soapForm.assessment" :disabled="isLocked" rows="2" required placeholder="Diagnosa kerja klinis..." class="hospital-input"></textarea>
                                </div>
                                <div class="space-y-1">
                                    <label class="block font-semibold text-slate-700">Plan (Terapi &amp; Edukasi) <span class="text-rose-600">*</span></label>
                                    <textarea v-model="soapForm.plan" :disabled="isLocked" rows="2" required placeholder="Rencana terapi, tindak lanjut, edukasi..." class="hospital-input"></textarea>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                                <div class="space-y-1.5">
                                    <label class="block font-semibold text-slate-700">Diagnosis Utama (ICD-10)</label>
                                    <div v-if="!isLocked" class="flex gap-1.5">
                                        <input v-model="icdQuery" type="text" placeholder="Cari kode/nama ICD-10..." class="hospital-input py-1.5 text-[11px]" @keyup.enter.prevent="searchIcd" />
                                        <button type="button" @click="searchIcd" class="rounded-lg border border-slate-300 px-2.5 text-[11px] font-bold hover:bg-slate-50">Cari</button>
                                    </div>
                                    <select v-model="soapForm.primary_icd10" :disabled="isLocked" class="hospital-input">
                                        <option v-for="icd in icdOptions" :key="icd.code" :value="icd.code">{{ icd.code }} - {{ icd.description_id || icd.description }}</option>
                                    </select>
                                </div>
                                <div class="flex items-end">
                                    <label class="flex w-full items-center gap-2.5 rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5 cursor-pointer">
                                        <input v-model="soapForm.informed_consent_signed" :disabled="isLocked" type="checkbox" class="rounded text-teal-700" />
                                        <span class="text-xs font-semibold text-slate-700">Informed Consent Tindakan Disetujui</span>
                                    </label>
                                </div>
                            </div>

                            <!-- ICD-9-CM & Tindakan/Tarif -->
                            <div v-if="!isLocked && (icd9List.length || tariffs.length)" class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-1 print:hidden">
                                <div v-if="icd9List.length" class="space-y-1.5">
                                    <p class="text-xs font-semibold text-slate-700">Prosedur ICD-9-CM</p>
                                    <div class="flex flex-wrap gap-1.5">
                                        <button
                                            v-for="p9 in icd9List"
                                            :key="p9.code"
                                            type="button"
                                            @click="toggleIcd9(p9.code)"
                                            class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition"
                                            :class="soapForm.procedures_icd9.includes(p9.code) ? 'border-teal-700 bg-teal-50 text-teal-900' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                                        >
                                            {{ p9.code }} &bull; {{ p9.description_id || p9.description }}
                                        </button>
                                    </div>
                                </div>

                                <div v-if="tariffs.length" class="space-y-1.5">
                                    <p class="text-xs font-semibold text-slate-700">Tindakan / Penunjang (Auto Tagih Kasir)</p>
                                    <div class="flex flex-wrap gap-1.5">
                                        <button
                                            v-for="tf in tariffs"
                                            :key="tf.code"
                                            type="button"
                                            @click="toggleTariff(tf.code)"
                                            class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition"
                                            :class="soapForm.tariff_codes.includes(tf.code) ? 'border-teal-700 bg-teal-50 text-teal-900' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                                        >
                                            {{ tf.name }} (Rp {{ Number(tf.price).toLocaleString('id-ID') }})
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-1">
                                <label class="block text-xs font-semibold text-slate-700">Catatan Keperawatan / Asuhan</label>
                                <textarea v-model="soapForm.nursing_notes" :disabled="isLocked" rows="2" placeholder="Observasi perawat, asuhan keperawatan..." class="hospital-input"></textarea>
                            </div>

                            <div v-if="!isLocked && can('simrs.rme.write')" class="flex justify-end print:hidden">
                                <button type="submit" :disabled="soapForm.processing" class="hospital-btn-primary px-5 py-2.5">
                                    {{ soapForm.processing ? 'Menyimpan...' : 'Simpan SOAP & Tagihan Konsultasi' }}
                                </button>
                            </div>
                        </form>

                        <!-- Addendum Permanen jika Terkunci -->
                        <div v-if="isLocked && activeVisit.medical_record" class="hospital-card p-6 space-y-4">
                            <h3 class="text-sm font-bold text-slate-900">Addendum Permanen (Rekam Medis Terkunci)</h3>
                            <div v-for="ad in activeVisit.medical_record.addendums || []" :key="ad.id" class="rounded-xl bg-slate-50 p-3.5 text-xs border border-slate-200">
                                <div class="font-bold text-slate-900">{{ ad.author_name }} &bull; Alasan: {{ ad.reason }}</div>
                                <div class="text-slate-700 mt-1">{{ ad.note }}</div>
                            </div>
                            <form
                                v-if="can('simrs.rme.addendum')"
                                @submit.prevent="addendumForm.post(`/simrs/rme/record/${activeVisit.medical_record.id}/addendum`, { onSuccess: () => addendumForm.reset() })"
                                class="grid grid-cols-1 gap-3 pt-2 print:hidden"
                            >
                                <input v-model="addendumForm.reason" type="text" placeholder="Alasan Addendum *" required class="hospital-input" />
                                <textarea v-model="addendumForm.note" rows="2" placeholder="Catatan Tambahan Resmi *" required class="hospital-input"></textarea>
                                <button type="submit" :disabled="addendumForm.processing" class="w-fit rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white hover:bg-slate-800">
                                    Tambah Addendum Permanen
                                </button>
                            </form>
                        </div>

                        <!-- E-Resep (Hanya peran dengan simrs.rme.prescribe) -->
                        <form
                            v-if="can('simrs.rme.prescribe')"
                            @submit.prevent="rxForm.post(`/simrs/rme/visit/${activeVisit.id}/prescription`, { onSuccess: () => rxForm.reset('allergy_override_reason') })"
                            class="hospital-card p-6 space-y-4 print:hidden"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                                <h3 class="text-sm font-bold text-slate-900">E-Resep Elektronik (Cek Alergi &amp; CDSS Otomatis)</h3>
                                <div class="flex flex-wrap items-center gap-2">
                                    <input v-model="medQuery" type="text" placeholder="Cari obat/KFA..." class="hospital-input py-1 text-[11px] w-40" @keyup.enter.prevent="searchMedicines" />
                                    <button type="button" @click="searchMedicines" class="rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-bold hover:bg-slate-50">Cari Obat</button>
                                    <button v-if="can('simrs.ai.clinical')" type="button" :disabled="aiBusy" @click="runAiCdss" class="rounded-lg bg-slate-900 px-3 py-1 text-[11px] font-bold text-white hover:bg-slate-800">
                                        AI Cek Interaksi (CDSS)
                                    </button>
                                    <button type="button" @click="rxForm.items.push({ medicine_id: medicineOptions[0]?.id || '', qty: 5, dosage: '3x1 sesudah makan' })" class="text-xs font-bold text-teal-700 hover:underline">
                                        + Tambah Baris Obat
                                    </button>
                                </div>
                            </div>

                            <div v-if="aiCdss" class="rounded-xl border p-3.5 text-xs space-y-1.5" :class="aiCdss.data.safe_to_prescribe ? 'border-emerald-200 bg-emerald-50/60' : 'border-rose-300 bg-rose-50'">
                                <div class="font-bold">AI CDSS Drug Safety — Status: {{ aiCdss.data.highest_severity }}</div>
                                <div v-if="!(aiCdss.data.alerts || []).length" class="text-emerald-800">Tidak ditemukan interaksi obat mayor atau konflik alergi silang.</div>
                                <div v-for="(al, idx) in aiCdss.data.alerts || []" :key="idx" class="text-[11px]">
                                    <strong class="font-mono">[{{ al.severity }}]</strong> {{ al.message }} <span class="text-slate-600">({{ al.recommendation }})</span>
                                </div>
                                <div class="text-[10px] text-slate-500">{{ aiCdss.disclaimer }}</div>
                            </div>

                            <div v-for="(item, idx) in rxForm.items" :key="idx" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center text-xs">
                                <select v-model="item.medicine_id" class="sm:col-span-5 hospital-input">
                                    <option v-for="m in medicineOptions" :key="m.id" :value="m.id">{{ m.name }} (Rp {{ Number(m.sell_price).toLocaleString('id-ID') }})</option>
                                </select>
                                <input v-model="item.qty" type="number" min="1" class="sm:col-span-2 hospital-input font-mono" />
                                <input v-model="item.dosage" type="text" placeholder="Aturan pakai" class="sm:col-span-4 hospital-input" />
                                <button type="button" :disabled="rxForm.items.length <= 1" @click="removeRxRow(idx)" class="sm:col-span-1 text-rose-600 font-bold text-xs hover:underline disabled:opacity-30">
                                    Hapus
                                </button>
                            </div>

                            <div class="space-y-1">
                                <label class="block text-xs font-semibold text-slate-700">Alasan Override Alergi (isi hanya jika ada konflik alergi)</label>
                                <input v-model="rxForm.allergy_override_reason" type="text" placeholder="Alasan klinis dokter..." class="hospital-input" />
                            </div>

                            <div class="flex justify-end">
                                <button type="submit" :disabled="rxForm.processing" class="hospital-btn-primary px-5 py-2.5">
                                    {{ rxForm.processing ? 'Mengirim...' : 'Kirim E-Resep ke Farmasi' }}
                                </button>
                            </div>
                        </form>
                    </template>
                </div>
            </div>

            <!-- TTE Sign & Lock Confirmation Modal -->
            <ConfirmActionModal
                :open="showSignConfirm"
                title="Sahkan &amp; Kunci Rekam Medis (TTE)?"
                description="Setelah disahkan, catatan SOAP tidak dapat diubah lagi. Koreksi lanjutan hanya dapat dibuat melalui mekanisme Addendum permanen."
                confirm-label="Ya, Sahkan &amp; Kunci TTE"
                variant="teal"
                :processing="signing"
                @close="showSignConfirm = false"
                @confirm="confirmSignAndLock"
            />

            <!-- Break-the-Glass Emergency Access Modal -->
            <ConfirmActionModal
                :open="showBreakGlass"
                :title="`Akses Darurat Break-the-Glass — ${activeVisit?.patient?.name || ''}`"
                :description="`Tindakan ini mencatat pembukaan akses darurat PHI (No. RM: ${activeVisit?.patient?.medical_record_no || '-'}) ke log audit ISO 27799 untuk ditinjau Komite Privasi/Etik.`"
                confirm-label="Catat Akses Darurat"
                variant="rose"
                require-reason
                reason-label="Alasan Klinis Darurat (min. 10 karakter)"
                reason-placeholder="Contoh: Pasien tidak sadar di ruang tindakan, butuh riwayat alergi segera"
                :processing="breakingGlass"
                @close="showBreakGlass = false"
                @confirm="confirmBreakGlass"
            />
        </div>
    </AdminLayout>
</template>
