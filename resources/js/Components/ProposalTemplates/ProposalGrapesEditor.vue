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
    CRM_VAR_CHIP_ATTR,
    CRM_VAR_CHIP_CLASS,
    aliasChipsToTokens,
    buildCrmVariableChipHtml,
    buildCrmVariableLabelIndex,
    crmVariableChipCanvasCss,
    insertChipIntoHtml,
    parseCrmVariablePath,
    tokensToAliasChips,
} from '@/support/crmVariableAlias.js';
import {
    clearCrmVariableDrag,
    formatCrmVariableToken,
    isCrmVariableDragActive,
    readCrmVariableDragToken,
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
/** @type {{ range: Range, textCmp: object, selectedText: string } | null} */
let pendingSelectionSnapshot = null;
/** Last dragover point inside the canvas iframe (viewport coords). */
/** @type {{ x: number, y: number, at: number } | null} */
let lastCanvasDragPoint = null;
/** True after a canvas drop handler already inserted for this drag. */
let canvasDropHandled = false;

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

    registerCrmVarComponentType(editor);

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

function registerCrmVarComponentType(ed) {
    if (!ed?.DomComponents || ed.DomComponents.getType('crm-var')) {
        return;
    }

    ed.DomComponents.addType('crm-var', {
        isComponent: (el) => {
            if (el?.nodeType === 1 && el.getAttribute?.(CRM_VAR_CHIP_ATTR)) {
                return { type: 'crm-var' };
            }
            return false;
        },
        model: {
            defaults: {
                tagName: 'span',
                type: 'crm-var',
                droppable: false,
                draggable: false,
                editable: false,
                highlightable: true,
                selectable: true,
                hoverable: true,
                layerable: false,
                stylable: false,
                attributes: {
                    class: CRM_VAR_CHIP_CLASS,
                    contenteditable: 'false',
                },
            },
        },
    });
}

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

function setCrmVarDragging(active) {
    const on = Boolean(active);
    document.body?.classList?.toggle('traklo-crm-var-dragging', on);
    containerRef.value?.classList?.toggle('traklo-crm-var-dragging', on);

    const frameDoc = editor?.Canvas?.getDocument?.();
    frameDoc?.body?.classList?.toggle('traklo-crm-var-dragging', on);
    // Re-inject so sorter-hide rules are present even if frame reloaded mid-drag.
    if (on) {
        injectCrmVariableChipStyles();
    }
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
        rememberCanvasDragPoint(event);
        event.preventDefault();
        event.stopPropagation();
        if (event.dataTransfer) {
            event.dataTransfer.dropEffect = 'copy';
        }
    };

    const onDrop = (event) => {
        if (!isCrmVariableDragActive() && !hasCrmVariableDragTypes(event.dataTransfer)) {
            return;
        }

        // Kill native/Grapes text/plain + block-sorter insertion for CRM drags.
        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation?.();

        rememberCanvasDragPoint(event);
        const token = readCrmVariableDragToken(event.dataTransfer);
        if (!token) {
            return;
        }

        const point = mapEventToFramePoint(event) ?? lastCanvasDragPoint;
        const ok = placeVariableAtFramePoint(token, point?.x, point?.y);
        if (ok) {
            canvasDropHandled = true;
        }
        pendingSelectionSnapshot = null;
    };

    const onSelectionChange = () => {
        refreshSelectionSnapshot();
    };

    // Capture phase so we beat GrapesJS / browser default text drops.
    bindCanvasListener(frameDoc, 'dragover', onDragOver, true);
    bindCanvasListener(frameDoc, 'drop', onDrop, true);
    bindCanvasListener(frameDoc, 'selectionchange', onSelectionChange, false);
    bindCanvasListener(frameDoc, 'mouseup', onSelectionChange, false);
    bindCanvasListener(frameDoc, 'keyup', onSelectionChange, false);

    if (canvasEl) {
        bindCanvasListener(canvasEl, 'dragover', onDragOver, true);
        bindCanvasListener(canvasEl, 'drop', onDrop, true);
    }
}

