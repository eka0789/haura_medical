<script setup>
import { ref, watch } from 'vue';

const props = defineProps({
    success: { type: String, default: '' },
    error: { type: String, default: '' },
});

const dismissedSuccess = ref(false);
const dismissedError = ref(false);

watch(() => props.success, () => { dismissedSuccess.value = false; });
watch(() => props.error, () => { dismissedError.value = false; });
</script>

<template>
    <div class="space-y-2.5 print:hidden" aria-live="polite">
        <div
            v-if="success && !dismissedSuccess"
            role="status"
            class="flex items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50/95 px-4 py-3 text-xs font-semibold text-emerald-950 shadow-2xs"
        >
            <div class="flex items-center gap-2.5">
                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-white">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                </span>
                <span>{{ success }}</span>
            </div>
            <button type="button" @click="dismissedSuccess = true" class="text-emerald-700 hover:text-emerald-950 p-1 rounded" aria-label="Tutup notifikasi">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <div
            v-if="error && !dismissedError"
            role="alert"
            class="flex items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50/95 px-4 py-3 text-xs font-semibold text-rose-950 shadow-2xs"
        >
            <div class="flex items-center gap-2.5">
                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-rose-600 text-white">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01" />
                    </svg>
                </span>
                <span>{{ error }}</span>
            </div>
            <button type="button" @click="dismissedError = true" class="text-rose-700 hover:text-rose-950 p-1 rounded" aria-label="Tutup pesan error">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>
    </div>
</template>
