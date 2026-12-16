<template>
    <div class="proposal-grapes-shell flex min-h-0 flex-1 flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-950">
        <div class="proposal-grapes-root flex min-h-0 flex-1 flex-col overflow-hidden">
            <div ref="containerRef" class="min-h-0 flex-1" />
        </div>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import grapesjs from 'grapesjs';
import grapesjsPresetNewsletter from 'grapesjs-preset-newsletter';
import ru from 'grapesjs/locale/ru';
import 'grapesjs/dist/css/grapes.min.css';
import {
    aliasChipsToTokens,
    buildCrmVariableChipHtml,
    buildCrmVariableLabelIndex,
    crmVariableChipCanvasCss,
    parseCrmVariablePath,
    tokensToAliasChips,
} from '@/support/crmVariableAlias.js';
import {
    clearCrmVariableDrag,
    formatCrmVariableToken,
    isCrmVariableDragActive,
    readCrmVariableDragToken,
    resolveCrmVariableDropMode,
} from '@/support/crmVariableDrag.js';

const props = defineProps({
    htmlBody: {
        type: String,
        default: '',
    },
    cssInline: {
        type: String,
        default: '',
    },
    variables: {
        type: Array,
        default: () => [],
    },
});

const containerRef = ref(null);
/** @type {import('grapesjs').Editor | null} */
let editor = null;
let canvasLoaded = false;
/** @type {Array<{ doc: Document, type: string, handler: EventListener, capture: boolean }>} */
const canvasDragBindings = [];
/** Selection snapshot — drag clears the live selection before drop. */
/** @type {{ range: Range, textCmp: object } | null} */
let pendingSelectionSnapshot = null;

const labelIndex = computed(() => buildCrmVariableLabelIndex(props.variables));

function labelForPath(path) {
    const clean = parseCrmVariablePath(path);
    if (clean === '') {
        return '';
    }

    return labelIndex.value.get(clean) ?? clean;
}

function decorateHtmlForEditor(html) {
    return tokensToAliasChips(html ?? '', labelIndex.value);
}

function serializeHtmlForSave(html) {
    return aliasChipsToTokens(html ?? '');
}

onMounted(() => {
    if (!containerRef.value) {
        return;
    }

    editor = grapesjs.init({
        container: containerRef.value,
        height: '100%',
        width: 'auto',
        fromElement: false,
        storageManager: false,
        noticeOnUnload: false,
        i18n: {
            locale: 'ru',
            detectLocale: false,
            messages: { ru },
        },
        plugins: [grapesjsPresetNewsletter],
        pluginsOpts: {
            [grapesjsPresetNewsletter]: {
                modalTitleImport: 'Импорт HTML',
                modalTitleExport: 'Экспорт HTML',
                modalBtnImport: 'Импорт',
                textCleanCanvas: 'Очистить холст? Все изменения будут потеряны.',
                showBlocksOnLoad: true,
            },
        },
        deviceManager: {
            devices: [
                { name: 'Desktop', width: '' },
                { name: 'Tablet', width: '768px', widthMedia: '992px' },
                { name: 'Mobile', width: '320px', widthMedia: '480px' },
            ],
        },
        canvas: {
            styles: [
                'https://fonts.googleapis.com/css2?family=Arial&display=swap',
            ],
        },
    });

    editor.on('load', () => {
        if (canvasLoaded) {
            return;
        }

        canvasLoaded = true;

        const html = props.htmlBody?.trim() ?? '';
        const css = props.cssInline?.trim() ?? '';

        if (html !== '') {
            editor.setComponents(decorateHtmlForEditor(html));
        }

        if (css !== '') {
            editor.setStyle(css);
        }

        injectCrmVariableChipStyles();
        bindCanvasVariableDrop();
    });

    editor.on('canvas:frame:load', () => {
        injectCrmVariableChipStyles();
        bindCanvasVariableDrop();
    });
});

