<?php

namespace App\Services\Integrations\Vtb;

use App\Models\ManagementBankAccount;
use App\Models\ManagementStatementImport;
use App\Models\ManagementStatementLine;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ManagementAccounting\ManagementAccountingMatchingService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class VtbStatementIngestService
{
    public function __construct(
        private readonly ManagementAccountingMatchingService $matching,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{import_id: int|null, lines_created: int, lines_skipped: int, account_number: string}
     */
    public function ingest(Tenant $tenant, array $lines, ?string $accountNumber = null): array
    {
        if ($lines === []) {
            return [
                'import_id' => null,
                'lines_created' => 0,
                'lines_skipped' => 0,
                'account_number' => (string) $accountNumber,
            ];
        }

        $resolvedAccount = $this->resolveAccount($accountNumber, $lines);

        return DB::transaction(function () use ($lines, $resolvedAccount): array {
            $import = ManagementStatementImport::query()->create([
                'bank_account_id' => $resolvedAccount->id,
                'format' => 'vtb_ibk_v1',
                'file_name' => 'vtb-ibk-'.now()->format('Ymd-His').'.json',
                'imported_by' => $this->importerId(),
                'status' => 'draft',
            ]);

            $created = 0;
            $skipped = 0;
            $totalIn = 0.0;
            $totalOut = 0.0;
            $periodFrom = null;
            $periodTo = null;
            $rowNumber = 0;

            foreach ($lines as $row) {
                $normalized = $this->normalizeLine($row, $resolvedAccount->account_number);
                if ($normalized === null) {
                    $skipped++;

                    continue;
                }

                $rowNumber++;
                $exists = ManagementStatementLine::query()
                    ->where('bank_account_id', $resolvedAccount->id)
                    ->where('line_hash', $normalized['line_hash'])
                    ->exists();

                if ($exists) {
                    $skipped++;

                    continue;
                }

                $line = ManagementStatementLine::query()->create([
                    'import_id' => $import->id,
                    'bank_account_id' => $resolvedAccount->id,
                    'line_hash' => $normalized['line_hash'],
                    'row_number' => $rowNumber,
                    'operation_date' => $normalized['operation_date'],
                    'direction' => $normalized['direction'],
                    'amount' => $normalized['amount'],
                    'currency' => $resolvedAccount->currency ?: 'RUB',
                    'description' => $normalized['description'],
                    'status' => 'pending',
                    'source' => 'vtb_ibk',
                ]);

                $suggestion = $this->matching->suggestForLine($line);
                unset($suggestion['suggested_candidates']);
                $line->fill($suggestion);
                $line->save();

                if ($normalized['direction'] === 'in') {
                    $totalIn += $normalized['amount'];
                } else {
                    $totalOut += $normalized['amount'];
                }

                $periodFrom = $periodFrom === null || $normalized['operation_date'] < $periodFrom
                    ? $normalized['operation_date']
                    : $periodFrom;
                $periodTo = $periodTo === null || $normalized['operation_date'] > $periodTo
                    ? $normalized['operation_date']
                    : $periodTo;

                $created++;
            }

            if ($created === 0) {
                $import->delete();

                return [
                    'import_id' => null,
                    'lines_created' => 0,
                    'lines_skipped' => $skipped,
                    'account_number' => $resolvedAccount->account_number,
                ];
            }

            $import->update([
                'period_from' => $periodFrom,
                'period_to' => $periodTo,
                'lines_count' => $created,
                'total_in' => round($totalIn, 2),
                'total_out' => round($totalOut, 2),
            ]);

            return [
                'import_id' => $import->id,
                'lines_created' => $created,
                'lines_skipped' => $skipped,
                'account_number' => $resolvedAccount->account_number,
            ];
        });
    }

    private function importerId(): ?int
    {
        $id = User::query()->orderBy('id')->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function resolveAccount(?string $accountNumber, array $lines): ManagementBankAccount
    {
        $fromLines = null;
        foreach ($lines as $line) {
            $candidate = trim((string) ($line['account'] ?? $line['account_number'] ?? ''));
            if ($candidate !== '') {
                $fromLines = $candidate;
                break;
            }
        }

        $number = trim((string) ($accountNumber ?: $fromLines ?: ''));
        if ($number === '') {
            return ManagementBankAccount::consolidated();
        }

        return ManagementBankAccount::query()->updateOrCreate(
            ['account_number' => $number],
            [
                'bank_name' => 'ВТБ',
                'account_mask' => strlen($number) >= 4 ? substr($number, -4) : $number,
                'currency' => 'RUB',
                'is_active' => true,
                'sort_order' => 20,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{operation_date: string, direction: string, amount: float, description: string, line_hash: string}|null
     */
    private function normalizeLine(array $row, string $accountNumber): ?array
    {
        $date = trim((string) ($row['date'] ?? $row['operation_date'] ?? ''));
        $direction = strtolower(trim((string) ($row['direction'] ?? '')));
        $amount = (float) ($row['amount'] ?? 0);
        $description = trim((string) ($row['purpose'] ?? $row['description'] ?? ''));
        $bankTxId = trim((string) ($row['bank_tx_id'] ?? $row['raw_ref'] ?? ''));

        if ($date === '' || $amount <= 0) {
            return null;
        }

        if (! in_array($direction, ['in', 'out'], true)) {
            $signed = (float) ($row['signed_amount'] ?? 0);
            if ($signed > 0) {
                $direction = 'in';
                $amount = abs($signed);
            } elseif ($signed < 0) {
                $direction = 'out';
                $amount = abs($signed);
            } else {
                throw new InvalidArgumentException('Each statement line needs direction in|out or signed_amount.');
            }
        }

        $hashSeed = $bankTxId !== ''
            ? implode('|', ['vtb', $accountNumber, $bankTxId])
            : implode('|', [
                $accountNumber,
                $date,
                $direction,
                number_format($amount, 2, '.', ''),
                mb_strtolower($description),
            ]);

        return [
            'operation_date' => $date,
            'direction' => $direction,
            'amount' => round($amount, 2),
            'description' => $description !== '' ? $description : 'ВТБ ИБК',
            'line_hash' => hash('sha256', $hashSeed),
        ];
    }
}
