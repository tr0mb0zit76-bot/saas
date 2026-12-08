import { computed, markRaw, reactive } from 'vue';
import axios from 'axios';

/**
 * CUBA-like work area: module tabs + entity tabs (load-board cases) + up to 3 live pages.
 * Soft-switch between live entries without Inertia wait; background poll keeps props fresh.
 * Live keys = tab.id (module menuKey or load-board-case:{id}).
 * ponytail: max live = 3 (product ceiling); upgrade = Echo events instead of poll.
 */
export const WORK_AREA_MAX_TABS = 10;
/** Product ceiling: rarely more than 3 grids per user. */
export const WORK_AREA_MAX_LIVE = 3;
export const WORK_AREA_LIVE_REFRESH_MS = 45_000;
/** Data age for background poll; soft-switch never waits on network. */
export const WORK_AREA_LIVE_STALE_MS = 45_000;

export const LIVE_GRID_MENU_KEYS = new Set(['leads', 'tasks', 'orders', 'load-board']);

const LIVE_GRID_COMPONENT_BY_MENU = {
    leads: 'Leads/Index',
    tasks: 'Tasks/Index',
    orders: 'Orders/Index',
    'load-board': 'LoadBoard/Index',
};

const LIVE_REFRESH_ONLY = {
    leads: ['leads', 'leadAttentionQueue', 'salesCoachingInsights'],
    tasks: ['tasks', 'quickFilters'],
    orders: ['rows'],
    'load-board': ['posts', 'activePostsCount'],
};

const pageLoaders = typeof import.meta.glob === 'function'
    ? import.meta.glob('../Pages/**/*.vue')
    : {};

function resolvePageLoader(componentName) {
    if (typeof componentName !== 'string' || componentName === '') {
        return null;
    }

    const relative = `../Pages/${componentName}.vue`;
    if (pageLoaders[relative]) {
        return pageLoaders[relative];
    }

    const suffix = `/Pages/${componentName}.vue`;
    const match = Object.keys(pageLoaders).find((key) => key.endsWith(suffix));

    return match ? pageLoaders[match] : null;
}

/** @type {(href: string) => void} */
let visitPath = (href) => {
    if (typeof window !== 'undefined' && href) {
        window.location.assign(href);
    }
};

/** @type {(() => object | null) | null} */
let getInertiaPage = null;

export function bindCrmWorkAreaVisit(fn) {
    if (typeof fn === 'function') {
        visitPath = fn;
    }
}

export function bindCrmWorkAreaInertiaPage(getter) {
    if (typeof getter === 'function') {
        getInertiaPage = getter;
    }
}

export const WORK_AREA_MENU_KEYS = new Set([
    'dashboard',
    'leads',
    'orders',
    'tasks',
    'kanban',
    'disposition',
    'contractors',
    'documents',
    'claims',
    'mail',
    'load-board',
    'pipeline',
    'company-planning',
    'finance',
    'finance-cashflow',
    'finance-statement-allocate',
    'finance-working-capital',
    'finance-balance',
    'finance-reconciliation',
    'finance-salary',
    'finance-budgeting',
    'finance-management-accounting',
    'fleet-vehicles',
    'fleet-trips',
    'fleet-efficiency',
    'fleet-containers',
    'fleet-drivers',
    'reports',
    'reports-overview',
]);

