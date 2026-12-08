<?php

namespace Tests\Unit;

use App\Support\PlanningWorkbook;
use Tests\TestCase;

class PlanningWorkbookHostScopeTest extends TestCase
{
    public function test_ua_host_scope_excludes_budgeting_drivers(): void
    {
        $sheets = PlanningWorkbook::sheets(
            canBudgeting: true,
            canManagementAccounting: true,
            activeKey: 'plan_fact',
            hostScope: PlanningWorkbook::HOST_UA,
        );

        $keys = collect($sheets)->pluck('key')->all();

        $this->assertContains('plan_fact', $keys);
        $this->assertContains('articles', $keys);
        $this->assertNotContains('cash_external', $keys);
        $this->assertNotContains('cash', $keys);
        $this->assertNotContains('drivers', $keys);
        $this->assertNotContains('opex', $keys);
        $this->assertNotContains('cvp', $keys);
        $this->assertNotContains('timeline', $keys);
    }

    public function test_budgeting_host_scope_keeps_drivers_and_external_plan_fact(): void
    {
        $sheets = PlanningWorkbook::sheets(
            canBudgeting: true,
            canManagementAccounting: true,
            activeKey: 'opex',
            hostScope: PlanningWorkbook::HOST_BUDGETING,
        );

        $keys = collect($sheets)->pluck('key')->all();

        $this->assertContains('drivers', $keys);
        $this->assertContains('opex', $keys);
        $this->assertContains('cvp', $keys);
        $this->assertContains('timeline', $keys);
        $this->assertNotContains('articles', $keys);
        $this->assertNotContains('cash', $keys);
        $this->assertContains('plan_fact_external', $keys);

        $external = collect($sheets)->firstWhere('key', 'plan_fact_external');
        $this->assertTrue((bool) ($external['external'] ?? false));
        $this->assertSame(PlanningWorkbook::HOST_UA, $external['host']);
    }
}
