<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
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
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);

const buildSoapState = (v) => ({
    subjective: v?.medical_record?.subjective || '',
    objective: v?.medical_record?.objective || '',
    assessment: v?.medical_record?.assessment || '',
    plan: v?.medical_record?.plan || '',
    primary_icd10: v?.medical_record?.primary_icd10 || (props.icd10List[0]?.code || 'J06.9'),
    primary_icd10_display: v?.medical_record?.primary_icd10_display || '',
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
const printResume = () => window.print();
</script>

<template>
    <Head title="Rekam Medis Elektronik (RME)" />
    <AdminLayout>
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 print:hidden">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Rekam Medis Elektronik (RME) &amp; E-Resep</h1>
                    <p class="text-sm text-slate-600 mt-1">Input SOAP klinis, tanda vital, ICD-10/ICD-9-CM, pengesahan elektronik (TTE) anti-ubah, Addendum permanen, dan peresepan.</p>
                </div>
                <button v-if="activeVisit" type="button" @click="printResume" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-800 hover:bg-slate-50 cursor-pointer">
                    Cetak Resume Medis
                </button>
            </div>

            <div v-if="flashSuccess" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-900 print:hidden">{{ flashSuccess }}</div>
            <div v-if="flashError" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-900 print:hidden">{{ flashError }}</div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Sidebar daftar pasien -->
                <div class="lg:col-span-4 rounded-2xl border border-slate-200 bg-white p-4 space-y-2 max-h-[75vh] overflow-y-auto print:hidden">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 pb-2 border-b border-slate-100">Daftar Kunjungan Pasien</h2>
                    <div v-if="visits.length === 0" class="py-6 text-center text-xs text-slate-500">Belum ada kunjungan aktif.</div>
                    <button v-for="v in visits" :key="v.id" type="button" @click="router.get('/simrs/rme', { visit_id: v.id })" class="w-full text-left rounded-xl border p-3 transition cursor-pointer" :class="activeVisit?.id === v.id ? 'border-teal-700 bg-teal-50/70' : 'border-slate-200 hover:bg-slate-50'">
                        <div class="flex items-center justify-between text-xs font-bold">
                            <span class="text-slate-900">{{ v.patient?.name }}</span>
                            <span class="font-mono text-[11px] text-teal-800">{{ v.queue_no || v.visit_type }}</span>
                        </div>
                        <div class="text-[11px] text-slate-500 font-mono mt-0.5">{{ v.patient?.medical_record_no }} &bull; {{ v.visit_no }}</div>
                        <div class="mt-1 flex items-center gap-2 text-[10px] font-bold">
                            <span class="rounded bg-slate-100 px-1.5 py-0.5 text-slate-700">{{ v.status }}</span>
                            <span v-if="v.medical_record?.is_locked" class="rounded bg-emerald-100 px-1.5 py-0.5 text-emerald-800">TTE Terkunci</span>
                        </div>
                    </button>
                </div>

                <!-- Area Kerja RME -->
                <div class="lg:col-span-8 space-y-6">
                    <div v-if="!activeVisit" class="rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500">
                        Pilih salah satu kunjungan pasien di sebelah kiri untuk membuka Rekam Medis Elektronik.
                    </div>

                    <template v-else>
                        <!-- Banner Pasien + Alergi -->
                        <div class="rounded-2xl border border-slate-200 bg-white p-5 flex flex-wrap items-center justify-between gap-4">
                            <div>
                                <div class="text-lg font-bold text-slate-900">{{ activeVisit.patient?.name }}</div>
                                <div class="text-xs font-mono text-slate-600">No. RM: {{ activeVisit.patient?.medical_record_no }} &bull; {{ activeVisit.visit_no }} &bull; {{ activeVisit.poliklinik?.name || activeVisit.visit_type }}</div>
                                <div v-if="(activeVisit.patient?.allergies || []).length" class="mt-2 inline-flex items-center gap-1.5 rounded-lg bg-rose-100 px-2.5 py-1 text-xs font-bold text-rose-900">
                                    Alergi Tercatat: {{ activeVisit.patient.allergies.join(', ') }}
                                </div>
                            </div>
                            <div v-if="isLocked" class="rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-2 text-xs text-emerald-900">
                                <div class="font-bold">Disahkan Elektronik (TTE)</div>
                                <div class="text-[11px] font-mono">Oleh: {{ activeVisit.medical_record?.signer?.name }}</div>
                            </div>
                        </div>

                        <!-- Form SOAP -->
                        <form @submit.prevent="soapForm.post(`/simrs/rme/visit/${activeVisit.id}/soap`)" class="rounded-2xl border border-slate-200 bg-white p-5 space-y-4">
                            <div class="flex items-center justify-between">
                                <h2 class="text-sm font-bold text-slate-900">Catatan Perkembangan Klinis (SOAP &amp; Tanda Vital)</h2>
                                <button v-if="activeVisit.medical_record && !isLocked" type="button" @click="router.post(`/simrs/rme/record/${activeVisit.medical_record.id}/sign`)" class="rounded-xl bg-emerald-700 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-800 cursor-pointer">
                                    Sahkan &amp; Kunci (TTE)
                                </button>
                            </div>

                            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 text-xs tabular-nums">
                                <label class="space-y-1"><span class="text-[11px] text-slate-500">TD Sistol</span><input v-model="soapForm.vital_signs.bp_systolic" :disabled="isLocked" type="number" class="w-full rounded-lg border border-slate-300 px-2 py-1.5" /></label>
                                <label class="space-y-1"><span class="text-[11px] text-slate-500">TD Diastol</span><input v-model="soapForm.vital_signs.bp_diastolic" :disabled="isLocked" type="number" class="w-full rounded-lg border border-slate-300 px-2 py-1.5" /></label>
                                <label class="space-y-1"><span class="text-[11px] text-slate-500">Nadi (/mnt)</span><input v-model="soapForm.vital_signs.heart_rate" :disabled="isLocked" type="number" class="w-full rounded-lg border border-slate-300 px-2 py-1.5" /></label>
                                <label class="space-y-1"><span class="text-[11px] text-slate-500">Suhu (&deg;C)</span><input v-model="soapForm.vital_signs.temperature" :disabled="isLocked" type="number" step="0.1" class="w-full rounded-lg border border-slate-300 px-2 py-1.5" /></label>
                                <label class="space-y-1"><span class="text-[11px] text-slate-500">SpO2 (%)</span><input v-model="soapForm.vital_signs.spo2" :disabled="isLocked" type="number" class="w-full rounded-lg border border-slate-300 px-2 py-1.5" /></label>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                                <textarea v-model="soapForm.subjective" :disabled="isLocked" rows="3" placeholder="S (Subjective / Anamnesis) *" required class="rounded-lg border border-slate-300 p-2.5"></textarea>
                                <textarea v-model="soapForm.objective" :disabled="isLocked" rows="3" placeholder="O (Objective / Pemeriksaan Fisik) *" required class="rounded-lg border border-slate-300 p-2.5"></textarea>
                                <textarea v-model="soapForm.assessment" :disabled="isLocked" rows="2" placeholder="A (Assessment / Diagnosa Kerja) *" required class="rounded-lg border border-slate-300 p-2.5"></textarea>
                                <textarea v-model="soapForm.plan" :disabled="isLocked" rows="2" placeholder="P (Plan / Terapi & Edukasi) *" required class="rounded-lg border border-slate-300 p-2.5"></textarea>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                <select v-model="soapForm.primary_icd10" :disabled="isLocked" class="rounded-lg border border-slate-300 px-3 py-2">
                                    <option v-for="icd in icd10List" :key="icd.code" :value="icd.code">{{ icd.code }} - {{ icd.description_id || icd.description }}</option>
                                </select>
                                <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 cursor-pointer">
                                    <input v-model="soapForm.informed_consent_signed" :disabled="isLocked" type="checkbox" />
                                    <span>Persetujuan Tindakan Medis (Informed Consent) Disetujui</span>
                                </label>
                            </div>

                            <textarea v-model="soapForm.nursing_notes" :disabled="isLocked" rows="2" placeholder="Catatan Keperawatan / Asuhan" class="w-full rounded-lg border border-slate-300 p-2.5 text-xs"></textarea>

                            <div v-if="!isLocked" class="flex justify-end">
                                <button type="submit" :disabled="soapForm.processing" class="rounded-xl bg-teal-800 px-5 py-2 text-xs font-bold text-white hover:bg-teal-900 cursor-pointer disabled:opacity-50">
                                    Simpan SOAP &amp; Tagihan Konsultasi
                                </button>
                            </div>
                        </form>

                        <!-- Addendum Permanen jika Terkunci -->
                        <div v-if="isLocked && activeVisit.medical_record" class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3">
                            <h3 class="text-sm font-bold text-slate-900">Addendum Permanen (RME Terkunci)</h3>
                            <div v-for="ad in activeVisit.medical_record.addendums || []" :key="ad.id" class="rounded-xl bg-slate-50 p-3 text-xs border border-slate-200">
                                <div class="font-bold text-slate-900">{{ ad.author_name }} &bull; Alasan: {{ ad.reason }}</div>
                                <div class="text-slate-700 mt-1">{{ ad.note }}</div>
                            </div>
                            <form @submit.prevent="addendumForm.post(`/simrs/rme/record/${activeVisit.medical_record.id}/addendum`, { onSuccess: () => addendumForm.reset() })" class="grid grid-cols-1 gap-2 pt-2 print:hidden">
                                <input v-model="addendumForm.reason" type="text" placeholder="Alasan Addendum *" required class="rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                                <textarea v-model="addendumForm.note" rows="2" placeholder="Catatan Tambahan Resmi *" required class="rounded-lg border border-slate-300 p-2.5 text-xs"></textarea>
                                <button type="submit" :disabled="addendumForm.processing" class="w-fit rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white cursor-pointer">Tambah Addendum Permanen</button>
                            </form>
                        </div>

                        <!-- E-Resep -->
                        <form @submit.prevent="rxForm.post(`/simrs/rme/visit/${activeVisit.id}/prescription`, { onSuccess: () => rxForm.reset('allergy_override_reason') })" class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3 print:hidden">
                            <h3 class="text-sm font-bold text-slate-900">E-Resep Elektronik (Validasi Alergi Otomatis)</h3>
                            <div v-for="(item, idx) in rxForm.items" :key="idx" class="grid grid-cols-1 sm:grid-cols-12 gap-2 text-xs">
                                <select v-model="item.medicine_id" class="sm:col-span-5 rounded-lg border border-slate-300 px-2 py-2">
                                    <option v-for="m in medicines" :key="m.id" :value="m.id">{{ m.name }} (Rp {{ Number(m.sell_price).toLocaleString('id-ID') }})</option>
                                </select>
                                <input v-model="item.qty" type="number" min="1" class="sm:col-span-2 rounded-lg border border-slate-300 px-2 py-2" />
                                <input v-model="item.dosage" type="text" placeholder="Aturan pakai" class="sm:col-span-5 rounded-lg border border-slate-300 px-2 py-2" />
                            </div>
                            <input v-model="rxForm.allergy_override_reason" type="text" placeholder="Alasan Override Alergi (diisi dokter hanya jika terdapat konflik alergi)" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                            <div class="flex items-center justify-between">
                                <button type="button" @click="rxForm.items.push({ medicine_id: medicines[0]?.id || '', qty: 5, dosage: '3x1' })" class="text-xs font-bold text-teal-800 hover:underline cursor-pointer">+ Tambah Baris Obat</button>
                                <button type="submit" :disabled="rxForm.processing" class="rounded-xl bg-teal-800 px-4 py-2 text-xs font-bold text-white hover:bg-teal-900 cursor-pointer">Kirim Resep ke Farmasi</button>
                            </div>
                        </form>
                    </template>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
