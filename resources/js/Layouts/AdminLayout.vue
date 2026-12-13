<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const page = usePage();

defineProps({
    title: {
        type: String,
        default: 'Sistem Informasi Manajemen Rumah Sakit',
    },
    subtitle: {
        type: String,
        default: 'Layanan Klinis Terintegrasi & Bridging SatuSehat / BPJS',
    },
});

const isMobileSidebarOpen = ref(false);
const isNavigating = ref(false);

let removeStartListener = null;
let removeFinishListener = null;

const handleEsc = (e) => {
    if (e.key === 'Escape' && isMobileSidebarOpen.value) {
        isMobileSidebarOpen.value = false;
    }
};

onMounted(() => {
    window.addEventListener('keydown', handleEsc);
    removeStartListener = router.on('start', () => { isNavigating.value = true; });
    removeFinishListener = router.on('finish', () => { isNavigating.value = false; });
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleEsc);
    if (typeof removeStartListener === 'function') removeStartListener();
    if (typeof removeFinishListener === 'function') removeFinishListener();
});

const user = computed(() => page.props.auth?.user ?? null);
const appName = computed(() => page.props.app_name || 'HAURA MEDICAL');
const userRoles = computed(() => user.value?.roles ?? []);
const userPerms = computed(() => user.value?.permissions ?? []);
const isSuperadmin = computed(() => Boolean(user.value?.is_superadmin));

const can = (permission) => isSuperadmin.value || userPerms.value.includes(permission);
const hasAnyRole = (...roles) => isSuperadmin.value || roles.some((r) => userRoles.value.includes(r));

const primaryRoleLabel = computed(() => {
    const map = {
        superadmin: 'Pengelola Sistem',
        admin_rs: 'Admin RS',
        dokter: 'Dokter DPJP',
        perawat: 'Perawat',
        pendaftaran: 'Admisi / Registrasi',
        farmasi: 'Instalasi Farmasi',
        kasir: 'Kasir & Billing',
        akuntansi: 'Akuntansi RS',
        manajemen: 'Manajemen RS',
        penunjang: 'Lab & Radiologi',
        bpjs: 'Tim Bridging BPJS',
        client: 'Klien Gateway',
        demo: 'Akun Demo',
    };
    const first = userRoles.value[0];
    return map[first] || 'Staf Rumah Sakit';
});

const currentPath = computed(() => page.url ?? '');
const isActiveRoute = (href) => {
    if (href === '/') return currentPath.value === '/' || currentPath.value === '';
    return currentPath.value.split('?')[0].startsWith(href);
};

