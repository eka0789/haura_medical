<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ConfirmActionModal from '@/Components/Simrs/ConfirmActionModal.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    filters: { type: Object, default: () => ({ q: '' }) },
    patients: { type: Array, default: () => [] },
    visits: { type: Array, default: () => [] },
    polikliniks: { type: Array, default: () => [] },
    doctors: { type: Array, default: () => [] },
    insurers: { type: Array, default: () => [] },
});

const page = usePage();
const userPerms = computed(() => page.props.auth?.user?.permissions ?? []);
const isSuperadmin = computed(() => Boolean(page.props.auth?.user?.is_superadmin));
const can = (perm) => isSuperadmin.value || userPerms.value.includes(perm);
const searchQuery = ref(props.filters.q || '');

// BPJS Participant Check & Direct SEP Issuance
const bpjsCheckLoading = ref(false);
const bpjsCheckResult = ref(null);
const checkBpjsPeserta = async () => {
    const nomor = (patientForm.bpjs_no || patientForm.nik || '').trim();
    if (!nomor) return;
    bpjsCheckLoading.value = true;
    bpjsCheckResult.value = null;
    try {
        const res = await window.axios.post('/simrs/bridging/bpjs/verify-peserta', {
            nomor,
            tipe: patientForm.bpjs_no ? 1 : 2,
        });
        bpjsCheckResult.value = res.data;
        if (res.data?.peserta?.nama && !patientForm.name) {
            patientForm.name = res.data.peserta.nama;
        }
        if (res.data?.peserta?.noKartu && !patientForm.bpjs_no) {
            patientForm.bpjs_no = res.data.peserta.noKartu;
        }
    } catch (e) {
        bpjsCheckResult.value = { ok: false, message: e.response?.data?.message || 'Gagal menghubungi VClaim.' };
    } finally {
        bpjsCheckLoading.value = false;
    }
};

const sepTarget = ref(null);
const sepForm = useForm({
    no_kartu: '',
    no_rujukan: '',
    diag_awal: 'J06.9',
    kelas_rawat: '3',
    catatan: '',
});
const openSepModal = (visit) => {
    sepTarget.value = visit;
    sepForm.no_kartu = visit.patient?.bpjs_no || '';
    sepForm.no_rujukan = '';
    sepForm.diag_awal = 'J06.9';
    sepForm.kelas_rawat = '3';
    sepForm.catatan = `SEP ${visit.visit_no}`;
};
const submitIssueSep = () => {
    if (!sepTarget.value) return;
    sepForm.post(`/simrs/bridging/visits/${sepTarget.value.id}/issue-sep`, {
        onSuccess: () => { sepTarget.value = null; },
    });
};
const patientForm = useForm({
    nik: '', bpjs_no: '', name: '', birth_date: '1990-01-01', gender: 'male', phone: '', address: '', allergies: '',
});

const visitForm = useForm({
    patient_id: props.patients[0]?.id || '',
    visit_type: 'RAJAL',
    poliklinik_id: props.polikliniks[0]?.id || '',
    doctor_id: props.doctors[0]?.id || '',
    insurer_id: props.insurers[0]?.id || '',
    no_sep: '',
    chief_complaint: '',
});

const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);

const searchPatients = () => {
    router.get('/simrs/registrasi', { q: searchQuery.value }, { preserveState: true });
};

const filteredDoctors = computed(() => {
    if (!visitForm.poliklinik_id) return props.doctors;
    const match = props.doctors.filter((d) => d.poliklinik_id === Number(visitForm.poliklinik_id));
    return match.length ? match : props.doctors;
});

// Cancel Modal
const cancelTarget = ref(null);
const cancelling = ref(false);
const confirmCancelVisit = (reason) => {
    if (!cancelTarget.value) return;
    cancelling.value = true;
    router.post(`/simrs/registrasi/visit/${cancelTarget.value.id}/cancel`, { reason }, {
        onFinish: () => {
            cancelling.value = false;
            cancelTarget.value = null;
        },
    });
};

