/**
 * CRM variable display aliases for KP GrapesJS editor.
 * Editor shows Russian labels; saved/merged HTML keeps `{path}` tokens.
 */

import { formatCrmVariableToken } from './crmVariableDrag.js';

export { formatCrmVariableToken };

export const CRM_VAR_CHIP_ATTR = 'data-crm-var';
export const CRM_VAR_CHIP_CLASS = 'traklo-crm-var';

/**
 * @param {string} tokenOrPath `{path}` or bare path
 * @returns {string} bare path or ''
 */
export function parseCrmVariablePath(tokenOrPath) {
    const raw = String(tokenOrPath ?? '').trim();
    if (raw === '') {
        return '';
    }

    const wrapped = raw.match(/^\{([^{}]+)\}$/);
    if (wrapped) {
        return wrapped[1].trim();
    }

    return raw;
}

/**
 * @param {Iterable<{ path?: string, label?: string }>|Record<string, string>|null|undefined} variables
 * @returns {Map<string, string>}
 */
export function buildCrmVariableLabelIndex(variables) {
    const index = new Map();

    if (!variables) {
        return index;
    }

    if (typeof variables === 'object' && !Array.isArray(variables) && !(Symbol.iterator in Object(variables))) {
        for (const [path, label] of Object.entries(variables)) {
            const cleanPath = String(path ?? '').trim();
            if (cleanPath === '') {
                continue;
            }
            index.set(cleanPath, String(label ?? cleanPath).trim() || cleanPath);
        }
        return index;
    }

    for (const row of variables) {
        const path = String(row?.path ?? '').trim();
        if (path === '') {
            continue;
        }
        const label = String(row?.label ?? path).trim() || path;
        index.set(path, label);
    }

    return index;
}

/**
 * @param {string} path
 * @param {string} [label]
 * @returns {string} chip HTML (empty if path empty)
 */
export function buildCrmVariableChipHtml(path, label) {
    const cleanPath = parseCrmVariablePath(path);
    if (cleanPath === '') {
        return '';
    }

    const display = String(label ?? cleanPath).trim() || cleanPath;
    const safePath = escapeHtmlAttr(cleanPath);
    const safeLabel = escapeHtmlText(display);

    return (
        `<span class="${CRM_VAR_CHIP_CLASS}" ${CRM_VAR_CHIP_ATTR}="${safePath}"`
        + ' contenteditable="false"'
        + ` title="{${safePath}}">${safeLabel}</span>`
    );
}

/**
 * Replace `{path}` tokens with alias chips where a label is known.
 * Unknown tokens stay as `{path}`.
 *
 * @param {string} html
 * @param {Map<string, string>|Record<string, string>|Iterable<{path?: string, label?: string}>} labels
 * @returns {string}
 */
export function tokensToAliasChips(html, labels) {
    const source = String(html ?? '');
    if (source === '') {
        return '';
    }

    const index = labels instanceof Map ? labels : buildCrmVariableLabelIndex(labels);

    return source.replace(/\{([a-z0-9_.]+)\}/gi, (match, path) => {
        const cleanPath = String(path).trim();
        const label = index.get(cleanPath);
        if (!label) {
            return match;
        }

        return buildCrmVariableChipHtml(cleanPath, label);
    });
}

/**
 * Replace alias chips with `{path}` merge tokens. Leaves unknown markup alone.
 *
 * @param {string} html
 * @returns {string}
 */
export function aliasChipsToTokens(html) {
    const source = String(html ?? '');
    if (source === '' || !source.includes(CRM_VAR_CHIP_ATTR)) {
        return source;
    }

    // Attribute may be single- or double-quoted; tolerate whitespace.
    const chipRe = new RegExp(
        `<span\\b[^>]*\\b${CRM_VAR_CHIP_ATTR}\\s*=\\s*["']([^"']+)["'][^>]*>[\\s\\S]*?<\\/span>`,
        'gi',
    );

    return source.replace(chipRe, (_full, path) => {
        const cleanPath = String(path ?? '').trim();
        if (cleanPath === '') {
            return '';
        }

        return formatCrmVariableToken(cleanPath);
    });
}