const COMPONENT_TO_MENU_KEY = {
    Dashboard: 'dashboard',
    'Leads/Index': 'leads',
    'Leads/Wizard': 'leads',
    'Orders/Index': 'orders',
    'Orders/Wizard': 'orders',
    'Tasks/Index': 'tasks',
    'Kanban/Index': 'kanban',
    'Disposition/Index': 'disposition',
    'Contractors/Index': 'contractors',
    'Documents/Index': 'documents',
    'Claims/Index': 'claims',
    'Mail/Index': 'mail',
    'LoadBoard/Index': 'load-board',
    // LoadBoard/Show → entity tab (see registerLoadBoardCaseTab), not module overwrite
    'Pipeline/Index': 'pipeline',
    'CompanyPlanning/Index': 'company-planning',
    'CompanyPlanning/Show': 'company-planning',
    'Finance/Index': 'finance',
    'Finance/WorkingCapital/Register': 'finance-working-capital',
    'Finance/WorkingCapital/Balance': 'finance-balance',
    'Finance/Reconciliation': 'finance-reconciliation',
    'Budgeting/Index': 'finance-budgeting',
    'Finance/ManagementAccounting/Index': 'finance-management-accounting',
    'Finance/ManagementAccounting/Reconcile': 'finance-management-accounting',
    'Fleet/Vehicles': 'fleet-vehicles',
    'Fleet/VehicleWizard': 'fleet-vehicles',
    'Fleet/Trips': 'fleet-trips',
    'Fleet/Efficiency': 'fleet-efficiency',
    'Fleet/Containers': 'fleet-containers',
    'Fleet/Drivers': 'fleet-drivers',
    'Fleet/DriverWizard': 'fleet-drivers',
    'Reports/Index': 'reports',
};

const MENU_KEY_TITLES = {
    dashboard: 'Дашборд',
    leads: 'Лиды',
    orders: 'Заказы',
    tasks: 'Задачи',
    kanban: 'Канбан',
    disposition: 'Диспозиция',
    contractors: 'Контрагенты',
    documents: 'Документы',
    claims: 'Претензии',
    mail: 'Почта',
    'load-board': 'Борд',
    pipeline: 'Воронка',
    'company-planning': 'Планирование',
    finance: 'Финансы',
    'finance-cashflow': 'ДДС',
    'finance-statement-allocate': 'Разнос',
    'finance-working-capital': 'Оборотный капитал',
    'finance-balance': 'Баланс',
    'finance-reconciliation': 'Сверка',
    'finance-salary': 'Зарплата',
    'finance-budgeting': 'Бюджет',
    'finance-management-accounting': 'Учёт',
    'fleet-vehicles': 'ТС',
    'fleet-trips': 'Рейсы',
    'fleet-efficiency': 'Эффективность',
    'fleet-containers': 'Контейнеры',
    'fleet-drivers': 'Водители',
    reports: 'Отчёты',
    'reports-overview': 'Отчёты',
};

const LOAD_BOARD_CASE_LIVE_REFRESH = ['post', 'advisor', 'carrierPool'];

const state = reactive({
    tabs: [],
    activeId: null,
    /** @type {Array<{ key: string, menuKey: string, componentName: string, component: object, props: object, url: string, lastTouchedAt: number, refreshOnly?: string[] | null }>} */
    liveEntries: [],
    /** @type {string | null} */
    liveVisibleKey: null,
    /** @type {(() => void) | null} */
    _unsubscribeSuccess: null,
    /** @type {ReturnType<typeof setInterval> | null} */
    _refreshTimer: null,
    _refreshing: new Set(),
});

function normalizeUrl(url) {
    if (typeof url !== 'string' || url === '') {
        return '/';
    }

    try {
        if (url.startsWith('http://') || url.startsWith('https://')) {
            const parsed = new URL(url);

            return `${parsed.pathname}${parsed.search}`;
        }
    } catch {
        /* ignore */
    }

    return url.startsWith('/') ? url : `/${url}`;
}

export function menuKeyForComponent(componentName, url = '', pageProps = {}) {
    if (typeof componentName !== 'string' || componentName === '') {
        return null;
    }

    if (componentName === 'Finance/Index') {
        const normalized = normalizeUrl(url);
        if (normalized.includes('section=cashflow') || normalized.includes('section%3Dcashflow')) {
            return 'finance-cashflow';
        }

        return 'finance';
    }

    if (componentName === 'Settings/MotivationSalary' && pageProps?.salary_module === 'finance') {
        return 'finance-salary';
    }

    if (componentName === 'Reports/Index') {
        return 'reports-overview';
    }

    return COMPONENT_TO_MENU_KEY[componentName] ?? null;
}

export function isWorkAreaMenuKey(menuKey) {
    return typeof menuKey === 'string' && WORK_AREA_MENU_KEYS.has(menuKey);
}

