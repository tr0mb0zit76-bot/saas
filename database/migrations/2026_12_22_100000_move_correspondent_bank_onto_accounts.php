<?php

use App\Support\ContractorIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contractors') || ! Schema::hasColumn('contractors', 'bank_accounts')) {
            return;
        }

        foreach (ContractorIdentity::correspondentFields() as $field) {
            if (! Schema::hasColumn('contractors', $field)) {
                return;
            }
        }

        DB::table('contractors')
            ->orderBy('id')
            ->select(array_merge(['id', 'bank_accounts'], ContractorIdentity::correspondentFields()))
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $accounts = json_decode((string) ($row->bank_accounts ?? '[]'), true);
                    $accounts = is_array($accounts) ? $accounts : [];

                    if (ContractorIdentity::accountsDeclareCorrespondent($accounts)) {
                        continue;
                    }

                    $legacy = [];
                    foreach (ContractorIdentity::correspondentFields() as $field) {
                        $legacy[$field] = $row->{$field} ?? null;
                    }

                    $attached = ContractorIdentity::attachLegacyCorrespondent($accounts, $legacy, false);
                    if ($attached === $accounts) {
                        continue;
                    }

                    DB::table('contractors')->where('id', $row->id)->update([
                        'bank_accounts' => json_encode($attached, JSON_UNESCAPED_UNICODE),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Account-level correspondent data stays; the old contractor columns are unchanged.
    }
};
