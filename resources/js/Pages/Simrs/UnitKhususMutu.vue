<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    assessments: { type: Array, default: () => [] },
    documents: { type: Array, default: () => [] },
    specialtyRecords: { type: Array, default: () => [] },
    qualityEvents: { type: Array, default: () => [] },
    credentialAlerts: { type: Array, default: () => [] },
    serviceFees: { type: Array, default: () => [] },
    visits: { type: Array, default: () => [] },
    tariffs: { type: Array, default: () => [] },
    allowedUnits: { type: Array, default: () => [] },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);
const activeTab = ref('ews');

const assessForm = useForm({
    visit_id: props.visits[0]?.id || '',
    assessment_type: 'AWAL_KEPERAWATAN',
    pain_score: 2,
    fall_risk_score: 15,
    nutrition_score: 0,
    gcs_score: 15,
    fluid_intake_ml: 1500,
    fluid_output_ml: 1200,
    diet_order: 'Diet Lunak TKTP',
    vitals_json: { bp_systolic: 120, heart_rate: 82, respiratory_rate: 18, temperature: 36.7, spo2: 98, avpu: 'A' },
    findings: '',
});

const docForm = useForm({
    visit_id: props.visits[0]?.id || '',
    doc_type: 'GENERAL_CONSENT',
    title: 'General Consent Rawat Pasien',
    signer_name: '',
    witness_name: '',
    content_json: { keterangan: 'Pasien/keluarga menyetujui tata tertib, hak kewajiban, dan tindakan medis standar RS.' },
});

const specForm = useForm({
    visit_id: props.visits[0]?.id || '',
    unit_type: 'HEMODIALISA',
    service_name: '',
    tariff_id: '',
    clinical_notes: '',
});

const qualityForm = useForm({
    category: 'PPI_HAIS',
    unit: 'Rawat Inap',
    title: '',
    severity: 'LOW',
    visit_id: '',
    description: '',
});

const ewsBadge = (lvl) => {
    if (lvl === 'CRITICAL') return 'bg-rose-600 text-white';
    if (lvl === 'HIGH') return 'bg-amber-400 text-slate-950';
    return 'bg-emerald-100 text-emerald-800';
};
</script>