// Transfer Poli Modal
const transferTarget = ref(null);
const transferForm = useForm({ poliklinik_id: props.polikliniks[0]?.id || '', doctor_id: '', reason: '' });
const openTransferModal = (visit) => {
    transferTarget.value = visit;
    transferForm.poliklinik_id = visit.poliklinik?.id || props.polikliniks[0]?.id || '';
    transferForm.doctor_id = visit.doctor?.id || '';
    transferForm.reason = '';
};
const submitTransfer = () => {
    if (!transferTarget.value) return;
    transferForm.post(`/simrs/registrasi/visit/${transferTarget.value.id}/transfer-poli`, {
        onSuccess: () => { transferTarget.value = null; transferForm.reset('reason'); },
    });
};
</script>

<template>
    <Head title="Registrasi & Admisi Pasien" />
    <AdminLayout
        title="Registrasi & Admisi Pasien"
        subtitle="Penerbitan Nomor Rekam Medis otomatis, pendaftaran kunjungan Rajal/Ranap/IGD, pindah poli, dan antrean."
    >
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-900">Loket Pendaftaran &amp; Encounter Pasien</h1>
                    <p class="text-xs sm:text-sm text-slate-600 mt-0.5">Validasi anti-duplikasi kunjungan poli di hari yang sama serta penerbitan tagihan registrasi otomatis.</p>
                </div>
                <form @submit.prevent="searchPatients" class="flex gap-2">
                    <label for="reg-search" class="sr-only">Cari pasien</label>
                    <input id="reg-search" v-model="searchQuery" type="search" placeholder="Cari No. RM / NIK / Nama..." class="hospital-input w-56 sm:w-64" />
                    <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white hover:bg-slate-800 transition">Cari</button>
                </form>
            </div>

            <ToastBanner :success="flashSuccess" :error="flashError" />

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- 1. Pendaftaran Pasien Baru -->
                <form @submit.prevent="patientForm.post('/simrs/registrasi/patient', { onSuccess: () => patientForm.reset('nik','bpjs_no','name','phone','address','allergies') })" class="hospital-card p-6 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <h2 class="text-sm font-bold text-slate-900">1. Pendaftaran Pasien Baru</h2>
                        <span class="text-[11px] font-semibold text-teal-700 bg-teal-50 px-2.5 py-0.5 rounded-md">Auto No. RM</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div class="space-y-1">
                            <label for="pat-name" class="block text-xs font-semibold text-slate-700">Nama Lengkap Pasien <span class="text-rose-600">*</span></label>
                            <input id="pat-name" v-model="patientForm.name" type="text" required placeholder="cth: Siti Aminah" class="hospital-input" />
                            <p v-if="patientForm.errors.name" class="text-[11px] text-rose-600">{{ patientForm.errors.name }}</p>
                        </div>

                        <div class="space-y-1">
                            <label for="pat-nik" class="block text-xs font-semibold text-slate-700">NIK (16 Digit)</label>
                            <input id="pat-nik" v-model="patientForm.nik" type="text" placeholder="Opsional untuk IGD darurat" class="hospital-input font-mono" />
                            <p v-if="patientForm.errors.nik" class="text-[11px] text-rose-600">{{ patientForm.errors.nik }}</p>
                        </div>

                        <div class="space-y-1">
                            <label for="pat-bpjs" class="block text-xs font-semibold text-slate-700">No. Kartu BPJS</label>
                            <div class="flex gap-1.5">
                                <input id="pat-bpjs" v-model="patientForm.bpjs_no" type="text" placeholder="13 Digit (opsional)" class="hospital-input font-mono" />
                                <button
                                    v-if="can('simrs.bridging.sync')"
                                    type="button"
                                    :disabled="bpjsCheckLoading || (!patientForm.bpjs_no && !patientForm.nik)"
                                    @click="checkBpjsPeserta"
                                    class="shrink-0 rounded-xl border border-teal-300 bg-teal-50 px-2.5 py-1.5 text-[11px] font-bold text-teal-800 hover:bg-teal-100 disabled:opacity-40"
                                >
                                    {{ bpjsCheckLoading ? 'Cek...' : 'Cek BPJS' }}
                                </button>
                            </div>
                            <div v-if="bpjsCheckResult" class="mt-1 rounded-lg border px-2.5 py-1.5 text-[11px]" :class="bpjsCheckResult.ok ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-rose-200 bg-rose-50 text-rose-800'">
                                <div class="font-bold">{{ bpjsCheckResult.message }}</div>
                                <div v-if="bpjsCheckResult.peserta" class="font-mono text-[10px] mt-0.5">
                                    {{ bpjsCheckResult.peserta.nama }} &bull; {{ bpjsCheckResult.peserta.statusPeserta?.keterangan }} ({{ bpjsCheckResult.peserta.hakKelas?.keterangan }})
                                </div>
                            </div>
                        </div>

                        <div class="space-y-1">
                            <label for="pat-dob" class="block text-xs font-semibold text-slate-700">Tanggal Lahir</label>
                            <input id="pat-dob" v-model="patientForm.birth_date" type="date" class="hospital-input" />
                        </div>

                        <div class="space-y-1">
                            <label for="pat-gender" class="block text-xs font-semibold text-slate-700">Jenis Kelamin</label>
                            <select id="pat-gender" v-model="patientForm.gender" class="hospital-input">
                                <option value="male">Laki-laki</option>
                                <option value="female">Perempuan</option>
                                <option value="unknown">Tidak Diketahui</option>
                            </select>
                        </div>

                        <div class="space-y-1">
                            <label for="pat-phone" class="block text-xs font-semibold text-slate-700">No. HP / Telepon</label>
                            <input id="pat-phone" v-model="patientForm.phone" type="text" placeholder="08xxxxxxxxxx" class="hospital-input" />
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label for="pat-allergy" class="block text-xs font-semibold text-slate-700">Riwayat Alergi Obat</label>
                        <input id="pat-allergy" v-model="patientForm.allergies" type="text" placeholder="Pisahkan koma, cth: penicillin, sulfa" class="hospital-input" />
                    </div>

                    <div class="space-y-1">
                        <label for="pat-address" class="block text-xs font-semibold text-slate-700">Alamat Domisili</label>
                        <input id="pat-address" v-model="patientForm.address" type="text" placeholder="Alamat lengkap sesuai KTP/domisili" class="hospital-input" />
                    </div>

                    <button type="submit" :disabled="patientForm.processing" class="hospital-btn-primary w-full py-2.5">
                        {{ patientForm.processing ? 'Menyimpan...' : 'Simpan Pasien & Terbitkan No. RM' }}
                    </button>
                </form>

                <!-- 2. Registrasi Kunjungan -->
                <form @submit.prevent="visitForm.post('/simrs/registrasi/visit', { onSuccess: () => visitForm.reset('no_sep','chief_complaint') })" class="hospital-card p-6 space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <h2 class="text-sm font-bold text-slate-900">2. Registrasi Kunjungan (Encounter)</h2>
                        <span class="text-[11px] font-semibold text-slate-600 bg-slate-100 px-2.5 py-0.5 rounded-md">Sync Antrean</span>
                    </div>

                    <div class="space-y-1">
                        <label for="vis-patient" class="block text-xs font-semibold text-slate-700">Pilih Pasien <span class="text-rose-600">*</span></label>
                        <select id="vis-patient" v-model="visitForm.patient_id" required class="hospital-input">
                            <option value="">-- Pilih Pasien Terdaftar --</option>
                            <option v-for="p in patients" :key="p.id" :value="p.id">{{ p.medical_record_no }} &bull; {{ p.name }} ({{ p.nik || 'Tanpa NIK' }})</option>
                        </select>
                        <p v-if="visitForm.errors.patient_id" class="text-[11px] text-rose-600">{{ visitForm.errors.patient_id }}</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div class="space-y-1">
                            <label for="vis-type" class="block text-xs font-semibold text-slate-700">Instalasi Layanan</label>
                            <select id="vis-type" v-model="visitForm.visit_type" class="hospital-input font-semibold">
                                <option value="RAJAL">Rawat Jalan (Poliklinik)</option>
                                <option value="RANAP">Rawat Inap (Langsung)</option>
                                <option value="IGD">IGD / Darurat</option>
                            </select>
                        </div>

                        <div class="space-y-1">
                            <label for="vis-insurer" class="block text-xs font-semibold text-slate-700">Penjamin / Cara Bayar</label>
                            <select id="vis-insurer" v-model="visitForm.insurer_id" class="hospital-input">
                                <option v-for="ins in insurers" :key="ins.id" :value="ins.id">{{ ins.name }}</option>
                            </select>
                        </div>

                        <div class="space-y-1">
                            <label for="vis-poli" class="block text-xs font-semibold text-slate-700">Poliklinik Tujuan</label>
                            <select id="vis-poli" v-model="visitForm.poliklinik_id" class="hospital-input">
                                <option v-for="po in polikliniks" :key="po.id" :value="po.id">{{ po.name }}</option>
                            </select>
                        </div>

                        <div class="space-y-1">
                            <label for="vis-doc" class="block text-xs font-semibold text-slate-700">Dokter DPJP</label>
                            <select id="vis-doc" v-model="visitForm.doctor_id" class="hospital-input">
                                <option v-for="d in filteredDoctors" :key="d.id" :value="d.id">{{ d.name }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label for="vis-sep" class="block text-xs font-semibold text-slate-700">Nomor SEP BPJS (Opsional)</label>
                        <input id="vis-sep" v-model="visitForm.no_sep" type="text" placeholder="cth: 0112R001..." class="hospital-input font-mono" />
                    </div>

                    <div class="space-y-1">
                        <label for="vis-complaint" class="block text-xs font-semibold text-slate-700">Keluhan Utama</label>
                        <input id="vis-complaint" v-model="visitForm.chief_complaint" type="text" placeholder="Keluhan singkat saat datang" class="hospital-input" />
                    </div>

                    <button type="submit" :disabled="visitForm.processing" class="w-full rounded-xl bg-slate-900 py-2.5 text-xs font-bold text-white hover:bg-slate-800 transition disabled:opacity-50">
                        {{ visitForm.processing ? 'Memproses...' : 'Daftarkan Kunjungan & Terbitkan Antrean' }}
                    </button>
                </form>
            </div>

            <!-- Visits Table -->
            <div class="hospital-card overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900">Daftar Kunjungan Terakhir</h2>
                    <span class="text-xs text-slate-500">{{ visits.length }} kunjungan ditampilkan</span>
                </div>
                <EmptyState v-if="visits.length === 0" title="Belum ada kunjungan terdaftar" description="Daftarkan pasien lalu buat kunjungan baru di atas." />
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Kunjungan</th>
                                <th class="px-4 py-3 text-left">Pasien / RM</th>
                                <th class="px-4 py-3 text-left">Antrean</th>
                                <th class="px-4 py-3 text-left">Penjamin</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="v in visits" :key="v.id" class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-mono font-bold whitespace-nowrap">
                                    {{ v.visit_no }}
                                    <div class="text-[10px] font-sans font-normal text-slate-500">{{ v.visit_type }} &bull; {{ v.poliklinik?.name || '-' }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900">{{ v.patient?.name }}</div>
                                    <div class="text-[10px] font-mono text-slate-500">{{ v.patient?.medical_record_no }}</div>
                                </td>
                                <td class="px-4 py-3 font-mono font-bold text-teal-800 whitespace-nowrap">
                                    {{ v.queue_no || '-' }}
                                    <div v-if="v.no_sep" class="text-[10px] font-normal text-emerald-700">SEP: {{ v.no_sep }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    {{ v.insurer?.name || 'Umum' }}
                                    <div v-if="v.satusehat_encounter_id" class="text-[10px] font-mono text-teal-700">FHIR: {{ v.satusehat_encounter_id.slice(0, 12) }}</div>
                                </td>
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
                                    <a
                                        v-if="can('simrs.print.clinical') && v.status !== 'CANCELLED'"
                                        :href="`/simrs/print/sep/${v.id}`"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-indigo-700 font-bold hover:underline"
                                    >
                                        {{ v.no_sep ? 'Cetak SEP' : 'Slip Kunjungan' }}
                                    </a>
                                    <button
                                        v-if="can('simrs.bridging.sync') && v.status !== 'CANCELLED' && !v.no_sep"
                                        type="button"
                                        @click="openSepModal(v)"
                                        class="text-emerald-700 font-bold hover:underline"
                                    >
                                        Terbitkan SEP
                                    </button>
                                    <button
                                        v-if="v.status !== 'COMPLETED' && v.status !== 'CANCELLED'"
                                        type="button"
                                        @click="openTransferModal(v)"
                                        class="text-sky-700 font-bold hover:underline"
                                    >
                                        Pindah Poli
                                    </button>
                                    <button
                                        v-if="v.status !== 'COMPLETED' && v.status !== 'CANCELLED'"
                                        type="button"
                                        @click="cancelTarget = v"
                                        class="text-rose-700 font-bold hover:underline"
                                    >
                                        Batalkan
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Cancel Visit Modal -->
            <ConfirmActionModal
                :open="Boolean(cancelTarget)"
                :title="`Batalkan Kunjungan ${cancelTarget?.visit_no || ''}`"
                :description="`Pasien: ${cancelTarget?.patient?.name || '-'}. Tagihan terbuka yang belum dibayar akan otomatis di-VOID.`"
                confirm-label="Konfirmasi Pembatalan"
                variant="rose"
                require-reason
                reason-label="Alasan Pembatalan Resmi"
                reason-placeholder="Contoh: Pasien membatalkan pemeriksaan / pindah faskes"
                :processing="cancelling"
                @close="cancelTarget = null"
                @confirm="confirmCancelVisit"
            />

            <!-- Transfer Poli Modal -->
            <ConfirmActionModal
                :open="Boolean(transferTarget)"
                :title="`Pindah Poliklinik — ${transferTarget?.patient?.name || ''}`"
                :description="`Kunjungan ${transferTarget?.visit_no || ''}. Pilih poliklinik & dokter tujuan yang baru.`"
                confirm-label="Simpan Perpindahan Poli"
                variant="teal"
                :processing="transferForm.processing"
                @close="transferTarget = null"
                @confirm="submitTransfer"
            >
                <div class="space-y-3">
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700">Poliklinik Baru</label>
                        <select v-model="transferForm.poliklinik_id" required class="hospital-input">
                            <option v-for="po in polikliniks" :key="po.id" :value="po.id">{{ po.name }}</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700">Dokter DPJP Baru</label>
                        <select v-model="transferForm.doctor_id" class="hospital-input">
                            <option value="">-- Pertahankan / Pilih Dokter --</option>
                            <option v-for="d in doctors" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700">Alasan Pindah Poli <span class="text-rose-600">*</span></label>
                        <input v-model="transferForm.reason" type="text" required placeholder="Alasan rujuk internal antar poli" class="hospital-input" />
                    </div>
                </div>
            </ConfirmActionModal>

            <!-- Issue SEP VClaim Modal -->
            <ConfirmActionModal
                :open="Boolean(sepTarget)"
                :title="`Terbitkan SEP VClaim — ${sepTarget?.visit_no || ''}`"
                :description="`Pasien: ${sepTarget?.patient?.name || '-'}. Nomor SEP akan otomatis tertaut ke kunjungan & antrean.`"
                confirm-label="Terbitkan SEP Sekarang"
                variant="teal"
                :processing="sepForm.processing"
                @close="sepTarget = null"
                @confirm="submitIssueSep"
            >
                <div class="space-y-3 text-xs">
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Nomor Kartu BPJS (13 Digit) <span class="text-rose-600">*</span></label>
                        <input v-model="sepForm.no_kartu" type="text" required placeholder="000xxxxxxxxxx" class="hospital-input font-mono" />
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Diagnosis Awal (ICD-10)</label>
                            <input v-model="sepForm.diag_awal" type="text" placeholder="J06.9" class="hospital-input font-mono" />
                        </div>
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Hak Kelas Rawat</label>
                            <select v-model="sepForm.kelas_rawat" class="hospital-input">
                                <option value="1">Kelas 1</option>
                                <option value="2">Kelas 2</option>
                                <option value="3">Kelas 3</option>
                            </select>
                        </div>
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Nomor Rujukan FKTP (opsional)</label>
                        <input v-model="sepForm.no_rujukan" type="text" placeholder="Kosongkan untuk IGD / kontrol" class="hospital-input font-mono" />
                    </div>
                </div>
            </ConfirmActionModal>
        </div>
    </AdminLayout>
</template>
