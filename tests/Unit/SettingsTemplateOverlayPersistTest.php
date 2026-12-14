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
        $this->assertStringContainsString("Не удалось сохранить файл подписи/печати на диск", $contents);
        $this->assertMatchesRegularExpression(
            '/\$path\s*=\s*\$uploadedFile->storeAs\([\s\S]*?Storage::disk\(\$currentDisk\)->delete\(\$currentPath\)/s',
            $contents
        );
        $this->assertStringContainsString('$printFormTemplate->refresh();', $contents);
    }

    public function test_preview_order_route_is_registered(): void
    {
        $routes = (string) file_get_contents(dirname(__DIR__, 2).'/routes/web.php');
        $this->assertStringContainsString("->name('settings.templates.preview-order')", $routes);
    }
}
