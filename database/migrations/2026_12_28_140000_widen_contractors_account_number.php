<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('contractors', 'account_number')) {
            return;
        }

        Schema::table('contractors', function (Blueprint $table): void {
            $table->string('account_number', 34)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Keep the wider column: shrinking it back to 20 would cut saved IBANs.
    }
};
