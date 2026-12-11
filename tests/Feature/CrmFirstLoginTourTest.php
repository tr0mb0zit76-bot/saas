<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CrmTour;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CrmFirstLoginTourTest extends TestCase
{
    public function test_crm_tour_dismiss_persists_seen_flag(): void
    {
        if (! Schema::hasColumn('users', 'ui_preferences')) {
            $this->markTestSkipped('Колонка users.ui_preferences недоступна.');
        }

        $user = User::factory()->create([
            'ui_preferences' => [
                'workspace_skin' => 'traklo',
                'sidebar_favorite_keys' => ['leads'],
            ],
        ]);

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.crm-tour'), [
                'dismiss' => true,
            ]);

        $response->assertSessionHasNoErrors()->assertRedirect();

        $user->refresh();
        $preferences = $user->ui_preferences;

        $this->assertSame(CrmTour::VERSION, $preferences['crm_tour_version'] ?? null);
        $this->assertNotEmpty($preferences['crm_tour_seen_at'] ?? null);
        $this->assertSame('traklo', $preferences['workspace_skin'] ?? null);
        $this->assertSame(['leads'], $preferences['sidebar_favorite_keys'] ?? null);
    }

    public function test_crm_tour_reset_clears_seen_flag(): void
    {
        if (! Schema::hasColumn('users', 'ui_preferences')) {
            $this->markTestSkipped('Колонка users.ui_preferences недоступна.');
        }

        $user = User::factory()->create([
            'ui_preferences' => CrmTour::markSeen([
                'workspace_skin' => 'sky',
            ]),
        ]);

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.crm-tour'), [
                'reset' => true,
            ]);

        $response->assertSessionHasNoErrors()->assertRedirect();

        $user->refresh();
        $this->assertArrayNotHasKey('crm_tour_seen_at', $user->ui_preferences ?? []);
        $this->assertSame(CrmTour::VERSION, $user->ui_preferences['crm_tour_version'] ?? null);
        $this->assertSame('sky', $user->ui_preferences['workspace_skin'] ?? null);
    }

    public function test_shared_auth_exposes_crm_tour_state(): void
    {
        if (! Schema::hasColumn('users', 'ui_preferences')) {
            $this->markTestSkipped('Колонка users.ui_preferences недоступна.');
        }

        $user = User::factory()->create([
            'ui_preferences' => CrmTour::markSeen([]),
        ]);

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('auth.user.crm_tour')
                ->where('auth.user.crm_tour.version', CrmTour::VERSION)
                ->where('auth.user.crm_tour.seen_at', fn ($value) => is_string($value) && $value !== '')
            );
    }
}
