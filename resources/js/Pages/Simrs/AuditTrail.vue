<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    filters: { type: Object, default: () => ({ action: '' }) },
    auditLogs: { type: Array, default: () => [] },
    syncLogs: { type: Array, default: () => [] },
});

const actionFilter = ref(props.filters.action || '');
const filterLogs = () => router.get('/simrs/audit-trail', { action: actionFilter.value }, { preserveState: true });
</script>

<template>
    <Head title="Audit Trail & Log Sinkronisasi" />
    <AdminLayout>
        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Audit Trail Permanen &amp; Rekonsiliasi Integrasi</h1>
                    <p class="text-sm text-slate-600 mt-1">Catatan aktivitas kritikal (append-only, masked PII/PHI) serta status sinkronisasi SATUSEHAT FHIR &amp; BPJS Antrol.</p>
                </div>
                <form @submit.prevent="filterLogs" class="flex gap-2">
                    <input v-model="actionFilter" type="search" placeholder="Filter aksi (cth: billing / rme)..." class="rounded-xl border border-slate-300 px-3 py-2 text-xs w-56" />
                    <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white cursor-pointer">Filter</button>
                </form>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 font-bold text-sm text-slate-900">Audit Log Operasional (Immutable)</div>
                <div v-if="auditLogs.length === 0" class="p-8 text-center text-xs text-slate-500">Belum ada log audit tercatat.</div>
                <table v-else class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                    <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Waktu</th><th class="px-4 py-3 text-left">Pengguna</th><th class="px-4 py-3 text-left">Aksi</th><th class="px-4 py-3 text-left">Resource</th><th class="px-4 py-3 text-left">Alasan / Detail</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="log in auditLogs" :key="log.id">
                            <td class="px-4 py-2.5 font-mono text-slate-500">{{ log.created_at }}</td>
                            <td class="px-4 py-2.5 font-semibold">{{ log.actor_name || log.user?.name || 'System' }}</td>
                            <td class="px-4 py-2.5 font-mono font-bold text-teal-800">{{ log.action }}</td>
                            <td class="px-4 py-2.5 font-mono text-[11px]">{{ log.auditable_type || log.module }} #{{ log.auditable_id || '-' }}</td>
                            <td class="px-4 py-2.5 text-slate-600">{{ log.reason || JSON.stringify(log.new_values || {}) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 font-bold text-sm text-slate-900">Status Sinkronisasi Eksternal (SATUSEHAT / BPJS Outbox)</div>
                <div v-if="syncLogs.length === 0" class="p-8 text-center text-xs text-slate-500">Belum ada aktivitas sinkronisasi eksternal.</div>
                <table v-else class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                    <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Provider</th><th class="px-4 py-3 text-left">Resource</th><th class="px-4 py-3 text-left">Ref Lokal</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-left">Error Terakhir</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="s in syncLogs" :key="s.id">
                            <td class="px-4 py-2.5 font-bold">{{ s.target }}</td>
                            <td class="px-4 py-2.5 font-mono">{{ s.resource_type }}</td>
                            <td class="px-4 py-2.5 font-mono">{{ s.local_reference_id || s.local_reference_type || '-' }}</td>
                            <td class="px-4 py-2.5"><span class="rounded px-2 py-0.5 font-bold" :class="['success','reconciled'].includes(s.status) ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'">{{ s.status }} ({{ s.attempts }}x)</span></td>
                            <td class="px-4 py-2.5 text-rose-700">{{ s.error_message || '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AdminLayout>
</template>