export function isLiveGridMenuKey(menuKey) {
    return typeof menuKey === 'string' && LIVE_GRID_MENU_KEYS.has(menuKey);
}

export function isLiveGridIndexComponent(componentName) {
    return Object.values(LIVE_GRID_COMPONENT_BY_MENU).includes(componentName);
}

export function titleForMenuKey(menuKey) {
    return MENU_KEY_TITLES[menuKey] ?? menuKey;
}

/** Module tab only (not load-board-case entity tabs that share menuKey). */
function findModuleTab(menuKey) {
    return state.tabs.find((tab) => tab.id === menuKey && !tab.entityType)
        ?? state.tabs.find((tab) => tab.menuKey === menuKey && !tab.entityType)
        ?? null;
}

function findTabById(id) {
    return state.tabs.find((tab) => tab.id === id) ?? null;
}

function findLiveEntry(key) {
    return state.liveEntries.find((entry) => entry.key === key) ?? null;
}

export function loadBoardCaseTabId(postId) {
    return `load-board-case:${Number(postId)}`;
}

function shortenTitle(text, max = 28) {
    const value = String(text ?? '').trim();
    if (value === '') {
        return '';
    }

    return value.length > max ? `${value.slice(0, max - 1)}…` : value;
}

function parseLoadBoardCaseId(url, props = {}) {
    const fromProps = Number(props?.post?.id);
    if (Number.isFinite(fromProps) && fromProps > 0) {
        return fromProps;
    }

    const match = normalizeUrl(url).match(/\/load-board\/cases\/(\d+)/);

    return match ? Number(match[1]) : null;
}

function evictOldestTabsIfNeeded() {
    while (state.tabs.length > WORK_AREA_MAX_TABS) {
        const victim = state.tabs.find((tab) => tab.id !== state.activeId) ?? state.tabs[0];
        if (!victim) {
            break;
        }
        removeLiveEntry(victim.id);
        const index = state.tabs.findIndex((tab) => tab.id === victim.id);
        if (index >= 0) {
            state.tabs.splice(index, 1);
        }
    }
}

function removeLiveEntry(key) {
    const index = state.liveEntries.findIndex((entry) => entry.key === key);
    if (index >= 0) {
        state.liveEntries.splice(index, 1);
    }
    if (state.liveVisibleKey === key) {
        state.liveVisibleKey = null;
    }
}

function evictOldestLiveIfNeeded(keepKey) {
    while (state.liveEntries.length >= WORK_AREA_MAX_LIVE) {
        const victim = [...state.liveEntries]
            .filter((entry) => entry.key !== keepKey && entry.key !== state.liveVisibleKey)
            .sort((a, b) => a.lastTouchedAt - b.lastTouchedAt)[0]
            ?? state.liveEntries.find((entry) => entry.key !== keepKey);

        if (!victim) {
            break;
        }
        removeLiveEntry(victim.key);
    }
}

function touchLive(key) {
    const entry = findLiveEntry(key);
    if (entry) {
        entry.lastTouchedAt = Date.now();
    }
}

function pushHistoryUrl(url) {
    if (typeof window === 'undefined') {
        return;
    }

    const target = normalizeUrl(url);
    const current = `${window.location.pathname}${window.location.search}`;
    if (target !== current) {
        window.history.pushState({}, '', target);
    }
}

/**
 * @returns {Promise<boolean>}
 */
