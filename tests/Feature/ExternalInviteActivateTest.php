<?php

namespace Tests\Feature;

use App\Models\Contractor;
use App\Models\ContractorContact;
use App\Models\ExternalUserInvite;
use App\Models\Role;
use App\Models\User;
use App\Services\ExternalUsers\ExternalUserInviteService;
use App\Services\ExternalUsers\ExternalUserProvisionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExternalInviteActivateTest extends TestCase
{
    use RefreshDatabase;

    public function test_consumed_invite_reopen_redirects_to_login_with_message(): void
    {
        if (! Schema::hasTable('external_user_invites')) {
            $this->markTestSkipped('external_user_invites migration is not applied.');
        }

        [$token, $invite, $user] = $this->provisionCustomerInvite();

        $user->forceFill([
            'password' => Hash::make('password123'),
            'is_active' => true,
        ])->save();
        $invite->forceFill(['consumed_at' => now()])->save();

        $this->get(route('external.invite.show', ['token' => $token]))
            ->assertRedirect(route('mobile.login'))
            ->assertSessionHas('status', ExternalUserInviteService::ALREADY_ACTIVATED_STATUS);
    }

    public function test_consumed_invite_ignores_ttl_for_login_path(): void
    {
        if (! Schema::hasTable('external_user_invites')) {
            $this->markTestSkipped('external_user_invites migration is not applied.');
        }

        [$token, $invite, $user] = $this->provisionCustomerInvite();

        $user->forceFill([
            'password' => Hash::make('password123'),
            'is_active' => true,
        ])->save();
        $invite->forceFill([
            'consumed_at' => now()->subDay(),
            'expires_at' => now()->subDay(),
        ])->save();

        $this->get(route('external.invite.show', ['token' => $token]))
            ->assertRedirect(route('mobile.login'))
            ->assertSessionHas('status', ExternalUserInviteService::ALREADY_ACTIVATED_STATUS);

        $this->post(route('external.invite.store', ['token' => $token]), [
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
            ->assertRedirect(route('mobile.login'))
            ->assertSessionHas('status', ExternalUserInviteService::ALREADY_ACTIVATED_STATUS);
    }

    public function test_unactivated_expired_invite_still_shows_expired(): void
    {
        if (! Schema::hasTable('external_user_invites')) {
            $this->markTestSkipped('external_user_invites migration is not applied.');
        }

        [$token, $invite] = $this->provisionCustomerInvite();

        $invite->forceFill([
            'expires_at' => now()->subMinute(),
            'consumed_at' => null,
        ])->save();

        $this->get(route('external.invite.show', ['token' => $token]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('External/InviteExpired'));
    }

    public function test_activation_is_idempotent_for_existing_external_user(): void
    {
        if (! Schema::hasTable('external_user_invites')) {
            $this->markTestSkipped('external_user_invites migration is not applied.');
        }

        $staff = User::factory()->create();
        $contractor = Contractor::query()->create([
            'type' => 'customer',
            'name' => 'ООО Заказчик',
        ]);
        $contact = ContractorContact::query()->create([
            'contractor_id' => $contractor->id,
            'full_name' => 'Клиент Контакт',
            'email' => 'customer@example.test',
            'phone' => '+79005556677',
            'is_primary' => true,
        ]);

        $first = app(ExternalUserProvisionService::class)->provisionInvite($contractor, $contact, $staff);
        $userId = $first['user']->id;

        $first['user']->forceFill([
            'password' => Hash::make('password123'),
            'is_active' => true,
        ])->save();
        $first['invite']->forceFill(['consumed_at' => now()])->save();

        $second = app(ExternalUserProvisionService::class)->provisionInvite($contractor, $contact, $staff);

        $this->assertFalse($second['created']);
        $this->assertSame($userId, $second['user']->id);
        $this->assertSame(1, User::query()->where('email', 'customer@example.test')->count());

        $this->assertNull($first['invite']->fresh()->revoked_at);
        $this->assertNull($second['invite']->revoked_at);
        $this->assertNull($second['invite']->consumed_at);

        // Open invite for an already-activated user → login path, no second account.
        $this->get(route('external.invite.show', ['token' => $second['token']]))
            ->assertRedirect(route('mobile.login'))
            ->assertSessionHas('status', ExternalUserInviteService::ALREADY_ACTIVATED_STATUS);
    }

    public function test_new_invite_revokes_only_still_open_invites(): void
    {
        if (! Schema::hasTable('external_user_invites')) {
            $this->markTestSkipped('external_user_invites migration is not applied.');
        }

        $staff = User::factory()->create();
        $contractor = Contractor::query()->create([
            'type' => 'customer',
            'name' => 'ООО Заказчик 2',
        ]);
        $contact = ContractorContact::query()->create([
            'contractor_id' => $contractor->id,
            'full_name' => 'Клиент 2',
            'email' => 'customer2@example.test',
            'is_primary' => true,
        ]);

        $first = app(ExternalUserProvisionService::class)->provisionInvite($contractor, $contact, $staff);
        $first['user']->forceFill(['password' => Hash::make('password123')])->save();
        $first['invite']->forceFill(['consumed_at' => now()])->save();

        $open = app(ExternalUserInviteService::class)->createInvite(
            $contact,
            'customer',
            $staff,
            $first['user'],
        );

        $replacement = app(ExternalUserInviteService::class)->createInvite(
            $contact,
            'customer',
            $staff,
            $first['user'],
        );

        $this->assertNull($first['invite']->fresh()->revoked_at);
        $this->assertNotNull($open['invite']->fresh()->revoked_at);
        $this->assertNull($replacement['invite']->fresh()->revoked_at);
        $this->assertTrue($first['user']->fresh()->is_active);
    }

    /**
     * @return array{0: string, 1: ExternalUserInvite, 2: User}
     */
    private function provisionCustomerInvite(): array
    {
        $role = Role::query()->where('name', 'counterparty_customer')->first();
        $this->assertNotNull($role);

        $staff = User::factory()->create();
        $contractor = Contractor::query()->create([
            'type' => 'customer',
            'name' => 'ООО Заказ',
        ]);
        $contact = ContractorContact::query()->create([
            'contractor_id' => $contractor->id,
            'full_name' => 'Заказчик Тест',
            'email' => 'invite-customer@example.test',
            'phone' => '+79001110000',
            'is_primary' => true,
        ]);

        $payload = app(ExternalUserProvisionService::class)->provisionInvite(
            $contractor,
            $contact,
            $staff,
        );

        return [$payload['token'], $payload['invite'], $payload['user']];
    }
}
