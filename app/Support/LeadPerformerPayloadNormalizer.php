<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;
use InvalidArgumentException;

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

        $offers = self::normalizeOffers(
            is_array($performer['offers'] ?? null) ? $performer['offers'] : null,
            $performer,
            $defaultCurrency,
        );

        if (count($offers) === 1 && ! self::hasExplicitSelected($offers)) {
            $offers[0]['selected'] = true;
        }

        $selected = self::selectedOffer($offers);

        return self::projectRoot($stage, $offers, $selected, $defaultCurrency);
    }

    /**
     * @return array<string, mixed>
     */
    public static function blank(string $stage = 'leg_1', ?string $defaultCurrency = null): array
    {
        return self::projectRoot(
            self::normalizeStage($stage, 0),
            [],
            null,
            $defaultCurrency,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $performers
     */
    public static function assertConvertible(array $performers): void
    {
        foreach ($performers as $performer) {
            if (! is_array($performer)) {
                continue;
            }

            $offers = is_array($performer['offers'] ?? null) ? $performer['offers'] : [];
            if (count($offers) < 2) {
                continue;
            }

            $selectedCount = 0;
            foreach ($offers as $offer) {
                if (is_array($offer) && ($offer['selected'] ?? false)) {
                    $selectedCount++;
                }
            }

            if ($selectedCount !== 1) {
                $stage = (string) ($performer['stage'] ?? 'leg');
                throw new InvalidArgumentException(
                    "На плече {$stage} несколько оферт — выберите победителя (★) перед конвертацией.",
                );
            }
        }
    }

    /**
     * RUB-normalized sum of selected (or sole) offers.
     *
     * @param  list<array<string, mixed>>  $performers
     * @return array{
     *     amount_rub: float|null,
     *     by_currency: array<string, float>,
     *     rates: array<string, float>
     * }
     */
    public static function selectedCostRollup(array $performers): array
    {
        $byCurrency = [];
        $rates = [];
        $amountRub = 0.0;
        $has = false;

        foreach (self::normalizeList($performers) as $performer) {
            $selected = self::selectedOffer(is_array($performer['offers'] ?? null) ? $performer['offers'] : []);
            if ($selected === null || $selected['amount'] === null) {
                continue;
            }

            $has = true;
            $currency = $selected['currency'];
            $rate = (float) $selected['exchange_rate'];
            $amount = (float) $selected['amount'];
            $byCurrency[$currency] = ($byCurrency[$currency] ?? 0.0) + $amount;
            if ($currency !== 'RUB') {
                $rates[$currency] = $rate;
            }
            $amountRub += $amount * $rate;
        }

        return [
            'amount_rub' => $has ? round($amountRub, 2) : null,
            'by_currency' => array_map(
                static fn (float $amount): float => round($amount, 2),
                $byCurrency,
            ),
            'rates' => $rates,
        ];
    }

    /**
     * Apply margin percent to each currency component of selected costs.
     *
     * @param  array<string, float>  $costByCurrency
     * @return array<string, float>
     */
    public static function priceByCurrency(array $costByCurrency, float $marginPercent): array
    {
        $factor = 1 + ($marginPercent / 100);

        $priced = [];
        foreach ($costByCurrency as $currency => $amount) {
            $priced[$currency] = round(((float) $amount) * $factor, 2);
        }

        return $priced;
    }

    /**
     * True margin on sell: customer_rate = cost / (1 − margin%).
     */
    public static function customerRateFromDesiredMargin(float $costRub, float $marginPercent): ?float
    {
        if ($costRub < 0 || $marginPercent >= 100) {
            return null;
        }

        return round($costRub / (1 - ($marginPercent / 100)), 2);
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

    /**
     * @param  list<array<string, mixed>>|null  $offers
     * @param  array<string, mixed>  $legacyPerformer
     * @return list<array<string, mixed>>
     */
    private static function normalizeOffers(?array $offers, array $legacyPerformer, ?string $defaultCurrency): array
    {
        if ($offers === null || $offers === []) {
            return self::migrateLegacyOffer($legacyPerformer, $defaultCurrency);
        }

        $normalized = [];
        $selectedSeen = false;

        foreach ($offers as $offer) {
            if (! is_array($offer)) {
                continue;
            }

            $row = self::normalizeOffer($offer, $defaultCurrency);
            if ($row['selected']) {
                if ($selectedSeen) {
                    $row['selected'] = false;
                } else {
                    $selectedSeen = true;
                }
            }
            $normalized[] = $row;
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $legacy
     * @return list<array<string, mixed>>
     */
    private static function migrateLegacyOffer(array $legacy, ?string $defaultCurrency): array
    {
        $hasCost = ($legacy['estimated_cost'] ?? null) !== null && $legacy['estimated_cost'] !== '';
        $hasContractor = ($legacy['contractor_id'] ?? null) !== null && $legacy['contractor_id'] !== '';

        if (! $hasCost && ! $hasContractor) {
            return [];
        }

        return [self::normalizeOffer([
            'id' => 'lo_migrated_'.self::normalizeStage(isset($legacy['stage']) ? (string) $legacy['stage'] : null, 0),
            'contractor_id' => $legacy['contractor_id'] ?? null,
            'contractor_name' => $legacy['contractor_name'] ?? null,
            'amount' => $legacy['estimated_cost'] ?? null,
            'currency' => $legacy['currency'] ?? $defaultCurrency,
            'exchange_rate' => 1,
            'payment_form' => $legacy['payment_form'] ?? null,
            'payment_schedule' => $legacy['payment_schedule'] ?? [],
            'selected' => true,
            'note' => null,
            'source' => 'migrated',
        ], $defaultCurrency)];
    }

    /**
     * @param  array<string, mixed>  $offer
     * @return array<string, mixed>
     */
    private static function normalizeOffer(array $offer, ?string $defaultCurrency): array
    {
        $contractorId = $offer['contractor_id'] ?? null;
        if ($contractorId !== null && $contractorId !== '') {
            $contractorId = (int) $contractorId;
        } else {
            $contractorId = null;
        }

        $amount = $offer['amount'] ?? null;
        if ($amount !== null && $amount !== '') {
            $amount = round((float) $amount, 2);
        } else {
            $amount = null;
        }

        $currency = self::normalizeCurrency(
            isset($offer['currency']) ? (string) $offer['currency'] : null,
            $defaultCurrency,
        );

        $exchangeRate = $offer['exchange_rate'] ?? null;
        if ($currency === 'RUB') {
            $exchangeRate = 1.0;
        } elseif ($exchangeRate !== null && $exchangeRate !== '') {
            $exchangeRate = max(0.0, (float) $exchangeRate);
        } else {
            $exchangeRate = null;
        }

        $paymentForm = self::nullIfEmpty($offer['payment_form'] ?? null);
        if ($paymentForm !== null) {
            $allowed = PaymentFormDictionary::allowedCodesForValidation();
            if (! in_array($paymentForm, $allowed, true)) {
                $paymentForm = null;
            }
        }

        $schedule = $offer['payment_schedule'] ?? [];
        if (! is_array($schedule)) {
            $schedule = [];
        }

        $id = trim((string) ($offer['id'] ?? ''));
        if ($id === '') {
            $id = 'lo_'.Str::lower(Str::ulid()->toBase32());
        }

        return [
            'id' => substr($id, 0, 64),
            'contractor_id' => $contractorId,
            'contractor_name' => self::nullIfEmpty($offer['contractor_name'] ?? null),
            'amount' => $amount,
            'currency' => $currency,
            'exchange_rate' => $exchangeRate,
            'payment_form' => $paymentForm,
            'payment_schedule' => $schedule,
            'selected' => (bool) ($offer['selected'] ?? false),
            'note' => self::nullIfEmpty($offer['note'] ?? null),
            'source' => self::nullIfEmpty($offer['source'] ?? null) ?? 'manual',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $offers
     * @param  array<string, mixed>|null  $selected
     * @return array<string, mixed>
     */
    private static function projectRoot(
        string $stage,
        array $offers,
        ?array $selected,
        ?string $defaultCurrency,
    ): array {
        return [
            'stage' => $stage,
            'contractor_id' => $selected['contractor_id'] ?? null,
            'contractor_name' => $selected['contractor_name'] ?? null,
            'estimated_cost' => $selected['amount'] ?? null,
            'currency' => $selected['currency'] ?? self::normalizeCurrency(null, $defaultCurrency),
            'exchange_rate' => $selected['exchange_rate'] ?? ($selected === null ? 1.0 : null),
            'payment_form' => $selected['payment_form'] ?? null,
            'payment_schedule' => $selected['payment_schedule'] ?? [],
            'offers' => $offers,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $offers
     * @return array<string, mixed>|null
     */
    private static function selectedOffer(array $offers): ?array
    {
        foreach ($offers as $offer) {
            if (($offer['selected'] ?? false) === true) {
                return $offer;
            }
        }

        if (count($offers) === 1) {
            return $offers[0];
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $offers
     */
    private static function hasExplicitSelected(array $offers): bool
    {
        foreach ($offers as $offer) {
            if (($offer['selected'] ?? false) === true) {
                return true;
            }
        }

        return false;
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