/** Call at sidebar dragstart — snapshot canvas selection before it clears. */
function prepareCrmVariableDrag() {
    canvasDropHandled = false;
    lastCanvasDragPoint = null;
    refreshSelectionSnapshot();
    setCrmVarDragging(true);
}

/**
 * Finish a CRM variable drag from the sidebar button's dragend.
 * Iframe `drop` often never delivers custom MIME / never fires — dragend on the
 * source is the reliable completion signal.
 * @returns {boolean}
 */
function completeCrmVariableDrag() {
    try {
        if (canvasDropHandled) {
            canvasDropHandled = false;
            lastCanvasDragPoint = null;
            pendingSelectionSnapshot = null;
            clearCrmVariableDrag();
            return true;
        }

        const token = readCrmVariableDragToken(null);
        const point = lastCanvasDragPoint;
        lastCanvasDragPoint = null;
        canvasDropHandled = false;

        if (!token || !point || (Date.now() - point.at) > 1500) {
            pendingSelectionSnapshot = null;
            clearCrmVariableDrag();
            return false;
        }

        const ok = placeVariableAtFramePoint(token, point.x, point.y);
        pendingSelectionSnapshot = null;
        clearCrmVariableDrag();
        return ok;
    } finally {
        setCrmVarDragging(false);
    }
}

function rememberCanvasDragPoint(event) {
    const point = mapEventToFramePoint(event);
    if (!point) {
        return;
    }

    lastCanvasDragPoint = { ...point, at: Date.now() };
}

/**
 * @param {DragEvent|MouseEvent} event
 * @returns {{ x: number, y: number } | null}
 */
function mapEventToFramePoint(event) {
    if (!editor || !event) {
        return null;
    }

    const frameDoc = editor.Canvas.getDocument?.();
    if (!frameDoc) {
        return null;
    }

    let x = event.clientX;
    let y = event.clientY;
    const eventView = event.view ?? event.target?.ownerDocument?.defaultView;
    const frameWin = frameDoc.defaultView;

    if (frameWin && eventView && eventView !== frameWin) {
        const frameEl = editor.Canvas.getFrameEl?.() ?? frameWin.frameElement ?? null;
        if (frameEl?.getBoundingClientRect) {
            const rect = frameEl.getBoundingClientRect();
            x = event.clientX - rect.left;
            y = event.clientY - rect.top;
        }
    }

    return { x, y };
}

/**
 * Snapshot canvas caret or selection (including collapsed caret).
 * Needed because clicking/dragging from the sidebar steals focus from the iframe.
 */
function refreshSelectionSnapshot() {
    if (!editor) {
        return;
    }

    const win = editor.Canvas.getWindow?.();
    const sel = win?.getSelection?.();
    if (!sel || sel.rangeCount === 0) {
        return;
    }

    const range = sel.getRangeAt(0);
    const hostEl = range.commonAncestorContainer?.nodeType === 1
        ? range.commonAncestorContainer
        : range.commonAncestorContainer?.parentElement;
    const textCmp = findTextComponentFromElement(hostEl) ?? (
        isTextComponent(editor.getSelected()) ? editor.getSelected() : null
    );

    if (!textCmp || !rangeBelongsToTextComponent(range, textCmp)) {
        return;
    }

    try {
        pendingSelectionSnapshot = {
            range: range.cloneRange(),
            textCmp,
            selectedText: sel.isCollapsed ? '' : String(range.toString() ?? ''),
            collapsed: Boolean(sel.isCollapsed),
        };
    } catch {
        // ignore detached ranges
    }
}

