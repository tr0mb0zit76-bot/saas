<?php

namespace Tests\Feature\Contractors;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ContractorNonResidentInnTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $tenant = Tenant::query()->where('slug', 'demo')->first();
        if ($tenant !== null) {
            $settings = is_array($tenant->settings) ? $tenant->settings : [];
            data_set($settings, 'onboarding.completed_at', now()->toIso8601String());
            $tenant->forceFill(['settings' => $settings])->save();
        }
    }

    public function test_non_resident_store_keeps_chinese_tax_id(): void
    {
        $admin = $this->createAdminUser();

        Http::fake();
        Config::set('services.dadata.token', 'test-token');
        Config::set('services.dadata.secret', 'test-secret');

        $response = $this->actingAs($admin)->post(route('contractors.store'), [
            'type' => 'customer',
            'name' => 'China Logistics Co',
            'inn' => '91150781MACFYMMY6A',
            'is_non_resident' => true,
            'is_active' => true,
            'is_own_company' => false,
            'stop_on_limit' => false,
        ]);

        $response->assertSessionDoesntHaveErrors();
        $response->assertRedirect();

        $this->assertDatabaseHas('contractors', [
            'name' => 'China Logistics Co',
            'inn' => '91150781MACFYMMY6A',
            'is_non_resident' => true,
        ]);

        Http::assertNothingSent();
    }

    public function test_resident_store_still_strips_inn_to_digits(): void
    {
        $admin = $this->createAdminUser();

        $response = $this->actingAs($admin)->post(route('contractors.store'), [
            'type' => 'customer',
            'name' => 'ООО Резидент',
            'inn' => '77 07 083893',
            'is_non_resident' => false,
            'is_active' => true,
            'is_own_company' => false,
            'stop_on_limit' => false,
        ]);

        $response->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('contractors', [
            'name' => 'ООО Резидент',
            'inn' => '7707083893',
            'is_non_resident' => false,
        ]);
    }

    public function test_lead_inline_create_keeps_non_resident_tax_id_without_dadata(): void
    {
        $admin = $this->createAdminUser(['leads']);

        Http::fake();
        Config::set('services.dadata.token', 'test-token');
        Config::set('services.dadata.secret', 'test-secret');

        $response = $this->actingAs($admin)->postJson(route('leads.contractors.store'), [
            'type' => 'customer',
            'name' => 'China Inline Co',
            'inn' => '91150781MACFYMMY6A',
            'is_non_resident' => true,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('contractor.inn', '91150781MACFYMMY6A');

        $this->assertDatabaseHas('contractors', [
            'name' => 'China Inline Co',
            'inn' => '91150781MACFYMMY6A',
            'is_non_resident' => true,
        ]);

        Http::assertNothingSent();
    }

    public function test_order_inline_create_keeps_non_resident_tax_id(): void
    {
        $admin = $this->createAdminUser(['orders']);

        $response = $this->actingAs($admin)->postJson(route('orders.contractors.store'), [
            'type' => 'carrier',
            'name' => 'China Carrier Co',
            'inn' => '91150781MACFYMMY6A',
            'is_non_resident' => true,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('contractor.inn', '91150781MACFYMMY6A');

        $this->assertDatabaseHas('contractors', [
            'name' => 'China Carrier Co',
            'inn' => '91150781MACFYMMY6A',
            'is_non_resident' => true,
        ]);
    }

    public function test_migration_promotes_account_non_resident_flag_to_contractor(): void
    {
        $tenantId = (int) Tenant::query()->where('slug', 'demo')->value('id');

        $contractorId = DB::table('contractors')->insertGetId([
            'tenant_id' => $tenantId ?: null,
            'type' => 'customer',
            'name' => 'Был нерезидент по счёту',
            'inn' => '911507816',
            'is_non_resident' => false,
            'is_active' => true,
            'is_own_company' => false,
            'bank_accounts' => json_encode([
                [
                    'id' => 'bank-1',
                    'label' => 'CNY',
                    'is_non_resident' => true,
                    'bank_name' => 'Bank of China',
                ],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $residentId = DB::table('contractors')->insertGetId([
            'tenant_id' => $tenantId ?: null,
            'type' => 'customer',
            'name' => 'Резидент без флага',
            'inn' => '7707083893',
            'is_non_resident' => false,
            'is_active' => true,
            'is_own_company' => false,
            'bank_accounts' => json_encode([
                [
                    'id' => 'bank-2',
                    'label' => 'Основной',
                    'bank_name' => 'Сбербанк',
                ],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_21_150000_promote_non_resident_flag_to_contractors.php');
        $migration->up();

        $this->assertDatabaseHas('contractors', [
            'id' => $contractorId,
            'is_non_resident' => true,
        ]);
        $this->assertDatabaseHas('contractors', [
            'id' => $residentId,
            'is_non_resident' => false,
        ]);

        $accounts = json_decode((string) DB::table('contractors')->where('id', $contractorId)->value('bank_accounts'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayNotHasKey('is_non_resident', $accounts[0]);
    }

    /**
     * @param  list<string>  $areas
     */
    private function createAdminUser(array $areas = ['contractors', 'leads', 'orders']): User
    {
        $tenantId = (int) Tenant::query()->where('slug', 'demo')->value('id');

        $rolePayload = [
            'name' => 'admin',
            'display_name' => 'Администратор',
            'visibility_areas' => json_encode($areas, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if ($tenantId > 0) {
            $rolePayload['tenant_id'] = $tenantId;
        }

        $adminRoleId = (int) DB::table('roles')->insertGetId($rolePayload);

        return User::factory()->create([
            'role_id' => $adminRoleId,
            'tenant_id' => $tenantId ?: null,
        ]);
    }
}
