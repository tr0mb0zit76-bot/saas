<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Builds client-offer totals from precalculation service lines.
 * Exchange rates follow the existing «курс к ₽» pattern (RUB per 1 unit of currency).
 */
final class LeadPrecalculationOfferCalculator
{
    /**
     * @param  array{mode?: string, currency?: string, exchange_rates?: array<string, mixed>}  $offer
     * @param  list<array<string, mixed>>  $serviceLines  normalized service lines (native amount+currency+exchange_rate)
     * @return array{
     *     mode: string,
     *     currency: string,
     *     exchange_rates: array<string, float>,
     *     totals_by_currency: array<string, float>,
     *     logistics_by_currency: array<string, float>,
     *     single_total: float|null,
     *     logistics_single_total: float|null,
     *     warnings: list<string>
     * }
     */
    public static function compute(array $offer, array $serviceLines): array
    {
        $mode = ($offer['mode'] ?? 'breakdown') === 'single' ? 'single' : 'breakdown';
        $offerCurrency = LeadPerformerPayloadNormalizer::normalizeCurrency(
            isset($offer['currency']) ? (string) $offer['currency'] : null,
            'RUB',
        );

        $rates = [];
        foreach ($offer['exchange_rates'] ?? [] as $code => $rate) {
            $normalizedCode = LeadPerformerPayloadNormalizer::normalizeCurrency((string) $code, null);
            if (! is_numeric($rate) || (float) $rate <= 0) {
                continue;
            }
            $rates[$normalizedCode] = (float) $rate;
        }

        $totalsByCurrency = [];
        $logisticsByCurrency = [];
        $warnings = [];

        foreach ($serviceLines as $line) {
            if (! is_array($line) || $line['amount'] === null) {
                continue;
            }

            $currency = LeadPerformerPayloadNormalizer::normalizeCurrency(
                isset($line['currency']) ? (string) $line['currency'] : null,
                'RUB',
            );
            $amount = round((float) $line['amount'], 2);
            $totalsByCurrency[$currency] = round(($totalsByCurrency[$currency] ?? 0.0) + $amount, 2);

            if (($line['kind'] ?? '') === 'logistics') {
                $logisticsByCurrency[$currency] = round(($logisticsByCurrency[$currency] ?? 0.0) + $amount, 2);
            }

            // Prefer line-level rate into the shared map for single mode.
            if ($currency !== 'RUB' && isset($line['exchange_rate']) && is_numeric($line['exchange_rate']) && (float) $line['exchange_rate'] > 0) {
                $rates[$currency] = (float) $line['exchange_rate'];
            }
        }

        $singleTotal = null;
        $logisticsSingle = null;

        if ($mode === 'single') {
            $singleTotal = self::convertMapToCurrency($totalsByCurrency, $offerCurrency, $rates, $warnings, 'услуг');
            $logisticsSingle = self::convertMapToCurrency($logisticsByCurrency, $offerCurrency, $rates, $warnings, 'логистики');
        }

        return [
            'mode' => $mode,
            'currency' => $offerCurrency,
            'exchange_rates' => $rates,
            'totals_by_currency' => $totalsByCurrency,
            'logistics_by_currency' => $logisticsByCurrency,
            'single_total' => $singleTotal,
            'logistics_single_total' => $logisticsSingle,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * @param  array<string, float>  $byCurrency
     * @param  array<string, float>  $ratesToRub
     * @param  list<string>  $warnings
     */
    private static function convertMapToCurrency(
        array $byCurrency,
        string $offerCurrency,
        array $ratesToRub,
        array &$warnings,
        string $label,
    ): ?float {
        if ($byCurrency === []) {
            return null;
        }

        $totalRub = 0.0;

        foreach ($byCurrency as $currency => $amount) {
            $toRub = self::rateToRub($currency, $ratesToRub, $warnings, $label);
            if ($toRub === null) {
                return null;
            }
            $totalRub += $amount * $toRub;
        }

        $offerToRub = self::rateToRub($offerCurrency, $ratesToRub, $warnings, 'оферты');
        if ($offerToRub === null || $offerToRub <= 0) {
            return null;
        }

        return round($totalRub / $offerToRub, 2);
    }

    /**
     * @param  array<string, float>  $ratesToRub
     * @param  list<string>  $warnings
     */
    private static function rateToRub(string $currency, array $ratesToRub, array &$warnings, string $label): ?float
    {
        if ($currency === 'RUB') {
            return 1.0;
        }

        if (! isset($ratesToRub[$currency]) || $ratesToRub[$currency] <= 0) {
            $warnings[] = "Укажите курс {$currency} к ₽ для пересчёта {$label}.";

            return null;
        }

        return $ratesToRub[$currency];
    }
}
