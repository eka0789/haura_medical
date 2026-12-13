<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmptyState from '@/Components/Simrs/EmptyState.vue';
import StatusBadge from '@/Components/Simrs/StatusBadge.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    equipments: { type: Array, default: () => [] },
    maintenanceLogs: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({ total: 0, operational: 0, overdue: 0, due_soon: 0, compliance_pct: 100 }) },
});

const page = usePage();
const userPerms = computed(() => page.props.auth?.user?.permissions ?? []);
const isSuperadmin = computed(() => Boolean(page.props.auth?.user?.is_superadmin));
const can = (perm) => isSuperadmin.value || userPerms.value.includes(perm);

const eqForm = useForm({
    asset_code: '',
    name: '',
    category: 'DIAGNOSTIC',
    brand_model: '',
    serial_number: '',
    location_unit: '',
    risk_level: 'HIGH',
    next_calibration_due: '',
    vendor_name: '',
});

const selectedEquipment = ref(null);
const maintForm = useForm({
    maintenance_type: 'CALIBRATION',
    performed_at: new Date().toISOString().slice(0, 10),
    performed_by: '',
    result: 'PASS',
    next_due_date: '',
    certificate_no: '',
    cost: 0,
    notes: '',
});

const registerEquipment = () => {
    eqForm.post('/simrs/ipsrs-alkes/equipment', {
        preserveScroll: true,
        onSuccess: () => eqForm.reset(),
    });
};

const submitMaintenance = () => {
    if (!selectedEquipment.value) return;
    maintForm.post(`/simrs/ipsrs-alkes/equipment/${selectedEquipment.value.id}/maintenance`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedEquipment.value = null;
            maintForm.reset('performed_by', 'certificate_no', 'notes');
        },
    });
};
</script>

