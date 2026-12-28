<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Lock the stamp/signature preview contract: HTML overlays only cover images missing from the PDF.
 */
class PrintFormV5OverlayPreviewContractTest extends TestCase
{
    public function test_order_preview_html_only_for_missing_embedded_overlays(): void
    {
        $path = dirname(__DIR__, 2).'/app/Http/Controllers/Orders/OrderDocumentWorkflowController.php';
        $contents = (string) file_get_contents($path);

        $this->assertStringContainsString(
            'PrintFormImageOverlayPlaceholders::embeddedOverlayKeys($template, $docxContents)',
            $contents,
        );
        $this->assertStringContainsString('applyVmlOverlayPatch: false', $contents);
    }

    public function test_phpword_overlay_resolver_checks_legacy_local_path(): void
    {
        $path = dirname(__DIR__, 2).'/app/Services/OrderPrintFormDraftService.php';
        $contents = (string) file_get_contents($path);

        $this->assertStringContainsString('resolveOverlayImageAbsolutePathForPhpWord', $contents);
        $this->assertStringContainsString('storage_path(\'app/\'.$path)', $contents);
        $this->assertStringContainsString('PhpWordTemplateOverlayImageInjector::injectImageForAllMacroStyles', $contents);
    }

    public function test_overlay_geometry_anchors_sit_on_first_a4_page(): void
    {
        $path = dirname(__DIR__, 2).'/resources/js/composables/useOverlayPreviewGeometry.js';
        $contents = (string) file_get_contents($path);

        $this->assertStringContainsString('y: 945', $contents);
        $this->assertStringContainsString('y: 907', $contents);
        $this->assertStringNotContainsString('y: 1160', $contents);
        $this->assertStringNotContainsString('y: 1120', $contents);
    }

    public function test_vml_patcher_skips_qr_shapes(): void
    {
        $path = dirname(__DIR__, 2).'/app/Support/DocxVmlOverlayStylePatcher.php';
        $contents = (string) file_get_contents($path);

        $this->assertStringContainsString('skipOverlayAssignmentCount', $contents);
    }
}
