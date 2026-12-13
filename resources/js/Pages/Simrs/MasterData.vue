<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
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
    stats: { type: Object, default: () => ({ icd10_count: 0, icd9cm_count: 0, kfa_count: 0 }) },
});

const page = usePage();
const activeTab = ref('poli');

const poliForm = useForm({ code: '', bpjs_code: '', name: '', floor: 'Lantai 1', room_label: '' });
const docForm = useForm({ poliklinik_id: props.polikliniks[0]?.id || '', code: '', bpjs_dpjp_code: '', name: '', specialization: '', practice_schedule: '08:00-12:00', daily_quota: 30, consultation_fee: 150000 });
const tariffForm = useForm({ code: '', name: '', category: 'ACTION', icd9cm_code: '', price: 100000 });
const roomForm = useForm({ code: '', name: '', ward: '', care_class: 'KELAS_1', daily_rate: 450000, bed_count: 2 });
const importForm = useForm({ type: 'icd10', file: null });

const submitImport = () => {
    importForm.post('/simrs/master-data/import', {
        forceFormData: true,
        onSuccess: () => { importForm.file = null; },
    });
};

const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.errors?.error);
</script>

<template>
    <Head title="Master Data Rumah Sakit" />
    <AdminLayout
        title="Master Data Rumah Sakit"
        subtitle="Pengelolaan poliklinik, dokter DPJP, ruangan & tempat tidur, tarif layanan, penjamin, dan referensi ICD."
    >
        <div class="space-y-6">
            <ToastBanner :success="flashSuccess" :error="flashError" />

            <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
                <button
                    v-for="t in [['poli','Poliklinik'],['dokter','Dokter DPJP'],['ruangan','Ruangan & Bed'],['tarif','Tarif Layanan'],['referensi','Penjamin, Supplier & ICD'],['import','Impor ICD & KFA']]"
                    :key="t[0]"
                    type="button"
                    @click="activeTab = t[0]"
                    class="rounded-xl px-4 py-2 text-xs font-bold transition"
                    :class="activeTab === t[0] ? 'bg-teal-700 text-white shadow-2xs' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                >
                    {{ t[1] }}
                </button>
            </div>

            <!-- Poliklinik Tab -->
            <div v-if="activeTab === 'poli'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <form @submit.prevent="poliForm.post('/simrs/master-data/poliklinik', { onSuccess: () => poliForm.reset() })" class="hospital-card p-5 space-y-3.5 h-fit text-xs">
                    <h2 class="text-sm font-bold text-slate-900">Tambah Poliklinik</h2>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Kode Internal <span class="text-rose-600">*</span></label>
                        <input v-model="poliForm.code" type="text" placeholder="cth: SARAF" required class="hospital-input font-mono" />
                        <p v-if="poliForm.errors.code" class="text-[11px] text-rose-600">{{ poliForm.errors.code }}</p>
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Kode BPJS</label>
                        <input v-model="poliForm.bpjs_code" type="text" placeholder="cth: SAR" class="hospital-input font-mono" />
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Nama Poliklinik <span class="text-rose-600">*</span></label>
                        <input v-model="poliForm.name" type="text" placeholder="Poliklinik Saraf" required class="hospital-input" />
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Lokasi Ruangan</label>
                        <input v-model="poliForm.room_label" type="text" placeholder="Ruang 204" class="hospital-input" />
                    </div>
                    <button type="submit" :disabled="poliForm.processing" class="hospital-btn-primary w-full">Simpan Poliklinik</button>
                </form>
                <div class="lg:col-span-2 hospital-card overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Kode</th><th class="px-4 py-3 text-left">BPJS</th><th class="px-4 py-3 text-left">Nama</th><th class="px-4 py-3 text-left">Ruang</th><th class="px-4 py-3 text-right">Dokter</th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="p in polikliniks" :key="p.id"><td class="px-4 py-2.5 font-mono font-bold">{{ p.code }}</td><td class="px-4 py-2.5 font-mono">{{ p.bpjs_code || '-' }}</td><td class="px-4 py-2.5 font-semibold">{{ p.name }}</td><td class="px-4 py-2.5 text-slate-600">{{ p.room_label || '-' }}</td><td class="px-4 py-2.5 text-right tabular-nums">{{ p.doctors_count }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Dokter Tab -->
            <div v-if="activeTab === 'dokter'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <form @submit.prevent="docForm.post('/simrs/master-data/doctor', { onSuccess: () => docForm.reset('code','bpjs_dpjp_code','name','specialization') })" class="hospital-card p-5 space-y-3.5 h-fit text-xs">
                    <h2 class="text-sm font-bold text-slate-900">Tambah Dokter / DPJP</h2>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Poliklinik</label>
                        <select v-model="docForm.poliklinik_id" required class="hospital-input">
                            <option v-for="p in polikliniks" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Kode Dokter <span class="text-rose-600">*</span></label>
                        <input v-model="docForm.code" type="text" placeholder="cth: DR-SAR-01" required class="hospital-input font-mono" />
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Kode DPJP BPJS</label>
                        <input v-model="docForm.bpjs_dpjp_code" type="text" placeholder="Kode DPJP" class="hospital-input font-mono" />
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Nama Lengkap &amp; Gelar <span class="text-rose-600">*</span></label>
                        <input v-model="docForm.name" type="text" placeholder="dr. Nama Dokter, Sp.S" required class="hospital-input" />
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Tarif Konsultasi (Rp) <span class="text-rose-600">*</span></label>
                        <input v-model="docForm.consultation_fee" type="number" min="0" required class="hospital-input font-mono" />
                    </div>
                    <button type="submit" :disabled="docForm.processing" class="hospital-btn-primary w-full">Simpan Dokter</button>
                </form>
                <div class="lg:col-span-2 hospital-card overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Kode / DPJP</th><th class="px-4 py-3 text-left">Nama</th><th class="px-4 py-3 text-left">Poli</th><th class="px-4 py-3 text-left">Jadwal</th><th class="px-4 py-3 text-right">Tarif Konsul</th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="d in doctors" :key="d.id"><td class="px-4 py-2.5 font-mono">{{ d.code }} ({{ d.bpjs_dpjp_code || '-' }})</td><td class="px-4 py-2.5 font-semibold">{{ d.name }}</td><td class="px-4 py-2.5">{{ d.poliklinik?.name || '-' }}</td><td class="px-4 py-2.5 font-mono">{{ d.practice_schedule }}</td><td class="px-4 py-2.5 text-right font-mono">Rp {{ Number(d.consultation_fee).toLocaleString('id-ID') }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Ruangan & Bed Tab -->
            <div v-if="activeTab === 'ruangan'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <form @submit.prevent="roomForm.post('/simrs/master-data/room', { onSuccess: () => roomForm.reset('code','name','ward') })" class="hospital-card p-5 space-y-3.5 h-fit text-xs">
                    <h2 class="text-sm font-bold text-slate-900">Tambah Kamar Rawat Inap</h2>
                    <div class="space-y-1"><label class="block font-semibold text-slate-700">Kode Kamar</label><input v-model="roomForm.code" type="text" placeholder="cth: RM-K3-1" required class="hospital-input font-mono" /></div>
                    <div class="space-y-1"><label class="block font-semibold text-slate-700">Nama Kamar</label><input v-model="roomForm.name" type="text" placeholder="Kamar Kenanga 1" required class="hospital-input" /></div>
                    <div class="space-y-1"><label class="block font-semibold text-slate-700">Bangsal / Unit</label><input v-model="roomForm.ward" type="text" placeholder="Kenanga" required class="hospital-input" /></div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Kelas Perawatan</label>
                        <select v-model="roomForm.care_class" class="hospital-input">
                            <option value="VIP">VIP</option><option value="KELAS_1">Kelas 1</option><option value="KELAS_2">Kelas 2</option><option value="KELAS_3">Kelas 3</option><option value="ICU">ICU</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div class="space-y-1"><label class="block font-semibold text-slate-700">Tarif / Hari</label><input v-model="roomForm.daily_rate" type="number" min="0" required class="hospital-input font-mono" /></div>
                        <div class="space-y-1"><label class="block font-semibold text-slate-700">Jml Bed</label><input v-model="roomForm.bed_count" type="number" min="1" max="10" required class="hospital-input font-mono" /></div>
                    </div>
                    <button type="submit" :disabled="roomForm.processing" class="hospital-btn-primary w-full">Simpan Ruangan &amp; Bed</button>
                </form>
                <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div v-for="r in rooms" :key="r.id" class="hospital-card p-4 space-y-2">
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
                <form @submit.prevent="tariffForm.post('/simrs/master-data/tariff', { onSuccess: () => tariffForm.reset('code','name','icd9cm_code') })" class="hospital-card p-5 space-y-3.5 h-fit text-xs">
                    <h2 class="text-sm font-bold text-slate-900">Tambah Tarif Tindakan</h2>
                    <div class="space-y-1"><label class="block font-semibold text-slate-700">Kode Tarif</label><input v-model="tariffForm.code" type="text" required class="hospital-input font-mono" /></div>
                    <div class="space-y-1"><label class="block font-semibold text-slate-700">Nama Layanan</label><input v-model="tariffForm.name" type="text" required class="hospital-input" /></div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Kategori</label>
                        <select v-model="tariffForm.category" class="hospital-input">
                            <option value="ACTION">ACTION</option><option value="LAB">LAB</option><option value="RADIOLOGY">RADIOLOGY</option><option value="ADMIN">ADMIN</option><option value="DOCTOR">DOCTOR</option>
                        </select>
                    </div>
                    <div class="space-y-1"><label class="block font-semibold text-slate-700">Kode ICD-9-CM (Opsional)</label><input v-model="tariffForm.icd9cm_code" type="text" class="hospital-input font-mono" /></div>
                    <div class="space-y-1"><label class="block font-semibold text-slate-700">Tarif (Rp)</label><input v-model="tariffForm.price" type="number" min="0" required class="hospital-input font-mono" /></div>
                    <button type="submit" :disabled="tariffForm.processing" class="hospital-btn-primary w-full">Simpan Tarif</button>
                </form>
                <div class="lg:col-span-2 hospital-card overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-xs tabular-nums">
                            <thead class="bg-slate-50 font-bold text-slate-600 uppercase"><tr><th class="px-4 py-3 text-left">Kode</th><th class="px-4 py-3 text-left">Kategori</th><th class="px-4 py-3 text-left">Nama Layanan</th><th class="px-4 py-3 text-right">Tarif</th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="t in tariffs" :key="t.id"><td class="px-4 py-2.5 font-mono font-bold">{{ t.code }}</td><td class="px-4 py-2.5">{{ t.category }}</td><td class="px-4 py-2.5">{{ t.name }}</td><td class="px-4 py-2.5 text-right font-mono font-bold">Rp {{ Number(t.price).toLocaleString('id-ID') }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Referensi Tab -->
            <div v-if="activeTab === 'referensi'" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="hospital-card p-5 space-y-3">
                    <h2 class="text-sm font-bold text-slate-900">Penjamin &amp; Supplier</h2>
                    <div class="space-y-2 text-xs">
                        <div v-for="ins in insurers" :key="ins.id" class="flex justify-between rounded-lg bg-slate-50 px-3 py-2 border border-slate-100">
                            <span class="font-bold">{{ ins.name }}</span><span class="font-mono text-slate-600">{{ ins.code }} ({{ ins.type }})</span>
                        </div>
                        <hr class="border-slate-200" />
                        <div v-for="sup in suppliers" :key="sup.id" class="flex justify-between rounded-lg bg-slate-50 px-3 py-2 border border-slate-100">
                            <span class="font-semibold">{{ sup.name }}</span><span class="font-mono text-slate-600">{{ sup.phone }}</span>
                        </div>
                    </div>
                </div>
                <div class="hospital-card p-5 space-y-3">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-bold text-slate-900">Referensi Diagnosis &amp; Prosedur (ICD-10 / ICD-9-CM)</h2>
                        <span class="font-mono text-[11px] font-bold text-teal-800">{{ stats.icd10_count }} ICD-10 &bull; {{ stats.icd9cm_count }} ICD-9-CM</span>
                    </div>
                    <div class="max-h-72 overflow-y-auto divide-y divide-slate-100 text-xs">
                        <div v-for="i in icdCodes" :key="i.id" class="py-2 flex items-start justify-between gap-2">
                            <div><span class="font-mono font-bold text-teal-800">{{ i.code }}</span> <span class="text-[10px] text-slate-500">({{ i.system }})</span></div>
                            <div class="text-right text-slate-700">{{ i.description_id || i.description }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Impor Massal Tab -->
            <div v-if="activeTab === 'import'" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <form @submit.prevent="submitImport" class="lg:col-span-5 hospital-card p-6 space-y-4 text-xs h-fit">
                    <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2.5">Impor Massal Master RS (CSV / JSON)</h2>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Jenis Katalog</label>
                        <select v-model="importForm.type" class="hospital-input">
                            <option value="icd10">Diagnosis ICD-10 ({{ stats.icd10_count }} aktif)</option>
                            <option value="icd9cm">Prosedur ICD-9-CM ({{ stats.icd9cm_count }} aktif)</option>
                            <option value="kfa">Formularium Obat KFA ({{ stats.kfa_count }} ber-KFA)</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block font-semibold text-slate-700">Unggah Berkas (.csv atau .json, maks 5 MB) <span class="text-rose-600">*</span></label>
                        <input
                            type="file"
                            accept=".csv,.txt,.json"
                            required
                            @change="importForm.file = $event.target.files[0] || null"
                            class="block w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs"
                        />
                        <p v-if="importForm.errors.file" class="text-[11px] text-rose-600">{{ importForm.errors.file }}</p>
                    </div>
                    <button type="submit" :disabled="importForm.processing || !importForm.file" class="hospital-btn-primary w-full py-2.5">
                        {{ importForm.processing ? 'Mengimpor...' : 'Jalankan Impor &amp; Upsert Master' }}
                    </button>
                </form>

                <div class="lg:col-span-7 hospital-card p-6 space-y-4 text-xs">
                    <h3 class="text-sm font-bold text-slate-900">Panduan Kolom Berkas Impor</h3>
                    <div class="space-y-3">
                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5">
                            <div class="font-bold text-slate-900 mb-1">1. Format CSV ICD-10 / ICD-9-CM</div>
                            <pre class="font-mono text-[11px] text-slate-700 overflow-x-auto">code,description,description_id
A91,Dengue hemorrhagic fever,Demam Berdarah Dengue
J18.9,Pneumonia unspecified organism,Pneumonia</pre>
                        </div>
                        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5">
                            <div class="font-bold text-slate-900 mb-1">2. Format CSV Formularium Obat KFA</div>
                            <pre class="font-mono text-[11px] text-slate-700 overflow-x-auto">code,kfa_code,name,unit,cost_price,sell_price,min_stock,allergen_tags
OBT-CEF1000,93001006,Ceftriaxone 1 g Injeksi,VIAL,11000,25000,20,cephalosporin|betalaktam</pre>
                        </div>
                        <div class="text-slate-600">
                            Anda juga dapat menjalankan impor berskala besar (&gt;10.000 baris ICD-10 / KFA Kemkes) melalui CLI:
                            <code class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] text-teal-800">php artisan simrs:import-master icd10 path/to/icd10.csv</code>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
