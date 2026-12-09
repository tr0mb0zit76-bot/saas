<?php

namespace Tests\Unit;

use App\Support\LeadPerformerPayloadNormalizer;
use Tests\PureUnitTestCase;

class LeadPerformerPayloadNormalizerTest extends PureUnitTestCase
{
    public function test_normalizes_currency_and_payment_form(): void
    {
        $row = LeadPerformerPayloadNormalizer::normalizeOne([
            'stage' => 'Плечо 2',
            'estimated_cost' => '1200.5',
            'currency' => 'cny',
            'payment_form' => 'no_vat',
            'contractor_id' => 15,
            'contractor_name' => 'Carrier CN',
        ], 1);

        $this->assertSame('leg_2', $row['stage']);
        $this->assertSame(1200.5, $row['estimated_cost']);
        $this->assertSame('CNY', $row['currency']);
        $this->assertSame('no_vat', $row['payment_form']);
        $this->assertSame(15, $row['contractor_id']);
    }

    public function test_defaults_missing_currency_to_rub(): void
    {
        $row = LeadPerformerPayloadNormalizer::normalizeOne([
            'stage' => 'leg_1',
            'estimated_cost' => 100,
        ]);

        $this->assertSame('RUB', $row['currency']);
        $this->assertNull($row['payment_form']);
    }

    public function test_cost_rollup_same_and_mixed_currencies(): void
    {
        $same = LeadPerformerPayloadNormalizer::costRollup([
            ['estimated_cost' => 100, 'currency' => 'USD'],
            ['estimated_cost' => 50, 'currency' => 'USD'],
        ]);

        $this->assertFalse($same['mixed']);
        $this->assertSame(150.0, $same['amount']);
        $this->assertSame('USD', $same['currency']);

        $mixed = LeadPerformerPayloadNormalizer::costRollup([
            ['estimated_cost' => 100, 'currency' => 'CNY'],
            ['estimated_cost' => 50, 'currency' => 'RUB'],
        ]);

        $this->assertTrue($mixed['mixed']);
        $this->assertNull($mixed['amount']);
        $this->assertSame(['CNY' => 100.0, 'RUB' => 50.0], $mixed['by_currency']);
    }
}
