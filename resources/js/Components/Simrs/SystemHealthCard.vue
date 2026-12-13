<script setup>
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import { onMounted, ref } from 'vue';

const loading = ref(true);
const errorMsg = ref('');
const telemetry = ref(null);

const fetchTelemetry = async () => {
    loading.value = true;
    errorMsg.value = '';
    try {
        const res = await axios.get('/simrs/system-health');
        telemetry.value = res.data;
    } catch (err) {
        errorMsg.value = err.response?.data?.message || 'Gagal memuat telemetri kesehatan sistem.';
    } finally {
        loading.value = false;
    }
};

onMounted(fetchTelemetry);
</script>

<template>
    <section class="hospital-card p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <div class="flex flex-wrap items-center gap-2.5">
                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-teal-50 text-teal-700 border border-teal-200">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                    </svg>
                </span>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-sm font-bold text-slate-900">Telemetri Kesehatan Sistem &amp; Integritas (ISO 22301 / 27001)</h2>
                        <span v-if="telemetry?.version" class="rounded-md bg-slate-100 border border-slate-200 px-2 py-0.5 text-[10px] font-mono font-bold text-slate-700">
                            v{{ telemetry.version }}
                        </span>
                    </div>
                    <p v-if="telemetry?.runtime" class="text-[11px] text-slate-500 font-mono">
                        PHP {{ telemetry.runtime.php_version }} &bull; DB {{ telemetry.runtime.db_driver }} &bull; Env {{ telemetry.runtime.app_env }}
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2.5">
                <span v-if="telemetry?.timestamp" class="hidden sm:inline text-[11px] font-mono text-slate-400">
                    {{ telemetry.timestamp.slice(0, 19).replace('T', ' ') }}
                </span>
                <button
                    type="button"
                    :disabled="loading"
                    @click="fetchTelemetry"
                    class="rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50 transition disabled:opacity-50"
                >
                    {{ loading ? 'Memuat...' : 'Muat Ulang' }}
                </button>
            </div>
        </div>

        <!-- Loading Skeleton -->
        <div v-if="loading && !telemetry" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 animate-pulse motion-reduce:animate-none">
            <div v-for="i in 5" :key="i" class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-2">
                <div class="h-3 w-24 rounded bg-slate-200"></div>
                <div class="h-6 w-16 rounded bg-slate-200"></div>
                <div class="h-2.5 w-28 rounded bg-slate-200"></div>
            </div>
        </div>

        <!-- Error State -->
        <div v-else-if="errorMsg" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 flex flex-wrap items-center justify-between gap-3 text-xs text-rose-900">
            <span class="font-semibold">{{ errorMsg }}</span>
            <button type="button" @click="fetchTelemetry" class="rounded-lg bg-rose-700 px-3 py-1.5 text-[11px] font-bold text-white hover:bg-rose-800">
                Coba Lagi
            </button>
        </div>

        <!-- Telemetry Metric Tiles -->
        <div v-else-if="telemetry" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 tabular-nums">
            <Link href="/simrs/audit-trail" class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 hover:border-teal-300 transition block">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Hash-Chain Audit</div>
                <div class="mt-1.5 text-base font-black" :class="telemetry.audit_chain?.verified ? 'text-emerald-700' : 'text-rose-700'">
                    {{ telemetry.audit_chain?.verified ? 'VALID' : 'PERLU PERIKSA' }}
                </div>
                <div class="text-[11px] text-slate-600 mt-0.5">{{ telemetry.audit_chain?.checked_count ?? 0 }} log terverifikasi</div>
            </Link>

            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Failed Jobs</div>
                <div class="mt-1.5 text-xl font-black" :class="(telemetry.operations?.failed_jobs_count ?? 0) === 0 ? 'text-emerald-700' : 'text-rose-700'">
                    {{ telemetry.operations?.failed_jobs_count ?? 0 }}
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">Antrean background worker</div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Sync Gagal BPJS / SS</div>
                <div class="mt-1.5 text-xl font-black" :class="(telemetry.operations?.sync_failed_count ?? 0) === 0 ? 'text-emerald-700' : 'text-rose-700'">
                    {{ telemetry.operations?.sync_failed_count ?? 0 }}
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">Bridging log status FAILED</div>
            </div>

            <Link href="/simrs/ipsrs-alkes" class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 hover:border-teal-300 transition block">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Kalibrasi Alkes</div>
                <div class="mt-1.5 text-xl font-black" :class="(telemetry.operations?.overdue_calibrations_count ?? 0) === 0 ? 'text-emerald-700' : 'text-amber-700'">
                    {{ telemetry.operations?.overdue_calibrations_count ?? 0 }} <span class="text-xs font-semibold text-slate-500">Jatuh Tempo</span>
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">Pemeliharaan IPSRS / MFK</div>
            </Link>

            <Link href="/simrs/keselamatan-pasien" class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 hover:border-teal-300 transition block">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Keselamatan Pasien</div>
                <div class="mt-1.5 text-sm font-black text-slate-900">
                    <span :class="(telemetry.operations?.pending_tbak_count ?? 0) > 0 ? 'text-amber-700' : 'text-emerald-700'">
                        {{ telemetry.operations?.pending_tbak_count ?? 0 }} TBaK
                    </span>
                    <span class="text-slate-400"> &bull; </span>
                    <span :class="(telemetry.operations?.unacknowledged_critical_count ?? 0) > 0 ? 'text-rose-700' : 'text-emerald-700'">
                        {{ telemetry.operations?.unacknowledged_critical_count ?? 0 }} Kritis
                    </span>
                </div>
                <div class="text-[11px] text-slate-500 mt-1">Antrean konfirmasi SKP 2</div>
            </Link>
        </div>
    </section>
</template>
