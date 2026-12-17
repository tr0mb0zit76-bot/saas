<?php

declare(strict_types=1);

namespace App\Support;

final class LeadToOrderFinanceMapper
{
    /**
     * @param  list<array<string, mixed>>|null  $performers
     * @return list<array<string, mixed>>
     */
    public static function contractorsCosts(?array $performers): array
    {
        $normalized = LeadPerformerPayloadNormalizer::normalizeList($performers);
        $contractorsCosts = [];

        foreach ($normalized as $performer) {
            $offers = is_array($performer['offers'] ?? null) ? $performer['offers'] : [];
            $selected = null;
            foreach ($offers as $offer) {
                if (is_array($offer) && ($offer['selected'] ?? false)) {
                    $selected = $offer;
                    break;
                }
            }
            if ($selected === null && count($offers) === 1 && is_array($offers[0])) {
                $selected = $offers[0];
            }
            if ($selected === null) {
                continue;
            }
            if ($selected['amount'] === null) {
                continue;
            }

            $schedule = $selected['payment_schedule'] ?? [];
            if (! is_array($schedule)) {
                $schedule = [];
            }

            $contractorsCosts[] = [
                'stage' => $performer['stage'],
                'contractor_id' => $selected['contractor_id'],
                'amount' => $selected['amount'],
                'currency' => $selected['currency'] ?? 'RUB',
                'payment_form' => $selected['payment_form'],
                'payment_schedule' => $schedule,
            ];
        }

        return $contractorsCosts;
    }
}
