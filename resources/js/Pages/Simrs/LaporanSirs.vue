<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref } from 'vue';

const props = defineProps({
    report: { type: Object, required: true },
    aplicaresLogs: { type: Array, default: () => [] },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);
const userPerms = computed(() => page.props.auth?.user?.permissions ?? []);
const isSuperadmin = computed(() => Boolean(page.props.auth?.user?.is_superadmin));
const can = (perm) => isSuperadmin.value || userPerms.value.includes(perm);

const syncingAplicares = ref(false);
const syncAplicares = () => {
    syncingAplicares.value = true;
    router.post('/simrs/bridging/bpjs/sync-aplicares', {}, {
        onFinish: () => { syncingAplicares.value = false; },
    });
};

// AI Executive Copilot & Forecasting
const copilotQuestion = ref('Bagaimana kinerja BOR, ALOS, pendapatan bulan ini, dan risiko integrasi?');
const copilotLoading = ref(false);
const copilotAnswer = ref(null);
const forecastLoading = ref(false);
const forecastResult = ref(null);
const aiError = ref('');

const askCopilot = async () => {
    if (!copilotQuestion.value.trim()) return;
    copilotLoading.value = true;
    aiError.value = '';
    try {
        const res = await axios.post('/simrs/ai/executive-copilot', { question: copilotQuestion.value });
        copilotAnswer.value = res.data;
    } catch (err) {
        aiError.value = err.response?.data?.message || 'Gagal menjalankan AI Executive Copilot.';
    } finally {
        copilotLoading.value = false;
    }
};

const runForecast = async () => {
    forecastLoading.value = true;
    aiError.value = '';
    try {
        const res = await axios.post('/simrs/ai/forecast-operations');
        forecastResult.value = res.data;
    } catch (err) {
        aiError.value = err.response?.data?.message || 'Gagal memuat prediksi kapasitas & stok.';
    } finally {
        forecastLoading.value = false;
    }
};
</script>

<template>
    <Head title="Laporan SIRS RL 1–5, Aplicares &amp; AI Analytics" />
    <AdminLayout
        title="Pelaporan Kemenkes SIRS Online (RL 1–5) &amp; AI Analytics"
        subtitle="Indikator efisiensi rawat inap (BOR, ALOS, TOI, BTO, NDR, GDR), Aplicares BPJS, dan AI Executive Copilot."
    >
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="text-xs text-slate-600">Periode Laporan: <strong class="font-mono text-slate-900">{{ report.period.from }} s/d {{ report.period.to }}</strong></div>
                <div class="flex flex-wrap gap-2">
                    <button v-if="can('simrs.bridging.sync')" type="button" :disabled="syncingAplicares" @click="syncAplicares" class="hospital-btn-primary px-4 py-2">
                        {{ syncingAplicares ? 'Menyinkronkan...' : 'Sync Bed Aplicares BPJS' }}
                    </button>
                    <button type="button" :disabled="forecastLoading" @click="runForecast" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white hover:bg-slate-800 disabled:opacity-50">
                        {{ forecastLoading ? 'Memprediksi...' : 'AI Forecast BOR & Stok' }}
                    </button>
                </div>
            </div>

            <ToastBanner :success="flashSuccess" :error="flashError || aiError" />

            <!-- RL 1.2 KPI Bento -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 tabular-nums">
                <div class="hospital-card p-4">
                    <div class="text-[11px] font-bold text-slate-500 uppercase">BOR (Ideal 60-85%)</div>
                    <div class="text-2xl font-black text-teal-800 mt-1">{{ report.rl1_indicators.bor_pct }}%</div>
                </div>
                <div class="hospital-card p-4">
                    <div class="text-[11px] font-bold text-slate-500 uppercase">ALOS (Ideal 6-9h)</div>
                    <div class="text-2xl font-black text-slate-900 mt-1">{{ report.rl1_indicators.alos_days }} <span class="text-xs font-medium">hr</span></div>
                </div>
                <div class="hospital-card p-4">
                    <div class="text-[11px] font-bold text-slate-500 uppercase">TOI (Ideal 1-3h)</div>
                    <div class="text-2xl font-black text-slate-900 mt-1">{{ report.rl1_indicators.toi_days }} <span class="text-xs font-medium">hr</span></div>
                </div>
                <div class="hospital-card p-4">
                    <div class="text-[11px] font-bold text-slate-500 uppercase">BTO</div>
                    <div class="text-2xl font-black text-slate-900 mt-1">{{ report.rl1_indicators.bto_times }}x</div>
                </div>
                <div class="hospital-card p-4">
                    <div class="text-[11px] font-bold text-slate-500 uppercase">NDR (&lt;25&permil;)</div>
                    <div class="text-2xl font-black text-slate-900 mt-1">{{ report.rl1_indicators.ndr_permil }}&permil;</div>
                </div>
                <div class="hospital-card p-4">
                    <div class="text-[11px] font-bold text-slate-500 uppercase">GDR (&lt;45&permil;)</div>
                    <div class="text-2xl font-black text-slate-900 mt-1">{{ report.rl1_indicators.gdr_permil }}&permil;</div>
                </div>
            </div>

            <!-- AI Executive Copilot -->
            <div v-if="can('simrs.ai.management')" class="hospital-card p-5 space-y-3 border-teal-200">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900">AI Executive &amp; SIRS Analytics Copilot (Agregat Non-PII)</h2>
                    <span class="rounded-md bg-teal-50 px-2 py-0.5 text-[10px] font-bold text-teal-800">UU PDP Safe</span>
                </div>
                <div class="flex flex-col sm:flex-row gap-2">
                    <input v-model="copilotQuestion" type="text" class="hospital-input flex-1" placeholder="Tanyakan kinerja operasional, BOR, keuangan, atau integrasi..." />
                    <button type="button" :disabled="copilotLoading" @click="askCopilot" class="hospital-btn-primary px-5 py-2">
                        {{ copilotLoading ? 'Menganalisis...' : 'Tanya AI Copilot' }}
                    </button>
                </div>
                <div v-if="copilotAnswer" class="rounded-xl bg-slate-50 border border-slate-200 p-4 text-xs space-y-2">
                    <p class="text-slate-900 leading-relaxed">{{ copilotAnswer.data.executive_answer }}</p>
                    <ul v-if="(copilotAnswer.data.strategic_recommendations || []).length" class="list-disc pl-5 text-slate-700 space-y-0.5">
                        <li v-for="(rec, idx) in copilotAnswer.data.strategic_recommendations" :key="idx">{{ rec }}</li>
                    </ul>
                    <div class="text-[10px] text-slate-500">{{ copilotAnswer.disclaimer }}</div>
                </div>
            </div>

            <!-- AI Forecast Output -->
            <div v-if="forecastResult" class="hospital-card p-5 space-y-2 text-xs border-sky-200 bg-sky-50/40">
                <div class="font-bold text-slate-900">AI Prediksi Kapasitas 48 Jam &amp; Pengadaan Farmasi</div>
                <div class="text-slate-700">Status Kapasitas Bed: <strong>{{ forecastResult.data.bed_capacity_status }}</strong> &bull; Prediksi BOR 48j: <strong>{{ forecastResult.data.predicted_bor_48h_pct }}%</strong></div>
                <div class="text-slate-700">{{ forecastResult.data.operational_advice }}</div>
                <div v-if="(forecastResult.data.procurement_recommendations || []).length" class="text-[11px] text-amber-900">
                    Rekomendasi PO Segera: {{ forecastResult.data.procurement_recommendations.map((p) => `${p.name} (sisa ${p.current_stock}, saran beli ${p.recommended_reorder_qty})`).join('; ') }}
                </div>
            </div>

            <!-- RL 3 & RL 4 Tables -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="hospital-card p-5 space-y-3 text-xs tabular-nums">
                    <h3 class="text-sm font-bold text-slate-900">RL 3 &amp; RL 5 — Ringkasan Kunjungan &amp; Penjamin</h3>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                        <div class="rounded-xl bg-slate-50 p-3">Rajal: <strong class="text-slate-900">{{ report.rl3_services.rajal }}</strong></div>
                        <div class="rounded-xl bg-slate-50 p-3">IGD: <strong class="text-rose-700">{{ report.rl3_services.igd }}</strong></div>
                        <div class="rounded-xl bg-slate-50 p-3">Ranap: <strong class="text-teal-800">{{ report.rl3_services.ranap }}</strong></div>
                        <div class="rounded-xl bg-slate-50 p-3">Operasi IBS: <strong>{{ report.rl3_services.operasi_ibs }}</strong></div>
                        <div class="rounded-xl bg-slate-50 p-3">Unit Khusus: <strong>{{ report.rl3_services.unit_khusus }}</strong></div>
                        <div class="rounded-xl bg-slate-50 p-3">Dokter Aktif: <strong>{{ report.rl2_workforce.active_doctors }}</strong></div>
                    </div>
                </div>

                <div class="hospital-card overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 font-bold text-sm text-slate-900">RL 4 — 10 Besar Penyakit (ICD-10)</div>
                    <EmptyState v-if="report.rl4_top_diseases.length === 0" title="Belum ada data diagnosis" description="Statistik 10 besar penyakit akan terisi otomatis dari RME." />
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                                <tr><th class="px-4 py-2.5 text-left">Kode</th><th class="px-4 py-2.5 text-left">Diagnosis</th><th class="px-4 py-2.5 text-right">Kasus</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="dx in report.rl4_top_diseases" :key="dx.code">
                                    <td class="px-4 py-2.5 font-mono font-bold text-teal-800">{{ dx.code }}</td>
                                    <td class="px-4 py-2.5">{{ dx.display }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono font-bold">{{ dx.total }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
