<?php

namespace Tests\Unit\Support;

use App\Models\SalaryCoefficient;
use App\Services\KpiConfigurationService;
use App\Services\OrderCompensationService;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

class DefaultManagerMarginShareTest extends TestCase
{
    #[Test]
    public function default_setting_preserves_historical_half_share(): void
    {
        $service = app(KpiConfigurationService::class);

        $this->assertSame(50.0, $service->getDefaultManagerMarginSharePercent());
        $this->assertSame(250.0, $service->defaultSalaryFromMargin(500.0));
    }

    #[Test]
    public function configured_share_is_used_when_salary_coefficients_missing(): void
    {
        if (! Schema::hasTable('kpi_settings')) {
            $this->markTestSkipped('kpi_settings table is not available.');
        }

        app(KpiConfigurationService::class)->saveDefaultManagerMarginSharePercent(40);

        $this->assertDatabaseHas('kpi_settings', [
            'key' => 'default_manager_margin_share_percent',
            'value' => '40.00',
        ]);

        $compensation = app(OrderCompensationService::class);
        $method = new ReflectionMethod(OrderCompensationService::class, 'resolveSalaryAccrued');
        $method->setAccessible(true);

        $amount = $method->invoke($compensation, 1000.0, null);
        $this->assertSame(400.0, $amount);

        $emptyCoefficient = new SalaryCoefficient([
            'base_salary' => 0,
            'bonus_percent' => 0,
        ]);
        $amountFromEmpty = $method->invoke($compensation, 1000.0, $emptyCoefficient);
        $this->assertSame(400.0, $amountFromEmpty);
    }
}
