<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, router, useForm } from '@inertiajs/vue3';

const props = defineProps({
    twoFactorEnabled: { type: Boolean, default: false },
    twoFactorConfirmedAt: { type: String, default: null },
    pendingSecret: { type: String, default: null },
    pendingRecoveryCodes: { type: Array, default: () => [] },
    otpUri: { type: String, default: null },
    qrSvg: { type: String, default: null },
    activeSessions: { type: Array, default: () => [] },
});

const confirmForm = useForm({ code: '' });
const disableForm = useForm({ current_password: '' });
const revokeForm = useForm({ current_password: '' });

const prepare2fa = () => router.post('/account/security/2fa/prepare', {}, { preserveScroll: true });

const confirm2fa = () => {
    confirmForm.post('/account/security/2fa/confirm', {
        preserveScroll: true,
        onSuccess: () => confirmForm.reset(),
    });
};

const disable2fa = () => {
    disableForm.post('/account/security/2fa/disable', {
        preserveScroll: true,
        onSuccess: () => disableForm.reset(),
    });
};

const revokeOthers = () => {
    revokeForm.post('/account/security/sessions/revoke-others', {
        preserveScroll: true,
        onSuccess: () => revokeForm.reset(),
    });
};
</script>

<template>
    <Head title="Keamanan Akun &amp; 2FA (ISO 27001)" />

    <AdminLayout
        title="Keamanan Akun &amp; Autentikasi Dua Faktor (2FA)"
        subtitle="Perlindungan akses staf berbasis TOTP RFC 6238 dan kontrol sesi perangkat aktif."
    >
        <div class="space-y-6 max-w-4xl">
            <ToastBanner />

            <!-- 2FA Section -->
            <section class="hospital-card p-6 space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Autentikasi Dua Faktor (TOTP 2FA)</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Mendukung Google Authenticator, Microsoft Authenticator, atau Aegis.</p>
                    </div>
                    <span
                        class="inline-flex rounded-lg border px-3 py-1 text-xs font-bold"
                        :class="twoFactorEnabled ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-amber-200 bg-amber-50 text-amber-800'"
                    >
                        {{ twoFactorEnabled ? `Aktif sejak ${twoFactorConfirmedAt}` : 'Belum Diaktifkan' }}
                    </span>
                </div>

                <div v-if="!twoFactorEnabled && !pendingSecret" class="space-y-3">
                    <p class="text-xs leading-relaxed text-slate-600">
                        Aktifkan verifikasi 6 digit setiap kali login untuk melindungi akses rekam medis elektronik dan transaksi rumah sakit.
                    </p>
                    <button type="button" class="hospital-btn-primary" @click="prepare2fa">
                        Siapkan 2FA Authenticator
                    </button>
                </div>

                <div v-else-if="!twoFactorEnabled && pendingSecret" class="grid gap-6 md:grid-cols-[auto_1fr] items-start">
                    <div class="rounded-xl border border-slate-200 bg-white p-3 inline-block" v-html="qrSvg"></div>
                    <div class="space-y-4">
                        <div>
                            <p class="text-xs font-bold text-slate-700">Secret Key Manual (Base32):</p>
                            <p class="mt-1 inline-block rounded-lg bg-slate-100 px-3 py-1.5 font-mono text-xs font-bold text-slate-900 select-all">
                                {{ pendingSecret }}
                            </p>
                        </div>

                        <div v-if="pendingRecoveryCodes.length > 0">
                            <p class="text-xs font-bold text-slate-700">Kode Pemulihan Sekali Pakai (Simpan di tempat aman):</p>
                            <div class="mt-1.5 grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <span v-for="rc in pendingRecoveryCodes" :key="rc" class="rounded bg-slate-100 px-2 py-1 font-mono text-[11px] font-semibold text-slate-800 text-center">
                                    {{ rc }}
                                </span>
                            </div>
                        </div>

                        <form class="flex flex-col sm:flex-row gap-2.5" @submit.prevent="confirm2fa">
                            <div class="flex-1">
                                <label for="totp-code" class="sr-only">Kode 6 digit Authenticator</label>
                                <input
                                    id="totp-code"
                                    v-model="confirmForm.code"
                                    type="text"
                                    inputmode="numeric"
                                    maxlength="6"
                                    required
                                    placeholder="Masukkan 6 digit kode dari Authenticator..."
                                    class="hospital-input font-mono"
                                />
                                <p v-if="confirmForm.errors.code" class="mt-1 text-xs text-rose-700">{{ confirmForm.errors.code }}</p>
                            </div>
                            <button type="submit" :disabled="confirmForm.processing" class="hospital-btn-primary shrink-0">
                                Verifikasi &amp; Aktifkan 2FA
                            </button>
                        </form>
                    </div>
                </div>

                <div v-else class="space-y-4">
                    <p class="text-xs text-slate-600">
                        Akun Anda terlindungi oleh 2FA TOTP. Untuk menonaktifkan, konfirmasikan kata sandi Anda saat ini.
                    </p>
                    <form class="flex flex-col sm:flex-row gap-2.5 max-w-md" @submit.prevent="disable2fa">
                        <input
                            v-model="disableForm.current_password"
                            type="password"
                            required
                            placeholder="Kata sandi saat ini..."
                            class="hospital-input flex-1"
                        />
                        <button type="submit" :disabled="disableForm.processing" class="rounded-xl border border-rose-300 bg-rose-50 px-4 py-2 text-xs font-bold text-rose-800 hover:bg-rose-100 shrink-0">
                            Nonaktifkan 2FA
                        </button>
                    </form>
                    <p v-if="disableForm.errors.current_password" class="text-xs text-rose-700">{{ disableForm.errors.current_password }}</p>
                </div>
            </section>

            <!-- Active Sessions -->
            <section class="hospital-card p-6 space-y-4">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Sesi Perangkat Aktif</h2>
                    <p class="text-xs text-slate-500">Kelola perangkat yang saat ini masuk menggunakan akun Anda.</p>
                </div>

                <div v-if="activeSessions.length === 0" class="text-xs text-slate-500">
                    Sesi database tidak aktif atau belum ada sesi lain tercatat.
                </div>

                <div v-else class="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden text-xs">
                    <div v-for="(s, idx) in activeSessions" :key="idx" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 bg-white">
                        <div>
                            <p class="font-bold text-slate-900">
                                {{ s.ip_address }}
                                <span v-if="s.is_current" class="ml-2 rounded bg-teal-50 px-2 py-0.5 text-[10px] font-bold text-teal-800 border border-teal-200">Perangkat Ini</span>
                            </p>
                            <p class="text-[11px] text-slate-500 mt-0.5">{{ s.user_agent }}</p>
                        </div>
                        <span class="text-[11px] text-slate-500 tabular-nums">{{ s.last_active }}</span>
                    </div>
                </div>

                <form class="flex flex-col sm:flex-row gap-2.5 max-w-md pt-2" @submit.prevent="revokeOthers">
                    <input
                        v-model="revokeForm.current_password"
                        type="password"
                        required
                        placeholder="Kata sandi untuk keluarkan sesi lain..."
                        class="hospital-input flex-1"
                    />
                    <button type="submit" :disabled="revokeForm.processing" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white hover:bg-slate-800 shrink-0">
                        Logout Perangkat Lain
                    </button>
                </form>
                <p v-if="revokeForm.errors.current_password" class="text-xs text-rose-700">{{ revokeForm.errors.current_password }}</p>
            </section>
        </div>
    </AdminLayout>
</template>
