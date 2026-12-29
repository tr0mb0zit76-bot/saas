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
    public function test_html_overlay_is_shown_only_for_images_missing_from_pdf_preview(): void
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
        Storage::disk('local')->put('signature.png', UploadedFile::fake()->image('signature.png', 80, 40)->getContent());
        Storage::disk('local')->put('stamp.png', UploadedFile::fake()->image('stamp.png', 40, 40)->getContent());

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

        // Кэш без отметки о вшитых картинках пересобирается.
        $document->refresh();
        $metadata = $document->metadata;
        unset($metadata['preview_pdf_embedded_overlays']);
        $document->update(['metadata' => $metadata]);
        $this->actingAs($admin)->get($previews[0])->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('readonlyOverlayDecorations', false));
        $this->assertSame(['internal_signature', 'internal_stamp'], $document->refresh()->metadata['preview_pdf_embedded_overlays']);

        // В шаблоне нет плейсхолдера печати: HTML-слой остаётся только для неё.
        $word = new PhpWord;
        $word->addSection()->addText('${signature}');
        IOFactory::createWriter($word)->save(Storage::disk('local')->path('template.docx'));
        $template->forceFill(['updated_at' => now()->addMinute()])->save();

        foreach ($previews as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('readonlyOverlayDecorations', true)
                ->where('signatureOverlayImageUrl', null)
                ->where('stampOverlayImageUrl', fn (?string $url): bool => filled($url)));
        }
    }
}
