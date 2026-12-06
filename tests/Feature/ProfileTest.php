<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    public function test_ui_preferences_can_be_updated(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('users', 'ui_preferences')) {
            $this->markTestSkipped('Колонка users.ui_preferences недоступна.');
        }

        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile/ui-preferences', [
                'workspace_skin' => 'traklo',
                'button_radius' => 'rounded',
                'primary_accent' => 'sky',
                'tab_style' => 'filled',
            ]);

        $response->assertSessionHasNoErrors()->assertRedirect();

        $user->refresh();

        $this->assertSame('traklo', $user->ui_preferences['workspace_skin'] ?? null);
    }

    public function test_ui_preferences_sharp_button_radius_can_be_saved(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('users', 'ui_preferences')) {
            $this->markTestSkipped('Колонка users.ui_preferences недоступна.');
        }

        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile/ui-preferences', [
                'workspace_skin' => 'classic',
                'button_radius' => 'sharp',
                'tab_style' => 'underline',
            ]);

        $response->assertSessionHasNoErrors()->assertRedirect();

        $user->refresh();

        $this->assertSame('sharp', $user->ui_preferences['button_radius'] ?? null);
    }

    public function test_ui_preferences_theme_colors_can_be_updated_and_cleared(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('users', 'ui_preferences')) {
            $this->markTestSkipped('Колонка users.ui_preferences недоступна.');
        }

        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile/ui-preferences', [
                'workspace_skin' => 'traklo',
                'theme_colors' => [
                    'accent' => '#ff5500',
                    'accent_soft' => '#dbeafe',
                    'surface' => '#ffffff',
                    'surface_muted' => '#f8fafc',
                    'border' => '#e2e8f0',
                    'text' => '#0f172a',
                    'text_muted' => '#475569',
                    'accent_contrast' => '#ffffff',
                ],
            ]);

        $response->assertSessionHasNoErrors()->assertRedirect();
        $user->refresh();
        $this->assertSame('#ff5500', $user->ui_preferences['theme_colors']['accent'] ?? null);

        $clear = $this
            ->actingAs($user)
            ->patch('/profile/ui-preferences', [
                'theme_colors' => null,
            ]);

        $clear->assertSessionHasNoErrors()->assertRedirect();
        $user->refresh();
        $this->assertArrayHasKey('theme_colors', $user->ui_preferences);
        $this->assertNull($user->ui_preferences['theme_colors']);
    }

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
