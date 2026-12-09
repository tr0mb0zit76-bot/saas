<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Demo scripts / capture fields / reaction classes must exist per tenant.
 * Global UNIQUE(key|code) blocked seeding for every tenant after the first.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->scopeUnique(
            table: 'sales_script_reaction_classes',
            column: 'key',
            oldIndex: 'sales_script_reaction_classes_key_unique',
            newIndex: 'ss_reaction_tenant_key_unique',
        );

        $this->scopeUnique(
            table: 'sales_script_capture_fields',
            column: 'code',
            oldIndex: 'sales_script_capture_fields_code_unique',
            newIndex: 'ss_capture_tenant_code_unique',
        );

        // business_processes.slug → see 2026_12_06_180050 (separate for already-migrated labs).
    }

    public function down(): void
    {
        $this->unscopeUnique(
            table: 'sales_script_reaction_classes',
            column: 'key',
            oldIndex: 'sales_script_reaction_classes_key_unique',
            newIndex: 'ss_reaction_tenant_key_unique',
        );

        $this->unscopeUnique(
            table: 'sales_script_capture_fields',
            column: 'code',
            oldIndex: 'sales_script_capture_fields_code_unique',
            newIndex: 'ss_capture_tenant_code_unique',
        );
    }

    private function scopeUnique(string $table, string $column, string $oldIndex, string $newIndex): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tenant_id')) {
            return;
        }

        $fallbackTenantId = DB::table('tenants')->orderBy('id')->value('id');
        if ($fallbackTenantId !== null) {
            DB::table($table)->whereNull('tenant_id')->update(['tenant_id' => $fallbackTenantId]);
        }

        Schema::table($table, function (Blueprint $blueprint) use ($table, $column, $oldIndex, $newIndex): void {
            if ($this->hasIndex($table, $oldIndex)) {
                $blueprint->dropUnique($oldIndex);
            }

            if (! $this->hasIndex($table, $newIndex)) {
                $blueprint->unique(['tenant_id', $column], $newIndex);
            }
        });
    }

    private function unscopeUnique(string $table, string $column, string $oldIndex, string $newIndex): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($table, $column, $oldIndex, $newIndex): void {
            if ($this->hasIndex($table, $newIndex)) {
                $blueprint->dropUnique($newIndex);
            }

            if (! $this->hasIndex($table, $oldIndex)) {
                $blueprint->unique($column, $oldIndex);
            }
        });
    }

    private function hasIndex(string $table, string $name): bool
    {
        return in_array($name, array_column(Schema::getIndexes($table), 'name'), true);
    }
};