/** Public: call on sidebar pointerdown before focus leaves the canvas. */
function snapshotCanvasCaret() {
    refreshSelectionSnapshot();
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
 * @param {number} x iframe viewport X
 * @param {number} y iframe viewport Y
 * @returns {Range|null}
 */
function rangeFromFramePoint(x, y) {
    if (!editor || !Number.isFinite(x) || !Number.isFinite(y)) {
        return null;
    }

    const frameDoc = editor.Canvas.getDocument?.();
    if (!frameDoc) {
        return null;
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

    return node === hostEl || hostEl.contains(node);
}

/**
 * Find a text component under iframe point, skipping Grapes sorter overlays.
 * @param {number} x
 * @param {number} y
 */
function textComponentAtFramePoint(x, y) {
    if (!editor || !Number.isFinite(x) || !Number.isFinite(y)) {
        return null;
    }

    const frameDoc = editor.Canvas.getDocument?.();
    if (!frameDoc) {
        return null;
    }

    const stack = typeof frameDoc.elementsFromPoint === 'function'
        ? frameDoc.elementsFromPoint(x, y)
        : [frameDoc.elementFromPoint(x, y)].filter(Boolean);

    for (const el of stack) {
        if (!(el instanceof Element)) {
            continue;
        }
        // Skip GrapesUI chrome that sometimes paints into the frame
        if (el.classList?.contains('gjs-sorter') || el.closest?.('.gjs-sorter')) {
            continue;
        }
        const host = findTextComponentFromElement(el);
        if (host) {
            return host;
        }
    }

    return nearestTextComponent(x, y);
}

function nearestTextComponent(x, y) {
    if (!editor) {
        return null;
    }

    const wrapper = editor.getWrapper?.();
    if (!wrapper) {
        return null;
    }

    const candidates = [wrapper, ...(wrapper.find?.('*') ?? [])].filter(isTextComponent);
    let best = null;
    let bestDist = Infinity;

    for (const cmp of candidates) {
        const el = cmp.getEl?.() ?? cmp.view?.el;
        if (!el?.getBoundingClientRect) {
            continue;
        }
        const rect = el.getBoundingClientRect();
        const cx = Math.max(rect.left, Math.min(x, rect.right));
        const cy = Math.max(rect.top, Math.min(y, rect.bottom));
        const dist = Math.hypot(x - cx, y - cy);
        if (dist < bestDist) {
            bestDist = dist;
            best = cmp;
        }
    }

    // Accept near-misses (sorter gap between lines) within ~48px.
    return bestDist <= 48 ? best : null;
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
 * Grapes newsletter text often keeps real markup on the DOM while model `content`
 * is empty / stale. Always read/write via the element, then sync the model.
 */
function getTextComponentHtml(component) {
    if (!component) {
        return '';
    }

    const el = component.getEl?.() ?? component.view?.el;
    if (el && typeof el.innerHTML === 'string') {
        return el.innerHTML;
    }

    return String(component.get?.('content') ?? '');
}

function setTextComponentHtml(component, html) {
    if (!isTextComponent(component)) {
        return false;
    }

    const next = String(html ?? '');
    const el = component.getEl?.() ?? component.view?.el;

    // Drop child component models that would fight a content HTML rewrite.
    try {
        const kids = typeof component.components === 'function' ? component.components() : null;
        if (kids && typeof kids.length === 'number' && kids.length > 0 && typeof kids.reset === 'function') {
            kids.reset();
        }
    } catch {
        // ignore
    }

    if (el) {
        el.innerHTML = next;
    }

    component.set('content', next);
    editor?.select(component);
    return true;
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

/**
 * HTML-string fallback when a live Range is unavailable (focus left the iframe).
 * Word rules only: replace `selectedText`, or insert at `atPlainOffset`.
 * @returns {boolean}
 */
function insertChipIntoTextComponent(component, token, options = {}) {
    if (!isTextComponent(component) || !token) {
        return false;
    }

    const chip = markupForVariableInsert(token);
    if (chip === '') {
        return false;
    }

    const before = getTextComponentHtml(component);
    if (before === '' && !component.getEl?.()) {
        return false;
    }

    const selectedText = String(options.selectedText ?? '');
    const atPlainOffset = options.atPlainOffset;
    if (selectedText === '' && !Number.isFinite(atPlainOffset)) {
        return false;
    }

    const { html, changed } = insertChipIntoHtml(before, chip, {
        selectedText: selectedText || undefined,
        atPlainOffset,
    });

    if (!changed || html === before) {
        return false;
    }

    // Guard: never replace a non-empty paragraph with chip-only markup.
    if (before.trim() !== '' && html.trim() === chip.trim()) {
        return false;
    }

    return setTextComponentHtml(component, html);
}

/**
 * Visible-text offset of a collapsed caret inside a text component (for HTML fallback).
 * @returns {number} plain offset or -1
 */
function plainOffsetFromRangeInComponent(component, range) {
    if (!component || !range || !range.collapsed) {
        return -1;
    }

    const hostEl = component.getEl?.() ?? component.view?.el;
    if (!hostEl || !hostEl.contains(range.startContainer)) {
        return -1;
    }

    try {
        const pre = range.cloneRange();
        pre.selectNodeContents(hostEl);
        pre.setEnd(range.startContainer, range.startOffset);
        return String(pre.toString() ?? '').length;
    } catch {
        return -1;
    }
}

/**
 * Range/DOM insert of the chip span, then sync model from the host element.
 * Rolls back the host HTML if insert/sync fails after a destructive replace.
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

    const hostHint = options.textHost ?? null;
    const hostCmp = hostHint
        ?? findTextComponentFromElement(
            range.commonAncestorContainer?.nodeType === 1
                ? range.commonAncestorContainer
                : range.commonAncestorContainer?.parentElement,
        );
    const hostEl = hostCmp?.getEl?.() ?? hostCmp?.view?.el ?? null;
    const beforeHtml = hostEl ? hostEl.innerHTML : null;
    const replace = Boolean(options.replace) && !range.collapsed;

    try {
        const node = createVariableInsertNode(doc, token);
        if (!node) {
            return false;
        }

        if (replace) {
            range.deleteContents();
        } else if (!range.collapsed) {
            range.collapse(true);
        }

        range.insertNode(node);

        if (!hostCmp || !hostEl) {
            // Cannot sync — undo DOM mutation if we still have the node.
            node.parentNode?.removeChild(node);
            return false;
        }

        // Sync from live DOM (source of truth), not stale model content.
        setTextComponentHtml(hostCmp, hostEl.innerHTML);

        try {
            const after = doc.createRange();
            after.setStartAfter(node);
            after.collapse(true);
            const sel = win.getSelection?.();
            sel?.removeAllRanges?.();
            sel?.addRange?.(after);
        } catch {
            // selection restore is best-effort
        }

        return true;
    } catch {
        if (hostCmp && beforeHtml !== null) {
            setTextComponentHtml(hostCmp, beforeHtml);
        }
        return false;
    }
}

/**
 * Word-like insert at drop point / caret / selection.
 * Never creates a new Grapes text block; never wipes a whole paragraph.
 * @param {string} tokenOrPath
 * @param {number} [x]
 * @param {number} [y]
 * @returns {boolean}
 */
function placeVariableAtFramePoint(tokenOrPath, x, y) {
    if (!editor) {
        return false;
    }

    const raw = String(tokenOrPath ?? '').trim();
    if (raw === '') {
        return false;
    }

    const token = raw.startsWith('{') ? raw : formatCrmVariableToken(raw);
    if (token === '') {
        return false;
    }

    const selected = editor.getSelected();
    const selectedHost = isTextComponent(selected) ? selected : null;
    const snap = pendingSelectionSnapshot;

    const pointHost = Number.isFinite(x) && Number.isFinite(y)
        ? textComponentAtFramePoint(x, y)
        : null;
    const textHost = pointHost ?? snap?.textCmp ?? selectedHost ?? null;
    if (!textHost) {
        return false;
    }

    const pointRange = Number.isFinite(x) && Number.isFinite(y)
        ? rangeFromFramePoint(x, y)
        : null;

    const snapRange = (snap?.range && rangeBelongsToTextComponent(snap.range, textHost))
        ? snap.range
        : null;
    const snapHasSelection = Boolean(snapRange && !snapRange.collapsed && String(snap.selectedText ?? '') !== '');

    // 1) Selection replace (Word): drop on / near a prior selection in this host.
    if (snapHasSelection) {
        try {
            if (applyTokenToCanvasRange(token, snapRange.cloneRange(), {
                replace: true,
                textHost,
            })) {
                return true;
            }
        } catch {
            // fall through to HTML fallback
        }
        if (insertChipIntoTextComponent(textHost, token, {
            selectedText: String(snap.selectedText ?? ''),
        })) {
            return true;
        }
    }

    // 2) Caret insert at drop point (Word).
    if (pointRange && rangeBelongsToTextComponent(pointRange, textHost)) {
        try {
            const caret = pointRange.cloneRange();
            caret.collapse(true);
            if (applyTokenToCanvasRange(token, caret, {
                replace: false,
                textHost,
            })) {
                return true;
            }
        } catch {
            // fall through
        }
        const offset = plainOffsetFromRangeInComponent(textHost, pointRange);
        if (offset >= 0 && insertChipIntoTextComponent(textHost, token, { atPlainOffset: offset })) {
            return true;
        }
    }

    // 3) Prior collapsed caret snapshot (drag started after selecting a caret).
    if (snapRange?.collapsed) {
        try {
            if (applyTokenToCanvasRange(token, snapRange.cloneRange(), {
                replace: false,
                textHost,
            })) {
                return true;
            }
        } catch {
            // fall through
        }
        const offset = plainOffsetFromRangeInComponent(textHost, snapRange);
        if (offset >= 0 && insertChipIntoTextComponent(textHost, token, { atPlainOffset: offset })) {
            return true;
        }
    }

    return false;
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

    // Prefer caret/selection snapshotted on sidebar pointerdown (before focus steal).
    refreshSelectionSnapshot();
    const snap = pendingSelectionSnapshot;
    const selected = editor.getSelected();
    const textHost = snap?.textCmp
        ?? (isTextComponent(selected) ? selected : null);
    if (!textHost) {
        return;
    }

    const win = editor.Canvas.getWindow?.();
    const sel = win?.getSelection?.();
    let liveRange = null;
    if (sel && sel.rangeCount > 0) {
        try {
            const range = sel.getRangeAt(0);
            if (rangeBelongsToTextComponent(range, textHost)) {
                liveRange = range;
            }
        } catch {
            liveRange = null;
        }
    }

    const range = liveRange ?? snap?.range ?? null;
    if (range && rangeBelongsToTextComponent(range, textHost)) {
        const replace = !range.collapsed;
        try {
            if (applyTokenToCanvasRange(token, range.cloneRange(), {
                replace,
                textHost,
            })) {
                pendingSelectionSnapshot = null;
                return;
            }
        } catch {
            // fall through to HTML fallback
        }

        if (replace) {
            const selectedText = String(range.toString() ?? snap?.selectedText ?? '');
            if (selectedText !== '' && insertChipIntoTextComponent(textHost, token, { selectedText })) {
                pendingSelectionSnapshot = null;
                return;
            }
        } else {
            const offset = plainOffsetFromRangeInComponent(textHost, range);
            if (offset >= 0 && insertChipIntoTextComponent(textHost, token, { atPlainOffset: offset })) {
                pendingSelectionSnapshot = null;
                return;
            }
        }
    }

    // Last HTML fallback from snapshot only (never wipe / never new block).
    if (snap?.selectedText) {
        insertChipIntoTextComponent(textHost, token, { selectedText: snap.selectedText });
    }
    pendingSelectionSnapshot = null;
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
    prepareCrmVariableDrag,
    completeCrmVariableDrag,
    snapshotCanvasCaret,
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
