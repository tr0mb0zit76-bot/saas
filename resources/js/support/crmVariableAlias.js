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