function injectCrmVariableChipStyles() {
    if (!editor) {
        return;
    }

    const doc = editor.Canvas.getDocument?.();
    if (!doc?.head) {
        return;
    }

    const styleId = 'traklo-crm-var-chip-style';
    let styleEl = doc.getElementById(styleId);
    if (!styleEl) {
        styleEl = doc.createElement('style');
        styleEl.id = styleId;
        doc.head.appendChild(styleEl);
    }

    styleEl.textContent = crmVariableChipCanvasCss();
}

onBeforeUnmount(() => {
    unbindCanvasVariableDrop();
    editor?.destroy();
    editor = null;
});

function bindCanvasListener(doc, type, handler, capture = false) {
    if (!doc) {
        return;
    }

    doc.addEventListener(type, handler, capture);
    canvasDragBindings.push({ doc, type, handler, capture });
}

function unbindCanvasVariableDrop() {
    while (canvasDragBindings.length > 0) {
        const binding = canvasDragBindings.pop();
        binding.doc.removeEventListener(binding.type, binding.handler, binding.capture);
    }
}

function bindCanvasVariableDrop() {
    if (!editor) {
        return;
    }

    unbindCanvasVariableDrop();

    const frameDoc = editor.Canvas.getDocument();
    const canvasEl = editor.Canvas.getElement?.() ?? null;

    const onDragOver = (event) => {
        if (!isCrmVariableDragActive() && !hasCrmVariableDragTypes(event.dataTransfer)) {
            return;
        }

        // Capture live selection before the browser clears it on drop.
        refreshSelectionSnapshot();
        event.preventDefault();
        event.stopPropagation();
        if (event.dataTransfer) {
            event.dataTransfer.dropEffect = 'copy';
        }
    };

    const onDrop = (event) => {
        const fromMime = isCrmVariableDragActive() || hasCrmVariableDragTypes(event.dataTransfer);
        const token = readCrmVariableDragToken(event.dataTransfer);
        if (!fromMime && !token) {
            return;
        }

        // Always kill native/Grapes text/plain insertion for CRM drags.
        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation?.();

        if (!token) {
            clearCrmVariableDrag();
            pendingSelectionSnapshot = null;
            return;
        }

        clearCrmVariableDrag();
        placeVariableToken(token, { dropEvent: event });
        pendingSelectionSnapshot = null;
    };

    const onDragEnd = () => {
        clearCrmVariableDrag();
        // Drop runs before dragend and clears the snapshot after use;
        // also clear on cancel so a stale range cannot affect the next drop.
        pendingSelectionSnapshot = null;
    };

    // Capture phase so we beat GrapesJS / browser default text drops.
    bindCanvasListener(frameDoc, 'dragover', onDragOver, true);
    bindCanvasListener(frameDoc, 'drop', onDrop, true);
    bindCanvasListener(frameDoc, 'dragend', onDragEnd, true);

    if (canvasEl) {
        bindCanvasListener(canvasEl, 'dragover', onDragOver, true);
        bindCanvasListener(canvasEl, 'drop', onDrop, true);
    }
}

function refreshSelectionSnapshot() {
    if (!editor) {
        return;
    }

    const win = editor.Canvas.getWindow?.();
    const sel = win?.getSelection?.();
    if (!sel || sel.rangeCount === 0 || sel.isCollapsed) {
        return;
    }

    const range = sel.getRangeAt(0);
    const hostEl = range.commonAncestorContainer?.nodeType === 1
        ? range.commonAncestorContainer
        : range.commonAncestorContainer?.parentElement;
    const textCmp = findTextComponentFromElement(hostEl) ?? (
        isTextComponent(editor.getSelected()) ? editor.getSelected() : null
    );

    if (!textCmp || !range) {
        return;
    }

    try {
        pendingSelectionSnapshot = {
            range: range.cloneRange(),
            textCmp,
        };
    } catch {
        // ignore detached ranges
    }
}

function findTextComponentFromElement(el) {
    const dropCmp = componentFromElement(el);
    if (isTextComponent(dropCmp)) {
        return dropCmp;
    }

    let walk = dropCmp;
    while (walk) {
        if (isTextComponent(walk)) {
            return walk;
        }
        walk = walk.parent?.();
    }

    return null;
}

