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

        return $code === 'RU' ? 'ИНН' : 'Налоговый номер';
    }

    /** @return list<string> */
    public static function correspondentFields(): array
    {
        return [
            'non_resident_corr_bank_name',
            'non_resident_corr_bank_swift',
            'non_resident_corr_bank_bik',
            'non_resident_corr_settlement_account',
            'non_resident_corr_bank_account',
        ];
    }

    public static function normalizeCorrespondentValue(string $field, mixed $value): ?string
    {
        $raw = trim((string) ($value ?? ''));

        if ($raw === '') {
            return null;
        }

        if ($field === 'non_resident_corr_bank_swift') {
            return strtoupper(preg_replace('/\s+/u', '', $raw) ?? '');
        }

        if ($field === 'non_resident_corr_bank_bik' || $field === 'non_resident_corr_settlement_account') {
            return preg_replace('/\s+/u', '', $raw) ?? '';
        }

        return $raw;
    }

    /**
     * The correspondent SWIFT field used to hold either SWIFT or a Russian БИК.
     * Move a 9-digit БИК into its own field; any other value stays in SWIFT.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function splitCorrespondentSwiftAndBik(array $values): array
    {
        $swift = self::normalizeCorrespondentValue('non_resident_corr_bank_swift', $values['non_resident_corr_bank_swift'] ?? null);
        $bik = self::normalizeCorrespondentValue('non_resident_corr_bank_bik', $values['non_resident_corr_bank_bik'] ?? null);

        if ($bik === null && $swift !== null && preg_match('/^\d{9}$/', $swift) === 1) {
            $values['non_resident_corr_bank_bik'] = $swift;
            $values['non_resident_corr_bank_swift'] = null;
        }

        return $values;
    }

    /**
     * Old cards stored one correspondent on the contractor. Keep that data on
     * the primary account when the account rows do not already carry it.
     *
     * @param  array<int, mixed>  $accounts
     * @param  array<string, mixed>  $legacy
     * @return array<int, array<string, mixed>>
     */
    public static function attachLegacyCorrespondent(array $accounts, array $legacy, bool $accountsOwnCorrespondent): array
    {
        $rows = [];
        foreach ($accounts as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        if ($accountsOwnCorrespondent) {
            return $rows;
        }

        $hasLegacy = false;
        foreach (self::correspondentFields() as $field) {
            if (filled(self::normalizeCorrespondentValue($field, $legacy[$field] ?? null))) {
                $hasLegacy = true;
                break;
            }
        }

        if (! $hasLegacy) {
            return $rows;
        }

        if ($rows === []) {
            $rows[] = ['is_primary' => true, 'label' => 'Основной'];
        }

        $target = 0;
        foreach ($rows as $index => $row) {
            if (filter_var($row['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $target = $index;
                break;
            }
        }

        foreach (self::correspondentFields() as $field) {
            if (blank($rows[$target][$field] ?? null)) {
                $rows[$target][$field] = self::normalizeCorrespondentValue($field, $legacy[$field] ?? null);
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, mixed>  $accounts
     * @return array<string, string|null>
     */
    public static function correspondentFromPrimaryAccount(array $accounts): array
    {
        $primary = null;
        foreach ($accounts as $row) {
            if (! is_array($row)) {
                continue;
            }
            if ($primary === null) {
                $primary = $row;
            }
            if (filter_var($row['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $primary = $row;
                break;
            }
        }

        $values = [];
        foreach (self::correspondentFields() as $field) {
            $values[$field] = self::normalizeCorrespondentValue($field, is_array($primary) ? ($primary[$field] ?? null) : null);
        }

        return $values;
    }

    public static function accountsDeclareCorrespondent(mixed $accounts): bool
    {
        if (! is_array($accounts)) {
            return false;
        }

        foreach ($accounts as $row) {
            if (! is_array($row)) {
                continue;
            }
            foreach (self::correspondentFields() as $field) {
                if (array_key_exists($field, $row)) {
                    return true;
                }
            }
        }

        return false;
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
