<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    integrity: { type: Object, default: () => ({ verified: true, checked_count: 0, message: '' }) },
    retentionYears: { type: Number, default: 25 },
    breakGlassList: { type: Array, default: () => [] },
    consents: { type: Array, default: () => [] },
    phiAccessLogs: { type: Array, default: () => [] },
    patients: { type: Array, default: () => [] },
});

const page = usePage();
const userPerms = computed(() => page.props.auth?.user?.permissions ?? []);
const isSuperadmin = computed(() => Boolean(page.props.auth?.user?.is_superadmin));
const can = (perm) => isSuperadmin.value || userPerms.value.includes(perm);

const bgForm = useForm({
    patient_id: props.patients[0]?.id ?? '',
    emergency_reason: '',
});

const reviewTarget = ref(null);
const reviewForm = useForm({ review_notes: '' });

const consentForm = useForm({
    patient_id: props.patients[0]?.id ?? '',
    consent_type: 'GENERAL_CONSENT',
    status: 'GRANTED',
    notes: '',
});

const submitBreakGlass = () => {
    bgForm.post('/simrs/privasi-keamanan/break-glass', {
        preserveScroll: true,
        onSuccess: () => bgForm.reset('emergency_reason'),
    });
};

const submitReview = (id) => {
    reviewForm.post(`/simrs/privasi-keamanan/break-glass/${id}/review`, {
        preserveScroll: true,
        onSuccess: () => {
            reviewTarget.value = null;
            reviewForm.reset();
        },
    });
};

const submitConsent = () => {
    consentForm.post('/simrs/privasi-keamanan/consents', {
        preserveScroll: true,
        onSuccess: () => consentForm.reset('notes'),
    });
};
</script>

