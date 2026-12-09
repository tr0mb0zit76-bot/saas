<?php

namespace Tests\Unit;

use App\Support\RoleAccess;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RoleAccessExecutiveAssistantTest extends TestCase
{
    #[Test]
    public function test_visibility_catalog_includes_executive_assistant_and_disposition(): void
    {
        $keys = RoleAccess::visibilityAreaKeys();

        $this->assertContains('executive_assistant', $keys);
        $this->assertContains('disposition', $keys);
        $this->assertContains('pipeline', $keys);
        $this->assertContains('company_planning', $keys);
        $this->assertContains('sales_assistant_book_analytics', $keys);
    }

    #[Test]
    public function test_parent_only_executive_assistant_expands_to_components(): void
    {
        $expanded = RoleAccess::expandLegacyExecutiveAssistantVisibilityAreas(['executive_assistant']);

        foreach (RoleAccess::executiveAssistantComponentKeys() as $key) {
            $this->assertContains($key, $expanded);
        }
    }

    #[Test]
    public function test_parent_with_explicit_child_does_not_auto_expand_siblings(): void
    {
        $expanded = RoleAccess::expandLegacyExecutiveAssistantVisibilityAreas([
            'executive_assistant',
            'pipeline',
        ]);

        $this->assertContains('pipeline', $expanded);
        $this->assertNotContains('disposition', $expanded);
        $this->assertNotContains('company_planning', $expanded);
    }

    #[Test]
    public function test_orders_still_implies_pipeline_and_disposition(): void
    {
        $expanded = RoleAccess::expandLegacyOrdersPlanningVisibilityAreas(['orders']);

        $this->assertContains('pipeline', $expanded);
        $this->assertContains('disposition', $expanded);
    }

    #[Test]
    public function test_sales_assistant_components_no_longer_include_book_analytics(): void
    {
        $this->assertNotContains(
            'sales_assistant_book_analytics',
            RoleAccess::salesAssistantComponentKeys(),
        );
        $this->assertContains(
            'sales_assistant_book_analytics',
            RoleAccess::executiveAssistantComponentKeys(),
        );
    }

    #[Test]
    public function test_has_executive_assistant_submodule_via_parent_only(): void
    {
        $areas = ['executive_assistant'];

        $this->assertTrue(RoleAccess::hasExecutiveAssistantSubmoduleAccess($areas, 'pipeline'));
        $this->assertTrue(RoleAccess::hasVisibilityArea($areas, 'pipeline'));
        $this->assertTrue(RoleAccess::hasVisibilityArea($areas, 'executive_assistant'));
    }
}