async function upsertLiveEntry({ key, menuKey, componentName, page, refreshOnly = null }) {
    const url = normalizeUrl(page.url);
    const loader = resolvePageLoader(componentName);
    if (!loader) {
        // Don't tear down an already-visible live screen if this hydrate cannot resolve.
        return false;
    }

    let mod;
    try {
        mod = await loader();
    } catch {
        return false;
    }

    if (!mod?.default) {
        return false;
    }

    let entry = findLiveEntry(key);

    const now = Date.now();

    if (!entry) {
        evictOldestLiveIfNeeded(key);
        entry = reactive({
            key,
            menuKey,
            componentName,
            component: markRaw(mod.default),
            props: reactive({ ...(page.props ?? {}) }),
            url,
            lastTouchedAt: now,
            lastFetchedAt: now,
            refreshOnly,
        });
        state.liveEntries.push(entry);
    } else {
        Object.assign(entry.props, page.props ?? {});
        entry.url = url;
        entry.menuKey = menuKey;
        // Keep the same component constructor when only props/url change — remount feels like a reload.
        if (entry.componentName !== componentName) {
            entry.componentName = componentName;
            entry.component = markRaw(mod.default);
        }
        entry.lastTouchedAt = now;
        entry.lastFetchedAt = now;
        if (refreshOnly) {
            entry.refreshOnly = refreshOnly;
        }
    }

    state.liveVisibleKey = key;
    touchLive(key);

    return true;
}

/**
 * @returns {Promise<boolean>}
 */
async function hydrateLiveFromPage(page) {
    if (!page || page.props?.standalone === true) {
        state.liveVisibleKey = null;
        return false;
    }

    const componentName = page.component;
    const url = normalizeUrl(page.url);
    const menuKey = menuKeyForComponent(componentName, url, page.props ?? {});

    if (!isLiveGridIndexComponent(componentName) || !menuKey || !isLiveGridMenuKey(menuKey)) {
        // Wizard / overlay / non-grid: show Inertia slot, keep any live caches.
        state.liveVisibleKey = null;
        return false;
    }

    return upsertLiveEntry({
        key: menuKey,
        menuKey,
        componentName,
        page,
        refreshOnly: LIVE_REFRESH_ONLY[menuKey] ?? null,
    });
}

export function softActivateLive(key) {
    const entry = findLiveEntry(key);
    if (!entry?.component) {
        return false;
    }

    state.liveVisibleKey = key;
    touchLive(key);

    const tab = findTabById(key) ?? findModuleTab(key);
    if (tab) {
        tab.url = entry.url;
        state.activeId = tab.id;
    } else {
        state.activeId = key;
    }

    pushHistoryUrl(entry.url);
    syncInertiaClientUrl(entry.url);

    // Instant by design: never kick a network refresh on tab click.
    // Background poll (startLiveRefreshLoop) keeps rows fresh while tabs stay mounted.

    return true;
}

const LIVE_INDEX_PATH_TO_MENU = {
    '/leads': 'leads',
    '/tasks': 'tasks',
    '/orders': 'orders',
    '/load-board': 'load-board',
};

/**
 * Soft-activate an already-mounted live screen for this URL (no Inertia visit / no progress bar).
 * @param {string|URL} url
 * @returns {boolean}
 */
export function softActivateForUrl(url) {
    let normalized = '';
    try {
        if (url instanceof URL) {
            normalized = normalizeUrl(`${url.pathname}${url.search}`);
        } else if (typeof url === 'string' && url !== '') {
            if (url.startsWith('http://') || url.startsWith('https://')) {
                const parsed = new URL(url);
                normalized = normalizeUrl(`${parsed.pathname}${parsed.search}`);
            } else {
                normalized = normalizeUrl(url);
            }
        }
    } catch {
        return false;
    }

    if (normalized === '') {
        return false;
    }

    const pathOnly = normalized.split('?')[0];
    const targetHasQuery = normalized.includes('?');

    const liveByUrl = state.liveEntries.find((entry) => {
        const entryUrl = normalizeUrl(entry.url);
        if (entryUrl === normalized) {
            return true;
        }
        // Path-only reuse is for plain menu reopen; different query must hit the server.
        if (targetHasQuery) {
            return false;
        }

        return entryUrl.split('?')[0] === pathOnly;
    });
    if (liveByUrl && softActivateLive(liveByUrl.key)) {
        return true;
    }

    const tab = state.tabs.find((item) => {
        const tabUrl = normalizeUrl(item.url);
        if (tabUrl === normalized) {
            return true;
        }
        if (targetHasQuery) {
            return false;
        }

        return tabUrl.split('?')[0] === pathOnly;
    });
    if (tab && softActivateLive(tab.id)) {
        return true;
    }

    const caseId = parseLoadBoardCaseId(normalized, {});
    if (caseId && softActivateLive(loadBoardCaseTabId(caseId))) {
        return true;
    }

    const menuKey = LIVE_INDEX_PATH_TO_MENU[pathOnly];
    if (menuKey && !targetHasQuery && softActivateLive(menuKey)) {
        return true;
    }

    return false;
}

