<template>
    <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-1">
                <Link
                    href="/finance"
                    class="inline-flex items-center gap-2 text-sm font-medium text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100"
                >
                    <ArrowLeft class="h-4 w-4" />
                    К обзору финансов
                </Link>
                <h1 :class="crmPageTitle">Управленческий учёт</h1>
                <p :class="crmPageLead">
                    Операционный контур: безнал из выписки, ручные строки, план/факт, тонкая касса. Не путать с планом маржи в «Бюджетировании».
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <Link
                    v-if="budgeting_url"
                    :href="budgeting_url"
                    class="text-sm font-medium text-sky-700 hover:underline dark:text-sky-300"
                >
                    Бюджетирование →
                </Link>
                <Link
                    href="/finance?section=cashflow&cashflow_tab=reconcile"
                    class="text-sm font-medium text-sky-700 hover:underline dark:text-sky-300"
                >
                    Разнос выписки →
                </Link>
                <ManagementAccountingManualEntryModal
                    v-if="can_manage_manual_entries"
                    :bank-accounts="bank_accounts"
                    :categories="categories"
                    :recent-entries="recent_manual_entries"
                    :can-manage="can_manage_manual_entries"
                />
            </div>
        </div>

        <PlanningWorkbookToc :sheets="workbook" />

        <div class="flex flex-wrap gap-2 border-b border-zinc-200 pb-2 dark:border-zinc-700">
            <button
                v-for="tabItem in tabs"
                :key="tabItem.key"
                type="button"
                :class="crmTabButtonClasses(activeTab === tabItem.key)"
                @click="switchTab(tabItem.key)"
            >
                {{ tabItem.label }}
            </button>
        </div>

        <div v-if="activeTab === 'cash'">
            <ManagementAccountingThinCash :cash="thin_cash" :bank-accounts="bank_accounts" />
        </div>

        <div v-else-if="activeTab === 'ledger'" class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div :class="crmSegmented">
                    <button
                        type="button"
                        :class="analytics.period_type === 'month' ? crmSegmentedBtnActive : crmSegmentedBtn"
                        @click="switchPeriodType('month')"
                    >
                        Месяц
                    </button>
                    <button
                        type="button"
                        :class="analytics.period_type === 'quarter' ? crmSegmentedBtnActive : crmSegmentedBtn"
                        @click="switchPeriodType('quarter')"
                    >
                        Квартал
                    </button>
                    <button
                        type="button"
                        :class="analytics.period_type === 'year' ? crmSegmentedBtnActive : crmSegmentedBtn"
                        @click="switchPeriodType('year')"
                    >
                        Год
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <label class="flex items-center gap-2 text-xs text-zinc-600 dark:text-zinc-300">
                        Фильтр
                        <select
                            :value="filters.kind || 'all'"
                            class="rounded-lg border border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-950"
                            @change="switchKind($event.target.value)"
                        >
                            <option value="all">Все статьи</option>
                            <option value="expense">Расходы</option>
                            <option value="income">Доходы</option>
                            <option value="payroll">ФОТ</option>
                            <option value="tax">Налоги</option>
                        </select>
                    </label>
                    <button type="button" :class="crmBtnNeutral" @click="shiftPeriod(-1)">
                        ←
                    </button>
                    <div class="min-w-[10rem] text-center text-sm font-medium capitalize text-zinc-800 dark:text-zinc-100">
                        {{ analytics.period_label }}
                    </div>
                    <button type="button" :class="crmBtnNeutral" @click="shiftPeriod(1)">
                        →
                    </button>
                </div>
            </div>

            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ formatDate(analytics.period_start) }} — {{ formatDate(analytics.period_end) }}.
                Доходы минус себестоимость — валовая маржа; далее ФОТ, АУР и налоги из пула маржи.
            </p>

            <div class="flex items-center justify-end">
                <div class="relative">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-600 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        aria-label="Настройки виджетов"
                        :aria-expanded="widgetSettingsOpen"
                        @click="widgetSettingsOpen = !widgetSettingsOpen"
                    >
                        <Settings2 class="h-3.5 w-3.5" />
                        Виджеты
                    </button>
                    <div
                        v-if="widgetSettingsOpen"
                        class="absolute right-0 z-20 mt-1 w-56 rounded-xl border border-zinc-200 bg-white p-3 shadow-lg dark:border-zinc-700 dark:bg-zinc-900"
                        role="dialog"
                        aria-label="Видимость виджетов"
                    >
                        <p class="mb-2 text-[10px] font-semibold uppercase tracking-wide text-zinc-500">Показать на экране</p>
                        <label
                            v-for="option in widgetToggleOptions"
                            :key="option.key"
                            class="flex cursor-pointer items-center justify-between gap-2 py-1 text-xs text-zinc-700 dark:text-zinc-200"
                        >
                            <span>{{ option.label }}</span>
                            <input
                                v-model="widgetVisibility[option.key]"
                                type="checkbox"
                                class="rounded border-zinc-300 text-sky-600 focus:ring-sky-500 dark:border-zinc-600 dark:bg-zinc-950"
                                @change="persistWidgetVisibility"
                            >
                        </label>
                    </div>
                </div>
            </div>

            <!-- Income / expense matrix (not a flat 6-cell strip) -->
            <section
                v-if="widgetVisibility.kpi"
                class="overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900"
                aria-label="Сводка периода"
            >
                <div class="grid grid-cols-[4.5rem_repeat(3,minmax(0,1fr))] divide-x divide-zinc-200 border-b border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                    <div class="flex items-center bg-emerald-50/70 px-2 py-2 text-[10px] font-semibold uppercase tracking-wide text-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-200">
                        Доходы
                    </div>
                    <article class="min-w-0 px-2 py-1.5">
                        <div class="flex items-baseline justify-between gap-2">
                            <div class="text-[9px] font-medium uppercase leading-none tracking-wide text-zinc-500">Доход</div>
                            <div class="text-right text-xs font-semibold tabular-nums text-emerald-700 dark:text-emerald-300">
                                {{ formatMoney(analytics.totals.actual_in) }}
                            </div>
                        </div>
                    </article>
                    <article class="min-w-0 px-2 py-1.5">
                        <div class="flex items-baseline justify-between gap-2">
                            <div class="text-[9px] font-medium uppercase leading-none tracking-wide text-zinc-500">Маржа</div>
                            <div
                                class="text-right text-xs font-semibold tabular-nums"
                                :class="(analytics.totals.gross_margin_percent ?? 0) >= 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300'"
                            >
                                {{ formatBusinessMarginPercent(analytics.totals.gross_margin_percent) }}
                            </div>
                        </div>
                        <div class="mt-0.5 text-right text-[9px] leading-none text-zinc-500">
                            {{ formatMoney(analytics.totals.gross_margin) }}
                        </div>
                    </article>
                    <article class="min-w-0 px-2 py-1.5">
                        <div class="flex items-baseline justify-between gap-2">
                            <div class="text-[9px] font-medium uppercase leading-none tracking-wide text-zinc-500">Чистый</div>
                            <div
                                class="text-right text-xs font-semibold tabular-nums"
                                :class="analytics.totals.net >= 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300'"
                            >
                                {{ formatMoney(analytics.totals.net) }}
                            </div>
                        </div>
                    </article>
                </div>
                <div class="grid grid-cols-[4.5rem_repeat(3,minmax(0,1fr))] divide-x divide-zinc-200 dark:divide-zinc-700">
                    <div class="flex items-center bg-rose-50/70 px-2 py-2 text-[10px] font-semibold uppercase tracking-wide text-rose-800 dark:bg-rose-950/30 dark:text-rose-200">
                        Расходы
                    </div>
                    <article class="min-w-0 px-2 py-1.5">
                        <div class="flex items-baseline justify-between gap-2">
                            <div class="text-[9px] font-medium uppercase leading-none tracking-wide text-zinc-500">Себест.</div>
                            <div class="text-right text-xs font-semibold tabular-nums text-rose-700 dark:text-rose-300">
                                {{ formatMoney(analytics.totals.actual_out_cost) }}
                            </div>
                        </div>
                    </article>
                    <article class="min-w-0 px-2 py-1.5">
                        <div class="flex items-baseline justify-between gap-2">
                            <div class="text-[9px] font-medium uppercase leading-none tracking-wide text-zinc-500">Расход бюдж.</div>
                            <div class="text-right text-xs font-semibold tabular-nums text-rose-700 dark:text-rose-300">
                                {{ formatMoney(analytics.totals.actual_out_budget) }}
                            </div>
                        </div>
                        <div
                            v-if="analytics.plan_available && analytics.totals.plan_out > 0"
                            class="mt-0.5 text-right text-[9px] leading-none tabular-nums"
                            :class="(analytics.totals.budget_variance ?? 0) <= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-300'"
                        >
                            план {{ formatMoney(analytics.totals.plan_out) }}
                            · {{ formatSignedMoney(analytics.totals.budget_variance) }}
                        </div>
                    </article>
                    <article class="min-w-0 px-2 py-1.5">
                        <div class="flex items-baseline justify-between gap-2">
                            <div class="text-[9px] font-medium uppercase leading-none tracking-wide text-zinc-500">План</div>
                            <div class="text-right text-xs font-semibold tabular-nums text-sky-700 dark:text-sky-300">
                                {{ formatMoney(analytics.totals.plan_out) }}
                            </div>
                        </div>
                        <div
                            v-if="analytics.plan_available && analytics.totals.budget_execution_percent !== null"
                            class="mt-0.5 text-right text-[9px] leading-none text-zinc-500"
                        >
                            исп. {{ formatBusinessMarginPercent(analytics.totals.budget_execution_percent) }}
                        </div>
                    </article>
                </div>
            </section>

            <div
                v-if="widgetVisibility.picture || widgetVisibility.dynamics"
                class="grid gap-4 xl:grid-cols-2 xl:items-start"
            >
                <section v-if="widgetVisibility.picture && analytics.full_picture" :class="`${crmPanel} overflow-hidden`">
                    <div class="flex items-start justify-between gap-3 border-b border-zinc-200 px-3 py-2.5 dark:border-zinc-700">
                        <div>
                            <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Картина периода</h2>
                            <p class="mt-0.5 text-[11px] text-zinc-500 dark:text-zinc-400">
                                Операционный и управленческий контуры без дублей.
                            </p>
                        </div>
                    </div>
                    <div class="grid grid-cols-3 divide-x divide-zinc-200 border-b border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                        <article class="min-w-0 px-3 py-2.5">
                            <div class="text-[10px] uppercase tracking-wide text-sky-700 dark:text-sky-300">Операц.</div>
                            <div class="mt-1 text-[11px] text-zinc-600 dark:text-zinc-300">+{{ formatMoney(analytics.full_picture.operational.in) }}</div>
                            <div class="text-[11px] text-zinc-600 dark:text-zinc-300">−{{ formatMoney(analytics.full_picture.operational.out) }}</div>
                            <div class="mt-0.5 text-xs font-semibold tabular-nums">{{ formatMoney(analytics.full_picture.operational.net) }}</div>
                        </article>
                        <article class="min-w-0 px-3 py-2.5">
                            <div class="text-[10px] uppercase tracking-wide text-violet-700 dark:text-violet-300">Управл.</div>
                            <div class="mt-1 text-[11px] text-zinc-600 dark:text-zinc-300">+{{ formatMoney(analytics.full_picture.management.in) }}</div>
                            <div class="text-[11px] text-zinc-600 dark:text-zinc-300">−{{ formatMoney(analytics.full_picture.management.out) }}</div>
                            <div class="mt-0.5 text-xs font-semibold tabular-nums">{{ formatMoney(analytics.full_picture.management.net) }}</div>
                        </article>
                        <article class="min-w-0 px-3 py-2.5">
                            <div class="text-[10px] uppercase tracking-wide text-zinc-500">Суммарно</div>
                            <div class="mt-1 text-[11px] text-zinc-600 dark:text-zinc-300">+{{ formatMoney(analytics.full_picture.combined.in) }}</div>
                            <div class="text-[11px] text-zinc-600 dark:text-zinc-300">−{{ formatMoney(analytics.full_picture.combined.out) }}</div>
                            <div class="mt-0.5 text-xs font-semibold tabular-nums">{{ formatMoney(analytics.full_picture.combined.net) }}</div>
                        </article>
                    </div>
                    <div v-if="analytics.full_picture.rows?.length" class="max-h-64 overflow-auto">
                        <table class="min-w-full text-xs">
                            <thead class="sticky top-0 bg-zinc-50 text-left text-[10px] uppercase tracking-wide text-zinc-500 dark:bg-zinc-900/90">
                                <tr>
                                    <th class="px-3 py-1.5">Контур</th>
                                    <th class="px-3 py-1.5">Статья</th>
                                    <th class="px-3 py-1.5 text-right">+</th>
                                    <th class="px-3 py-1.5 text-right">−</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(row, index) in analytics.full_picture.rows"
                                    :key="`${row.source}-${row.category_id ?? index}`"
                                    class="border-t border-zinc-100 dark:border-zinc-800"
                                >
                                    <td class="px-3 py-1.5 text-zinc-500">{{ row.source_label }}</td>
                                    <td class="px-3 py-1.5">{{ row.name }}</td>
                                    <td class="px-3 py-1.5 text-right tabular-nums text-emerald-700 dark:text-emerald-300">{{ formatMoney(row.in) }}</td>
                                    <td class="px-3 py-1.5 text-right tabular-nums text-rose-700 dark:text-rose-300">{{ formatMoney(row.out) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <ManagementAccountingLedgerReport
                    v-if="widgetVisibility.dynamics"
                    :pivot="filteredPivot"
                    section="dynamics"
                />
            </div>

            <ManagementAccountingLedgerReport
                v-if="widgetVisibility.structure"
                :pivot="filteredPivot"
                section="structure"
            />

            <div v-if="widgetVisibility.planFact" id="sheet-plan-fact" class="scroll-mt-4 space-y-2">
                <ManagementAccountingVarianceTable
                    v-if="analytics.plan_available"
                    :variance-rows="filteredVarianceRows"
                    :payroll-variance="analytics.payroll_variance"
                    :plan-snapshot="analytics.plan_snapshot"
                    :plan-source="analytics.plan_source ?? 'none'"
                    :plan-official="Boolean(analytics.plan_official)"
                    :soft-map-ready="Boolean(analytics.soft_map_ready)"
                    :soft-map-unmapped-count="Number(analytics.soft_map_unmapped_count || 0)"
                />

                <p v-if="analytics.plan_source === 'live'" class="text-xs text-amber-700 dark:text-amber-300">
                    Черновик бюджета (live) — отклонения неофициальные. Freeze в «Бюджетировании» = официальный план/факт.
                </p>
                <p v-if="analytics.plan_source === 'snapshot'" class="text-xs text-emerald-700 dark:text-emerald-300">
                    Официальные отклонения по зафиксированному снимку плана.
                </p>
                <p v-if="analytics.soft_map_ready === false" class="text-xs text-amber-700 dark:text-amber-300">
                    Soft-map не готов: {{ analytics.soft_map_unmapped_count || 0 }} статей бюджета без категории УУ — pilot variance неполный.
                </p>
                <p v-if="!analytics.plan_available" class="text-xs text-amber-700 dark:text-amber-300">
                    Справочник бюджетирования недоступен — план расходов не рассчитан.
                </p>
            </div>
        </div>

        <section v-else-if="activeTab === 'categories'" :class="`${crmPanel} p-5`">
            <ManagementAccountingCategoryTree :tree="category_tree" />
        </section>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Settings2 } from 'lucide-vue-next';
import ManagementAccountingCategoryTree from '@/Components/Finance/ManagementAccountingCategoryTree.vue';
import ManagementAccountingLedgerReport from '@/Components/Finance/ManagementAccountingLedgerReport.vue';
import ManagementAccountingManualEntryModal from '@/Components/Finance/ManagementAccountingManualEntryModal.vue';
import ManagementAccountingThinCash from '@/Components/Finance/ManagementAccountingThinCash.vue';
import ManagementAccountingVarianceTable from '@/Components/Finance/ManagementAccountingVarianceTable.vue';
import PlanningWorkbookToc from '@/Components/Planning/PlanningWorkbookToc.vue';
import CrmLayout from '@/Layouts/CrmLayout.vue';
import { crmTabButtonClasses } from '@/support/crmAppearance.js';
import {
    crmBtnNeutral,
    crmPageLead,
    crmPageTitle,
    crmPanel,
    crmSegmented,
    crmSegmentedBtn,
    crmSegmentedBtnActive,
} from '@/support/crmUi.js';

defineOptions({
    layout: (h, page) =>
        h(CrmLayout, { activeKey: 'finance', activeSubKey: 'finance-management-accounting' }, () => page),
});

const WIDGET_STORAGE_KEY = 'traklo.uu.widgetVisibility.v1';

const defaultWidgetVisibility = () => ({
    kpi: true,
    picture: true,
    dynamics: true,
    structure: true,
    planFact: true,
});

const props = defineProps({
    filters: { type: Object, default: () => ({ tab: 'ledger', period_type: 'month', period_anchor: '', kind: 'all' }) },
    categories: { type: Array, default: () => [] },
    category_tree: { type: Array, default: () => [] },
    bank_accounts: { type: Array, default: () => [] },
    recent_manual_entries: { type: Array, default: () => [] },
    can_manage_manual_entries: { type: Boolean, default: false },
    analytics: { type: Object, required: true },
    thin_cash: { type: Object, default: () => ({}) },
    workbook: { type: Array, default: () => [] },
    budgeting_url: { type: String, default: null },
});

const tabs = [
    { key: 'ledger', label: 'Учёт' },
    { key: 'categories', label: 'Статьи учёта' },
    { key: 'cash', label: 'Касса' },
];

const widgetToggleOptions = [
    { key: 'kpi', label: 'Сводка (матрица)' },
    { key: 'picture', label: 'Картина периода' },
    { key: 'dynamics', label: 'Динамика' },
    { key: 'structure', label: 'Структура' },
    { key: 'planFact', label: 'План / факт' },
];

const widgetSettingsOpen = ref(false);
const widgetVisibility = reactive(defaultWidgetVisibility());

function loadWidgetVisibility() {
    try {
        const raw = window.localStorage.getItem(WIDGET_STORAGE_KEY);
        if (!raw) {
            return;
        }

        const parsed = JSON.parse(raw);
        if (!parsed || typeof parsed !== 'object') {
            return;
        }

        for (const option of widgetToggleOptions) {
            if (typeof parsed[option.key] === 'boolean') {
                widgetVisibility[option.key] = parsed[option.key];
            }
        }
    } catch {
        // ignore corrupt localStorage
    }
}

function persistWidgetVisibility() {
    try {
        window.localStorage.setItem(WIDGET_STORAGE_KEY, JSON.stringify({ ...widgetVisibility }));
    } catch {
        // ignore quota / private mode
    }
}

function onDocumentClick(event) {
    if (!widgetSettingsOpen.value) {
        return;
    }

    const target = event.target;
    if (target instanceof Element && target.closest('[aria-label="Настройки виджетов"], [aria-label="Видимость виджетов"]')) {
        return;
    }

    widgetSettingsOpen.value = false;
}

onMounted(() => {
    loadWidgetVisibility();
    document.addEventListener('click', onDocumentClick);
});

onUnmounted(() => {
    document.removeEventListener('click', onDocumentClick);
});

const activeTab = computed(() => props.filters.tab ?? 'ledger');
const kindFilter = computed(() => props.filters.kind || 'all');

const filteredVarianceRows = computed(() => {
    const rows = props.analytics.variance_rows ?? [];
    if (kindFilter.value === 'all') {
        return rows;
    }

    return rows.filter((row) => rowMatchesKindFilter(row, kindFilter.value));
});

const filteredPivot = computed(() => {
    const pivot = props.analytics.pivot ?? { columns: [], rows: [], time_series: [] };
    if (kindFilter.value === 'all') {
        return pivot;
    }

    return {
        ...pivot,
        rows: (pivot.rows || []).filter((row) => {
            if (row.is_summary) {
                return true;
            }

            return rowMatchesKindFilter(row, kindFilter.value);
        }),
    };
});

/** UI filter values (expense/income/…) ≠ DB kind (overhead/payroll_other/…). */
function rowMatchesKindFilter(row, kind) {
    const flow = row.flow || 'out';
    const rowKind = String(row.kind || '');
    const code = String(row.code || '');

    if (kind === 'expense') {
        return flow === 'out';
    }

    if (kind === 'income') {
        return flow === 'in';
    }

    if (kind === 'payroll') {
        return code === 'group_payroll'
            || code.startsWith('payroll_')
            || rowKind.includes('payroll');
    }

    if (kind === 'tax') {
        return code === 'group_taxes'
            || code.includes('tax')
            || rowKind.includes('tax');
    }

    return true;
}

function reloadWithFilters(overrides = {}) {
    router.get('/finance/management-accounting', {
        tab: overrides.tab ?? activeTab.value,
        period_type: overrides.period_type ?? props.filters.period_type ?? 'month',
        period_anchor: overrides.period_anchor ?? props.filters.period_anchor,
        kind: overrides.kind ?? props.filters.kind ?? 'all',
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function switchTab(tab) {
    reloadWithFilters({ tab });
}

function switchPeriodType(periodType) {
    reloadWithFilters({ tab: 'ledger', period_type: periodType });
}

function switchKind(kind) {
    reloadWithFilters({ tab: 'ledger', kind });
}

function shiftPeriod(direction) {
    const raw = props.filters.period_anchor;
    const anchor = raw ? new Date(`${raw}T12:00:00`) : new Date();
    if (Number.isNaN(anchor.getTime())) {
        return;
    }

    const periodType = props.filters.period_type ?? 'month';

    if (periodType === 'year') {
        anchor.setFullYear(anchor.getFullYear() + direction);
    } else if (periodType === 'quarter') {
        anchor.setMonth(anchor.getMonth() + direction * 3);
    } else {
        anchor.setMonth(anchor.getMonth() + direction);
    }

    const periodAnchor = `${anchor.getFullYear()}-${String(anchor.getMonth() + 1).padStart(2, '0')}-01`;

    reloadWithFilters({ tab: 'ledger', period_anchor: periodAnchor });
}

function formatMoney(value) {
    return new Intl.NumberFormat('ru-RU', {
        style: 'currency',
        currency: 'RUB',
        maximumFractionDigits: 0,
    }).format(Number(value) || 0);
}

function formatSignedMoney(value) {
    const amount = Number(value) || 0;
    const prefix = amount > 0 ? '+' : '';

    return `${prefix}${formatMoney(amount)}`;
}

function formatBusinessMarginPercent(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    return `${new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 1 }).format(Number(value))}%`;
}

function formatDate(value) {
    if (!value) return '—';
    return new Date(value).toLocaleDateString('ru-RU');
}
</script>
