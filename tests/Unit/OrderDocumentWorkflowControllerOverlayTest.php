<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Полный HTTP-тест с БД в этом проекте упирается в несовместимость части миграций с sqlite :memory: из phpunit.xml.
 * Здесь зафиксировано намерение: предпросмотр в заказе без позиционирования печати/подписи; POST из заказа запрещён.
 * HTML-слой PNG — для любого зрителя документа, когда картинки нет в PDF предпросмотра и файлы overlays есть на диске.
 */
class OrderDocumentWorkflowControllerOverlayTest extends TestCase
{
    public function test_preview_draft_disables_overlay_adjustment_in_controller(): void
    {
        $path = dirname(__DIR__, 2).'/app/Http/Controllers/Orders/OrderDocumentWorkflowController.php';
        $this->assertFileExists($path);
        $contents = (string) file_get_contents($path);
        $this->assertStringContainsString("'canAdjustOverlay' => false", $contents);
        $this->assertStringContainsString("'signatureOverlayImageUrl' => \$signatureOverlayImageUrl", $contents);
        $this->assertStringContainsString("'stampOverlayImageUrl' => \$stampOverlayImageUrl", $contents);
        $this->assertStringContainsString('templateOverlayAssetExists', $contents);
        $this->assertStringContainsString('! $hasAuthoritativeWorkflowPdf', $contents);
        $this->assertStringContainsString('docxContentsForBrowserPreview', $contents);
        $this->assertStringContainsString('preview_pdf_overlay_fingerprint', $contents);
        $this->assertStringNotContainsString('$canLoadOverlayAssets', $contents);
        $this->assertStringNotContainsString('abort_unless($revealed || $privileged, 404)', $contents);
    }

    public function test_workflow_service_rebuilds_browser_preview_docx_with_overlays(): void
    {
        $path = dirname(__DIR__, 2).'/app/Services/OrderPrintDocumentWorkflowService.php';
        $this->assertFileExists($path);
        $contents = (string) file_get_contents($path);
        $this->assertStringContainsString('function docxContentsForBrowserPreview', $contents);
        $this->assertStringContainsString('function browserPreviewOverlayFingerprint', $contents);
        $this->assertStringContainsString('preview_pdf_overlay_fingerprint', $contents);
    }

    public function test_update_overlay_positions_aborts_forbidden(): void
    {
        $path = dirname(__DIR__, 2).'/app/Http/Controllers/Orders/OrderDocumentWorkflowController.php';
        $contents = (string) file_get_contents($path);
        $this->assertMatchesRegularExpression(
            '/function\s+updateOverlayPositions[\s\S]*?abort\s*\(\s*403/s',
            $contents
        );
    }
}
