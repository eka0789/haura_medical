<script setup>
import ToastBanner from '@/Components/Simrs/ToastBanner.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    mustChange: { type: Boolean, default: false },
});

const page = usePage();
const appName = computed(() => page.props.app_name || 'HAURA MEDICAL');
const flashError = computed(() => page.props.errors?.current_password || page.props.errors?.password || page.props.errors?.error);

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post('/account/password', {
        onSuccess: () => form.reset(),
    });
};
</script>

<template>
    <Head title="Perbarui Kata Sandi Staf" />
    <div class="min-h-screen bg-slate-50 flex items-center justify-center p-4">
        <div class="w-full max-w-md hospital-card p-6 sm:p-8 space-y-5">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-teal-700">{{ appName }}</div>
                <h1 class="text-xl font-bold text-slate-900 mt-1">Pembaruan Kata Sandi Wajib</h1>
                <p class="text-xs text-slate-600 mt-1">
                    {{ mustChange ? 'Akun staf Anda baru dibuat atau direset oleh Admin RS. Anda wajib mengganti kata sandi sebelum mengakses modul klinis.' : 'Perbarui kata sandi akun Anda secara berkala.' }}
                </p>
            </div>

            <ToastBanner :error="flashError" />

            <form @submit.prevent="submit" class="space-y-4 text-xs">
                <div class="space-y-1">
                    <label class="block font-semibold text-slate-700">Kata Sandi Saat Ini <span class="text-rose-600">*</span></label>
                    <input v-model="form.current_password" type="password" required autocomplete="current-password" class="hospital-input" />
                </div>
                <div class="space-y-1">
                    <label class="block font-semibold text-slate-700">Kata Sandi Baru (Min. 8 karakter) <span class="text-rose-600">*</span></label>
                    <input v-model="form.password" type="password" required minlength="8" autocomplete="new-password" class="hospital-input" />
                </div>
                <div class="space-y-1">
                    <label class="block font-semibold text-slate-700">Konfirmasi Kata Sandi Baru <span class="text-rose-600">*</span></label>
                    <input v-model="form.password_confirmation" type="password" required minlength="8" autocomplete="new-password" class="hospital-input" />
                </div>
                <div class="flex items-center justify-between pt-2">
                    <button type="button" @click="router.post('/logout')" class="text-xs font-semibold text-slate-500 hover:text-slate-800">
                        Keluar Sesi
                    </button>
                    <button type="submit" :disabled="form.processing" class="hospital-btn-primary px-5 py-2.5">
                        {{ form.processing ? 'Menyimpan...' : 'Simpan Kata Sandi Baru' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
