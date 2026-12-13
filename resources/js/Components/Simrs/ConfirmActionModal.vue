<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    description: { type: String, default: '' },
    confirmLabel: { type: String, default: 'Konfirmasi' },
    cancelLabel: { type: String, default: 'Batal' },
    variant: { type: String, default: 'teal' }, // 'teal' | 'rose' | 'amber'
    requireReason: { type: Boolean, default: false },
    reasonLabel: { type: String, default: 'Alasan / Keterangan Resmi' },
    reasonPlaceholder: { type: String, default: 'Tuliskan alasan tindakan ini...' },
    processing: { type: Boolean, default: false },
});

const emit = defineEmits(['close', 'confirm']);

const reason = ref('');
const reasonInputRef = ref(null);

watch(() => props.open, (isOpen) => {
    if (isOpen) {
        reason.value = '';
        setTimeout(() => {
            reasonInputRef.value?.focus();
        }, 40);
    }
});

const handleEscape = (e) => {
    if (e.key === 'Escape' && props.open && !props.processing) {
        emit('close');
    }
};

onMounted(() => window.addEventListener('keydown', handleEscape));
onBeforeUnmount(() => window.removeEventListener('keydown', handleEscape));

const confirmBtnClass = () => {
    if (props.variant === 'rose') return 'bg-rose-700 hover:bg-rose-800 text-white';
    if (props.variant === 'amber') return 'bg-amber-600 hover:bg-amber-700 text-white';
    return 'bg-teal-700 hover:bg-teal-800 text-white';
};

const iconBgClass = () => {
    if (props.variant === 'rose') return 'bg-rose-50 text-rose-700 border-rose-200';
    if (props.variant === 'amber') return 'bg-amber-50 text-amber-700 border-amber-200';
    return 'bg-teal-50 text-teal-700 border-teal-200';
};

const submit = () => {
    if (props.requireReason && !reason.value.trim()) {
        return;
    }
    emit('confirm', reason.value.trim());
};
</script>

<template>
    <Teleport to="body">
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/55 backdrop-blur-xs p-4"
                role="dialog"
                aria-modal="true"
                :aria-labelledby="'confirm-modal-title'"
                @click.self="!processing && emit('close')"
            >
                <form
                    @submit.prevent="submit"
                    class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl space-y-4"
                >
                    <div class="flex items-start gap-3.5">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border" :class="iconBgClass()">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                        </div>
                        <div class="min-w-0">
                            <h3 id="confirm-modal-title" class="text-base font-bold text-slate-900 leading-snug">{{ title }}</h3>
                            <p v-if="description" class="mt-1 text-xs text-slate-600 leading-relaxed">{{ description }}</p>
                        </div>
                    </div>

                    <div v-if="requireReason" class="space-y-1.5">
                        <label class="block text-xs font-semibold text-slate-700">
                            {{ reasonLabel }} <span class="text-rose-600">*</span>
                        </label>
                        <textarea
                            ref="reasonInputRef"
                            v-model="reason"
                            rows="3"
                            required
                            :placeholder="reasonPlaceholder"
                            class="hospital-input"
                        ></textarea>
                    </div>

                    <slot />

                    <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            :disabled="processing"
                            @click="emit('close')"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition"
                        >
                            {{ cancelLabel }}
                        </button>
                        <button
                            type="submit"
                            :disabled="processing || (requireReason && !reason.trim())"
                            class="rounded-xl px-4 py-2 text-xs font-bold shadow-xs transition active:scale-[0.98] disabled:opacity-50"
                            :class="confirmBtnClass()"
                        >
                            {{ processing ? 'Memproses...' : confirmLabel }}
                        </button>
                    </div>
                </form>
            </div>
        </transition>
    </Teleport>
</template>