function hasCrmVariableDragTypes(dataTransfer) {
    if (!dataTransfer?.types) {
        return false;
    }

    // dragover: getData() is empty in most browsers — trust the custom MIME only
    return Array.from(dataTransfer.types).includes('application/x-traklo-crm-variable');
}

function isTextComponent(component) {
    return Boolean(component && (component.is?.('text') || component.get?.('type') === 'text'));
}

function componentFromElement(el) {
    if (!editor || !el) {
        return null;
    }

    const viaApi = editor.Components?.getComponent?.(el)
        ?? editor.DomComponents?.getComponent?.(el)
        ?? editor.Canvas?.getComponent?.(el)
        ?? null;
    if (viaApi) {
        return viaApi;
    }

    const wrapper = editor.getWrapper?.();
    if (!wrapper) {
        return null;
    }

    const catalog = [wrapper, ...(wrapper.find?.('*') ?? [])];
    let node = el.nodeType === 1 ? el : el.parentElement;

    while (node) {
        const match = catalog.find((cmp) => cmp.getEl?.() === node);
        if (match) {
            return match;
        }
        node = node.parentElement;
    }

    return null;
}

/**
 * Map drop client coords into a Range inside the canvas iframe document.
 * @param {DragEvent|null|undefined} dropEvent
 * @returns {Range|null}
 */
function rangeFromDropPoint(dropEvent) {
    if (!editor || !dropEvent) {
        return null;
    }

    const frameDoc = editor.Canvas.getDocument?.();
    if (!frameDoc) {
        return null;
    }

    let x = dropEvent.clientX;
    let y = dropEvent.clientY;

    // Drop on outer canvas chrome: convert to iframe-local coordinates.
    const eventView = dropEvent.view ?? dropEvent.target?.ownerDocument?.defaultView;
    const frameWin = frameDoc.defaultView;
    if (frameWin && eventView && eventView !== frameWin) {
        const frameEl = editor.Canvas.getFrameEl?.()
            ?? frameWin.frameElement
            ?? null;
        if (frameEl?.getBoundingClientRect) {
            const rect = frameEl.getBoundingClientRect();
            x = dropEvent.clientX - rect.left;
            y = dropEvent.clientY - rect.top;
        }
    }

    try {
        if (typeof frameDoc.caretRangeFromPoint === 'function') {
            return frameDoc.caretRangeFromPoint(x, y);
        }

        if (typeof frameDoc.caretPositionFromPoint === 'function') {
            const pos = frameDoc.caretPositionFromPoint(x, y);
            if (!pos?.offsetNode) {
                return null;
            }
            const range = frameDoc.createRange();
            range.setStart(pos.offsetNode, pos.offset);
            range.collapse(true);
            return range;
        }
    } catch {
        return null;
    }

    return null;
}

function rangeBelongsToTextComponent(range, textCmp) {
    if (!range || !textCmp) {
        return false;
    }

    const hostEl = textCmp.getEl?.() ?? textCmp.view?.el;
    if (!hostEl) {
        return false;
    }

    const node = range.commonAncestorContainer;
    if (!node) {
        return false;
    }

    if (node === hostEl || hostEl.contains(node)) {
        return true;
    }

    return false;
}

/**
 * Build a chip element (preferred) or text node with `{path}` for the canvas Range API.
 * @returns {Node|null}
 */
function createVariableInsertNode(doc, tokenOrPath) {
    if (!doc) {
        return null;
    }

    const path = parseCrmVariablePath(tokenOrPath);
    const token = formatCrmVariableToken(path);
    if (token === '') {
        return null;
    }

    const label = labelForPath(path);
    const chipHtml = buildCrmVariableChipHtml(path, label);
    if (chipHtml) {
        const wrap = doc.createElement('span');
        wrap.innerHTML = chipHtml;
        const chip = wrap.firstChild;
        if (chip) {
            return chip;
        }
    }

    return doc.createTextNode(token);
}

/**
 * Apply chip into a canvas Range (replace contents or caret insert), then sync model.
 * Does not create a new block — host text must already exist.
 * @param {string} token
 * @param {Range} range
 * @param {{ replace?: boolean }} [options]
 * @returns {boolean}
 */
