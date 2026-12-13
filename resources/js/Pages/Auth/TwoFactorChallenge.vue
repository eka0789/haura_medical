<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const appName = computed(() => page.props.app_name || 'HAURA MEDICAL');

const form = useForm({
    code: '',
});

const submit = () => {
    form.post('/login/2fa');
};
</script>

<template>
    <Head :title="`Verifikasi 2FA — ${appName}`" />

    <div class="min-h-screen bg-[var(--app-canvas)] flex items-center justify-center p-4">
        <div class="w-full max-w-md space-y-5">
            <Link href="/login" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-teal-800">
                &larr; Kembali ke Halaman Login
            </Link>

            <div class="hospital-card overflow-hidden">
                <div class="h-1.5 w-full bg-teal-700"></div>
                <div class="p-6 sm:p-8 space-y-5">
                    <div>
                        <span class="text-xs font-bold uppercase tracking-wider text-teal-800">ISO 27001 Two-Factor Auth</span>
                        <h1 class="mt-1 text-xl font-bold text-slate-900">Verifikasi Autentikator (2FA)</h1>
                        <p class="mt-1 text-xs text-slate-500">
                            Masukkan kode 6 digit dari aplikasi Authenticator Anda atau salah satu kode pemulihan darurat.
                        </p>
                    </div>

                    <div v-if="form.errors.code" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs font-semibold text-rose-800">
                        {{ form.errors.code }}
                    </div>

                    <form class="space-y-4" @submit.prevent="submit">
                        <div>
                            <label for="challenge-code" class="block text-xs font-semibold text-slate-700 mb-1.5">Kode Verifikasi</label>
                            <input
                                id="challenge-code"
                                v-model="form.code"
                                type="text"
                                required
                                autofocus
                                autocomplete="one-time-code"
                                placeholder="123456 atau XXXX-XXXX"
                                class="hospital-input font-mono text-center text-base tracking-widest"
                            />
                        </div>

                        <button type="submit" :disabled="form.processing" class="hospital-btn-primary w-full py-2.5 text-sm">
                            {{ form.processing ? 'Memverifikasi...' : 'Lanjutkan Masuk' }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</template>
