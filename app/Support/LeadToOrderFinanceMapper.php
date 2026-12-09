<?php

declare(strict_types=1);

namespace App\Support;

final class LeadToOrderFinanceMapper
{
    /**
     * @param  list<array<string, mixed>>|null  $performers
     * @return list<array<string, mixed>>
     */
    public static function contractorsCosts(
        ?array $performers,
        string $fallbackCurrency = 'RUB',
        ?string $fallbackPaymentForm = 'no_vat',
        mixed $calculatedCostFallback = null,
    ): array {
        $normalized = LeadPerformerPayloadNormalizer::normalizeList($performers, $fallbackCurrency);
        $defaultPayment = $fallbackPaymentForm ?: 'no_vat';
        $contractorsCosts = [];

        foreach ($normalized as $performer) {
            if ($performer['estimated_cost'] === null) {
                continue;
            }

            $contractorsCosts[] = [
                'stage' => $performer['stage'],
                'contractor_id' => $performer['contractor_id'],
                'amount' => $performer['estimated_cost'],
                'currency' => $performer['currency'] ?? $fallbackCurrency,
                'payment_form' => $performer['payment_form'] ?: $defaultPayment,
                'payment_schedule' => [],
            ];
        }

        if ($contractorsCosts === [] && $calculatedCostFallback !== null && $calculatedCostFallback !== '') {
            $contractorsCosts[] = [
                'stage' => 'leg_1',
                'contractor_id' => null,
                'amount' => $calculatedCostFallback,
                'currency' => $fallbackCurrency,
                'payment_form' => $defaultPayment,
                'payment_schedule' => [],
            ];
        }

        return $contractorsCosts;
    }
}
