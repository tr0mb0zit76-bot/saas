<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Tests\TestCase;

class DomainRoutingTest extends TestCase
{
    public function test_crm_root_redirects_guest_to_login(): void
    {
        $crmDomain = (string) config('app.crm_domain');

        if (config('app.same_showcase_and_crm_host')) {
            // Apex is the marketing landing when showcase shares the CRM host.
            $this->get("http://{$crmDomain}/")->assertOk();

            return;
        }

        $this->get("http://{$crmDomain}/")
            ->assertRedirect("http://{$crmDomain}/login");
    }

    public function test_showcase_root_is_accessible_on_showcase_domain(): void
    {
        $showcaseDomain = (string) config('app.showcase_domain');

        $this->get("http://{$showcaseDomain}/")
            ->assertOk();
    }

    public function test_showcase_non_public_path_redirects_to_crm_with_path_and_query(): void
    {
        if (config('app.same_showcase_and_crm_host')) {
            $this->markTestSkipped('Catch-all showcase→CRM redirect only when hosts differ.');
        }

        $crmDomain = (string) config('app.crm_domain');
        $showcaseDomain = (string) config('app.showcase_domain');

        $this->get("http://{$showcaseDomain}/orders?status=active")
            ->assertRedirect("http://{$crmDomain}/orders?status=active");
    }

    public function test_tenant_subdomain_root_redirects_guest_to_login(): void
    {
        $crmDomain = (string) config('app.crm_domain');

        Tenant::query()->create([
            'name' => 'Orientum',
            'slug' => 'orientum',
            'status' => 'active',
            'plan' => 'start',
        ]);

        $this->get("http://orientum.{$crmDomain}/")
            ->assertRedirect("http://orientum.{$crmDomain}/login");
    }
}
