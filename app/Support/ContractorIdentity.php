<?php

namespace App\Support;

final class ContractorIdentity
{
    public static function normalizeName(mixed $value): string
    {
        return trim((string) ($value ?? ''));
    }

    /**
     * Russian residents: digits only. Non-residents (or identifiers with letters)
     * keep the foreign tax id, including values such as 91150781MACFYMMY6A.
     */
    public static function normalizeInn(mixed $value, bool $nonResident = false): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $raw = trim((string) $value);

        if ($raw === '') {
            return null;
        }

        if (self::preservesForeignTaxId($raw, $nonResident)) {
            $kept = preg_replace('/\s+/u', '', $raw) ?? '';

            return $kept === '' ? null : $kept;
        }

        $digits = preg_replace('/\D/u', '', $raw) ?? '';

        return $digits === '' ? null : $digits;
    }

    public static function preservesForeignTaxId(mixed $value, bool $nonResident = false): bool
    {
        if ($nonResident) {
            return true;
        }

        return (bool) preg_match('/[A-Za-z]/', (string) ($value ?? ''));
    }

    public static function shouldSkipRussianPartyLookup(mixed $value, bool $nonResident = false): bool
    {
        return self::preservesForeignTaxId($value, $nonResident);
    }

    /**
     * Country wins when it is set. An empty country keeps a legacy non-resident
     * flag; otherwise a missing country means Russia.
     *
     * @return array{0: string|null, 1: bool}
     */
    public static function resolveRegistration(mixed $country, bool $requestedNonResident = false): array
    {
        $code = strtoupper(trim((string) ($country ?? '')));

        if ($code === '') {
            if ($requestedNonResident) {
                return [null, true];
            }

            return ['RU', false];
        }

        return [$code, $code !== 'RU'];
    }

    public static function isRussianResident(mixed $country, bool $nonResident = false): bool
    {
        [, $resolvedNonResident] = self::resolveRegistration($country, $nonResident);

        return ! $resolvedNonResident;
    }

    public static function taxIdLabel(mixed $country, bool $nonResident = false): string
    {
        $code = strtoupper(trim((string) ($country ?? '')));

        if ($code === '' && ! $nonResident) {
            $code = 'RU';
        }

        return match ($code) {
            'RU' => 'ИНН',
            'KZ' => 'БИН / ИИН',
            default => 'Налоговый номер',
        };
    }

    public static function normalizeBankAccountNumber(mixed $value, mixed $countryCode): ?string
    {
        $raw = trim((string) ($value ?? ''));

        if ($raw === '') {
            return null;
        }

        $country = strtoupper(trim((string) ($countryCode ?? '')));

        if ($country === '' || $country === 'RU' || $country === 'CN') {
            $digits = preg_replace('/\D/u', '', $raw) ?? '';

            return $digits === '' ? null : $digits;
        }

        $kept = preg_replace('/\s+/u', '', $raw) ?? '';

        return $kept === '' ? null : $kept;
    }
}
