<?php

namespace Tests\Unit;

use App\Support\LeadToOrderFinanceMapper;
use Tests\PureUnitTestCase;

class LeadConversionPerLegCurrencyTest extends PureUnitTestCase
{
    public function test_contractors_costs_keep_per_leg_currency_and_payment_form(): void
    {
        $costs = LeadToOrderFinanceMapper::contractorsCosts(
            [
                [
                    'stage' => 'leg_1',
                    'offers' => [[
                        'selected' => true,
                        'amount' => 10000,
                        'currency' => 'CNY',
                        'payment_form' => 'cash',
                        'contractor_id' => 7,
                        'payment_schedule' => [],
                    ]],
                ],
                [
                    'stage' => 'leg_2',
                    'estimated_cost' => 50000,
                    'currency' => 'RUB',
                    'payment_form' => null,
                    'contractor_id' => null,
                ],
            ],
        );

        $this->assertCount(2, $costs);
        $this->assertSame('CNY', $costs[0]['currency']);
        $this->assertSame('cash', $costs[0]['payment_form']);
        $this->assertSame(7, $costs[0]['contractor_id']);
        $this->assertSame('RUB', $costs[1]['currency']);
        $this->assertNull($costs[1]['payment_form']);
    }
}