/**
 * Keep Inertia's client URL in sync after history.pushState so usePage().url matches the tab.
 * Does not change component/props — live host owns the visible page.
 */
function syncInertiaClientUrl(url) {
    const inertiaPage = getInertiaPage?.() ?? null;
    if (!inertiaPage || typeof inertiaPage !== 'object') {
        return;
    }

    const target = normalizeUrl(url);
    if (normalizeUrl(inertiaPage.url ?? '') !== target) {
        inertiaPage.url = target;
    }
}

function registerLoadBoardCaseTab(page) {
    const url = normalizeUrl(page.url);
    const postId = parseLoadBoardCaseId(url, page.props ?? {});
    if (!postId) {
        state.liveVisibleKey = null;

        return null;
    }

    const tabId = loadBoardCaseTabId(postId);
    const title = shortenTitle(page.props?.post?.title) || `Груз #${postId}`;
    let tab = findTabById(tabId);

    if (tab) {
        tab.url = url;
        tab.title = title;
        tab.component = page.component;
    } else {
        state.tabs.push({
            id: tabId,
            menuKey: 'load-board',
            entityType: 'load-board-case',
            entityId: postId,
            title,
            url,
            component: page.component,
        });
        evictOldestTabsIfNeeded();
    }

    state.activeId = tabId;
    void upsertLiveEntry({
        key: tabId,
        menuKey: 'load-board',
        componentName: page.component,
        page,
        refreshOnly: LOAD_BOARD_CASE_LIVE_REFRESH,
    });

    return findTabById(tabId);
}

export function registerOrUpdateTabFromPage(page) {
    if (!page || page.props?.standalone === true) {
        return null;
    }

    if (page.component === 'LoadBoard/Show') {
        return registerLoadBoardCaseTab(page);
    }

    const component = page.component;
    const url = normalizeUrl(page.url);
    const menuKey = menuKeyForComponent(component, url, page.props ?? {});
    if (!menuKey || !isWorkAreaMenuKey(menuKey)) {
        state.liveVisibleKey = null;
        return null;
    }

    const title = titleForMenuKey(menuKey);
    const existing = findModuleTab(menuKey);

    if (existing) {
        // Keep live grid index URL when navigating to wizard within module.
        if (!(isLiveGridMenuKey(menuKey) && findLiveEntry(menuKey) && !isLiveGridIndexComponent(component))) {
            existing.url = url;
        }
        existing.component = component;
        existing.title = title;
        state.activeId = existing.id;
    } else {
        state.tabs.push({
            id: menuKey,
            menuKey,
            title,
            url,
            component,
        });
        state.activeId = menuKey;
        evictOldestTabsIfNeeded();
    }

    void hydrateLiveFromPage(page);

    return findModuleTab(menuKey);
}

/**
 * Open / soft-activate a load-board case as its own work-area tab.
 * @param {number|{id?: number}} postOrId
 * @param {string} [href]
 */
export function openLoadBoardCase(postOrId, href) {
    const postId = Number(typeof postOrId === 'object' ? postOrId?.id : postOrId);
    if (!Number.isFinite(postId) || postId <= 0) {
        return;
    }

    const tabId = loadBoardCaseTabId(postId);
    const target = href || `/load-board/cases/${postId}`;

    if (softActivateLive(tabId)) {
        return;
    }

    const existing = findTabById(tabId);
    if (existing) {
        state.activeId = existing.id;
        visitPath(existing.url || target);

        return;
    }

    visitPath(target);
}

