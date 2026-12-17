<?php

namespace App\Services\ManagementAccounting;

use RuntimeException;
use ZipArchive;

/**
 * Parses tenant bank-statement uploads for УУ.
 * Supports Sber «реестр» (OOXML), VTB «выписка» (OOXML), ATB/faktura SpreadsheetML (.xls ± zip).
 */
class BankStatementXlsxParser
{
    public const FORMAT_SBER_REGISTRY = 'bank_registry_v1';

    public const FORMAT_VTB_STATEMENT = 'vtb_statement_v1';

    public const FORMAT_ATB_FAKTURA = 'atb_faktura_v1';

    public const CONFIDENCE_HIGH = 'high';

    public const CONFIDENCE_MEDIUM = 'medium';

    public const CONFIDENCE_LOW = 'low';

    /**
     * @return array{
     *     format: string,
     *     account_number: ?string,
     *     period_from: ?string,
     *     period_to: ?string,
     *     detect_confidence: string,
     *     lines: list<array{
     *         row_number: int,
     *         operation_date: string,
     *         description: string,
     *         direction: string,
     *         amount: float
     *     }>
     * }
     */
    public function parse(string $path, ?string $forcedFormat = null): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('Файл выписки не найден.');
        }

        $forcedFormat = $this->normalizeForcedFormat($forcedFormat);
        $resolved = $this->resolveReadablePath($path);
        $workingPath = $resolved['path'];
        $cleanup = $resolved['cleanup'];

        try {
            $kind = $this->sniffContainer($workingPath);

            if ($kind === 'spreadsheetml') {
                return $this->parseSpreadsheetMl($workingPath, $forcedFormat);
            }

            if ($kind === 'ooxml') {
                return $this->parseOoxml($workingPath, $forcedFormat);
            }

            throw new RuntimeException('Не удалось определить формат файла выписки (нужен XLSX, SpreadsheetML .xls или ZIP с ними).');
        } finally {
            if ($cleanup !== null && is_file($cleanup)) {
                @unlink($cleanup);
            }
        }
    }

    /**
     * @return array{path: string, cleanup: ?string}
     */
    private function resolveReadablePath(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return ['path' => $path, 'cleanup' => null];
        }

        // OOXML xlsx is also a zip — leave as-is when it has xl/worksheets.
        if ($zip->locateName('xl/worksheets/sheet1.xml') !== false
            || $zip->locateName('xl/workbook.xml') !== false) {
            $zip->close();

            return ['path' => $path, 'cleanup' => null];
        }

        $candidate = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name === false || str_ends_with($name, '/')) {
                continue;
            }
            $base = basename($name);
            if (str_starts_with($base, '.')) {
                continue;
            }
            $lower = mb_strtolower($base);
            if (str_ends_with($lower, '.xls') || str_ends_with($lower, '.xlsx') || str_ends_with($lower, '.xml')) {
                $candidate = $name;
                break;
            }
        }

        if ($candidate === null) {
            $zip->close();
            throw new RuntimeException('В ZIP не найден файл выписки (.xls / .xlsx).');
        }

        $contents = $zip->getFromName($candidate);
        $zip->close();
        if ($contents === false) {
            throw new RuntimeException('Не удалось прочитать файл выписки из ZIP.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'stmt-unwrap-');
        if ($tmp === false) {
            throw new RuntimeException('Не удалось создать временный файл выписки.');
        }
        $ext = pathinfo($candidate, PATHINFO_EXTENSION) ?: 'xls';
        $target = $tmp.'.'.$ext;
        @unlink($tmp);
        if (file_put_contents($target, $contents) === false) {
            throw new RuntimeException('Не удалось сохранить распакованную выписку.');
        }

        return ['path' => $target, 'cleanup' => $target];
    }

    private function sniffContainer(string $path): string
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return 'unknown';
        }
        $head = fread($handle, 8192) ?: '';
        fclose($handle);

        if (str_starts_with($head, 'PK')) {
            return 'ooxml';
        }

        $probe = ltrim($head);
        if (str_starts_with($probe, '<?xml') || str_contains($head, 'urn:schemas-microsoft-com:office:spreadsheet')) {
            return 'spreadsheetml';
        }

        // Full-file fallback for BOM / preamble.
        $chunk = file_get_contents($path, false, null, 0, 65536) ?: '';
        if (str_contains($chunk, 'urn:schemas-microsoft-com:office:spreadsheet') || str_contains($chunk, '<Workbook')) {
            return 'spreadsheetml';
        }

        return 'unknown';
    }

    /**
     * @return array{
     *     format: string,
     *     account_number: ?string,
     *     period_from: ?string,
     *     period_to: ?string,
     *     detect_confidence: string,
     *     lines: list<array{
     *         row_number: int,
     *         operation_date: string,
     *         description: string,
     *         direction: string,
     *         amount: float
     *     }>
     * }
     */
    private function parseOoxml(string $path, ?string $forcedFormat): array
    {
        if ($forcedFormat === self::FORMAT_ATB_FAKTURA) {
            throw new RuntimeException('Формат АТБ/faktura ожидает SpreadsheetML (.xls), а не XLSX.');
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
        $detected = $this->detectOoxmlFormat($rows);
        $format = $forcedFormat ?? $detected;

        $parsed = match ($format) {
            self::FORMAT_VTB_STATEMENT => $this->parseVtb($rows),
            default => $this->parseSber($rows),
        };

        $confidence = $forcedFormat !== null
            ? self::CONFIDENCE_HIGH
            : ($detected === $format && $parsed['lines'] !== [] ? self::CONFIDENCE_HIGH : self::CONFIDENCE_MEDIUM);

        $parsed['detect_confidence'] = $confidence;

        return $parsed;
    }

    /**
     * @return array{
     *     format: string,
     *     account_number: ?string,
     *     period_from: ?string,
     *     period_to: ?string,
     *     detect_confidence: string,
     *     lines: list<array{
     *         row_number: int,
     *         operation_date: string,
     *         description: string,
     *         direction: string,
     *         amount: float
     *     }>
     * }
     */
    private function parseSpreadsheetMl(string $path, ?string $forcedFormat): array
    {
        if ($forcedFormat !== null
            && $forcedFormat !== self::FORMAT_ATB_FAKTURA) {
            throw new RuntimeException('SpreadsheetML .xls поддерживается для формата АТБ/faktura. Укажите формат «АТБ» или Авто.');
        }

        $xml = file_get_contents($path);
        if ($xml === false || trim($xml) === '') {
            throw new RuntimeException('Пустой SpreadsheetML-файл выписки.');
        }

        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($document === false) {
            throw new RuntimeException('Не удалось разобрать SpreadsheetML выписку.');
        }

        $namespaces = $document->getDocNamespaces(true);
        $ss = $namespaces['ss'] ?? 'urn:schemas-microsoft-com:office:spreadsheet';
        $document->registerXPathNamespace('ss', $ss);

        $worksheets = $document->xpath('//ss:Worksheet') ?: [];
        if ($worksheets === []) {
            // Some exports use default namespace without ss: prefix on Worksheet.
            $worksheets = [];
            foreach ($document->children($ss) as $child) {
                if ($child->getName() === 'Worksheet') {
                    $worksheets[] = $child;
                }
            }
            if ($worksheets === []) {
                foreach ($document->children() as $child) {
                    if ($child->getName() === 'Worksheet') {
                        $worksheets[] = $child;
                    }
                }
            }
        }

        if ($worksheets === []) {
            throw new RuntimeException('В SpreadsheetML не найден лист Worksheet.');
        }

        $sheet = $worksheets[0];
        $sheetAttrs = $sheet->attributes($ss) ?: $sheet->attributes();
        $sheetName = trim((string) ($sheetAttrs['Name'] ?? ''));

        $rows = $this->parseSpreadsheetMlRows($sheet, $ss);
        $isAtb = $this->isAtbFakturaLayout($rows, $xml, $sheetName);

        if (! $isAtb && $forcedFormat === null) {
            throw new RuntimeException('SpreadsheetML не похож на выписку АТБ/faktura (нужны колонки «Оборот Дт/Кт»).');
        }

        $parsed = $this->parseAtbFaktura($rows, $sheetName);
        $parsed['detect_confidence'] = ($isAtb && $parsed['lines'] !== [])
            ? self::CONFIDENCE_HIGH
            : self::CONFIDENCE_MEDIUM;

        return $parsed;
    }

    /**
     * @param  \SimpleXMLElement  $sheet
     * @return array<int, list<string>>
     */
    private function parseSpreadsheetMlRows($sheet, string $ssNs): array
    {
        $sheet->registerXPathNamespace('ss', $ssNs);
        $rowNodes = $sheet->xpath('.//ss:Row') ?: [];
        if ($rowNodes === []) {
            $rowNodes = [];
            foreach ($sheet->children($ssNs) as $child) {
                if ($child->getName() === 'Table') {
                    foreach ($child->children($ssNs) as $row) {
                        if ($row->getName() === 'Row') {
                            $rowNodes[] = $row;
                        }
                    }
                }
            }
        }

        $rows = [];
        $rowNumber = 0;
        foreach ($rowNodes as $row) {
            $rowNumber++;
            $col = 1;
            $cells = [];

            foreach ($row->children($ssNs) as $cell) {
                if ($cell->getName() !== 'Cell') {
                    continue;
                }

                $attrs = $cell->attributes($ssNs) ?: $cell->attributes();
                if (isset($attrs['Index'])) {
                    $col = (int) $attrs['Index'];
                }

                $value = '';
                foreach ($cell->children($ssNs) as $data) {
                    if ($data->getName() === 'Data') {
                        $value = trim((string) $data);
                        break;
                    }
                }
                if ($value === '') {
                    foreach ($cell->children() as $data) {
                        if ($data->getName() === 'Data') {
                            $value = trim((string) $data);
                            break;
                        }
                    }
                }

                $cells[$col] = $value;
                $mergeAcross = isset($attrs['MergeAcross']) ? (int) $attrs['MergeAcross'] : 0;
                $col += 1 + max(0, $mergeAcross);
            }

            if ($cells === []) {
                $rows[$rowNumber] = [];

                continue;
            }

            $max = max(array_keys($cells));
            $dense = [];
            for ($i = 1; $i <= $max; $i++) {
                $dense[] = $cells[$i] ?? '';
            }
            $rows[$rowNumber] = $dense;
        }

        return $rows;
    }

    /**
     * @param  array<int, list<string>>  $rows
     */
    private function isAtbFakturaLayout(array $rows, string $xml, string $sheetName): bool
    {
        foreach ($rows as $cells) {
            if ($this->isAtbHeaderRow($cells)) {
                return true;
            }
        }

        $hasAuthor = str_contains(mb_strtolower($xml), 'faktura.ru');
        $hasAccountSheet = preg_match('/\b407\d{17}\b/', $sheetName) === 1;

        return $hasAuthor && $hasAccountSheet;
    }

    /**
     * @param  list<string>  $cells
     */
    private function isAtbHeaderRow(array $cells): bool
    {
        $joined = mb_strtolower(implode(' ', $cells));

        return str_contains($joined, 'документ')
            && str_contains($joined, 'оборот дт')
            && str_contains($joined, 'оборот кт')
            && (str_contains($joined, 'корреспондент') || str_contains($joined, 'назначение'));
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
    private function parseAtbFaktura(array $rows, string $sheetName): array
    {
        $accountNumber = $this->detectAccountFromSheetName($sheetName);
        $period = $this->detectPeriod($rows);
        $lines = [];
        $started = false;
        $map = null;

        foreach ($rows as $rowNumber => $cells) {
            $joined = mb_strtolower(implode(' ', array_filter($cells, static fn (string $v): bool => $v !== '')));

            if (! $started) {
                if ($this->isAtbHeaderRow($cells)) {
                    $map = $this->atbColumnMap($cells);
                    $started = true;
                }

                continue;
            }

            // Skip second header line (Наименование / ИНН / …).
            if ($this->isAtbSubHeaderRow($cells)) {
                continue;
            }

            if ($this->isTotalRow($joined)) {
                break;
            }

            $parsed = $this->parseAtbDataRow($rowNumber, $cells, $map ?? []);
            if ($parsed !== null) {
                $lines[] = $parsed;
            }
        }

        if ($lines === []) {
            throw new RuntimeException('В выписке АТБ/faktura не найдено операций.');
        }

        $period = $this->fillPeriodFromLines($period, $lines);

        return [
            'format' => self::FORMAT_ATB_FAKTURA,
            'account_number' => $accountNumber,
            'period_from' => $period['from'],
            'period_to' => $period['to'],
            'lines' => $lines,
        ];
    }

    /**
     * @param  list<string>  $cells
     */
    private function isAtbSubHeaderRow(array $cells): bool
    {
        $joined = mb_strtolower(implode(' ', $cells));

        return str_contains($joined, 'наименование')
            && str_contains($joined, 'инн')
            && str_contains($joined, 'бик');
    }

    /**
     * @param  list<string>  $header
     * @return array{date: int, debit: int, credit: int, purpose: int}
     */
    private function atbColumnMap(array $header): array
    {
        $map = [
            'date' => 1,
            'debit' => 8,
            'credit' => 9,
            'purpose' => 10,
        ];

        foreach ($header as $index => $label) {
            $low = mb_strtolower(trim($label));
            if ($low === 'дата операции' || $low === 'дата') {
                $map['date'] = $index;
            } elseif (str_contains($low, 'оборот дт')) {
                $map['debit'] = $index;
            } elseif (str_contains($low, 'оборот кт')) {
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
    private function parseAtbDataRow(int $rowNumber, array $cells, array $map): ?array
    {
        $dateIdx = $map['date'] ?? 1;
        $debitIdx = $map['debit'] ?? 8;
        $creditIdx = $map['credit'] ?? 9;
        $purposeIdx = $map['purpose'] ?? 10;

        $operationDate = $this->parseDate((string) ($cells[$dateIdx] ?? ''));
        $description = trim((string) ($cells[$purposeIdx] ?? ''));
        $debit = $this->parseAmount((string) ($cells[$debitIdx] ?? ''));
        $credit = $this->parseAmount((string) ($cells[$creditIdx] ?? ''));

        if ($operationDate === null || $description === '') {
            return null;
        }

        // АТБ: Оборот Дт = списание (out), Оборот Кт = поступление (in).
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

    private function detectAccountFromSheetName(string $sheetName): ?string
    {
        if (preg_match('/\b(407\d{17})\b/', $sheetName, $matches) === 1) {
            return $matches[1];
        }

        return null;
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
            throw new RuntimeException('В выписке не найдено операций. Проверьте формат «Реестр банковских документов», выписку ВТБ или АТБ.');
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
    private function detectOoxmlFormat(array $rows): string
    {
        foreach ($rows as $cells) {
            // ATB layout is SpreadsheetML-only; order among OOXML: VTB then Sber.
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
                if (preg_match('/номер\s*счета\s*:?\s*(407\d{17})/ui', $cell, $matches) === 1) {
                    return $matches[1];
                }
            }
        }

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

    private function normalizeForcedFormat(?string $forcedFormat): ?string
    {
        if ($forcedFormat === null || $forcedFormat === '' || $forcedFormat === 'auto') {
            return null;
        }

        return match ($forcedFormat) {
            self::FORMAT_SBER_REGISTRY,
            self::FORMAT_VTB_STATEMENT,
            self::FORMAT_ATB_FAKTURA => $forcedFormat,
            'sber', 'bank_registry' => self::FORMAT_SBER_REGISTRY,
            'vtb' => self::FORMAT_VTB_STATEMENT,
            'atb', 'faktura' => self::FORMAT_ATB_FAKTURA,
            default => throw new RuntimeException('Неизвестный формат выписки.'),
        };
    }
}
