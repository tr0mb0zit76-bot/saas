<?php

namespace Tests\Feature\Contractors;

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class ContractorPrintFormTemplateUploadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $tenant = TenantContext::get();
        if ($tenant instanceof Tenant) {
            $settings = is_array($tenant->settings) ? $tenant->settings : [];
            data_set($settings, 'onboarding.completed_at', now()->toIso8601String());
            $tenant->forceFill(['settings' => $settings])->save();
            TenantContext::set($tenant->fresh());
        }
    }

    public function test_admin_can_upload_external_docx_from_contractor_card(): void
    {
        Storage::fake('local');

        $admin = $this->adminUser();
        $contractorId = $this->insertContractor('ООО Форма с карточки');
        $ownCompanyId = $this->insertContractor('ООО Наша компания', true);

        $response = $this->actingAs($admin)->post(route('contractors.print-form.templates.store', $contractorId), [
            'name' => 'Заявка перевозчика контрагента',
            'party' => 'carrier',
            'own_company_id' => $ownCompanyId,
            'transport_scope' => 'domestic',
            'contractor_id' => 999999,
            'source_type' => 'system',
            'source_file' => $this->makeDocxUpload('carrier-card.docx', [
                'word/document.xml' => '<w:document><w:body><w:p><w:r><w:t>${order.number}</w:t></w:r></w:p></w:body></w:document>',
            ]),
        ]);

        $response->assertRedirect(route('contractors.show', [
            'contractor' => $contractorId,
            'tab' => 'cooperation',
            'print_party' => 'carrier',
        ]));

        $this->assertDatabaseHas('print_form_templates', [
            'name' => 'Заявка перевозчика контрагента',
            'source_type' => 'external_docx',
            'contractor_id' => $contractorId,
            'party' => 'carrier',
            'own_company_id' => $ownCompanyId,
            'transport_scope' => 'domestic',
            'entity_type' => 'order',
            'original_filename' => 'carrier-card.docx',
            'is_active' => true,
        ]);

        $template = DB::table('print_form_templates')->where('contractor_id', $contractorId)->first();
        $this->assertNotNull($template);
        $this->assertNotEmpty($template->file_path);
        Storage::disk('local')->assertExists($template->file_path);

        $this->actingAs($admin)
            ->get(route('contractors.show', ['contractor' => $contractorId, 'tab' => 'cooperation']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contractors/Index')
                ->where('selectedContractor.print_form_editor.external_templates.0.name', 'Заявка перевозчика контрагента')
                ->where('selectedContractor.print_form_editor.external_templates.0.party', 'carrier')
                ->where('selectedContractor.print_form_profile.mode', 'contractor_external'));

        $this->actingAs($admin)
            ->get(route('settings.templates.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Templates')
                ->where('templates', fn ($templates): bool => collect($templates)->contains(
                    fn ($template): bool => ($template['contractor_id'] ?? null) === $contractorId
                        && ($template['contractor_name'] ?? null) === 'ООО Форма с карточки'
                        && ($template['source_type'] ?? null) === 'external_docx'
                )));
    }

    public function test_contractor_card_exposes_empty_external_template_list(): void
    {
        $admin = $this->adminUser();
        $contractorId = $this->insertContractor('ООО Без формы');

        $this->actingAs($admin)
            ->get(route('contractors.show', ['contractor' => $contractorId, 'tab' => 'cooperation']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contractors/Index')
                ->where('selectedContractor.print_form_editor.external_templates', [])
                ->where('selectedContractor.print_form_editor.can_upload_template', true));
    }

    public function test_system_template_store_keeps_contractor_empty(): void
    {
        $admin = $this->adminUser();
        $contractorId = $this->insertContractor('ООО Не владелец');

        $this->actingAs($admin)->post(route('settings.templates.store'), [
            'code' => 'system_without_owner',
            'name' => 'Системная заявка',
            'entity_type' => 'order',
            'document_type' => 'contract_request',
            'document_group' => 'contractual',
            'party' => 'internal',
            'source_type' => 'system',
            'contractor_id' => $contractorId,
            'is_default' => false,
            'is_active' => true,
        ])->assertRedirect();

        $templateId = (int) DB::table('print_form_templates')->where('code', 'system_without_owner')->value('id');
        $this->assertGreaterThan(0, $templateId);

        $this->assertDatabaseHas('print_form_templates', [
            'id' => $templateId,
            'code' => 'system_without_owner',
            'source_type' => 'system',
            'contractor_id' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('settings.templates.index', ['edit' => $templateId]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Templates')
                ->where('templates', fn ($templates): bool => collect($templates)->contains(
                    fn ($template): bool => ($template['code'] ?? null) === 'system_without_owner'
                        && ($template['source_type'] ?? null) === 'system'
                        && ($template['contractor_id'] ?? null) === null
                )));
    }

    public function test_upload_requires_docx_file(): void
    {
        $admin = $this->adminUser();
        $contractorId = $this->insertContractor('ООО Без файла');

        $this->actingAs($admin)
            ->from(route('contractors.show', $contractorId))
            ->post(route('contractors.print-form.templates.store', $contractorId), [
                'name' => 'Без файла',
                'party' => 'customer',
            ])
            ->assertRedirect(route('contractors.show', $contractorId))
            ->assertSessionHasErrors('source_file');

        $this->assertDatabaseMissing('print_form_templates', [
            'contractor_id' => $contractorId,
        ]);
    }

    public function test_manager_without_settings_cannot_upload_from_card(): void
    {
        Storage::fake('local');

        $roleId = (int) DB::table('roles')->insertGetId([
            'tenant_id' => TenantContext::id(),
            'name' => 'manager',
            'display_name' => 'Менеджер',
            'visibility_areas' => json_encode(['contractors']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $manager = User::factory()->create(['role_id' => $roleId]);
        $contractorId = $this->insertContractor('ООО Закрытая загрузка');

        $this->actingAs($manager)
            ->post(route('contractors.print-form.templates.store', $contractorId), [
                'name' => 'Чужая форма',
                'party' => 'customer',
                'source_file' => $this->makeDocxUpload('denied.docx', [
                    'word/document.xml' => '<w:document><w:body><w:p><w:r><w:t>Hi</w:t></w:r></w:p></w:body></w:document>',
                ]),
            ])
            ->assertForbidden();
    }

    private function adminUser(): User
    {
        $roleId = (int) DB::table('roles')->insertGetId([
            'tenant_id' => TenantContext::id(),
            'name' => 'admin',
            'display_name' => 'Администратор',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::factory()->create(['role_id' => $roleId]);
    }

    private function insertContractor(string $name, bool $ownCompany = false): int
    {
        $row = [
            'tenant_id' => TenantContext::id(),
            'name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($ownCompany) {
            $row['is_own_company'] = true;
        }

        return (int) DB::table('contractors')->insertGetId($row);
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function makeDocxUpload(string $name, array $entries): UploadedFile
    {
        $directory = storage_path('framework/testing/disks/local');

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $path = $directory.'/'.uniqid('docx-', true).'.docx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($entries as $entryName => $contents) {
            $zip->addFromString($entryName, $contents);
        }

        $zip->close();

        return new UploadedFile(
            $path,
            $name,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );
    }
}
