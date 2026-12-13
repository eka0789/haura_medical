<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    filters: { type: Object, default: () => ({ action: '' }) },
    auditLogs: { type: Array, default: () => [] },
    syncLogs: { type: Array, default: () => [] },
    integrityChain: { type: Object, default: () => ({ verified: true, checked_count: 0, message: '' }) },
});

const actionFilter = ref(props.filters.action || '');
const filterLogs = () => router.get('/simrs/audit-trail', { action: actionFilter.value }, { preserveState: true });
</script>

<template>
    <Head title="Audit Trail & Log Sinkronisasi" />
    <AdminLayout
        title="Audit Trail & Rekonsiliasi Integrasi"
        subtitle="Log aktivitas kritikal append-only (PII/PHI tersamarkan) dan pemantauan outbox SATUSEHAT FHIR / BPJS Antrol."
    >
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-900">Rekam Jejak Audit &amp; Status Bridging</h1>
                    <p class="text-xs sm:text-sm text-slate-600 mt-0.5">Catatan permanen seluruh perubahan klinis, farmasi, dan transaksi keuangan.</p>
                </div>
                <form @submit.prevent="filterLogs" class="flex gap-2">
                    <label for="audit-filter" class="sr-only">Filter aksi</label>
                    <input id="audit-filter" v-model="actionFilter" type="search" placeholder="Filter aksi (cth: billing / rme)..." class="hospital-input w-56 sm:w-64" />
                    <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white hover:bg-slate-800">Filter</button>
                </form>
            </div>

            <div class="hospital-card p-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 text-xs">
                    <StatusBadge :status="integrityChain.verified ? 'VERIFIED' : 'FAILED'" />
                    <span class="font-bold text-slate-900">Integritas Hash-Chain Audit Log:</span>
                    <span class="text-slate-600">{{ integrityChain.message }}</span>
                </div>
                <span class="text-[11px] font-mono text-slate-500 tabular-nums">{{ integrityChain.checked_count }} baris terverifikasi</span>
            </div>

            <div class="hospital-card overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 font-bold text-sm text-slate-900">Audit Log Operasional (Immutable)</div>
                <EmptyState v-if="auditLogs.length === 0" title="Belum ada log audit tercatat" description="Aktivitas login, RME, farmasi, dan kasir akan otomatis direkam di sini." />
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                            <tr><th class="px-4 py-3 text-left">Waktu</th><th class="px-4 py-3 text-left">Pengguna</th><th class="px-4 py-3 text-left">Aksi</th><th class="px-4 py-3 text-left">Resource</th><th class="px-4 py-3 text-left">Alasan / Detail</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="log in auditLogs" :key="log.id" class="hover:bg-slate-50/70">
                                <td class="px-4 py-2.5 font-mono text-slate-500 whitespace-nowrap">{{ log.created_at }}</td>
                                <td class="px-4 py-2.5 font-semibold whitespace-nowrap">{{ log.actor_name || log.user?.name || 'System' }}</td>
                                <td class="px-4 py-2.5 font-mono font-bold text-teal-800 whitespace-nowrap">{{ log.action }}</td>
                                <td class="px-4 py-2.5 font-mono text-[11px] whitespace-nowrap">{{ log.auditable_type || log.module }} #{{ log.auditable_id || '-' }}</td>
                                <td class="px-4 py-2.5 text-slate-600">{{ log.reason || JSON.stringify(log.new_values || {}) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="hospital-card p-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 text-xs">
                    <StatusBadge :status="integrityChain.verified ? 'VERIFIED' : 'FAILED'" />
                    <span class="font-bold text-slate-900">Integritas Hash-Chain Audit Log:</span>
                    <span class="text-slate-600">{{ integrityChain.message }}</span>
                </div>
                <span class="text-[11px] font-mono text-slate-500 tabular-nums">{{ integrityChain.checked_count }} baris terverifikasi</span>
            </div>

            <div class="hospital-card overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 font-bold text-sm text-slate-900">Status Sinkronisasi Eksternal (SATUSEHAT / BPJS Outbox)</div>
                <EmptyState v-if="syncLogs.length === 0" title="Belum ada aktivitas sinkronisasi eksternal" description="Pengiriman FHIR SATUSEHAT dan BPJS Antrol akan tercatat di sini." />
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                            <tr><th class="px-4 py-3 text-left">Provider</th><th class="px-4 py-3 text-left">Resource</th><th class="px-4 py-3 text-left">Ref Lokal</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-left">Error Terakhir</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="s in syncLogs" :key="s.id" class="hover:bg-slate-50/70">
                                <td class="px-4 py-2.5 font-bold whitespace-nowrap">{{ s.target }}</td>
                                <td class="px-4 py-2.5 font-mono whitespace-nowrap">{{ s.resource_type }}</td>
                                <td class="px-4 py-2.5 font-mono whitespace-nowrap">{{ s.local_reference_id || s.local_reference_type || '-' }}</td>
                                <td class="px-4 py-2.5"><StatusBadge :status="`${s.status} (${s.attempts}x)`" /></td>
                                <td class="px-4 py-2.5 text-rose-700">{{ s.error_message || '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
