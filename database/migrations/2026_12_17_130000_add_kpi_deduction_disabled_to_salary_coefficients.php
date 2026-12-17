<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('salary_coefficients')) {
            return;
        }

        Schema::table('salary_coefficients', function (Blueprint $table): void {
            if (! Schema::hasColumn('salary_coefficients', 'kpi_deduction_disabled')) {
                $table->boolean('kpi_deduction_disabled')->default(false)->after('bonus_percent');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('salary_coefficients')) {
            return;
        }

        Schema::table('salary_coefficients', function (Blueprint $table): void {
            if (Schema::hasColumn('salary_coefficients', 'kpi_deduction_disabled')) {
                $table->dropColumn('kpi_deduction_disabled');
            }
        });
    }
};
