<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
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
const searchQuery = ref(props.filters.q || '');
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
    const match = props.doctors.filter(d => d.poliklinik_id === Number(visitForm.poliklinik_id));
    return match.length ? match : props.doctors;
});
</script>

<template>
    <Head title="Registrasi & Pendaftaran Pasien" />
    <AdminLayout>
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Registrasi &amp; Pendaftaran Pasien</h1>
                    <p class="text-sm text-slate-600 mt-1">Pembuatan Nomor Rekam Medis otomatis, registrasi Rawat Jalan/Inap, validasi anti-duplikasi, dan penerbitan tagihan awal.</p>
                </div>
                <form @submit.prevent="searchPatients" class="flex gap-2">
                    <input v-model="searchQuery" type="search" placeholder="Cari No. RM / NIK / Nama..." class="rounded-xl border border-slate-300 px-3 py-2 text-xs w-56" />
                    <button type="submit" class="rounded-xl bg-slate-800 px-4 py-2 text-xs font-bold text-white cursor-pointer">Cari</button>
                </form>
            </div>

            <div v-if="flashSuccess" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-900">{{ flashSuccess }}</div>
            <div v-if="flashError" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-900">{{ flashError }}</div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <form @submit.prevent="patientForm.post('/simrs/registrasi/patient', { onSuccess: () => patientForm.reset('nik','bpjs_no','name','phone','address','allergies') })" class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3">
                    <h2 class="text-sm font-bold text-slate-900">1. Pendaftaran Pasien Baru</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <input v-model="patientForm.name" type="text" placeholder="Nama Lengkap Pasien *" required class="rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                        <input v-model="patientForm.nik" type="text" placeholder="NIK (opsional untuk IGD darurat)" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-mono" />
                        <input v-model="patientForm.bpjs_no" type="text" placeholder="No. Kartu BPJS (opsional)" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-mono" />
                        <input v-model="patientForm.birth_date" type="date" class="rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                        <select v-model="patientForm.gender" class="rounded-lg border border-slate-300 px-3 py-2 text-xs">
                            <option value="male">Laki-laki</option><option value="female">Perempuan</option><option value="unknown">Tidak Diketahui</option>
                        </select>
                        <input v-model="patientForm.phone" type="text" placeholder="No. HP / Telepon" class="rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    </div>
                    <input v-model="patientForm.allergies" type="text" placeholder="Riwayat Alergi Obat (pisah koma, cth: penicillin, sulfa)" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <input v-model="patientForm.address" type="text" placeholder="Alamat Domisili" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <button type="submit" :disabled="patientForm.processing" class="w-full rounded-xl bg-teal-800 py-2.5 text-xs font-bold text-white hover:bg-teal-900 cursor-pointer disabled:opacity-50">
                        {{ patientForm.processing ? 'Menyimpan...' : 'Simpan Pasien & Terbitkan No. RM' }}
                    </button>
                </form>

                <form @submit.prevent="visitForm.post('/simrs/registrasi/visit', { onSuccess: () => visitForm.reset('no_sep','chief_complaint') })" class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3">
                    <h2 class="text-sm font-bold text-slate-900">2. Registrasi Kunjungan (Encounter)</h2>
                    <select v-model="visitForm.patient_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                        <option value="">-- Pilih Pasien --</option>
                        <option v-for="p in patients" :key="p.id" :value="p.id">{{ p.medical_record_no }} &bull; {{ p.name }} ({{ p.nik || 'Tanpa NIK' }})</option>
                    </select>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <select v-model="visitForm.visit_type" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-bold">
                            <option value="RAJAL">Rawat Jalan (Poliklinik)</option>
                            <option value="RANAP">Rawat Inap (Langsung)</option>
                            <option value="IGD">IGD / Darurat</option>
                        </select>
                        <select v-model="visitForm.insurer_id" class="rounded-lg border border-slate-300 px-3 py-2 text-xs">
                            <option v-for="ins in insurers" :key="ins.id" :value="ins.id">{{ ins.name }}</option>
                        </select>
                        <select v-model="visitForm.poliklinik_id" class="rounded-lg border border-slate-300 px-3 py-2 text-xs">
                            <option v-for="po in polikliniks" :key="po.id" :value="po.id">{{ po.name }}</option>
                        </select>
                        <select v-model="visitForm.doctor_id" class="rounded-lg border border-slate-300 px-3 py-2 text-xs">
                            <option v-for="d in filteredDoctors" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                    </div>
                    <input v-model="visitForm.no_sep" type="text" placeholder="Nomor SEP (jika pasien BPJS)" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs font-mono" />
                    <input v-model="visitForm.chief_complaint" type="text" placeholder="Keluhan Utama Singkat" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <button type="submit" :disabled="visitForm.processing" class="w-full rounded-xl bg-slate-900 py-2.5 text-xs font-bold text-white hover:bg-slate-800 cursor-pointer disabled:opacity-50">
                        {{ visitForm.processing ? 'Memproses...' : 'Daftarkan Kunjungan & Antrean' }}
                    </button>
                </form>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 font-bold text-sm text-slate-900">Daftar Kunjungan Terakhir</div>
                <div v-if="visits.length === 0" class="p-8 text-center text-xs text-slate-500">Belum ada data kunjungan terdaftar.</div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Kunjungan</th><th class="px-4 py-3 text-left">Pasien / RM</th><th class="px-4 py-3 text-left">Antrean</th><th class="px-4 py-3 text-left">Penjamin</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="v in visits" :key="v.id">
                                <td class="px-4 py-2.5 font-mono font-bold">{{ v.visit_no }} <div class="text-[10px] text-slate-500">{{ v.visit_type }} &bull; {{ v.poliklinik?.name || '-' }}</div></td>
                                <td class="px-4 py-2.5 font-semibold">{{ v.patient?.name }} <div class="text-[10px] font-mono text-slate-500">{{ v.patient?.medical_record_no }}</div></td>
                                <td class="px-4 py-2.5 font-mono font-bold text-teal-800">{{ v.queue_no || '-' }}</td>
                                <td class="px-4 py-2.5">{{ v.insurer?.name || 'Umum' }}</td>
                                <td class="px-4 py-2.5"><span class="rounded bg-slate-100 px-2 py-0.5 font-bold">{{ v.status }}</span></td>
                                <td class="px-4 py-2.5 text-right space-x-2">
                                    <Link :href="`/simrs/rme?visit_id=${v.id}`" class="text-teal-800 font-bold hover:underline">RME</Link>
                                    <button v-if="v.status !== 'COMPLETED' && v.status !== 'CANCELLED'" type="button" @click="router.post(`/simrs/registrasi/visit/${v.id}/cancel`, { reason: 'Dibatalkan petugas pendaftaran' })" class="text-rose-700 font-bold hover:underline cursor-pointer">Batalkan</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
