<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    polikliniks: { type: Array, default: () => [] },
    doctors: { type: Array, default: () => [] },
    rooms: { type: Array, default: () => [] },
    tariffs: { type: Array, default: () => [] },
    insurers: { type: Array, default: () => [] },
    suppliers: { type: Array, default: () => [] },
    icdCodes: { type: Array, default: () => [] },
});

const page = usePage();
const activeTab = ref('poli');

const poliForm = useForm({ code: '', bpjs_code: '', name: '', floor: 'Lantai 1', room_label: '' });
const docForm = useForm({ poliklinik_id: props.polikliniks[0]?.id || '', code: '', bpjs_dpjp_code: '', name: '', specialization: '', practice_schedule: '08:00-12:00', daily_quota: 30, consultation_fee: 150000 });
const tariffForm = useForm({ code: '', name: '', category: 'ACTION', icd9cm_code: '', price: 100000 });
const roomForm = useForm({ code: '', name: '', ward: '', care_class: 'KELAS_1', daily_rate: 450000, bed_count: 2 });

const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);
</script>

<template>
    <Head title="Master Data Rumah Sakit" />
    <AdminLayout>
        <div class="space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Master Data Rumah Sakit</h1>
                <p class="text-sm text-slate-600 mt-1">Kelola poliklinik, dokter DPJP, ruangan &amp; bed rawat inap, tarif layanan, penjamin, supplier, dan referensi ICD.</p>
            </div>

            <div v-if="flashSuccess" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-900">{{ flashSuccess }}</div>
            <div v-if="flashError" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-900">{{ flashError }}</div>

            <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
                <button v-for="t in [['poli','Poliklinik'],['dokter','Dokter'],['ruangan','Ruangan & Bed'],['tarif','Tarif Layanan'],['referensi','Penjamin, Supplier & ICD']]" :key="t[0]" type="button" @click="activeTab = t[0]" class="rounded-xl px-4 py-2 text-xs font-bold transition cursor-pointer" :class="activeTab === t[0] ? 'bg-teal-800 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'">
                    {{ t[1] }}
                </button>
            </div>

            <!-- Poliklinik Tab -->
            <div v-if="activeTab === 'poli'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <form @submit.prevent="poliForm.post('/simrs/master-data/poliklinik', { onSuccess: () => poliForm.reset() })" class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3 h-fit">
                    <h2 class="text-sm font-bold text-slate-900">Tambah Poliklinik</h2>
                    <input v-model="poliForm.code" type="text" placeholder="Kode Internal (cth: SARAF)" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <input v-model="poliForm.bpjs_code" type="text" placeholder="Kode BPJS (cth: SAR)" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <input v-model="poliForm.name" type="text" placeholder="Nama Poliklinik" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <input v-model="poliForm.room_label" type="text" placeholder="Lokasi Ruangan" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <button type="submit" :disabled="poliForm.processing" class="w-full rounded-xl bg-teal-800 py-2 text-xs font-bold text-white hover:bg-teal-900 cursor-pointer disabled:opacity-50">Simpan Poliklinik</button>
                </form>
                <div class="lg:col-span-2 rounded-2xl border border-slate-200 bg-white overflow-hidden">
                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Kode</th><th class="px-4 py-3 text-left">BPJS</th><th class="px-4 py-3 text-left">Nama</th><th class="px-4 py-3 text-left">Ruang</th><th class="px-4 py-3 text-right">Dokter</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="p in polikliniks" :key="p.id"><td class="px-4 py-2.5 font-mono font-bold">{{ p.code }}</td><td class="px-4 py-2.5 font-mono">{{ p.bpjs_code || '-' }}</td><td class="px-4 py-2.5 font-semibold">{{ p.name }}</td><td class="px-4 py-2.5 text-slate-600">{{ p.room_label || '-' }}</td><td class="px-4 py-2.5 text-right tabular-nums">{{ p.doctors_count }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Dokter Tab -->
            <div v-if="activeTab === 'dokter'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <form @submit.prevent="docForm.post('/simrs/master-data/doctor', { onSuccess: () => docForm.reset('code','bpjs_dpjp_code','name','specialization') })" class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3 h-fit">
                    <h2 class="text-sm font-bold text-slate-900">Tambah Dokter / DPJP</h2>
                    <select v-model="docForm.poliklinik_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                        <option v-for="p in polikliniks" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                    <input v-model="docForm.code" type="text" placeholder="Kode Dokter (cth: DR-SAR-01)" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <input v-model="docForm.bpjs_dpjp_code" type="text" placeholder="Kode DPJP BPJS" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <input v-model="docForm.name" type="text" placeholder="Nama Lengkap & Gelar" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <input v-model="docForm.consultation_fee" type="number" min="0" placeholder="Tarif Konsultasi (Rp)" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <button type="submit" :disabled="docForm.processing" class="w-full rounded-xl bg-teal-800 py-2 text-xs font-bold text-white hover:bg-teal-900 cursor-pointer disabled:opacity-50">Simpan Dokter</button>
                </form>
                <div class="lg:col-span-2 rounded-2xl border border-slate-200 bg-white overflow-hidden">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Kode / DPJP</th><th class="px-4 py-3 text-left">Nama</th><th class="px-4 py-3 text-left">Poli</th><th class="px-4 py-3 text-left">Jadwal</th><th class="px-4 py-3 text-right">Tarif Konsul</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="d in doctors" :key="d.id"><td class="px-4 py-2.5 font-mono">{{ d.code }} ({{ d.bpjs_dpjp_code || '-' }})</td><td class="px-4 py-2.5 font-semibold">{{ d.name }}</td><td class="px-4 py-2.5">{{ d.poliklinik?.name || '-' }}</td><td class="px-4 py-2.5 font-mono">{{ d.practice_schedule }}</td><td class="px-4 py-2.5 text-right font-mono">Rp {{ Number(d.consultation_fee).toLocaleString('id-ID') }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Ruangan & Bed Tab -->
            <div v-if="activeTab === 'ruangan'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <form @submit.prevent="roomForm.post('/simrs/master-data/room', { onSuccess: () => roomForm.reset('code','name','ward') })" class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3 h-fit">
                    <h2 class="text-sm font-bold text-slate-900">Tambah Kamar Rawat Inap</h2>
                    <input v-model="roomForm.code" type="text" placeholder="Kode Kamar (cth: RM-K3-1)" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <input v-model="roomForm.name" type="text" placeholder="Nama Kamar" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <input v-model="roomForm.ward" type="text" placeholder="Bangsal / Unit" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <select v-model="roomForm.care_class" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                        <option value="VIP">VIP</option><option value="KELAS_1">Kelas 1</option><option value="KELAS_2">Kelas 2</option><option value="KELAS_3">Kelas 3</option><option value="ICU">ICU</option>
                    </select>
                    <input v-model="roomForm.daily_rate" type="number" min="0" placeholder="Tarif / Hari (Rp)" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <input v-model="roomForm.bed_count" type="number" min="1" max="10" placeholder="Jumlah Bed" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <button type="submit" :disabled="roomForm.processing" class="w-full rounded-xl bg-teal-800 py-2 text-xs font-bold text-white hover:bg-teal-900 cursor-pointer">Simpan Ruangan &amp; Bed</button>
                </form>
                <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div v-for="r in rooms" :key="r.id" class="rounded-2xl border border-slate-200 bg-white p-4 space-y-2">
                        <div class="flex items-center justify-between">
                            <div><div class="font-bold text-slate-900 text-sm">{{ r.name }}</div><div class="text-[11px] text-slate-500">{{ r.ward }} &bull; {{ r.care_class }}</div></div>
                            <span class="font-mono text-xs font-bold text-teal-800">Rp {{ Number(r.daily_rate).toLocaleString('id-ID') }}/hr</span>
                        </div>
                        <div class="flex flex-wrap gap-1.5 pt-2">
                            <span v-for="b in r.beds" :key="b.id" class="rounded-md px-2 py-1 text-[11px] font-mono font-bold border" :class="b.status === 'AVAILABLE' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'">
                                {{ b.code }} ({{ b.status }})
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tarif Tab -->
            <div v-if="activeTab === 'tarif'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <form @submit.prevent="tariffForm.post('/simrs/master-data/tariff', { onSuccess: () => tariffForm.reset('code','name','icd9cm_code') })" class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3 h-fit">
                    <h2 class="text-sm font-bold text-slate-900">Tambah Tarif Tindakan / Layanan</h2>
                    <input v-model="tariffForm.code" type="text" placeholder="Kode Tarif" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <input v-model="tariffForm.name" type="text" placeholder="Nama Tindakan / Layanan" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <select v-model="tariffForm.category" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                        <option value="ACTION">ACTION</option><option value="LAB">LAB</option><option value="RADIOLOGY">RADIOLOGY</option><option value="ADMIN">ADMIN</option><option value="DOCTOR">DOCTOR</option>
                    </select>
                    <input v-model="tariffForm.icd9cm_code" type="text" placeholder="Kode ICD-9-CM (opsional)" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <input v-model="tariffForm.price" type="number" min="0" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs" />
                    <button type="submit" :disabled="tariffForm.processing" class="w-full rounded-xl bg-teal-800 py-2 text-xs font-bold text-white cursor-pointer">Simpan Tarif</button>
                </form>
                <div class="lg:col-span-2 rounded-2xl border border-slate-200 bg-white overflow-hidden">
                    <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                        <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Kode</th><th class="px-4 py-3 text-left">Kategori</th><th class="px-4 py-3 text-left">Nama Layanan</th><th class="px-4 py-3 text-right">Tarif</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="t in tariffs" :key="t.id"><td class="px-4 py-2.5 font-mono font-bold">{{ t.code }}</td><td class="px-4 py-2.5">{{ t.category }}</td><td class="px-4 py-2.5">{{ t.name }}</td><td class="px-4 py-2.5 text-right font-mono font-bold">Rp {{ Number(t.price).toLocaleString('id-ID') }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Referensi Tab -->
            <div v-if="activeTab === 'referensi'" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3">
                    <h2 class="text-sm font-bold text-slate-900">Penjamin &amp; Supplier</h2>
                    <div class="space-y-2 text-xs">
                        <div v-for="ins in insurers" :key="ins.id" class="flex justify-between rounded-lg bg-slate-50 px-3 py-2">
                            <span class="font-bold">{{ ins.name }}</span><span class="font-mono text-slate-600">{{ ins.code }} ({{ ins.type }})</span>
                        </div>
                        <hr class="border-slate-200" />
                        <div v-for="sup in suppliers" :key="sup.id" class="flex justify-between rounded-lg bg-slate-50 px-3 py-2">
                            <span class="font-semibold">{{ sup.name }}</span><span class="font-mono text-slate-600">{{ sup.phone }}</span>
                        </div>
                    </div>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 space-y-3">
                    <h2 class="text-sm font-bold text-slate-900">Referensi Diagnosis &amp; Prosedur (ICD-10 / ICD-9-CM)</h2>
                    <div class="max-h-72 overflow-y-auto divide-y divide-slate-100 text-xs">
                        <div v-for="i in icdCodes" :key="i.id" class="py-2 flex items-start justify-between gap-2">
                            <div><span class="font-mono font-bold text-teal-800">{{ i.code }}</span> <span class="text-[10px] text-slate-500">({{ i.system }})</span></div>
                            <div class="text-right text-slate-700">{{ i.description_id || i.description }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
