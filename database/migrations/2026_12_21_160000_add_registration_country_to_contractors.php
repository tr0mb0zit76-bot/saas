<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contractors')) {
            return;
        }

        if (! Schema::hasColumn('contractors', 'registration_country')) {
            Schema::table('contractors', function (Blueprint $table): void {
                $table->string('registration_country', 2)->nullable()->after('is_non_resident');
            });
        }

        if (! Schema::hasColumn('contractors', 'is_non_resident')) {
            return;
        }

        // Residents without a country are Russian. Existing non-residents keep
        // a null country: the previous flag does not say which country it was.
        DB::table('contractors')
            ->where('is_non_resident', false)
            ->where(function ($query): void {
                $query->whereNull('registration_country')
                    ->orWhere('registration_country', '');
            })
            ->update(['registration_country' => 'RU']);
    }

    public function down(): void
    {
        if (Schema::hasTable('contractors') && Schema::hasColumn('contractors', 'registration_country')) {
            Schema::table('contractors', function (Blueprint $table): void {
                $table->dropColumn('registration_country');
            });
        }
    }
};
