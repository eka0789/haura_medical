<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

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
</script>

<template>
    <Head title="Rawat Inap & Manajemen Tempat Tidur" />
    <AdminLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Rawat Inap &amp; Manajemen Bed (Anti-Double Booking)</h1>
                <p class="text-sm text-slate-600 mt-1">Admisi kamar dengan row-level locking, mutasi perpindahan bed, ringkasan pulang, dan validasi tagihan sebelum discharge.</p>
            </div>

            <div v-if="flashSuccess" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-900">{{ flashSuccess }}</div>
            <div v-if="flashError" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-900">{{ flashError }}</div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <form @submit.prevent="admitForm.post('/simrs/rawat-inap/admit')" class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3 h-fit">
                    <h2 class="text-sm font-bold text-slate-900">Admisi Pasien Baru ke Kamar</h2>
                    <select v-model="admitForm.visit_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                        <option value="">-- Pilih Kunjungan Aktif --</option>
                        <option v-for="v in eligibleVisits" :key="v.id" :value="v.id">{{ v.visit_no }} &bull; {{ v.patient?.name }}</option>
                    </select>
                    <select v-model="admitForm.bed_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                        <option value="">-- Pilih Tempat Tidur Tersedia --</option>
                        <option v-for="b in availableBeds" :key="b.id" :value="b.id">{{ b.code }} &bull; {{ b.room?.name }} ({{ b.room?.care_class }})</option>
                    </select>
                    <select v-model="admitForm.attending_doctor_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                        <option v-for="d in doctors" :key="d.id" :value="d.id">{{ d.name }}</option>
                    </select>
                    <button type="submit" :disabled="admitForm.processing || availableBeds.length === 0" class="w-full rounded-xl bg-teal-800 py-2.5 text-xs font-bold text-white hover:bg-teal-900 cursor-pointer disabled:opacity-50">
                        Tempatkan di Bed
                    </button>
                </form>

                <div class="lg:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div v-for="r in rooms" :key="r.id" class="rounded-2xl border border-slate-200 bg-white p-4 space-y-2">
                        <div class="flex justify-between items-center text-xs font-bold">
                            <span class="text-slate-900">{{ r.name }}</span>
                            <span class="rounded bg-slate-100 px-2 py-0.5">{{ r.care_class }}</span>
                        </div>
                        <div class="flex flex-wrap gap-2 pt-1">
                            <span v-for="b in r.beds" :key="b.id" class="rounded-lg border px-2.5 py-1 text-[11px] font-mono font-bold" :class="b.status === 'AVAILABLE' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-rose-200 bg-rose-50 text-rose-800'">
                                {{ b.code }}: {{ b.status }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 font-bold text-sm text-slate-900">Pasien Rawat Inap</div>
                <div v-if="admissions.length === 0" class="p-8 text-center text-xs text-slate-500">Belum ada pasien rawat inap aktif.</div>
                <table v-else class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                    <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Admisi</th><th class="px-4 py-3 text-left">Pasien</th><th class="px-4 py-3 text-left">Kamar &amp; Bed</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="a in admissions" :key="a.id">
                            <td class="px-4 py-2.5 font-mono font-bold">{{ a.admission_no }}</td>
                            <td class="px-4 py-2.5 font-semibold">{{ a.patient?.name }} <div class="text-[10px] font-mono text-slate-500">{{ a.patient?.medical_record_no }}</div></td>
                            <td class="px-4 py-2.5">{{ a.room?.name }} &bull; <span class="font-mono font-bold">{{ a.bed?.code }}</span></td>
                            <td class="px-4 py-2.5"><span class="rounded bg-slate-100 px-2 py-0.5 font-bold">{{ a.status }}</span></td>
                            <td class="px-4 py-2.5 text-right space-x-2">
                                <template v-if="a.status === 'ADMITTED'">
                                    <button type="button" @click="transferTarget = a" class="text-sky-700 font-bold hover:underline cursor-pointer">Pindah Bed</button>
                                    <button type="button" @click="dischargeTarget = a" class="text-teal-800 font-bold hover:underline cursor-pointer">Pulangkan</button>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Modal Pindah Bed -->
            <div v-if="transferTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                <form @submit.prevent="transferForm.post(`/simrs/rawat-inap/${transferTarget.id}/transfer-bed`, { onSuccess: () => { transferTarget = null; transferForm.reset('reason'); } })" class="w-full max-w-md rounded-2xl bg-white p-6 space-y-4 shadow-xl">
                    <h3 class="text-base font-bold">Pindah Kamar — {{ transferTarget.patient?.name }}</h3>
                    <select v-model="transferForm.new_bed_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                        <option v-for="b in availableBeds" :key="b.id" :value="b.id">{{ b.code }} &bull; {{ b.room?.name }}</option>
                    </select>
                    <input v-model="transferForm.reason" type="text" placeholder="Alasan pindah bed *" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="transferTarget = null" class="rounded-lg border px-4 py-2 text-xs font-bold cursor-pointer">Batal</button>
                        <button type="submit" class="rounded-lg bg-teal-800 px-4 py-2 text-xs font-bold text-white cursor-pointer">Konfirmasi Pindah</button>
                    </div>
                </form>
            </div>

            <!-- Modal Discharge -->
            <div v-if="dischargeTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                <form @submit.prevent="dischargeForm.post(`/simrs/rawat-inap/${dischargeTarget.id}/discharge`, { onSuccess: () => { dischargeTarget = null; dischargeForm.reset('discharge_summary'); } })" class="w-full max-w-md rounded-2xl bg-white p-6 space-y-4 shadow-xl">
                    <h3 class="text-base font-bold">Resume Pulang / Discharge — {{ dischargeTarget.patient?.name }}</h3>
                    <select v-model="dischargeForm.disposition" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                        <option value="PULANG">Pulang Sembuh / Atas Izin Dokter</option>
                        <option value="RUJUK">Rujuk ke RS Lain</option>
                        <option value="MENINGGAL">Meninggal Dunia</option>
                    </select>
                    <textarea v-model="dischargeForm.discharge_summary" rows="3" placeholder="Ringkasan medis pulang & instruksi kontrol *" required class="w-full rounded-lg border border-slate-300 p-2.5 text-xs"></textarea>
                    <label class="flex items-center gap-2 text-xs"><input v-model="dischargeForm.force_unpaid_override" type="checkbox" /><span>Override Tagihan (khusus otorisasi Kasir/Admin)</span></label>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="dischargeTarget = null" class="rounded-lg border px-4 py-2 text-xs font-bold cursor-pointer">Batal</button>
                        <button type="submit" class="rounded-lg bg-teal-800 px-4 py-2 text-xs font-bold text-white cursor-pointer">Proses Discharge</button>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
