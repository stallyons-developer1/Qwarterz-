<?php

namespace Tests\Feature;

use App\Events\ChallengeUpdated;
use App\Http\Middleware\LogoutBanned;
use App\Models\User;
use App\Rankings\Leaderboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create(['name' => 'Site Admin']);
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    public function test_admin_make_command_gives_and_removes_admin_rights(): void
    {
        $user = User::factory()->create(['email' => 'boss@example.com']);

        $this->artisan('admin:make', ['email' => 'boss@example.com'])->assertSuccessful();
        $this->assertTrue($user->refresh()->is_admin);

        $this->artisan('admin:make', ['email' => 'boss@example.com', '--remove' => true])->assertSuccessful();
        $this->assertFalse($user->refresh()->is_admin);

        $this->artisan('admin:make', ['email' => 'nobody@example.com'])->assertFailed();
    }

    public function test_admin_area_is_hidden_from_guests_and_players(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/admin')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/admin/users')->assertNotFound();
    }

    public function test_dashboard_shows_counts_and_plans(): void
    {
        $admin = $this->admin();
        $player = User::factory()->create(['name' => 'New Player']);
        $this->artisan('plans:grant', ['email' => $player->email, 'plan' => 'ranked']);

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('Active plans')
            ->assertSee('Ranked')
            ->assertSee('New Player')
            ->assertSee('Players');

        // The account menu links to the admin area only for admins.
        $this->actingAs($admin)->get('/')->assertSee(route('admin.dashboard'));
        $this->actingAs($player)->get('/')->assertDontSee(route('admin.dashboard'));
    }

    public function test_players_list_searches_and_filters(): void
    {
        $admin = $this->admin();
        User::factory()->create(['name' => 'Alice Blue', 'email' => 'alice@example.com']);
        $bob = User::factory()->create(['name' => 'Bob Green', 'email' => 'bob@example.com']);
        $bob->ban('spam');

        $this->actingAs($admin)->get('/admin/users?q=alice')
            ->assertOk()->assertSee('Alice Blue')->assertDontSee('Bob Green');

        $this->actingAs($admin)->get('/admin/users?filter=banned')
            ->assertOk()->assertSee('Bob Green')->assertDontSee('Alice Blue');

        $this->actingAs($admin)->get("/admin/users/{$bob->id}")
            ->assertOk()->assertSee('bob@example.com')->assertSee('spam')->assertSee('Unban');
    }

    public function test_banning_logs_the_player_out_and_blocks_login(): void
    {
        Event::fake([ChallengeUpdated::class]);
        $admin = $this->admin();
        $player = User::factory()->create(['email' => 'rude@example.com']);

        $this->actingAs($admin)->post("/admin/users/{$player->id}/ban", ['reason' => 'abusive chat'])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertTrue($player->refresh()->isBanned());
        $this->assertSame('abusive chat', $player->ban_reason);

        // Next page view: logged out and sent to the login page with a message.
        $this->actingAs($player)->get('/profile')->assertRedirect('/login')->assertSessionHas('error', LogoutBanned::MESSAGE);
        $this->assertGuest();

        // Game and chat calls get a 403.
        $this->actingAs($player)->postJson('/battles/duel', ['opponent_id' => $admin->id, 'level' => 'beginner'])->assertForbidden();

        // They can't log in again.
        $this->post('/login', ['email' => 'rude@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => LogoutBanned::MESSAGE]);
        $this->assertGuest();

        // Unban: login works again.
        $this->actingAs($admin)->post("/admin/users/{$player->id}/unban")->assertRedirect();
        auth()->logout();
        $this->post('/login', ['email' => 'rude@example.com', 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($player->refresh());
    }

    public function test_admins_cannot_be_banned(): void
    {
        $admin = $this->admin();
        $other = $this->admin();

        $this->actingAs($admin)->post("/admin/users/{$admin->id}/ban")->assertSessionHas('error');
        $this->actingAs($admin)->post("/admin/users/{$other->id}/ban")->assertSessionHas('error');
        $this->assertFalse($admin->refresh()->isBanned());
        $this->assertFalse($other->refresh()->isBanned());
    }

    public function test_banned_players_leave_the_rankings_and_cannot_be_challenged(): void
    {
        Event::fake([ChallengeUpdated::class]);
        [$host, $banned] = [User::factory()->create(), User::factory()->create()];
        foreach ([$host, $banned] as $user) {
            $this->artisan('plans:grant', ['email' => $user->email, 'plan' => 'ranked']);
        }
        $banned->forceFill(['rating' => 1300, 'ranked_wins' => 1])->save();
        $this->assertSame(1, Leaderboard::rankOf($banned, Leaderboard::RATING, null));

        $banned->ban(null);
        $this->assertNull(Leaderboard::rankOf($banned->refresh(), Leaderboard::RATING, null));

        $this->actingAs($host)->postJson('/battles/duel', ['opponent_id' => $banned->id, 'level' => 'beginner'])
            ->assertStatus(422);
    }
}
