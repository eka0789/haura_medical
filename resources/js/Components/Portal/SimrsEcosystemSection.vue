<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const activePillar = ref('klinis');

const pillars = [
    {
        id: 'klinis',
        label: 'Pelayanan Klinis & RME',
        title: 'Alur Klinis Terpadu dari Admisi hingga Pulang',
        description:
            'Seluruh unit pelayanan pasien saling terhubung dalam satu sistem rekam medis elektronik dengan tanda tangan digital SHA-256 dan deteksi keselamatan obat.',
        modules: [
            {
                name: 'Registrasi & IGD Triase',
                detail: 'Pendaftaran pasien rawat jalan, transfer poli, triase gawat darurat zona merah/kuning/hijau, serta registrasi cepat pasien darurat.',
            },
            {
                name: 'Rekam Medis Elektronik (RME)',
                detail: 'Catatan SOAP terstruktur, kode diagnosa ICD-10 & tindakan ICD-9-CM, penguncian dokumen TTE SHA-256, dan addendum resmi.',
            },
            {
                name: 'Rawat Inap, CPPT & e-MAR',
                detail: 'Admisi bangsal, mutasi bed antar kelas, catatan perkembangan pasien terintegrasi (CPPT), verifikasi DPJP, dan e-MAR pemberian obat.',
            },
            {
                name: 'Lab, Radiologi (LIS/RIS) & Farmasi FEFO',
                detail: 'Order pemeriksaan penunjang, verifikasi hasil lab/radiologi, stok obat multi-gudang berbasis FEFO, deteksi alergi/LASA, dan resep elektronik.',
            },
            {
                name: 'Bedah Sentral (IBS) & Kebidanan (VK/PONEK)',
                detail: 'Penjadwalan operasi, WHO Surgical Safety Checklist, catatan persalinan maternal, serta pelaporan unit khusus HD, Rehab, BDRS, Gizi & CSSD.',
            },
            {
                name: 'Asesmen EWS & Mutu STARKES',
                detail: 'Pemantauan skor Early Warning System (EWS/ICU), penerbitan dokumen medis resmi, serta pelaporan indikator mutu dan insiden keselamatan pasien.',
            },
        ],
    },
    {
        id: 'keuangan',
        label: 'Keuangan, Casemix & SIRS',
        title: 'Tata Kelola Billing, Klaim JKN & Akuntansi RS',
        description:
            'Otomatisasi penagihan tindakan, klaim INA-CBGs / iDRG, jurnal akuntansi double-entry, dan pelaporan rumah sakit nasional tanpa input berulang.',
        modules: [
            {
                name: 'Kasir & Billing Terintegrasi',
                detail: 'Tagihan otomatis dari registrasi, penunjang, kamar harian rawat inap, resep farmasi, diskon terkontrol, serta mekanisme void/refund teraudit.',
            },
            {
                name: 'Akuntansi Double-Entry & Tutup Buku',
                detail: 'Jurnal umum otomatis, pembalikan jurnal (reverse), bagan akun standar RS, neraca keuangan, dan penguncian periode fiskal bulanan.',
            },
            {
                name: 'Casemix INA-CBGs & iDRG',
                detail: 'Grouping klaim kunjungan berdasarkan diagnosa & prosedur, kontrol alur transisi status klaim, serta verifikasi kelengkapan berkas.',
            },
            {
                name: 'Laporan SIRS Online (RL 1–5)',
                detail: 'Kalkulasi indikator kinerja pelayanan RS (BOR, ALOS, TOI, BTO) dan rekapitulasi pelaporan SIRS dari data transaksi klinis nyata.',
            },
        ],
    },
    {
        id: 'ai',
        label: 'AI Clinical & Copilot',
        title: 'Pendamping Klinis & Manajemen Patuh UU PDP',
        description:
            'Gerbang AI dengan de-identifikasi data pribadi pasien (UU PDP) untuk membantu efisiensi dokumentasi dokter dan analisis eksekutif rumah sakit.',
        modules: [
            {
                name: 'Draft SOAP & Resume Pulang',
                detail: 'Menyusun draf terstruktur SOAP klinis dan ringkasan pasien pulang untuk ditinjau serta disetujui langsung oleh DPJP.',
            },
            {
                name: 'CDSS Keselamatan Obat & Triase EWS',
                detail: 'Membantu skrining interaksi obat, alergi, serta memberi panduan kewaspadaan dini berdasarkan parameter tanda vital EWS.',
            },
            {
                name: 'Audit Casemix & Forecasting',
                detail: 'Meninjau kelengkapan koding klaim sebelum pengajuan serta memproyeksikan kebutuhan operasional dan stok farmasi.',
            },
            {
                name: 'Executive Copilot Manajemen',
                detail: 'Ringkasan performa kunjungan, okupansi bed, dan tren pendapatan untuk direksi rumah sakit dengan pencatatan keputusan AI.',
            },
        ],
    },
    {
        id: 'bridging',
        label: 'Bridging BPJS & SATUSEHAT',
        title: 'Infrastruktur Interoperabilitas Nasional Siap Pakai',
        description:
            'Otomatisasi tanda tangan HMAC-SHA256, dekripsi AES-256-CBC, dekompresi LZ-string BPJS, manajemen OAuth2 SATUSEHAT FHIR R4, dan 209 simulator uji coba.',
        modules: [
            {
                name: 'BPJS VClaim v3.0 & Aplicares',
                detail: 'Verifikasi peserta, penerbitan & update SEP, rujukan FKTP/antar RS, Surat Kontrol, SPRI, serta sinkronisasi kapasitas tempat tidur Aplicares.',
            },
            {
                name: 'BPJS Antrean Online (Antrol) & i-Care',
                detail: 'Sinkronisasi jadwal dokter, pemantauan antrean poliklinik, pengiriman otomatis Task ID 1–7, dan akses riwayat pelayanan i-Care JKN.',
            },
            {
                name: 'Kemenkes SATUSEHAT FHIR R4',
                detail: 'Pengiriman Encounter, Condition, Observation, Procedure, ServiceRequest, Medication, DiagnosticReport, Immunization, hingga Invoice & Claim.',
            },
            {
                name: 'Web Studio 209 Item & Koleksi Postman',
                detail: 'Simulator Web UI untuk 209 item katalog BPJS, auto-mock mode untuk latihan sebelum UAT, dan koleksi Postman 30 request siap pakai.',
            },
        ],
    },
];

