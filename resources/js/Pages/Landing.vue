<script setup>
import ApmKioskShowcase from '@/Components/Portal/ApmKioskShowcase.vue';
import BedAvailabilitySection from '@/Components/Portal/BedAvailabilitySection.vue';
import DoctorScheduleSection from '@/Components/Portal/DoctorScheduleSection.vue';
import PortalNavbar from '@/Components/Portal/PortalNavbar.vue';
import ServiceDetailModal from '@/Components/Portal/ServiceDetailModal.vue';
import SimrsEcosystemSection from '@/Components/Portal/SimrsEcosystemSection.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    user: {
        type: Object,
        default: null,
    },
    currentVersion: {
        type: String,
        default: '',
    },
    releaseName: {
        type: String,
        default: '',
    },
    releases: {
        type: Array,
        default: () => [],
    },
    portal: {
        type: Object,
        default: () => ({
            polikliniks: [],
            doctors: [],
            bed_classes: [],
            bed_summary: { total: 0, available: 0, occupied: 0, occupancy_pct: 0 },
            insurers: [],
            queue_summary: { today_total: 0, today_waiting: 0, today_active: 0, today_done: 0 },
            stats: { polikliniks_count: 0, doctors_count: 0, beds_available: 0, beds_total: 0, insurers_count: 0 },
        }),
    },
});

const page = usePage();
const appName = computed(() => page.props.app_name || 'HAURA MEDICAL');
const settings = computed(() => page.props.site_settings ?? {});

const telegramHandle = computed(() => (settings.value.telegram_contact || 'FauziRahman95').replace('@', ''));
const telegramSupportUrl = computed(() =>
    `https://t.me/${telegramHandle.value}?text=${encodeURIComponent(`Halo, saya ingin konsultasi terkait layanan rumah sakit dan implementasi ${appName.value}.`)}`
);

const activeServiceCategory = ref('all');
const selectedService = ref(null);
const openFaqIndex = ref(0);
const showReleaseModal = ref(false);
const portalRootRef = ref(null);
const heroImageUrl = '/images/portal/hero-hospital.png';

const serviceCategories = [
    { id: 'all', label: 'Semua Layanan' },
    { id: 'rajal', label: 'Gawat Darurat & Rawat Jalan' },
    { id: 'ranap', label: 'Rawat Inap & Bedah' },
    { id: 'penunjang', label: 'Penunjang & Unit Khusus' },
];

