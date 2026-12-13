<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    surgeries: { type: Array, default: () => [] },
    deliveries: { type: Array, default: () => [] },
    visits: { type: Array, default: () => [] },
    doctors: { type: Array, default: () => [] },
    tariffs: { type: Array, default: () => [] },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);
const activeTab = ref('ibs');

const surgeryForm = useForm({
    visit_id: props.visits[0]?.id || '',
    operating_room: 'OK-1',
    schedule_type: 'ELEKTIF',
    procedure_name: '',
    icd9cm_code: '',
    surgeon_id: props.doctors[0]?.id || '',
    anesthesiologist_id: '',
    anesthesia_type: 'GENERAL',
    tariff_id: props.tariffs[0]?.id || '',
});

const completeTarget = ref(null);
const completeForm = useForm({
    aldrete_score: 9,
    operative_report: '',
    anesthesia_notes: '',
});

const whoForm = useForm({ sign_in: false, time_out: false, sign_out: false });
const toggleWho = (surgery, field) => {
    const current = surgery.who_checklist || {};
    whoForm.sign_in = field === 'sign_in' ? !current.sign_in : Boolean(current.sign_in);
    whoForm.time_out = field === 'time_out' ? !current.time_out : Boolean(current.time_out);
    whoForm.sign_out = field === 'sign_out' ? !current.sign_out : Boolean(current.sign_out);
    whoForm.post(`/simrs/bedah-kebidanan/surgeries/${surgery.id}/who-checklist`, { preserveScroll: true });
};

const deliveryForm = useForm({
    visit_id: props.visits[0]?.id || '',
    obstetrician_id: props.doctors[0]?.id || '',
    gravida_para_abortus: 'G1P0A0',
    gestational_weeks: 39,
    delivery_method: 'SPONTAN',
    partograph_notes: '',
    baby_gender: 'male',
    baby_weight_grams: 3100,
    baby_length_cm: 49,
    apgar_1m: 8,
    apgar_5m: 9,
    register_newborn: true,
    complications: '',
});
</script>

