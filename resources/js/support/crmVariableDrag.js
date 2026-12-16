/**
 * Drag payload helpers for CRM variables → GrapesJS KP editor.
 * Keep DOM/GrapesJS out of here so insert-mode rules stay testable.
 */

export const CRM_VARIABLE_MIME = 'application/x-traklo-crm-variable';

/**
 * In-memory drag payload. Required because custom MIME / getData often fails
 * when dropping from the parent page into the GrapesJS canvas iframe — and
 * text/plain is intentionally NOT `{path}` (avoids raw tails).
 * @type {{ path: string, label: string } | null}
 */
let activeCrmVariableDrag = null;

export function isCrmVariableDragActive() {
    return activeCrmVariableDrag !== null;
}

/**
 * @returns {{ path: string, label: string } | null}
 */
export function getActiveCrmVariableDrag() {
    return activeCrmVariableDrag;
}

export function formatCrmVariableToken(path) {
    const clean = String(path ?? '').trim();
    if (clean === '') {
        return '';
    }

    return `{${clean}}`;
}

/**
 * @param {DataTransfer|null|undefined} dataTransfer
 * @param {string} path
 * @param {{ label?: string }} [options]
 *   Prefer human label for text/plain so a native/browser drop never leaves a raw `{path}` tail.
 *   Path always travels in CRM_VARIABLE_MIME + in-memory active drag.
 */
export function writeCrmVariableDrag(dataTransfer, path, options = {}) {
    const cleanPath = String(path ?? '').trim();
    if (cleanPath === '') {
        return;
    }

    const label = String(options?.label ?? '').trim();
    activeCrmVariableDrag = { path: cleanPath, label };

    if (!dataTransfer) {
        return;
    }

    dataTransfer.effectAllowed = 'copy';
    try {
        dataTransfer.setData(CRM_VARIABLE_MIME, cleanPath);
    } catch {
        // some browsers reject custom MIME
    }
    // Never put `{path}` in text/plain — GrapesJS/browser default drop leaves raw tails.
    try {
        dataTransfer.setData('text/plain', label || cleanPath);
    } catch {
        // ignore
    }
}

export function clearCrmVariableDrag() {
    activeCrmVariableDrag = null;
}

/**
 * @param {DataTransfer|null|undefined} dataTransfer
 * @returns {string} token like `{path}` or ''
 */
export function readCrmVariableDragToken(dataTransfer) {
    if (dataTransfer) {
        try {
            const path = dataTransfer.getData(CRM_VARIABLE_MIME)?.trim();
            if (path) {
                return formatCrmVariableToken(path);
            }
        } catch {
            // getData can throw for restricted types
        }

        try {
            // Legacy / fallback only — new drags put alias (or bare path) in text/plain.
            const plain = dataTransfer.getData('text/plain')?.trim() ?? '';
            if (/^\{[^{}]+\}$/.test(plain)) {
                return plain;
            }
        } catch {
            // ignore
        }
    }

    if (activeCrmVariableDrag?.path) {
        return formatCrmVariableToken(activeCrmVariableDrag.path);
    }

    return '';
}

/**
 * Decide how to place a CRM variable token into the canvas (selection-centric).
 *
 * @param {{
 *   hasRangeSelection: boolean,
 *   hasCollapsedCaret: boolean,
 *   dropOnOrNearSelectedText: boolean,
 * }} ctx
 * @returns {'replace-selection'|'insert-at-caret'|'append-selected'|'insert-new'}
 */
export function resolveCrmVariableInsertMode(ctx) {
    const hasRange = Boolean(ctx?.hasRangeSelection);
    const hasCaret = Boolean(ctx?.hasCollapsedCaret);
    const nearSelected = Boolean(ctx?.dropOnOrNearSelectedText);

    if (hasRange && nearSelected) {
        return 'replace-selection';
    }

    if (hasCaret && nearSelected) {
        return 'insert-at-caret';
    }

    if (hasRange) {
        return 'replace-selection';
    }

    if (hasCaret) {
        return 'insert-at-caret';
    }

    if (nearSelected) {
        return 'append-selected';
    }

    return 'insert-new';
}

/**
 * Prefer true inline drop: replace selection in the same text host, else caret-at-point,
 * else append into that host. New block only when no text host exists.
 *
 * @param {{
 *   hasTextHost: boolean,
 *   hasDropPointCaret: boolean,
 *   hasRangeSelection: boolean,
 *   rangeInSameHost: boolean,
 * }} ctx
 * @returns {'replace-selection'|'insert-at-caret'|'append-host'|'insert-new'}
 */
export function resolveCrmVariableDropMode(ctx) {
    const hasHost = Boolean(ctx?.hasTextHost);
    const hasPointCaret = Boolean(ctx?.hasDropPointCaret);
    const hasRange = Boolean(ctx?.hasRangeSelection);
    const rangeInHost = Boolean(ctx?.rangeInSameHost);

    if (hasHost && hasRange && rangeInHost) {
        return 'replace-selection';
    }

    if (hasHost && hasPointCaret) {
        return 'insert-at-caret';
    }

    if (hasHost) {
        return 'append-host';
    }

    return 'insert-new';
}
