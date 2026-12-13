<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    visits: { type: Array, default: () => [] },
    doctors: { type: Array, default: () => [] },
    insurers: { type: Array, default: () => [] },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);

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
        case 'MERAH': return 'bg-rose-600 text-white';
        case 'KUNING': return 'bg-amber-400 text-slate-950';
        case 'HIJAU': return 'bg-emerald-600 text-white';
        default: return 'bg-slate-900 text-white';
    }
};
</script>

<template>
    <Head title="IGD & Triase Kegawatdaruratan" />
    <AdminLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Instalasi Gawat Darurat (IGD) &amp; Triase Cepat</h1>
                <p class="text-sm text-slate-600 mt-1">Pendaftaran gawat darurat prioritas pelayanan (diizinkan tanpa NIK / tanpa identitas lengkap), triase Merah-Kuning-Hijau-Hitam, dan observasi.</p>
            </div>

            <div v-if="flashSuccess" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-900">{{ flashSuccess }}</div>
            <div v-if="flashError" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-900">{{ flashError }}</div>

            <form @submit.prevent="form.post('/simrs/igd/register', { onSuccess: () => form.reset('name','nik','chief_complaint') })" class="rounded-2xl border border-rose-200 bg-white p-5 space-y-4">
                <h2 class="text-sm font-bold text-rose-900">Registrasi Darurat IGD (Zero Administrative Blocking)</h2>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    <input v-model="form.name" type="text" placeholder="Nama Pasien (kosongkan jika Mr/Ms X)" class="rounded-lg border border-slate-300 px-3 py-2" />
                    <input v-model="form.nik" type="text" placeholder="NIK (opsional di IGD)" class="rounded-lg border border-slate-300 px-3 py-2 font-mono" />
                    <select v-model="form.triage_level" class="rounded-lg border border-slate-300 px-3 py-2 font-bold">
                        <option value="MERAH">MERAH (Resusitasi / Gawat Darurat)</option>
                        <option value="KUNING">KUNING (Urgent / Mendesak)</option>
                        <option value="HIJAU">HIJAU (Non-Urgent)</option>
                        <option value="HITAM">HITAM (DOA / Meninggal)</option>
                    </select>
                    <input v-model="form.chief_complaint" type="text" placeholder="Keluhan / Kondisi Masuk *" required class="sm:col-span-2 rounded-lg border border-slate-300 px-3 py-2" />
                    <select v-model="form.doctor_id" class="rounded-lg border border-slate-300 px-3 py-2">
                        <option v-for="d in doctors" :key="d.id" :value="d.id">{{ d.name }}</option>
                    </select>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                        <input v-model="form.is_unidentified" type="checkbox" />
                        <span>Pasien Tanpa Identitas (Mr/Ms X)</span>
                    </label>
                    <button type="submit" :disabled="form.processing" class="rounded-xl bg-rose-700 px-5 py-2.5 text-xs font-bold text-white hover:bg-rose-800 cursor-pointer">
                        Catat &amp; Layani Segera
                    </button>
                </div>
            </form>

            <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 font-bold text-sm text-slate-900">Antrean &amp; Observasi Pasien IGD</div>
                <div v-if="visits.length === 0" class="p-8 text-center text-xs text-slate-500">Belum ada pasien IGD aktif.</div>
                <table v-else class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                    <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Triase</th><th class="px-4 py-3 text-left">Kunjungan / Pasien</th><th class="px-4 py-3 text-left">Keluhan</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="v in visits" :key="v.id">
                            <td class="px-4 py-2.5"><span class="rounded-md px-2.5 py-1 text-[11px] font-black" :class="triageBadge(v.triage_level)">{{ v.triage_level || 'KUNING' }}</span></td>
                            <td class="px-4 py-2.5"><div class="font-mono font-bold">{{ v.visit_no }}</div><div class="font-semibold">{{ v.patient?.name }} ({{ v.patient?.medical_record_no }})</div></td>
                            <td class="px-4 py-2.5 text-slate-700">{{ v.chief_complaint || '-' }}</td>
                            <td class="px-4 py-2.5"><span class="rounded bg-slate-100 px-2 py-0.5 font-bold">{{ v.status }}</span></td>
                            <td class="px-4 py-2.5 text-right space-x-2">
                                <Link :href="`/simrs/rme?visit_id=${v.id}`" class="text-teal-800 font-bold hover:underline">RME</Link>
                                <button v-if="v.status !== 'COMPLETED'" type="button" @click="router.post(`/simrs/igd/${v.id}/triage`, { triage_level: v.triage_level || 'KUNING', status: 'OBSERVATION' })" class="text-amber-700 font-bold hover:underline cursor-pointer">Observasi</button>
                                <button v-if="v.status !== 'COMPLETED'" type="button" @click="router.post(`/simrs/igd/${v.id}/triage`, { triage_level: v.triage_level || 'KUNING', status: 'COMPLETED', disposition: 'PULANG' })" class="text-emerald-700 font-bold hover:underline cursor-pointer">Selesai</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AdminLayout>
</template>
