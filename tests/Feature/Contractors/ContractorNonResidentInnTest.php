<?php

namespace Tests\Feature\Contractors;

use App\Models\Contractor;
use App\Models\Lead;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Services\LeadPrintFormDraftService;
use App\Services\OrderPrintFormDraftService;
use App\Services\PrintFormVariableCatalog;
use App\Support\PrintFormPlaceholderPathResolver;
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
            'registration_country' => 'CN',
            'is_non_resident' => false,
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
            'registration_country' => 'CN',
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
            'registration_country' => 'RU',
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
            'registration_country' => 'CN',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('contractor.inn', '91150781MACFYMMY6A');

        $this->assertDatabaseHas('contractors', [
            'name' => 'China Inline Co',
            'inn' => '91150781MACFYMMY6A',
            'is_non_resident' => true,
            'registration_country' => 'CN',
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
            'registration_country' => 'CN',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('contractor.inn', '91150781MACFYMMY6A');

        $this->assertDatabaseHas('contractors', [
            'name' => 'China Carrier Co',
            'inn' => '91150781MACFYMMY6A',
            'is_non_resident' => true,
            'registration_country' => 'CN',
        ]);
    }

    public function test_kazakhstan_store_keeps_bin_and_iban_letters_without_dadata(): void
    {
        $admin = $this->createAdminUser();

        Http::fake();
        Config::set('services.dadata.token', 'test-token');
        Config::set('services.dadata.secret', 'test-secret');

        $response = $this->actingAs($admin)->post(route('contractors.store'), [
            'type' => 'customer',
            'name' => 'ТОО Казахстан',
            'inn' => '123456789012',
            'kpp' => '123456789',
            'registration_country' => 'KZ',
            'is_active' => true,
            'is_own_company' => false,
            'stop_on_limit' => false,
            'bank_accounts' => [
                [
                    'label' => 'Основной',
                    'country_code' => 'KZ',
                    'currency' => 'USD',
                    'bank_name' => 'Halyk Bank',
                    'swift' => 'HSBKKZKX',
                    'iban' => 'KZ86 125KZT5004100100',
                    'account_number' => '',
                    'non_resident_corr_bank_name' => 'Сбербанк',
                    'non_resident_corr_bank_swift' => 'SABRRUMM',
                    'non_resident_corr_settlement_account' => '30101810400000000225',
                    'non_resident_corr_bank_account' => 'KZ0099887766',
                    'is_primary' => true,
                ],
            ],
        ]);

        $response->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('contractors', [
            'name' => 'ТОО Казахстан',
            'inn' => '123456789012',
            'kpp' => '123456789',
            'registration_country' => 'KZ',
            'is_non_resident' => true,
        ]);

        $accounts = json_decode((string) DB::table('contractors')->where('name', 'ТОО Казахстан')->value('bank_accounts'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('KZ86125KZT5004100100', $accounts[0]['iban']);
        $this->assertNotSame('KZ86125KZT5004100100', $accounts[0]['account_number'] ?? null);
        $this->assertSame('Сбербанк', $accounts[0]['non_resident_corr_bank_name']);
        $this->assertSame('SABRRUMM', $accounts[0]['non_resident_corr_bank_swift']);
        $this->assertSame('30101810400000000225', $accounts[0]['non_resident_corr_settlement_account']);
        $this->assertSame('KZ0099887766', $accounts[0]['non_resident_corr_bank_account']);

        Http::assertNothingSent();

        $duplicate = $this->actingAs($admin)->getJson(route('contractors.duplicate-check', [
            'inn' => '123456789012',
            'registration_country' => 'KZ',
        ]));
        $duplicate->assertOk();
        $duplicate->assertJsonPath('duplicate', true);
        $this->assertStringContainsString('Налоговый номер 123456789012', (string) $duplicate->json('message'));
        $this->assertStringNotContainsString('ИНН 123456789012', (string) $duplicate->json('message'));

        $contractor = Contractor::query()->where('name', 'ТОО Казахстан')->firstOrFail();
        $this->assertSame('Сбербанк', $contractor->nonResidentPrintPayload()['non_resident_corr_bank_name']);
        $this->assertSame('SABRRUMM', $contractor->non_resident_corr_bank_swift);
        $this->actingAs($admin);
        $scoring = $this->actingAs($admin)->getJson(route('contractors.scoring', $contractor));
        $scoring->assertOk();
        $scoring->assertJsonPath('ok', false);
    }

    public function test_non_resident_update_does_not_erase_hidden_russian_codes(): void
    {
        $admin = $this->createAdminUser();
        $tenantId = (int) Tenant::query()->where('slug', 'demo')->value('id');

        $contractorId = DB::table('contractors')->insertGetId([
            'tenant_id' => $tenantId ?: null,
            'type' => 'customer',
            'name' => 'Был резидент',
            'inn' => '7707083893',
            'kpp' => '770701001',
            'ogrn' => '1027700132195',
            'okpo' => '12345678',
            'registration_country' => 'RU',
            'is_non_resident' => false,
            'is_active' => true,
            'is_own_company' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($admin)->patch(route('contractors.update', $contractorId), [
            'type' => 'customer',
            'name' => 'Был резидент',
            'inn' => '123456789012',
            'kpp' => '770701001',
            'ogrn' => '1027700132195',
            'okpo' => '12345678',
            'registration_country' => 'KZ',
            'is_active' => true,
            'is_own_company' => false,
            'stop_on_limit' => false,
        ]);

        $response->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('contractors', [
            'id' => $contractorId,
            'registration_country' => 'KZ',
            'is_non_resident' => true,
            'kpp' => '770701001',
            'ogrn' => '1027700132195',
            'okpo' => '12345678',
        ]);
    }

    public function test_registration_country_migration_leaves_unknown_non_residents_unset(): void
    {
        $tenantId = (int) Tenant::query()->where('slug', 'demo')->value('id');

        $residentId = DB::table('contractors')->insertGetId([
            'tenant_id' => $tenantId ?: null,
            'type' => 'customer',
            'name' => 'Резидент без страны',
            'is_non_resident' => false,
            'registration_country' => null,
            'is_active' => true,
            'is_own_company' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $nonResidentId = DB::table('contractors')->insertGetId([
            'tenant_id' => $tenantId ?: null,
            'type' => 'customer',
            'name' => 'Нерезидент без страны',
            'inn' => '91150781MACFYMMY6A',
            'is_non_resident' => true,
            'registration_country' => null,
            'is_active' => true,
            'is_own_company' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_21_160000_add_registration_country_to_contractors.php');
        $migration->up();

        $this->assertDatabaseHas('contractors', [
            'id' => $residentId,
            'registration_country' => 'RU',
            'is_non_resident' => false,
        ]);
        $this->assertDatabaseHas('contractors', [
            'id' => $nonResidentId,
            'registration_country' => null,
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

    public function test_legacy_correspondent_stays_on_the_primary_account(): void
    {
        $admin = $this->createAdminUser();
        $tenantId = (int) Tenant::query()->where('slug', 'demo')->value('id');

        $contractorId = DB::table('contractors')->insertGetId([
            'tenant_id' => $tenantId ?: null,
            'type' => 'customer',
            'name' => 'ТОО с корреспондентом',
            'inn' => '123456789099',
            'registration_country' => 'KZ',
            'is_non_resident' => true,
            'is_active' => true,
            'is_own_company' => false,
            'non_resident_corr_bank_name' => 'Сбербанк',
            'non_resident_corr_bank_swift' => 'SABRRUMM',
            'non_resident_corr_settlement_account' => '30101810400000000225',
            'non_resident_corr_bank_account' => 'KZ001111',
            'bank_accounts' => json_encode([
                [
                    'label' => 'Основной',
                    'country_code' => 'KZ',
                    'currency' => 'USD',
                    'bank_name' => 'Halyk Bank',
                    'swift' => 'HSBKKZKX',
                    'iban' => 'KZ86125KZT5004100100',
                    'is_primary' => true,
                ],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($admin)->patch(route('contractors.update', $contractorId), [
            'type' => 'customer',
            'name' => 'ТОО с корреспондентом',
            'inn' => '123456789099',
            'registration_country' => 'KZ',
            'is_active' => true,
            'is_own_company' => false,
            'stop_on_limit' => false,
            'bank_accounts' => [
                [
                    'label' => 'Основной',
                    'country_code' => 'KZ',
                    'currency' => 'USD',
                    'bank_name' => 'Halyk Bank',
                    'swift' => 'HSBKKZKX',
                    'iban' => 'KZ86125KZT5004100100',
                    'is_primary' => true,
                ],
            ],
        ]);

        $response->assertSessionDoesntHaveErrors();

        $accounts = json_decode((string) DB::table('contractors')->where('id', $contractorId)->value('bank_accounts'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Сбербанк', $accounts[0]['non_resident_corr_bank_name']);
        $this->assertSame('SABRRUMM', $accounts[0]['non_resident_corr_bank_swift']);
        $this->assertSame('KZ86125KZT5004100100', $accounts[0]['iban']);
        $this->assertDatabaseHas('contractors', [
            'id' => $contractorId,
            'non_resident_corr_bank_name' => 'Сбербанк',
            'non_resident_corr_bank_swift' => 'SABRRUMM',
        ]);
    }

    public function test_correspondent_swift_and_bik_are_split_without_losing_values(): void
    {
        $admin = $this->createAdminUser();
        $tenantId = (int) Tenant::query()->where('slug', 'demo')->value('id');

        $account = [
            'id' => 'bank-kz',
            'label' => 'Основной',
            'country_code' => 'KZ',
            'currency' => 'USD',
            'bank_name' => 'Halyk Bank',
            'swift' => 'HSBKKZKX',
            'iban' => 'KZ86125KZT5004100100',
            'non_resident_corr_bank_name' => 'Сбербанк',
            'non_resident_corr_bank_swift' => '044525225',
            'non_resident_corr_settlement_account' => '30101810400000000225',
            'non_resident_corr_bank_account' => 'KZ0099887766',
            'is_primary' => true,
        ];

        $contractorId = DB::table('contractors')->insertGetId([
            'tenant_id' => $tenantId ?: null,
            'type' => 'customer',
            'name' => 'ТОО Разделение БИК',
            'inn' => '123456789077',
            'registration_country' => 'KZ',
            'is_non_resident' => true,
            'is_active' => true,
            'is_own_company' => false,
            'non_resident_corr_bank_name' => 'Сбербанк',
            'non_resident_corr_bank_swift' => '044525225',
            'non_resident_corr_settlement_account' => '30101810400000000225',
            'bank_accounts' => json_encode([
                $account,
                [...$account, 'id' => 'bank-2', 'is_primary' => false, 'non_resident_corr_bank_swift' => 'SABRRUMM'],
                [...$account, 'id' => 'bank-3', 'is_primary' => false, 'non_resident_corr_bank_swift' => 'SABRRUMMXXX'],
                [...$account, 'id' => 'bank-4', 'is_primary' => false, 'non_resident_corr_bank_swift' => 'ABC123'],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_28_120000_split_correspondent_bank_swift_and_bik.php');
        $migration->up();

        $accounts = json_decode((string) DB::table('contractors')->where('id', $contractorId)->value('bank_accounts'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('044525225', $accounts[0]['non_resident_corr_bank_bik']);
        $this->assertNull($accounts[0]['non_resident_corr_bank_swift']);
        $this->assertSame('30101810400000000225', $accounts[0]['non_resident_corr_settlement_account']);
        $this->assertSame('SABRRUMM', $accounts[1]['non_resident_corr_bank_swift']);
        $this->assertSame('SABRRUMMXXX', $accounts[2]['non_resident_corr_bank_swift']);
        $this->assertSame('ABC123', $accounts[3]['non_resident_corr_bank_swift']);
        $this->assertDatabaseHas('contractors', [
            'id' => $contractorId,
            'non_resident_corr_bank_swift' => null,
            'non_resident_corr_bank_bik' => '044525225',
        ]);

        $printPayload = Contractor::query()->findOrFail($contractorId)->nonResidentPrintPayload();
        $this->assertSame('044525225', $printPayload['non_resident_corr_bank_swift']);
        $this->assertSame('30101810400000000225', $printPayload['non_resident_corr_settlement_account']);

        $accounts[0]['non_resident_corr_bank_swift'] = 'SABRRUMM';
        $this->actingAs($admin)->patch(route('contractors.update', $contractorId), [
            'type' => 'customer',
            'name' => 'ТОО Разделение БИК',
            'inn' => '123456789077',
            'registration_country' => 'KZ',
            'is_active' => true,
            'is_own_company' => false,
            'stop_on_limit' => false,
            'bank_accounts' => $accounts,
        ])->assertSessionDoesntHaveErrors();

        $contractor = Contractor::query()->findOrFail($contractorId);
        $this->assertSame('SABRRUMM', $contractor->bank_accounts[0]['non_resident_corr_bank_swift']);
        $this->assertSame('044525225', $contractor->bank_accounts[0]['non_resident_corr_bank_bik']);
        $this->assertSame('30101810400000000225', $contractor->bank_accounts[0]['non_resident_corr_settlement_account']);
        $this->assertSame('044525225', $contractor->nonResidentPrintPayload()['non_resident_corr_bank_bik']);
        $this->assertSame('SABRRUMM', $contractor->nonResidentPrintPayload()['non_resident_corr_bank_swift']);
    }

    public function test_print_payload_falls_back_to_the_account_settlement_number(): void
    {
        $contractor = new Contractor([
            'bank_accounts' => [
                ['id' => 'second', 'account_number' => '11111111111111111111', 'is_primary' => false],
                [
                    'id' => 'primary',
                    'country_code' => 'KZ',
                    'account_number' => '40702810900000000001',
                    'non_resident_corr_bank_bik' => '044525700',
                    'is_primary' => true,
                ],
            ],
        ]);

        $payload = $contractor->nonResidentPrintPayload();
        $this->assertSame('40702810900000000001', $payload['non_resident_corr_settlement_account']);
        $this->assertSame('044525700', $payload['non_resident_corr_bank_swift']);

        $legacyOnly = new Contractor(['account_number' => '40702810900000000002']);
        $this->assertSame('40702810900000000002', $legacyOnly->nonResidentPrintPayload()['non_resident_corr_settlement_account']);
    }

    public function test_print_settlement_account_falls_back_to_iban_and_exposes_bank_swift(): void
    {
        $iban = 'KZ86125KZT5004100100';
        $customer = new Contractor(['name' => 'ТОО Клиент', 'bank_accounts' => [
            ['id' => 'kz', 'country_code' => 'KZ', 'iban' => $iban, 'swift' => 'HSBKKZKX', 'is_primary' => true],
        ]]);
        $carrier = new Contractor(['name' => 'ТОО Перевозчик', 'bank_accounts' => [
            ['id' => 'legacy', 'country_code' => 'KZ', 'non_resident_corr_settlement_account' => 'KZ111', 'swift' => 'CASPKZKA', 'is_primary' => true],
        ]]);
        $own = new Contractor(['name' => 'ООО Своя', 'bank_accounts' => [
            ['id' => 'ru', 'country_code' => 'RU', 'account_number' => '40702810900000000001', 'iban' => $iban, 'bik' => '044525225', 'swift' => 'SABRRUMM', 'is_primary' => true],
            ['id' => 'de', 'country_code' => 'DE', 'iban' => 'DE89370400440532013000', 'swift' => 'COBADEFF', 'is_primary' => false],
        ]]);

        $order = new Order(['own_company_bank_account_id' => 'de']);
        $order->setRelation('client', $customer);
        $order->setRelation('carrier', $carrier);
        $order->setRelation('ownCompany', $own);
        $order->setRelation('manager', null);
        $order->setRelation('routePoints', collect());
        $order->setRelation('cargoItems', collect());

        $service = app(OrderPrintFormDraftService::class);
        $build = new \ReflectionMethod($service, 'buildSnapshot');
        $snapshot = $build->invoke($service, $order);
        $resolver = new PrintFormPlaceholderPathResolver;
        $print = function (string $macro, string $party = 'customer') use (&$snapshot, $resolver): mixed {
            return data_get($snapshot, $resolver->resolve($macro, [], 'order', $party));
        };

        foreach (['customer.account_number', 'r/s', 'cp_rs', 'rs_banka_korresp'] as $macro) {
            $this->assertSame($iban, $print($macro), $macro);
        }
        $this->assertSame('KZ111', $print('dp_rs'));
        $this->assertSame('KZ111', $print('rs_banka_korresp_perev'));
        $this->assertSame('DE89370400440532013000', $print('lp_rs'));

        $this->assertSame('HSBKKZKX', $print('customer.swift'));
        $this->assertSame('HSBKKZKX', $print('swift'));
        $this->assertSame('HSBKKZKX', $print('cp_swift'));
        $this->assertSame('CASPKZKA', $print('swift_perev'));
        $this->assertSame('CASPKZKA', $print('dp_swift'));
        $this->assertSame('CASPKZKA', $print('swift', 'carrier'));
        $this->assertSame('COBADEFF', $print('lp_swift'));
        $this->assertNull($print('bik'));

        $order->own_company_bank_account_id = 'ru';
        $snapshot = $build->invoke($service, $order);
        $this->assertSame('40702810900000000001', $print('lp_rs'));
        $this->assertSame('40702810900000000001', $print('own_company.non_resident_corr_settlement_account'));
        $this->assertSame('SABRRUMM', $print('lp_swift'));
        $this->assertSame('044525225', $print('lp_bik'));

        $mixed = new Contractor(['bank_accounts' => [
            ['id' => 'mixed', 'country_code' => 'KZ', 'iban' => $iban, 'non_resident_corr_settlement_account' => '30101810400000000225', 'is_primary' => true],
        ]]);
        $this->assertSame($iban, $mixed->bankDetailsFromAccountsFallback()['account_number']);
        $this->assertSame('30101810400000000225', $mixed->nonResidentPrintPayload()['non_resident_corr_settlement_account']);

        $lead = new Lead;
        $lead->setRelation('counterparty', $customer);
        $leadSnapshot = app(LeadPrintFormDraftService::class)->buildLeadSnapshot($lead);
        $this->assertSame($iban, data_get($leadSnapshot, 'counterparty.account_number'));
        $this->assertSame('HSBKKZKX', data_get($leadSnapshot, 'counterparty.swift'));

        $paths = array_keys((new PrintFormVariableCatalog)->pathLabelIndex());
        foreach (['customer', 'carrier', 'own_company', 'counterparty'] as $party) {
            $this->assertContains("{$party}.swift", $paths);
            $this->assertNotContains("{$party}.iban", $paths);
        }
    }

    public function test_long_foreign_account_number_is_saved_on_a_legacy_card(): void
    {
        $admin = $this->createAdminUser();
        $iban = 'DE89370400440532013000';
        $payload = [
            'type' => 'customer',
            'name' => 'GmbH IBAN',
            'inn' => 'DE123456789',
            'registration_country' => 'DE',
            'is_active' => true,
            'is_own_company' => false,
            'stop_on_limit' => false,
            'bank_name' => 'Commerzbank',
            'account_number' => $iban,
            'bank_accounts' => [[
                'id' => 'de',
                'country_code' => 'DE',
                'currency' => 'EUR',
                'bank_name' => 'Commerzbank',
                'account_number' => $iban,
                'is_primary' => true,
            ]],
        ];

        $this->actingAs($admin)->post(route('contractors.store'), $payload)->assertSessionDoesntHaveErrors();

        $contractor = Contractor::query()->where('name', 'GmbH IBAN')->firstOrFail();
        $this->assertSame($iban, $contractor->account_number);
        $this->assertSame($iban, $contractor->bank_accounts[0]['account_number']);

        unset($payload['account_number'], $payload['bank_name']);
        $payload['bank_accounts'][0]['account_number'] = 'MT84MALT011000012345MTLCAST001S';
        $this->actingAs($admin)->patch(route('contractors.update', $contractor), $payload)->assertSessionDoesntHaveErrors();
        $this->assertSame('MT84MALT011000012345MTLCAST001S', $contractor->fresh()->account_number);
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
