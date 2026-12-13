<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    admissions: { type: Array, default: () => [] },
    rooms: { type: Array, default: () => [] },
    availableBeds: { type: Array, default: () => [] },
    eligibleVisits: { type: Array, default: () => [] },
    doctors: { type: Array, default: () => [] },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);
const userPerms = computed(() => page.props.auth?.user?.permissions ?? []);
const isSuperadmin = computed(() => Boolean(page.props.auth?.user?.is_superadmin));
const can = (perm) => isSuperadmin.value || userPerms.value.includes(perm);

const admitForm = useForm({
    visit_id: props.eligibleVisits[0]?.id || '',
    bed_id: props.availableBeds[0]?.id || '',
    care_class: props.availableBeds[0]?.room?.care_class || 'KELAS_1',
    attending_doctor_id: props.doctors[0]?.id || '',
});

const dischargeTarget = ref(null);
const dischargeForm = useForm({ disposition: 'PULANG', discharge_summary: '', force_unpaid_override: false });

const transferTarget = ref(null);
const transferForm = useForm({ new_bed_id: props.availableBeds[0]?.id || '', reason: '' });

// CPPT & e-MAR Workspace
const selectedAdmissionId = ref(props.admissions[0]?.id || null);
const selectedAdmission = computed(() =>
    props.admissions.find((a) => a.id === selectedAdmissionId.value) || props.admissions[0] || null
);
const clinicalTab = ref('cppt');

const cpptForm = useForm({
    profession: 'DOKTER',
    subjective: '',
    objective: '',
    assessment: '',
    plan: '',
    instruction: '',
});

const emarForm = useForm({
    prescription_id: '',
    medicine_name: '',
    dose: '500 mg',
    route: 'ORAL',
    status: 'GIVEN',
    notes: '',
    patient_barcode_scanned: false,
    medicine_barcode_scanned: false,
    verified_five_rights: false,
});

watch(
    () => selectedAdmission.value?.visit?.prescriptions,
    (rxs) => {
        if (rxs && rxs.length && !emarForm.medicine_name) {
            const firstItem = rxs[0]?.items?.[0];
            if (firstItem?.medicine?.name) {
                emarForm.prescription_id = rxs[0].id;
                emarForm.medicine_name = firstItem.medicine.name;
            }
        }
    },
    { immediate: true }
);

const billingDaily = ref(false);
const runDailyBilling = () => {
    billingDaily.value = true;
    router.post('/simrs/rawat-inap/bill-daily', {}, {
        onFinish: () => { billingDaily.value = false; },
    });
};

const verifyCppt = (noteId) => {
    router.post(`/simrs/rawat-inap/cppt/${noteId}/verify`, {}, { preserveScroll: true });
};

const markBedClean = (bedId) => {
    router.post(`/simrs/rawat-inap/beds/${bedId}/mark-clean`, {}, { preserveScroll: true });
};

const handleEsc = (e) => {
    if (e.key === 'Escape') {
        transferTarget.value = null;
        dischargeTarget.value = null;
    }
};

onMounted(() => window.addEventListener('keydown', handleEsc));
onBeforeUnmount(() => window.removeEventListener('keydown', handleEsc));
</script>

