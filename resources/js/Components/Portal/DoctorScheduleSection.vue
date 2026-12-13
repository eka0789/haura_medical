<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    polikliniks: {
        type: Array,
        default: () => [],
    },
    doctors: {
        type: Array,
        default: () => [],
    },
});

const selectedPoliId = ref('all');
const searchQuery = ref('');

const filteredDoctors = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return props.doctors.filter((doc) => {
        const matchesPoli = selectedPoliId.value === 'all' || doc.poliklinik_id === selectedPoliId.value;
        if (!matchesPoli) return false;
        if (!q) return true;
        return [
            doc.name,
            doc.specialization,
            doc.poliklinik?.name,
            doc.poliklinik?.code,
        ].some((field) => String(field || '').toLowerCase().includes(q));
    });
});

const resetFilters = () => {
    selectedPoliId.value = 'all';
    searchQuery.value = '';
};

const doctorInitials = (name) => {
    const cleaned = String(name || '')
        .replace(/^dr\.?\s*/i, '')
        .split(',')[0]
        .trim();
    const parts = cleaned.split(/\s+/).filter(Boolean);
    if (parts.length === 0) return 'DR';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[1][0]).toUpperCase();
};
</script>

<template>
    <section id="jadwal-dokter" class="scroll-mt-16 border-b border-slate-200 bg-white py-20 lg:py-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between portal-reveal">
                <div class="max-w-2xl">
                    <h2 class="text-3xl font-bold tracking-[-0.025em] text-slate-950 text-balance sm:text-4xl">
                        Poliklinik &amp; Jadwal Praktik Dokter
                    </h2>
                    <p class="mt-3 text-base leading-relaxed text-slate-600">
                        Data poliklinik, dokter penanggung jawab pelayanan (DPJP), jam praktik, dan kuota harian diambil langsung dari Master Data SIMRS rumah sakit.
                    </p>
                </div>

                <div class="w-full lg:w-80">
                    <label for="doctor-search" class="sr-only">Cari dokter atau poliklinik</label>
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <input
                            id="doctor-search"
                            v-model="searchQuery"
                            type="search"
                            placeholder="Cari nama dokter atau spesialisasi..."
                            class="w-full min-h-11 rounded-xl border border-slate-300 bg-white pl-10 pr-4 text-sm text-slate-900 placeholder:text-slate-400 focus:border-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-700/20"
                        />
                    </div>
                </div>
            </div>

            <div v-if="polikliniks.length > 0" class="mt-8 flex items-center gap-2 overflow-x-auto pb-2" role="group" aria-label="Filter poliklinik">
                <button
                    type="button"
                    class="inline-flex min-h-10 shrink-0 items-center gap-2 rounded-lg border px-3.5 text-xs font-bold transition-colors"
                    :class="selectedPoliId === 'all' ? 'border-teal-800 bg-teal-800 text-white' : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100'"
                    :aria-pressed="selectedPoliId === 'all'"
                    @click="selectedPoliId = 'all'"
                >
                    <span>Semua Poli</span>
                    <span class="rounded px-1.5 py-0.5 text-[11px] tabular-nums" :class="selectedPoliId === 'all' ? 'bg-teal-700 text-teal-50' : 'bg-white text-slate-600'">
                        {{ doctors.length }}
                    </span>
                </button>

                <button
                    v-for="poli in polikliniks"
                    :key="poli.id"
                    type="button"
                    class="inline-flex min-h-10 shrink-0 items-center gap-2 rounded-lg border px-3.5 text-xs font-bold transition-colors"
                    :class="selectedPoliId === poli.id ? 'border-teal-800 bg-teal-800 text-white' : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100'"
                    :aria-pressed="selectedPoliId === poli.id"
                    @click="selectedPoliId = poli.id"
                >
                    <span>{{ poli.name }}</span>
                    <span class="rounded px-1.5 py-0.5 text-[11px] tabular-nums" :class="selectedPoliId === poli.id ? 'bg-teal-700 text-teal-50' : 'bg-white text-slate-600'">
                        {{ poli.doctors_count }}
                    </span>
                </button>
            </div>

            <!-- Unseeded Empty State -->
            <div v-if="doctors.length === 0" class="mt-10 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-10 text-center">
                <p class="text-base font-bold text-slate-900">Jadwal praktik dokter belum dipublikasikan</p>
                <p class="mt-1.5 text-sm text-slate-600 max-w-md mx-auto">
                    Silakan gunakan Anjungan Pendaftaran Mandiri (APM) atau hubungi petugas admisi rumah sakit untuk informasi jadwal dokter hari ini.
                </p>
                <Link href="/apm" class="mt-5 inline-flex min-h-11 items-center justify-center rounded-xl bg-teal-800 px-5 text-xs font-bold text-white hover:bg-teal-900 transition-colors">
                    Buka Anjungan Mandiri (APM)
                </Link>
            </div>

            <!-- Filtered Empty State -->
            <div v-else-if="filteredDoctors.length === 0" class="mt-10 rounded-2xl border border-slate-200 bg-slate-50 p-10 text-center">
                <p class="text-base font-bold text-slate-900">Tidak ada jadwal dokter yang cocok</p>
                <p class="mt-1.5 text-sm text-slate-600">
                    Coba kata kunci lain atau tampilkan kembali seluruh poliklinik yang aktif.
                </p>
                <button
                    type="button"
                    class="mt-5 inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-5 text-xs font-bold text-slate-800 hover:bg-slate-100 transition-colors"
                    @click="resetFilters"
                >
                    Reset Filter Pencarian
                </button>
            </div>

            <!-- Doctor Cards Grid -->
            <div v-else class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <article
                    v-for="doc in filteredDoctors"
                    :key="doc.id"
                    class="portal-card portal-card-interactive flex flex-col justify-between p-5 sm:p-6"
                >
                    <div>
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3.5 min-w-0">
                                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-teal-50 border border-teal-200/80 text-sm font-extrabold text-teal-800">
                                    {{ doctorInitials(doc.name) }}
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-teal-800 truncate">
                                        {{ doc.poliklinik?.name || doc.specialization }}
                                    </p>
                                    <h3 class="mt-0.5 text-base font-bold text-slate-950 leading-snug">
                                        {{ doc.name }}
                                    </h3>
                                </div>
                            </div>
                        </div>

                        <dl class="mt-5 grid grid-cols-2 gap-3 rounded-xl border border-slate-200/80 bg-slate-50/80 p-3.5 text-xs">
                            <div>
                                <dt class="text-slate-500 font-medium">Jam Praktik</dt>
                                <dd class="mt-0.5 font-bold text-slate-900 tabular-nums">
                                    {{ doc.practice_schedule || 'Sesuai Jadwal Poli' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-500 font-medium">Kuota Harian</dt>
                                <dd class="mt-0.5 font-bold text-slate-900 tabular-nums">
                                    {{ doc.daily_quota }} pasien
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <div class="mt-5 flex items-center justify-between gap-3 border-t border-slate-100 pt-4 text-xs">
                        <span class="text-slate-500 truncate">
                            {{ doc.poliklinik?.floor || 'Lantai 1' }} · {{ doc.poliklinik?.room_label || 'Ruang Poli' }}
                        </span>
                        <Link
                            href="/apm"
                            class="inline-flex min-h-9 shrink-0 items-center gap-1 font-bold text-teal-800 hover:text-teal-950 transition-colors"
                        >
                            Daftar APM
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                            </svg>
                        </Link>
                    </div>
                </article>
            </div>
        </div>
    </section>
</template>
