<?php

namespace Tests\Feature\Orders;

use App\Models\Contract;
use App\Models\Order;
use App\Models\OrderDocument;
use App\Models\User;
use App\Services\ContractPrintResolver;
use App\Services\DocumentStorageService;
use App\Services\OrderPrintFormDraftService;
use App\Support\OrderDocumentWorkflowStatus;
use App\Support\OrderPrintFormContext;
use App\Support\PrintFormPlaceholderPathResolver;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ContractNumberPrintTest extends TestCase
{
    public function test_contract_and_request_numbers_are_saved_on_the_order(): void
    {
        Storage::fake();
        $admin = $this->createAdminUser();
        [$clientId, $ownCompanyId, $carrierId, $secondCarrierId] = $this->seedParties();

        $this->actingAs($admin)->post(route('contractors.contracts.store', $clientId), [
            'own_company_id' => $ownCompanyId,
            'party' => 'customer',
            'kind' => 'framework',
            'number' => 'К-100',
            'contract_date' => '2026-02-01',
            'numbering' => 'counterparty',
            'our_number' => 'НАШ-1',
            'our_date' => '2026-01-15',
            'status' => 'active',
            'is_default' => true,
            'valid_from' => '2026-02-01',
            'valid_to' => '2026-12-31',
        ])->assertRedirect();

        $customerContractId = (int) Contract::query()->where('contractor_id', $clientId)->value('id');
        $this->assertGreaterThan(0, $customerContractId);
        $this->assertSame('2026-02-01', optional(Contract::query()->find($customerContractId)?->valid_from)?->toDateString());
        $this->assertSame('2026-12-31', optional(Contract::query()->find($customerContractId)?->valid_to)?->toDateString());

        $this->actingAs($admin)->post(route('contractors.contracts.store', $carrierId), [
            'own_company_id' => $ownCompanyId,
            'party' => 'carrier',
            'kind' => 'framework',
            'number' => 'П-1',
            'contract_date' => '2026-03-01',
            'numbering' => 'ours',
            'our_number' => 'П-1',
            'status' => 'active',
            'is_default' => true,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('contractors.contracts.store', $secondCarrierId), [
            'own_company_id' => $ownCompanyId,
            'party' => 'carrier',
            'kind' => 'framework',
            'number' => 'П-2',
            'contract_date' => '2026-03-02',
            'numbering' => 'ours',
            'status' => 'active',
            'is_default' => true,
        ])->assertRedirect();

        $carrierContractId = (int) Contract::query()->where('contractor_id', $carrierId)->value('id');
        $secondCarrierContractId = (int) Contract::query()->where('contractor_id', $secondCarrierId)->value('id');

        $response = $this->actingAs($admin)->post(route('orders.store'), [
            'status' => 'new',
            'own_company_id' => $ownCompanyId,
            'client_id' => $clientId,
            'order_date' => '2026-04-01',
            'order_number' => 'ORD-CONTRACT-1',
            'customer_contract_id' => $customerContractId,
            'order_customer_number' => 'ЗАЯВКА-К',
            'order_customer_date' => '2026-04-02',
            'order_carrier_number' => 'ЗАЯВКА-П',
            'order_carrier_date' => '2026-04-03',
            'performers' => [[
                'stage' => 'leg_1',
                'carrier_mode' => 'split',
                'split_carriers' => [
                    ['slot' => 1, 'contractor_id' => $carrierId, 'carrier_contract_id' => $carrierContractId],
                    ['slot' => 2, 'contractor_id' => $secondCarrierId, 'carrier_contract_id' => $secondCarrierContractId],
                ],
            ]],
            'route_points' => [
                ['type' => 'loading', 'sequence' => 1, 'address' => 'Самара', 'planned_date' => '2026-04-02'],
                ['type' => 'unloading', 'sequence' => 2, 'address' => 'Тольятти', 'planned_date' => '2026-04-03'],
            ],
            'cargo_items' => [
                ['name' => 'Груз', 'weight_value' => 1000, 'weight_unit' => 'kg'],
            ],
            'financial_term' => [
                'client_price' => 100000,
                'client_currency' => 'RUB',
                'client_payment_form' => 'no_vat',
                'contractors_costs' => [
                    ['stage' => 'leg_1', 'carrier_slot' => 1, 'contractor_id' => $carrierId, 'amount' => 40000, 'payment_form' => 'no_vat'],
                    ['stage' => 'leg_1', 'carrier_slot' => 2, 'contractor_id' => $secondCarrierId, 'amount' => 40000, 'payment_form' => 'no_vat'],
                ],
            ],
        ]);

        $response->assertRedirect();
        $order = Order::query()->where('order_number', 'ORD-CONTRACT-1')->first();
        $this->assertNotNull($order);
        $this->assertSame($customerContractId, (int) $order->customer_contract_id);
        $this->assertSame('ЗАЯВКА-К', $order->order_customer_number);
        $this->assertSame('2026-04-02', optional($order->order_customer_date)?->toDateString());
        $this->assertSame('ЗАЯВКА-П', $order->order_carrier_number);
        $this->assertSame('2026-04-03', optional($order->order_carrier_date)?->toDateString());

        $order->load('legs');
        $slots = data_get($order->legs->first()?->metadata, 'performer.split_carriers', []);
        $this->assertSame($carrierContractId, (int) ($slots[0]['carrier_contract_id'] ?? 0));
        $this->assertSame($secondCarrierContractId, (int) ($slots[1]['carrier_contract_id'] ?? 0));

        $slotTwo = app(ContractPrintResolver::class)->snapshotBlocks($order, new OrderPrintFormContext(
            carrierContractorId: $secondCarrierId,
            printParty: 'carrier',
            carrierSlot: 2,
        ));
        $this->assertSame('П-2', $slotTwo['carrier_contract']['number']);
        $this->assertSame('Договор № П-2 от 02.03.2026', $slotTwo['contract']['basis']);
        $this->assertNotSame('П-1', $slotTwo['carrier_contract']['number']);
    }

    public function test_print_macros_use_contract_basis_and_not_order_or_request_numbers(): void
    {
        $resolver = new PrintFormPlaceholderPathResolver;
        $this->assertSame('contract.basis', $resolver->resolve('osnovanie', [], 'order', 'customer'));
        $this->assertSame('contract.number', $resolver->resolve('nomer_dogovora', [], 'order', 'carrier'));
        $this->assertNotSame('customer.signer_authority_basis', $resolver->resolve('osnovanie', [], 'order', 'customer'));
        $this->assertSame('order.order_customer_number', $resolver->resolve('nomer_zayavki_klienta', [], 'order', 'customer'));

        [$clientId, $ownCompanyId, $carrierId] = $this->seedParties();
        $contract = Contract::query()->create([
            'contractor_id' => $clientId,
            'own_company_id' => $ownCompanyId,
            'party' => Contract::PARTY_CUSTOMER,
            'kind' => Contract::KIND_FRAMEWORK,
            'number' => 'БЛАНК-7',
            'contract_date' => '2026-05-10',
            'numbering' => Contract::NUMBERING_COUNTERPARTY,
            'our_number' => 'ВНУТР-7',
            'status' => Contract::STATUS_ACTIVE,
            'is_default' => true,
        ]);
        Contract::query()->create([
            'contractor_id' => $clientId,
            'own_company_id' => $ownCompanyId,
            'party' => Contract::PARTY_CUSTOMER,
            'kind' => Contract::KIND_FRAMEWORK,
            'number' => 'БЛАНК-7',
            'contract_date' => '2026-05-10',
            'numbering' => Contract::NUMBERING_COUNTERPARTY,
            'status' => Contract::STATUS_ACTIVE,
            'parent_id' => $contract->id,
            'amendment_number' => 'ДС-1',
            'amendment_date' => '2026-06-01',
        ]);

        $order = Order::query()->create([
            'order_number' => 'ORD-PRINT-1',
            'company_code' => 'TST',
            'order_date' => '2026-04-01',
            'status' => 'new',
            'customer_id' => $clientId,
            'own_company_id' => $ownCompanyId,
            'carrier_id' => $carrierId,
            'customer_contract_id' => $contract->id,
            'order_customer_number' => 'ЗАЯВКА-К',
            'is_active' => true,
        ]);

        $service = app(OrderPrintFormDraftService::class);
        $method = new \ReflectionMethod($service, 'buildSnapshot');
        $method->setAccessible(true);
        $snapshot = $method->invoke($service, $order, new OrderPrintFormContext(printParty: 'customer'), 'customer');

        $this->assertSame('БЛАНК-7', $snapshot['customer_contract']['number']);
        $this->assertSame('10.05.2026', $snapshot['customer_contract']['date']);
        $this->assertSame('Договор № БЛАНК-7 от 10.05.2026', $snapshot['customer_contract']['basis']);
        $this->assertSame('ДС-1', $snapshot['customer_contract']['amendment_number']);
        $this->assertSame('ЗАЯВКА-К', $snapshot['order']['order_customer_number']);
        $this->assertNotSame($order->order_number, $snapshot['contract']['number']);
        $this->assertNotSame('ЗАЯВКА-К', $snapshot['contract']['basis']);
        $this->assertSame($snapshot['customer_contract']['basis'], $snapshot['contract']['basis']);

        $ourForm = app(ContractPrintResolver::class)->printablePair(Contract::query()->create([
            'contractor_id' => $clientId,
            'own_company_id' => $ownCompanyId,
            'party' => Contract::PARTY_CUSTOMER,
            'kind' => Contract::KIND_ONE_OFF,
            'number' => 'ИХ-9',
            'contract_date' => '2026-07-01',
            'numbering' => Contract::NUMBERING_OURS,
            'our_number' => 'НАШ-9',
            'our_date' => '2026-07-02',
            'status' => Contract::STATUS_ACTIVE,
        ]));
        $this->assertSame(['НАШ-9', '02.07.2026'], $ourForm);
    }

    public function test_generated_contract_writes_registry_and_signed_file_is_not_rewritten(): void
    {
        Storage::fake('local');
        Storage::fake('tenant_local');
        $admin = $this->createAdminUser();
        [$clientId, $ownCompanyId, $carrierId] = $this->seedParties();

        $contract = Contract::query()->create([
            'contractor_id' => $clientId,
            'own_company_id' => $ownCompanyId,
            'party' => Contract::PARTY_CUSTOMER,
            'kind' => Contract::KIND_FRAMEWORK,
            'number' => 'Д-55',
            'contract_date' => '2026-08-01',
            'numbering' => Contract::NUMBERING_COUNTERPARTY,
            'status' => Contract::STATUS_ACTIVE,
            'is_default' => true,
        ]);

        $orderId = $this->insertOrderRow([
            'order_number' => 'ORD-REG-1',
            'company_code' => 'TST',
            'manager_id' => $admin->id,
            'order_date' => '2026-04-04',
            'status' => 'new',
            'customer_id' => $clientId,
            'own_company_id' => $ownCompanyId,
            'carrier_id' => $carrierId,
            'customer_contract_id' => $contract->id,
            'tenant_id' => TenantContext::id(),
        ]);

        $docx = $this->makeDocxPath([
            'word/document.xml' => '<w:document><w:body><w:p><w:r><w:t>${osnovanie} ${nomer_dogovora} ${nomer_zayavki}</w:t></w:r></w:p></w:body></w:document>',
        ]);
        Storage::disk('local')->put('print-form-templates/contract.docx', file_get_contents($docx));

        $templateId = DB::table('print_form_templates')->insertGetId([
            'code' => 'contract_basis',
            'name' => 'Договор',
            'entity_type' => 'order',
            'document_type' => 'contract',
            'document_group' => 'contractual',
            'party' => 'customer',
            'source_type' => 'external_docx',
            'is_default' => false,
            'vue_component' => 'ExternalDocxTemplate',
            'requires_internal_signature' => false,
            'requires_counterparty_signature' => false,
            'is_active' => true,
            'version' => 1,
            'file_disk' => 'local',
            'file_path' => 'print-form-templates/contract.docx',
            'original_filename' => 'contract.docx',
            'settings' => json_encode(['variables' => ['osnovanie', 'nomer_dogovora', 'nomer_zayavki']], JSON_THROW_ON_ERROR),
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
            'tenant_id' => TenantContext::id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('orders.documents.from-template', $orderId), [
            'print_form_template_id' => $templateId,
            'print_party' => 'customer',
        ])->assertRedirect();

        $document = OrderDocument::query()->where('order_id', $orderId)->first();
        $this->assertNotNull($document);
        $this->assertSame('Д-55', $document->number);
        $this->assertSame('2026-08-01', optional($document->document_date)?->toDateString());
        $this->assertSame('Договор № Д-55 от 01.08.2026', data_get($document->snapshot_payload, 'basis'));

        $storage = app(DocumentStorageService::class);
        $driver = (string) data_get($document->metadata, 'storage_driver');
        $original = $storage->get((string) $document->file_path, $driver);
        $this->assertNotSame('', $original);
        $printed = $this->docxText($original);
        $this->assertStringContainsString('Договор № Д-55 от 01.08.2026', $printed);
        $this->assertStringContainsString('Д-55', $printed);
        $this->assertStringContainsString('ORD-REG-1', $printed);
        $this->assertStringNotContainsString('Договор № ORD-REG-1', $printed);

        $contract->forceFill(['number' => 'Д-99', 'previous_number' => 'Д-55', 'number_changed_at' => now()])->save();

        $document->forceFill([
            'workflow_status' => OrderDocumentWorkflowStatus::APPROVED,
            'status' => 'signed',
        ])->save();

        $this->actingAs($admin)->post(route('orders.documents.regenerate-draft', [$orderId, $document->id]))
            ->assertStatus(422);

        $document->refresh();
        $this->assertSame($original, $storage->get((string) $document->file_path, $driver));
        $this->assertSame('Д-55', $document->number);
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    private function seedParties(): array
    {
        $tenantId = TenantContext::id();
        $clientId = DB::table('contractors')->insertGetId([
            'tenant_id' => $tenantId,
            'type' => 'customer',
            'name' => 'ООО Клиент договор',
            'inn' => '1234567891',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $ownCompanyId = DB::table('contractors')->insertGetId([
            'tenant_id' => $tenantId,
            'type' => 'both',
            'name' => 'ООО Наша договор',
            'inn' => '9876543211',
            'is_active' => true,
            'is_own_company' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $carrierId = DB::table('contractors')->insertGetId([
            'tenant_id' => $tenantId,
            'type' => 'carrier',
            'name' => 'ООО Перевозчик 1',
            'inn' => '5555555551',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $secondCarrierId = DB::table('contractors')->insertGetId([
            'tenant_id' => $tenantId,
            'type' => 'carrier',
            'name' => 'ООО Перевозчик 2',
            'inn' => '5555555552',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$clientId, $ownCompanyId, $carrierId, $secondCarrierId];
    }

    private function createAdminUser(): User
    {
        $tenantId = TenantContext::id();
        $roleId = DB::table('roles')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'admin',
            'display_name' => 'Admin',
            'visibility_areas' => json_encode(['orders', 'dashboard', 'settings', 'contractors']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create([
            'has_signing_authority' => true,
            'tenant_id' => $tenantId,
        ]);
        DB::table('users')->where('id', $user->id)->update(['role_id' => $roleId, 'tenant_id' => $tenantId]);
        $user->role_id = $roleId;
        $user->tenant_id = $tenantId;

        return $user;
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function makeDocxPath(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        return $path;
    }

    private function docxText(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'out');
        file_put_contents($path, $contents);
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        return strip_tags($xml);
    }
}
