<?php

namespace Tests\Feature;

use App\Events\BattleUpdated;
use App\Events\ChallengeUpdated;
use App\Game\Level;
use App\Models\Battle;
use App\Models\BattlePlayer;
use App\Models\SoloGame;
use App\Models\User;
use App\Rankings\Leaderboard;
use App\Rankings\Rating;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RankingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([BattleUpdated::class, ChallengeUpdated::class]);
    }

    private function ranked(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $this->artisan('plans:grant', ['email' => $user->email, 'plan' => 'ranked']);

        return $user->refresh();
    }

    /** A finished duel between two players, as the battle service leaves it. */
    private function finishedDuel(User $a, User $b, ?int $winnerId, bool $ranked = true, bool $bothVerified = true): Battle
    {
        $battle = Battle::create([
            'mode' => Battle::DUEL, 'edition' => 'qwarterz', 'level' => Level::Beginner, 'seed' => 1,
            'status' => Battle::FINISHED, 'host_id' => $a->id, 'max_players' => 2, 'ranked' => $ranked,
            'winner_id' => $winnerId, 'finished_at' => now(),
        ]);
        foreach ([$a, $b] as $user) {
            $battle->players()->create(['user_id' => $user->id, 'status' => BattlePlayer::DONE, 'verified' => $bothVerified]);
        }

        return $battle;
    }

    private function soloWin(User $user, Level $level, int $timeMs): void
    {
        $game = $user->soloGames()->create(['level' => $level, 'seed' => 1, 'status' => SoloGame::WON]);
        $game->forceFill(['time_ms' => $timeMs, 'moves' => 10, 'points' => 300, 'finished_at' => now()])->save();
    }

    public function test_elo_changes(): void
    {
        $this->assertSame([16, -16], Rating::changes(1200, 1200, 1.0));
        $this->assertSame([0, 0], Rating::changes(1200, 1200, 0.5));
        [$favourite] = Rating::changes(1600, 1200, 1.0);
        [$underdog] = Rating::changes(1200, 1600, 1.0);
        $this->assertLessThan(5, $favourite);
        $this->assertGreaterThan(25, $underdog);
    }

    public function test_a_ranked_duel_updates_both_ratings_once(): void
    {
        [$a, $b] = [$this->ranked(), $this->ranked()];
        $battle = $this->finishedDuel($a, $b, winnerId: $a->id);

        Rating::applyDuel($battle);
        Rating::applyDuel($battle); // second call must not count again

        $this->assertSame([1216, 1, 0], [$a->refresh()->rating, $a->ranked_wins, $a->ranked_losses]);
        $this->assertSame([1184, 0, 1], [$b->refresh()->rating, $b->ranked_wins, $b->ranked_losses]);
        $this->assertSame(16, $battle->players()->where('user_id', $a->id)->value('rating_change'));
        $this->assertSame(-16, $battle->players()->where('user_id', $b->id)->value('rating_change'));
    }

    public function test_draws_count_and_no_result_or_unranked_duels_change_nothing(): void
    {
        [$a, $b] = [$this->ranked(), $this->ranked()];

        Rating::applyDuel($this->finishedDuel($a, $b, winnerId: null));
        $this->assertSame([1200, 1], [$a->refresh()->rating, $a->ranked_draws]);

        Rating::applyDuel($this->finishedDuel($a, $b, winnerId: null, bothVerified: false));
        Rating::applyDuel($this->finishedDuel($a, $b, winnerId: $a->id, ranked: false));
        $this->assertSame([1200, 0, 1], [$a->refresh()->rating, $a->ranked_wins, $a->ranked_draws]);
    }

    public function test_giving_up_a_ranked_duel_moves_the_ratings(): void
    {
        [$host, $opponent] = [$this->ranked(), $this->ranked()];
        $id = $this->actingAs($host)->postJson('/battles/duel', ['opponent_id' => $opponent->id, 'level' => 'beginner'])->json('battleId');
        $this->actingAs($opponent)->postJson("/battles/{$id}/accept")->assertOk();
        $this->travel(30)->seconds();

        $this->actingAs($host)->postJson("/battles/{$id}/result", ['moves' => [], 'final' => true])
            ->assertOk()
            ->assertJsonPath('battle.status', 'finished');

        $this->assertSame(1216, $opponent->refresh()->rating);
        $this->assertSame(1184, $host->refresh()->rating);
        $snapshot = $this->actingAs($host)->getJson("/battles/{$id}/state")->json('players');
        $this->assertContains(-16, array_column($snapshot, 'ratingChange'));
    }

    public function test_boards_list_only_ranked_plan_players_with_ties_and_countries(): void
    {
        $pk1 = $this->ranked(['country' => 'PK']);
        $pk2 = $this->ranked(['country' => 'PK']);
        $us = $this->ranked(['country' => 'US']);
        $free = User::factory()->create(['country' => 'PK']); // no plan: never listed
        $noGames = $this->ranked(['country' => 'PK']);       // plan but no ranked duel yet

        foreach ([[$pk1, 1300], [$pk2, 1300], [$us, 1400], [$free, 1500]] as [$user, $rating]) {
            $user->forceFill(['rating' => $rating, 'ranked_wins' => 1])->save();
        }

        $world = Leaderboard::top(Leaderboard::RATING, null);
        $this->assertSame([$us->id, $pk1->id, $pk2->id], $world->pluck('user.id')->all());
        $this->assertSame([1, 2, 2], $world->pluck('rank')->all()); // equal ratings share a rank

        $pakistan = Leaderboard::top(Leaderboard::RATING, 'PK');
        $this->assertSame([$pk1->id, $pk2->id], $pakistan->pluck('user.id')->all());

        $this->assertSame(1, Leaderboard::rankOf($pk2, Leaderboard::RATING, 'PK'));
        $this->assertSame(2, Leaderboard::rankOf($pk2, Leaderboard::RATING, null));
        $this->assertNull(Leaderboard::rankOf($free, Leaderboard::RATING, null));
        $this->assertNull(Leaderboard::rankOf($noGames, Leaderboard::RATING, null));
    }

    public function test_best_time_boards_use_checked_solo_wins(): void
    {
        [$fast, $slow] = [$this->ranked(['country' => 'US']), $this->ranked(['country' => 'US'])];
        $this->soloWin($fast, Level::Advanced, 90000);
        $this->soloWin($fast, Level::Advanced, 70000); // best counts
        $this->soloWin($slow, Level::Advanced, 80000);
        $this->soloWin($slow, Level::Beginner, 5000);

        $board = Leaderboard::top('advanced', 'US');
        $this->assertSame([$fast->id, $slow->id], $board->pluck('user.id')->all());
        $this->assertSame([70000, 80000], $board->pluck('value')->all());
        $this->assertSame(2, Leaderboard::rankOf($slow, 'advanced', 'US'));
        $this->assertSame(1, Leaderboard::rankOf($slow, 'beginner', null));
    }

    public function test_rankings_page_is_public_on_qwarterz_and_absent_on_breeze(): void
    {
        $player = $this->ranked(['country' => 'PK', 'name' => 'Top Player']);
        $player->forceFill(['rating' => 1250, 'ranked_wins' => 2])->save();

        $this->get('/rankings?scope=world')->assertOk()->assertSee('Top Player')->assertSee('1250')->assertSee('See plans');
        $this->get('/rankings?scope=country&country=PK')->assertOk()->assertSee('Top Player');
        $this->get('/rankings?scope=country&country=US')->assertOk()->assertSee('Nobody is ranked here yet');
        $this->actingAs($player)->get('/rankings')->assertOk()->assertSee('Your rank: #1'); // own country by default

        $this->useEdition('breeze');
        $this->get('/rankings')->assertNotFound();
    }

    public function test_profile_shows_the_rank(): void
    {
        $player = $this->ranked(['country' => 'PK']);
        $player->forceFill(['rating' => 1250, 'ranked_wins' => 2])->save();

        $this->actingAs($player)->get('/profile')->assertOk()->assertSee('data-qz-rank-card', false)->assertSee('1250')->assertSee('#1');
        $this->actingAs(User::factory()->create())->get('/profile')->assertOk()->assertSee('Get ranked in your country');
    }
}