const hospitalServices = [
    {
        id: 'poli-spesialis',
        category: 'rajal',
        categoryLabel: 'Rawat Jalan Terpadu',
        title: 'Poliklinik Spesialis & Konsultasi Dokter',
        summary: 'Layanan konsultasi dokter spesialis Penyakit Dalam, Anak, Bedah Umum, Kandungan, Mata, dan Gigi dengan rekam medis elektronik (RME) terintegrasi.',
        image: '/images/portal/service-clinical.png',
        hours: 'Senin–Sabtu · Sesuai Jadwal DPJP',
        simrsModule: 'Registrasi, RME SOAP (TTE) & Antrean Poli',
        features: [
            'Check-in mandiri via APM Kiosk & Mobile JKN',
            'Panggil antrean suara otomatis di Display TV',
            'Riwayat klinis & resep elektronik langsung ke Farmasi',
            'Integrasi surat kontrol & rujukan VClaim BPJS',
        ],
        ctaLabel: 'Daftar Poliklinik via APM',
        ctaHref: '/apm',
    },
    {
        id: 'penunjang-diagnostik',
        category: 'penunjang',
        categoryLabel: 'Penunjang Diagnostik',
        title: 'Laboratorium Klinik & Radiologi Digital (LIS/RIS)',
        summary: 'Pemeriksaan patologi klinik, hematologi, kimia darah, rontgen thorax, USG abdomen, hingga CT Scan dengan pelaporan hasil terverifikasi langsung ke RME dokter.',
        image: '/images/portal/service-diagnostics.png',
        hours: 'Layanan 24 Jam (Cito IGD & Rawat Inap)',
        simrsModule: 'Order Penunjang LIS/RIS & Verifikasi Hasil',
        features: [
            'Order pemeriksaan langsung dari ruang poli atau IGD',
            'Verifikasi hasil laboratorium & radiologi bertingkat',
            'Integrasi kode tindakan & tarif standar RS',
            'Sinkronisasi hasil klinis ke DiagnosticReport SATUSEHAT',
        ],
        ctaLabel: 'Lihat Jadwal Poli Penunjang',
        ctaHref: '#jadwal-dokter',
    },
    {
        id: 'rawat-inap',
        category: 'ranap',
        categoryLabel: 'Perawatan Inap',
        title: 'Rawat Inap Nyaman, ICU & Pemantauan EWS',
        summary: 'Kamar perawatan VIP, Kelas I, Kelas II, hingga Ruang ICU Sentral dengan pemantauan tanda vital Early Warning System (EWS), CPPT DPJP, dan e-MAR keperawatan.',
        image: '/images/portal/service-inpatient.png',
        hours: 'Perawatan & Kunjungan 24 Jam',
        simrsModule: 'Rawat Inap, Mutasi Bed, CPPT & e-MAR',
        features: [
            'Pantau ketersediaan kamar & bed secara real-time',
            'Catatan perkembangan pasien terintegrasi (CPPT)',
            'Pemberian obat terjadwal (e-MAR) terhubung Farmasi',
            'Sinkronisasi kapasitas tempat tidur ke Aplicares BPJS',
        ],
        ctaLabel: 'Cek Ketersediaan Bed',
        ctaHref: '#ketersediaan-bed',
    },
    {
        id: 'igd-24',
        category: 'rajal',
        categoryLabel: 'Gawat Darurat',
        title: 'Instalasi Gawat Darurat (IGD) 24 Jam',
        summary: 'Penanganan kegawatdaruratan medis cepat dengan sistem triase zona merah, kuning, dan hijau serta akses langsung ke laboratorium cito, radiologi, dan ruang operasi.',
        hours: 'Siaga 24 Jam / 7 Hari',
        simrsModule: 'IGD Triase Cepat & RME Kegawatdaruratan',
        features: [
            'Registrasi gawat darurat cepat tanpa menunda tindakan',
            'Penilaian triase terstruktur dan pemantauan skor EWS',
            'Bridging SEP IGD & transfer langsung ke Rawat Inap/ICU',
            'Siaga dokter jaga dan perawat terlatih 24 jam',
        ],
        ctaLabel: 'Pantau Antrean Layanan',
        ctaHref: '/display/antrean',
    },
    {
        id: 'bedah-kebidanan',
        category: 'ranap',
        categoryLabel: 'Tindakan & Maternitas',
        title: 'Bedah Sentral (IBS) & Kebidanan (VK/PONEK)',
        summary: 'Pelayanan tindakan bedah terencana maupun emergensi dengan WHO Surgical Safety Checklist serta kamar bersalin (VK/PONEK) untuk keselamatan ibu dan bayi.',
        hours: 'Operasi Terjadwal & Emergensi 24 Jam',
        simrsModule: 'Modul Bedah IBS & Kebidanan VK/PONEK',
        features: [
            'Penjadwalan kamar operasi dan tim bedah terkoordinasi',
            'Penerapan WHO Surgical Safety Checklist digital',
            'Pencatatan persalinan & pemantauan ibu-bayi PONEK',
            'Terhubung otomatis dengan billing dan farmasi IBS',
        ],
        ctaLabel: 'Lihat Jadwal Dokter Spesialis',
        ctaHref: '#jadwal-dokter',
    },
    {
        id: 'farmasi-unit-khusus',
        category: 'penunjang',
        categoryLabel: 'Farmasi & Unit Khusus',
        title: 'Instalasi Farmasi FEFO, Hemodialisa & Rehab Medik',
        summary: 'Pelayanan resep obat dengan kendali batch kadaluarsa (FEFO), skrining alergi & obat LASA, dilengkapi layanan Hemodialisa, Fisioterapi, Bank Darah (BDRS), dan Gizi.',
        hours: 'Farmasi 24 Jam · Unit Khusus Sesuai Jadwal',
        simrsModule: 'Farmasi FEFO, Unit Khusus & Mutu STARKES',
        features: [
            'Resep elektronik langsung dari poli dan rawat inap',
            'Peringatan otomatis alergi obat dan obat high-alert',
            'Layanan Hemodialisa, Rehabilitasi Medik & BDRS',
            'Pengawasan mutu klinis sesuai standar STARKES',
        ],
        ctaLabel: 'Masuk Portal Staf RS',
        ctaHref: '/login',
    },
];

