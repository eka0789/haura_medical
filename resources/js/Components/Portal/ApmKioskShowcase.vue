<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

defineProps({
    queueSummary: {
        type: Object,
        default: () => ({
            today_total: 0,
            today_waiting: 0,
            today_active: 0,
            today_done: 0,
        }),
    },
});

const activeApmTab = ref('checkin');
const apmSection = ref(null);
const apmPrinted = ref(false);
let apmObserver = null;

const apmCheckInSteps = [
    {
        title: 'Pilih Menu "Check-In Kode Booking"',
        body: 'Pasien yang telah mendaftar via Mobile JKN atau portal faskes langsung menuju anjungan kiosk di lobi tanpa antre loket admisi.',
    },
    {
        title: 'Scan QR Code atau Ketik Kode Booking',
        body: 'Pindai barcode dari ponsel pasien atau masukkan kode booking melalui keypad layar sentuh kiosk.',
    },
    {
        title: 'Validasi & Kirim Task ID 3 ke BPJS Antrol',
        body: 'Sistem memverifikasi jadwal dokter hari ini dan mencatat waktu tiba pasien ke server BPJS Antrean Online.',
    },
    {
        title: 'Cetak Karcis Antrean Poli & SEP VClaim',
        body: 'Printer thermal kiosk mencetak nomor antrean poliklinik dan lembar eligibilitas agar pasien dapat langsung menuju ruang tunggu.',
    },
];

const apmDaftarSteps = [
    {
        title: 'Pilih Menu "Daftar Mandiri Pasien"',
        body: 'Untuk pasien rujukan baru, pasien kontrol tanpa booking, maupun pasien umum yang datang langsung (go-show).',
    },
    {
        title: 'Masukkan NIK KTP (16 Digit) atau No Kartu BPJS',
        body: 'Kiosk memverifikasi data pasien di master RM SIMRS serta mengecek status kepesertaan JKN secara instan.',
    },
    {
        title: 'Cek Rujukan FKTP & Surat Kontrol Aktif',
        body: 'Integrasi VClaim memvalidasi rujukan aktif dan surat kontrol (Sukon) sebelum pasien memilih poliklinik.',
    },
    {
        title: 'Pilih Poliklinik & Dokter Praktik Hari Ini',
        body: 'Pasien memilih dokter spesialis dengan kuota tersedia dan menerima nomor antrean poliklinik secara otomatis.',
    },
];

const apmSteps = computed(() => (activeApmTab.value === 'checkin' ? apmCheckInSteps : apmDaftarSteps));

onMounted(() => {
    if (!('IntersectionObserver' in window)) {
        apmPrinted.value = true;
        return;
    }
    apmObserver = new IntersectionObserver(
        (entries) => {
            if (entries.some((entry) => entry.isIntersecting)) {
                apmPrinted.value = true;
                apmObserver?.disconnect();
            }
        },
        { threshold: 0.3 }
    );
    if (apmSection.value) apmObserver.observe(apmSection.value);
});

onBeforeUnmount(() => apmObserver?.disconnect());
</script>

