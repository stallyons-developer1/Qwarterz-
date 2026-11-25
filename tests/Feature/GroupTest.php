<?php

namespace Tests\Feature;

use App\Events\BattleUpdated;
use App\Events\ChallengeUpdated;
use App\Game\Game;
use App\Models\Battle;
use App\Models\BattlePlayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class GroupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([BattleUpdated::class, ChallengeUpdated::class]);

        // quarters 0↔1 and 2↔3 swapped: one swap scores 4 rows, two swaps solve the board
        Game::$scrambleUsing = function (int $n): array {
            $cells = Game::targetCells($n);
            foreach ([[0, 1], [2, 3]] as [$qa, $qb]) {
                $a = Game::quarterIndices($n, $qa);
                $b = Game::quarterIndices($n, $qb);
                foreach ($a as $k => $i) {
                    [$cells[$i], $cells[$b[$k]]] = [$cells[$b[$k]], $cells[$i]];
                }
            }

            return $cells;
        };
    }

    protected function tearDown(): void
    {
        Game::$scrambleUsing = null;
        parent::tearDown();
    }

    private function ranked(): User
    {
        $user = User::factory()->create();
        $this->artisan('plans:grant', ['email' => $user->email, 'plan' => 'ranked']);

        return $user->refresh();
    }

    private function createRoom(User $host, int $max = 5): Battle
    {
        $this->actingAs($host)->postJson('/battles/group', ['level' => 'beginner', 'max_players' => $max])->assertCreated();

        return Battle::where('host_id', $host->id)->latest('id')->firstOrFail();
    }

    /** Host + 2 more players, started, countdown over. */
    private function startedGroup(): array
    {
        $players = [$this->ranked(), $this->ranked(), $this->ranked()];
        $room = $this->createRoom($players[0]);
        $this->actingAs($players[1])->postJson("/battles/{$room->id}/join")->assertOk();
        $this->actingAs($players[2])->postJson("/battles/{$room->id}/join")->assertOk();
        $this->actingAs($players[0])->postJson("/battles/{$room->id}/start")->assertOk();
        $this->travel(5)->seconds();

        return [$room->refresh(), ...$players];
    }

    public function test_group_lobby_needs_the_plan_on_qwarterz_and_is_free_on_breeze(): void
    {
        $this->actingAs(User::factory()->create())->get('/group')->assertForbidden();
        $this->actingAs($this->ranked())->get('/group')->assertOk()->assertSee('Open groups');

        $this->useEdition('breeze');
        $this->actingAs(User::factory()->create())->get('/group')->assertOk();
    }

    public function test_a_room_is_created_and_listed_on_its_own_site_only(): void
    {
        $host = $this->ranked();
        $room = $this->createRoom($host, 21);

        $this->assertSame(Battle::WAITING, $room->status);
        $this->assertSame(21, $room->max_players);
        $this->assertFalse($room->ranked);
        $this->actingAs($this->ranked())->getJson('/group/rooms')->assertJsonPath('0.id', $room->id)->assertJsonPath('0.players', 1);

        $this->useEdition('breeze');
        $this->actingAs(User::factory()->create())->getJson('/group/rooms')->assertExactJson([]);
    }

    public function test_room_size_must_be_3_to_21(): void
    {
        $host = $this->ranked();
        $this->actingAs($host)->postJson('/battles/group', ['level' => 'beginner', 'max_players' => 2])->assertUnprocessable();
        $this->actingAs($host)->postJson('/battles/group', ['level' => 'beginner', 'max_players' => 22])->assertUnprocessable();
    }

    public function test_the_host_starts_with_at_least_three_players(): void
    {
        [$host, $second, $third] = [$this->ranked(), $this->ranked(), $this->ranked()];
        $room = $this->createRoom($host);

        // anyone on the site can look at an open room before joining
        $this->actingAs($second)->get("/battles/{$room->id}")->assertOk()->assertSee('qz-battle-config', false);

        $this->actingAs($second)->postJson("/battles/{$room->id}/join")->assertOk();
        $this->actingAs($host)->postJson("/battles/{$room->id}/start")
            ->assertUnprocessable()->assertJsonPath('message', 'A group needs at least 3 players.');

        $this->actingAs($third)->postJson("/battles/{$room->id}/join")->assertOk();
        $this->actingAs($second)->postJson("/battles/{$room->id}/start")
            ->assertUnprocessable()->assertJsonPath('message', 'Only the host can start the game.');
        $this->actingAs($host)->postJson("/battles/{$room->id}/start")->assertOk();

        $room->refresh();
        $this->assertSame(Battle::ACTIVE, $room->status);
        $this->assertSame(20, (int) $room->started_at->diffInMinutes($room->ends_at));

        // too late to join, and outsiders can't look any more
        $late = $this->ranked();
        $this->actingAs($late)->postJson("/battles/{$room->id}/join")->assertUnprocessable();
        $this->actingAs($late)->get("/battles/{$room->id}")->assertNotFound();
    }

    public function test_a_full_room_cannot_be_joined(): void
    {
        $room = $this->createRoom($this->ranked(), 3);
        $this->actingAs($this->ranked())->postJson("/battles/{$room->id}/join")->assertOk();
        $this->actingAs($this->ranked())->postJson("/battles/{$room->id}/join")->assertOk();

        $this->actingAs($this->ranked())->postJson("/battles/{$room->id}/join")
            ->assertUnprocessable()->assertJsonPath('message', 'This group is full.');
    }

    public function test_when_the_host_leaves_someone_else_hosts_and_an_empty_room_closes(): void
    {
        [$host, $other] = [$this->ranked(), $this->ranked()];
        $room = $this->createRoom($host);
        $this->actingAs($other)->postJson("/battles/{$room->id}/join");

        $this->actingAs($host)->postJson("/battles/{$room->id}/leave")->assertOk();
        $this->assertSame($other->id, $room->refresh()->host_id);

        $this->actingAs($other)->postJson("/battles/{$room->id}/leave")->assertOk();
        $this->assertSame(Battle::CANCELLED, $room->refresh()->status);
    }

    public function test_a_player_waits_in_one_room_at_a_time(): void
    {
        $player = $this->ranked();
        $first = $this->createRoom($this->ranked());
        $second = $this->createRoom($this->ranked());

        $this->actingAs($player)->postJson("/battles/{$first->id}/join");
        $this->actingAs($player)->postJson("/battles/{$second->id}/join");

        $this->assertSame(BattlePlayer::LEFT, $first->players()->where('user_id', $player->id)->value('status'));
        $this->assertSame(BattlePlayer::JOINED, $second->players()->where('user_id', $player->id)->value('status'));
    }

    public function test_first_solver_wins_and_everyone_is_ranked(): void
    {
        [$room, $a, $b, $c] = $this->startedGroup();
        $this->travel(30)->seconds();

        // b solves first
        $this->actingAs($b)->postJson("/battles/{$room->id}/result", ['moves' => [
            ['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => 10000],
            ['t' => 'swap', 'a' => 2, 'b' => 3, 'ms' => 20000],
        ], 'final' => false])->assertOk();

        $room->refresh();
        $this->assertSame($b->id, $room->winner_id);
        $this->assertSame(Battle::ACTIVE, $room->status);
        $this->assertTrue($room->ends_at->lte(now()->addSeconds(60)), 'the others get a short window');

        // c scores some rows, a gives up with nothing
        $this->actingAs($c)->postJson("/battles/{$room->id}/result", ['moves' => [['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => 25000]], 'final' => true])->assertOk();
        $this->actingAs($a)->postJson("/battles/{$room->id}/result", ['moves' => [], 'final' => true])->assertOk();

        $room->refresh();
        $this->assertSame(Battle::FINISHED, $room->status);
        $places = $room->players()->pluck('place', 'user_id');
        $this->assertSame([$b->id => 1, $c->id => 2, $a->id => 3], [$b->id => $places[$b->id], $c->id => $places[$c->id], $a->id => $places[$a->id]]);
    }

    public function test_players_who_never_send_a_board_are_ranked_last_when_time_runs_out(): void
    {
        [$room, $a, $b] = $this->startedGroup();
        $this->travel(19)->minutes();
        $this->actingAs($b)->postJson("/battles/{$room->id}/result", ['moves' => [['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => 60000]], 'final' => true])->assertOk();

        $this->travel(2)->minutes(); // past the 20-minute cap + grace
        $this->artisan('battles:tidy');

        $room->refresh();
        $this->assertSame(Battle::FINISHED, $room->status);
        $this->assertSame($b->id, $room->winner_id); // most points, nobody solved
        $this->assertSame(1, $room->players()->where('user_id', $b->id)->value('place'));
    }
}
