/**
 * Drag payload helpers for CRM variables → GrapesJS KP editor.
 * Keep DOM/GrapesJS out of here so insert-mode rules stay testable.
 */

export const CRM_VARIABLE_MIME = 'application/x-traklo-crm-variable';

/** Set while a CRM variable chip is being dragged (dragover cannot read DataTransfer). */
let activeCrmVariableDrag = false;

export function isCrmVariableDragActive() {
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
 */
export function writeCrmVariableDrag(dataTransfer, path) {
    if (!dataTransfer) {
        return;
    }

    const token = formatCrmVariableToken(path);
    if (token === '') {
        return;
    }

    activeCrmVariableDrag = true;
    dataTransfer.effectAllowed = 'copy';
    dataTransfer.setData(CRM_VARIABLE_MIME, path);
    dataTransfer.setData('text/plain', token);
}

export function clearCrmVariableDrag() {
    activeCrmVariableDrag = false;
}

/**
 * @param {DataTransfer|null|undefined} dataTransfer
 * @returns {string} token like `{path}` or ''
 */
export function readCrmVariableDragToken(dataTransfer) {
    if (!dataTransfer) {
        return '';
    }

    const path = dataTransfer.getData(CRM_VARIABLE_MIME)?.trim();
    if (path) {
        return formatCrmVariableToken(path);
    }

    const plain = dataTransfer.getData('text/plain')?.trim() ?? '';
    if (/^\{[^{}]+\}$/.test(plain)) {
        return plain;
    }

    return '';
}

/**
 * Decide how to place a CRM variable token into the canvas.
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