<template>
    <Head title="IPSRS &amp; Kalibrasi Alat Medis (MFK)" />

    <AdminLayout
        title="IPSRS, Pemeliharaan &amp; Kalibrasi Alat Kesehatan"
        subtitle="Inventaris peralatan medis, pemantauan jatuh tempo kalibrasi (BPF/MFK STARKES), dan log pemeliharaan."
    >
        <div class="space-y-6">
            <ToastBanner />

            <!-- KPIs -->
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4 tabular-nums">
                <div class="hospital-card p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Kepatuhan Kalibrasi</p>
                    <p class="mt-2 text-3xl font-black text-teal-800">{{ summary.compliance_pct }}%</p>
                    <p class="mt-1 text-xs text-slate-500">Total aset terdaftar: {{ summary.total }}</p>
                </div>
                <div class="hospital-card p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Alat Operasional</p>
                    <p class="mt-2 text-3xl font-black text-emerald-700">{{ summary.operational }}</p>
                    <p class="mt-1 text-xs text-slate-500">Siap melayani pasien</p>
                </div>
                <div class="hospital-card p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Jatuh Tempo &le; 30 Hari</p>
                    <p class="mt-2 text-3xl font-black text-amber-700">{{ summary.due_soon }}</p>
                    <p class="mt-1 text-xs text-slate-500">Jadwalkan kalibrasi ulang</p>
                </div>
                <div class="hospital-card p-5">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Kalibrasi Terlambat</p>
                    <p class="mt-2 text-3xl font-black" :class="summary.overdue > 0 ? 'text-rose-700' : 'text-slate-900'">
                        {{ summary.overdue }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500">Wajib kalibrasi segera</p>
                </div>
            </div>

            <!-- Equipment Registry + Registration Form -->
            <div class="grid gap-6 lg:grid-cols-12">
                <section v-if="can('simrs.equipment.manage')" class="lg:col-span-4 hospital-card p-5 space-y-4">
                    <h2 class="text-base font-bold text-slate-900">Tambah Aset Alat Medis</h2>
                    <form class="space-y-3" @submit.prevent="registerEquipment">
                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Aset</label>
                                <input v-model="eqForm.asset_code" type="text" required class="hospital-input font-mono uppercase" placeholder="ALK-..." />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Kategori</label>
                                <select v-model="eqForm.category" class="hospital-input">
                                    <option value="DIAGNOSTIC">Diagnostik</option>
                                    <option value="LIFE_SUPPORT">Life Support</option>
                                    <option value="RADIOLOGY">Radiologi</option>
                                    <option value="STERILIZATION">Sterilisasi</option>
                                    <option value="IT_CLINICAL">IT Klinis</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Alat Medis</label>
                            <input v-model="eqForm.name" type="text" required class="hospital-input" placeholder="Contoh: Syringe Pump ICU" />
                        </div>
                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Unit Lokasi</label>
                                <input v-model="eqForm.location_unit" type="text" required class="hospital-input" placeholder="Ruang ICU" />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Tingkat Risiko</label>
                                <select v-model="eqForm.risk_level" class="hospital-input">
                                    <option value="HIGH">HIGH</option>
                                    <option value="MEDIUM">MEDIUM</option>
                                    <option value="LOW">LOW</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Jatuh Tempo Kalibrasi</label>
                            <input v-model="eqForm.next_calibration_due" type="date" class="hospital-input" />
                        </div>
                        <button type="submit" :disabled="eqForm.processing" class="hospital-btn-primary w-full py-2.5">
                            Simpan Aset Alat Medis
                        </button>
                    </form>
                </section>

                <section class="hospital-card p-5 space-y-4" :class="can('simrs.equipment.manage') ? 'lg:col-span-8' : 'lg:col-span-12'">
                    <h2 class="text-base font-bold text-slate-900">Daftar Inventaris &amp; Jadwal Kalibrasi</h2>
                    <EmptyState v-if="equipments.length === 0" title="Belum ada alat medis terdaftar" description="Daftarkan inventaris alat kesehatan untuk memantau jadwal kalibrasi MFK." />
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left text-xs tabular-nums">
                            <thead class="border-b border-slate-200 text-slate-500 uppercase">
                                <tr>
                                    <th class="py-2.5 pr-3">Kode &amp; Alat</th>
                                    <th class="py-2.5 pr-3">Unit / Risiko</th>
                                    <th class="py-2.5 pr-3">Kalibrasi Berikutnya</th>
                                    <th class="py-2.5 pr-3">Status</th>
                                    <th class="py-2.5 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="eq in equipments" :key="eq.id">
                                    <td class="py-3 pr-3">
                                        <span class="font-mono font-bold text-slate-900">{{ eq.asset_code }}</span>
                                        <span class="block font-semibold text-slate-800">{{ eq.name }}</span>
                                        <span class="block text-[11px] text-slate-500">{{ eq.brand_model || eq.category }}</span>
                                    </td>
                                    <td class="py-3 pr-3">
                                        <span class="block font-medium text-slate-800">{{ eq.location_unit }}</span>
                                        <span class="text-[11px] text-slate-500">Risiko: {{ eq.risk_level }}</span>
                                    </td>
                                    <td class="py-3 pr-3 font-mono">{{ eq.next_calibration_due || '-' }}</td>
                                    <td class="py-3 pr-3"><StatusBadge :status="eq.status" /></td>
                                    <td class="py-3 text-right">
                                        <button
                                            v-if="can('simrs.equipment.manage')"
                                            type="button"
                                            class="rounded-lg border border-teal-700 bg-teal-50 px-2.5 py-1 text-[11px] font-bold text-teal-800 hover:bg-teal-100"
                                            @click="selectedEquipment = eq"
                                        >
                                            Catat Kalibrasi / PM
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Inline Maintenance Form when selected -->
                    <form v-if="selectedEquipment" class="mt-4 rounded-xl border border-teal-200 bg-teal-50/60 p-4 space-y-3" @submit.prevent="submitMaintenance">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-bold text-teal-950">Log Pemeliharaan / Kalibrasi: {{ selectedEquipment.asset_code }} — {{ selectedEquipment.name }}</h3>
                            <button type="button" class="text-xs font-bold text-slate-600" @click="selectedEquipment = null">Batal</button>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <select v-model="maintForm.maintenance_type" class="hospital-input">
                                <option value="CALIBRATION">Kalibrasi</option>
                                <option value="PREVENTIVE">Preventive Maintenance</option>
                                <option value="CORRECTIVE">Corrective / Perbaikan</option>
                            </select>
                            <input v-model="maintForm.performed_at" type="date" required class="hospital-input" />
                            <input v-model="maintForm.performed_by" type="text" required placeholder="Teknisi / Lembaga Kalibrasi" class="hospital-input" />
                        </div>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <select v-model="maintForm.result" class="hospital-input">
                                <option value="PASS">PASS (Laik Pakai)</option>
                                <option value="CONDITIONAL">CONDITIONAL</option>
                                <option value="FAIL">FAIL (Out of Service)</option>
                            </select>
                            <input v-model="maintForm.next_due_date" type="date" class="hospital-input" />
                            <input v-model="maintForm.certificate_no" type="text" placeholder="No. Sertifikat Kalibrasi" class="hospital-input" />
                        </div>
                        <button type="submit" :disabled="maintForm.processing" class="hospital-btn-primary">Simpan Log Kalibrasi</button>
                    </form>
                </section>
            </div>
        </div>
    </AdminLayout>
</template>