function applyTokenToCanvasRange(token, range, options = {}) {
    if (!editor || !range || !token) {
        return false;
    }

    const doc = editor.Canvas.getDocument?.();
    const win = editor.Canvas.getWindow?.();
    if (!doc || !win) {
        return false;
    }

    const replace = options.replace !== false && !range.collapsed;

    try {
        if (replace) {
            range.deleteContents();
        } else if (!range.collapsed) {
            range.collapse(true);
        }

        const node = createVariableInsertNode(doc, token);
        if (!node) {
            return false;
        }

        range.insertNode(node);

        // Keep chip inline: no wrapping block; place caret after chip.
        const after = doc.createRange();
        after.setStartAfter(node);
        after.collapse(true);

        const sel = win.getSelection?.();
        sel?.removeAllRanges?.();
        sel?.addRange?.(after);

        const hostEl = node.parentElement;
        const hostCmp = findTextComponentFromElement(hostEl)
            ?? (isTextComponent(editor.getSelected()) ? editor.getSelected() : null);
        syncTextComponentFromDom(hostCmp);
        if (hostCmp) {
            editor.select(hostCmp);
        }

        return true;
    } catch {
        return false;
    }
}

function syncTextComponentFromDom(component) {
    if (!isTextComponent(component)) {
        return;
    }

    const el = component.getEl?.() ?? component.view?.el;
    if (!el) {
        return;
    }

    // Newsletter text cells often keep HTML in content
    component.set('content', el.innerHTML);
}

function markupForVariableInsert(tokenOrPath) {
    const path = parseCrmVariablePath(tokenOrPath);
    const token = formatCrmVariableToken(path);
    if (token === '') {
        return '';
    }

    const chip = buildCrmVariableChipHtml(path, labelForPath(path));
    return chip || token;
}

function appendTokenToTextComponent(component, token) {
    if (!isTextComponent(component) || !token) {
        return false;
    }

    const insert = markupForVariableInsert(token);
    if (insert === '') {
        return false;
    }

    const current = component.get('content') ?? '';
    component.set('content', `${current}${insert}`);
    editor?.select(component);
    return true;
}

function appendNewTextComponent(token, preferredParent = null) {
    if (!editor || !token) {
        return;
    }

    const insert = markupForVariableInsert(token);
    if (insert === '') {
        return;
    }

    const selected = preferredParent ?? editor.getSelected();
    const parent = selected && selected.get('droppable') ? selected : editor.getWrapper();
    const added = parent.append({
        type: 'text',
        content: insert,
        style: {
            padding: '10px',
            'font-family': 'Arial, sans-serif',
        },
    });

    const component = Array.isArray(added) ? added[0] : added;
    if (component) {
        editor.select(component);
    }
}

/**
 * @param {string} tokenOrPath token `{path}` or bare path
 * @param {{ dropEvent?: DragEvent|null }} [options]
 */
