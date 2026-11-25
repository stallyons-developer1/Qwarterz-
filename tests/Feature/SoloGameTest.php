<?php

namespace Tests\Feature;

use App\Game\Game;
use App\Game\Level;
use App\Models\SoloGame;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SoloGameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Every board starts solved except Quarters 0 and 1 are swapped: one swap wins.
        Game::$scrambleUsing = function (int $n): array {
            $cells = Game::targetCells($n);
            $a = Game::quarterIndices($n, 0);
            $b = Game::quarterIndices($n, 1);
            foreach ($a as $k => $i) {
                [$cells[$i], $cells[$b[$k]]] = [$cells[$b[$k]], $cells[$i]];
            }

            return $cells;
        };
    }

    protected function tearDown(): void
    {
        Game::$scrambleUsing = null;
        parent::tearDown();
    }

    private function config(string $html): array
    {
        preg_match('/<script type="application\/json" id="qz-config">(.*?)<\/script>/s', $html, $m);

        return json_decode($m[1], true);
    }

    private function startGame(User $user, Level $level = Level::Beginner): SoloGame
    {
        $this->actingAs($user)->get(route('play', $level))->assertOk();

        return $user->soloGames()->latest('id')->firstOrFail();
    }

    public function test_guests_can_play_but_nothing_is_saved(): void
    {
        $config = $this->config($this->get(route('play', Level::Beginner))->assertOk()->getContent());

        $this->assertFalse($config['loggedIn']);
        $this->assertArrayNotHasKey('finishUrl', $config);
        $this->assertSame(0, SoloGame::count());
    }

    public function test_a_logged_in_board_is_stored_with_the_server_seed(): void
    {
        $user = User::factory()->create();
        $config = $this->config($this->actingAs($user)->get(route('play', Level::Advanced))->getContent());

        $game = $user->soloGames()->sole();
        $this->assertTrue($config['loggedIn']);
        $this->assertSame(Level::Advanced, $game->level);
        $this->assertSame($game->seed, $config['seed']);
        $this->assertSame(SoloGame::PLAYING, $game->status);
        $this->assertSame(route('solo-games.finish', $game), $config['finishUrl']);
    }

    public function test_a_winning_move_log_is_checked_and_saved(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $this->travel(10)->seconds();

        $this->postJson(route('solo-games.finish', $game), [
            'moves' => [['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => 4000]],
        ])->assertOk()->assertJson([
            'saved' => true,
            'result' => ['moves' => 1, 'points' => 1600, 'time_ms' => 4000],
            'bestMs' => 4000,
            'isBest' => true,
        ]);

        $game->refresh();
        $this->assertSame(SoloGame::WON, $game->status);
        $this->assertSame(4000, $game->time_ms);
        $this->assertSame(4000, $user->bestTime(Level::Beginner));

        // a second, slower win does not replace the best time
        $second = $this->startGame($user);
        $this->travel(20)->seconds();
        $this->postJson(route('solo-games.finish', $second), [
            'moves' => [['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => 9000]],
        ])->assertOk()->assertJson(['bestMs' => 4000, 'isBest' => false]);
    }

    public function test_a_result_that_does_not_solve_the_board_is_rejected(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $this->travel(10)->seconds();

        $this->postJson(route('solo-games.finish', $game), [
            'moves' => [['t' => 'swap', 'a' => 2, 'b' => 3, 'ms' => 4000]],
        ])->assertStatus(422)->assertJsonFragment(['message' => 'This result could not be checked: The board is not solved']);

        $this->assertSame(SoloGame::REJECTED, $game->refresh()->status);
    }

    public function test_illegal_moves_are_rejected(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $this->travel(10)->seconds();

        $this->postJson(route('solo-games.finish', $game), [
            'moves' => [['t' => 'swap', 'a' => 0, 'b' => 4, 'ms' => 4000]],
        ])->assertStatus(422);

        $this->assertSame('Pick two different outer Quarters', $game->refresh()->rejection);
    }

    public function test_a_time_longer_than_the_board_existed_is_rejected(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $this->travel(10)->seconds();

        // claims 2 minutes, but the board was handed out 10 seconds ago
        $this->postJson(route('solo-games.finish', $game), [
            'moves' => [['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => 120000]],
        ])->assertStatus(422);

        $this->assertSame('Time does not match the server clock', $game->refresh()->rejection);
    }

    public function test_impossibly_fast_moves_are_rejected(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $this->travel(10)->seconds();

        $this->postJson(route('solo-games.finish', $game), [
            'moves' => [['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => 20]],
        ])->assertStatus(422);

        $this->assertSame('Moves are too fast', $game->refresh()->rejection);
    }

    public function test_a_board_can_only_be_finished_once_and_only_by_its_player(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $this->travel(10)->seconds();
        $win = ['moves' => [['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => 4000]]];

        $this->actingAs(User::factory()->create())->postJson(route('solo-games.finish', $game), $win)->assertForbidden();
        $this->actingAs($user)->postJson(route('solo-games.finish', $game), $win)->assertOk();
        $this->actingAs($user)->postJson(route('solo-games.finish', $game), $win)->assertStatus(409);
    }

    public function test_guests_cannot_submit_results(): void
    {
        $game = $this->startGame(User::factory()->create());
        auth()->logout();

        $this->postJson(route('solo-games.finish', $game), ['moves' => []])->assertUnauthorized();
    }

    public function test_abandon_marks_an_unfinished_board(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);

        $this->postJson(route('solo-games.abandon', $game))->assertOk();

        $this->assertSame(SoloGame::ABANDONED, $game->refresh()->status);
    }

    public function test_history_shows_best_times_and_results(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $this->travel(80)->seconds();
        $this->postJson(route('solo-games.finish', $game), [
            'moves' => [['t' => 'swap', 'a' => 0, 'b' => 1, 'ms' => 75000]],
        ])->assertOk();

        $this->get(route('history'))
            ->assertOk()
            ->assertSee('01:15')
            ->assertSee('Solved')
            ->assertSee('1 board solved');
    }
}
