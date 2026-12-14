<template>
    <div class="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden bg-zinc-100 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-50">
        <header class="shrink-0 border-b border-zinc-200 bg-white px-4 py-3 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="mx-auto flex w-full max-w-screen-2xl min-w-0 flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <div class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        Предпросмотр шаблона
                    </div>
                    <h1 class="truncate text-lg font-semibold">{{ templateName }}</h1>
                    <p class="text-sm text-zinc-600 dark:text-zinc-300">
                        Заказ {{ orderNumber }}
                        <span v-if="readonlyOverlayDecorations" class="text-zinc-500">
                            · подпись/печать наложены поверх PDF (Gotenberg часто не рисует VML)
                        </span>
                    </p>
                </div>
                <Link
                    :href="backUrl"
                    class="inline-flex shrink-0 items-center justify-center rounded-xl border border-zinc-300 bg-white px-4 py-2 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-950 dark:hover:bg-zinc-800"
                >
                    ← К шаблону
                </Link>
            </div>
        </header>

        <main class="mx-auto flex min-h-0 w-full max-w-screen-2xl min-w-0 flex-1 flex-col gap-3 p-2 sm:p-4">
            <div
                v-if="documentPreview && !documentPreview.pdf_preview_available"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-100"
                role="status"
            >
                {{ documentPreview.hint }}
            </div>

            <div
                class="min-h-0 min-w-0 flex-1 overflow-auto overscroll-contain rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900"
            >
                <div
                    v-if="!canEmbedPdfPreview"
                    class="flex flex-col items-center justify-center gap-3 border-b border-amber-200 bg-amber-50 px-4 py-3 text-center dark:border-amber-900/60 dark:bg-amber-950/40"
                >
                    <p class="max-w-lg text-sm text-amber-950 dark:text-amber-100">
                        PDF через Gotenberg недоступен — подпись/печать показаны HTML-слоем по якорям.
                        DOCX можно открыть отдельно.
                    </p>
                    <a
                        :href="embedUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center justify-center rounded-xl border border-zinc-300 bg-white px-4 py-2 text-sm font-medium hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-950 dark:hover:bg-zinc-800"
                    >
                        Открыть черновик в новой вкладке
                    </a>
                </div>

                <div ref="overlayCanvas" class="relative mx-auto w-full min-w-0 max-w-none bg-white dark:bg-zinc-950" :style="canvasStyle">
                    <iframe
                        v-if="canEmbedPdfPreview"
                        :src="embedUrl"
                        class="pointer-events-auto absolute inset-0 h-full w-full border-0"
                        title="Предпросмотр черновика шаблона"
                    />

                    <div
                        v-if="readonlyOverlayDecorations && stampOverlayImageUrl"
                        class="pointer-events-none absolute z-20 rounded border border-emerald-500/40 bg-transparent"
                        :style="stampStyle"
                    >
                        <img :src="stampOverlayImageUrl" alt="Печать" class="h-full w-full select-none object-contain" draggable="false" />
                    </div>

                    <div
                        v-if="readonlyOverlayDecorations && signatureOverlayImageUrl"
                        class="pointer-events-none absolute z-30 rounded border border-sky-500/40 bg-transparent"
                        :style="signatureStyle"
                    >
                        <img :src="signatureOverlayImageUrl" alt="Подпись" class="h-full w-full select-none object-contain" draggable="false" />
                    </div>
                </div>
            </div>
        </main>
    </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CrmLayout from '@/Layouts/CrmLayout.vue';
import {
    OVERLAY_PREVIEW_SIGNATURE_ANCHOR_LEGACY,
    OVERLAY_PREVIEW_STAMP_ANCHOR_LEGACY,
    useOverlayPreviewGeometry,
} from '@/composables/useOverlayPreviewGeometry';

defineOptions({
    layout: (h, page) => h(CrmLayout, { activeKey: 'settings', activeSubKey: 'configuration', activeLeafKey: 'templates', mainFill: true }, () => page),
});

const props = defineProps({
    templateId: { type: Number, required: true },
    templateName: { type: String, required: true },
    orderId: { type: Number, required: true },
    orderNumber: { type: String, required: true },
    embedUrl: { type: String, required: true },
    backUrl: { type: String, required: true },
    signatureOverlayImageUrl: { type: String, default: null },
    stampOverlayImageUrl: { type: String, default: null },
    signatureOffsetXmm: { type: Number, default: 0 },
    signatureOffsetYmm: { type: Number, default: 0 },
    stampOffsetXmm: { type: Number, default: 0 },
    stampOffsetYmm: { type: Number, default: 0 },
    signatureWidthMm: { type: Number, default: 42 },
    signatureHeightMm: { type: Number, default: 18 },
    stampWidthMm: { type: Number, default: 30 },
    stampHeightMm: { type: Number, default: 30 },
    documentPreview: {
        type: Object,
        default: () => ({
            driver: 'html',
            gotenberg_url_configured: false,
            pdf_preview_available: false,
            hint: '',
        }),
    },
    readonlyOverlayDecorations: { type: Boolean, default: false },
});

const overlayCanvas = ref(null);
const { pageHeightPx, buildOverlayStyle } = useOverlayPreviewGeometry(overlayCanvas);

const canvasStyle = computed(() => ({
    minHeight: `${Math.max(Math.round(pageHeightPx.value), 1700)}px`,
}));

const canEmbedPdfPreview = computed(() => Boolean(props.documentPreview?.pdf_preview_available));

const signatureStyle = computed(() =>
    buildOverlayStyle(
        OVERLAY_PREVIEW_SIGNATURE_ANCHOR_LEGACY,
        Number(props.signatureWidthMm || 42),
        Number(props.signatureHeightMm || 18),
        Number(props.signatureOffsetXmm || 0),
        Number(props.signatureOffsetYmm || 0),
    ),
);

const stampStyle = computed(() =>
    buildOverlayStyle(
        OVERLAY_PREVIEW_STAMP_ANCHOR_LEGACY,
        Number(props.stampWidthMm || 30),
        Number(props.stampHeightMm || 30),
        Number(props.stampOffsetXmm || 0),
        Number(props.stampOffsetYmm || 0),
    ),
);
</script>
