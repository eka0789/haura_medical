<script setup>
defineProps({
    title: { type: String, default: 'Belum ada data' },
    description: { type: String, default: 'Data akan muncul otomatis setelah transaksi atau pendaftaran dicatat.' },
});
</script>

<template>
    <div class="flex flex-col items-center justify-center py-12 px-6 text-center">
        <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400 border border-slate-200/80 mb-3">
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
            </svg>
        </div>
        <p class="text-sm font-bold text-slate-800">{{ title }}</p>
        <p class="mt-1 max-w-sm text-xs text-slate-500 leading-relaxed">{{ description }}</p>
        <div v-if="$slots.action" class="mt-4">
            <slot name="action" />
        </div>
    </div>
</template>
