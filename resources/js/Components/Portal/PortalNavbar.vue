<script setup>
import { Link } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

defineProps({
    appName: {
        type: String,
        default: 'HAURA MEDICAL',
    },
    user: {
        type: Object,
        default: null,
    },
});

const isMobileMenuOpen = ref(false);
const isScrolled = ref(false);

const navLinks = [
    { label: 'Layanan', href: '#layanan' },
    { label: 'Jadwal Dokter', href: '#jadwal-dokter' },
    { label: 'Rawat Inap', href: '#ketersediaan-bed' },
    { label: 'Antrean & APM', href: '#apm' },
    { label: 'Sistem SIMRS', href: '#ekosistem' },
    { label: 'FAQ', href: '#faq' },
];

const handleScroll = () => {
    isScrolled.value = window.scrollY > 12;
};

const handleKeydown = (e) => {
    if (e.key === 'Escape' && isMobileMenuOpen.value) {
        isMobileMenuOpen.value = false;
    }
};

const closeMobileMenu = () => {
    isMobileMenuOpen.value = false;
};

onMounted(() => {
    handleScroll();
    window.addEventListener('scroll', handleScroll, { passive: true });
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', handleScroll);
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <header
        class="sticky top-0 z-50 border-b transition-colors duration-200 bg-white/95 backdrop-blur-sm"
        :class="isScrolled ? 'border-slate-200 shadow-xs' : 'border-slate-200/70'"
    >
        <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">
            <Link href="/" class="flex min-h-11 items-center gap-3 shrink-0 group">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-teal-800 text-white transition-colors group-hover:bg-teal-900 shrink-0">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
                    </svg>
                </span>
                <span class="min-w-0">
                    <span class="block text-sm font-bold tracking-tight text-slate-950 truncate">{{ appName }}</span>
                    <span class="hidden sm:block text-[11px] font-medium text-slate-500 truncate">Portal Layanan RS &amp; SIMRS</span>
                </span>
            </Link>

            <nav aria-label="Navigasi utama" class="hidden lg:flex items-center gap-1 text-[13px] font-semibold text-slate-600">
                <a
                    v-for="link in navLinks"
                    :key="link.href"
                    :href="link.href"
                    class="rounded-lg px-2.5 py-2 text-slate-600 hover:bg-teal-50 hover:text-teal-900 transition-colors whitespace-nowrap"
                >
                    {{ link.label }}
                </a>
            </nav>

            <div class="flex items-center gap-2 shrink-0">
                <a
                    href="#layanan"
                    class="hidden xl:inline-flex h-9 items-center gap-1.5 rounded-lg border border-rose-200 bg-rose-50 px-3 text-xs font-bold text-rose-800 hover:bg-rose-100 transition-colors whitespace-nowrap"
                >
                    <svg class="h-3.5 w-3.5 text-rose-700 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
                    </svg>
                    IGD 24 Jam
                </a>

                <template v-if="user">
                    <Link
                        :href="user.portal_url || '/simrs/dashboard'"
                        class="inline-flex h-11 lg:h-9 items-center justify-center rounded-lg bg-teal-800 px-4 text-xs font-bold text-white hover:bg-teal-900 active:scale-[0.985] transition-all whitespace-nowrap"
                    >
                        {{ user.is_superadmin ? 'Admin Panel' : 'Masuk Workspace' }}
                    </Link>
                </template>
                <template v-else>
                    <Link
                        href="/login"
                        class="hidden sm:inline-flex h-11 lg:h-9 items-center justify-center rounded-lg border border-slate-300 bg-white px-3.5 text-xs font-bold text-slate-700 hover:bg-slate-50 transition-colors whitespace-nowrap"
                    >
                        Portal Staf
                    </Link>
                    <Link
                        href="/booking"
                        class="hidden md:inline-flex h-11 lg:h-9 items-center justify-center rounded-lg border border-teal-300 bg-teal-50 px-3.5 text-xs font-bold text-teal-900 hover:bg-teal-100 transition-colors whitespace-nowrap"
                    >
                        Booking Online
                    </Link>
                    <Link
                        href="/apm"
                        class="inline-flex h-11 lg:h-9 items-center justify-center rounded-lg bg-teal-800 px-4 text-xs font-bold text-white hover:bg-teal-900 active:scale-[0.985] transition-all whitespace-nowrap"
                    >
                        Daftar APM
                    </Link>
                </template>

                <button
                    type="button"
                    class="inline-flex lg:hidden h-11 w-11 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 transition-colors"
                    :aria-expanded="isMobileMenuOpen"
                    aria-controls="portal-mobile-menu"
                    :aria-label="isMobileMenuOpen ? 'Tutup menu navigasi' : 'Buka menu navigasi'"
                    @click="isMobileMenuOpen = !isMobileMenuOpen"
                >
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path v-if="!isMobileMenuOpen" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>

        <div
            v-if="isMobileMenuOpen"
            id="portal-mobile-menu"
            class="lg:hidden border-t border-slate-200 bg-white px-4 py-4 space-y-4 max-h-[calc(100vh-4rem)] overflow-y-auto"
        >
            <nav aria-label="Navigasi mobile" class="grid gap-1">
                <a
                    v-for="link in navLinks"
                    :key="link.href"
                    :href="link.href"
                    class="flex min-h-11 items-center rounded-lg px-3 text-sm font-semibold text-slate-700 hover:bg-teal-50 hover:text-teal-900 transition-colors"
                    @click="closeMobileMenu"
                >
                    {{ link.label }}
                </a>
            </nav>

            <div class="grid gap-2 border-t border-slate-200 pt-4">
                <template v-if="user">
                    <Link
                        :href="user.portal_url || '/simrs/dashboard'"
                        class="flex min-h-11 items-center justify-center rounded-xl bg-teal-800 px-4 text-sm font-bold text-white hover:bg-teal-900"
                        @click="closeMobileMenu"
                    >
                        {{ user.is_superadmin ? 'Buka Admin Panel' : 'Buka Workspace SIMRS' }}
                    </Link>
                </template>
                <template v-else>
                    <Link
                        href="/booking"
                        class="flex min-h-11 items-center justify-center rounded-xl border border-teal-300 bg-teal-50 px-4 text-sm font-bold text-teal-900 hover:bg-teal-100"
                        @click="closeMobileMenu"
                    >
                        Booking Poliklinik Online
                    </Link>
                    <Link
                        href="/apm"
                        class="flex min-h-11 items-center justify-center rounded-xl bg-teal-800 px-4 text-sm font-bold text-white hover:bg-teal-900"
                        @click="closeMobileMenu"
                    >
                        Pendaftaran Mandiri (APM)
                    </Link>
                    <Link
                        href="/display/antrean"
                        class="flex min-h-11 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-bold text-slate-700 hover:bg-slate-50"
                        @click="closeMobileMenu"
                    >
                        Display TV Antrean Poli
                    </Link>
                    <Link
                        href="/login"
                        class="flex min-h-11 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-bold text-slate-700 hover:bg-slate-50"
                        @click="closeMobileMenu"
                    >
                        Masuk Portal Staf / Klien
                    </Link>
                </template>
            </div>
        </div>
    </header>
</template>