<template>
    <Head title="Privasi UU PDP &amp; Tata Kelola ISO 27001/27799" />

    <AdminLayout
        title="Privasi Pasien (UU PDP) &amp; Keamanan ISO 27001/27799"
        subtitle="Verifikasi integritas audit log berantai, akses darurat Break-the-Glass, persetujuan pasien, dan retensi RME."
    >
        <div class="space-y-6">
            <ToastBanner />

            <!-- Integrity & Retention Overview -->
            <div class="grid gap-4 md:grid-cols-3 tabular-nums">
                <div class="hospital-card p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Integritas Hash Chain Audit</p>
                    <div class="mt-2 flex items-center gap-2">
                        <StatusBadge :status="integrity.verified ? 'VERIFIED' : 'FAILED'" />
                        <span class="text-sm font-bold text-slate-900">{{ integrity.checked_count }} baris diperiksa</span>
                    </div>
                    <p class="mt-1.5 text-xs text-slate-600">{{ integrity.message }}</p>
                </div>

                <div class="hospital-card p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Kebijakan Retensi RME (PMK 24/2022)</p>
                    <p class="mt-2 text-3xl font-black text-teal-800">{{ retentionYears }} Tahun</p>
                    <p class="mt-1 text-xs text-slate-500">Otomatis dihitung pada setiap pencatatan consent pasien.</p>
                </div>

                <div class="hospital-card p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Akses Darurat Break-the-Glass</p>
                    <p class="mt-2 text-3xl font-black text-slate-900">{{ breakGlassList.length }}</p>
                    <p class="mt-1 text-xs text-slate-500">
                        Menunggu review supervisor: <strong>{{ breakGlassList.filter((b) => !b.reviewed_at).length }}</strong>
                    </p>
                </div>
            </div>

            <!-- Break the Glass + Consent Forms -->
            <div class="grid gap-6 lg:grid-cols-2">
                <section v-if="can('simrs.rme.view') || can('simrs.igd.view')" class="hospital-card p-5 sm:p-6 space-y-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Aktivasi Akses Darurat (Break-the-Glass)</h2>
                        <p class="text-xs text-slate-500">Untuk situasi gawat darurat lintas unit. Alasan wajib diisi dan ditinjau petugas privasi.</p>
                    </div>
                    <form class="space-y-3" @submit.prevent="submitBreakGlass">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Pasien</label>
                            <select v-model="bgForm.patient_id" required class="hospital-input">
                                <option v-for="p in patients" :key="p.id" :value="p.id">{{ p.medical_record_no }} — {{ p.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Justifikasi Klinis Darurat (min. 10 karakter)</label>
                            <textarea v-model="bgForm.emergency_reason" rows="2" required class="hospital-input" placeholder="Contoh: Pasien tidak sadar di IGD perlu riwayat alergi dan terapi segera..."></textarea>
                        </div>
                        <button type="submit" :disabled="bgForm.processing" class="rounded-xl bg-rose-700 px-4 py-2 text-xs font-bold text-white hover:bg-rose-800">
                            Buka Akses Darurat (Teraudit)
                        </button>
                    </form>
                </section>

                <section v-if="can('simrs.registrasi.manage') || can('simrs.privacy.manage')" class="hospital-card p-5 sm:p-6 space-y-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Persetujuan &amp; Retensi Data Pasien (UU PDP)</h2>
                        <p class="text-xs text-slate-500">Catat atau cabut consent serta unduh paket portabilitas data pasien.</p>
                    </div>
                    <form class="space-y-3" @submit.prevent="submitConsent">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Pasien</label>
                            <select v-model="consentForm.patient_id" required class="hospital-input">
                                <option v-for="p in patients" :key="p.id" :value="p.id">{{ p.medical_record_no }} — {{ p.name }}</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Jenis Consent</label>
                                <select v-model="consentForm.consent_type" class="hospital-input">
                                    <option value="GENERAL_CONSENT">General Consent</option>
                                    <option value="SATUSEHAT_SHARING">Berbagi Data SATUSEHAT</option>
                                    <option value="AI_ASSISTANCE">Asistensi AI Terde-identifikasi</option>
                                    <option value="RESEARCH">Riset Klinis</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Status</label>
                                <select v-model="consentForm.status" class="hospital-input">
                                    <option value="GRANTED">GRANTED (Disetujui)</option>
                                    <option value="REVOKED">REVOKED (Dicabut)</option>
                                </select>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" :disabled="consentForm.processing" class="hospital-btn-primary">
                                Simpan Consent UU PDP
                            </button>
                            <a
                                v-if="consentForm.patient_id && can('simrs.privacy.manage')"
                                :href="`/simrs/privasi-keamanan/patients/${consentForm.patient_id}/portability-export`"
                                class="inline-flex items-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-800 hover:bg-slate-50"
                            >
                                Ekspor Portabilitas JSON
                            </a>
                        </div>
                    </form>
                </section>
            </div>

            <!-- Break-the-Glass Log Table -->
            <section class="hospital-card p-5 sm:p-6 space-y-4">
                <h2 class="text-base font-bold text-slate-900">Riwayat Break-the-Glass &amp; Review Supervisor</h2>
                <EmptyState v-if="breakGlassList.length === 0" title="Belum ada akses Break-the-Glass" description="Seluruh akses darurat akan muncul di sini untuk ditinjau petugas privasi." />
                <div v-else class="space-y-3">
                    <div v-for="bg in breakGlassList" :key="bg.id" class="rounded-xl border border-slate-200 p-4 text-xs space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span><strong>{{ bg.user?.name }}</strong> mengakses RM <strong>{{ bg.patient?.medical_record_no }}</strong> ({{ bg.patient?.name }})</span>
                            <StatusBadge :status="bg.reviewed_at ? 'VERIFIED' : 'PENDING'" />
                        </div>
                        <p class="text-slate-600">Alasan: {{ bg.emergency_reason }}</p>
                        <div v-if="bg.reviewed_at" class="text-emerald-700 font-semibold">
                            Ditinjau oleh {{ bg.reviewer?.name }}: "{{ bg.review_notes }}"
                        </div>
                        <div v-else-if="can('simrs.privacy.manage')">
                            <button type="button" class="text-teal-800 font-bold hover:underline" @click="reviewTarget = bg.id">
                                Catat Review Supervisor
                            </button>
                            <form v-if="reviewTarget === bg.id" class="mt-2 flex gap-2" @submit.prevent="submitReview(bg.id)">
                                <input v-model="reviewForm.review_notes" type="text" required placeholder="Catatan hasil review privasi..." class="hospital-input flex-1" />
                                <button type="submit" class="hospital-btn-primary">Simpan Review</button>
                            </form>
                        </div>
                    </div>
                </div>
            </section>

            <!-- PHI Access Audit Logs -->
            <section class="hospital-card overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 font-bold text-sm text-slate-900">Log Akses Baca, Cetak &amp; Ekspor PHI (ISO 27799)</div>
                <EmptyState v-if="phiAccessLogs.length === 0" title="Belum ada akses PHI tercatat" description="Pembukaan RME, pencetakan dokumen klinis, dan ekspor data akan tercatat di sini." />
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase">
                            <tr>
                                <th class="px-4 py-3 text-left">Waktu</th>
                                <th class="px-4 py-3 text-left">Aktor</th>
                                <th class="px-4 py-3 text-left">Aksi</th>
                                <th class="px-4 py-3 text-left">Detail</th>
                                <th class="px-4 py-3 text-left">IP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="log in phiAccessLogs" :key="log.id">
                                <td class="px-4 py-2.5 font-mono text-slate-500">{{ log.created_at }}</td>
                                <td class="px-4 py-2.5 font-semibold">{{ log.actor_name }}</td>
                                <td class="px-4 py-2.5 font-mono font-bold text-teal-800">{{ log.action }}</td>
                                <td class="px-4 py-2.5 text-slate-600">{{ log.reason || `${log.module} #${log.auditable_id || '-'}` }}</td>
                                <td class="px-4 py-2.5 font-mono text-slate-500">{{ log.ip_address || '-' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AdminLayout>
</template>
