<?php

namespace App\Services\ContentPacks;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessStage;
use App\Models\SalesScript;
use App\Models\Tenant;
use App\Services\BusinessProcessPlaybookSeederService;
use App\Support\DefaultBusinessProcessCatalog;
use App\Support\TenantContext;
use Database\Seeders\SalesScriptsDemoSeeder;
use Illuminate\Support\Facades\Schema;

/**
 * Feature-gated AA defaults: demo scripts (incl. trainer graphs) + BP funnels/playbooks.
 */
final class TenantModuleDefaultsInstaller
{
    public const PACK_SALES_SCRIPTS_DEMO = 'sales-scripts-demo';

    public const PACK_BUSINESS_PROCESSES_AA = 'business-processes-aa';

    public function __construct(
        private readonly BusinessProcessPlaybookSeederService $playbooks,
        private readonly SalesBookContentPackInstaller $salesBookPacks,
    ) {}

    public function installFor(Tenant $tenant): void
    {
        TenantContext::runAs($tenant, function () use ($tenant): void {
            $this->installSalesScriptsDemo($tenant);
            $this->installBusinessProcesses($tenant);
            $this->playbooks->seed(onlyEmpty: true);
        });
    }

    /**
     * ADR-021 class A: full sales-book packs + module defaults (Orientum / AA-mapped).
     */
    public function installClassA(Tenant $tenant): void
    {
        $settings = is_array($tenant->settings) ? $tenant->settings : [];
        data_set($settings, 'print.document_verification', true);
        $tenant->forceFill(['settings' => $settings])->save();
        $tenant->refresh();

        $this->salesBookPacks->installMany($tenant, SalesBookContentPackInstaller::classAPacks());
        $this->installFor($tenant->fresh() ?? $tenant);
    }

    private function installSalesScriptsDemo(Tenant $tenant): void
    {
        if (! Schema::hasTable('sales_scripts')) {
            return;
        }

        if (! $tenant->featureEnabled('sales_scripts') && ! $tenant->featureEnabled('sales_trainer')) {
            return;
        }

        $installed = $this->installedPacks($tenant, 'sales_scripts');
        if (in_array(self::PACK_SALES_SCRIPTS_DEMO, $installed, true)) {
            return;
        }

        if ($this->tenantHasNoRows(SalesScript::class, $tenant)) {
            (new SalesScriptsDemoSeeder)->run();
        }

        $this->markPack($tenant, 'sales_scripts', self::PACK_SALES_SCRIPTS_DEMO);
    }

    private function installBusinessProcesses(Tenant $tenant): void
    {
        if (! Schema::hasTable('business_processes') || ! Schema::hasTable('business_process_stages')) {
            return;
        }

        $installed = $this->installedPacks($tenant, 'business_processes');
        if (in_array(self::PACK_BUSINESS_PROCESSES_AA, $installed, true)) {
            return;
        }

        if ($this->tenantHasNoRows(BusinessProcess::class, $tenant)) {
            foreach (DefaultBusinessProcessCatalog::processes() as $definition) {
                $process = BusinessProcess::query()->create([
                    'name' => $definition['name'],
                    'slug' => $definition['slug'],
                    'description' => $definition['description'],
                    'is_active' => true,
                    'sort_order' => $definition['sort_order'],
                ]);

                foreach ($definition['stages'] as $stage) {
                    BusinessProcessStage::query()->create([
                        'business_process_id' => $process->id,
                        'name' => $stage['name'],
                        'description' => null,
                        'sequence' => $stage['sequence'],
                        'duration_days' => $stage['duration_days'],
                        'is_terminal' => (bool) ($stage['is_terminal'] ?? false),
                        'terminal_outcome' => $stage['terminal_outcome'] ?? null,
                    ]);
                }
            }
        }

        $this->markPack($tenant, 'business_processes', self::PACK_BUSINESS_PROCESSES_AA);
    }

    /**
     * @param  class-string  $modelClass
     */
    private function tenantHasNoRows(string $modelClass, Tenant $tenant): bool
    {
        return $modelClass::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->doesntExist();
    }

    /**
     * @return list<string>
     */
    private function installedPacks(Tenant $tenant, string $group): array
    {
        $installed = data_get($tenant->settings, "content_packs.{$group}", []);

        return is_array($installed)
            ? array_values(array_filter($installed, 'is_string'))
            : [];
    }

    private function markPack(Tenant $tenant, string $group, string $packSlug): void
    {
        $tenant->refresh();
        $settings = is_array($tenant->settings) ? $tenant->settings : [];
        $installed = $this->installedPacks($tenant, $group);
        if (! in_array($packSlug, $installed, true)) {
            $installed[] = $packSlug;
        }
        data_set($settings, "content_packs.{$group}", $installed);
        $tenant->forceFill(['settings' => $settings])->save();
    }
}