<template>
    <section id="apm" ref="apmSection" class="apm-section scroll-mt-16 relative overflow-hidden bg-teal-950 py-20 lg:py-28 text-teal-50">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-center gap-12 lg:grid-cols-[1.05fr_0.95fr] lg:gap-16">
                <div class="space-y-8">
                    <div class="space-y-4">
                        <h2 class="text-3xl font-bold tracking-[-0.025em] text-white sm:text-4xl sm:leading-[1.12] text-balance">
                            Daftar mandiri di lobi lewat APM &amp; pantau antrean real-time
                        </h2>
                        <p class="max-w-xl text-base leading-relaxed text-teal-100/80">
                            <strong class="font-semibold text-white">Anjungan Pendaftaran Mandiri (APM)</strong> terhubung langsung ke loket poliklinik, Display TV suara otomatis, dan sinkronisasi Task ID 1–7 BPJS Antrean Online.
                        </p>

                        <!-- Live Queue Aggregate Strip -->
                        <dl class="grid grid-cols-3 gap-3 pt-2 max-w-xl tabular-nums">
                            <div class="rounded-xl border border-teal-800/80 bg-teal-900/60 px-4 py-3">
                                <dt class="text-[11px] font-semibold text-teal-200/80">Antrean Hari Ini</dt>
                                <dd class="mt-0.5 text-2xl font-extrabold text-white">{{ queueSummary.today_total }}</dd>
                            </div>
                            <div class="rounded-xl border border-teal-800/80 bg-teal-900/60 px-4 py-3">
                                <dt class="text-[11px] font-semibold text-teal-200/80">Sedang Menunggu</dt>
                                <dd class="mt-0.5 text-2xl font-extrabold text-teal-200">{{ queueSummary.today_waiting }}</dd>
                            </div>
                            <div class="rounded-xl border border-teal-800/80 bg-teal-900/60 px-4 py-3">
                                <dt class="text-[11px] font-semibold text-teal-200/80">Selesai Dilayani</dt>
                                <dd class="mt-0.5 text-2xl font-extrabold text-emerald-300">{{ queueSummary.today_done }}</dd>
                            </div>
                        </dl>

                        <div class="pt-2">
                            <p id="apm-alur-label" class="mb-2.5 text-xs font-bold uppercase tracking-wider text-teal-200">Pilih Alur Kiosk</p>
                            <div role="group" aria-labelledby="apm-alur-label" class="grid grid-cols-1 sm:grid-cols-2 gap-2 p-1.5 rounded-xl bg-teal-900/80 border border-teal-800">
                                <button
                                    type="button"
                                    :aria-pressed="activeApmTab === 'checkin'"
                                    class="min-h-11 px-3.5 py-2.5 rounded-lg text-left transition-colors"
                                    :class="activeApmTab === 'checkin' ? 'bg-teal-600 text-white' : 'text-teal-100/75 hover:bg-teal-800/80 hover:text-white'"
                                    @click="activeApmTab = 'checkin'"
                                >
                                    <span class="block text-sm font-bold">Check-In Mobile JKN</span>
                                    <span class="block text-xs opacity-85">Sudah punya kode booking</span>
                                </button>
                                <button
                                    type="button"
                                    :aria-pressed="activeApmTab === 'daftar'"
                                    class="min-h-11 px-3.5 py-2.5 rounded-lg text-left transition-colors"
                                    :class="activeApmTab === 'daftar' ? 'bg-teal-600 text-white' : 'text-teal-100/75 hover:bg-teal-800/80 hover:text-white'"
                                    @click="activeApmTab = 'daftar'"
                                >
                                    <span class="block text-sm font-bold">Daftar Mandiri</span>
                                    <span class="block text-xs opacity-85">Pasien datang langsung (go-show)</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <ol class="space-y-4">
                        <li v-for="(step, idx) in apmSteps" :key="step.title" class="grid grid-cols-[2rem_1fr] gap-4">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full border border-teal-400/40 bg-teal-500/15 text-xs font-bold text-teal-200 tabular-nums">
                                {{ idx + 1 }}
                            </span>
                            <div class="space-y-1 pt-0.5">
                                <h3 class="text-sm font-bold text-white">{{ step.title }}</h3>
                                <p class="max-w-md text-sm leading-relaxed text-teal-100/75">{{ step.body }}</p>
                            </div>
                        </li>
                    </ol>

                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 pt-2">
                        <Link
                            href="/apm"
                            class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-white px-5 text-sm font-bold text-teal-950 hover:bg-teal-50 active:scale-[0.985] transition-all"
                        >
                            Buka Layar Kios APM
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </Link>
                        <Link
                            href="/display/antrean"
                            class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl border border-teal-700 bg-teal-900/70 px-5 text-sm font-semibold text-teal-50 hover:bg-teal-800 transition-colors"
                        >
                            Pantau Display TV Antrean
                        </Link>
                    </div>
                </div>

                <!-- Interactive Kiosk Preview -->
                <figure class="relative mx-auto w-full max-w-md">
                    <div class="rounded-[1.75rem] border border-teal-800 bg-slate-900 p-3 shadow-[0_30px_60px_-20px_rgba(0,0,0,0.65)]">
                        <div class="overflow-hidden rounded-[1.1rem] bg-slate-50 text-slate-900">
                            <div class="flex items-center justify-between bg-teal-800 px-5 py-3 text-white">
                                <span class="text-xs font-bold">
                                    {{ activeApmTab === 'checkin' ? 'Check-In Mobile JKN' : 'Pendaftaran Mandiri Pasien' }}
                                </span>
                                <span class="text-[11px] font-semibold text-teal-100">Layar Kiosk Lobi</span>
                            </div>
                            <div class="space-y-4 p-5">
                                <div class="space-y-1">
                                    <p class="text-[11px] font-semibold text-slate-500">
                                        {{ activeApmTab === 'checkin' ? 'Verifikasi Kode Booking' : 'Konfirmasi Poliklinik & Dokter' }}
                                    </p>
                                    <p class="text-lg font-bold tracking-[-0.02em] text-slate-900">
                                        {{ activeApmTab === 'checkin' ? 'Check-In Berhasil Terkonfirmasi' : 'Pendaftaran Mandiri Berhasil' }}
                                    </p>
                                </div>
                                <dl class="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white text-xs">
                                    <div class="flex justify-between px-4 py-2.5">
                                        <dt class="text-slate-500">{{ activeApmTab === 'checkin' ? 'Alur' : 'Jenis Pasien' }}</dt>
                                        <dd class="font-semibold">{{ activeApmTab === 'checkin' ? 'Kode Booking JKN' : 'BPJS / Umum / Asuransi' }}</dd>
                                    </div>
                                    <div class="flex justify-between px-4 py-2.5">
                                        <dt class="text-slate-500">Poliklinik Tujuan</dt>
                                        <dd class="font-semibold">Poliklinik Penyakit Dalam</dd>
                                    </div>
                                    <div class="flex justify-between px-4 py-2.5">
                                        <dt class="text-slate-500">Status Antrean</dt>
                                        <dd class="font-semibold text-teal-700">
                                            {{ activeApmTab === 'checkin' ? 'Task 3 Tercatat (Tiba di RS)' : 'Nomor Antrean & SEP Terbit' }}
                                        </dd>
                                    </div>
                                </dl>
                                <div class="flex items-center gap-2 rounded-xl bg-teal-50 px-4 py-3 text-xs font-semibold text-teal-900">
                                    <svg class="h-4 w-4 shrink-0 text-teal-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                    </svg>
                                    Silakan ambil karcis antrean di bawah layar
                                </div>
                            </div>
                        </div>
                        <div class="mx-auto mt-3 h-1.5 w-40 rounded-full bg-slate-950 shadow-[inset_0_1px_2px_rgba(0,0,0,0.8)]"></div>
                    </div>

                    <div class="apm-ticket-clip mx-auto w-36">
                        <div
                            class="apm-ticket mx-auto w-36 rounded-b-lg bg-white px-3 pb-3 pt-2 text-center text-slate-900 shadow-[0_12px_24px_-12px_rgba(0,0,0,0.6)]"
                            :class="{ 'is-printed': apmPrinted }"
                        >
                            <p class="text-[10px] font-semibold text-slate-500">Nomor antrean</p>
                            <p class="text-2xl font-extrabold tracking-[-0.03em] tabular-nums text-teal-800">
                                {{ activeApmTab === 'checkin' ? 'INT-001' : 'INT-002' }}
                            </p>
                            <p class="text-[10px] text-slate-500">Poli Penyakit Dalam</p>
                        </div>
                    </div>

                    <figcaption class="mt-3 text-center text-xs text-teal-200/75">
                        Simulasi visual alur layar kios APM. Klik tombol di kiri untuk mencoba layar APM langsung.
                    </figcaption>
                </figure>
            </div>
        </div>
    </section>
</template>
