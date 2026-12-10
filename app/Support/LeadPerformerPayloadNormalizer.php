<?php

declare(strict_types=1);

namespace App\Support;

final class LeadPerformerPayloadNormalizer
{
    /**
     * @param  list<array<string, mixed>>|null  $performers
     * @return list<array<string, mixed>>
     */
    public static function normalizeList(?array $performers, ?string $defaultCurrency = null): array
    {
        if (! is_array($performers) || $performers === []) {
            return [self::blank('leg_1', $defaultCurrency)];
        }

        $normalized = [];
        foreach ($performers as $index => $performer) {
            if (! is_array($performer)) {
                continue;
            }

            $normalized[] = self::normalizeOne($performer, $index, $defaultCurrency);
        }

        return $normalized !== [] ? $normalized : [self::blank('leg_1', $defaultCurrency)];
    }

    /**
     * @param  array<string, mixed>  $performer
     * @return array<string, mixed>
     */
    public static function normalizeOne(array $performer, int $index = 0, ?string $defaultCurrency = null): array
    {
        $stage = self::normalizeStage(
            isset($performer['stage']) ? (string) $performer['stage'] : null,
            $index,
        );

        $contractorId = $performer['contractor_id'] ?? null;
        if ($contractorId !== null && $contractorId !== '') {
            $contractorId = (int) $contractorId;
        } else {
            $contractorId = null;
        }

        $estimatedCost = $performer['estimated_cost'] ?? null;
        if ($estimatedCost !== null && $estimatedCost !== '') {
            $estimatedCost = round((float) $estimatedCost, 2);
        } else {
            $estimatedCost = null;
        }

        $currency = self::normalizeCurrency(
            isset($performer['currency']) ? (string) $performer['currency'] : null,
            $defaultCurrency,
        );

        $paymentForm = self::nullIfEmpty($performer['payment_form'] ?? null);
        if ($paymentForm !== null) {
            $allowed = PaymentFormDictionary::allowedCodesForValidation();
            if (! in_array($paymentForm, $allowed, true)) {
                $paymentForm = null;
            }
        }

        return [
            'stage' => $stage,
            'contractor_id' => $contractorId,
            'contractor_name' => self::nullIfEmpty($performer['contractor_name'] ?? null),
            'estimated_cost' => $estimatedCost,
            'currency' => $currency,
            'payment_form' => $paymentForm,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function blank(string $stage = 'leg_1', ?string $defaultCurrency = null): array
    {
        return [
            'stage' => self::normalizeStage($stage, 0),
            'contractor_id' => null,
            'contractor_name' => null,
            'estimated_cost' => null,
            'currency' => self::normalizeCurrency(null, $defaultCurrency),
            'payment_form' => null,
        ];
    }

    /**
     * Sum estimated costs when every priced leg shares one currency; otherwise null.
     *
     * @param  list<array<string, mixed>>  $performers
     * @return array{amount: float|null, currency: string|null, mixed: bool, by_currency: array<string, float>}
     */
    public static function costRollup(array $performers): array
    {
        $byCurrency = [];

        foreach ($performers as $performer) {
            if (! is_array($performer) || $performer['estimated_cost'] === null) {
                continue;
            }

            $currency = self::normalizeCurrency(
                isset($performer['currency']) ? (string) $performer['currency'] : null,
                null,
            );
            $byCurrency[$currency] = ($byCurrency[$currency] ?? 0.0) + (float) $performer['estimated_cost'];
        }

        if ($byCurrency === []) {
            return [
                'amount' => null,
                'currency' => null,
                'mixed' => false,
                'by_currency' => [],
            ];
        }

        $currencies = array_keys($byCurrency);
        $mixed = count($currencies) > 1;

        return [
            'amount' => $mixed ? null : round(reset($byCurrency), 2),
            'currency' => $mixed ? null : (string) $currencies[0],
            'mixed' => $mixed,
            'by_currency' => array_map(
                static fn (float $amount): float => round($amount, 2),
                $byCurrency,
            ),
        ];
    }

    public static function normalizeCurrency(?string $currency, ?string $defaultCurrency = null): string
    {
        $value = strtoupper(trim((string) ($currency ?? '')));
        $allowed = CurrencyDictionary::allowedCodes();

        if ($value !== '' && in_array($value, $allowed, true)) {
            return $value;
        }

        $fallback = strtoupper(trim((string) ($defaultCurrency ?? 'RUB')));
        if ($fallback !== '' && in_array($fallback, $allowed, true)) {
            return $fallback;
        }

        return 'RUB';
    }

    private static function normalizeStage(?string $stage, int $fallbackIndex): string
    {
        $value = trim((string) ($stage ?? ''));
        if ($value === '') {
            return 'leg_'.($fallbackIndex + 1);
        }

        if (preg_match('/^leg_(\d+)$/i', $value, $matches) === 1) {
            return 'leg_'.$matches[1];
        }

        if (preg_match('/^Плечо\s+(\d+)$/u', $value, $matches) === 1) {
            return 'leg_'.$matches[1];
        }

        if (preg_match('/^\d+$/', $value) === 1) {
            return 'leg_'.$value;
        }

        return $value;
    }

    private static function nullIfEmpty(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
