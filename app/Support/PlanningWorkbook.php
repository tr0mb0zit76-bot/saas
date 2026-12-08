<?php

namespace App\Support;

/**
 * ADR-023: semantic workbook sheets (named tabs), not an Excel clone.
 *
 * Host-scoped on purpose: УУ must not show Бюджетирование peer-tabs (e.g. «Драйверы»),
 * and Budgeting should not pretend УУ sheets are local anchors.
 */
class PlanningWorkbook
{
    public const HOST_BUDGETING = 'budgeting';

    public const HOST_UA = 'ua';

    /**
     * @return list<array{
     *     key: string,
     *     label: string,
     *     host: string,
     *     href: string,
     *     anchor: string|null,
     *     hint: string,
     *     external?: bool,
     *     active?: bool
     * }>
     */
    public static function sheets(
        bool $canBudgeting,
        bool $canManagementAccounting,
        ?string $activeKey = null,
        ?string $hostScope = null,
    ): array {
        $sheets = [];

        $includeBudgeting = $canBudgeting
            && ($hostScope === null || $hostScope === self::HOST_BUDGETING);
        $includeUa = $canManagementAccounting
            && ($hostScope === null || $hostScope === self::HOST_UA);

        if ($includeBudgeting) {
            $budgeting = route('budgeting.index');
            $sheets = array_merge($sheets, [
                [
                    'key' => 'drivers',
                    'label' => 'Драйверы',
                    'host' => self::HOST_BUDGETING,
                    'href' => $budgeting.'#sheet-drivers',
                    'anchor' => 'sheet-drivers',
                    'hint' => 'N, маржа/голову, взносы, горизонт',
                ],
                [
                    'key' => 'opex',
                    'label' => 'План OPEX',
                    'host' => self::HOST_BUDGETING,
                    'href' => $budgeting.'#sheet-opex',
                    'anchor' => 'sheet-opex',
                    'hint' => 'Статьи, soft-map → УУ',
                ],
                [
                    'key' => 'timeline',
                    'label' => 'Вехи',
                    'host' => self::HOST_BUDGETING,
                    'href' => $budgeting.'#sheet-timeline',
                    'anchor' => 'sheet-timeline',
                    'hint' => 'Ноль месяца, накопление, пик финансирования',
                ],
                [
                    'key' => 'cvp',
                    'label' => 'CVP',
                    'host' => self::HOST_BUDGETING,
                    'href' => $budgeting.'#sheet-cvp',
                    'anchor' => 'sheet-cvp',
                    'hint' => 'Пост./перем. из typed OPEX — не касса',
                ],
            ]);
        }

        if ($includeUa) {
            $ua = route('finance.management-accounting.index');
            $sheets = array_merge($sheets, [
                [
                    'key' => 'articles',
                    'label' => 'Статьи',
                    'host' => self::HOST_UA,
                    'href' => $ua.'?tab=categories',
                    'anchor' => null,
                    'hint' => 'Дерево статей УУ',
                ],
                [
                    'key' => 'plan_fact',
                    'label' => 'План / факт',
                    'host' => self::HOST_UA,
                    'href' => $ua.'?tab=ledger#sheet-plan-fact',
                    'anchor' => 'sheet-plan-fact',
                    'hint' => 'План | факт | Δ',
                ],
            ]);

            // Thin cash lives under График оплат — explicit hop, not a fake УУ tab.
            $sheets[] = [
                'key' => 'cash_external',
                'label' => 'Наличные / карта',
                'host' => 'cashflow',
                'href' => route('finance.index', [
                    'section' => 'cashflow',
                    'cashflow_tab' => 'instruments',
                ]),
                'anchor' => null,
                'hint' => 'Тонкая касса в графике оплат',
                'external' => true,
            ];
        }

        // Explicit cross-module hop from Budgeting → УУ plan/fact (not a fake local tab).
        if ($hostScope === self::HOST_BUDGETING && $canManagementAccounting) {
            $ua = route('finance.management-accounting.index');
            $sheets[] = [
                'key' => 'plan_fact_external',
                'label' => 'План / факт (УУ)',
                'host' => self::HOST_UA,
                'href' => $ua.'?tab=ledger#sheet-plan-fact',
                'anchor' => 'sheet-plan-fact',
                'hint' => 'Откроет управленческий учёт',
                'external' => true,
            ];
        }

        return array_map(static function (array $sheet) use ($activeKey): array {
            $sheet['active'] = $activeKey !== null && $sheet['key'] === $activeKey;
            $sheet['external'] = (bool) ($sheet['external'] ?? false);

            return $sheet;
        }, $sheets);
    }
}
