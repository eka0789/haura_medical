<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref } from 'vue';

const props = defineProps({
    claims: { type: Array, default: () => [] },
    visits: { type: Array, default: () => [] },
    icd10List: { type: Array, default: () => [] },
    icd9List: { type: Array, default: () => [] },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);

const selectedVisitId = ref(props.visits[0]?.id || '');
const selectedVisit = computed(() => props.visits.find((v) => Number(v.id) === Number(selectedVisitId.value)) || null);

const groupForm = useForm({
    care_type: 'RAJAL',
    care_class: 'KELAS_3',
    primary_icd10: 'J06.9',
    secondary_icd10: [],
    procedures_icd9: [],
});

const syncFromSelectedVisit = () => {
    const v = selectedVisit.value;
    if (!v) return;
    groupForm.care_type = v.visit_type || 'RAJAL';
    groupForm.primary_icd10 = v.medical_record?.primary_icd10 || 'J06.9';
    groupForm.procedures_icd9 = v.medical_record?.procedures_icd9 || [];
};

const runGrouping = () => {
    if (!selectedVisitId.value) return;
    groupForm.post(`/simrs/casemix/visits/${selectedVisitId.value}/group`);
};

const transitionClaim = (claimId, action) => {
    router.post(`/simrs/casemix/claims/${claimId}/transition`, { action }, { preserveScroll: true });
};

// AI Auto-Coding & Pre-Audit
const aiLoading = ref(false);
const aiResult = ref(null);
const aiError = ref('');

const runAiAudit = async () => {
    if (!selectedVisitId.value) return;
    aiLoading.value = true;
    aiError.value = '';
    try {
        const res = await axios.post(`/simrs/ai/visits/${selectedVisitId.value}/casemix-audit`);
        aiResult.value = res.data;
        const firstIcd = res.data?.data?.suggested_primary_icd10?.[0]?.code;
        if (firstIcd) {
            groupForm.primary_icd10 = firstIcd;
        }
    } catch (err) {
        aiError.value = err.response?.data?.message || 'Gagal menjalankan AI Pre-Audit Casemix.';
    } finally {
        aiLoading.value = false;
    }
};

const formatRp = (val) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(val || 0));
</script>

