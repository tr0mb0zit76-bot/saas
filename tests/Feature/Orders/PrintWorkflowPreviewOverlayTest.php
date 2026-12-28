<?php

namespace Tests\Feature\Orders;

use App\Http\Middleware\EnsureOnboardingComplete;
use App\Models\Order;
use App\Models\PrintFormTemplate;
use App\Models\User;
use App\Services\OrderPrintDocumentWorkflowService;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;
use ZipArchive;

class PrintWorkflowPreviewOverlayTest extends TestCase
{
    public function test_pdf_preview_keeps_overlays_inside_document_without_html_duplicates(): void
    {
        $this->withoutMiddleware(EnsureOnboardingComplete::class);
        Storage::fake('local');
        Storage::fake('tenant_local');
        $tenantId = TenantContext::id();

        $roleId = DB::table('roles')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'admin',
            'display_name' => 'Admin',
            'visibility_areas' => json_encode(['orders', 'dashboard', 'settings']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $admin = User::factory()->create(['tenant_id' => $tenantId]);
        $admin->forceFill(['role_id' => $roleId])->save();

        $order = Order::factory()->create(['manager_id' => $admin->id, 'tenant_id' => $tenantId]);

        $word = new PhpWord;
        $section = $word->addSection();
        $section->addText('${signature}');
        $section->addText('${stamp}');
        IOFactory::createWriter($word)->save(Storage::disk('local')->path('template.docx'));
        foreach (['signature', 'stamp'] as $name) {
            Storage::disk('local')->put($name.'.png', UploadedFile::fake()->image($name.'.png', 40, 40)->getContent());
        }

        $template = PrintFormTemplate::query()->create([
            'code' => 'overlay_preview',
            'name' => 'Заявка',
            'entity_type' => 'order',
            'document_type' => 'contract_request',
            'document_group' => 'contractual',
            'party' => 'customer',
            'source_type' => 'external_docx',
            'vue_component' => 'ExternalDocxTemplate',
            'requires_internal_signature' => true,
            'is_active' => true,
            'version' => 1,
            'file_disk' => 'local',
            'file_path' => 'template.docx',
            'original_filename' => 'template.docx',
            'settings' => [
                'variables' => ['signature', 'stamp'],
                'image_overlays' => [
                    'internal_signature' => ['placeholder' => 'signature', 'path' => 'signature.png', 'disk' => 'local'],
                    'internal_stamp' => ['placeholder' => 'stamp', 'path' => 'stamp.png', 'disk' => 'local'],
                ],
            ],
        ]);

        $workflow = app(OrderPrintDocumentWorkflowService::class);
        $document = $workflow->createFromTemplate($order, $template, $admin, null);

        $previews = [
            route('orders.documents.preview-draft', [$order, $document]),
            route('settings.templates.preview-order', ['printFormTemplate' => $template->id, 'order_id' => $order->id]),
        ];

        config(['document_preview.driver' => 'html', 'document_preview.gotenberg.url' => '']);
        foreach ($previews as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('readonlyOverlayDecorations', true)
                ->where('signatureOverlayImageUrl', fn (?string $url): bool => filled($url))
                ->where('stampOverlayImageUrl', fn (?string $url): bool => filled($url)));
        }

        config(['document_preview.driver' => 'gotenberg', 'document_preview.gotenberg.url' => 'http://gotenberg.test']);
        Http::fake(['gotenberg.test/*' => Http::response('%PDF-1.4 preview')]);
        foreach ($previews as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('readonlyOverlayDecorations', false)
                ->where('signatureOverlayImageUrl', null)
                ->where('stampOverlayImageUrl', null));
        }

        $this->actingAs($admin)
            ->get(route('orders.documents.download-draft', [$order, $document]).'?preview=1&preview_mode=browser')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $sent = Http::recorded()->first()[0]->data()[0]['contents'];
        $path = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($path, $sent);
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        unlink($path);

        $this->assertSame(2, substr_count($xml, '<v:imagedata'));
    }
}