<template>
    <Head title="Rawat Inap & Manajemen Tempat Tidur" />
    <AdminLayout
        title="Rawat Inap & Manajemen Tempat Tidur"
        subtitle="Admisi kamar anti-double booking, peta okupansi bangsal, mutasi bed, dan pemulangan pasien."
    >
        <div class="space-y-6">
            <ToastBanner :success="flashSuccess" :error="flashError" />

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <form @submit.prevent="admitForm.post('/simrs/rawat-inap/admit')" class="hospital-card p-5 space-y-3.5 h-fit">
                    <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2.5">Admisi Pasien ke Kamar</h2>
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700">Kunjungan Aktif</label>
                        <select v-model="admitForm.visit_id" required class="hospital-input">
                            <option value="">-- Pilih Kunjungan Aktif --</option>
                            <option v-for="v in eligibleVisits" :key="v.id" :value="v.id">{{ v.visit_no }} &bull; {{ v.patient?.name }}</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700">Tempat Tidur Tersedia</label>
                        <select v-model="admitForm.bed_id" required class="hospital-input">
                            <option value="">-- Pilih Tempat Tidur Tersedia --</option>
                            <option v-for="b in availableBeds" :key="b.id" :value="b.id">{{ b.code }} &bull; {{ b.room?.name }} ({{ b.room?.care_class }})</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700">Dokter DPJP Penanggung Jawab</label>
                        <select v-model="admitForm.attending_doctor_id" class="hospital-input">
                            <option v-for="d in doctors" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                    </div>
                    <button type="submit" :disabled="admitForm.processing || availableBeds.length === 0" class="hospital-btn-primary w-full py-2.5">
                        {{ admitForm.processing ? 'Memproses...' : 'Tempatkan Pasien di Bed' }}
                    </button>
                </form>

                <div class="lg:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div v-for="r in rooms" :key="r.id" class="hospital-card p-4 space-y-3">
                        <div class="flex justify-between items-center text-xs font-bold">
                            <div>
                                <div class="text-slate-900 text-sm">{{ r.name }}</div>
                                <div class="text-[11px] font-normal text-slate-500">{{ r.ward }}</div>
                            </div>
                            <span class="rounded-lg bg-slate-100 border border-slate-200 px-2.5 py-1 text-[11px]">{{ r.care_class }}</span>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <div
                                v-for="b in r.beds"
                                :key="b.id"
                                class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-[11px] font-mono font-bold"
                                :class="b.status === 'AVAILABLE' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : (b.status === 'CLEANING' ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-rose-200 bg-rose-50 text-rose-800')"
                            >
                                <span>{{ b.code }}: {{ b.status }}</span>
                                <button
                                    v-if="b.status === 'CLEANING' && can('simrs.rawat-inap.manage')"
                                    type="button"
                                    @click="markBedClean(b.id)"
                                    class="ml-1 rounded bg-amber-700 px-1.5 py-0.5 text-[10px] font-sans text-white hover:bg-amber-800"
                                >
                                    Tandai Bersih
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="hospital-card overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div class="font-bold text-sm text-slate-900">Daftar Pasien Rawat Inap</div>
                        <div class="text-[11px] text-slate-500">Pilih pasien untuk membuka CPPT terintegrasi &amp; e-MAR pemberian obat.</div>
                    </div>
                    <button
                        v-if="can('simrs.rawat-inap.manage')"
                        type="button"
                        :disabled="billingDaily"
                        @click="runDailyBilling"
                        class="rounded-xl bg-slate-900 px-3.5 py-2 text-xs font-bold text-white hover:bg-slate-800 transition disabled:opacity-50"
                    >
                        {{ billingDaily ? 'Memproses...' : 'Tagih Kamar Hari Ini' }}
                    </button>
                </div>
                <EmptyState v-if="admissions.length === 0" title="Belum ada pasien rawat inap aktif" description="Gunakan formulir admisi di atas untuk menempatkan pasien ke ruang perawatan." />
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                            <tr><th class="px-4 py-3 text-left">Admisi</th><th class="px-4 py-3 text-left">Pasien</th><th class="px-4 py-3 text-left">Kamar &amp; Bed</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="a in admissions"
                                :key="a.id"
                                :class="selectedAdmission?.id === a.id ? 'bg-teal-50/40' : 'hover:bg-slate-50/70'"
                            >
                                <td class="px-4 py-3 font-mono font-bold whitespace-nowrap">
                                    {{ a.admission_no }}
                                    <div v-if="a.last_room_billed_date" class="text-[10px] font-normal text-slate-500">Billed s/d {{ a.last_room_billed_date.slice(0, 10) }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900">{{ a.patient?.name }}</div>
                                    <div class="text-[10px] font-mono text-slate-500">{{ a.patient?.medical_record_no }}</div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">{{ a.room?.name }} &bull; <span class="font-mono font-bold">{{ a.bed?.code }}</span></td>
                                <td class="px-4 py-3"><StatusBadge :status="a.status" /></td>
                                <td class="px-4 py-3 text-right space-x-3 whitespace-nowrap">
                                    <button type="button" @click="selectedAdmissionId = a.id" class="text-teal-700 font-bold hover:underline">
                                        CPPT &amp; e-MAR ({{ (a.cppt_notes || []).length }})
                                    </button>
                                    <template v-if="a.status === 'ADMITTED'">
                                        <button type="button" @click="transferTarget = a" class="text-sky-700 font-bold hover:underline">Pindah Bed</button>
                                        <button type="button" @click="dischargeTarget = a" class="text-rose-700 font-bold hover:underline">Pulangkan</button>
                                    </template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Workspace CPPT Multi-Profesi & e-MAR -->
            <div v-if="selectedAdmission" class="hospital-card p-6 space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
                    <div>
                        <div class="text-xs font-bold uppercase tracking-wider text-teal-700">Catatan Klinis Terintegrasi Rawat Inap</div>
                        <h3 class="text-base font-bold text-slate-900 mt-0.5">
                            {{ selectedAdmission.patient?.name }} &bull; <span class="font-mono">{{ selectedAdmission.admission_no }}</span>
                        </h3>
                        <p class="text-xs text-slate-500">{{ selectedAdmission.room?.name }} ({{ selectedAdmission.bed?.code }}) &bull; DPJP: {{ selectedAdmission.attending_doctor?.name || '-' }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            v-if="can('simrs.print.clinical') && selectedAdmission.patient_id"
                            :href="`/simrs/print/wristband/${selectedAdmission.patient_id}`"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 transition"
                        >
                            Gelang SKP 1
                        </a>
                        <a
                            v-if="can('simrs.print.clinical') && selectedAdmission.visit_id"
                            :href="`/simrs/print/resume-medis/${selectedAdmission.visit_id}`"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 transition"
                        >
                            Resume Medis (QR)
                        </a>
                        <button
                            type="button"
                            @click="clinicalTab = 'cppt'"
                            class="rounded-xl px-3.5 py-2 text-xs font-bold transition"
                            :class="clinicalTab === 'cppt' ? 'bg-teal-700 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                        >
                            CPPT Multi-Profesi ({{ (selectedAdmission.cppt_notes || []).length }})
                        </button>
                        <button
                            type="button"
                            @click="clinicalTab = 'emar'"
                            class="rounded-xl px-3.5 py-2 text-xs font-bold transition"
                            :class="clinicalTab === 'emar' ? 'bg-teal-700 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                        >
                            e-MAR Obat ({{ (selectedAdmission.medication_administrations || []).length }})
                        </button>
                    </div>
                </div>

                <!-- Tab CPPT -->
                <div v-if="clinicalTab === 'cppt'" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <form
                        v-if="can('simrs.cppt.write')"
                        @submit.prevent="cpptForm.post(`/simrs/rawat-inap/${selectedAdmission.id}/cppt`, { preserveScroll: true, onSuccess: () => cpptForm.reset('subjective','objective','assessment','plan','instruction') })"
                        class="lg:col-span-5 space-y-3 text-xs border border-slate-200 rounded-2xl p-4 bg-slate-50/60 h-fit"
                    >
                        <div class="font-bold text-slate-900">Tulis Catatan CPPT Baru</div>
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Profesi PPA</label>
                            <select v-model="cpptForm.profession" class="hospital-input">
                                <option value="DOKTER">Dokter (DPJP / Jaga)</option>
                                <option value="PERAWAT">Perawat / Bidan</option>
                                <option value="APOTEKER">Apoteker Klinis</option>
                                <option value="GIZI">Ahli Gizi</option>
                                <option value="FISIOTERAPI">Fisioterapis</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-2.5">
                            <textarea v-model="cpptForm.subjective" rows="2" placeholder="S (Subjektif)" class="hospital-input"></textarea>
                            <textarea v-model="cpptForm.objective" rows="2" placeholder="O (Objektif / TTV)" class="hospital-input"></textarea>
                        </div>
                        <textarea v-model="cpptForm.assessment" rows="2" required placeholder="A (Asesmen / Masalah Klinis) *" class="hospital-input"></textarea>
                        <textarea v-model="cpptForm.plan" rows="2" required placeholder="P (Rencana Terapi &amp; Asuhan) *" class="hospital-input"></textarea>
                        <input v-model="cpptForm.instruction" type="text" placeholder="Instruksi PPA (opsional)" class="hospital-input" />
                        <button type="submit" :disabled="cpptForm.processing" class="hospital-btn-primary w-full py-2">
                            Simpan Catatan CPPT (Permanen)
                        </button>
                    </form>

                    <div :class="can('simrs.cppt.write') ? 'lg:col-span-7' : 'lg:col-span-12'" class="space-y-3">
                        <EmptyState v-if="!(selectedAdmission.cppt_notes || []).length" title="Belum ada catatan CPPT" description="Dokter, perawat, apoteker, dan ahli gizi dapat mendokumentasikan perkembangan pasien di sini." />
                        <div v-for="note in selectedAdmission.cppt_notes || []" :key="note.id" class="rounded-2xl border border-slate-200 bg-white p-4 space-y-2 text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2">
                                <div class="flex items-center gap-2">
                                    <span class="rounded-md bg-teal-700 px-2 py-0.5 text-[10px] font-bold text-white">{{ note.profession }}</span>
                                    <span class="font-bold text-slate-900">{{ note.author?.name || 'PPA' }}</span>
                                    <span class="text-[11px] font-mono text-slate-500">{{ (note.created_at || '').slice(0, 16).replace('T', ' ') }}</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span v-if="note.verified_at" class="rounded-md bg-emerald-50 border border-emerald-200 px-2 py-0.5 text-[10px] font-bold text-emerald-800">
                                        Terverifikasi DPJP ({{ note.verifier?.name || '-' }})
                                    </span>
                                    <button
                                        v-else-if="can('simrs.rme.sign')"
                                        type="button"
                                        @click="verifyCppt(note.id)"
                                        class="rounded-lg bg-slate-900 px-2.5 py-1 text-[10px] font-bold text-white hover:bg-slate-800"
                                    >
                                        Verifikasi DPJP
                                    </button>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-slate-700">
                                <div v-if="note.subjective"><strong class="text-slate-900">S:</strong> {{ note.subjective }}</div>
                                <div v-if="note.objective"><strong class="text-slate-900">O:</strong> {{ note.objective }}</div>
                                <div><strong class="text-slate-900">A:</strong> {{ note.assessment }}</div>
                                <div><strong class="text-slate-900">P:</strong> {{ note.plan }}</div>
                            </div>
                            <div v-if="note.instruction" class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-1.5 text-[11px] text-amber-900">
                                <strong>Instruksi:</strong> {{ note.instruction }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab e-MAR -->
                <div v-else class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <form
                        v-if="can('simrs.emar.write') && selectedAdmission.status === 'ADMITTED'"
                        @submit.prevent="emarForm.post(`/simrs/rawat-inap/${selectedAdmission.id}/emar`, { preserveScroll: true, onSuccess: () => emarForm.reset('notes', 'patient_barcode_scanned', 'medicine_barcode_scanned', 'verified_five_rights') })"
                        class="lg:col-span-5 space-y-3 text-xs border border-slate-200 rounded-2xl p-4 bg-slate-50/60 h-fit"
                    >
                        <div class="font-bold text-slate-900">Catat Pemberian Obat (e-MAR)</div>
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Nama Obat <span class="text-rose-600">*</span></label>
                            <input v-model="emarForm.medicine_name" type="text" required placeholder="cth: Ceftriaxone 1 g IV" class="hospital-input" />
                        </div>
                        <div class="grid grid-cols-2 gap-2.5">
                            <div class="space-y-1">
                                <label class="block font-semibold text-slate-700">Dosis <span class="text-rose-600">*</span></label>
                                <input v-model="emarForm.dose" type="text" required placeholder="1 g / 1 tab" class="hospital-input" />
                            </div>
                            <div class="space-y-1">
                                <label class="block font-semibold text-slate-700">Rute</label>
                                <select v-model="emarForm.route" class="hospital-input">
                                    <option value="ORAL">ORAL</option>
                                    <option value="IV">IV (Intravena)</option>
                                    <option value="IM">IM (Intramuskular)</option>
                                    <option value="SC">SC (Subkutan)</option>
                                    <option value="TOPICAL">TOPICAL</option>
                                    <option value="INHALASI">INHALASI</option>
                                </select>
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Status Pemberian</label>
                            <select v-model="emarForm.status" class="hospital-input">
                                <option value="GIVEN">GIVEN (Diberikan)</option>
                                <option value="HELD">HELD (Ditunda)</option>
                                <option value="REFUSED">REFUSED (Pasien Menolak)</option>
                            </select>
                        </div>
                        <input v-model="emarForm.notes" type="text" placeholder="Catatan perawat (opsional)" class="hospital-input" />
                        <div class="rounded-xl border border-teal-200 bg-white p-3 space-y-2">
                            <div class="text-[11px] font-bold text-teal-900">Verifikasi BCMA &amp; 5 Benar (SKP 1 &amp; 3)</div>
                            <label class="flex items-center gap-2 text-[11px] text-slate-700 cursor-pointer">
                                <input v-model="emarForm.patient_barcode_scanned" type="checkbox" class="rounded text-teal-700" />
                                <span>Barcode gelang identitas pasien dipindai (SKP 1)</span>
                            </label>
                            <label class="flex items-center gap-2 text-[11px] text-slate-700 cursor-pointer">
                                <input v-model="emarForm.medicine_barcode_scanned" type="checkbox" class="rounded text-teal-700" />
                                <span>Barcode label obat e-MAR dipindai</span>
                            </label>
                            <label class="flex items-center gap-2 text-[11px] text-slate-700 cursor-pointer">
                                <input v-model="emarForm.verified_five_rights" type="checkbox" class="rounded text-teal-700" />
                                <span>Terverifikasi 5 Benar Obat (Pasien, Obat, Dosis, Rute, Waktu)</span>
                            </label>
                        </div>
                        <button type="submit" :disabled="emarForm.processing" class="hospital-btn-primary w-full py-2">
                            Catat Administrasi Obat
                        </button>
                    </form>

                    <div :class="(can('simrs.emar.write') && selectedAdmission.status === 'ADMITTED') ? 'lg:col-span-7' : 'lg:col-span-12'">
                        <EmptyState v-if="!(selectedAdmission.medication_administrations || []).length" title="Belum ada log e-MAR" description="Riwayat pemberian obat rawat inap akan terekam di sini lengkap dengan jam dan petugas." />
                        <div v-else class="overflow-x-auto border border-slate-200 rounded-2xl">
                            <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                                <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                                    <tr><th class="px-3 py-2.5 text-left">Waktu</th><th class="px-3 py-2.5 text-left">Obat / Dosis</th><th class="px-3 py-2.5 text-left">Rute</th><th class="px-3 py-2.5 text-left">Status</th><th class="px-3 py-2.5 text-left">Petugas</th></tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="em in selectedAdmission.medication_administrations || []" :key="em.id">
                                        <td class="px-3 py-2 font-mono whitespace-nowrap">{{ (em.administered_at || '').slice(0, 16).replace('T', ' ') }}</td>
                                        <td class="px-3 py-2">
                                            <div class="font-bold text-slate-900">{{ em.medicine_name }}</div>
                                            <div class="text-[11px] text-slate-500">{{ em.dose }} <span v-if="em.notes">&bull; {{ em.notes }}</span></div>
                                        </td>
                                        <td class="px-3 py-2 font-mono">{{ em.route }}</td>
                                        <td class="px-3 py-2">
                                            <StatusBadge :status="em.status" />
                                            <div class="mt-1">
                                                <span
                                                    v-if="em.patient_barcode_scanned && em.medicine_barcode_scanned && em.verified_five_rights"
                                                    class="inline-flex rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold text-emerald-800"
                                                >
                                                    BCMA 5-Benar &check;
                                                </span>
                                                <span
                                                    v-else-if="em.patient_barcode_scanned || em.medicine_barcode_scanned || em.verified_five_rights"
                                                    class="inline-flex rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-900"
                                                >
                                                    {{ [em.patient_barcode_scanned ? 'Gelang' : null, em.medicine_barcode_scanned ? 'Obat' : null, em.verified_five_rights ? '5-Benar' : null].filter(Boolean).join(' + ') }}
                                                </span>
                                                <span v-else class="text-[10px] text-slate-400">Manual</span>
                                            </div>
                                        </td>
                                        <td class="px-3 py-2">{{ em.administered_by?.name || '-' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Pindah Bed (Accessible) -->
            <div v-if="transferTarget" role="dialog" aria-modal="true" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/55 backdrop-blur-xs p-4" @click.self="transferTarget = null">
                <form @submit.prevent="transferForm.post(`/simrs/rawat-inap/${transferTarget.id}/transfer-bed`, { onSuccess: () => { transferTarget = null; transferForm.reset('reason'); } })" class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 space-y-4 shadow-2xl">
                    <h3 class="text-base font-bold text-slate-900">Pindah Kamar — {{ transferTarget.patient?.name }}</h3>
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700">Tempat Tidur Tujuan</label>
                        <select v-model="transferForm.new_bed_id" required class="hospital-input">
                            <option v-for="b in availableBeds" :key="b.id" :value="b.id">{{ b.code }} &bull; {{ b.room?.name }}</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700">Alasan Mutasi Kamar</label>
                        <input v-model="transferForm.reason" type="text" placeholder="Alasan pindah bed *" required class="hospital-input" />
                    </div>
                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="transferTarget = null" class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700">Batal</button>
                        <button type="submit" :disabled="transferForm.processing" class="hospital-btn-primary">Konfirmasi Pindah</button>
                    </div>
                </form>
            </div>

            <!-- Modal Discharge (Accessible) -->
            <div v-if="dischargeTarget" role="dialog" aria-modal="true" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/55 backdrop-blur-xs p-4" @click.self="dischargeTarget = null">
                <form @submit.prevent="dischargeForm.post(`/simrs/rawat-inap/${dischargeTarget.id}/discharge`, { onSuccess: () => { dischargeTarget = null; dischargeForm.reset('discharge_summary'); } })" class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 space-y-4 shadow-2xl">
                    <h3 class="text-base font-bold text-slate-900">Resume Pulang / Discharge — {{ dischargeTarget.patient?.name }}</h3>
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700">Cara Keluar</label>
                        <select v-model="dischargeForm.disposition" class="hospital-input">
                            <option value="PULANG">Pulang Sembuh / Atas Izin Dokter</option>
                            <option value="RUJUK">Rujuk ke RS Lain</option>
                            <option value="MENINGGAL">Meninggal Dunia</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700">Ringkasan Medis Pulang <span class="text-rose-600">*</span></label>
                        <textarea v-model="dischargeForm.discharge_summary" rows="3" placeholder="Ringkasan kondisi & instruksi kontrol..." required class="hospital-input"></textarea>
                    </div>
                    <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                        <input v-model="dischargeForm.force_unpaid_override" type="checkbox" />
                        <span>Override Tagihan (khusus otorisasi Kasir/Admin)</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="dischargeTarget = null" class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700">Batal</button>
                        <button type="submit" :disabled="dischargeForm.processing" class="hospital-btn-primary">Proses Discharge</button>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
