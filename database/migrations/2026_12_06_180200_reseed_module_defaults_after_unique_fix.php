<?php

use App\Models\BusinessProcess;
use App\Models\SalesScript;
use App\Models\Tenant;
use App\Services\ContentPacks\TenantModuleDefaultsInstaller;
use App\Support\TenantContext;
use Illuminate\Database\Migrations\Migration;

/**
 * Earlier backfill could mark content_packs while sticky TenantContext bypass
 * hid empty tenant rows / global slug unique blocked inserts. Clear false marks
 * and install again after tenant-scoped uniques + runAs bypass fix.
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
            $settings = is_array($tenant->settings) ? $tenant->settings : [];

            $scriptCount = SalesScript::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->count();
            $bpCount = BusinessProcess::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->count();

            if ($scriptCount === 0) {
                data_forget($settings, 'content_packs.sales_scripts');
            }
            if ($bpCount === 0) {
                data_forget($settings, 'content_packs.business_processes');
            }

            $tenant->forceFill(['settings' => $settings])->save();

            if ($tenant->slug === 'orientum') {
                $installer->installClassA($tenant->fresh() ?? $tenant);

                return;
            }

            $installer->installFor($tenant->fresh() ?? $tenant);
        });

        TenantContext::bypass(false);
    }

    public function down(): void
    {
        // Keep repaired content.
    }
};