function placeVariableToken(tokenOrPath, options = {}) {
    if (!editor) {
        return;
    }

    const raw = String(tokenOrPath ?? '').trim();
    if (raw === '') {
        return;
    }

    const token = raw.startsWith('{') ? raw : formatCrmVariableToken(raw);
    if (token === '') {
        return;
    }

    const dropEvent = options.dropEvent ?? null;
    const dropTargetEl = dropEvent?.target instanceof Element
        ? dropEvent.target
        : (dropEvent?.target?.parentElement ?? null);

    const pointRange = rangeFromDropPoint(dropEvent);
    const pointHost = pointRange
        ? findTextComponentFromElement(
            pointRange.commonAncestorContainer?.nodeType === 1
                ? pointRange.commonAncestorContainer
                : pointRange.commonAncestorContainer?.parentElement,
        )
        : null;

    const dropHost = findTextComponentFromElement(dropTargetEl);
    const selected = editor.getSelected();
    const selectedHost = isTextComponent(selected) ? selected : null;
    const snap = pendingSelectionSnapshot;
    const textHost = pointHost ?? dropHost ?? snap?.textCmp ?? selectedHost ?? null;

    const replaceRange = (() => {
        if (snap?.range && textHost && rangeBelongsToTextComponent(snap.range, textHost)) {
            return snap.range;
        }
        return null;
    })();

    const mode = resolveCrmVariableDropMode({
        hasTextHost: Boolean(textHost),
        hasDropPointCaret: Boolean(pointRange && textHost && rangeBelongsToTextComponent(pointRange, textHost)),
        hasRangeSelection: Boolean(replaceRange && !replaceRange.collapsed),
        rangeInSameHost: Boolean(replaceRange && textHost && rangeBelongsToTextComponent(replaceRange, textHost)),
    });

    if (mode === 'replace-selection' && replaceRange) {
        try {
            if (applyTokenToCanvasRange(token, replaceRange.cloneRange(), { replace: true })) {
                return;
            }
        } catch {
            // fall through
        }
    }

    if (mode === 'insert-at-caret' && pointRange && textHost) {
        try {
            const caret = pointRange.cloneRange();
            caret.collapse(true);
            if (applyTokenToCanvasRange(token, caret, { replace: false })) {
                return;
            }
        } catch {
            // fall through
        }
    }

    if (textHost && appendTokenToTextComponent(textHost, token)) {
        return;
    }

    // Last resort only — empty canvas / no text host under the drop.
    appendNewTextComponent(token, dropHost ?? selectedHost);
}

function syncFromEditor() {
    if (!editor) {
        return {
            html_body: serializeHtmlForSave(props.htmlBody),
            css_inline: props.cssInline,
        };
    }

    return {
        html_body: serializeHtmlForSave(editor.getHtml()),
        css_inline: editor.getCss({ avoidProtected: true }),
    };
}

function insertVariable(path) {
    if (!editor) {
        return;
    }

    const token = formatCrmVariableToken(path);
    if (token === '') {
        return;
    }

    const selected = editor.getSelected();
    const win = editor.Canvas.getWindow?.();
    const sel = win?.getSelection?.();

    // Click with a range selection → replace inline (same UX as drop-on-selection).
    if (sel && !sel.isCollapsed && sel.rangeCount > 0) {
        try {
            const range = sel.getRangeAt(0).cloneRange();
            const host = findTextComponentFromElement(
                range.commonAncestorContainer?.nodeType === 1
                    ? range.commonAncestorContainer
                    : range.commonAncestorContainer?.parentElement,
            ) ?? (isTextComponent(selected) ? selected : null);

            if (host && rangeBelongsToTextComponent(range, host)) {
                if (applyTokenToCanvasRange(token, range, { replace: true })) {
                    return;
                }
            }
        } catch {
            // fall through to append
        }
    }

    // Collapsed caret inside selected text → insert at caret.
    if (sel && sel.isCollapsed && sel.rangeCount > 0 && isTextComponent(selected)) {
        try {
            const range = sel.getRangeAt(0).cloneRange();
            if (rangeBelongsToTextComponent(range, selected)) {
                if (applyTokenToCanvasRange(token, range, { replace: false })) {
                    return;
                }
            }
        } catch {
            // fall through
        }
    }

    if (isTextComponent(selected) && appendTokenToTextComponent(selected, token)) {
        return;
    }

    appendNewTextComponent(token, selected);
}

/**
 * Replace canvas content (e.g. after .eml import).
 * @param {{ html_body?: string, css_inline?: string|null }} payload
 */
function loadContent(payload = {}) {
    const html = typeof payload.html_body === 'string' ? payload.html_body : '';
    const css = typeof payload.css_inline === 'string' ? payload.css_inline : '';

    if (!editor) {
        return false;
    }

    editor.setComponents(decorateHtmlForEditor(html));
    editor.setStyle(css);
    injectCrmVariableChipStyles();

    return true;
}

defineExpose({
    syncFromEditor,
    insertVariable,
    loadContent,
});
</script>

