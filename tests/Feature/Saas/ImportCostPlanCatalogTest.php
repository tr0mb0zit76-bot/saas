<?php

namespace Tests\Feature\Saas;

use App\Models\Tenant;
use App\Support\TenantContext;
use Tests\SaasTestCase;

class ImportCostPlanCatalogTest extends SaasTestCase
{
    public function test_start_and_pro_plans_do_not_include_import_cost(): void
    {
        TenantContext::bypass(true);

        foreach (['start', 'pro'] as $plan) {
            $tenant = Tenant::query()->create([
                'slug' => 'import-cost-'.$plan.'-'.uniqid(),
                'name' => 'Import cost '.$plan,
                'status' => 'active',
                'plan' => $plan,
                'settings' => [
                    'onboarding' => ['completed_at' => now()->toIso8601String()],
                ],
            ]);

            $this->assertFalse(
                $tenant->featureEnabled('import_cost'),
                "Plan {$plan} must not enable import_cost for ADR-019 pilot.",
            );
            $this->assertNotContains('import_cost', $tenant->enabledFeatures());
        }

        TenantContext::bypass(false);
    }
}
