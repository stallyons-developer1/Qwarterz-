<?php

namespace Tests\Feature;

use App\Events\BattleUpdated;
use App\Events\ChallengeUpdated;
use App\Events\MessagePosted;
use App\Game\Game;
use App\Models\Battle;
use App\Models\BattlePlayer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class DuelTest extends TestCase
{
    use RefreshDatabase;

    private const SOLVE = [['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => 6000]];

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([ChallengeUpdated::class, BattleUpdated::class, MessagePosted::class]);
        $this->scrambleWithSwaps([[0, 1]]);
    }

    protected function tearDown(): void
    {
        Game::$scrambleUsing = null;
        parent::tearDown();
    }

    /** Boards start solved except for the given quarter swaps. */
    private function scrambleWithSwaps(array $pairs): void
    {
        Game::$scrambleUsing = function (int $n) use ($pairs): array {
            $cells = Game::targetCells($n);
            foreach ($pairs as [$qa, $qb]) {
                $a = Game::quarterIndices($n, $qa);
                $b = Game::quarterIndices($n, $qb);
                foreach ($a as $k => $i) {
                    [$cells[$i], $cells[$b[$k]]] = [$cells[$b[$k]], $cells[$i]];
                }
            }

            return $cells;
        };
    }

    private function ranked(): User
    {
        $user = User::factory()->create();
        $this->artisan('plans:grant', ['email' => $user->email, 'plan' => 'ranked']);

        return $user->refresh();
    }

    /** Host challenges, opponent accepts, clock starts 5s later; returns [battle, host, opponent]. */
    private function startDuel(): array
    {
        [$host, $opponent] = [$this->ranked(), $this->ranked()];

        $id = $this->actingAs($host)->postJson('/battles/duel', ['opponent_id' => $opponent->id, 'level' => 'beginner'])
            ->assertCreated()->json('battleId');
        $this->actingAs($opponent)->postJson("/battles/{$id}/accept")->assertOk();

        $this->travel(5)->seconds(); // countdown

        return [Battle::findOrFail($id), $host, $opponent];
    }

    public function test_the_lobby_needs_the_ranked_plan_on_qwarterz(): void
    {
        $this->actingAs(User::factory()->create())->get('/multiplayer')->assertForbidden()->assertSee('Ranked plan');
        $this->actingAs($this->ranked())->get('/multiplayer')->assertOk()->assertSee('Online now');
    }

    public function test_multiplayer_is_free_on_breeze(): void
    {
        config(['qwarterz.edition' => 'breeze']);

        $this->actingAs(User::factory()->create())->get('/multiplayer')->assertOk();
    }

    public function test_a_challenge_is_sent_and_accepted(): void
    {
        [$host, $opponent] = [$this->ranked(), $this->ranked()];

        $response = $this->actingAs($host)->postJson('/battles/duel', ['opponent_id' => $opponent->id, 'level' => 'advanced'])->assertCreated();
        $battle = Battle::findOrFail($response->json('battleId'));

        $this->assertSame(Battle::PENDING, $battle->status);
        $this->assertTrue($battle->ranked);
        Event::assertDispatched(ChallengeUpdated::class, fn ($e) => $e->userId === $opponent->id && $e->challenge['status'] === 'pending');

        // the seed stays secret until the game starts
        $this->actingAs($host)->getJson("/battles/{$battle->id}/state")->assertJsonPath('seed', null);

        $this->actingAs($opponent)->postJson("/battles/{$battle->id}/accept")->assertOk()->assertJsonPath('url', route('battles.show', $battle, false));

        $battle->refresh();
        $this->assertSame(Battle::ACTIVE, $battle->status);
        $this->assertEqualsWithDelta(now()->addSeconds(5)->timestamp, $battle->started_at->timestamp, 1);
        $this->assertSame(15, (int) $battle->started_at->diffInMinutes($battle->ends_at));
        Event::assertDispatched(ChallengeUpdated::class, fn ($e) => $e->userId === $host->id && $e->challenge['status'] === 'active');

        $this->actingAs($host)->get("/battles/{$battle->id}")->assertOk()->assertSee('qz-battle-config', false);
        $this->actingAs($host)->getJson("/battles/{$battle->id}/state")->assertJsonPath('seed', $battle->seed);
    }

    public function test_players_without_the_plan_cannot_be_challenged(): void
    {
        $this->actingAs($this->ranked())
            ->postJson('/battles/duel', ['opponent_id' => User::factory()->create()->id, 'level' => 'beginner'])
            ->assertUnprocessable();
    }

    public function test_a_challenge_expires_and_can_be_declined(): void
    {
        [$host, $opponent] = [$this->ranked(), $this->ranked()];
        $id = $this->actingAs($host)->postJson('/battles/duel', ['opponent_id' => $opponent->id, 'level' => 'beginner'])->json('battleId');

        $this->travel(61)->seconds();
        $this->actingAs($opponent)->postJson("/battles/{$id}/accept")->assertUnprocessable();
        $this->assertSame(Battle::CANCELLED, Battle::find($id)->status);

        $id2 = $this->actingAs($host)->postJson('/battles/duel', ['opponent_id' => $opponent->id, 'level' => 'beginner'])->json('battleId');
        $this->actingAs($opponent)->postJson("/battles/{$id2}/decline")->assertOk();
        $this->assertSame(Battle::CANCELLED, Battle::find($id2)->status);
        Event::assertDispatched(ChallengeUpdated::class, fn ($e) => $e->userId === $host->id && $e->challenge['status'] === 'declined');
    }

    public function test_results_are_not_accepted_before_the_countdown_ends(): void
    {
        [$host, $opponent] = [$this->ranked(), $this->ranked()];
        $id = $this->actingAs($host)->postJson('/battles/duel', ['opponent_id' => $opponent->id, 'level' => 'beginner'])->json('battleId');
        $this->actingAs($opponent)->postJson("/battles/{$id}/accept");

        $this->actingAs($host)->postJson("/battles/{$id}/result", ['moves' => self::SOLVE, 'final' => false])
            ->assertUnprocessable()->assertJsonPath('message', 'The game has not started yet.');
    }

    public function test_the_first_player_to_solve_wins(): void
    {
        [$battle, $host, $opponent] = $this->startDuel();
        $this->travel(8)->seconds();

        $this->actingAs($opponent)->postJson("/battles/{$battle->id}/progress", ['points' => 300, 'rows' => 1, 'moves' => 4])->assertOk();
        $this->actingAs($host)->postJson("/battles/{$battle->id}/result", ['moves' => self::SOLVE, 'final' => false])
            ->assertOk()->assertJsonPath('player.solved', true)->assertJsonPath('battle.status', 'finished');

        $battle->refresh();
        $this->assertSame($host->id, $battle->winner_id);
        $this->assertSame(1, $battle->players()->where('user_id', $host->id)->value('place'));
        $this->assertSame(2, $battle->players()->where('user_id', $opponent->id)->value('place'));

        // the loser's board is still recorded afterwards
        $this->actingAs($opponent)->postJson("/battles/{$battle->id}/result", ['moves' => [], 'final' => true])->assertOk();
        $this->assertSame(BattlePlayer::DONE, $battle->players()->where('user_id', $opponent->id)->value('status'));
    }

    public function test_an_unsolved_board_is_only_accepted_as_final(): void
    {
        [$battle, $host] = $this->startDuel();
        $this->travel(8)->seconds();

        $this->actingAs($host)->postJson("/battles/{$battle->id}/result", ['moves' => [['t' => 'swap', 'a' => 2, 'b' => 3, 'ms' => 2000]], 'final' => false])
            ->assertUnprocessable()->assertJsonPath('message', 'The board is not solved');
    }

    public function test_giving_up_hands_the_duel_to_the_opponent(): void
    {
        [$battle, $host, $opponent] = $this->startDuel();
        $this->travel(30)->seconds();

        $this->actingAs($host)->postJson("/battles/{$battle->id}/result", ['moves' => [], 'final' => true])->assertOk();

        $battle->refresh();
        $this->assertSame(Battle::FINISHED, $battle->status);
        $this->assertSame($opponent->id, $battle->winner_id);
    }

    public function test_at_the_time_cap_the_most_points_wins(): void
    {
        $this->scrambleWithSwaps([[0, 1], [2, 3]]); // one swap scores rows, two solve
        [$battle, $host, $opponent] = $this->startDuel();
        $this->travel(15)->minutes();

        $this->actingAs($host)->postJson("/battles/{$battle->id}/result", ['moves' => [['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => 890000]], 'final' => true])->assertOk();
        $this->assertSame(Battle::ACTIVE, $battle->refresh()->status); // waits for the other player

        $this->actingAs($opponent)->postJson("/battles/{$battle->id}/result", ['moves' => [], 'final' => true])->assertOk();

        $battle->refresh();
        $this->assertSame(Battle::FINISHED, $battle->status);
        $this->assertSame($host->id, $battle->winner_id);
        $this->assertSame(1200, $battle->players()->where('user_id', $host->id)->value('points'));
    }

    public function test_a_battle_whose_time_ran_out_is_closed_by_the_tidy_command(): void
    {
        [$battle] = $this->startDuel();
        $this->travel(16)->minutes();

        $this->artisan('battles:tidy')->assertSuccessful();

        $battle->refresh();
        $this->assertSame(Battle::FINISHED, $battle->status);
        $this->assertNull($battle->winner_id); // nobody sent a board: no winner
    }

    public function test_outsiders_cannot_see_or_play_a_battle(): void
    {
        [$battle] = $this->startDuel();
        $stranger = $this->ranked();

        $this->actingAs($stranger)->get("/battles/{$battle->id}")->assertNotFound();
        $this->actingAs($stranger)->postJson("/battles/{$battle->id}/progress", ['points' => 1, 'rows' => 0, 'moves' => 1])->assertUnprocessable();
    }

    public function test_in_game_chat_hides_bad_words(): void
    {
        [$battle, $host] = $this->startDuel();

        $this->actingAs($host)->postJson("/battles/{$battle->id}/chat", ['body' => 'good luck you sh1t'])
            ->assertCreated()->assertJsonPath('body', 'good luck you s***');
        Event::assertDispatched(MessagePosted::class);
    }
}
