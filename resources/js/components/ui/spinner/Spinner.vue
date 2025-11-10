<script setup lang="ts">
import { ref, watch, nextTick, onBeforeUnmount, defineProps, defineEmits, defineExpose } from 'vue';

type Mode = 'indeterminate' | 'determinate';

const props = defineProps({
    modelValue: { type: Boolean, default: false }, // v-model:open
    blocking: { type: Boolean, default: true }, // overlay that blocks interactions & scroll
    mode: { type: String as () => Mode, default: 'indeterminate' },
    message: { type: String, default: 'Loading…' },
    autoHide: { type: Number, default: 0 }, // ms, 0 = don't auto hide
    showCancel: { type: Boolean, default: false }, // show cancel button
    cancelLabel: { type: String, default: 'Cancel' },
    initialProgress: { type: Number, default: 0 }, // for determinate mode (0 - 100)
    ariaLabel: { type: String, default: 'Loading content' },
});

const emit = defineEmits(['update:modelValue', 'opened', 'closed', 'cancel']);

// internal state
const isOpen = ref(props.modelValue);
const progress = ref(Math.max(0, Math.min(100, props.initialProgress)));
let autoHideTimer: number | null = null;
let announceTimer: number | null = null;

watch(() => props.modelValue, v => { isOpen.value = v; });
watch(isOpen, async (open) => {
    emit('update:modelValue', open);
    if (open) {
        emit('opened');
        // lock scroll if blocking
        if (props.blocking) document.documentElement.style.overflow = 'hidden';
        // announce for screen readers after a tick so DOM updates
        clearAnnounce();
        announceTimer = window.setTimeout(() => {
            const el = document.getElementById('ui-loading-live') as HTMLElement | null;
            if (el) el.textContent = props.message;
        }, 100);
        // autoHide
        if (props.autoHide && props.autoHide > 0) {
            clearAutoHide();
            autoHideTimer = window.setTimeout(() => hide(), props.autoHide);
        }
    } else {
        // cleanup
        emit('closed');
        if (props.blocking) document.documentElement.style.overflow = '';
        clearAnnounce();
        clearAutoHide();
    }
});

onBeforeUnmount(() => {
    clearAutoHide();
    clearAnnounce();
    document.documentElement.style.overflow = '';
});

function clearAutoHide() {
    if (autoHideTimer) { window.clearTimeout(autoHideTimer); autoHideTimer = null; }
}
function clearAnnounce() {
    if (announceTimer) { window.clearTimeout(announceTimer); announceTimer = null; }
}

// programmatic API
function show(opts?: { message?: string; mode?: Mode; blocking?: boolean; autoHide?: number; progress?: number }) {
    if (opts?.message !== undefined) props.message = opts.message as any; // mutate prop used only when called programmatically
    if (opts?.mode) (props as any).mode = opts.mode;
    if (opts?.blocking !== undefined) (props as any).blocking = opts.blocking;
    if (opts?.autoHide !== undefined) (props as any).autoHide = opts.autoHide;
    if (typeof opts?.progress === 'number') setProgress(opts.progress);
    isOpen.value = true;
    return Promise.resolve(); // allow `await spinnerRef.value.show()` if wanted
}
function hide() {
    isOpen.value = false;
}
function setProgress(n: number) {
    progress.value = Math.max(0, Math.min(100, n));
    // if set to 100, optionally auto-hide quickly
    if (progress.value >= 100) {
        // small delay so user sees 100% bar
        window.setTimeout(() => { isOpen.value = false; }, 250);
    }
}

function onCancel() {
    emit('cancel');
    // by default don't auto-hide — caller decides. hide() called by caller if desirable.
}

defineExpose({ show, hide, setProgress });

</script>

