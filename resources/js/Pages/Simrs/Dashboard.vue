<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps({
    stats: { type: Object, required: true },
    recentVisits: { type: Array, default: () => [] },
    pharmacyAlerts: { type: Object, default: () => ({ low_stock_count: 0, near_expiry_count: 0 }) },
});

const formatCurrency = (val) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(val || 0));

const statusColor = (status) => {
    switch (status) {
        case 'COMPLETED': return 'bg-emerald-50 text-emerald-800 border-emerald-200';
        case 'CANCELLED': return 'bg-rose-50 text-rose-800 border-rose-200';
        case 'BILLING': return 'bg-amber-50 text-amber-800 border-amber-200';
        default: return 'bg-sky-50 text-sky-800 border-sky-200';
    }
};
</script>

<template>
    <Head title="Dashboard Operasional SIMRS" />

    <AdminLayout>
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Dashboard Operasional Rumah Sakit</h1>
                    <p class="text-sm text-slate-600 mt-1">Ringkasan pelayanan klinis, ketersediaan bed, farmasi, billing, dan sinkronisasi eksternal.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Link href="/simrs/registrasi" class="rounded-xl bg-teal-800 px-4 py-2 text-xs font-bold text-white hover:bg-teal-900 transition">
                        + Registrasi Pasien
                    </Link>
                    <Link href="/simrs/igd" class="rounded-xl bg-rose-700 px-4 py-2 text-xs font-bold text-white hover:bg-rose-800 transition">
                        Triase IGD Cepat
                    </Link>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 tabular-nums">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                    <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Kunjungan Hari Ini</div>
                    <div class="text-3xl font-black text-slate-900 mt-2">{{ stats.visits_today }}</div>
                    <div class="text-xs text-slate-500 mt-1">Total RM Terdaftar: {{ stats.patients_total }}</div>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                    <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Bed Ranap Tersedia</div>
                    <div class="text-3xl font-black text-teal-800 mt-2">{{ stats.beds_available }} <span class="text-sm font-medium text-slate-500">/ {{ stats.beds_total }}</span></div>
                    <div class="text-xs text-slate-500 mt-1">IGD Aktif: {{ stats.igd_active }} pasien</div>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                    <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Antrean Resep & Kasir</div>
                    <div class="text-3xl font-black text-amber-700 mt-2">{{ stats.prescriptions_pending }} <span class="text-xs font-semibold text-slate-500">Resep</span></div>
                    <div class="text-xs text-slate-500 mt-1">Tagihan Belum Lunas: {{ stats.unpaid_invoices }}</div>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                    <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Pendapatan Bulan Ini</div>
                    <div class="text-2xl font-black text-emerald-800 mt-2">{{ formatCurrency(stats.revenue_month) }}</div>
                    <div class="text-xs mt-1" :class="stats.sync_failed > 0 ? 'text-rose-700 font-bold' : 'text-slate-500'">
                        Sync Gagal (SATUSEHAT/BPJS): {{ stats.sync_failed }}
                    </div>
                </div>
            </div>

            <div v-if="pharmacyAlerts.low_stock_count > 0 || pharmacyAlerts.near_expiry_count > 0" role="status" class="rounded-2xl border border-amber-300 bg-amber-50 p-4 flex flex-wrap items-center justify-between gap-3">
                <div class="text-xs font-semibold text-amber-950">
                    Peringatan Farmasi: <strong>{{ pharmacyAlerts.low_stock_count }}</strong> obat di bawah stok minimum dan <strong>{{ pharmacyAlerts.near_expiry_count }}</strong> batch mendekati kedaluwarsa (&le; 60 hari).
                </div>
                <Link href="/simrs/farmasi" class="rounded-lg bg-amber-200 px-3 py-1.5 text-xs font-bold text-amber-950 hover:bg-amber-300 transition">
                    Buka Modul Farmasi
                </Link>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white shadow-2xs overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900">Kunjungan Pasien Terbaru</h2>
                    <Link href="/simrs/registrasi" class="text-xs font-bold text-teal-800 hover:underline">Lihat Semua</Link>
                </div>
                <div v-if="recentVisits.length === 0" class="p-8 text-center text-xs text-slate-500">
                    Belum ada kunjungan terdaftar. Mulai dengan tombol "+ Registrasi Pasien".
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 text-left font-bold text-slate-600 uppercase tracking-wider">
                            <tr>
                                <th class="px-4 py-3">No. Kunjungan</th>
                                <th class="px-4 py-3">Pasien / No. RM</th>
                                <th class="px-4 py-3">Jenis &amp; Unit</th>
                                <th class="px-4 py-3">Dokter</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="v in recentVisits" :key="v.id" class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 font-mono font-bold text-slate-900">{{ v.visit_no }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900">{{ v.patient?.name }}</div>
                                    <div class="text-[11px] font-mono text-slate-500">{{ v.patient?.medical_record_no }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-bold text-slate-800">{{ v.visit_type }}</span>
                                    <span class="text-slate-500"> &bull; {{ v.poliklinik?.name || '-' }}</span>
                                </td>
                                <td class="px-4 py-3 text-slate-700">{{ v.doctor?.name || '-' }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-md border px-2 py-0.5 text-[11px] font-bold" :class="statusColor(v.status)">{{ v.status }}</span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Link :href="`/simrs/rme?visit_id=${v.id}`" class="text-teal-800 font-bold hover:underline">Buka RME</Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
