/**
 * Sidebar menu persist helpers (order / expanded / user-collapsed).
 * Keys are per-user so multi-account browsers do not reshuffle each other.
 */

export const SIDEBAR_EXPANDED_BASE = 'crm-sidebar-expanded-groups-v1';
export const SIDEBAR_EXPANDED_LEGACY = 'crm-sidebar-expanded-groups';
export const SIDEBAR_COLLAPSED_SHELL_BASE = 'crm-sidebar-collapsed-v1';
export const SIDEBAR_COLLAPSED_SHELL_LEGACY = 'crm-sidebar-collapsed';
export const SIDEBAR_USER_COLLAPSED_BASE = 'crm-sidebar-user-collapsed-groups-v1';

export function sidebarPrefStorageKey(base, userId) {
    if (userId == null || userId === '') {
        return null;
    }

    return `${base}_${userId}`;
}

/**
 * Auto-open route-required groups unless the user explicitly collapsed them.
 *
 * @param {string[]} current
 * @param {string[]} required
 * @param {string[]} userCollapsed
 * @returns {string[]}
 */
export function mergeRequiredExpandedGroups(current, required, userCollapsed = []) {
    const blocked = new Set(Array.isArray(userCollapsed) ? userCollapsed : []);
    const next = Array.isArray(current) ? [...current] : [];
    const seen = new Set(next);

    for (const key of required ?? []) {
        if (typeof key !== 'string' || key === '' || blocked.has(key) || seen.has(key)) {
            continue;
        }
        next.push(key);
        seen.add(key);
    }

    return next;
}

/**
 * @param {string[]} expanded
 * @param {string[]} userCollapsed
 * @param {string} key
 * @returns {{ expanded: string[], userCollapsed: string[] }}
 */
export function toggleExpandedGroupState(expanded, userCollapsed, key) {
    const open = Array.isArray(expanded) ? expanded : [];
    const collapsed = Array.isArray(userCollapsed) ? userCollapsed : [];

    if (open.includes(key)) {
        return {
            expanded: open.filter((item) => item !== key),
            userCollapsed: collapsed.includes(key) ? collapsed : [...collapsed, key],
        };
    }

    return {
        expanded: [...open, key],
        userCollapsed: collapsed.filter((item) => item !== key),
    };
}

/**
 * @param {Storage | { getItem: Function, setItem?: Function }} storage
 * @param {string|null} key
 * @param {string|null} legacyKey
 * @returns {string[]}
 */
export function readStringArrayFromStorage(storage, key, legacyKey = null) {
    if (!storage) {
        return [];
    }

    try {
        let raw = key ? storage.getItem(key) : null;
        if (!raw && legacyKey) {
            raw = storage.getItem(legacyKey);
            if (raw && key && typeof storage.setItem === 'function') {
                storage.setItem(key, raw);
            }
        }
        if (!raw) {
            return [];
        }
        const parsed = JSON.parse(raw);

        return Array.isArray(parsed)
            ? parsed.filter((item) => typeof item === 'string' && item !== '')
            : [];
    } catch {
        return [];
    }
}

/**
 * @param {Storage | { getItem: Function, setItem?: Function }} storage
 * @param {string|null} key
 * @param {string|null} legacyKey
 * @returns {boolean}
 */
export function readSidebarShellCollapsedFromStorage(storage, key, legacyKey = null) {
    if (!storage) {
        return false;
    }

    try {
        let raw = key ? storage.getItem(key) : null;
        if ((raw == null || raw === '') && legacyKey) {
            raw = storage.getItem(legacyKey);
            if (raw != null && raw !== '' && key && typeof storage.setItem === 'function') {
                storage.setItem(key, raw);
            }
        }

        return raw === '1';
    } catch {
        return false;
    }
}
