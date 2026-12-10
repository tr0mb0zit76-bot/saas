<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Default funnels use the same slug per tenant (transport-intake, …).
 * Global UNIQUE(slug) blocked AA defaults for every tenant after the first.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('business_processes') || ! Schema::hasColumn('business_processes', 'tenant_id')) {
            return;
        }

        $fallbackTenantId = DB::table('tenants')->orderBy('id')->value('id');
        if ($fallbackTenantId !== null) {
            DB::table('business_processes')->whereNull('tenant_id')->update(['tenant_id' => $fallbackTenantId]);
        }

        Schema::table('business_processes', function (Blueprint $table): void {
            if ($this->hasIndex('business_processes_slug_unique')) {
                $table->dropUnique('business_processes_slug_unique');
            }

            if (! $this->hasIndex('bp_tenant_slug_unique')) {
                $table->unique(['tenant_id', 'slug'], 'bp_tenant_slug_unique');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('business_processes')) {
            return;
        }

        Schema::table('business_processes', function (Blueprint $table): void {
            if ($this->hasIndex('bp_tenant_slug_unique')) {
                $table->dropUnique('bp_tenant_slug_unique');
            }

            if (! $this->hasIndex('business_processes_slug_unique')) {
                $table->unique('slug', 'business_processes_slug_unique');
            }
        });
    }

    private function hasIndex(string $name): bool
    {
        return in_array($name, array_column(Schema::getIndexes('business_processes'), 'name'), true);
    }
};
