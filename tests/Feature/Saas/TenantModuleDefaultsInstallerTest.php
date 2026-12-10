<?php

namespace Tests\Feature\Saas;

use App\Models\BusinessProcess;
use App\Models\SalesBookArticle;
use App\Models\SalesScript;
use App\Models\SalesScriptVersion;
use App\Models\Tenant;
use App\Services\ContentPacks\SalesBookContentPackInstaller;
use App\Services\ContentPacks\TenantModuleDefaultsInstaller;
use App\Services\Saas\TenantProvisioner;
use App\Support\TenantContext;
use Tests\SaasTestCase;

class TenantModuleDefaultsInstallerTest extends SaasTestCase
{
    public function test_pro_provision_seeds_scripts_and_business_processes_without_artisan(): void
    {
        TenantContext::bypass(true);

        $tenant = Tenant::query()->create([
            'slug' => 'mod-pro-'.uniqid(),
            'name' => 'Module Pro',
            'status' => 'active',
            'plan' => 'pro',
            'settings' => [],
        ]);

        app(TenantProvisioner::class)->provision($tenant);
        $tenant->refresh();
        TenantContext::bypass(false);

        TenantContext::set($tenant);

        $this->assertGreaterThanOrEqual(5, SalesScript::query()->count());
        $this->assertTrue(
            SalesScriptVersion::query()->whereNotNull('published_at')->where('is_active', true)->exists(),
        );
        $this->assertTrue(BusinessProcess::query()->where('slug', 'transport-intake')->exists());
        $this->assertTrue(BusinessProcess::query()->where('slug', 'contract-signing')->exists());
        $this->assertContains(
            TenantModuleDefaultsInstaller::PACK_SALES_SCRIPTS_DEMO,
            data_get($tenant->settings, 'content_packs.sales_scripts', []),
        );
        $this->assertContains(
            TenantModuleDefaultsInstaller::PACK_BUSINESS_PROCESSES_AA,
            data_get($tenant->settings, 'content_packs.business_processes', []),
        );
    }

    public function test_second_tenant_gets_own_script_dictionaries(): void
    {
        TenantContext::bypass(true);

        $tenantA = Tenant::query()->create([
            'slug' => 'mod-a-'.uniqid(),
            'name' => 'Module A',
            'status' => 'active',
            'plan' => 'pro',
            'settings' => [],
        ]);
        $tenantB = Tenant::query()->create([
            'slug' => 'mod-b-'.uniqid(),
            'name' => 'Module B',
            'status' => 'active',
            'plan' => 'enterprise',
            'settings' => [],
        ]);

        $installer = app(TenantModuleDefaultsInstaller::class);
        $installer->installFor($tenantA);
        $installer->installFor($tenantB);
        TenantContext::bypass(false);

        TenantContext::set($tenantA);
        $countA = SalesScript::query()->count();
        $this->assertGreaterThan(0, $countA);

        TenantContext::set($tenantB);
        $this->assertSame($countA, SalesScript::query()->count());

        TenantContext::bypass(true);
        $this->assertSame(
            $countA * 2,
            SalesScript::query()->withoutGlobalScopes()
                ->whereIn('tenant_id', [$tenantA->id, $tenantB->id])
                ->count(),
        );
        TenantContext::bypass(false);
    }

    public function test_class_a_install_seeds_full_book_and_modules(): void
    {
        TenantContext::bypass(true);

        $orientum = Tenant::query()->create([
            'slug' => 'orientum-'.uniqid(),
            'name' => 'Orientum',
            'status' => 'active',
            'plan' => 'enterprise',
            'settings' => [],
        ]);

        app(TenantModuleDefaultsInstaller::class)->installClassA($orientum);
        $orientum->refresh();
        TenantContext::bypass(false);

        $this->assertTrue($orientum->settingBool('print.document_verification', false));
        $this->assertEqualsCanonicalizing(
            SalesBookContentPackInstaller::classAPacks(),
            data_get($orientum->settings, 'content_packs.sales_book'),
        );

        TenantContext::set($orientum);
        $this->assertGreaterThanOrEqual(9, SalesBookArticle::query()->count());
        $this->assertGreaterThanOrEqual(5, SalesScript::query()->count());
        $this->assertTrue(BusinessProcess::query()->where('slug', 'transport-intake')->exists());
    }

    public function test_start_plan_skips_scripts_but_still_gets_business_processes(): void
    {
        TenantContext::bypass(true);

        $tenant = Tenant::query()->create([
            'slug' => 'mod-start-'.uniqid(),
            'name' => 'Module Start',
            'status' => 'trial',
            'plan' => 'start',
            'settings' => [],
        ]);

        app(TenantProvisioner::class)->provision($tenant);
        $tenant->refresh();
        TenantContext::bypass(false);

        TenantContext::set($tenant);
        $this->assertSame(0, SalesScript::query()->count());
        $this->assertTrue(BusinessProcess::query()->where('slug', 'transport-intake')->exists());
    }
}
