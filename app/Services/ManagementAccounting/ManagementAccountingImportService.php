<?php

namespace App\Services\ManagementAccounting;

use App\Exceptions\DuplicateStatementImportException;
use App\Models\ManagementBankAccount;
use App\Models\ManagementStatementImport;
use App\Models\ManagementStatementLine;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class ManagementAccountingImportService
{
    public function __construct(
        private readonly BankStatementXlsxParser $parser,
        private readonly ManagementAccountingMatchingService $matching,
        private readonly ManagementAccountingAllocationService $allocationService,
    ) {}

    public function importFromUpload(
        UploadedFile $file,
        ?ManagementBankAccount $bankAccount,
        User $importer,
        ?string $forcedFormat = null,
    ): ManagementStatementImport {
        $parsed = $this->parser->parse($file->getRealPath() ?: $file->path(), $forcedFormat);
        $bankAccount = $this->resolveBankAccount($bankAccount, $parsed);

        return DB::transaction(function () use ($file, $bankAccount, $importer, $parsed): ManagementStatementImport {
            $import = ManagementStatementImport::query()->create([
                'bank_account_id' => $bankAccount->id,
                'format' => (string) ($parsed['format'] ?? BankStatementXlsxParser::FORMAT_SBER_REGISTRY),
                'file_name' => $file->getClientOriginalName(),
                'imported_by' => $importer->id,
                'status' => 'draft',
            ]);

            $totalIn = 0.0;
            $totalOut = 0.0;
            $periodFrom = $parsed['period_from'] ?? null;
            $periodTo = $parsed['period_to'] ?? null;
            $created = 0;
            $skipped = 0;

            foreach ($parsed['lines'] as $row) {
                $hash = $this->lineHash(
                    $bankAccount->account_number,
                    $row['operation_date'],
                    $row['direction'],
                    $row['amount'],
                    $row['description'],
                );

                if ($this->shouldSkipExisting(
                    (int) $bankAccount->id,
                    $hash,
                    (string) $row['operation_date'],
                    (string) $row['direction'],
                    (float) $row['amount'],
                    (string) $row['description'],
                )) {
                    $skipped++;

                    continue;
                }

                $line = ManagementStatementLine::query()->create([
                    'import_id' => $import->id,
                    'bank_account_id' => $bankAccount->id,
                    'line_hash' => $hash,
                    'row_number' => $row['row_number'],
                    'operation_date' => $row['operation_date'],
                    'direction' => $row['direction'],
                    'amount' => $row['amount'],
                    'currency' => $bankAccount->currency,
                    'description' => $row['description'],
                    'status' => 'pending',
                    'source' => 'import',
                ]);

                $suggestion = $this->matching->suggestForLine($line);
                unset($suggestion['suggested_candidates']);
                $line->fill($suggestion);
                $line->save();

                if ($row['direction'] === 'in') {
                    $totalIn += $row['amount'];
                } else {
                    $totalOut += $row['amount'];
                }

                $periodFrom = $periodFrom === null || $row['operation_date'] < $periodFrom
                    ? $row['operation_date']
                    : $periodFrom;
                $periodTo = $periodTo === null || $row['operation_date'] > $periodTo
                    ? $row['operation_date']
                    : $periodTo;

                $created++;
            }

            $import->update([
                'period_from' => $periodFrom,
                'period_to' => $periodTo,
                'lines_count' => $created,
                'total_in' => round($totalIn, 2),
                'total_out' => round($totalOut, 2),
            ]);

            if ($created === 0) {
                $existingImport = ManagementStatementImport::query()
                    ->where('bank_account_id', $bankAccount->id)
                    ->where('id', '!=', $import->id)
                    ->where('lines_count', '>', 0)
                    ->when($periodFrom !== null, fn ($query) => $query->where('period_to', '>=', $periodFrom))
                    ->when($periodTo !== null, fn ($query) => $query->where('period_from', '<=', $periodTo))
                    ->orderByDesc('id')
                    ->first();

                $import->delete();

                if ($existingImport !== null) {
                    throw new DuplicateStatementImportException($existingImport);
                }

                throw new \InvalidArgumentException(
                    $skipped > 0
                        ? "В файле нет новых операций для загрузки (пропущено дублей: {$skipped})."
                        : 'В файле нет новых операций для загрузки.'
                );
            }

            $fresh = $import->fresh(['bankAccount', 'importer']);
            // Transient report counters for ops scripts / callers that inspect the model after import.
            $fresh->setAttribute('_import_created', $created);
            $fresh->setAttribute('_import_skipped', $skipped);
            $fresh->setAttribute('_import_parsed', count($parsed['lines']));
            $fresh->setAttribute('_import_format', $parsed['format'] ?? null);
            $fresh->setAttribute('_import_confidence', $parsed['detect_confidence'] ?? null);

            return $fresh;
        });
    }

    public function destroyImport(ManagementStatementImport $import, User $actor): void
    {
        DB::transaction(function () use ($import, $actor): void {
            ManagementStatementLine::query()
                ->where('import_id', $import->id)
                ->where('status', 'allocated')
                ->orderBy('id')
                ->each(function (ManagementStatementLine $line) use ($actor): void {
                    $this->allocationService->deallocateLine($line, $actor, 'Удаление выписки');
                });

            ManagementStatementLine::query()
                ->where('import_id', $import->id)
                ->delete();

            $import->delete();
        });
    }

    /**
     * Skip exact hash matches and cross-source twins (e.g. prior vtb_ibk ingest).
     */
    private function shouldSkipExisting(
        int $bankAccountId,
        string $hash,
        string $operationDate,
        string $direction,
        float $amount,
        string $description,
    ): bool {
        $hashExists = ManagementStatementLine::query()
            ->where('bank_account_id', $bankAccountId)
            ->where('line_hash', $hash)
            ->exists();

        if ($hashExists) {
            return true;
        }

        $candidates = ManagementStatementLine::query()
            ->where('bank_account_id', $bankAccountId)
            ->whereDate('operation_date', $operationDate)
            ->where('direction', $direction)
            ->where('amount', number_format($amount, 2, '.', ''))
            ->get(['id', 'description']);

        $needle = mb_strtolower(trim($description));
        if ($needle === '') {
            return false;
        }

        foreach ($candidates as $candidate) {
            $hay = mb_strtolower(trim((string) $candidate->description));
            if ($hay === '') {
                continue;
            }
            if ($hay === $needle || str_starts_with($needle, $hay) || str_starts_with($hay, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{account_number: ?string, period_from: ?string, period_to: ?string, format?: string}  $parsed
     */
    private function resolveBankAccount(?ManagementBankAccount $bankAccount, array $parsed): ManagementBankAccount
    {
        if ($parsed['account_number'] !== null) {
            $matchedAccount = ManagementBankAccount::query()
                ->where('account_number', $parsed['account_number'])
                ->first();

            if ($matchedAccount !== null) {
                return $matchedAccount;
            }

            return ManagementBankAccount::query()->updateOrCreate(
                ['account_number' => $parsed['account_number']],
                [
                    'bank_name' => $this->bankNameForFormat($parsed['format'] ?? null),
                    'account_mask' => substr($parsed['account_number'], -4),
                    'currency' => 'RUB',
                    'is_active' => true,
                    'sort_order' => 20,
                ],
            );
        }

        if ($bankAccount !== null) {
            return $bankAccount;
        }

        return ManagementBankAccount::consolidated();
    }

    private function bankNameForFormat(?string $format): string
    {
        return match ($format) {
            BankStatementXlsxParser::FORMAT_ATB_FAKTURA => 'Азиатско-Тихоокеанский банк',
            BankStatementXlsxParser::FORMAT_VTB_STATEMENT => 'ВТБ',
            BankStatementXlsxParser::FORMAT_SBER_REGISTRY => 'Сбербанк',
            default => 'Банк',
        };
    }

    private function lineHash(
        string $accountNumber,
        string $operationDate,
        string $direction,
        float $amount,
        string $description,
    ): string {
        return hash('sha256', implode('|', [
            $accountNumber,
            $operationDate,
            $direction,
            number_format($amount, 2, '.', ''),
            mb_strtolower(trim($description)),
        ]));
    }
}