export function openOrActivate(menuKey, href) {
    if (!isWorkAreaMenuKey(menuKey)) {
        visitPath(href);
        return;
    }

    if (isLiveGridMenuKey(menuKey) && softActivateLive(menuKey)) {
        return;
    }

    const existing = findModuleTab(menuKey);
    if (existing) {
        state.activeId = existing.id;
        const target = existing.url || href;
        const current = typeof window !== 'undefined'
            ? `${window.location.pathname}${window.location.search}`
            : '';
        if (normalizeUrl(target) === normalizeUrl(current) && state.liveVisibleKey === null) {
            return;
        }
        visitPath(target);
        return;
    }

    visitPath(href);
}

export function activateTab(id) {
    const tab = findTabById(id);
    if (!tab) {
        return;
    }

    if (softActivateLive(tab.id)) {
        return;
    }

    state.activeId = tab.id;
    // Keep the current live screen until Inertia success hydrates the target —
    // clearing liveVisibleKey here unmounts RAM and feels like a full reload.
    const current = typeof window !== 'undefined'
        ? `${window.location.pathname}${window.location.search}`
        : '';
    if (normalizeUrl(tab.url) === normalizeUrl(current)) {
        return;
    }
    visitPath(tab.url);
}

export function closeTab(id, options = {}) {
    const index = state.tabs.findIndex((tab) => tab.id === id);
    if (index < 0) {
        return;
    }

    const closing = state.tabs[index];
    const wasActive = state.activeId === id;
    state.tabs.splice(index, 1);
    removeLiveEntry(closing.id);

    if (!wasActive) {
        return;
    }

    const neighbor = state.tabs[index] ?? state.tabs[index - 1] ?? state.tabs[0] ?? null;
    if (!neighbor) {
        state.activeId = null;
        state.liveVisibleKey = null;
        return;
    }

    state.activeId = neighbor.id;
    if (options.navigate === false) {
        return;
    }

    if (softActivateLive(neighbor.id)) {
        return;
    }

    visitPath(neighbor.url);
}

export async function refreshLiveEntry(key) {
    const entry = findLiveEntry(key);
    if (!entry || state._refreshing.has(key)) {
        return;
    }

    const only = entry.refreshOnly ?? LIVE_REFRESH_ONLY[entry.menuKey];
    if (!only?.length) {
        return;
    }

    state._refreshing.add(key);

    try {
        const inertiaPage = getInertiaPage?.() ?? null;
        const { data } = await axios.get(entry.url, {
            headers: {
                Accept: 'text/html, application/xhtml+xml',
                'X-Requested-With': 'XMLHttpRequest',
                'X-Inertia': 'true',
                'X-Inertia-Version': inertiaPage?.version ?? '',
                'X-Inertia-Partial-Component': entry.componentName,
                'X-Inertia-Partial-Data': only.join(','),
            },
        });

        if (data?.props && typeof data.props === 'object') {
            for (const propKey of only) {
                if (Object.prototype.hasOwnProperty.call(data.props, propKey)) {
                    entry.props[propKey] = data.props[propKey];
                }
            }
            entry.lastFetchedAt = Date.now();
        }
    } catch {
        /* poll is best-effort */
    } finally {
        state._refreshing.delete(key);
    }
}

export function startLiveRefreshLoop() {
    if (state._refreshTimer || typeof window === 'undefined') {
        return;
    }

    state._refreshTimer = window.setInterval(() => {
        if (typeof document !== 'undefined' && document.hidden) {
            return;
        }

        const now = Date.now();
        for (const entry of state.liveEntries) {
            const fetchedAt = entry.lastFetchedAt ?? 0;
            if (now - fetchedAt < WORK_AREA_LIVE_STALE_MS) {
                continue;
            }
            void refreshLiveEntry(entry.key);
        }
    }, WORK_AREA_LIVE_REFRESH_MS);
}

export function useCrmWorkArea() {
    return {
        tabs: computed(() => state.tabs),
        activeId: computed(() => state.activeId),
        liveEntries: computed(() => state.liveEntries),
        liveVisibleKey: computed(() => state.liveVisibleKey),
        liveVisibleMenuKey: computed(() => {
            const entry = state.liveEntries.find((item) => item.key === state.liveVisibleKey);

            return entry?.menuKey ?? null;
        }),
        maxTabs: WORK_AREA_MAX_TABS,
        maxLive: WORK_AREA_MAX_LIVE,
        openOrActivate,
        openLoadBoardCase,
        activateTab,
        closeTab,
        softActivateLive,
        softActivateForUrl,
        refreshLiveEntry,
        registerOrUpdateTabFromPage,
    };
}

