<script setup lang="ts">
import { ref, reactive, computed, onBeforeUnmount, defineExpose, nextTick } from 'vue';

type ToastType = 'info' | 'success' | 'error' | 'neutral';

interface Toast {
    id: number;
    title?: string;
    message: string;
    type?: ToastType;
    duration: number; // ms
    createdAt: number;
    timerId?: number | null;
    remaining: number;
    draggedX: number;
    dismissed: boolean;
}

const toasts = ref<Toast[]>([]);
let counter = 1;

function startAutoDismiss(t: Toast) {
    // ensure any existing timer cleared
    if (t.timerId) window.clearTimeout(t.timerId);
    t.createdAt = Date.now();
    t.timerId = window.setTimeout(() => dismissToast(t.id), t.remaining);
}

function pushToast(message: string, opts?: { title?: string; type?: ToastType; duration?: number }) {
    const id = counter++;
    const t: Toast = {
        id,
        title: opts?.title,
        message,
        type: opts?.type ?? 'neutral',
        duration: opts?.duration ?? 3500,
        createdAt: Date.now(),
        timerId: null,
        remaining: opts?.duration ?? 3500,
        draggedX: 0,
        dismissed: false,
    };
    toasts.value.push(t);
    // give DOM a tick then start timer
    nextTick(() => startAutoDismiss(t));
    return id;
}

function dismissToast(id: number) {
    const idx = toasts.value.findIndex((x) => x.id === id);
    if (idx === -1) return;
    // set dismissed flag to trigger exit transition
    toasts.value[idx].dismissed = true;
    // clean up after animation (300ms)
    window.setTimeout(() => {
        const rem = toasts.value.findIndex((x) => x.id === id);
        if (rem !== -1) toasts.value.splice(rem, 1);
    }, 300);
}

function pauseToast(id: number) {
    const t = toasts.value.find((x) => x.id === id);
    if (!t) return;
    if (t.timerId) {
        window.clearTimeout(t.timerId);
        t.timerId = null;
        const elapsed = Date.now() - t.createdAt;
        t.remaining = Math.max(0, (t.duration ?? 3500) - elapsed);
    }
}
function resumeToast(id: number) {
    const t = toasts.value.find((x) => x.id === id);
    if (!t) return;
    if (!t.timerId && !t.dismissed && t.remaining > 0) {
        t.createdAt = Date.now();
        t.timerId = window.setTimeout(() => dismissToast(id), t.remaining);
    }
}

/* swipe-to-dismiss handlers (per toast) */
const pointerData = reactive<Record<number, { startX: number; pointerId: number }>>({});

function onPointerDown(e: PointerEvent, toast: Toast) {
    (e.target as HTMLElement).setPointerCapture(e.pointerId);
    pointerData[toast.id] = { startX: e.clientX, pointerId: e.pointerId };
    pauseToast(toast.id);
}
function onPointerMove(e: PointerEvent, toast: Toast) {
    const data = pointerData[toast.id];
    if (!data) return;
    const dx = e.clientX - data.startX;
    toast.draggedX = dx;
}
function onPointerUp(e: PointerEvent, toast: Toast) {
    const data = pointerData[toast.id];
    if (!data) return;
    const dx = toast.draggedX;
    // threshold to dismiss
    const threshold = 100;
    if (Math.abs(dx) > threshold) {
        // dismiss with a little animation
        dismissToast(toast.id);
    } else {
        // reset position and resume timer
        toast.draggedX = 0;
        resumeToast(toast.id);
    }
    try { (e.target as HTMLElement).releasePointerCapture(data.pointerId); } catch {}
    delete pointerData[toast.id];
}

/* Expose push() so parent can call: toastsRef.value.push('message') */
defineExpose({
    push: pushToast,
    dismiss: dismissToast,
    toasts,
});

onBeforeUnmount(() => {
    toasts.value.forEach((t) => {
        if (t.timerId) window.clearTimeout(t.timerId);
    });
});
</script>

<template>
    <div aria-live="polite" class="fixed right-6 bottom-6 z-50 flex flex-col items-end gap-2">
        <transition-group name="toast" tag="div" class="flex flex-col gap-2">
            <div
                v-for="t in toasts"
                :key="t.id"
                class="max-w-sm w-full rounded-lg px-4 py-3 shadow-lg bg-white/95 backdrop-blur-sm border border-gray-100 flex items-start gap-3 transform transition duration-150"
                :class="{
          'translate-x-4 opacity-0': t.dismissed
        }"
                :style="{ transform: `translateX(${t.draggedX}px)` }"
                @mouseenter="pauseToast(t.id)"
                @mouseleave="resumeToast(t.id)"
                @pointerdown="(e) => onPointerDown(e, t)"
                @pointermove="(e) => onPointerMove(e, t)"
                @pointerup="(e) => onPointerUp(e, t)"
                role="status"
                aria-atomic="true"
            >
                <div class="flex-none pt-0.5">
                    <svg v-if="t.type === 'success'" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <svg v-else-if="t.type === 'error'" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-rose-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                    <svg v-else xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-muted-foreground" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M12 20a8 8 0 100-16 8 8 0 000 16z"/>
                    </svg>
                </div>

                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between gap-3">
                        <div class="text-sm font-medium truncate" v-if="t.title">{{ t.title }}</div>
                        <button @click="dismissToast(t.id)" class="text-muted-foreground hover:text-black/80 -mr-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                    <div class="text-sm text-muted-foreground mt-1 break-words">{{ t.message }}</div>

                    <!-- progress bar -->
                    <div class="h-1 rounded-full mt-3 bg-gray-100 overflow-hidden">
                        <div
                            class="h-full rounded-full"
                            :style="{
                width: `${Math.max(0, 100 - ( (t.remaining / (t.duration || 3500)) * 100))}%`,
                transition: t.timerId ? 'width linear 0.1s' : 'none',
                background: (t.type === 'success') ? 'linear-gradient(90deg,#16a34a,#34d399)' : (t.type==='error') ? 'linear-gradient(90deg,#ef4444,#fb7185)' : 'linear-gradient(90deg,#111827,#6b7280)'
              }"
                        />
                    </div>
                </div>
            </div>
        </transition-group>
    </div>
</template>

<style scoped>
.toast-enter-from { transform: translateX(10px); opacity: 0; }
.toast-enter-active { transition: all .18s ease; }
.toast-leave-to { transform: translateX(10px); opacity: 0; }
.toast-leave-active { transition: all .18s ease; }
.text-muted-foreground { color: #6b7280; }
</style>
