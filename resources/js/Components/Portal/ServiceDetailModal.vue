<script setup>
import { Link } from '@inertiajs/vue3';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    service: {
        type: Object,
        default: null,
    },
    insurers: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['close']);
const closeBtnRef = ref(null);
let previousActiveElement = null;

const handleKeydown = (e) => {
    if (e.key === 'Escape' && props.service) {
        emit('close');
    }
};

watch(
    () => props.service,
    async (val) => {
        if (typeof document === 'undefined') return;
        if (val) {
            previousActiveElement = document.activeElement;
            document.body.style.overflow = 'hidden';
            window.addEventListener('keydown', handleKeydown);
            await nextTick();
            closeBtnRef.value?.focus();
        } else {
            document.body.style.overflow = '';
            window.removeEventListener('keydown', handleKeydown);
            if (previousActiveElement && typeof previousActiveElement.focus === 'function') {
                previousActiveElement.focus();
            }
        }
    }
);

onBeforeUnmount(() => {
    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
    }
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', handleKeydown);
    }
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="service"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-[2px]"
            role="dialog"
            aria-modal="true"
            aria-labelledby="service-modal-title"
            @click.self="emit('close')"
        >
            <div class="w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl max-h-[90vh] flex flex-col">
                <div v-if="service.image" class="relative aspect-[16/9] w-full overflow-hidden bg-slate-100 shrink-0">
                    <img
                        :src="service.image"
                        :alt="service.title"
                        width="1152"
                        height="864"
                        class="h-full w-full object-cover"
                    />
                </div>

                <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-4 shrink-0">
                    <div>
                        <span class="text-xs font-bold uppercase tracking-wider text-teal-800">{{ service.categoryLabel }}</span>
                        <h3 id="service-modal-title" class="mt-0.5 text-xl font-bold tracking-tight text-slate-950">
                            {{ service.title }}
                        </h3>
                    </div>
                    <button
                        ref="closeBtnRef"
                        type="button"
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-900 transition-colors"
                        aria-label="Tutup detail layanan"
                        @click="emit('close')"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="overflow-y-auto px-6 py-5 space-y-5 text-sm text-slate-700">
                    <p class="leading-relaxed text-slate-600">{{ service.summary }}</p>

                    <div class="grid gap-3 sm:grid-cols-2 rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs">
                        <div>
                            <p class="font-bold text-slate-500 uppercase tracking-wider">Jam Operasional</p>
                            <p class="mt-1 font-semibold text-slate-900 tabular-nums">{{ service.hours }}</p>
                        </div>
                        <div>
                            <p class="font-bold text-slate-500 uppercase tracking-wider">Integrasi SIMRS</p>
                            <p class="mt-1 font-semibold text-slate-900">{{ service.simrsModule }}</p>
                        </div>
                    </div>

                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">Cakupan Layanan &amp; Fasilitas</h4>
                        <ul class="mt-2.5 grid gap-2 sm:grid-cols-2">
                            <li
                                v-for="feat in service.features"
                                :key="feat"
                                class="flex items-start gap-2 rounded-lg border border-slate-200/80 bg-white px-3 py-2 text-xs font-medium text-slate-700"
                            >
                                <svg class="mt-0.5 h-4 w-4 shrink-0 text-teal-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7" />
                                </svg>
                                <span>{{ feat }}</span>
                            </li>
                        </ul>
                    </div>

                    <div v-if="insurers.length > 0">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">Penjaminan yang Diterima</h4>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <span
                                v-for="ins in insurers"
                                :key="ins.code"
                                class="inline-flex items-center rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700"
                            >
                                {{ ins.name }}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-slate-200 bg-slate-50 px-6 py-4 shrink-0">
                    <button
                        type="button"
                        class="min-h-11 rounded-xl border border-slate-300 bg-white px-4 text-xs font-bold text-slate-700 hover:bg-slate-100 transition-colors"
                        @click="emit('close')"
                    >
                        Tutup
                    </button>
                    <Link
                        :href="service.ctaHref || '/apm'"
                        class="inline-flex min-h-11 items-center justify-center rounded-xl bg-teal-800 px-5 text-xs font-bold text-white hover:bg-teal-900 transition-colors"
                        @click="emit('close')"
                    >
                        {{ service.ctaLabel || 'Daftar via APM' }}
                    </Link>
                </div>
            </div>
        </div>
    </Teleport>
</template>