export function __crmWorkAreaState() {
    return state;
}

export function __crmWorkAreaReset() {
    state.tabs.splice(0, state.tabs.length);
    state.liveEntries.splice(0, state.liveEntries.length);
    state.activeId = null;
    state.liveVisibleKey = null;
    state._refreshing.clear();
}

export function ensureCrmWorkAreaInertiaBridge(inertiaRouter) {
    if (state._unsubscribeSuccess || !inertiaRouter?.on) {
        return;
    }

    bindCrmWorkAreaInertiaPage(() => inertiaRouter.page ?? null);

    // Cancel Inertia GET only when soft-switch actually changes the visible live screen.
    // Same-URL GET (Redirect::back after ★ / profile patch, re-click current module) must proceed
    // so shared auth.sidebar_favorites and other always-props refresh — otherwise избранное «сбрасывается» в UI.
    state._unsubscribeBefore = inertiaRouter.on('before', (event) => {
        const visit = event.detail?.visit;
        if (!visit) {
            return;
        }

        const method = String(visit.method ?? 'get').toLowerCase();
        if (method !== 'get') {
            return;
        }

        // Partial reloads / polls must reach the server.
        if ((Array.isArray(visit.only) && visit.only.length > 0)
            || (Array.isArray(visit.except) && visit.except.length > 0)) {
            return;
        }

        const rawUrl = visit.url instanceof URL
            ? `${visit.url.pathname}${visit.url.search}`
            : visit.url;

        const previousKey = state.liveVisibleKey;
        if (!softActivateForUrl(rawUrl)) {
            return;
        }

        if (previousKey === state.liveVisibleKey) {
            return;
        }

        return false;
    });

    state._unsubscribeSuccess = inertiaRouter.on('success', (event) => {
        registerOrUpdateTabFromPage(event.detail.page);
    });

    if (inertiaRouter.page) {
        registerOrUpdateTabFromPage(inertiaRouter.page);
    }

    // Warm live page chunks so the first hydrate does not race tab clicks.
    for (const componentName of Object.values(LIVE_GRID_COMPONENT_BY_MENU)) {
        const loader = resolvePageLoader(componentName);
        if (loader) {
            void loader();
        }
    }

    startLiveRefreshLoop();
}

/**
 * @returns {{ ok: boolean, errors: string[] }}
 */