const currentPillar = computed(() => pillars.find((p) => p.id === activePillar.value) || pillars[0]);

const complianceItems = [
    'Enkripsi PHI sesuai UU PDP',
    'Isolasi RBAC Per Peran Staf',
    'Audit Trail Perubahan Permanen',
    'Rekam Medis Elektronik PMK 24/2022',
];
</script>

<template>
    <section id="ekosistem" class="scroll-mt-16 border-b border-slate-200 bg-white py-20 lg:py-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between portal-reveal">
                <div class="max-w-2xl">
                    <h2 class="text-3xl font-bold tracking-[-0.025em] text-slate-950 text-balance sm:text-4xl">
                        Ekosistem SIMRS Terintegrasi di Balik Layanan Rumah Sakit
                    </h2>
                    <p class="mt-3 text-base leading-relaxed text-slate-600">
                        Setiap layanan pasien di halaman depan terhubung langsung dengan modul operasional klinis, keuangan, AI Copilot, serta bridging BPJS Kesehatan dan SATUSEHAT.
                    </p>
                </div>

                <div class="flex flex-wrap gap-2.5">
                    <Link
                        href="/login"
                        class="inline-flex min-h-11 items-center justify-center rounded-xl bg-teal-800 px-5 text-xs font-bold text-white hover:bg-teal-900 transition-colors"
                    >
                        Masuk Portal Staf / Demo
                    </Link>
                    <Link
                        href="/register"
                        class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-4 text-xs font-bold text-slate-800 hover:bg-slate-50 transition-colors"
                    >
                        Daftar Klien API
                    </Link>
                    <a
                        href="/downloads/postman-collection"
                        class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-slate-50 px-4 text-xs font-bold text-slate-700 hover:bg-slate-100 transition-colors"
                    >
                        Koleksi Postman
                    </a>
                </div>
            </div>

            <!-- Interactive Pillar Switcher -->
            <div class="mt-10 flex items-center gap-2 overflow-x-auto pb-2" role="tablist" aria-label="Pilar sistem SIMRS">
                <button
                    v-for="pillar in pillars"
                    :key="pillar.id"
                    type="button"
                    role="tab"
                    :aria-selected="activePillar === pillar.id"
                    class="min-h-11 shrink-0 rounded-xl border px-4 text-xs font-bold transition-colors"
                    :class="activePillar === pillar.id ? 'border-teal-800 bg-teal-800 text-white' : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100'"
                    @click="activePillar = pillar.id"
                >
                    {{ pillar.label }}
                </button>
            </div>

            <!-- Active Pillar Content -->
            <div class="mt-6 rounded-2xl border border-slate-200 bg-slate-50 p-6 sm:p-8">
                <div class="max-w-3xl">
                    <h3 class="text-xl font-bold tracking-tight text-slate-950 sm:text-2xl">{{ currentPillar.title }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ currentPillar.description }}</p>
                </div>

                <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <article
                        v-for="mod in currentPillar.modules"
                        :key="mod.name"
                        class="portal-card bg-white p-5"
                    >
                        <h4 class="text-sm font-bold text-slate-950">{{ mod.name }}</h4>
                        <p class="mt-2 text-xs leading-relaxed text-slate-600">{{ mod.detail }}</p>
                    </article>
                </div>
            </div>

            <!-- Quiet Security & Compliance Strip -->
            <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div
                    v-for="item in complianceItems"
                    :key="item"
                    class="flex items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs font-semibold text-slate-700"
                >
                    <svg class="h-4 w-4 shrink-0 text-teal-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                    </svg>
                    <span>{{ item }}</span>
                </div>
            </div>
        </div>
    </section>
</template>
