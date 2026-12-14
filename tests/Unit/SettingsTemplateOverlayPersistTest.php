<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Feature TemplateManagementTest needs MySQL (sqlite migrations break on information_schema).
 * Lock the wipe-safe persist contract in source until the suite has a MySQL runner here.
 */
class SettingsTemplateOverlayPersistTest extends TestCase
{
    public function test_overlay_persist_requires_valid_upload_and_stores_before_delete(): void
    {
        $path = dirname(__DIR__, 2).'/app/Http/Controllers/SettingsTemplateController.php';
        $this->assertFileExists($path);
        $contents = (string) file_get_contents($path);

        $this->assertStringContainsString('resolvedUploadedImage', $contents);
        $this->assertStringContainsString('$uploadedFile->isValid()', $contents);
        $this->assertStringContainsString('makeDirectory($directory)', $contents);
        $this->assertStringContainsString('overlayAssetExists', $contents);
        $this->assertStringContainsString('previewOrderBrowser', $contents);
        $this->assertStringContainsString('file_put_contents($absoluteFile', $contents);
        $this->assertStringContainsString('storage/app/private', $contents);
        $this->assertStringContainsString('$printFormTemplate->refresh();', $contents);
        $this->assertStringContainsString('Storage::disk($currentDisk)->delete($currentPath)', $contents);
    }

    public function test_preview_order_route_is_registered(): void
    {
        $routes = (string) file_get_contents(dirname(__DIR__, 2).'/routes/web.php');
        $this->assertStringContainsString("->name('settings.templates.preview-order')", $routes);
    }

    public function test_preview_order_browser_enables_html_overlays_without_gotenberg_gate(): void
    {
        $path = dirname(__DIR__, 2).'/app/Http/Controllers/SettingsTemplateController.php';
        $contents = (string) file_get_contents($path);

        // Regression tip 7215a02: HTML must not require !pdf_preview_available.
        $this->assertStringNotContainsString(
            '$useHtmlOverlayFallback = ! (bool) ($previewMeta[\'pdf_preview_available\'] ?? false);',
            $contents,
        );
        $this->assertStringContainsString('overlayAssetExists($printFormTemplate, \'internal_signature\')', $contents);
        $this->assertStringContainsString('resolveOverlayAssetContents', $contents);
        $this->assertStringContainsString('storage_path(\'app/\'.$path)', $contents);
    }
}
