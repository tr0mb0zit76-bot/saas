<?php

namespace App\Services\ManagementAccounting;

use RuntimeException;
use ZipArchive;

/**
 * Parses tenant bank-statement XLSX uploads for УУ.
 * Supports Sber «реестр» layout and VTB «выписка» layout (Дебет/Кредит/Назначение).
 */
class BankStatementXlsxParser
{
    public const FORMAT_SBER_REGISTRY = 'bank_registry_v1';

    public const FORMAT_VTB_STATEMENT = 'vtb_statement_v1';

    /**
     * @return array{
     *     format: string,
     *     account_number: ?string,
     *     period_from: ?string,
     *     period_to: ?string,
     *     lines: list<array{
     *         row_number: int,
     *         operation_date: string,
     *         description: string,
     *         direction: string,
     *         amount: float
     *     }>
     * }
     */
    public function parse(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('Файл выписки не найден.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Не удалось открыть XLSX-файл.');
        }

        $sharedStrings = $this->readSharedStrings($zip);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            throw new RuntimeException('Лист sheet1 не найден в XLSX.');
        }

        $rows = $this->parseSheetRows($sheetXml, $sharedStrings);
        $format = $this->detectFormat($rows);

        return match ($format) {
            self::FORMAT_VTB_STATEMENT => $this->parseVtb($rows),
            default => $this->parseSber($rows),
        };
    }

    /**
     * @param  array<int, list<string>>  $rows
     * @return array{
     *     format: string,
     *     account_number: ?string,
     *     period_from: ?string,
     *     period_to: ?string,
     *     lines: list<array{
     *         row_number: int,
     *         operation_date: string,
     *         description: string,
     *         direction: string,
     *         amount: float
     *     }>
     * }
     */
    private function parseSber(array $rows): array
    {
        $accountNumber = $this->detectAccountNumber($rows);
        $period = $this->detectPeriod($rows);
        $lines = [];
        $started = false;

        foreach ($rows as $rowNumber => $cells) {
            $joined = mb_strtolower(implode(' ', array_filter($cells, static fn (string $v): bool => $v !== '')));

            if (! $started) {
                if ($this->isSberHeaderRow($cells)) {
                    $started = true;
                }

                continue;
            }

            if ($this->isTotalRow($joined)) {
                break;
            }

            $parsed = $this->parseSberDataRow($rowNumber, $cells);
            if ($parsed !== null) {
                $lines[] = $parsed;
            }
        }

        if ($lines === []) {
            throw new RuntimeException('В выписке не найдено операций. Проверьте формат «Реестр банковских документов» или выписку ВТБ.');
        }

        $period = $this->fillPeriodFromLines($period, $lines);

        return [
            'format' => self::FORMAT_SBER_REGISTRY,
            'account_number' => $accountNumber,
            'period_from' => $period['from'],
            'period_to' => $period['to'],
            'lines' => $lines,
        ];
    }

    /**
     * @param  array<int, list<string>>  $rows
     * @return array{
     *     format: string,
     *     account_number: ?string,
     *     period_from: ?string,
     *     period_to: ?string,
     *     lines: list<array{
     *         row_number: int,
     *         operation_date: string,
     *         description: string,
     *         direction: string,
     *         amount: float
     *     }>
     * }
     */
    private function parseVtb(array $rows): array
    {
        $accountNumber = $this->detectAccountNumber($rows);
        $period = $this->detectPeriod($rows);
        $lines = [];
        $started = false;
        $map = null;

        foreach ($rows as $rowNumber => $cells) {
            $joined = mb_strtolower(implode(' ', array_filter($cells, static fn (string $v): bool => $v !== '')));

            if (! $started) {
                if ($this->isVtbHeaderRow($cells)) {
                    $map = $this->vtbColumnMap($cells);
                    $started = true;
                }

                continue;
            }

            if ($this->isTotalRow($joined)) {
                break;
            }

            $parsed = $this->parseVtbDataRow($rowNumber, $cells, $map ?? []);
            if ($parsed !== null) {
                $lines[] = $parsed;
            }
        }

        if ($lines === []) {
            throw new RuntimeException('В выписке ВТБ не найдено операций.');
        }

        $period = $this->fillPeriodFromLines($period, $lines);

        return [
            'format' => self::FORMAT_VTB_STATEMENT,
            'account_number' => $accountNumber,
            'period_from' => $period['from'],
            'period_to' => $period['to'],
            'lines' => $lines,
        ];
    }

    /**
     * @param  array<int, list<string>>  $rows
     */
    private function detectFormat(array $rows): string
    {
        foreach ($rows as $cells) {
            if ($this->isVtbHeaderRow($cells)) {
                return self::FORMAT_VTB_STATEMENT;
            }
            if ($this->isSberHeaderRow($cells)) {
                return self::FORMAT_SBER_REGISTRY;
            }
        }

        return self::FORMAT_SBER_REGISTRY;
    }

    /**
     * @param  list<string>  $cells
     */
    private function isSberHeaderRow(array $cells): bool
    {
        $joined = mb_strtolower(implode(' ', $cells));

        return str_contains($joined, 'дата')
            && (str_contains($joined, 'поступление') || str_contains($joined, 'списание'));
    }

    /**
     * @param  list<string>  $cells
     */
    private function isVtbHeaderRow(array $cells): bool
    {
        $joined = mb_strtolower(implode(' ', $cells));

        return str_contains($joined, 'дата')
            && (str_contains($joined, 'дебет') || str_contains($joined, 'кредит'))
            && (str_contains($joined, 'назначение') || str_contains($joined, 'контрагент'));
    }

    private function isTotalRow(string $joined): bool
    {
        return str_contains($joined, 'итого');
    }

    /**
     * @param  list<string>  $header
     * @return array{date: int, debit: int, credit: int, purpose: int}
     */
    private function vtbColumnMap(array $header): array
    {
        $map = [
            'date' => 0,
            'debit' => 7,
            'credit' => 8,
            'purpose' => 9,
        ];

        foreach ($header as $index => $label) {
            $low = mb_strtolower(trim($label));
            if ($low === 'дата') {
                $map['date'] = $index;
            } elseif (str_starts_with($low, 'дебет')) {
                $map['debit'] = $index;
            } elseif (str_starts_with($low, 'кредит')) {
                $map['credit'] = $index;
            } elseif (str_contains($low, 'назначение')) {
                $map['purpose'] = $index;
            }
        }

        return $map;
    }

    /**
     * @param  list<string>  $cells
     * @param  array{date?: int, debit?: int, credit?: int, purpose?: int}  $map
     * @return ?array{
     *     row_number: int,
     *     operation_date: string,
     *     description: string,
     *     direction: string,
     *     amount: float
     * }
     */
    private function parseVtbDataRow(int $rowNumber, array $cells, array $map): ?array
    {
        $dateIdx = $map['date'] ?? 0;
        $debitIdx = $map['debit'] ?? 7;
        $creditIdx = $map['credit'] ?? 8;
        $purposeIdx = $map['purpose'] ?? 9;

        $operationDate = $this->parseDate((string) ($cells[$dateIdx] ?? ''));
        $description = trim((string) ($cells[$purposeIdx] ?? ''));
        $debit = $this->parseAmount((string) ($cells[$debitIdx] ?? ''));
        $credit = $this->parseAmount((string) ($cells[$creditIdx] ?? ''));

        if ($operationDate === null || $description === '') {
            return null;
        }

        if ($credit > 0 && $debit <= 0) {
            return [
                'row_number' => $rowNumber,
                'operation_date' => $operationDate,
                'description' => $description,
                'direction' => 'in',
                'amount' => $credit,
            ];
        }

        if ($debit > 0 && $credit <= 0) {
            return [
                'row_number' => $rowNumber,
                'operation_date' => $operationDate,
                'description' => $description,
                'direction' => 'out',
                'amount' => $debit,
            ];
        }

        return null;
    }

    /**
     * @param  list<string>  $cells
     * @return ?array{
     *     row_number: int,
     *     operation_date: string,
     *     description: string,
     *     direction: string,
     *     amount: float
     * }
     */
    private function parseSberDataRow(int $rowNumber, array $cells): ?array
    {
        if (count($cells) < 4) {
            return null;
        }

        $dateRaw = $cells[1] ?? '';
        $description = trim((string) ($cells[2] ?? ''));
        $creditRaw = $cells[3] ?? '';
        $debitRaw = $cells[4] ?? '';

        $operationDate = $this->parseDate($dateRaw);
        if ($operationDate === null || $description === '') {
            return null;
        }

        $credit = $this->parseAmount($creditRaw);
        $debit = $this->parseAmount($debitRaw);

        if ($credit > 0 && $debit <= 0) {
            return [
                'row_number' => $rowNumber,
                'operation_date' => $operationDate,
                'description' => $description,
                'direction' => 'in',
                'amount' => $credit,
            ];
        }

        if ($debit > 0 && $credit <= 0) {
            return [
                'row_number' => $rowNumber,
                'operation_date' => $operationDate,
                'description' => $description,
                'direction' => 'out',
                'amount' => $debit,
            ];
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $document = simplexml_load_string($xml);
        if ($document === false) {
            return [];
        }

        $strings = [];
        foreach ($document->si as $item) {
            if (isset($item->t)) {
                $strings[] = (string) $item->t;

                continue;
            }

            $parts = [];
            foreach ($item->r as $run) {
                $parts[] = (string) ($run->t ?? '');
            }
            $strings[] = implode('', $parts);
        }

        return $strings;
    }

    /**
     * @return array<int, list<string>>
     */
    private function parseSheetRows(string $sheetXml, array $sharedStrings): array
    {
        $document = simplexml_load_string($sheetXml);
        if ($document === false) {
            return [];
        }

        $rows = [];
        $sheetData = $document->sheetData ?? null;
        if ($sheetData === null) {
            return [];
        }

        foreach ($sheetData->row as $row) {
            $rowIndex = (int) ($row['r'] ?? 0);
            $cells = [];

            foreach ($row->c as $cell) {
                $ref = (string) ($cell['r'] ?? '');
                $col = preg_replace('/\d+/', '', $ref) ?? '';
                $colIndex = $this->columnIndex($col);
                $cells[$colIndex] = trim($this->cellValue($cell, $sharedStrings));
            }

            if ($cells === []) {
                continue;
            }

            ksort($cells);
            $max = max(array_keys($cells));
            $dense = [];
            for ($i = 0; $i <= $max; $i++) {
                $dense[] = $cells[$i] ?? '';
            }
            $rows[$rowIndex] = $dense;
        }

        return $rows;
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split(strtoupper($letters)) as $char) {
            $index = $index * 26 + (ord($char) - 64);
        }

        return max(0, $index - 1);
    }

    /**
     * @param  \SimpleXMLElement  $cell
     */
    private function cellValue($cell, array $sharedStrings): string
    {
        $type = (string) ($cell['t'] ?? '');
        $value = (string) ($cell->v ?? '');

        if ($type === 's' && $value !== '' && isset($sharedStrings[(int) $value])) {
            return $sharedStrings[(int) $value];
        }

        if ($type === 'inlineStr') {
            return (string) ($cell->is->t ?? '');
        }

        return $value;
    }

    private function parseDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{2,4})$/', $value, $matches) === 1) {
            $year = (int) $matches[3];
            if ($year < 100) {
                $year += 2000;
            }

            return sprintf('%04d-%02d-%02d', $year, (int) $matches[2], (int) $matches[1]);
        }

        if (is_numeric($value)) {
            $serial = (float) $value;
            if ($serial > 20000 && $serial < 80000) {
                $unix = (int) round(($serial - 25569) * 86400);

                return gmdate('Y-m-d', $unix);
            }
        }

        $timestamp = strtotime($value);
        if ($timestamp === false) {
            return null;
        }

        return date('Y-m-d', $timestamp);
    }

    private function parseAmount(string $value): float
    {
        $normalized = str_replace([' ', "\xc2\xa0"], '', trim($value));
        $normalized = str_replace(',', '.', $normalized);

        if ($normalized === '' || ! is_numeric($normalized)) {
            return 0.0;
        }

        return round((float) $normalized, 2);
    }

    /**
     * @param  array<int, list<string>>  $rows
     * @return array{from: ?string, to: ?string}
     */
    private function detectPeriod(array $rows): array
    {
        $from = null;
        $to = null;

        foreach ($rows as $cells) {
            $joined = implode(' ', $cells);

            if (preg_match('/(?:с|от)\s*(\d{1,2}\.\d{1,2}\.\d{2,4})\s*(?:по|до|-)\s*(\d{1,2}\.\d{1,2}\.\d{2,4})/ui', $joined, $matches) === 1) {
                $from = $this->parseDate($matches[1]);
                $to = $this->parseDate($matches[2]);

                break;
            }

            if (preg_match('/начальн\w*\s+дата\s*:?\s*(\d{1,2}\.\d{1,2}\.\d{2,4}).{0,40}конечн\w*\s+дата\s*:?\s*(\d{1,2}\.\d{1,2}\.\d{2,4})/ui', $joined, $matches) === 1) {
                $from = $this->parseDate($matches[1]);
                $to = $this->parseDate($matches[2]);

                break;
            }
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * @param  array<int, list<string>>  $rows
     */
    private function detectAccountNumber(array $rows): ?string
    {
        foreach ($rows as $cells) {
            foreach ($cells as $cell) {
                if (preg_match('/\b(407\d{17})\b/', $cell, $matches) === 1) {
                    return $matches[1];
                }
            }
        }

        return null;
    }

    /**
     * @param  array{from: ?string, to: ?string}  $period
     * @param  list<array{operation_date: string}>  $lines
     * @return array{from: ?string, to: ?string}
     */
    private function fillPeriodFromLines(array $period, array $lines): array
    {
        if ($period['from'] !== null && $period['to'] !== null) {
            return $period;
        }

        foreach ($lines as $line) {
            $date = $line['operation_date'];
            $period['from'] = $period['from'] === null || $date < $period['from'] ? $date : $period['from'];
            $period['to'] = $period['to'] === null || $date > $period['to'] ? $date : $period['to'];
        }

        return $period;
    }
}