const featuredServices = computed(() => {
    if (activeServiceCategory.value === 'all') return hospitalServices;
    return hospitalServices.filter((item) => item.category === activeServiceCategory.value);
});

const illustratedServices = computed(() => featuredServices.value.filter((item) => Boolean(item.image)));
const compactServices = computed(() => featuredServices.value.filter((item) => !item.image));

const portalFaqs = [
    {
        q: 'Bagaimana cara mendaftar atau check-in antrean poliklinik di rumah sakit?',
        a: 'Pasien yang sudah mendaftar lewat Mobile JKN dapat langsung memindai atau memasukkan kode booking pada Anjungan Pendaftaran Mandiri (APM) di lobi. Pasien datang langsung (BPJS, Umum, atau Asuransi) juga dapat mendaftar mandiri melalui layar APM atau loket admisi.',
    },
    {
        q: 'Apakah rumah sakit melayani pasien BPJS Kesehatan dan asuransi swasta?',
        a: 'Ya. Sistem rumah sakit terhubung langsung dengan BPJS Kesehatan (VClaim SEP, Rujukan FKTP, Surat Kontrol, dan Antrean Online) serta mendukung pasien umum/tunai dan penjaminan asuransi swasta/perusahaan.',
    },
    {
        q: 'Apakah informasi ketersediaan kamar rawat inap di halaman ini diperbarui real-time?',
        a: 'Ya. Angka ketersediaan kamar dan tempat tidur pada bagian Rawat Inap diambil langsung dari modul Rawat Inap & Manajemen Bed SIMRS sehingga mencerminkan kondisi kamar kosong, terisi, dan proses pembersihan terkini.',
    },
    {
        q: 'Bagaimana keamanan data rekam medis pasien dijaga?',
        a: 'Seluruh data klinis dan identitas pasien disimpan di server lokal rumah sakit dengan enkripsi PHI sesuai UU Pelindungan Data Pribadi (UU PDP), pembatasan akses berbasis peran (RBAC), tanda tangan elektronik RME, serta audit trail permanen.',
    },
    {
        q: 'Apakah portal ini terhubung dengan SATUSEHAT Kemenkes dan bridging BPJS?',
        a: 'Ya. Modul klinis SIMRS terintegrasi dengan Kemenkes SATUSEHAT FHIR R4 (Encounter, Condition, Observation, Procedure, dan lainnya) serta layanan bridging BPJS Kesehatan VClaim, Antrean RS, dan Aplicares.',
    },
];

const toggleFaq = (idx) => {
    openFaqIndex.value = openFaqIndex.value === idx ? -1 : idx;
};

const handleReleaseEscape = (e) => {
    if (e.key === 'Escape' && showReleaseModal.value) {
        showReleaseModal.value = false;
    }
};

watch(showReleaseModal, (open) => {
    if (typeof document === 'undefined' || typeof window === 'undefined') return;
    if (open) {
        document.body.style.overflow = 'hidden';
        window.addEventListener('keydown', handleReleaseEscape);
    } else {
        document.body.style.overflow = '';
        window.removeEventListener('keydown', handleReleaseEscape);
    }
});

let revealObserver = null;

onMounted(() => {
    if (typeof window === 'undefined' || !('IntersectionObserver' in window)) {
        return;
    }

    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (prefersReducedMotion) {
        return;
    }

    const targets = document.querySelectorAll('.portal-reveal');
    if (targets.length === 0) return;

    portalRootRef.value?.classList.add('js-reveal-ready');

    revealObserver = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    revealObserver?.unobserve(entry.target);
                }
            });
        },
        { threshold: 0.12, rootMargin: '0px 0px -30px 0px' }
    );

    targets.forEach((el) => revealObserver?.observe(el));
});

onBeforeUnmount(() => {
    revealObserver?.disconnect();
    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
    }
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', handleReleaseEscape);
    }
});
</script>