<template>
    <Head title="Bedah Sentral (IBS) &amp; Kebidanan (VK)" />
    <AdminLayout
        title="Instalasi Bedah Sentral (IBS) &amp; Kebidanan (VK/PONEK)"
        subtitle="Penjadwalan kamar operasi, WHO Surgical Safety Checklist, laporan anestesi, partograf, dan registrasi bayi baru lahir."
    >
        <div class="space-y-6">
            <ToastBanner :success="flashSuccess" :error="flashError" />

            <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
                <button
                    v-for="t in [['ibs', 'Kamar Operasi (IBS) & WHO Checklist'], ['vk', 'Kebidanan (VK) & Perinatologi']]"
                    :key="t[0]"
                    type="button"
                    @click="activeTab = t[0]"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === t[0] ? 'bg-teal-700 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                >
                    {{ t[1] }}
                </button>
            </div>

            <!-- TAB IBS -->
            <div v-if="activeTab === 'ibs'" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <form @submit.prevent="surgeryForm.post('/simrs/bedah-kebidanan/surgeries', { onSuccess: () => surgeryForm.reset('procedure_name', 'icd9cm_code') })" class="lg:col-span-4 hospital-card p-5 space-y-3.5 text-xs h-fit">
                    <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">Jadwalkan Operasi IBS</h2>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Kunjungan Pasien</label>
                        <select v-model="surgeryForm.visit_id" required class="hospital-input">
                            <option v-for="v in visits" :key="v.id" :value="v.id">{{ v.visit_no }} &bull; {{ v.patient?.name }}</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Ruang OK</label>
                            <select v-model="surgeryForm.operating_room" class="hospital-input">
                                <option value="OK-1">OK-1 (Bedah Umum)</option>
                                <option value="OK-2">OK-2 (Obgyn / Cito)</option>
                                <option value="OK-3">OK-3 (Ortopedi / Mata)</option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Prioritas</label>
                            <select v-model="surgeryForm.schedule_type" class="hospital-input">
                                <option value="ELEKTIF">ELEKTIF</option>
                                <option value="CITO">CITO (Darurat)</option>
                            </select>
                        </div>
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Nama Tindakan Operasi <span class="text-rose-600">*</span></label>
                        <input v-model="surgeryForm.procedure_name" type="text" required placeholder="Contoh: Apendektomi Laparoskopi" class="hospital-input" />
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">ICD-9-CM</label>
                            <input v-model="surgeryForm.icd9cm_code" type="text" placeholder="47.09" class="hospital-input font-mono" />
                        </div>
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Jenis Anestesi</label>
                            <select v-model="surgeryForm.anesthesia_type" class="hospital-input">
                                <option value="GENERAL">GENERAL</option>
                                <option value="SPINAL">SPINAL</option>
                                <option value="EPIDURAL">EPIDURAL</option>
                                <option value="REGIONAL">REGIONAL</option>
                                <option value="LOKAL">LOKAL</option>
                            </select>
                        </div>
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Dokter Operator</label>
                        <select v-model="surgeryForm.surgeon_id" class="hospital-input">
                            <option v-for="d in doctors" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Paket Tarif IBS</label>
                        <select v-model="surgeryForm.tariff_id" class="hospital-input">
                            <option value="">-- Tanpa Tarif Otomatis --</option>
                            <option v-for="tf in tariffs" :key="tf.id" :value="tf.id">{{ tf.name }} (Rp {{ Number(tf.price).toLocaleString('id-ID') }})</option>
                        </select>
                    </div>
                    <button type="submit" :disabled="surgeryForm.processing" class="hospital-btn-primary w-full py-2.5">
                        {{ surgeryForm.processing ? 'Menjadwalkan...' : 'Simpan Jadwal Operasi' }}
                    </button>
                </form>

                <div class="lg:col-span-8 space-y-4">
                    <div class="hospital-card overflow-hidden">
                        <div class="px-5 py-3.5 border-b border-slate-100 font-bold text-sm text-slate-900">Daftar Jadwal &amp; WHO Surgical Safety Checklist</div>
                        <EmptyState v-if="surgeries.length === 0" title="Belum ada jadwal operasi" description="Jadwal operasi IBS akan tampil di sini beserta checklist Sign-In, Time-Out, dan Sign-Out." />
                        <div v-else class="divide-y divide-slate-100">
                            <div v-for="s in surgeries" :key="s.id" class="p-4 space-y-3 text-xs">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <div class="font-mono font-bold text-slate-900">{{ s.surgery_no }} &bull; {{ s.operating_room }} ({{ s.schedule_type }})</div>
                                        <div class="font-semibold text-teal-800 mt-0.5">{{ s.procedure_name }}</div>
                                        <div class="text-slate-600">Pasien: {{ s.patient?.name }} ({{ s.patient?.medical_record_no }}) &bull; Operator: {{ s.surgeon?.name || '-' }}</div>
                                    </div>
                                    <StatusBadge :status="s.status" />
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <button
                                        v-for="phase in [['sign_in', '1. Sign-In'], ['time_out', '2. Time-Out'], ['sign_out', '3. Sign-Out']]"
                                        :key="phase[0]"
                                        type="button"
                                        :disabled="s.status === 'COMPLETED'"
                                        @click="toggleWho(s, phase[0])"
                                        class="rounded-lg border px-2.5 py-1 text-[11px] font-bold transition"
                                        :class="s.who_checklist?.[phase[0]] ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100'"
                                    >
                                        {{ s.who_checklist?.[phase[0]] ? '✓ ' : '○ ' }}{{ phase[1] }}
                                    </button>
                                    <button
                                        v-if="s.status !== 'COMPLETED'"
                                        type="button"
                                        @click="completeTarget = s"
                                        class="ml-auto rounded-lg bg-slate-900 px-3 py-1 text-[11px] font-bold text-white hover:bg-slate-800"
                                    >
                                        Selesaikan Laporan Operasi
                                    </button>
                                </div>

                                <div v-if="completeTarget?.id === s.id" class="rounded-xl border border-teal-200 bg-teal-50/60 p-4 space-y-2.5">
                                    <div class="font-bold text-teal-950">Laporan Operasi &amp; Recovery Room ({{ s.surgery_no }})</div>
                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                        <div>
                                            <label class="block font-semibold text-slate-700 mb-1">Skor Aldrete (0–10)</label>
                                            <input v-model="completeForm.aldrete_score" type="number" min="0" max="10" class="hospital-input font-mono" />
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label class="block font-semibold text-slate-700 mb-1">Catatan Anestesi</label>
                                            <input v-model="completeForm.anesthesia_notes" type="text" placeholder="Hemodinamik stabil selama operasi..." class="hospital-input" />
                                        </div>
                                    </div>
                                    <textarea v-model="completeForm.operative_report" rows="2" placeholder="Ringkasan temuan & jalannya operasi..." class="hospital-input"></textarea>
                                    <div class="flex justify-end gap-2">
                                        <button type="button" @click="completeTarget = null" class="px-3 py-1.5 font-semibold text-slate-600">Batal</button>
                                        <button
                                            type="button"
                                            :disabled="completeForm.processing"
                                            @click="completeForm.post(`/simrs/bedah-kebidanan/surgeries/${s.id}/complete`, { onSuccess: () => { completeTarget = null; completeForm.reset('operative_report', 'anesthesia_notes'); } })"
                                            class="hospital-btn-primary px-4 py-1.5"
                                        >
                                            Simpan &amp; Tagihkan
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB VK KEBIDANAN -->
            <div v-if="activeTab === 'vk'" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <form @submit.prevent="deliveryForm.post('/simrs/bedah-kebidanan/deliveries', { onSuccess: () => deliveryForm.reset('partograph_notes', 'complications') })" class="lg:col-span-4 hospital-card p-5 space-y-3 text-xs h-fit">
                    <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">Catat Persalinan &amp; Bayi Baru Lahir</h2>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Kunjungan Ibu</label>
                        <select v-model="deliveryForm.visit_id" required class="hospital-input">
                            <option v-for="v in visits" :key="v.id" :value="v.id">{{ v.visit_no }} &bull; {{ v.patient?.name }}</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Status Obstetri (GPA)</label>
                            <input v-model="deliveryForm.gravida_para_abortus" type="text" required class="hospital-input font-mono" />
                        </div>
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Usia Kehamilan (mgg)</label>
                            <input v-model="deliveryForm.gestational_weeks" type="number" class="hospital-input font-mono" />
                        </div>
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Metode Persalinan</label>
                        <select v-model="deliveryForm.delivery_method" class="hospital-input">
                            <option value="SPONTAN">Partus Spontan</option>
                            <option value="VACUUM">Ekstraksi Vakum</option>
                            <option value="FORCEPS">Forceps</option>
                            <option value="SECTIO_CAESAREA">Sectio Caesarea (SC)</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">JK Bayi</label>
                            <select v-model="deliveryForm.baby_gender" class="hospital-input">
                                <option value="male">Laki-laki</option>
                                <option value="female">Perempuan</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">BB (gram)</label>
                            <input v-model="deliveryForm.baby_weight_grams" type="number" class="hospital-input font-mono" />
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">PB (cm)</label>
                            <input v-model="deliveryForm.baby_length_cm" type="number" class="hospital-input font-mono" />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">APGAR 1 Menit</label>
                            <input v-model="deliveryForm.apgar_1m" type="number" min="0" max="10" class="hospital-input font-mono" />
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1">APGAR 5 Menit</label>
                            <input v-model="deliveryForm.apgar_5m" type="number" min="0" max="10" class="hospital-input font-mono" />
                        </div>
                    </div>
                    <textarea v-model="deliveryForm.partograph_notes" rows="2" placeholder="Catatan partograf & kala I–IV..." class="hospital-input"></textarea>
                    <label class="flex items-center gap-2 font-semibold text-slate-700 cursor-pointer">
                        <input v-model="deliveryForm.register_newborn" type="checkbox" class="rounded text-teal-700" />
                        <span>Buat No. RM Bayi Baru Lahir Otomatis</span>
                    </label>
                    <button type="submit" :disabled="deliveryForm.processing" class="hospital-btn-primary w-full py-2.5">
                        Simpan Data Persalinan
                    </button>
                </form>

                <div class="lg:col-span-8 hospital-card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 font-bold text-sm text-slate-900">Riwayat Persalinan &amp; Bayi Baru Lahir</div>
                    <EmptyState v-if="deliveries.length === 0" title="Belum ada data persalinan" description="Data kelahiran dari Kamar Bersalin (VK/PONEK) akan tercatat di sini." />
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                                <tr><th class="px-4 py-3 text-left">No. Persalinan</th><th class="px-4 py-3 text-left">Ibu</th><th class="px-4 py-3 text-left">GPA / Metode</th><th class="px-4 py-3 text-left">Data Bayi</th><th class="px-4 py-3 text-left">No. RM Bayi</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="d in deliveries" :key="d.id">
                                    <td class="px-4 py-3 font-mono font-bold">{{ d.delivery_no }}</td>
                                    <td class="px-4 py-3">{{ d.patient?.name }}</td>
                                    <td class="px-4 py-3">{{ d.gravida_para_abortus }} &bull; {{ d.delivery_method }}</td>
                                    <td class="px-4 py-3">{{ d.baby_weight_grams || '-' }}g / {{ d.baby_length_cm || '-' }}cm (APGAR {{ d.apgar_1m }}/{{ d.apgar_5m }})</td>
                                    <td class="px-4 py-3 font-mono text-teal-800 font-bold">{{ d.baby_patient?.medical_record_no || '-' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
