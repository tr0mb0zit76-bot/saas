<?php

namespace Tests\Unit;

use App\Services\Pdf\PrintFormOverlayPdfStampService;
use PHPUnit\Framework\TestCase;
use setasign\Fpdi\Tcpdf\Fpdi;

class PrintFormOverlayPdfStampServiceTest extends TestCase
{
    public function test_fpdi_can_embed_png_onto_pdf_bytes(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $this->assertNotFalse($png);

        $tmpDir = sys_get_temp_dir().'/crm-overlay-stamp-'.bin2hex(random_bytes(4));
        mkdir($tmpDir);
        $sigPath = $tmpDir.'/sig.png';
        file_put_contents($sigPath, $png);

        $blank = new Fpdi;
        $blank->AddPage('P', [210, 297]);
        $blankPdf = $blank->Output('', 'S');

        $pdf = new Fpdi;
        $pdf->AddPage('P', [210, 297]);
        $pdf->Image($sigPath, 150, 250, 42, 18, 'PNG');
        $out = $pdf->Output('', 'S');

        $this->assertStringStartsWith('%PDF', $out);
        $this->assertGreaterThan(strlen($blankPdf), strlen($out));
        $this->assertTrue(
            str_contains($out, '/XObject') || str_contains($out, 'Image'),
            'stamped PDF should reference an image XObject'
        );

        @unlink($sigPath);
        @rmdir($tmpDir);
    }

    public function test_overlay_stamp_service_uses_page_one_bottom_anchors(): void
    {
        $path = dirname(__DIR__, 2).'/app/Services/Pdf/PrintFormOverlayPdfStampService.php';
        $contents = (string) file_get_contents($path);
        $this->assertStringContainsString('SIGNATURE_ANCHOR_Y_PX = 945', $contents);
        $this->assertStringContainsString('STAMP_ANCHOR_Y_PX = 907', $contents);
        $this->assertStringContainsString('placeOverlay', $contents);
    }

    public function test_draft_response_builder_stamps_overlay_template(): void
    {
        $path = dirname(__DIR__, 2).'/app/Services/PrintFormDraftResponseBuilder.php';
        $contents = (string) file_get_contents($path);
        $this->assertStringContainsString('PrintFormOverlayPdfStampService', $contents);
        $this->assertStringContainsString('overlayPdfStampService->stamp', $contents);
    }

    public function test_settings_generate_order_draft_matches_v5_overlay_generate(): void
    {
        $path = dirname(__DIR__, 2).'/app/Http/Controllers/SettingsTemplateController.php';
        $contents = (string) file_get_contents($path);
        // v5: generate with overlays (default VML patch) → fromGeneratedFile (no PDF burn arg).
        $this->assertStringContainsString('fromGeneratedFile($request, $generatedFile)', $contents);
        $this->assertStringNotContainsString('fromGeneratedFile($request, $generatedFile, $overlayTemplate)', $contents);
        $this->assertStringNotContainsString('applyVmlOverlayPatch: ! $isBrowserPreview', $contents);
        $this->assertStringContainsString('OrderPrintFormContext::forTemplatePreview', $contents);
        $this->assertStringContainsString('file_put_contents($absoluteFile', $contents);
    }
}
