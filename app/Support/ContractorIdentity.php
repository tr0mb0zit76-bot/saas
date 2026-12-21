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
}
