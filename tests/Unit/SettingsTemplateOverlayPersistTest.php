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
        $this->assertStringContainsString("storeAs('print-form-template-assets/'", $contents);
        $this->assertMatchesRegularExpression(
            '/\$path\s*=\s*\$uploadedFile->storeAs\([\s\S]*?if\s*\(\s*!\s*is_string\(\$path\)[\s\S]*?Storage::disk\(\$currentDisk\)->delete\(\$currentPath\)/s',
            $contents
        );
        $this->assertStringContainsString('$printFormTemplate->refresh();', $contents);
    }
}
