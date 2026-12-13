<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    bedSummary: {
        type: Object,
        default: () => ({ total: 0, available: 0, occupied: 0, occupancy_pct: 0 }),
    },
    bedClasses: {
        type: Array,
        default: () => [],
    },
    insurers: {
        type: Array,
        default: () => [],
    },
});

const sectionRef = ref(null);
const barsAnimated = ref(false);
let observer = null;

onMounted(() => {
    if (!('IntersectionObserver' in window)) {
        barsAnimated.value = true;
        return;
    }
    observer = new IntersectionObserver(
        (entries) => {
            if (entries.some((e) => e.isIntersecting)) {
                barsAnimated.value = true;
                observer?.disconnect();
            }
        },
        { threshold: 0.2 }
    );
    if (sectionRef.value) observer.observe(sectionRef.value);
});

onBeforeUnmount(() => observer?.disconnect());

const formatCurrency = (val) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(val || 0));

const careClassLabel = (careClass) => {
    const map = {
        VIP: 'VIP / Suite',
        KELAS_1: 'Kelas I',
        KELAS_2: 'Kelas II',
        KELAS_3: 'Kelas III',
        ICU: 'ICU / Intensif',
        ISOLASI: 'Ruang Isolasi',
    };
    return map[careClass] || careClass;
};

const roomStatus = (room) => {
    if (room.total_beds === 0 || room.available_beds === 0) {
        return { label: 'Penuh', badgeClass: 'border-rose-200 bg-rose-50 text-rose-800' };
    }
    const ratio = room.available_beds / room.total_beds;
    if (ratio <= 0.4) {
        return { label: 'Terbatas', badgeClass: 'border-amber-200 bg-amber-50 text-amber-800' };
    }
    return { label: 'Tersedia', badgeClass: 'border-emerald-200 bg-emerald-50 text-emerald-800' };
};

const availableRatio = (room) => {
    if (!room.total_beds) return 0;
    return Math.min(1, Math.max(0, room.available_beds / room.total_beds));
};

const overallStatusLabel = computed(() => {
    if (props.bedSummary.total === 0) return 'Belum Terdata';
    if (props.bedSummary.available === 0) return 'Seluruh Bed Terisi';
    return `${props.bedSummary.available} Bed Siap Pakai`;
});
</script>

<template>
    <section id="ketersediaan-bed" ref="sectionRef" class="scroll-mt-16 border-b border-slate-200 bg-slate-50 py-20 lg:py-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="grid gap-8 lg:grid-cols-[1.15fr_0.85fr] lg:items-end portal-reveal">
                <div class="max-w-2xl">
                    <h2 class="text-3xl font-bold tracking-[-0.025em] text-slate-950 text-balance sm:text-4xl">
                        Ketersediaan Kamar &amp; Tempat Tidur Rawat Inap
                    </h2>
                    <p class="mt-3 text-base leading-relaxed text-slate-600">
                        Pemantauan kapasitas bangsal VIP, Kelas Perawatan, dan Ruang ICU secara real-time yang terhubung ke modul Rawat Inap SIMRS dan Aplicares BPJS.
                    </p>
                </div>

                <div class="portal-card p-5 flex items-center justify-between gap-4 bg-white">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Status Kapasitas Saat Ini</p>
                        <p class="mt-1 text-2xl font-extrabold tracking-tight text-slate-950 tabular-nums">
                            {{ bedSummary.available }}
                            <span class="text-sm font-semibold text-slate-500">/ {{ bedSummary.total }} bed tersedia</span>
                        </p>
                    </div>
                    <div class="text-right">
                        <span class="inline-flex items-center rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-800">
                            {{ overallStatusLabel }}
                        </span>
                        <p class="mt-1.5 text-xs text-slate-500 tabular-nums">Okupansi {{ bedSummary.occupancy_pct }}%</p>
                    </div>
                </div>
            </div>

            <!-- Empty state if no rooms seeded -->
            <div v-if="bedClasses.length === 0" class="mt-10 rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
                <p class="text-base font-bold text-slate-900">Data kamar rawat inap belum tersedia</p>
                <p class="mt-1.5 text-sm text-slate-600 max-w-md mx-auto">
                    Informasi ketersediaan ruang rawat inap akan muncul otomatis setelah master kamar dan bed dikonfigurasi di SIMRS.
                </p>
            </div>

            <!-- Room Cards -->
            <div v-else class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <article
                    v-for="room in bedClasses"
                    :key="room.code"
                    class="portal-card portal-card-interactive flex flex-col justify-between p-5 bg-white"
                >
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <span class="text-[11px] font-bold uppercase tracking-wider text-teal-800">
                                    {{ careClassLabel(room.care_class) }}
                                </span>
                                <h3 class="mt-0.5 text-base font-bold text-slate-950 leading-snug">{{ room.name }}</h3>
                            </div>
                            <span
                                class="shrink-0 rounded-lg border px-2 py-0.5 text-[11px] font-bold"
                                :class="roomStatus(room).badgeClass"
                            >
                                {{ roomStatus(room).label }}
                            </span>
                        </div>

                        <p class="mt-1.5 text-xs text-slate-500">
                            Bangsal {{ room.ward }} · {{ room.floor }}
                        </p>

                        <div class="mt-5">
                            <div class="flex items-baseline justify-between text-xs">
                                <span class="font-medium text-slate-600">Tersedia</span>
                                <span class="font-bold text-slate-950 tabular-nums">
                                    {{ room.available_beds }} / {{ room.total_beds }} bed
                                </span>
                            </div>
                            <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-100">
                                <div
                                    class="portal-bar-fill h-full w-full rounded-full bg-teal-700"
                                    :style="{ transform: `scaleX(${barsAnimated ? availableRatio(room) : 0})` }"
                                ></div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-5 flex items-center justify-between border-t border-slate-100 pt-3.5 text-xs">
                        <span class="text-slate-500">Tarif per hari</span>
                        <span class="font-bold text-slate-900 tabular-nums">{{ formatCurrency(room.daily_rate) }}</span>
                    </div>
                </article>
            </div>

            <!-- Supported Insurers Strip -->
            <div v-if="insurers.length > 0" class="mt-8 rounded-2xl border border-slate-200 bg-white p-5 sm:p-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="text-sm font-bold text-slate-950">Penjaminan &amp; Metode Pembayaran yang Didukung</h3>
                    <p class="mt-0.5 text-xs text-slate-600">
                        Terintegrasi langsung dengan verifikasi eligibilitas SEP VClaim, penjamin asuransi swasta, dan kasir billing terpadu.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <span
                        v-for="ins in insurers"
                        :key="ins.code"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-800"
                    >
                        <svg class="h-3.5 w-3.5 text-teal-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7" />
                        </svg>
                        {{ ins.name }}
                    </span>
                </div>
            </div>
        </div>
    </section>
</template>
