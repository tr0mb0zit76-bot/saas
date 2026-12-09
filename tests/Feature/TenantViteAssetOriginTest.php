<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Tests\TestCase;

class TenantViteAssetOriginTest extends TestCase
{
    public function test_tenant_subdomain_generates_urls_on_request_host_not_apex_app_url(): void
    {
        $crmHost = (string) config('app.crm_domain');

        Tenant::query()->create([
            'name' => 'Orientum',
            'slug' => 'orientum',
            'status' => 'active',
            'plan' => 'start',
        ]);

        config([
            'app.url' => 'https://'.$crmHost,
            'app.force_https' => true,
        ]);

        $this->get('https://orientum.'.$crmHost.'/login');

        $this->assertSame('https://orientum.'.$crmHost, rtrim(url('/'), '/'));
        $this->assertStringNotContainsString('://'.$crmHost.'/', url('/css-dummy').'/');
    }
}