<template>
    <!-- blocking overlay -->
    <transition name="loading-fade">
        <div v-if="isOpen && blocking" class="fixed inset-0 z-70 flex items-center justify-center px-4" aria-hidden="false">
            <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" aria-hidden="true"></div>

            <div
                class="relative z-10 w-full max-w-sm rounded-lg bg-white/95 p-5 shadow-lg flex flex-col items-center gap-4 ring-1 ring-gray-100"
                role="status"
                :aria-label="ariaLabel"
                :aria-busy="true"
            >
                <!-- animated spinner -->
                <div class="flex items-center gap-4">
                    <svg v-if="mode === 'indeterminate'" class="h-10 w-10 animate-spin" viewBox="0 0 50 50" aria-hidden="true">
                        <circle class="opacity-20" cx="25" cy="25" r="20" stroke="currentColor" stroke-width="4" fill="none" />
                        <path class="opacity-100" fill="currentColor" d="M25 5a20 20 0 0 1 0 40 3 3 0 1 1 0-6 14 14 0 1 0 0-28z" />
                    </svg>

                    <div v-if="mode === 'determinate'" class="w-40">
                        <div class="h-2 w-full rounded-full bg-gray-100 overflow-hidden">
                            <div
                                class="h-full rounded-full transition-all duration-300 ease-out"
                                :style="{ width: progress + '%' }"
                            ></div>
                        </div>
                        <div class="text-xs text-muted-foreground text-center mt-2">{{ progress }}%</div>
                    </div>
                </div>

                <div class="text-center">
                    <div class="text-sm font-medium">{{ message }}</div>
                    <div class="text-xs text-muted-foreground mt-1">Please wait</div>
                </div>

                <div v-if="showCancel" class="w-full flex justify-end">
                    <button @click="onCancel" class="rounded-md border px-3 py-1 text-sm hover:shadow-sm active:scale-95 transition">
                        {{ cancelLabel }}
                    </button>
                </div>
            </div>
        </div>
    </transition>

    <!-- inline spinner (non-blocking) -->
    <transition name="loading-inline">
        <div v-if="isOpen && !blocking" class="inline-flex items-center gap-2" role="status" :aria-label="ariaLabel" :aria-busy="true">
            <svg v-if="mode === 'indeterminate'" class="h-5 w-5 animate-spin text-gray-700" viewBox="0 0 50 50" aria-hidden="true">
                <circle class="opacity-25" cx="25" cy="25" r="20" stroke="currentColor" stroke-width="4" fill="none" />
                <path class="opacity-90" fill="currentColor" d="M25 5a20 20 0 0 1 0 40 3 3 0 1 1 0-6 14 14 0 1 0 0-28z" />
            </svg>

            <div v-if="mode === 'determinate'" class="w-32">
                <div class="h-1 w-full rounded-full bg-gray-100 overflow-hidden">
                    <div class="h-full rounded-full transition-all duration-300 ease-out" :style="{ width: progress + '%' }"></div>
                </div>
            </div>

            <span class="text-sm text-muted-foreground">{{ message }}</span>
        </div>
    </transition>

    <!-- visually-hidden live region for screen readers -->
    <div id="ui-loading-live" class="sr-only" aria-live="polite" aria-atomic="true"></div>
</template>

<style scoped>
.text-muted-foreground { color: #6b7280; }

/* transitions */
.loading-fade-enter-from { opacity: 0; transform: scale(.995) translateY(6px); }
.loading-fade-enter-active { transition: all .18s ease; }
.loading-fade-leave-to { opacity: 0; transform: scale(.995) translateY(6px); }
.loading-fade-leave-active { transition: all .12s ease; }

.loading-inline-enter-from { opacity: 0; transform: translateY(4px); }
.loading-inline-enter-active { transition: all .12s ease; }
.loading-inline-leave-to { opacity: 0; transform: translateY(4px); }
.loading-inline-leave-active { transition: all .12s ease; }

/* spinner */
@keyframes spinner-spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}
.animate-spin { animation: spinner-spin 800ms linear infinite; }

/* subtle shimmer for indeterminate look if you want a bar */
@keyframes shimmer {
    0% { background-position: -200% 0; }
    100% { background-position: 200% 0; }
}
/* you can add shimmer background to .shimmer if needed */
.shimmer {
    background-image: linear-gradient(90deg, rgba(255,255,255,0), rgba(255,255,255,0.25) , rgba(255,255,255,0));
    background-size: 200% 100%;
    animation: shimmer 1.6s linear infinite;
}
</style>