const navigationGroups = computed(() => {
    const groups = [];

    // 1. Pelayanan & Operasional SIMRS (Strict Permission-Filtered — Zero 403 Links)
    const clinicalItems = [];
    if (can('simrs.dashboard.view')) {
        clinicalItems.push({ label: 'Dashboard Operasional', href: '/simrs/dashboard', icon: 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6' });
    }
    if (can('simrs.registrasi.view')) {
        clinicalItems.push({ label: 'Registrasi & Pasien', href: '/simrs/registrasi', icon: 'M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z' });
    }
    if (can('simrs.igd.view')) {
        clinicalItems.push({ label: 'IGD & Triase Darurat', href: '/simrs/igd', icon: 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z' });
    }
    if (can('simrs.rme.view')) {
        clinicalItems.push({ label: 'Rekam Medis (RME)', href: '/simrs/rme', icon: 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z' });
    }
    if (can('simrs.rawat-inap.view')) {
        clinicalItems.push({ label: 'Rawat Inap & Bed', href: '/simrs/rawat-inap', icon: 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z' });
    }
    if (can('simrs.penunjang.view')) {
        clinicalItems.push({ label: 'Lab & Radiologi', href: '/simrs/penunjang', icon: 'M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M9 3h6m-4 0v5l-3.5 6.5A1.5 1.5 0 008.8 17h6.4a1.5 1.5 0 001.3-2.5L13 8V3' });
    }
    if (can('simrs.farmasi.view')) {
        clinicalItems.push({ label: 'Farmasi & Stok FEFO', href: '/simrs/farmasi', icon: 'M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z' });
    }
    if (can('simrs.bedah.view')) {
        clinicalItems.push({ label: 'Bedah (IBS) & Kebidanan', href: '/simrs/bedah-kebidanan', icon: 'M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4' });
    }
    if (can('simrs.unit-khusus.view') || can('simrs.mutu.view')) {
        clinicalItems.push({ label: 'Unit Khusus, EWS & Mutu', href: '/simrs/unit-khusus', icon: 'M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z' });
    }
    if (can('simrs.safety.view')) {
        clinicalItems.push({ label: 'Keselamatan Pasien (SBAR)', href: '/simrs/keselamatan-pasien', icon: 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z' });
    }
    if (clinicalItems.length > 0) {
        groups.push({ title: 'Pelayanan Klinis', items: clinicalItems });
    }

    const financeAdminItems = [];
    if (can('simrs.kasir.view')) {
        financeAdminItems.push({ label: 'Kasir & Billing', href: '/simrs/kasir', icon: 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z' });
    }
    if (can('simrs.akuntansi.view')) {
        financeAdminItems.push({ label: 'Akuntansi & Neraca', href: '/simrs/akuntansi', icon: 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z' });
    }
    if (can('simrs.casemix.view')) {
        financeAdminItems.push({ label: 'Casemix INA-CBGs', href: '/simrs/casemix', icon: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2' });
    }
    if (can('simrs.sirs.view')) {
        financeAdminItems.push({ label: 'Laporan SIRS & AI Copilot', href: '/simrs/laporan-sirs', icon: 'M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z' });
    }
    if (can('simrs.master.view')) {
        financeAdminItems.push({ label: 'Master Data RS', href: '/simrs/master-data', icon: 'M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4' });
    }
    if (can('simrs.staff.view')) {
        financeAdminItems.push({ label: 'Manajemen Staf RS', href: '/simrs/staff', icon: 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z' });
    }
    if (can('simrs.audit.view')) {
        financeAdminItems.push({ label: 'Audit Trail & Sync', href: '/simrs/audit-trail', icon: 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z' });
    }
    if (can('simrs.audit.view') || can('simrs.privacy.manage')) {
        financeAdminItems.push({ label: 'Privasi & ISO Security', href: '/simrs/privasi-keamanan', icon: 'M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z' });
    }
    if (can('simrs.equipment.view')) {
        financeAdminItems.push({ label: 'IPSRS & Kalibrasi Alkes', href: '/simrs/ipsrs-alkes', icon: 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z' });
    }
    if (financeAdminItems.length > 0) {
        groups.push({ title: 'Keuangan & Tata Kelola', items: financeAdminItems });
    }

    // 2. Layanan Antrean & Bridging BPJS RS (Strict Role-Filtered)
    const frontdeskQueueItems = [];
    if (hasAnyRole('admin_rs', 'bpjs', 'pendaftaran')) {
        frontdeskQueueItems.push({ label: 'Monitor Task ID Antrol', href: '/admin/antrol-monitor', icon: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z' });
        frontdeskQueueItems.push({ label: 'Penerbitan SEP VClaim', href: '/admin/sep', icon: 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z' });
    }
    if (hasAnyRole('admin_rs', 'dokter', 'perawat', 'pendaftaran')) {
        frontdeskQueueItems.push({ label: 'Panggil Antrean Poli', href: '/poli/panggil', icon: 'M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z' });
    }
    if (hasAnyRole('admin_rs', 'pendaftaran', 'dokter', 'perawat', 'bpjs')) {
        frontdeskQueueItems.push({ label: 'Display TV Antrean', href: '/display/antrean', icon: 'M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z', target: '_blank' });
        frontdeskQueueItems.push({ label: 'Anjungan Mandiri (APM)', href: '/apm', icon: 'M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z', target: '_blank' });
    }
    if (frontdeskQueueItems.length > 0) {
        groups.push({ title: 'Antrean & Bridging BPJS', items: frontdeskQueueItems });
    }

    // 3. Administrasi Sistem & Studio Developer (Hanya Superadmin / Demo / Client)
    if (isSuperadmin.value) {
        groups.push({
            title: 'Administrasi Platform',
            items: [
                { label: 'Dashboard Gateway', href: '/admin/dashboard', icon: 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z' },
                { label: 'Kelola Klien & Lisensi', href: '/admin/clients', icon: 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z' },
                { label: 'Pengaturan Harga', href: '/admin/pricing', icon: 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z' },
                { label: 'Pembaruan & Versi', href: '/admin/version', icon: 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15' },
            ],
        });
    }

    if (hasAnyRole('demo', 'client', 'bpjs', 'admin_rs')) {
        groups.push({
            title: 'Integrasi & Simulator',
            items: [
                { label: 'BPJS Tester Studio', href: '/admin/bpjs-tester', icon: 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z' },
                { label: 'BPJS E-Rekam Medis', href: '/admin/bpjs-medical-record', icon: 'M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2' },
                { label: 'SATUSEHAT FHIR Studio', href: '/admin/satusehat-tester', icon: 'M13 10V3L4 14h7v7l9-11h-7z' },
            ],
        });
    }

    return groups;
});

const logout = () => {
    router.post('/logout');
};
</script>

<template>
    <div class="min-h-screen bg-[var(--app-canvas)] text-slate-900 flex">
        <!-- Top Inertia Loading Progress Indicator -->
        <div v-if="isNavigating" class="fixed top-0 inset-x-0 z-50 h-0.5 bg-teal-100 overflow-hidden print:hidden">
            <div class="h-full w-1/2 bg-teal-700 animate-loading-bar"></div>
        </div>

        <!-- 1. DESKTOP CLINICAL SIDEBAR -->
        <aside class="hidden lg:fixed lg:inset-y-0 lg:left-0 lg:flex lg:w-64 lg:flex-col bg-white border-r border-slate-200/90 z-40 text-slate-700 select-none print:hidden">
            <div class="flex h-16 shrink-0 items-center px-5 border-b border-slate-200/80 bg-white">
                <Link :href="can('simrs.dashboard.view') ? '/simrs/dashboard' : '/'" class="flex items-center gap-3 group min-w-0">
                    <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-teal-700 text-white font-bold shadow-xs group-hover:bg-teal-800 transition shrink-0">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m6-6H6" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <span class="font-bold text-sm text-slate-900 tracking-tight truncate">{{ appName }}</span>
                        </div>
                        <p class="text-[11px] text-teal-700 font-semibold truncate">{{ primaryRoleLabel }}</p>
                    </div>
                </Link>
            </div>

            <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5" aria-label="Navigasi SIMRS">
                <div v-for="(group, gIdx) in navigationGroups" :key="gIdx" class="space-y-1">
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider px-3 mb-1.5">
                        {{ group.title }}
                    </p>

                    <template v-for="item in group.items" :key="item.href">
                        <a
                            v-if="item.target === '_blank'"
                            :href="item.href"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="group flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <svg class="h-4 w-4 shrink-0 text-slate-400 group-hover:text-teal-700 transition" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="item.icon" />
                                </svg>
                                <span class="truncate">{{ item.label }}</span>
                            </div>
                        </a>

                        <Link
                            v-else
                            :href="item.href"
                            class="group flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold transition"
                            :class="isActiveRoute(item.href)
                                ? 'bg-teal-700 text-white shadow-xs font-bold'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <svg
                                    class="h-4 w-4 shrink-0 transition"
                                    :class="isActiveRoute(item.href) ? 'text-teal-100' : 'text-slate-400 group-hover:text-teal-700'"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="item.icon" />
                                </svg>
                                <span class="truncate">{{ item.label }}</span>
                            </div>
                        </Link>
                    </template>
                </div>
            </nav>

            <!-- User Profile Card & Logout -->
            <div class="p-3 border-t border-slate-200/80 bg-slate-50/80">
                <div class="flex items-center justify-between gap-2.5 p-2.5 rounded-xl bg-white border border-slate-200/80 shadow-2xs">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-teal-700 text-white font-bold text-xs shrink-0">
                            {{ (user?.name || 'S').charAt(0).toUpperCase() }}
                        </div>
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-slate-900 truncate">{{ user?.name || 'Pengguna SIMRS' }}</p>
                            <p class="text-[10px] text-slate-500 truncate">{{ user?.email }}</p>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="logout"
                        class="h-8 w-8 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition shrink-0"
                        title="Keluar Sistem"
                        aria-label="Keluar Sistem"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                    </button>
                </div>
                <div class="mt-2 flex items-center justify-between px-1 text-[11px] font-semibold">
                    <Link href="/account/security" class="text-teal-800 hover:underline">Keamanan 2FA</Link>
                    <Link href="/account/password" class="text-slate-600 hover:underline">Ubah Sandi</Link>
                </div>
            </div>
        </aside>

        <!-- 2. MOBILE SIDEBAR DRAWER -->
        <transition
            enter-active-class="transition-opacity duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition-opacity duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="isMobileSidebarOpen"
                class="fixed inset-0 z-50 bg-slate-950/55 backdrop-blur-xs lg:hidden print:hidden"
                @click="isMobileSidebarOpen = false"
            ></div>
        </transition>

        <transition
            enter-active-class="transition duration-200 ease-out transform"
            enter-from-class="-translate-x-full"
            enter-to-class="translate-x-0"
            leave-active-class="transition duration-150 ease-in transform"
            leave-from-class="translate-x-0"
            leave-to-class="-translate-x-full"
        >
            <aside
                v-if="isMobileSidebarOpen"
                role="dialog"
                aria-modal="true"
                aria-label="Menu Navigasi Mobile"
                class="fixed inset-y-0 left-0 z-50 w-72 bg-white text-slate-700 flex flex-col border-r border-slate-200 shadow-2xl lg:hidden print:hidden"
            >
                <div class="flex h-16 shrink-0 items-center justify-between px-5 border-b border-slate-200 bg-white">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="flex h-8 w-8 items-center justify-center rounded-xl bg-teal-700 text-white font-bold">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m6-6H6" />
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <p class="font-bold text-sm text-slate-900 truncate">{{ appName }}</p>
                            <p class="text-[10px] font-semibold text-teal-700 truncate">{{ primaryRoleLabel }}</p>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="isMobileSidebarOpen = false"
                        class="p-2 rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-100"
                        aria-label="Tutup Menu"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <nav class="flex-1 overflow-y-auto px-4 py-4 space-y-5">
                    <div v-for="(group, gIdx) in navigationGroups" :key="gIdx" class="space-y-1">
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider px-3 mb-1.5">{{ group.title }}</p>
                        <template v-for="item in group.items" :key="item.href">
                            <a
                                v-if="item.target === '_blank'"
                                :href="item.href"
                                target="_blank"
                                rel="noopener noreferrer"
                                @click="isMobileSidebarOpen = false"
                                class="flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-xs font-semibold text-slate-600 hover:bg-slate-100"
                            >
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="item.icon" />
                                </svg>
                                <span>{{ item.label }}</span>
                            </a>
                            <Link
                                v-else
                                :href="item.href"
                                @click="isMobileSidebarOpen = false"
                                class="flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-xs font-semibold transition"
                                :class="isActiveRoute(item.href)
                                    ? 'bg-teal-700 text-white shadow-xs font-bold'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
                            >
                                <svg class="h-4 w-4 shrink-0" :class="isActiveRoute(item.href) ? 'text-teal-100' : 'text-slate-400'" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="item.icon" />
                                </svg>
                                <span>{{ item.label }}</span>
                            </Link>
                        </template>
                    </div>
                </nav>

                <div class="p-4 border-t border-slate-200 bg-slate-50">
                    <button
                        type="button"
                        @click="logout"
                        class="w-full flex items-center justify-center gap-2 rounded-xl bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200 py-2.5 text-xs font-bold transition"
                    >
                        <span>Keluar dari Sistem</span>
                    </button>
                </div>
            </aside>
        </transition>

        <!-- 3. MAIN CLINICAL WORKSPACE -->
        <div class="flex-1 lg:pl-64 flex flex-col min-h-screen w-full min-w-0">
            <header class="sticky top-0 z-30 border-b border-slate-200/90 bg-white/95 backdrop-blur-md h-16 flex items-center justify-between px-4 sm:px-6 lg:px-8 print:hidden">
                <div class="flex items-center gap-3 min-w-0">
                    <button
                        type="button"
                        class="inline-flex lg:hidden items-center justify-center h-10 w-10 rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 transition shrink-0"
                        @click="isMobileSidebarOpen = true"
                        aria-label="Buka Menu Navigasi"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>

                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="text-[11px] font-bold text-teal-700 uppercase tracking-wider hidden sm:inline">{{ appName }}</span>
                            <span class="text-slate-300 hidden sm:inline">/</span>
                            <h2 class="text-sm sm:text-base font-bold text-slate-900 tracking-tight truncate">{{ title }}</h2>
                        </div>
                        <p class="text-[11px] text-slate-500 truncate hidden md:block">{{ subtitle }}</p>
                    </div>
                </div>

                <div class="flex items-center gap-2.5">
                    <div class="hidden sm:flex items-center gap-2 rounded-lg bg-emerald-50 border border-emerald-200/80 px-2.5 py-1 text-[11px] font-semibold text-emerald-800">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-600 animate-pulse"></span>
                        <span>Operasional Aktif</span>
                    </div>

                    <span class="hidden md:inline-flex items-center rounded-lg bg-slate-100 border border-slate-200 px-2.5 py-1 text-[11px] font-bold text-slate-700">
                        {{ primaryRoleLabel }}
                    </span>

                    <Link
                        href="/"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition"
                    >
                        <svg class="h-3.5 w-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                        </svg>
                        <span class="hidden sm:inline">Portal</span>
                    </Link>
                </div>
            </header>

            <main class="flex-1 w-full max-w-[1680px] mx-auto px-4 py-5 sm:px-6 lg:px-8">
                <slot />
            </main>
        </div>
    </div>
</template>