<style>
.proposal-grapes-root {
    --proposal-gjs-border: #e4e4e7;
    --proposal-gjs-muted: #71717a;
    --proposal-gjs-panel: #ffffff;
    --proposal-gjs-panel-soft: #f8fafc;
    --proposal-gjs-text: #27272a;
    --proposal-gjs-accent: #059669;
    --proposal-gjs-accent-soft: #ecfdf5;
    /* Единая ширина правой колонки для всех панелей GrapesJS (commands / options / views) */
    --gjs-left-width: 14rem;
    --proposal-gjs-view-tabs-height: 2.75rem;
    min-height: 28rem;
    height: 100%;
}

.proposal-grapes-root .gjs-editor {
    height: 100% !important;
    min-height: 28rem;
    border: 0;
    background: var(--proposal-gjs-panel-soft);
    color: var(--proposal-gjs-text);
    font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
}

/* Кнопки тулбара не вылезают на вкладки блоков справа */
.proposal-grapes-root .gjs-pn-commands {
    overflow: hidden;
}

.proposal-grapes-root .gjs-pn-commands .gjs-pn-buttons {
    flex-wrap: wrap;
    justify-content: flex-start;
    gap: 1px;
}

.proposal-grapes-root .gjs-pn-options {
    max-width: calc(100% - var(--gjs-left-width));
}

.proposal-grapes-root .gjs-pn-views {
    display: block;
    height: var(--proposal-gjs-view-tabs-height);
    z-index: 5;
    top: var(--gjs-canvas-top, 40px);
    border-bottom-color: var(--proposal-gjs-border);
    background: rgba(255, 255, 255, 0.98);
}

.proposal-grapes-root .gjs-pn-views-container {
    padding-top: calc(var(--gjs-canvas-top, 40px) + var(--proposal-gjs-view-tabs-height) + 0.5rem) !important;
    box-shadow: none;
    border-left: 1px solid var(--proposal-gjs-border);
}

.proposal-grapes-root .gjs-one-bg {
    background-color: var(--proposal-gjs-panel);
}

.proposal-grapes-root .gjs-two-color {
    color: #52525b;
}

.proposal-grapes-root .gjs-three-bg {
    background-color: var(--proposal-gjs-accent);
}

.proposal-grapes-root .gjs-four-color,
.proposal-grapes-root .gjs-four-color-h:hover {
    color: var(--proposal-gjs-accent);
}

.proposal-grapes-root .gjs-pn-panels {
    border-bottom: 1px solid var(--proposal-gjs-border);
    background: rgba(255, 255, 255, 0.96);
    box-shadow: none;
}

.proposal-grapes-root .gjs-pn-panel {
    background: transparent;
    box-shadow: none;
    padding: 3px 4px;
}

.proposal-grapes-root .gjs-pn-btn {
    margin: 1px;
    min-height: 26px;
    min-width: 26px;
    padding: 3px;
    border-radius: 0.5rem;
    font-size: 15px;
    color: #71717a;
}

.proposal-grapes-root .gjs-pn-btn:hover,
.proposal-grapes-root .gjs-pn-btn.gjs-pn-active {
    background: var(--proposal-gjs-accent-soft);
    color: #047857;
    box-shadow: inset 0 0 0 1px #a7f3d0;
}

.proposal-grapes-root .gjs-cv-canvas {
    background: #f4f4f5;
}

.proposal-grapes-root .gjs-cv-canvas__frames {
    background: #f8fafc;
}

.proposal-grapes-root .gjs-blocks-c {
    gap: 0.5rem;
    padding: 0.75rem;
    background: #f8fafc;
}

.proposal-grapes-root .gjs-block {
    width: calc(50% - 0.5rem);
    min-height: 4.25rem;
    margin: 0;
    border: 1px solid var(--proposal-gjs-border);
    border-radius: 1rem;
    background: #fff;
    color: #3f3f46;
    box-shadow: none;
    transition: border-color 120ms ease, color 120ms ease, transform 120ms ease;
}

.proposal-grapes-root .gjs-block:hover {
    transform: translateY(-1px);
    border-color: #34d399;
    color: #047857;
}

