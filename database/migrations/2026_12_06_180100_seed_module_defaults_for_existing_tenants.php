<?php

use App\Models\Tenant;
use App\Services\ContentPacks\TenantModuleDefaultsInstaller;
use App\Support\TenantContext;
use Illuminate\Database\Migrations\Migration;

/**
 * Backfill AA demo scripts / trainer graphs / BP playbooks for tenants that
 * already have the modules. Orientum also gets class A sales-book packs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! class_exists(Tenant::class)) {
            return;
        }

        TenantContext::bypass(true);

        $installer = app(TenantModuleDefaultsInstaller::class);

        Tenant::query()->orderBy('id')->each(function (Tenant $tenant) use ($installer): void {
            if ($tenant->slug === 'orientum') {
                $installer->installClassA($tenant);

                return;
            }

            $installer->installFor($tenant);
        });

        TenantContext::bypass(false);
    }

    public function down(): void
    {
        // Keep seeded content; tenants may have edited it.
    }
};