<template>
    <Head :title="`${appName} — Portal Layanan Rumah Sakit &amp; SIMRS Terpadu`" />

    <div ref="portalRootRef" class="min-h-screen bg-[var(--app-canvas)] text-slate-900 font-sans antialiased">
        <PortalNavbar :app-name="appName" :user="user" />

        <main>
            <!-- Hero Section -->
            <section class="border-b border-slate-200 bg-white py-12 lg:py-20">
                <div class="mx-auto grid max-w-7xl items-center gap-12 px-4 sm:px-6 lg:grid-cols-[1.02fr_0.98fr] lg:gap-14 lg:px-8">
                    <div class="min-w-0">
                        <h1 class="text-4xl font-bold leading-[1.08] tracking-[-0.03em] text-slate-950 text-balance sm:text-5xl lg:text-[3.35rem]">
                            Pelayanan rumah sakit terpadu dengan sistem klinis digital yang sigap.
                        </h1>
                        <p class="mt-5 max-w-[58ch] text-base leading-relaxed text-slate-600 sm:text-lg">
                            Akses cepat informasi poliklinik spesialis, jadwal praktik dokter, ketersediaan kamar rawat inap real-time, hingga pendaftaran mandiri pasien (APM) yang terhubung ke BPJS Kesehatan dan SATUSEHAT.
                        </p>

                        <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                            <Link
                                href="/apm"
                                class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-teal-800 px-6 text-sm font-bold text-white hover:bg-teal-900 active:scale-[0.985] transition-all"
                            >
                                Pendaftaran Mandiri (APM)
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                </svg>
                            </Link>
                            <Link
                                href="/booking"
                                class="inline-flex min-h-12 items-center justify-center rounded-xl border border-teal-700 bg-teal-50 px-5 text-sm font-bold text-teal-900 hover:bg-teal-100 transition-colors"
                            >
                                Booking Online
                            </Link>
                            <a
                                href="#jadwal-dokter"
                                class="inline-flex min-h-12 items-center justify-center rounded-xl border border-slate-300 bg-white px-6 text-sm font-bold text-slate-800 hover:bg-slate-50 active:bg-slate-100 transition-colors"
                            >
                                Cek Jadwal Dokter
                            </a>
                            <Link
                                href="/display/antrean"
                                class="inline-flex min-h-11 items-center justify-center px-2 text-sm font-bold text-teal-800 underline decoration-teal-300 underline-offset-4 hover:decoration-teal-800 transition-colors"
                            >
                                Pantau Display Antrean
                            </Link>
                        </div>

                        <!-- Live Hospital Metrics Strip (Real DB Counts) -->
                        <dl class="mt-10 grid grid-cols-2 gap-4 border-t border-slate-200 pt-7 sm:grid-cols-4 tabular-nums">
                            <div>
                                <dt class="text-xs font-medium text-slate-500">Poliklinik Aktif</dt>
                                <dd class="mt-1 text-2xl font-extrabold tracking-tight text-slate-950">
                                    {{ portal.stats.polikliniks_count }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium text-slate-500">Dokter Terdaftar</dt>
                                <dd class="mt-1 text-2xl font-extrabold tracking-tight text-slate-950">
                                    {{ portal.stats.doctors_count }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium text-slate-500">Bed Ranap Tersedia</dt>
                                <dd class="mt-1 text-2xl font-extrabold tracking-tight text-teal-800">
                                    {{ portal.stats.beds_available }}
                                    <span v-if="portal.stats.beds_total > 0" class="text-sm font-semibold text-slate-400">
                                        /{{ portal.stats.beds_total }}
                                    </span>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium text-slate-500">Layanan Darurat</dt>
                                <dd class="mt-1 text-lg font-extrabold tracking-tight text-rose-700 sm:text-xl">
                                    IGD 24 Jam
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Framed Hero Hospital Photograph + Quick Portal Dock -->
                    <div class="min-w-0">
                        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 shadow-[0_24px_50px_-24px_rgba(15,23,42,0.28)]">
                            <img
                                :src="heroImageUrl"
                                :alt="`Lobi utama dan area penerimaan pasien ${appName}`"
                                width="1344"
                                height="756"
                                fetchpriority="high"
                                class="aspect-[16/10] w-full object-cover"
                            />
                        </div>

                        <div class="mt-4 grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                            <Link
                                href="/apm"
                                class="portal-card portal-card-interactive flex items-center justify-between px-4 py-3 text-xs"
                            >
                                <div>
                                    <span class="block font-bold text-slate-950">Kios APM Pasien</span>
                                    <span class="text-slate-500">Check-in &amp; daftar</span>
                                </div>
                                <svg class="h-4 w-4 text-teal-700 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                </svg>
                            </Link>

                            <Link
                                href="/display/antrean"
                                class="portal-card portal-card-interactive flex items-center justify-between px-4 py-3 text-xs"
                            >
                                <div>
                                    <span class="block font-bold text-slate-950">Display Antrean</span>
                                    <span class="text-slate-500">Layar TV ruang tunggu</span>
                                </div>
                                <svg class="h-4 w-4 text-teal-700 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                </svg>
                            </Link>

                            <Link
                                :href="user ? (user.portal_url || '/simrs/dashboard') : '/login'"
                                class="portal-card portal-card-interactive flex items-center justify-between px-4 py-3 text-xs"
                            >
                                <div>
                                    <span class="block font-bold text-slate-950">Portal Staf SIMRS</span>
                                    <span class="text-slate-500">RME, Farmasi &amp; Billing</span>
                                </div>
                                <svg class="h-4 w-4 text-teal-700 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                </svg>
                            </Link>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Layanan Rumah Sakit Section -->
            <section id="layanan" class="scroll-mt-16 border-b border-slate-200 bg-slate-50 py-20 lg:py-24">
                <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between portal-reveal">
                        <div class="max-w-2xl">
                            <h2 class="text-3xl font-bold tracking-[-0.025em] text-slate-950 text-balance sm:text-4xl">
                                Layanan Kesehatan &amp; Unit Pelayanan Rumah Sakit
                            </h2>
                            <p class="mt-3 text-base leading-relaxed text-slate-600">
                                Pelayanan klinis menyeluruh mulai dari gawat darurat, poliklinik rawat jalan, kamar bedah dan kebidanan, hingga penunjang diagnostik modern. Klik layanan untuk melihat detail fasilitas.
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 pb-1 shrink-0" role="tablist" aria-label="Kategori layanan rumah sakit">
                            <button
                                v-for="cat in serviceCategories"
                                :key="cat.id"
                                type="button"
                                role="tab"
                                :aria-selected="activeServiceCategory === cat.id"
                                class="min-h-10 shrink-0 rounded-xl border px-3.5 text-xs font-bold transition-colors"
                                :class="activeServiceCategory === cat.id ? 'border-teal-800 bg-teal-800 text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-100'"
                                @click="activeServiceCategory = cat.id"
                            >
                                {{ cat.label }}
                            </button>
                        </div>
                    </div>

                    <!-- Flagship Illustrated Services -->
                    <div v-if="illustratedServices.length > 0" class="mt-10 grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                        <article
                            v-for="svc in illustratedServices"
                            :key="svc.id"
                            class="group portal-card portal-card-interactive overflow-hidden flex flex-col justify-between bg-white"
                        >
                            <div>
                                <div class="aspect-[4/3] w-full overflow-hidden bg-slate-100">
                                    <img
                                        :src="svc.image"
                                        :alt="svc.title"
                                        width="1152"
                                        height="864"
                                        loading="lazy"
                                        class="portal-img-zoom h-full w-full object-cover"
                                    />
                                </div>
                                <div class="p-6">
                                    <span class="text-xs font-bold uppercase tracking-wider text-teal-800">
                                        {{ svc.categoryLabel }}
                                    </span>
                                    <h3 class="mt-1.5 text-lg font-bold tracking-tight text-slate-950">
                                        {{ svc.title }}
                                    </h3>
                                    <p class="mt-2 text-sm leading-relaxed text-slate-600">
                                        {{ svc.summary }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center justify-between border-t border-slate-100 px-6 py-4 text-xs">
                                <span class="font-medium text-slate-500 tabular-nums">{{ svc.hours }}</span>
                                <button
                                    type="button"
                                    class="inline-flex min-h-9 items-center gap-1 font-bold text-teal-800 hover:text-teal-950 transition-colors"
                                    @click="selectedService = svc"
                                >
                                    Detail Layanan
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                    </svg>
                                </button>
                            </div>
                        </article>
                    </div>

                    <!-- Supporting Specialized Clinical Units -->
                    <div v-if="compactServices.length > 0" class="mt-6 grid gap-5 md:grid-cols-3">
                        <article
                            v-for="svc in compactServices"
                            :key="svc.id"
                            class="portal-card portal-card-interactive flex flex-col justify-between bg-white p-6"
                        >
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <span
                                        class="text-xs font-bold uppercase tracking-wider"
                                        :class="svc.id === 'igd-24' ? 'text-rose-700' : 'text-teal-800'"
                                    >
                                        {{ svc.categoryLabel }}
                                    </span>
                                    <span class="text-[11px] font-semibold text-slate-500 tabular-nums">{{ svc.hours }}</span>
                                </div>
                                <h3 class="mt-2 text-base font-bold text-slate-950">{{ svc.title }}</h3>
                                <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ svc.summary }}</p>
                            </div>

                            <div class="mt-5 flex items-center justify-between border-t border-slate-100 pt-4 text-xs">
                                <span class="text-slate-500 truncate">{{ svc.simrsModule }}</span>
                                <button
                                    type="button"
                                    class="inline-flex min-h-9 shrink-0 items-center gap-1 font-bold text-teal-800 hover:text-teal-950 transition-colors"
                                    @click="selectedService = svc"
                                >
                                    Detail
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                    </svg>
                                </button>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <!-- Live Poliklinik & Doctor Schedule Section -->
            <DoctorScheduleSection
                :polikliniks="portal.polikliniks"
                :doctors="portal.doctors"
            />

            <!-- Live Inpatient Bed Availability & Insurers Section -->
            <BedAvailabilitySection
                :bed-summary="portal.bed_summary"
                :bed-classes="portal.bed_classes"
                :insurers="portal.insurers"
            />

            <!-- Self-Service APM Kiosk & Queue Showcase -->
            <ApmKioskShowcase :queue-summary="portal.queue_summary" />

            <!-- Full Built SIMRS + Bridging Ecosystem Section -->
            <SimrsEcosystemSection />

            <!-- FAQ Accordion -->
            <section id="faq" class="scroll-mt-16 border-b border-slate-200 bg-slate-50 py-20 lg:py-24">
                <div class="mx-auto grid max-w-7xl gap-10 px-4 sm:px-6 lg:grid-cols-[0.75fr_1.25fr] lg:gap-16 lg:px-8">
                    <div class="portal-reveal">
                        <h2 class="text-3xl font-bold tracking-[-0.025em] text-slate-950 text-balance sm:text-4xl">
                            Pertanyaan yang sering diajukan
                        </h2>
                        <p class="mt-4 text-base leading-relaxed text-slate-600">
                            Informasi praktis bagi pasien, keluarga, maupun tim operasional rumah sakit mengenai alur pelayanan dan sistem digital kami.
                        </p>
                    </div>

                    <div class="divide-y divide-slate-200 rounded-2xl border border-slate-200 bg-white">
                        <div v-for="(item, idx) in portalFaqs" :key="item.q" class="px-6 py-5">
                            <button
                                type="button"
                                class="flex w-full min-h-11 items-center justify-between gap-4 text-left"
                                :aria-expanded="openFaqIndex === idx"
                                :aria-controls="`faq-panel-${idx}`"
                                @click="toggleFaq(idx)"
                            >
                                <span class="text-base font-bold text-slate-950">{{ item.q }}</span>
                                <svg
                                    class="h-5 w-5 shrink-0 text-slate-500 transition-transform duration-200"
                                    :class="openFaqIndex === idx ? 'rotate-180 text-teal-800' : ''"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    aria-hidden="true"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>
                            <div :id="`faq-panel-${idx}`" class="accordion-grid" :data-open="openFaqIndex === idx">
                                <div class="accordion-inner">
                                    <p class="pt-3 text-sm leading-relaxed text-slate-600">
                                        {{ item.a }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <!-- Footer -->
        <footer class="bg-white py-12 lg:py-14">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="grid gap-10 md:grid-cols-[1.3fr_1fr_1fr]">
                    <div>
                        <div class="flex items-center gap-3">
                            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-teal-800 text-white shrink-0">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
                                </svg>
                            </span>
                            <div>
                                <p class="text-sm font-bold text-slate-950">{{ appName }}</p>
                                <p class="text-xs text-slate-500">Portal Layanan Rumah Sakit &amp; SIMRS Terpadu</p>
                            </div>
                        </div>
                        <p class="mt-4 max-w-md text-sm leading-relaxed text-slate-600">
                            Menghubungkan layanan pasien di garis depan dengan rekam medis elektronik, penunjang, farmasi, akuntansi, serta bridging BPJS Kesehatan dan SATUSEHAT.
                        </p>
                        <button
                            v-if="currentVersion"
                            type="button"
                            class="mt-4 inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 transition-colors"
                            @click="showReleaseModal = true"
                        >
                            <span class="tabular-nums font-bold text-teal-800">{{ currentVersion }}</span>
                            <span>Catatan Rilis Sistem</span>
                        </button>
                    </div>

                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Layanan Pasien</h3>
                        <ul class="mt-3 space-y-2.5 text-sm font-medium text-slate-700">
                            <li><a href="#layanan" class="hover:text-teal-800 transition-colors">Unit Pelayanan RS</a></li>
                            <li><a href="#jadwal-dokter" class="hover:text-teal-800 transition-colors">Jadwal Praktik Dokter</a></li>
                            <li><a href="#ketersediaan-bed" class="hover:text-teal-800 transition-colors">Ketersediaan Kamar Rawat Inap</a></li>
                            <li><Link href="/booking" class="hover:text-teal-800 transition-colors">Booking Poliklinik Online</Link></li>
                            <li><Link href="/apm" class="hover:text-teal-800 transition-colors">Anjungan Mandiri (APM)</Link></li>
                            <li><Link href="/display/antrean" class="hover:text-teal-800 transition-colors">Display TV Antrean Poli</Link></li>
                        </ul>
                    </div>

                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Portal Staf &amp; Integrasi</h3>
                        <ul class="mt-3 space-y-2.5 text-sm font-medium text-slate-700">
                            <li><Link href="/login" class="hover:text-teal-800 transition-colors">Masuk Portal Staf / Demo</Link></li>
                            <li><Link href="/register" class="hover:text-teal-800 transition-colors">Pendaftaran Klien API</Link></li>
                            <li><a href="/downloads/postman-collection" class="hover:text-teal-800 transition-colors">Koleksi Postman</a></li>
                            <li>
                                <a
                                    :href="telegramSupportUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="hover:text-teal-800 transition-colors"
                                >
                                    Dukungan Implementasi (@{{ telegramHandle }})
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="mt-10 flex flex-col gap-2 border-t border-slate-200 pt-6 text-xs text-slate-500 sm:flex-row sm:items-center sm:justify-between">
                    <p>&copy; {{ new Date().getFullYear() }} {{ appName }}. Seluruh modul mematuhi standar PMK 24/2022 &amp; UU PDP.</p>
                    <p v-if="releaseName" class="text-slate-500">{{ releaseName }}</p>
                </div>
            </div>
        </footer>

        <!-- Service Detail Modal -->
        <ServiceDetailModal
            :service="selectedService"
            :insurers="portal.insurers"
            @close="selectedService = null"
        />

        <!-- Release Notes Modal -->
        <Teleport to="body">
            <div
                v-if="showReleaseModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-[2px]"
                role="dialog"
                aria-modal="true"
                aria-labelledby="release-modal-title"
                @click.self="showReleaseModal = false"
            >
                <div class="w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl max-h-[85vh] flex flex-col">
                    <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                        <div>
                            <h3 id="release-modal-title" class="text-lg font-bold text-slate-950">Riwayat Rilis &amp; Pembaruan Sistem</h3>
                            <p class="text-xs text-slate-500">Versi aktif terpasang: <span class="font-bold text-teal-800 tabular-nums">{{ currentVersion }}</span></p>
                        </div>
                        <button
                            type="button"
                            class="flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                            aria-label="Tutup riwayat rilis"
                            @click="showReleaseModal = false"
                        >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div class="overflow-y-auto px-6 py-5 space-y-5">
                        <article
                            v-for="rel in releases"
                            :key="rel.version"
                            class="rounded-xl border border-slate-200 bg-slate-50 p-4"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="rounded bg-teal-800 px-2 py-0.5 text-xs font-bold tabular-nums text-white">{{ rel.version }}</span>
                                    <h4 class="text-sm font-bold text-slate-950">{{ rel.title }}</h4>
                                </div>
                                <span class="text-xs text-slate-500">{{ rel.date }}</span>
                            </div>
                            <ul class="mt-3 space-y-1.5 text-xs leading-relaxed text-slate-600 list-disc pl-4">
                                <li v-for="hl in rel.highlights" :key="hl">{{ hl }}</li>
                            </ul>
                        </article>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