.proposal-grapes-root .gjs-block-label {
    font-size: 0.68rem;
    line-height: 1.15;
}

.proposal-grapes-root .gjs-category-title,
.proposal-grapes-root .gjs-sm-sector-title,
.proposal-grapes-root .gjs-trt-trait__wrp,
.proposal-grapes-root .gjs-clm-tags {
    border-color: var(--proposal-gjs-border);
    background: #f8fafc;
    color: #3f3f46;
}

.proposal-grapes-root .gjs-sm-sector,
.proposal-grapes-root .gjs-trt-traits {
    border-color: var(--proposal-gjs-border);
    background: #fff;
}

.proposal-grapes-root .gjs-sm-label,
.proposal-grapes-root .gjs-layer-title,
.proposal-grapes-root .gjs-trt-trait__label {
    color: #52525b;
}

.proposal-grapes-root .gjs-field,
.proposal-grapes-root .gjs-field input,
.proposal-grapes-root .gjs-field select,
.proposal-grapes-root .gjs-field textarea {
    border-color: var(--proposal-gjs-border);
    border-radius: 0.625rem;
    background: #f4f4f5;
    color: #27272a;
}

.proposal-grapes-root .gjs-rte-toolbar,
.proposal-grapes-root .gjs-toolbar {
    border: 1px solid rgba(39, 39, 42, 0.08);
    border-radius: 0.75rem;
    background: #18181b;
    box-shadow: 0 16px 40px rgba(15, 23, 42, 0.16);
}

.proposal-grapes-root .gjs-resizer-h {
    border-color: var(--proposal-gjs-accent);
}

.proposal-grapes-root .gjs-selected {
    outline-color: var(--proposal-gjs-accent) !important;
}

.dark .proposal-grapes-root .gjs-cv-canvas {
    background: #27272a;
}

.dark .proposal-grapes-root {
    --proposal-gjs-border: #3f3f46;
    --proposal-gjs-muted: #a1a1aa;
    --proposal-gjs-panel: #18181b;
    --proposal-gjs-panel-soft: #09090b;
    --proposal-gjs-text: #e4e4e7;
    --proposal-gjs-accent: #34d399;
    --proposal-gjs-accent-soft: rgba(6, 78, 59, 0.42);
}

.dark .proposal-grapes-root .gjs-pn-panels {
    background: rgba(24, 24, 27, 0.96);
}

.dark .proposal-grapes-root .gjs-pn-views {
    background: rgba(24, 24, 27, 0.98);
}

.dark .proposal-grapes-root .gjs-two-color,
.dark .proposal-grapes-root .gjs-pn-btn,
.dark .proposal-grapes-root .gjs-sm-label,
.dark .proposal-grapes-root .gjs-layer-title,
.dark .proposal-grapes-root .gjs-trt-trait__label {
    color: #d4d4d8;
}

.dark .proposal-grapes-root .gjs-pn-btn:hover,
.dark .proposal-grapes-root .gjs-pn-btn.gjs-pn-active {
    color: #a7f3d0;
    box-shadow: inset 0 0 0 1px rgba(52, 211, 153, 0.35);
}

.dark .proposal-grapes-root .gjs-cv-canvas__frames,
.dark .proposal-grapes-root .gjs-blocks-c,
.dark .proposal-grapes-root .gjs-category-title,
.dark .proposal-grapes-root .gjs-sm-sector-title,
.dark .proposal-grapes-root .gjs-trt-trait__wrp,
.dark .proposal-grapes-root .gjs-clm-tags {
    background: #09090b;
    color: #e4e4e7;
}

.dark .proposal-grapes-root .gjs-block,
.dark .proposal-grapes-root .gjs-sm-sector,
.dark .proposal-grapes-root .gjs-trt-traits {
    background: #18181b;
    color: #e4e4e7;
}

.dark .proposal-grapes-root .gjs-field,
.dark .proposal-grapes-root .gjs-field input,
.dark .proposal-grapes-root .gjs-field select,
.dark .proposal-grapes-root .gjs-field textarea {
    background: #27272a;
    color: #f4f4f5;
}
</style>
