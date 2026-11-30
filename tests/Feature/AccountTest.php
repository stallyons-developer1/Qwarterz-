<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_pages_render(): void
    {
        $this->get('/login')->assertOk()->assertSee('Log in');
        $this->get('/register')->assertOk()->assertSee('Display name')->assertSee('United States');
        $this->get('/forgot-password')->assertOk();
        $this->get('/reset-password/some-token?email=a@b.com')->assertOk()->assertSee('a@b.com');
    }

    public function test_players_can_register_with_a_country_and_get_a_verification_email(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => 'Calm Player',
            'email' => 'calm@example.com',
            'country' => 'PK',
            'password' => 'a-good-password-123',
            'password_confirmation' => 'a-good-password-123',
        ])->assertRedirect('/');

        $user = User::where('email', 'calm@example.com')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('PK', $user->country);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_unknown_country_is_rejected(): void
    {
        $this->post('/register', [
            'name' => 'Player',
            'email' => 'p@example.com',
            'country' => 'XX',
            'password' => 'a-good-password-123',
            'password_confirmation' => 'a-good-password-123',
        ])->assertSessionHasErrors('country');
    }

    public function test_players_can_log_in_and_out(): void
    {
        $user = User::factory()->create(['password' => 'secret-password-1']);

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-password-1'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_profile_and_history_need_login(): void
    {
        $this->get('/profile')->assertRedirect('/login');
        $this->get('/history')->assertRedirect('/login');
    }

    public function test_profile_update_saves_name_country_and_avatar(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['country' => null]);

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee($user->email);

        $this->actingAs($user)->put('/user/profile-information', [
            'name' => 'New Name',
            'email' => $user->email,
            'country' => 'US',
            'avatar' => UploadedFile::fake()->image('me.png', 600, 400),
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('New Name', $user->name);
        $this->assertSame('US', $user->country);
        $this->assertNotNull($user->avatar_path);
        Storage::disk('public')->assertExists($user->avatar_path);
        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get($user->avatar_path));
        $this->assertSame([256, 256], [$width, $height]);

        $old = $user->avatar_path;
        $this->actingAs($user)->put('/user/profile-information', [
            'name' => 'New Name',
            'email' => $user->email,
            'remove_avatar' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertNull($user->refresh()->avatar_path);
        Storage::disk('public')->assertMissing($old);
    }

    public function test_settings_are_saved_to_the_account(): void
    {
        $user = User::factory()->create();
        $settings = [
            'background' => 'helix',
            'muted' => false,
            'audio' => [
                'music' => ['on' => false, 'volume' => 0.3],
                'sfx' => ['on' => true, 'volume' => 0.8],
                'voice' => ['on' => true, 'volume' => 0.5],
            ],
        ];

        $this->actingAs($user)->putJson('/settings', ['settings' => $settings])->assertOk();
        $this->assertSame($settings, $user->refresh()->settings);

        // the page hands them to the scripts
        $this->actingAs($user)->get('/')->assertSee('"background":"helix"', false);

        // an unknown (or since hidden) background falls back to random
        $settings['background'] = 'not-a-background';
        $this->actingAs($user)->putJson('/settings', ['settings' => $settings])->assertOk();
        $this->assertSame('random', $user->refresh()->settings['background']);
    }

    public function test_guests_cannot_save_settings(): void
    {
        $this->putJson('/settings', ['settings' => []])->assertUnauthorized();
    }
}