<template>
    <Head title="Casemix, INA-CBGs &amp; Pre-Audit Klaim AI" />
    <AdminLayout
        title="Casemix Koder &amp; E-Klaim INA-CBGs / iDRG"
        subtitle="Pengkodean ICD-10/ICD-9-CM, estimasi grouper INA-CBGs &amp; iDRG, analisis selisih tarif RS, dan Pre-Audit AI anti-pending."
    >
        <div class="space-y-6">
            <ToastBanner :success="flashSuccess" :error="flashError || aiError" />

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Grouper Form -->
                <div class="lg:col-span-5 hospital-card p-5 space-y-4 text-xs">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                        <h2 class="text-sm font-bold text-slate-900">Grouper Kunjungan Pasien</h2>
                        <button
                            type="button"
                            :disabled="aiLoading || !selectedVisitId"
                            @click="runAiAudit"
                            class="rounded-xl bg-slate-900 px-3 py-1.5 text-[11px] font-bold text-white hover:bg-slate-800 disabled:opacity-50"
                        >
                            {{ aiLoading ? 'Menganalisis...' : 'AI Auto-Coding & Audit' }}
                        </button>
                    </div>

                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Pilih Kunjungan</label>
                        <select v-model="selectedVisitId" @change="syncFromSelectedVisit" class="hospital-input">
                            <option v-for="v in visits" :key="v.id" :value="v.id">
                                {{ v.visit_no }} &bull; {{ v.patient?.name }} ({{ v.insurer?.code || 'UMUM' }})
                            </option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Jenis Rawat</label>
                            <select v-model="groupForm.care_type" class="hospital-input">
                                <option value="RAJAL">Rawat Jalan</option>
                                <option value="RANAP">Rawat Inap</option>
                                <option value="IGD">IGD</option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <label class="block font-semibold text-slate-700">Hak Kelas Rawat</label>
                            <select v-model="groupForm.care_class" class="hospital-input">
                                <option value="KELAS_3">Kelas 3</option>
                                <option value="KELAS_2">Kelas 2</option>
                                <option value="KELAS_1">Kelas 1</option>
                                <option value="VIP">VIP / VVIP</option>
                                <option value="ICU">ICU / HCU</option>
                            </select>
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Diagnosis Utama (ICD-10)</label>
                        <select v-model="groupForm.primary_icd10" class="hospital-input">
                            <option v-for="icd in icd10List" :key="icd.code" :value="icd.code">{{ icd.code }} - {{ icd.description_id || icd.description }}</option>
                        </select>
                    </div>

                    <button type="button" :disabled="groupForm.processing || !selectedVisitId" @click="runGrouping" class="hospital-btn-primary w-full py-2.5">
                        {{ groupForm.processing ? 'Menjalankan Grouper...' : 'Jalankan Grouper INA-CBGs / iDRG' }}
                    </button>

                    <!-- AI Pre-Audit Output Card -->
                    <div v-if="aiResult" class="rounded-xl border border-teal-200 bg-teal-50/70 p-4 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-teal-950">Hasil AI Pre-Audit Klaim</span>
                            <span class="rounded-md px-2 py-0.5 font-mono font-bold text-[11px]" :class="aiResult.data.audit_score >= 80 ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900'">
                                Skor Kesiapan: {{ aiResult.data.audit_score }}/100
                            </span>
                        </div>
                        <div v-if="(aiResult.data.suggested_primary_icd10 || []).length" class="space-y-1">
                            <div class="font-semibold text-slate-700">Rekomendasi ICD-10:</div>
                            <div v-for="s in aiResult.data.suggested_primary_icd10" :key="s.code" class="text-[11px] text-slate-800">
                                &bull; <strong class="font-mono">{{ s.code }}</strong> ({{ s.title }}) — {{ s.reason }}
                            </div>
                        </div>
                        <div v-if="(aiResult.data.pending_risks || []).length" class="space-y-1 text-rose-900">
                            <div class="font-semibold">Risiko Pending BPJS:</div>
                            <div v-for="(r, idx) in aiResult.data.pending_risks" :key="idx" class="text-[11px]">&bull; {{ r }}</div>
                        </div>
                        <div class="text-[10px] text-slate-500 border-t border-teal-200/70 pt-1.5">{{ aiResult.disclaimer }}</div>
                    </div>
                </div>

                <!-- Casemix Workbench Table -->
                <div class="lg:col-span-7 hospital-card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 font-bold text-sm text-slate-900">Daftar Klaim &amp; Varians Tarif RS vs INA-CBGs</div>
                    <EmptyState v-if="claims.length === 0" title="Belum ada klaim Casemix" description="Pilih kunjungan di sebelah kiri dan jalankan Grouper INA-CBGs." />
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                                <tr>
                                    <th class="px-4 py-3 text-left">No. Klaim / SEP</th>
                                    <th class="px-4 py-3 text-left">Kode INA-CBG / iDRG</th>
                                    <th class="px-4 py-3 text-right">Tarif Grouper</th>
                                    <th class="px-4 py-3 text-right">Billing RS</th>
                                    <th class="px-4 py-3 text-right">Selisih</th>
                                    <th class="px-4 py-3 text-left">Status</th>
                                    <th class="px-4 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="c in claims" :key="c.id">
                                    <td class="px-4 py-3">
                                        <div class="font-mono font-bold">{{ c.claim_no }}</div>
                                        <div class="text-[11px] text-slate-600">{{ c.patient?.name }} &bull; SEP: {{ c.no_sep || '-' }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-mono font-bold text-teal-800">{{ c.inacbg_code }} / {{ c.idrg_code }}</div>
                                        <div class="text-[11px] text-slate-500">ICD-10: {{ c.primary_icd10 }}</div>
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono font-bold">{{ formatRp(c.grouper_tariff) }}</td>
                                    <td class="px-4 py-3 text-right font-mono">{{ formatRp(c.hospital_tariff) }}</td>
                                    <td class="px-4 py-3 text-right font-mono font-bold" :class="Number(c.variance_amount) >= 0 ? 'text-emerald-700' : 'text-rose-700'">
                                        {{ formatRp(c.variance_amount) }}
                                    </td>
                                    <td class="px-4 py-3"><StatusBadge :status="c.status" /></td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap space-x-2">
                                        <button v-if="c.status === 'GROUPED'" type="button" @click="transitionClaim(c.id, 'verify')" class="text-teal-700 font-bold hover:underline">Verifikasi</button>
                                        <button v-if="c.status === 'VERIFIED'" type="button" @click="transitionClaim(c.id, 'submit')" class="hospital-btn-primary px-2.5 py-1">Kirim E-Klaim</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
