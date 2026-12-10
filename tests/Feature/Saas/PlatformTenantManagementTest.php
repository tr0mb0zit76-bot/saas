<?php

namespace Tests\Feature\Saas;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PlatformHost;
use App\Support\RoleAccess;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\SaasTestCase;

class PlatformTenantManagementTest extends SaasTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.platform_domain' => 'platform.test',
            'saas.platform_admin_emails' => ['platform-admin@saas.local'],
        ]);
    }

    public function test_non_platform_admin_cannot_access_tenant_registry(): void
    {
        TenantContext::bypass(true);

        $tenant = Tenant::query()->create([
            'slug' => 'plat-deny-'.uniqid(),
            'name' => 'Deny',
            'status' => 'active',
            'plan' => 'start',
        ]);

        $role = Role::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'admin',
            'display_name' => 'Admin',
            'permissions' => RoleAccess::permissionKeys(),
            'visibility_areas' => RoleAccess::defaultVisibilityAreas('admin'),
            'visibility_scopes' => RoleAccess::defaultVisibilityScopes('admin'),
        ]);

        $user = User::query()->create([
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
            'name' => 'Regular Admin',
            'email' => 'regular-'.uniqid().'@saas.local',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        TenantContext::bypass(false);
        config(['saas.default_tenant_slug' => $tenant->slug]);

        $this->actingAs($user)
            ->get($this->platformUrl('/tenants'))
            ->assertRedirect(PlatformHost::url('/login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_platform_admin_can_list_and_create_tenants(): void
    {
        TenantContext::bypass(true);

        $tenant = Tenant::query()->create([
            'slug' => 'plat-host-'.uniqid(),
            'name' => 'Host',
            'status' => 'active',
            'plan' => 'pro',
        ]);

        $role = Role::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'admin',
            'display_name' => 'Admin',
            'permissions' => RoleAccess::permissionKeys(),
            'visibility_areas' => RoleAccess::defaultVisibilityAreas('admin'),
            'visibility_scopes' => RoleAccess::defaultVisibilityScopes('admin'),
        ]);

        $admin = User::query()->create([
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
            'name' => 'Platform Admin',
            'email' => 'platform-admin@saas.local',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        TenantContext::bypass(false);
        config(['saas.default_tenant_slug' => $tenant->slug]);

        $this->actingAs($admin)->get($this->platformUrl('/tenants'))->assertOk();

        $slug = 'newco-'.uniqid();

        $this->actingAs($admin)->post($this->platformUrl('/tenants'), [
            'slug' => $slug,
            'name' => 'New Company',
            'status' => 'trial',
            'plan' => 'start',
            'admin_name' => 'New Admin',
            'admin_email' => 'new-admin-'.uniqid().'@example.com',
            'send_invite' => false,
        ])->assertRedirect(route('platform.tenants.index'));

        TenantContext::bypass(true);
        $this->assertDatabaseHas('tenants', ['slug' => $slug, 'plan' => 'start', 'status' => 'trial']);
        $this->assertSame(9, Role::query()->withoutGlobalScopes()->where('tenant_id', Tenant::query()->where('slug', $slug)->value('id'))->count());
        TenantContext::bypass(false);
    }

    public function test_platform_tenant_users_count_excludes_external_portal_accounts(): void
    {
        if (! Schema::hasColumn('users', 'is_external')) {
            $this->markTestSkipped('users.is_external migration is not applied.');
        }

        TenantContext::bypass(true);

        $tenant = Tenant::query()->create([
            'slug' => 'plat-count-'.uniqid(),
            'name' => 'Count Co',
            'status' => 'active',
            'plan' => 'pro',
        ]);

        $adminRole = Role::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'admin',
            'display_name' => 'Admin',
            'permissions' => RoleAccess::permissionKeys(),
            'visibility_areas' => RoleAccess::defaultVisibilityAreas('admin'),
            'visibility_scopes' => RoleAccess::defaultVisibilityScopes('admin'),
        ]);

        $customerRole = Role::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'counterparty_customer',
            'display_name' => 'Клиент Traklo',
            'permissions' => [],
            'visibility_areas' => ['counterparty_orders'],
            'visibility_scopes' => [],
        ]);

        $admin = User::query()->create([
            'tenant_id' => $tenant->id,
            'role_id' => $adminRole->id,
            'name' => 'Platform Admin',
            'email' => 'platform-admin@saas.local',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        User::query()->create([
            'tenant_id' => $tenant->id,
            'role_id' => $adminRole->id,
            'name' => 'Staff Two',
            'email' => 'staff-'.uniqid().'@saas.local',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        for ($i = 0; $i < 5; $i++) {
            User::query()->create([
                'tenant_id' => $tenant->id,
                'role_id' => $customerRole->id,
                'name' => "External {$i}",
                'email' => "ext-{$i}-".uniqid().'@saas.local',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'is_active' => true,
                'is_external' => true,
                'external_party' => 'customer',
            ]);
        }

        TenantContext::bypass(false);
        config(['saas.default_tenant_slug' => $tenant->slug]);

        $this->actingAs($admin)
            ->get($this->platformUrl('/tenants'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Platform/Tenants/Index')
                ->where('tenants', function ($tenants) use ($tenant): bool {
                    $row = collect($tenants)->firstWhere('id', $tenant->id);

                    // 2 CRM staff; 5 externals must not inflate platform seat count.
                    return $row !== null && (int) ($row['users_count'] ?? -1) === 2;
                }));
    }

    private function platformUrl(string $path = '/'): string
    {
        return PlatformHost::url($path);
    }
}
