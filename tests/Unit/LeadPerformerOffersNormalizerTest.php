<?php

namespace Tests\Unit;

use App\Support\LeadPerformerPayloadNormalizer;
use InvalidArgumentException;
use Tests\PureUnitTestCase;

class LeadPerformerOffersNormalizerTest extends PureUnitTestCase
{
    public function test_migrates_estimated_cost_to_single_offer(): void
    {
        $row = LeadPerformerPayloadNormalizer::normalizeOne([
            'stage' => 'leg_1',
            'estimated_cost' => 120000,
            'currency' => 'RUB',
            'payment_form' => 'no_vat',
            'contractor_id' => 5,
        ]);

        $this->assertCount(1, $row['offers']);
        $this->assertTrue($row['offers'][0]['selected']);
        $this->assertSame(120000.0, $row['offers'][0]['amount']);
        $this->assertSame('migrated', $row['offers'][0]['source']);
        $this->assertSame(120000.0, $row['estimated_cost']);
    }

    public function test_single_offer_is_auto_selected_when_flag_missing(): void
    {
        $row = LeadPerformerPayloadNormalizer::normalizeOne([
            'stage' => 'leg_1',
            'offers' => [
                [
                    'id' => 'lo_only',
                    'amount' => 50000,
                    'currency' => 'RUB',
                    'exchange_rate' => 1,
                ],
            ],
        ]);

        $this->assertTrue($row['offers'][0]['selected']);
        $this->assertSame(50000.0, $row['estimated_cost']);
    }

    public function test_assert_convertible_throws_when_two_offers_without_selected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LeadPerformerPayloadNormalizer::assertConvertible([
            [
                'stage' => 'leg_1',
                'offers' => [
                    ['id' => 'a', 'amount' => 100, 'currency' => 'RUB', 'exchange_rate' => 1, 'selected' => false],
                    ['id' => 'b', 'amount' => 200, 'currency' => 'RUB', 'exchange_rate' => 1, 'selected' => false],
                ],
            ],
        ]);
    }

    public function test_selected_cost_rollup_rub_math(): void
    {
        $rollup = LeadPerformerPayloadNormalizer::selectedCostRollup([
            [
                'stage' => 'leg_1',
                'offers' => [
                    [
                        'id' => 'usd',
                        'amount' => 100,
                        'currency' => 'USD',
                        'exchange_rate' => 90,
                        'selected' => true,
                    ],
                ],
            ],
            [
                'stage' => 'leg_2',
                'offers' => [
                    [
                        'id' => 'rub',
                        'amount' => 50,
                        'currency' => 'RUB',
                        'exchange_rate' => 1,
                        'selected' => true,
                    ],
                ],
            ],
        ]);

        $this->assertSame(9050.0, $rollup['amount_rub']);
        $this->assertSame(['USD' => 100.0, 'RUB' => 50.0], $rollup['by_currency']);
        $this->assertSame(['USD' => 90.0], $rollup['rates']);
    }

    public function test_price_by_currency_applies_margin(): void
    {
        $priced = LeadPerformerPayloadNormalizer::priceByCurrency(['RUB' => 100.0, 'USD' => 200.0], 10.0);

        $this->assertSame(110.0, $priced['RUB']);
        $this->assertSame(220.0, $priced['USD']);
    }

    public function test_customer_rate_from_desired_margin_uses_true_margin(): void
    {
        $this->assertSame(2000.0, LeadPerformerPayloadNormalizer::customerRateFromDesiredMargin(1700.0, 15.0));
        $this->assertNull(LeadPerformerPayloadNormalizer::customerRateFromDesiredMargin(100.0, 100.0));
    }
}
