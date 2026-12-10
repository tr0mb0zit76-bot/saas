<?php

namespace Database\Seeders;

use App\Models\Contractor;
use App\Models\Lead;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Saas\TenantProvisioner;
use App\Support\RoleAccess;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Demo data for SaaS lab (minimal: users + 2 contractors + leads).
 *
 *   php artisan db:seed --class=SaasDemoSeeder
 *
 * Login: admin@saas.local / password  |  manager@saas.local / password
 *
 * Lab tenant `demo` stays on Enterprise so feature-gated modules (budgeting,
 * management_accounting, …) survive migrate:fresh + re-seed without platform edits.
 */
class SaasDemoSeeder extends Seeder
{
    private const ADMIN_EMAIL = 'admin@saas.local';

    private const MANAGER_EMAIL = 'manager@saas.local';

    private const PASSWORD = 'password';

    private const LAB_PLAN = 'enterprise';

    public function run(): void
    {
        if (! Schema::hasTable('users')) {
            $this->command?->error('Run migrations first: php artisan migrate');

            return;
        }

        TenantContext::bypass(true);

        if (User::query()->where('email', self::MANAGER_EMAIL)->exists()) {
            $this->ensureLabDemoTenantEnterprise();
            $this->ensurePlatformLabAdmin();
            TenantContext::bypass(false);
            $this->call(ShowcaseDemoSeeder::class);
            $this->command?->warn('SaasDemoSeeder: demo bundle present, ensured enterprise lab + platform admin + showcase content.');

            return;
        }

        if (User::query()->where('email', self::ADMIN_EMAIL)->exists()) {
            $this->ensureLabDemoTenantEnterprise();
            TenantContext::bypass(false);
            $this->call(ShowcaseDemoSeeder::class);
            $this->command?->warn('SaasDemoSeeder: demo users already exist, ensured enterprise lab + showcase content.');

            return;
        }

        $this->call(DatabaseSeeder::class);

        $tenant = $this->ensureLabDemoTenantEnterprise();

        DB::transaction(function () use ($tenant): void {
            $roles = $this->seedRoles($tenant);
            [$admin, $manager] = $this->seedUsers($roles, $tenant);
            $this->seedOwnCompany($admin, $tenant);
            $this->seedContractors($admin, $manager, $tenant);
            $this->seedLeads($manager, $tenant);
        });

        TenantContext::bypass(false);

        $this->call(ShowcaseDemoSeeder::class);

        $this->command?->info('SaasDemoSeeder OK');
        $this->command?->info('Login: '.self::ADMIN_EMAIL.' / '.self::MANAGER_EMAIL.' — password: '.self::PASSWORD);
        $this->command?->info('Contractors: '.Contractor::query()->count().' | Leads: '.Lead::query()->count());
    }

    /**
     * Keep the primary lab tenant on Enterprise so ADR-020 budgeting and other
     * Enterprise gates are reviewable locally after every seed / migrate:fresh.
     */
    private function ensureLabDemoTenantEnterprise(): Tenant
    {
        $slug = (string) config('saas.default_tenant_slug', 'demo');

        $tenant = Tenant::query()->updateOrCreate(
            ['slug' => $slug],
            [
                'name' => 'Demo Logistics',
                'status' => 'active',
                'plan' => self::LAB_PLAN,
            ],
        );

        if ($tenant->planKey() !== self::LAB_PLAN) {
            $tenant->forceFill(['plan' => self::LAB_PLAN])->save();
        }

        app(TenantProvisioner::class)->syncSubscription($tenant);

        return $tenant->fresh() ?? $tenant;
    }

    private function ensurePlatformLabAdmin(): void
    {
        if (User::query()->where('email', self::ADMIN_EMAIL)->exists()) {
            return;
        }

        $tenant = $this->ensureLabDemoTenantEnterprise();

        $role = Role::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'admin'],
            [
                'tenant_id' => $tenant->id,
                'display_name' => 'Администратор',
                'description' => 'SaaS demo role',
                'permissions' => RoleAccess::permissionKeys(),
                'visibility_areas' => RoleAccess::defaultVisibilityAreas('admin'),
                'visibility_scopes' => RoleAccess::defaultVisibilityScopes('admin'),
            ],
        );

        User::query()->create([
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
            'name' => 'Demo Admin',
            'email' => self::ADMIN_EMAIL,
            'password' => Hash::make(self::PASSWORD),
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $this->command?->info('SaasDemoSeeder: created lab admin '.self::ADMIN_EMAIL);
    }

    /**
     * @return array{admin: Role, manager: Role}
     */
    private function seedRoles(Tenant $tenant): array
    {
        $make = fn (string $name, string $displayName) => Role::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'name' => $name],
            [
                'tenant_id' => $tenant->id,
                'display_name' => $displayName,
                'description' => 'SaaS demo role',
                'permissions' => RoleAccess::permissionKeys(),
                'visibility_areas' => RoleAccess::defaultVisibilityAreas($name),
                'visibility_scopes' => RoleAccess::defaultVisibilityScopes($name),
            ],
        );

        return [
            'admin' => $make('admin', 'Администратор'),
            'manager' => $make('manager', 'Менеджер'),
        ];
    }

    /**
     * @param  array{admin: Role, manager: Role}  $roles
     * @return array{0: User, 1: User}
     */
    private function seedUsers(array $roles, Tenant $tenant): array
    {
        $hash = Hash::make(self::PASSWORD);

        $admin = User::query()->create([
            'tenant_id' => $tenant->id,
            'role_id' => $roles['admin']->id,
            'name' => 'Demo Admin',
            'email' => self::ADMIN_EMAIL,
            'password' => $hash,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $manager = User::query()->create([
            'tenant_id' => $tenant->id,
            'role_id' => $roles['manager']->id,
            'name' => 'Demo Manager',
            'email' => self::MANAGER_EMAIL,
            'password' => $hash,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        return [$admin, $manager];
    }

    private function seedOwnCompany(User $admin, Tenant $tenant): void
    {
        if (! Schema::hasColumn('contractors', 'is_own_company')) {
            return;
        }

        Contractor::query()->create([
            'tenant_id' => $tenant->id,
            'type' => 'customer',
            'name' => 'ООО «Демо Экспедиция»',
            'full_name' => 'ООО «Демо Экспедиция»',
            'inn' => '7700000001',
            'is_own_company' => true,
            'is_active' => true,
            'is_verified' => true,
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
    }

    private function seedContractors(User $admin, User $manager, Tenant $tenant): void
    {
        $base = [
            'tenant_id' => $tenant->id,
            'is_active' => true,
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ];

        if (Schema::hasColumn('contractors', 'owner_id')) {
            $base['owner_id'] = $manager->id;
        }

        Contractor::query()->create(array_merge($base, [
            'type' => 'customer',
            'name' => 'ООО «Тест Заказчик»',
            'inn' => '7701234567',
            'phone' => '+7 (495) 100-00-01',
            'email' => 'customer@demo.saas',
        ]));

        Contractor::query()->create(array_merge($base, [
            'type' => 'carrier',
            'name' => 'ИП «Тест Перевозчик»',
            'inn' => '780198765432',
            'phone' => '+7 (812) 200-00-02',
            'email' => 'carrier@demo.saas',
        ]));
    }

    private function seedLeads(User $manager, Tenant $tenant): void
    {
        if (! Schema::hasTable('leads')) {
            return;
        }

        Lead::factory()->count(2)->create([
            'tenant_id' => $tenant->id,
            'responsible_id' => $manager->id,
            'loading_location' => 'Москва',
            'unloading_location' => 'Санкт-Петербург',
        ]);
    }
}
