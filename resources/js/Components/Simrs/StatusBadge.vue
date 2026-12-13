<script setup>
import { computed } from 'vue';

const props = defineProps({
    status: { type: String, default: '' },
});

const style = computed(() => {
    const val = (props.status || '').toUpperCase();
    if (['COMPLETED', 'VERIFIED', 'PAID', 'AVAILABLE', 'OPEN', 'DISPENSED', 'SUCCESS', 'RECONCILED', 'DISCHARGED', 'HIJAU', 'GIVEN', 'NORMAL', 'ACTIVE', 'VALID', 'SUBMITTED'].includes(val)) {
        return { box: 'bg-emerald-50 text-emerald-800 border-emerald-200', dot: 'bg-emerald-600' };
    }
    if (['CANCELLED', 'VOID', 'REFUNDED', 'FAILED', 'OCCUPIED', 'MERAH', 'DECEASED', 'CRITICAL', 'STAT', 'REFUSED', 'INACTIVE', 'EXPIRED'].includes(val)) {
        return { box: 'bg-rose-50 text-rose-800 border-rose-200', dot: 'bg-rose-600' };
    }
    if (['BILLING', 'PARTIAL', 'ORDERED', 'IN_PROGRESS', 'PHARMACY', 'OBSERVATION', 'KUNING', 'RETURNED', 'TRIAGE', 'URGENT', 'HELD', 'HIGH', 'LOW', 'CLEANING', 'EXPIRING_SOON', 'PENDING'].includes(val)) {
        return { box: 'bg-amber-50 text-amber-800 border-amber-200', dot: 'bg-amber-500' };
    }
    if (['CLOSED', 'HITAM'].includes(val)) {
        return { box: 'bg-slate-100 text-slate-700 border-slate-300', dot: 'bg-slate-600' };
    }
    return { box: 'bg-sky-50 text-sky-800 border-sky-200', dot: 'bg-sky-600' };
});
</script>

<template>
    <span class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-0.5 text-[11px] font-bold tracking-tight whitespace-nowrap" :class="style.box">
        <span class="h-1.5 w-1.5 rounded-full" :class="style.dot"></span>
        <span>{{ status }}</span>
    </span>
</template>
