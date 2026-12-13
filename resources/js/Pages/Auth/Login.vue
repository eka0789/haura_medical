<script setup>
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    trialLimit: { type: Number, default: 50 },
});

const page = usePage();
const appName = computed(() => page.props.app_name || 'HAURA MEDICAL');
const showPassword = ref(false);

const form = useForm({
    email: '',
    password: '',
});

const submit = () => {
    form.post('/login');
};

const loginDemo = () => {
    router.post('/demo-login');
};
</script>

<template>
    <Head :title="`Masuk — ${appName} SIMRS`" />

    <div class="min-h-screen bg-[var(--app-canvas)] text-slate-900 grid lg:grid-cols-12">
        <!-- Left Clinical Hospital Identity Panel -->
        <section class="hidden lg:flex lg:col-span-5 bg-teal-900 text-white p-10 xl:p-14 flex-col justify-between relative overflow-hidden">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,rgba(45,212,191,0.18),transparent_55%)] pointer-events-none"></div>

            <div class="relative z-10 flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-white text-teal-800 font-black shadow-sm">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m6-6H6" />
                    </svg>
                </div>
                <div>
                    <div class="text-sm font-bold tracking-tight">{{ appName }}</div>
                    <div class="text-[11px] text-teal-200 font-medium">Sistem Informasi Manajemen Rumah Sakit</div>
                </div>
            </div>

            <div class="relative z-10 space-y-6 my-auto">
                <div class="inline-flex items-center gap-2 rounded-full border border-teal-700 bg-teal-800/70 px-3 py-1 text-[11px] font-semibold text-teal-100">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                    <span>Standar Klinis PMK 24/2022 &amp; UU PDP</span>
                </div>
                <h1 class="text-3xl font-bold tracking-tight leading-tight">
                    Pelayanan Klinis Terintegrasi untuk Keselamatan Pasien
                </h1>
                <p class="text-sm text-teal-100/90 leading-relaxed max-w-md">
                    Satu portal aman untuk Admisi, IGD, Rekam Medis Elektronik (TTE), Rawat Inap, Farmasi FEFO, Kasir, Akuntansi, serta Bridging BPJS Kesehatan &amp; Kemenkes SATUSEHAT.
                </p>

                <div class="grid grid-cols-2 gap-3 pt-2 max-w-md text-xs">
                    <div class="rounded-xl border border-teal-800 bg-teal-950/40 p-3.5">
                        <div class="font-bold text-white">RME &amp; E-Resep Aman</div>
                        <div class="text-teal-200/80 text-[11px] mt-1">Tanda tangan hash SHA-256 &amp; deteksi alergi obat otomatis.</div>
                    </div>
                    <div class="rounded-xl border border-teal-800 bg-teal-950/40 p-3.5">
                        <div class="font-bold text-white">Bridging Real-Time</div>
                        <div class="text-teal-200/80 text-[11px] mt-1">VClaim, Antrean Online JKN &amp; FHIR R4 SATUSEHAT.</div>
                    </div>
                </div>
            </div>

            <div class="relative z-10 text-[11px] text-teal-200/80 flex items-center justify-between border-t border-teal-800/80 pt-5">
                <span>Akses Terenkripsi &amp; Audit Trail Permanen</span>
                <span class="font-mono">RBAC Protected</span>
            </div>
        </section>

        <!-- Right Login Form Workspace -->
        <main class="lg:col-span-7 flex flex-col justify-center items-center px-4 py-10 sm:px-8">
            <div class="w-full max-w-md space-y-6">
                <div class="flex items-center justify-between">
                    <Link href="/" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-teal-800 transition group">
                        <svg class="h-3.5 w-3.5 group-hover:-translate-x-0.5 transition" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                        <span>Kembali ke Beranda</span>
                    </Link>
                    <span class="rounded-lg bg-white border border-slate-200 px-2.5 py-1 text-[11px] font-bold text-teal-800">
                        Portal Staf &amp; Klien
                    </span>
                </div>

                <div class="hospital-card overflow-hidden">
                    <div class="h-1.5 w-full bg-teal-700"></div>
                    <div class="p-6 sm:p-8 space-y-5">
                        <div>
                            <h2 class="text-xl font-bold text-slate-900 tracking-tight">Masuk ke {{ appName }}</h2>
                            <p class="text-xs text-slate-500 mt-1">Gunakan akun resmi rumah sakit atau akun bridging terdaftar.</p>
                        </div>

                        <div
                            v-if="form.errors.email || form.errors.password"
                            role="alert"
                            class="rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-xs text-rose-900 flex items-start gap-2.5"
                        >
                            <svg class="h-4 w-4 shrink-0 text-rose-600 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            <div>
                                <p class="font-bold">Autentikasi Gagal</p>
                                <p class="text-[11px] text-rose-800 mt-0.5">{{ form.errors.email || form.errors.password }}</p>
                            </div>
                        </div>

                        <form class="space-y-4" @submit.prevent="submit">
                            <div class="space-y-1.5">
                                <label for="login-email" class="block text-xs font-semibold text-slate-700">Email Pengguna</label>
                                <input
                                    id="login-email"
                                    v-model="form.email"
                                    type="email"
                                    required
                                    autocomplete="username"
                                    placeholder="nama@rumahsakit.id"
                                    class="hospital-input"
                                />
                            </div>

                            <div class="space-y-1.5">
                                <label for="login-password" class="block text-xs font-semibold text-slate-700">Kata Sandi</label>
                                <div class="relative">
                                    <input
                                        id="login-password"
                                        v-model="form.password"
                                        :type="showPassword ? 'text' : 'password'"
                                        required
                                        autocomplete="current-password"
                                        placeholder="Masukkan kata sandi"
                                        class="hospital-input pr-10"
                                    />
                                    <button
                                        type="button"
                                        @click="showPassword = !showPassword"
                                        :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                                        class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-slate-700"
                                    >
                                        <svg v-if="!showPassword" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                        <svg v-else class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="hospital-btn-primary w-full py-2.5 text-sm"
                            >
                                <span>{{ form.processing ? 'Memverifikasi Akses...' : 'Masuk ke Sistem SIMRS' }}</span>
                            </button>

                            <div class="relative flex items-center justify-center py-1">
                                <div class="border-t border-slate-200 w-full"></div>
                                <span class="bg-white px-2.5 text-[10px] uppercase font-bold text-slate-400 tracking-wider">atau</span>
                                <div class="border-t border-slate-200 w-full"></div>
                            </div>

                            <button
                                type="button"
                                @click="loginDemo"
                                class="w-full rounded-xl border border-teal-200 bg-teal-50/70 px-4 py-2.5 text-xs font-bold text-teal-800 hover:bg-teal-100 transition"
                            >
                                Akses Demo Bridging ({{ trialLimit }} Request/Hari)
                            </button>

                            <div class="pt-1 text-center text-xs text-slate-600">
                                Belum terdaftar sebagai klien API?
                                <Link href="/register" class="font-bold text-teal-700 hover:underline ml-1">
                                    Daftar Klien Baru →
                                </Link>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </main>
    </div>
</template>