export function selfCheckCrmWorkArea() {
    const errors = [];
    __crmWorkAreaReset();

    registerOrUpdateTabFromPage({
        component: 'Leads/Index',
        url: '/leads',
        props: {},
    });
    if (state.tabs.length !== 1 || state.activeId !== 'leads') {
        errors.push('register leads failed');
    }

    registerOrUpdateTabFromPage({
        component: 'Tasks/Index',
        url: '/tasks',
        props: {},
    });
    if (state.tabs.length !== 2 || state.activeId !== 'tasks') {
        errors.push('register tasks failed');
    }

    registerOrUpdateTabFromPage({
        component: 'Leads/Wizard',
        url: '/leads/9',
        props: {},
    });
    const leads = findModuleTab('leads');
    if (!leads || state.tabs.length !== 2) {
        errors.push('update leads in place failed');
    }

    registerOrUpdateTabFromPage({
        component: 'Tasks/Index',
        url: '/tasks/1?standalone=1',
        props: { standalone: true },
    });
    if (state.tabs.length !== 2 || findModuleTab('tasks')?.url === '/tasks/1?standalone=1') {
        errors.push('standalone must not register/update tabs');
    }

    closeTab('tasks', { navigate: false });
    if (state.tabs.length !== 1 || state.activeId !== 'leads') {
        errors.push('close tab neighbor activate failed');
    }

    if (WORK_AREA_MAX_LIVE !== 3) {
        errors.push('max live must be 3');
    }

    // Soft-activate must reuse live entry without requiring a network refresh path.
    state.liveEntries.push(reactive({
        key: 'leads',
        menuKey: 'leads',
        componentName: 'Leads/Index',
        component: markRaw({ name: 'FakeLeads' }),
        props: reactive({ leads: [] }),
        url: '/leads',
        lastTouchedAt: Date.now(),
        lastFetchedAt: Date.now(),
        refreshOnly: LIVE_REFRESH_ONLY.leads,
    }));
    state.liveEntries.push(reactive({
        key: 'tasks',
        menuKey: 'tasks',
        componentName: 'Tasks/Index',
        component: markRaw({ name: 'FakeTasks' }),
        props: reactive({ tasks: [] }),
        url: '/tasks',
        lastTouchedAt: Date.now(),
        lastFetchedAt: Date.now(),
        refreshOnly: LIVE_REFRESH_ONLY.tasks,
    }));
    state.tabs.splice(0, state.tabs.length,
        { id: 'leads', menuKey: 'leads', title: 'Лиды', url: '/leads', component: 'Leads/Index' },
        { id: 'tasks', menuKey: 'tasks', title: 'Задачи', url: '/tasks', component: 'Tasks/Index' },
    );
    if (!softActivateLive('tasks') || state.liveVisibleKey !== 'tasks') {
        errors.push('softActivateLive tasks failed');
    }
    if (!softActivateLive('leads') || state.liveVisibleKey !== 'leads') {
        errors.push('softActivateLive leads failed');
    }
    if (!softActivateForUrl('/tasks') || state.liveVisibleKey !== 'tasks') {
        errors.push('softActivateForUrl /tasks failed');
    }
    if (!softActivateForUrl('/leads') || state.liveVisibleKey !== 'leads') {
        errors.push('softActivateForUrl /leads failed');
    }
    // Same-key soft-activate must keep liveVisibleKey (Redirect::back / auth refresh path).
    const beforeSame = state.liveVisibleKey;
    if (!softActivateForUrl('/leads') || state.liveVisibleKey !== beforeSame) {
        errors.push('softActivateForUrl same-key must keep visible key');
    }
    if (softActivateForUrl('/leads?status=open')) {
        errors.push('softActivateForUrl must not swallow query deep-links');
    }

    __crmWorkAreaReset();

    registerOrUpdateTabFromPage({
        component: 'LoadBoard/Index',
        url: '/load-board',
        props: {},
    });
    registerOrUpdateTabFromPage({
        component: 'LoadBoard/Show',
        url: '/load-board/cases/42',
        props: { post: { id: 42, title: 'Москва → Казань длинный заголовок для усечения' } },
    });
    registerOrUpdateTabFromPage({
        component: 'LoadBoard/Show',
        url: '/load-board/cases/7',
        props: { post: { id: 7, title: 'Второй кейс' } },
    });

    const board = findModuleTab('load-board');
    const case42 = findTabById(loadBoardCaseTabId(42));
    const case7 = findTabById(loadBoardCaseTabId(7));
    if (!board || board.url !== '/load-board') {
        errors.push('load-board index tab must stay when opening cases');
    }
    if (!case42 || !case7 || state.tabs.length !== 3) {
        errors.push('load-board cases must be separate entity tabs');
    }
    if (state.activeId !== loadBoardCaseTabId(7)) {
        errors.push('last opened case must be active');
    }
    if (case42 && case42.title.length > 28) {
        errors.push('case tab title must be shortened');
    }

    registerOrUpdateTabFromPage({
        component: 'LoadBoard/Index',
        url: '/load-board',
        props: {},
    });
    if (state.tabs.length !== 3 || !findTabById(loadBoardCaseTabId(42))) {
        errors.push('returning to index must not drop case tabs');
    }

    closeTab(loadBoardCaseTabId(42), { navigate: false });
    if (findTabById(loadBoardCaseTabId(42)) || state.tabs.length !== 2) {
        errors.push('closing case tab must leave index + other case');
    }

    __crmWorkAreaReset();

    return { ok: errors.length === 0, errors };
}
