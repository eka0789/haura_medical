<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import SystemHealthCard from '@/Components/Simrs/SystemHealthCard.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    stats: { type: Object, required: true },
    recentVisits: { type: Array, default: () => [] },
    pharmacyAlerts: { type: Object, default: () => ({ low_stock_count: 0, near_expiry_count: 0 }) },
});

const page = usePage();
const userPerms = computed(() => page.props.auth?.user?.permissions ?? []);
const userRoles = computed(() => page.props.auth?.user?.roles ?? []);
const isSuperadmin = computed(() => Boolean(page.props.auth?.user?.is_superadmin));
const can = (perm) => isSuperadmin.value || userPerms.value.includes(perm);
const canViewSystemHealth = computed(() =>
    isSuperadmin.value || userRoles.value.includes('admin_rs') || userRoles.value.includes('manajemen')
);

const formatCurrency = (val) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(val || 0));

const bedOccupancyPct = computed(() => {
    const total = Number(props.stats.beds_total || 0);
    const avail = Number(props.stats.beds_available || 0);
    if (total <= 0) return 0;
    return Math.round(((total - avail) / total) * 100);
});
</script>

<template>
    <Head title="Dashboard Operasional Rumah Sakit" />

    <AdminLayout
        title="Dashboard Operasional Rumah Sakit"
        subtitle="Ringkasan pelayanan pasien real-time, okupansi tempat tidur, farmasi, dan integrasi eksternal."
    >
        <div class="space-y-6">
            <!-- Top Action Bar -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Ikhtisar Operasional Klinis</h1>
                    <p class="text-xs sm:text-sm text-slate-600 mt-0.5">Pemantauan unit rawat jalan, IGD, rawat inap, instalasi farmasi, dan billing.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Link v-if="can('simrs.registrasi.view')" href="/simrs/registrasi" class="hospital-btn-primary">
                        + Registrasi Pasien
                    </Link>
                    <Link v-if="can('simrs.igd.view')" href="/simrs/igd" class="inline-flex items-center gap-1.5 rounded-xl bg-rose-700 px-4 py-2.5 text-xs font-bold text-white hover:bg-rose-800 transition shadow-2xs">
                        Triase IGD Cepat
                    </Link>
                    <Link v-if="can('simrs.rme.view')" href="/simrs/rme" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-bold text-slate-800 hover:bg-slate-50 transition">
                        Buka RME
                    </Link>
                </div>
            </div>

            <!-- KPI Bento Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 tabular-nums">
                <div class="hospital-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Kunjungan Hari Ini</span>
                        <span class="rounded-lg bg-teal-50 p-1.5 text-teal-700">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                        </span>
                    </div>
                    <div class="text-3xl font-black text-slate-900 mt-2">{{ stats.visits_today }}</div>
                    <div class="text-xs text-slate-500 mt-1">Total Pasien RM: <strong class="text-slate-700">{{ stats.patients_total }}</strong></div>
                </div>

                <div class="hospital-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Bed Ranap Tersedia</span>
                        <span class="rounded-lg bg-sky-50 p-1.5 text-sky-700 text-[11px] font-bold">{{ bedOccupancyPct }}% Terisi</span>
                    </div>
                    <div class="text-3xl font-black text-teal-800 mt-2">
                        {{ stats.beds_available }} <span class="text-sm font-medium text-slate-500">/ {{ stats.beds_total }}</span>
                    </div>
                    <div class="mt-2 h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">
                        <div class="h-full rounded-full bg-teal-700 transition-all duration-300" :style="{ width: `${bedOccupancyPct}%` }"></div>
                    </div>
                    <div class="text-xs text-slate-500 mt-1.5">IGD Aktif: <strong class="text-rose-700">{{ stats.igd_active }} pasien</strong></div>
                </div>

                <div class="hospital-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Antrean Resep &amp; Kasir</span>
                        <span class="rounded-lg bg-amber-50 p-1.5 text-amber-700">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" /></svg>
                        </span>
                    </div>
                    <div class="text-3xl font-black text-amber-700 mt-2">
                        {{ stats.prescriptions_pending }} <span class="text-xs font-semibold text-slate-500">Resep Menunggu</span>
                    </div>
                    <div class="text-xs text-slate-500 mt-2">Tagihan Belum Lunas: <strong class="text-slate-800">{{ stats.unpaid_invoices }}</strong></div>
                </div>

                <div class="hospital-card p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                            {{ stats.revenue_month !== null ? 'Pendapatan Bulan Ini' : 'Integrasi & Sinkronisasi' }}
                        </span>
                        <span class="rounded-lg bg-emerald-50 p-1.5 text-emerald-700">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        </span>
                    </div>
                    <div v-if="stats.revenue_month !== null" class="text-2xl font-black text-emerald-800 mt-2">
                        {{ formatCurrency(stats.revenue_month) }}
                    </div>
                    <div v-else class="text-2xl font-black text-slate-900 mt-2">
                        {{ stats.sync_failed === 0 ? 'Normal' : `${stats.sync_failed} Gagal` }}
                    </div>
                    <div class="text-xs mt-2" :class="stats.sync_failed > 0 ? 'text-rose-700 font-bold' : 'text-slate-500'">
                        Sync Gagal (SATUSEHAT/BPJS): {{ stats.sync_failed }}
                    </div>
                </div>
            </div>

            <!-- Pharmacy Alert Strip -->
            <div v-if="pharmacyAlerts.low_stock_count > 0 || pharmacyAlerts.near_expiry_count > 0" role="status" class="rounded-2xl border border-amber-300 bg-amber-50 p-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 text-xs font-semibold text-amber-950">
                    <span class="flex h-6 w-6 items-center justify-center rounded-lg bg-amber-200 text-amber-900 font-bold">!</span>
                    <span>
                        Peringatan Farmasi: <strong>{{ pharmacyAlerts.low_stock_count }}</strong> obat di bawah stok minimum &amp; <strong>{{ pharmacyAlerts.near_expiry_count }}</strong> batch mendekati kedaluwarsa (&le; 60 hari).
                    </span>
                </div>
                <Link v-if="can('simrs.farmasi.view')" href="/simrs/farmasi" class="rounded-xl bg-amber-200 px-3.5 py-1.5 text-xs font-bold text-amber-950 hover:bg-amber-300 transition">
                    Tinjau Stok Farmasi
                </Link>
            </div>

            <!-- ISO 22301 / 27001 System Health Telemetry (Admin RS / Manajemen) -->
            <SystemHealthCard v-if="canViewSystemHealth" />

            <!-- Recent Visits Table -->
            <div class="hospital-card overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Kunjungan Pasien Terbaru</h2>
                        <p class="text-[11px] text-slate-500">10 pendaftaran pasien terakhir lintas instalasi.</p>
                    </div>
                    <Link v-if="can('simrs.registrasi.view')" href="/simrs/registrasi" class="text-xs font-bold text-teal-700 hover:underline">
                        Lihat Semua →
                    </Link>
                </div>

                <EmptyState
                    v-if="recentVisits.length === 0"
                    title="Belum ada kunjungan terdaftar"
                    description="Mulai pelayanan dengan mendaftarkan pasien baru di modul Registrasi atau IGD."
                >
                    <template v-if="can('simrs.registrasi.view')" #action>
                        <Link href="/simrs/registrasi" class="hospital-btn-primary">+ Registrasi Pasien Baru</Link>
                    </template>
                </EmptyState>

                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 text-left font-bold text-slate-600 uppercase tracking-wider">
                            <tr>
                                <th class="px-4 py-3">No. Kunjungan</th>
                                <th class="px-4 py-3">Pasien / No. RM</th>
                                <th class="px-4 py-3">Jenis &amp; Unit</th>
                                <th class="px-4 py-3">Dokter DPJP</th>
                                <th class="px-4 py-3">Status</th>
                                <th v-if="can('simrs.rme.view')" class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="v in recentVisits" :key="v.id" class="hover:bg-slate-50/70 transition">
                                <td class="px-4 py-3 font-mono font-bold text-slate-900 whitespace-nowrap">{{ v.visit_no }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900">{{ v.patient?.name }}</div>
                                    <div class="text-[11px] font-mono text-slate-500">{{ v.patient?.medical_record_no }}</div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="font-bold text-slate-800">{{ v.visit_type }}</span>
                                    <span class="text-slate-500"> &bull; {{ v.poliklinik?.name || '-' }}</span>
                                </td>
                                <td class="px-4 py-3 text-slate-700">{{ v.doctor?.name || '-' }}</td>
                                <td class="px-4 py-3"><StatusBadge :status="v.status" /></td>
                                <td v-if="can('simrs.rme.view')" class="px-4 py-3 text-right whitespace-nowrap">
                                    <Link :href="`/simrs/rme?visit_id=${v.id}`" class="text-teal-700 font-bold hover:underline">Buka RME</Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
