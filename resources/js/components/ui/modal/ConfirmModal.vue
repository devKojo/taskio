<script setup lang="ts">
import { ref, watch, onMounted, onBeforeUnmount, nextTick, computed } from 'vue';

const props = defineProps({
    modelValue: { type: Boolean, default: false }, // v-model:open
    title: { type: String, default: 'Are you sure?' },
    description: { type: String, default: '' },
    confirmLabel: { type: String, default: 'Confirm' },
    cancelLabel: { type: String, default: 'Cancel' },
    destructive: { type: Boolean, default: true },
    closeOnOverlayClick: { type: Boolean, default: true },
    closeOnEscape: { type: Boolean, default: true },
    autoCloseOnConfirm: { type: Boolean, default: true },
});

const emit = defineEmits(['update:modelValue', 'confirm', 'cancel']);

const isOpen = ref(props.modelValue);
watch(() => props.modelValue, (v) => (isOpen.value = v));
watch(isOpen, async (v) => {
    emit('update:modelValue', v);
    if (v) {
        // lock scroll and focus
        document.documentElement.style.overflow = 'hidden';
        await nextTick();
        // focus confirm button by default
        document.querySelector<HTMLButtonElement>('button[data-modal-confirm]')?.focus();
        document.addEventListener('keydown', onKeyDown);
    } else {
        document.documentElement.style.overflow = '';
        document.removeEventListener('keydown', onKeyDown);
    }
});

function close(reason = 'cancel') {
    isOpen.value = false;
    if (reason === 'confirm') emit('confirm');
    else emit('cancel');
}

function handleConfirm() {
    emit('confirm');
    if (props.autoCloseOnConfirm) isOpen.value = false;
}

function onOverlayClick(e: MouseEvent) {
    if (!props.closeOnOverlayClick) return;
    // only close if clicked overlay (not modal content)
    if ((e.target as HTMLElement)?.dataset?.modalOverlay === 'true') {
        emit('cancel');
        isOpen.value = false;
    }
}

function onKeyDown(e: KeyboardEvent) {
    if (e.key === 'Escape' && props.closeOnEscape) {
        e.preventDefault();
        isOpen.value = false;
        emit('cancel');
    }
}

/* focus trap (basic) */
function trapTabKey(e: KeyboardEvent) {
    if (!isOpen.value) return;
    if (e.key !== 'Tab') return;
    const modal = document.querySelector('[data-modal-root]') as HTMLElement | null;
    if (!modal) return;
    const focusable = Array.from(modal.querySelectorAll<HTMLElement>('a[href], button:not([disabled]), textarea, input, select, [tabindex]:not([tabindex="-1"])'))
        .filter((el) => el.offsetParent !== null);
    if (!focusable.length) return;
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    const active = document.activeElement as HTMLElement;
    if (e.shiftKey) {
        if (active === first) { e.preventDefault(); last.focus(); }
    } else {
        if (active === last) { e.preventDefault(); first.focus(); }
    }
}

onMounted(() => {
    document.addEventListener('keydown', trapTabKey);
});
onBeforeUnmount(() => {
    document.removeEventListener('keydown', trapTabKey);
    document.removeEventListener('keydown', onKeyDown);
});
</script>

<template>
    <transition name="modal-scale">
        <div v-if="isOpen" class="fixed inset-0 z-60 flex items-center justify-center px-4">
            <div class="absolute inset-0 bg-black/40" data-modal-overlay="true" @click="onOverlayClick"></div>

            <div data-modal-root class="relative z-10 w-full max-w-md rounded-lg bg-white p-6 shadow-lg" role="dialog" aria-modal="true" :aria-labelledby="'modal-title'">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 id="modal-title" class="text-lg font-medium">{{ title }}</h3>
                        <p v-if="description" class="mt-1 text-sm text-muted-foreground">{{ description }}</p>
                    </div>
                    <button @click="() => { isOpen=false; emit('cancel'); }" aria-label="Close" class="text-muted-foreground hover:text-black/80">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <div class="mt-4 flex justify-end gap-3">
                    <button @click="() => { isOpen = false; emit('cancel'); }" class="rounded-md border px-3 py-2 text-sm hover:shadow-sm transition">
                        {{ cancelLabel }}
                    </button>

                    <button
                        data-modal-confirm
                        @click="handleConfirm"
                        class="rounded-md px-3 py-2 text-sm transition active:scale-95"
                        :class="destructive ? 'bg-rose-600 text-white hover:bg-rose-500' : 'bg-black text-white hover:bg-gray-800'">
                        {{ confirmLabel }}
                    </button>
                </div>
            </div>
        </div>
    </transition>
</template>

<style scoped>
.text-muted-foreground { color: #6b7280; }
.modal-scale-enter-from { transform: scale(.98); opacity: 0; }
.modal-scale-enter-active { transition: all .18s ease; }
.modal-scale-leave-to { transform: scale(.98); opacity: 0; }
.modal-scale-leave-active { transition: all .12s ease; }
</style>
