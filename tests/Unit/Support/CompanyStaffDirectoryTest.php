<?php

namespace Tests\Unit\Support;

use App\Models\User;
use App\Support\CompanyStaffDirectory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CompanyStaffDirectoryTest extends TestCase
{
    public function test_options_exclude_external_counterparty_users(): void
    {
        if (! Schema::hasColumn('users', 'is_external')) {
            $this->markTestSkipped('users.is_external migration is not applied.');
        }

        $staffRoleId = (int) DB::table('roles')->insertGetId([
            'name' => 'manager',
            'display_name' => 'Менеджер',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $externalRoleId = (int) DB::table('roles')->insertGetId([
            'name' => 'counterparty_carrier',
            'display_name' => 'Перевозчик Traklo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $staff = User::factory()->create([
            'role_id' => $staffRoleId,
            'name' => 'Staff Manager',
            'is_active' => true,
            'is_external' => false,
        ]);
        $inactiveStaff = User::factory()->create([
            'role_id' => $staffRoleId,
            'name' => 'Inactive Staff',
            'is_active' => false,
            'is_external' => false,
        ]);
        $external = User::factory()->create([
            'role_id' => $externalRoleId,
            'name' => 'External Carrier Contact',
            'is_active' => true,
            'is_external' => true,
            'external_party' => 'carrier',
        ]);

        $activeIds = collect(CompanyStaffDirectory::idNameOptions())->pluck('id')->all();
        $this->assertContains((int) $staff->id, $activeIds);
        $this->assertNotContains((int) $inactiveStaff->id, $activeIds);
        $this->assertNotContains((int) $external->id, $activeIds);

        $withRoleIds = collect(CompanyStaffDirectory::optionsWithRole())->pluck('id')->all();
        $this->assertContains((int) $staff->id, $withRoleIds);
        $this->assertNotContains((int) $external->id, $withRoleIds);

        $allStaffIds = CompanyStaffDirectory::query(activeOnly: false)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $this->assertContains((int) $staff->id, $allStaffIds);
        $this->assertContains((int) $inactiveStaff->id, $allStaffIds);
        $this->assertNotContains((int) $external->id, $allStaffIds);
    }
}
