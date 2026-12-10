<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Validator;
use Tests\PureUnitTestCase;

class RussianValidationMessagesTest extends PureUnitTestCase
{
    public function test_source_file_file_rule_message_is_russian_when_locale_is_ru(): void
    {
        $this->app->setLocale('ru');

        $validator = Validator::make(
            ['source_file' => 'not-a-file'],
            ['source_file' => 'file'],
        );

        $message = $validator->errors()->first('source_file');

        $this->assertNotSame('', $message);
        $this->assertStringNotContainsString('must be a file', $message);
        $this->assertStringNotContainsString('The source file field', $message);
        $this->assertStringContainsString('исходный файл', $message);
        $this->assertStringContainsString('файл', mb_strtolower($message));
    }

    public function test_source_file_file_rule_message_stays_english_when_locale_is_en(): void
    {
        $this->app->setLocale('en');

        $validator = Validator::make(
            ['source_file' => 'not-a-file'],
            ['source_file' => 'file'],
        );

        $this->assertSame(
            'The source file field must be a file.',
            $validator->errors()->first('source_file'),
        );
    }

    public function test_russian_validation_catalog_covers_core_file_rules(): void
    {
        $catalog = require lang_path('ru/validation.php');

        $this->assertIsArray($catalog);
        $this->assertArrayHasKey('file', $catalog);
        $this->assertArrayHasKey('required', $catalog);
        $this->assertArrayHasKey('mimes', $catalog);
        $this->assertArrayHasKey('extensions', $catalog);
        $this->assertArrayHasKey('attributes', $catalog);
        $this->assertSame('исходный файл', $catalog['attributes']['source_file']);
        $this->assertDoesNotMatchRegularExpression('/The :attribute field/', (string) $catalog['file']);
    }
}
