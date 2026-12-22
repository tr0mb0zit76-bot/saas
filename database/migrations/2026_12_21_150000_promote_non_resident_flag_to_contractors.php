<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contractors') || ! Schema::hasColumn('contractors', 'is_non_resident')) {
            return;
        }

        if (! Schema::hasColumn('contractors', 'bank_accounts')) {
            return;
        }

        DB::table('contractors')
            ->orderBy('id')
            ->select(['id', 'is_non_resident', 'bank_accounts'])
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $accounts = json_decode((string) ($row->bank_accounts ?? ''), true);
                    if (! is_array($accounts)) {
                        continue;
                    }

                    $accountFlagged = false;
                    $changed = false;

                    foreach ($accounts as $index => $account) {
                        if (! is_array($account)) {
                            continue;
                        }

                        if (filter_var($account['is_non_resident'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                            $accountFlagged = true;
                        }

                        if (array_key_exists('is_non_resident', $account)) {
                            unset($accounts[$index]['is_non_resident']);
                            $changed = true;
                        }
                    }

                    $payload = [];

                    if ($accountFlagged && ! (bool) $row->is_non_resident) {
                        $payload['is_non_resident'] = true;
                    }

                    if ($changed) {
                        $payload['bank_accounts'] = json_encode(array_values($accounts), JSON_UNESCAPED_UNICODE);
                    }

                    if ($payload !== []) {
                        DB::table('contractors')->where('id', $row->id)->update($payload);
                    }
                }
            });
    }

    public function down(): void
    {
        // Flag stays on the contractor; per-account copies are not restored.
    }
};
