<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

defineProps({
    label: {
        type: String,
        default: 'Справка',
    },
    align: {
        type: String,
        default: 'left', // left | right
    },
});

const open = ref(false);
const rootRef = ref(null);

function toggle(event) {
    event.stopPropagation();
    open.value = !open.value;
}

function close() {
    open.value = false;
}

function onDocumentPointerDown(event) {
    if (!open.value || !rootRef.value) {
        return;
    }
    if (!rootRef.value.contains(event.target)) {
        close();
    }
}

function onKeydown(event) {
    if (event.key === 'Escape' && open.value) {
        close();
    }
}

onMounted(() => {
    document.addEventListener('pointerdown', onDocumentPointerDown);
    document.addEventListener('keydown', onKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onDocumentPointerDown);
    document.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <span ref="rootRef" class="relative inline-flex shrink-0 align-middle">
        <button
            type="button"
            class="inline-flex h-5 w-5 items-center justify-center rounded-full border border-zinc-300 text-[11px] font-semibold leading-none text-zinc-500 transition hover:border-zinc-400 hover:bg-zinc-50 hover:text-zinc-700 dark:border-zinc-600 dark:text-zinc-400 dark:hover:border-zinc-500 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
            :aria-label="label"
            :aria-expanded="open ? 'true' : 'false'"
            :title="label"
            @click="toggle"
        >
            ?
        </button>
        <div
            v-if="open"
            role="dialog"
            :aria-label="label"
            class="absolute z-30 mt-1 w-72 max-w-[min(18rem,calc(100vw-2rem))] rounded-xl border border-zinc-200 bg-white p-3 text-left text-xs leading-relaxed text-zinc-600 shadow-lg dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300"
            :class="align === 'right' ? 'right-0' : 'left-0'"
            @click.stop
        >
            <div class="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-zinc-400 dark:text-zinc-500">
                {{ label }}
            </div>
            <div class="space-y-2">
                <slot />
            </div>
        </div>
    </span>
</template>
