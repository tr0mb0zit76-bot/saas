<?php

use App\Support\ContractorIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contractors') || ! Schema::hasColumn('contractors', 'non_resident_corr_bank_swift')) {
            return;
        }

        if (! Schema::hasColumn('contractors', 'non_resident_corr_bank_bik')) {
            Schema::table('contractors', function (Blueprint $table): void {
                $table->string('non_resident_corr_bank_bik', 9)->nullable();
            });
        }

        $columns = ['id', 'non_resident_corr_bank_swift', 'non_resident_corr_bank_bik'];
        $hasAccounts = Schema::hasColumn('contractors', 'bank_accounts');
        if ($hasAccounts) {
            $columns[] = 'bank_accounts';
        }

        DB::table('contractors')
            ->orderBy('id')
            ->select($columns)
            ->chunkById(100, function ($rows) use ($hasAccounts): void {
                foreach ($rows as $row) {
                    $updates = [];

                    $card = [
                        'non_resident_corr_bank_swift' => $row->non_resident_corr_bank_swift,
                        'non_resident_corr_bank_bik' => $row->non_resident_corr_bank_bik,
                    ];
                    $splitCard = ContractorIdentity::splitCorrespondentSwiftAndBik($card);
                    if ($splitCard !== $card) {
                        $updates = $splitCard;
                    }

                    if ($hasAccounts) {
                        $accounts = json_decode((string) ($row->bank_accounts ?? '[]'), true);
                        if (is_array($accounts)) {
                            $splitAccounts = array_map(
                                fn (mixed $account): mixed => is_array($account)
                                    ? ContractorIdentity::splitCorrespondentSwiftAndBik($account)
                                    : $account,
                                $accounts,
                            );
                            if ($splitAccounts !== $accounts) {
                                $updates['bank_accounts'] = json_encode($splitAccounts, JSON_UNESCAPED_UNICODE);
                            }
                        }
                    }

                    if ($updates !== []) {
                        DB::table('contractors')->where('id', $row->id)->update($updates);
                    }
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('contractors') || ! Schema::hasColumn('contractors', 'non_resident_corr_bank_bik')) {
            return;
        }

        $restore = static function (array $values): array {
            $bik = $values['non_resident_corr_bank_bik'] ?? null;
            if (filled($bik) && blank($values['non_resident_corr_bank_swift'] ?? null)) {
                $values['non_resident_corr_bank_swift'] = $bik;
                unset($values['non_resident_corr_bank_bik']);
            }

            return $values;
        };

        $hasAccounts = Schema::hasColumn('contractors', 'bank_accounts');
        $columns = ['id', 'non_resident_corr_bank_swift', 'non_resident_corr_bank_bik'];
        if ($hasAccounts) {
            $columns[] = 'bank_accounts';
        }

        DB::table('contractors')
            ->orderBy('id')
            ->select($columns)
            ->chunkById(100, function ($rows) use ($hasAccounts, $restore): void {
                foreach ($rows as $row) {
                    $updates = [];
                    $card = $restore([
                        'non_resident_corr_bank_swift' => $row->non_resident_corr_bank_swift,
                        'non_resident_corr_bank_bik' => $row->non_resident_corr_bank_bik,
                    ]);
                    if ($card['non_resident_corr_bank_swift'] !== $row->non_resident_corr_bank_swift) {
                        $updates['non_resident_corr_bank_swift'] = $card['non_resident_corr_bank_swift'];
                    }

                    if ($hasAccounts) {
                        $accounts = json_decode((string) ($row->bank_accounts ?? '[]'), true);
                        if (is_array($accounts)) {
                            $restored = array_map(
                                fn (mixed $account): mixed => is_array($account) ? $restore($account) : $account,
                                $accounts,
                            );
                            if ($restored !== $accounts) {
                                $updates['bank_accounts'] = json_encode($restored, JSON_UNESCAPED_UNICODE);
                            }
                        }
                    }

                    if ($updates !== []) {
                        DB::table('contractors')->where('id', $row->id)->update($updates);
                    }
                }
            });

        Schema::table('contractors', function (Blueprint $table): void {
            $table->dropColumn('non_resident_corr_bank_bik');
        });
    }
};