<template>
    <Head title="Unit Khusus, EWS/ICU, Mutu STARKES &amp; Kredensial" />
    <AdminLayout
        title="Asesmen EWS/ICU, Unit Khusus Tipe B/A, Mutu STARKES &amp; Kredensial"
        subtitle="Skoring NEWS2 Early Warning, Surat &amp; Consent Elektronik, Hemodialisa/Rehab/BDRS/CSSD/Gizi, Pelaporan PPI/IKP/INM, serta Jasa Medis &amp; STR/SIP."
    >
        <div class="space-y-6">
            <ToastBanner :success="flashSuccess" :error="flashError" />

            <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
                <button
                    v-for="t in [
                        ['ews', 'Asesmen Keperawatan & EWS/ICU'],
                        ['docs', 'Consent & Surat Medis'],
                        ['unit', 'Unit Khusus (HD/Rehab/BDRS/CSSD)'],
                        ['mutu', 'Mutu STARKES (PPI/IKP/INM)'],
                        ['sdm', 'Kredensial STR/SIP & Jasa Medis'],
                    ]"
                    :key="t[0]"
                    type="button"
                    @click="activeTab = t[0]"
                    class="rounded-xl px-3.5 py-2 text-xs font-bold transition"
                    :class="activeTab === t[0] ? 'bg-teal-700 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                >
                    {{ t[1] }}
                </button>
            </div>

            <!-- TAB 1: ASESMEN & EWS -->
            <div v-if="activeTab === 'ews'" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <form @submit.prevent="assessForm.post('/simrs/unit-khusus/assessments', { onSuccess: () => assessForm.reset('findings') })" class="lg:col-span-4 hospital-card p-5 space-y-3 text-xs h-fit">
                    <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">Catat Asesmen &amp; Skor NEWS2 EWS</h2>
                    <select v-model="assessForm.visit_id" required class="hospital-input">
                        <option v-for="v in visits" :key="v.id" :value="v.id">{{ v.visit_no }} &bull; {{ v.patient?.name }}</option>
                    </select>
                    <select v-model="assessForm.assessment_type" class="hospital-input">
                        <option value="AWAL_KEPERAWATAN">Asesmen Awal Keperawatan</option>
                        <option value="ICU_FLOWSHEET">ICU / NICU / PICU Flowsheet</option>
                        <option value="GIZI_MST">Skrining Gizi (MST)</option>
                        <option value="RISIKO_JATUH">Risiko Jatuh (Morse)</option>
                    </select>
                    <div class="grid grid-cols-3 gap-2 tabular-nums">
                        <div><label class="block text-[11px] font-semibold">TD Sistol</label><input v-model="assessForm.vitals_json.bp_systolic" type="number" class="hospital-input font-mono" /></div>
                        <div><label class="block text-[11px] font-semibold">Nadi</label><input v-model="assessForm.vitals_json.heart_rate" type="number" class="hospital-input font-mono" /></div>
                        <div><label class="block text-[11px] font-semibold">RR (/mnt)</label><input v-model="assessForm.vitals_json.respiratory_rate" type="number" class="hospital-input font-mono" /></div>
                        <div><label class="block text-[11px] font-semibold">Suhu (&deg;C)</label><input v-model="assessForm.vitals_json.temperature" type="number" step="0.1" class="hospital-input font-mono" /></div>
                        <div><label class="block text-[11px] font-semibold">SpO2 (%)</label><input v-model="assessForm.vitals_json.spo2" type="number" class="hospital-input font-mono" /></div>
                        <div><label class="block text-[11px] font-semibold">GCS</label><input v-model="assessForm.gcs_score" type="number" min="3" max="15" class="hospital-input font-mono" /></div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label class="block text-[11px] font-semibold">Intake (mL)</label><input v-model="assessForm.fluid_intake_ml" type="number" class="hospital-input font-mono" /></div>
                        <div><label class="block text-[11px] font-semibold">Output (mL)</label><input v-model="assessForm.fluid_output_ml" type="number" class="hospital-input font-mono" /></div>
                    </div>
                    <input v-model="assessForm.diet_order" type="text" placeholder="Order Diet Gizi..." class="hospital-input" />
                    <textarea v-model="assessForm.findings" rows="2" placeholder="Temuan klinis / observasi keperawatan..." class="hospital-input"></textarea>
                    <button type="submit" :disabled="assessForm.processing" class="hospital-btn-primary w-full py-2.5">Simpan Asesmen &amp; Hitung EWS</button>
                </form>

                <div class="lg:col-span-8 hospital-card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 font-bold text-sm text-slate-900">Riwayat Asesmen Klinis &amp; Early Warning Score</div>
                    <EmptyState v-if="assessments.length === 0" title="Belum ada asesmen klinis" description="Asesmen awal keperawatan & flowsheet ICU akan tercatat di sini." />
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                                <tr><th class="px-4 py-3 text-left">Pasien / Kunjungan</th><th class="px-4 py-3 text-left">Jenis</th><th class="px-4 py-3 text-left">Skor EWS</th><th class="px-4 py-3 text-left">Cairan / Diet</th><th class="px-4 py-3 text-left">Petugas</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="a in assessments" :key="a.id">
                                    <td class="px-4 py-3">
                                        <div class="font-semibold">{{ a.patient?.name }}</div>
                                        <div class="font-mono text-[11px] text-slate-500">{{ a.visit?.visit_no }}</div>
                                    </td>
                                    <td class="px-4 py-3 font-semibold">{{ a.assessment_type }}</td>
                                    <td class="px-4 py-3">
                                        <span class="rounded-md px-2 py-0.5 font-mono font-bold text-[11px]" :class="ewsBadge(a.ews_level)">
                                            EWS {{ a.ews_score }} ({{ a.ews_level }})
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-[11px]">In: {{ a.fluid_intake_ml ?? '-' }} / Out: {{ a.fluid_output_ml ?? '-' }} &bull; {{ a.diet_order || '-' }}</td>
                                    <td class="px-4 py-3">{{ a.author?.name }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 2: CONSENT & SURAT MEDIS -->
            <div v-if="activeTab === 'docs'" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <form @submit.prevent="docForm.post('/simrs/unit-khusus/documents', { onSuccess: () => docForm.reset('signer_name', 'witness_name') })" class="lg:col-span-4 hospital-card p-5 space-y-3 text-xs h-fit">
                    <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">Terbitkan General/Informed Consent &amp; Surat Medis</h2>
                    <select v-model="docForm.visit_id" required class="hospital-input">
                        <option v-for="v in visits" :key="v.id" :value="v.id">{{ v.visit_no }} &bull; {{ v.patient?.name }}</option>
                    </select>
                    <select v-model="docForm.doc_type" class="hospital-input">
                        <option value="GENERAL_CONSENT">General Consent Pendaftaran</option>
                        <option value="INFORMED_CONSENT">Informed Consent Tindakan</option>
                        <option value="RESUME_MEDIS">Ringkasan Pasien Pulang</option>
                        <option value="SURAT_SAKIT">Surat Keterangan Sakit</option>
                        <option value="SURAT_SEHAT">Surat Keterangan Sehat</option>
                        <option value="SURAT_LAHIR">Surat Keterangan Lahir</option>
                        <option value="SURAT_KEMATIAN">Surat Kematian</option>
                        <option value="RUJUKAN_SISRUTE">Surat Rujukan SISRUTE</option>
                    </select>
                    <input v-model="docForm.title" type="text" required placeholder="Judul dokumen..." class="hospital-input" />
                    <input v-model="docForm.signer_name" type="text" placeholder="Nama Penanda Tangan (Pasien/Dokter)" class="hospital-input" />
                    <input v-model="docForm.witness_name" type="text" placeholder="Nama Saksi (opsional)" class="hospital-input" />
                    <button type="submit" :disabled="docForm.processing" class="hospital-btn-primary w-full py-2.5">Terbitkan &amp; Segel Elektronik</button>
                </form>

                <div class="lg:col-span-8 hospital-card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 font-bold text-sm text-slate-900">Arsip Dokumen &amp; Persetujuan Medis Elektronik</div>
                    <EmptyState v-if="documents.length === 0" title="Belum ada dokumen medis diterbitkan" description="General Consent, Informed Consent, dan Surat Keterangan tersimpan di sini." />
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                                <tr><th class="px-4 py-3 text-left">No. Dokumen</th><th class="px-4 py-3 text-left">Tipe &amp; Judul</th><th class="px-4 py-3 text-left">Pasien</th><th class="px-4 py-3 text-left">Penanda Tangan</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="d in documents" :key="d.id">
                                    <td class="px-4 py-3 font-mono font-bold">{{ d.doc_no }}</td>
                                    <td class="px-4 py-3"><span class="font-bold text-teal-800">{{ d.doc_type }}</span><div class="text-slate-600">{{ d.title }}</div></td>
                                    <td class="px-4 py-3">{{ d.patient?.name }}</td>
                                    <td class="px-4 py-3">{{ d.signer_name || '-' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 3: UNIT KHUSUS -->
            <div v-if="activeTab === 'unit'" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <form @submit.prevent="specForm.post('/simrs/unit-khusus/records', { onSuccess: () => specForm.reset('service_name', 'clinical_notes') })" class="lg:col-span-4 hospital-card p-5 space-y-3 text-xs h-fit">
                    <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">Catat Layanan Unit Khusus RS Tipe B/A</h2>
                    <select v-model="specForm.visit_id" required class="hospital-input">
                        <option v-for="v in visits" :key="v.id" :value="v.id">{{ v.visit_no }} &bull; {{ v.patient?.name }}</option>
                    </select>
                    <select v-model="specForm.unit_type" class="hospital-input">
                        <option v-for="u in allowedUnits" :key="u" :value="u">{{ u }}</option>
                    </select>
                    <select v-model="specForm.tariff_id" class="hospital-input">
                        <option value="">-- Pilih Tarif (Opsional) --</option>
                        <option v-for="tf in tariffs" :key="tf.id" :value="tf.id">{{ tf.name }} (Rp {{ Number(tf.price).toLocaleString('id-ID') }})</option>
                    </select>
                    <input v-model="specForm.service_name" type="text" placeholder="Nama layanan / tindakan khusus..." class="hospital-input" />
                    <textarea v-model="specForm.clinical_notes" rows="2" placeholder="Parameter alat / catatan klinis..." class="hospital-input"></textarea>
                    <button type="submit" :disabled="specForm.processing" class="hospital-btn-primary w-full py-2.5">Simpan Order Unit Khusus</button>
                </form>

                <div class="lg:col-span-8 hospital-card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 font-bold text-sm text-slate-900">Pelayanan Hemodialisa, Rehab Medik, BDRS, PA, Gizi &amp; CSSD</div>
                    <EmptyState v-if="specialtyRecords.length === 0" title="Belum ada layanan unit khusus" description="Layanan HD, Rehab Medik, Bank Darah, PA, Gizi, CSSD akan tampil di sini." />
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                                <tr><th class="px-4 py-3 text-left">No. Catatan</th><th class="px-4 py-3 text-left">Unit &amp; Layanan</th><th class="px-4 py-3 text-left">Pasien</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="r in specialtyRecords" :key="r.id">
                                    <td class="px-4 py-3 font-mono font-bold">{{ r.record_no }}</td>
                                    <td class="px-4 py-3"><span class="font-bold text-teal-800">{{ r.unit_type }}</span><div class="text-slate-600">{{ r.service_name }}</div></td>
                                    <td class="px-4 py-3">{{ r.patient?.name }}</td>
                                    <td class="px-4 py-3"><StatusBadge :status="r.status" /></td>
                                    <td class="px-4 py-3 text-right">
                                        <button v-if="r.status !== 'COMPLETED'" type="button" @click="router.post(`/simrs/unit-khusus/records/${r.id}/complete`)" class="text-teal-700 font-bold hover:underline">Selesaikan</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 4: MUTU STARKES -->
            <div v-if="activeTab === 'mutu'" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <form @submit.prevent="qualityForm.post('/simrs/unit-khusus/quality-events', { onSuccess: () => qualityForm.reset('title', 'description') })" class="lg:col-span-4 hospital-card p-5 space-y-3 text-xs h-fit">
                    <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">Pelaporan Mutu &amp; Keselamatan (STARKES)</h2>
                    <select v-model="qualityForm.category" class="hospital-input">
                        <option value="PPI_HAIS">PPI — Surveilans HAIs (ILO/ISK/VAP)</option>
                        <option value="IKP_KNC">IKP — Kejadian Nyaris Cedera (KNC)</option>
                        <option value="IKP_KTC">IKP — Kejadian Tidak Cedera (KTC)</option>
                        <option value="IKP_KTD">IKP — Kejadian Tidak Diharapkan (KTD)</option>
                        <option value="IKP_SENTINEL">IKP — Kejadian Sentinel</option>
                        <option value="INM_MUTU">INM — Indikator Nasional Mutu</option>
                        <option value="IPSRS_KALIBRASI">IPSRS — Kalibrasi / Pemeliharaan Alkes</option>
                    </select>
                    <input v-model="qualityForm.unit" type="text" required placeholder="Unit pelapor..." class="hospital-input" />
                    <input v-model="qualityForm.title" type="text" required placeholder="Judul laporan / insiden..." class="hospital-input" />
                    <select v-model="qualityForm.severity" class="hospital-input">
                        <option value="LOW">LOW (Rendah)</option>
                        <option value="MODERATE">MODERATE (Sedang)</option>
                        <option value="HIGH">HIGH (Tinggi)</option>
                        <option value="SENTINEL">SENTINEL</option>
                    </select>
                    <textarea v-model="qualityForm.description" rows="2" required placeholder="Kronologi / detail temuan..." class="hospital-input"></textarea>
                    <button type="submit" :disabled="qualityForm.processing" class="hospital-btn-primary w-full py-2.5">Kirim Laporan Mutu</button>
                </form>

                <div class="lg:col-span-8 hospital-card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 font-bold text-sm text-slate-900">Register PPI, IKP, INM &amp; IPSRS</div>
                    <EmptyState v-if="qualityEvents.length === 0" title="Belum ada laporan mutu/insiden" description="Laporan keselamatan pasien dan pemeliharaan alkes akan tampil di sini." />
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                                <tr><th class="px-4 py-3 text-left">No.</th><th class="px-4 py-3 text-left">Kategori &amp; Judul</th><th class="px-4 py-3 text-left">Keparahan</th><th class="px-4 py-3 text-left">Status</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="q in qualityEvents" :key="q.id">
                                    <td class="px-4 py-3 font-mono font-bold">{{ q.event_no }}</td>
                                    <td class="px-4 py-3"><span class="font-bold text-slate-800">{{ q.category }}</span> ({{ q.unit }})<div class="text-slate-600">{{ q.title }}</div></td>
                                    <td class="px-4 py-3 font-bold">{{ q.severity }}</td>
                                    <td class="px-4 py-3"><StatusBadge :status="q.status" /></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 5: KREDENSIAL & JASA MEDIS -->
            <div v-if="activeTab === 'sdm'" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="hospital-card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 font-bold text-sm text-slate-900">Monitoring Masa Berlaku STR &amp; SIP Dokter</div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                                <tr><th class="px-4 py-3 text-left">Dokter</th><th class="px-4 py-3 text-left">STR</th><th class="px-4 py-3 text-left">SIP</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="c in credentialAlerts" :key="c.doctor_id">
                                    <td class="px-4 py-3 font-semibold">{{ c.name }}<div class="text-[11px] text-slate-500">{{ c.specialization }}</div></td>
                                    <td class="px-4 py-3 font-mono">{{ c.str_expires_at || '-' }} <StatusBadge :status="c.str_status" /></td>
                                    <td class="px-4 py-3 font-mono">{{ c.sip_expires_at || '-' }} <StatusBadge :status="c.sip_status" /></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="hospital-card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 font-bold text-sm text-slate-900">Akrual Jasa Medis Dokter</div>
                    <EmptyState v-if="serviceFees.length === 0" title="Belum ada akrual jasa medis" description="Jasa medis dihitung otomatis saat tindakan IBS/Unit Khusus diselesaikan." />
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                                <tr><th class="px-4 py-3 text-left">Dokter</th><th class="px-4 py-3 text-left">Layanan</th><th class="px-4 py-3 text-right">Jasa Medis</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="f in serviceFees" :key="f.id">
                                    <td class="px-4 py-3 font-semibold">{{ f.doctor?.name }}</td>
                                    <td class="px-4 py-3">{{ f.description }} ({{ f.share_pct }}%)</td>
                                    <td class="px-4 py-3 text-right font-mono font-bold text-emerald-700">Rp {{ Number(f.fee_amount).toLocaleString('id-ID') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
