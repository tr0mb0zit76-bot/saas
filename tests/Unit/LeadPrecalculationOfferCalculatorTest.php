<?php

namespace Tests\Unit;

use App\Support\LeadPrecalculationOfferCalculator;
use Tests\PureUnitTestCase;

class LeadPrecalculationOfferCalculatorTest extends PureUnitTestCase
{
    public function test_breakdown_totals_by_currency(): void
    {
        $result = LeadPrecalculationOfferCalculator::compute(
            ['mode' => 'breakdown', 'currency' => 'RUB', 'exchange_rates' => []],
            [
                ['amount' => 10000, 'currency' => 'CNY', 'kind' => 'logistics'],
                ['amount' => 50000, 'currency' => 'RUB', 'kind' => 'logistics'],
                ['amount' => 1000, 'currency' => 'RUB', 'kind' => 'other'],
            ],
        );

        $this->assertSame('breakdown', $result['mode']);
        $this->assertSame(['CNY' => 10000.0, 'RUB' => 51000.0], $result['totals_by_currency']);
        $this->assertSame(['CNY' => 10000.0, 'RUB' => 50000.0], $result['logistics_by_currency']);
        $this->assertNull($result['single_total']);
    }

    public function test_single_mode_converts_via_rate_to_rub(): void
    {
        $result = LeadPrecalculationOfferCalculator::compute(
            [
                'mode' => 'single',
                'currency' => 'RUB',
                'exchange_rates' => ['CNY' => 12],
            ],
            [
                ['amount' => 1000, 'currency' => 'CNY', 'kind' => 'logistics', 'exchange_rate' => 12],
                ['amount' => 2000, 'currency' => 'RUB', 'kind' => 'logistics'],
            ],
        );

        $this->assertSame(14000.0, $result['single_total']);
        $this->assertSame(14000.0, $result['logistics_single_total']);
        $this->assertSame([], $result['warnings']);
    }

    public function test_single_mode_warns_without_rate(): void
    {
        $result = LeadPrecalculationOfferCalculator::compute(
            ['mode' => 'single', 'currency' => 'RUB', 'exchange_rates' => []],
            [
                ['amount' => 1000, 'currency' => 'USD', 'kind' => 'logistics'],
            ],
        );

        $this->assertNull($result['single_total']);
        $this->assertNotEmpty($result['warnings']);
    }
}
