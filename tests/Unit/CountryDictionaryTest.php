<?php

namespace Tests\Unit;

use App\Support\CountryDictionary;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CountryDictionaryTest extends TestCase
{
    #[Test]
    public function it_lists_russian_country_names_with_russia_first(): void
    {
        $options = CountryDictionary::options();

        $this->assertSame('RU', $options[0]['value']);
        $this->assertSame('Россия', $options[0]['label']);
        $this->assertGreaterThan(200, count($options));

        $byCode = collect($options)->keyBy('value');
        $this->assertSame('Казахстан', $byCode['KZ']['label']);
        $this->assertSame('Китай', $byCode['CN']['label']);
        $this->assertFalse($byCode->has('EU'));
        $this->assertFalse($byCode->has('SU'));
        $this->assertFalse($byCode->has('DD'));
        $this->assertSame(count($options), count(array_unique(array_column($options, 'value'))));
        $this->assertSame(count($options), count(array_unique(array_column($options, 'label'))));
    }
}