/**
 * Word-like HTML surgery helpers (no Grapes). Does NOT invent a caret:
 * - with `selectedText` → replace that plain-text run once (selection replace)
 * - with `atPlainOffset` → insert chip at that visible-text offset (caret insert)
 * - otherwise → no change (caller must use a live Range)
 *
 * @param {string} html
 * @param {string} chipHtml
 * @param {{ selectedText?: string, atPlainOffset?: number }} [options]
 * @returns {{ html: string, changed: boolean }}
 */
export function insertChipIntoHtml(html, chipHtml, options = {}) {
    const source = String(html ?? '');
    const chip = String(chipHtml ?? '');
    if (chip === '') {
        return { html: source, changed: false };
    }

    const selected = String(options.selectedText ?? '');
    if (selected !== '') {
        const plainIdx = indexOfPlainText(source, selected);
        if (plainIdx >= 0) {
            return {
                html: source.slice(0, plainIdx) + chip + source.slice(plainIdx + selected.length),
                changed: true,
            };
        }
        return { html: source, changed: false };
    }

    if (Number.isFinite(options.atPlainOffset)) {
        const htmlOffset = htmlOffsetFromPlainOffset(source, Number(options.atPlainOffset));
        if (htmlOffset < 0) {
            return { html: source, changed: false };
        }
        return {
            html: source.slice(0, htmlOffset) + chip + source.slice(htmlOffset),
            changed: true,
        };
    }

    return { html: source, changed: false };
}

/**
 * Map visible (tag-stripped) text → indexes into the raw HTML string.
 * @param {string} html
 * @returns {{ plain: string, map: number[] }}
 */
function buildPlainTextIndex(html) {
    let plain = '';
    /** @type {number[]} */
    const map = [];
    let inTag = false;

    for (let i = 0; i < html.length; i += 1) {
        const ch = html[i];
        if (ch === '<') {
            inTag = true;
            continue;
        }
        if (ch === '>') {
            inTag = false;
            continue;
        }
        if (inTag) {
            continue;
        }
        map.push(i);
        plain += ch;
    }

    return { plain, map };
}

/**
 * Find `needle` as visible text, skipping HTML tags.
 * @param {string} html
 * @param {string} needle
 * @returns {number} start index in html or -1
 */
function indexOfPlainText(html, needle) {
    if (!needle) {
        return -1;
    }

    const { plain, map } = buildPlainTextIndex(html);
    const at = plain.indexOf(needle);
    if (at < 0) {
        return -1;
    }

    return map[at] ?? -1;
}

/**
 * @param {string} html
 * @param {number} plainOffset
 * @returns {number} index in html where that plain offset sits, or -1
 */
function htmlOffsetFromPlainOffset(html, plainOffset) {
    const { plain, map } = buildPlainTextIndex(html);
    if (plainOffset < 0) {
        return -1;
    }
    if (plainOffset >= plain.length) {
        // Append after last visible character (or at start if empty).
        if (map.length === 0) {
            return html.length;
        }
        return map[map.length - 1] + 1;
    }
    return map[plainOffset] ?? -1;
}

/**
 * Canvas CSS for alias chips (injected into GrapesJS frame).
 * @returns {string}
 */
export function crmVariableChipCanvasCss() {
    return `
.${CRM_VAR_CHIP_CLASS},
span[${CRM_VAR_CHIP_ATTR}]{
  display:inline !important;
  padding:0.05em 0.35em;
  margin:0 0.05em;
  border-radius:0.35em;
  border:1px solid #a7f3d0;
  background:#ecfdf5;
  color:#047857;
  font-family:Arial,sans-serif;
  font-size:0.92em;
  font-weight:600;
  line-height:inherit;
  white-space:nowrap;
  vertical-align:baseline;
  cursor:default;
  user-select:all;
}
body.traklo-crm-var-dragging .gjs-placeholder,
body.traklo-crm-var-dragging .gjs-placeholder.horizontal,
body.traklo-crm-var-dragging .gjs-sorter,
.traklo-crm-var-dragging .gjs-placeholder,
.traklo-crm-var-dragging .gjs-placeholder.horizontal,
.traklo-crm-var-dragging .gjs-sorter{
  display:none !important;
  visibility:hidden !important;
  pointer-events:none !important;
}
`.trim();
}

function escapeHtmlAttr(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function escapeHtmlText(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}
