<?php

namespace App\Support;

/**
 * AA/v5 default funnels copied into each tenant that has none.
 */
final class DefaultBusinessProcessCatalog
{
    /**
     * @return list<array{
     *     name: string,
     *     slug: string,
     *     description: string,
     *     sort_order: int,
     *     stages: list<array{
     *         name: string,
     *         duration_days: int,
     *         sequence: int,
     *         is_terminal?: bool,
     *         terminal_outcome?: string|null
     *     }>
     * }>
     */
    public static function processes(): array
    {
        return [
            [
                'name' => 'Получение деталей по перевозке',
                'slug' => 'transport-intake',
                'description' => 'Воронка от запроса до расчёта, согласования цены и решения по сделке.',
                'sort_order' => 10,
                'stages' => [
                    ['name' => 'Получение деталей по перевозке', 'duration_days' => 2, 'sequence' => 10],
                    ['name' => 'Расчёт цены', 'duration_days' => 3, 'sequence' => 20],
                    ['name' => 'Согласование цены', 'duration_days' => 5, 'sequence' => 30],
                    ['name' => 'Отказ', 'duration_days' => 0, 'sequence' => 40, 'is_terminal' => true, 'terminal_outcome' => 'lost'],
                    ['name' => 'Подписание', 'duration_days' => 0, 'sequence' => 50, 'is_terminal' => true, 'terminal_outcome' => 'won'],
                ],
            ],
            [
                'name' => 'Подписание контракта',
                'slug' => 'contract-signing',
                'description' => 'Сбор документов, согласование и закрытие разногласий.',
                'sort_order' => 20,
                'stages' => [
                    ['name' => 'Сбор документов', 'duration_days' => 3, 'sequence' => 10],
                    ['name' => 'Согласование', 'duration_days' => 5, 'sequence' => 20],
                    ['name' => 'Протокол разногласий', 'duration_days' => 7, 'sequence' => 30],
                    ['name' => 'Подписан', 'duration_days' => 0, 'sequence' => 40, 'is_terminal' => true, 'terminal_outcome' => 'won'],
                ],
            ],
        ];
    }
}
