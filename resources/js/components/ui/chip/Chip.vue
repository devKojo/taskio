<!-- components/ClassChips.vue -->
<template>
    <div class="flex flex-wrap gap-2 items-center" role="list">
        <template v-for="(c, idx) in renderedList" :key="c.id ?? idx">
            <div
                role="listitem"
                class="relative inline-flex items-center px-3 py-1 rounded-full text-sm font-medium border border-transparent shadow-sm"
                :class="chipClasses"
            >
                <!-- Chip content (truncated) -->
                <button
                    ref="setBtnRef"
                    class="truncate text-left block w-full leading-tight focus:outline-none"
                    :style="{ maxWidth: chipMaxWidth + 'px' }"
                    @mouseenter="showTooltipIfTruncated($event, c)"
                    @focus="showTooltipIfTruncated($event, c)"
                    @mouseleave="hideTooltip()"
                    @blur="hideTooltip()"
                    :aria-label="c.title"
                >
                    {{ c.title }}
                </button>

                <!-- Tooltip (only visible when we detected truncation) -->
                <div
                    v-if="activeTooltip && activeTooltip.id === c.id"
                    class="absolute z-50 left-1/2 transform -translate-x-1/2 -translate-y-full mt-1 px-3 py-1 rounded bg-gray-900 text-white text-xs whitespace-nowrap"
                    role="tooltip"
                >
                    {{ c.title }}
                </div>
            </div>
        </template>

        <!-- Overflow: show "+N" if there are more than limit -->
        <div v-if="computedOverflow > 0" class="inline-flex items-center px-3 py-1 rounded-full bg-gray-100 text-sm text-gray-700">
            +{{ computedOverflow }}
        </div>
    </div>
</template>

<script setup lang="ts">
import { ref, computed, watch } from 'vue';

type ClassItem = { id?: string | number; title: string; [k: string]: any };

const props = defineProps({
    /** Accepts either an Array<ClassItem> OR an object like { visible: ClassItem[], all: ClassItem[], overflowCount } */
    classes: {
        type: [Array, Object] as unknown as () => ClassItem[] | Record<string, any>,
        required: true,
    },
    maxWidth: {
        type: Number,
        default: 160,
    },
    limit: {
        type: Number,
        default: 0,
    },
    chipClass: {
        type: String,
        default: 'bg-white text-gray-800 border-gray-200',
    },
});

// ensure we have a real array to operate on (defensive)
const classesArray = computed<ClassItem[]>(() => {
    const val = props.classes as any;
    if (Array.isArray(val)) return val;
    if (val && Array.isArray(val.visible)) return val.visible;
    if (val && Array.isArray(val.all)) return val.all;
    // As a last resort, if it's an object map, convert values to array
    if (val && typeof val === 'object') return Object.values(val).filter(Boolean);
    // nothing valid: dev warning and return empty array
    if (process.env.NODE_ENV !== 'production') {
        // eslint-disable-next-line no-console
        console.warn('[ClassChips] expected "classes" prop to be Array or { visible, all }, got:', val);
    }
    return [];
});

const chipMaxWidth = props.maxWidth;

const renderedList = computed(() => {
    const arr = classesArray.value;
    if (!props.limit || props.limit <= 0) return arr;
    return arr.slice(0, props.limit);
});

const computedOverflow = computed(() => {
    const arr = classesArray.value;
    if (!props.limit || props.limit <= 0) return 0;
    return Math.max(0, arr.length - props.limit);
});

// Active tooltip state (which chip shows tooltip)
const activeTooltip = ref<{ id?: string | number; title?: string } | null>(null);

// optional single ref for last focused/hovered button (not required but kept)
const lastBtnRef = ref<HTMLElement | null>(null);

function setBtnRef(el: HTMLElement | null) {
    if (el) lastBtnRef.value = el;
}

// Utility: determines if the button text is actually truncated in the DOM
function isElementTruncated(el: HTMLElement) {
    if (!el) return false;
    // ensure layout has settled
    return el.scrollWidth > el.clientWidth;
}

function showTooltipIfTruncated(event: Event, item: ClassItem) {
    const target = event.currentTarget as HTMLElement;
    // If inner text container is nested, adjust selector accordingly.
    if (!target) return;
    // small defensive try/catch to avoid unexpected DOM errors
    try {
        if (isElementTruncated(target)) {
            activeTooltip.value = { id: item.id, title: item.title };
        } else {
            activeTooltip.value = null;
        }
    } catch (err) {
        activeTooltip.value = null;
    }
}

function hideTooltip() {
    activeTooltip.value = null;
}

const chipClasses = computed(() => {
    return `${props.chipClass} px-3 py-1 rounded-full shadow-sm border text-sm`;
});

// keep reactive if props change
watch(() => props.classes, () => {
    // clear any tooltip when source changes
    hideTooltip();
}, { deep: true });
</script>

<style scoped>
/* small fade animation for tooltip */
[role="tooltip"] {
    animation: fadeIn 120ms ease-out;
}
@keyframes fadeIn {
    from { opacity: 0; transform: translateY(-6px); }
    to { opacity: 1; transform: translateY(0); }
}

/* Ensure truncation works */
button.truncate {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
</style>
