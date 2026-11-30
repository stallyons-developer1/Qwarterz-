<?php

namespace App\Battles;

use App\Events\BattleUpdated;
use App\Events\ChallengeUpdated;
use App\Game\InvalidMove;
use App\Game\Level;
use App\Game\ResultCheck;
use App\Models\Battle;
use App\Models\BattlePlayer;
use App\Models\User;
use App\Rankings\Rating;
use App\Support\Edition;
use App\Support\Path;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;

/**
 * Rules for Multiplayer duels and Group games.
 *
 * Duel (Q7 default): first player to solve the board wins. Giving up = losing. If nobody solves it
 * before the time cap, the most (checked) points wins; equal points is a draw.
 * Group (Q8 default): the first player to solve wins; after that the others get a short window
 * to finish. Everyone is then ranked: solvers by time, then by points, then fewer moves.
 *
 * Progress sent during play is only for display. Results only count after the server replays
 * the player's move log (ResultCheck).
 */
class BattleService
{
    // ------------------------------------------------------------------
    // Duel challenges
    // ------------------------------------------------------------------

    public function challenge(User $host, User $opponent, Level $level): Battle
    {
        if ($host->is($opponent)) {
            throw new BattleError('You cannot challenge yourself.');
        }
        if ($opponent->isBanned() || ! $opponent->canUse('multiplayer')) {
            throw new BattleError("{$opponent->name} can't play Multiplayer right now.");
        }

        // one open challenge at a time per host
        Battle::where('host_id', $host->id)->where('status', Battle::PENDING)->get()
            ->each(fn (Battle $old) => $this->closeChallenge($old, Battle::CANCELLED));

        $battle = DB::transaction(function () use ($host, $opponent, $level) {
            $battle = Battle::create([
                'mode' => Battle::DUEL,
                'edition' => Edition::current()->value,
                'level' => $level,
                'seed' => random_int(1, 0xFFFFFFFF),
                'status' => Battle::PENDING,
                'host_id' => $host->id,
                'max_players' => 2,
                'ranked' => Edition::current()->hasPaidFeatures(),
            ]);
            $battle->players()->create(['user_id' => $host->id, 'status' => BattlePlayer::JOINED]);
            $battle->players()->create(['user_id' => $opponent->id, 'status' => BattlePlayer::INVITED]);

            return $battle;
        });

        Realtime::send(new ChallengeUpdated($opponent->id, $this->challengePayload($battle, $host)));

        return $battle;
    }

    // ------------------------------------------------------------------
    // Group rooms: create, join, leave, start (3–21 players)
    // ------------------------------------------------------------------

    public function createGroup(User $host, Level $level, int $maxPlayers): Battle
    {
        $min = config('qwarterz.battles.group_min_players');
        $max = config('qwarterz.battles.group_max_players');
        $this->leaveWaitingRooms($host);

        $battle = DB::transaction(function () use ($host, $level, $maxPlayers, $min, $max) {
            $battle = Battle::create([
                'mode' => Battle::GROUP,
                'edition' => Edition::current()->value,
                'level' => $level,
                'seed' => random_int(1, 0xFFFFFFFF),
                'status' => Battle::WAITING,
                'host_id' => $host->id,
                'max_players' => max($min, min($max, $maxPlayers)),
                'ranked' => false, // Group is not ranked nationally
            ]);
            $battle->players()->create(['user_id' => $host->id, 'status' => BattlePlayer::JOINED]);

            return $battle;
        });

        return $battle;
    }

    public function join(Battle $battle, User $user): void
    {
        $this->leaveWaitingRooms($user, except: $battle);

        DB::transaction(function () use ($battle, $user) {
            $battle = Battle::lockForUpdate()->findOrFail($battle->id);
            if ($battle->mode !== Battle::GROUP || $battle->status !== Battle::WAITING) {
                throw new BattleError('This group has already started or closed.');
            }
            if ($battle->edition !== Edition::current()->value) {
                throw new BattleError('This group is on another site.');
            }
            $player = $battle->players()->where('user_id', $user->id)->first();
            if ($player?->status === BattlePlayer::JOINED) {
                return;
            }
            $joined = $battle->players()->where('status', BattlePlayer::JOINED)->count();
            if ($joined >= $battle->max_players) {
                throw new BattleError('This group is full.');
            }
            $player
                ? $player->update(['status' => BattlePlayer::JOINED])
                : $battle->players()->create(['user_id' => $user->id, 'status' => BattlePlayer::JOINED]);
        });

        $this->broadcast($battle->refresh());
    }

    public function leave(Battle $battle, User $user): void
    {
        DB::transaction(function () use ($battle, $user) {
            $battle = Battle::lockForUpdate()->findOrFail($battle->id);
            $player = $battle->players()->where('user_id', $user->id)->first();
            if ($battle->status !== Battle::WAITING || $player?->status !== BattlePlayer::JOINED) {
                throw new BattleError('You can only leave a group before it starts.');
            }
            $player->update(['status' => BattlePlayer::LEFT]);

            if ($battle->host_id === $user->id) {
                $next = $battle->players()->where('status', BattlePlayer::JOINED)->oldest('updated_at')->first();
                $next
                    ? $battle->update(['host_id' => $next->user_id])
                    : $battle->update(['status' => Battle::CANCELLED, 'finished_at' => now()]);
            }
        });

        $this->broadcast($battle->refresh());
    }

    public function start(Battle $battle, User $user): void
    {
        DB::transaction(function () use ($battle, $user) {
            $battle = Battle::lockForUpdate()->findOrFail($battle->id);
            if ($battle->mode !== Battle::GROUP || $battle->status !== Battle::WAITING) {
                throw new BattleError('This group has already started.');
            }
            if ($battle->host_id !== $user->id) {
                throw new BattleError('Only the host can start the game.');
            }
            $min = config('qwarterz.battles.group_min_players');
            if ($battle->players()->where('status', BattlePlayer::JOINED)->count() < $min) {
                throw new BattleError("A group needs at least {$min} players.");
            }
            $this->begin($battle, config('qwarterz.battles.group_minutes'));
        });

        $this->broadcast($battle->refresh());
    }

    /** A player waits in one group room at a time. */
    protected function leaveWaitingRooms(User $user, ?Battle $except = null): void
    {
        Battle::where('mode', Battle::GROUP)
            ->where('status', Battle::WAITING)
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->whereHas('players', fn ($q) => $q->where('user_id', $user->id)->where('status', BattlePlayer::JOINED))
            ->get()
            ->each(fn (Battle $room) => $this->leave($room, $user));
    }

    // ------------------------------------------------------------------
    // Duel answers
    // ------------------------------------------------------------------

    public function accept(Battle $battle, User $user): Battle
    {
        $battle = DB::transaction(function () use ($battle, $user) {
            $battle = Battle::lockForUpdate()->findOrFail($battle->id);
            $player = $battle->players()->where('user_id', $user->id)->first();

            if ($battle->status !== Battle::PENDING || $player?->status !== BattlePlayer::INVITED) {
                throw new BattleError('This challenge is no longer open.');
            }
            if ($this->challengeExpired($battle)) {
                throw new BattleError('This challenge has expired.');
            }

            $player->update(['status' => BattlePlayer::JOINED]);
            $this->begin($battle, config('qwarterz.battles.duel_minutes'));

            return $battle;
        });

        $this->notifyChallenge($battle);
        $this->broadcast($battle);

        return $battle;
    }

    public function decline(Battle $battle, User $user): void
    {
        $player = $battle->players()->where('user_id', $user->id)->first();
        if ($battle->status !== Battle::PENDING || $player?->status !== BattlePlayer::INVITED) {
            throw new BattleError('This challenge is no longer open.');
        }
        $player->update(['status' => BattlePlayer::DECLINED]);
        $this->closeChallenge($battle, Battle::CANCELLED, 'declined');
    }

    public function cancel(Battle $battle, User $user): void
    {
        if ($battle->status !== Battle::PENDING || $battle->host_id !== $user->id) {
            throw new BattleError('This challenge is no longer open.');
        }
        $this->closeChallenge($battle, Battle::CANCELLED);
    }

    protected function closeChallenge(Battle $battle, string $status, ?string $reason = null): void
    {
        $battle->update(['status' => $status, 'finished_at' => now()]);
        $this->notifyChallenge($battle, $reason);
    }

    protected function notifyChallenge(Battle $battle, ?string $reason = null): void
    {
        $battle->load('players', 'host');
        $payload = $this->challengePayload($battle, $battle->host, $reason);
        foreach ($battle->players as $player) {
            Realtime::send(new ChallengeUpdated($player->user_id, $payload));
        }
    }

    public function challengeExpired(Battle $battle): bool
    {
        return $battle->status === Battle::PENDING
            && $battle->created_at->lt(now()->subSeconds(config('qwarterz.battles.challenge_seconds')));
    }

    /**
     * @return array<string, mixed>
     */
    public function challengePayload(Battle $battle, User $host, ?string $reason = null): array
    {
        return [
            'battleId' => $battle->id,
            'status' => $reason ?? $battle->status,
            'level' => $battle->level->value,
            'levelName' => $battle->level->label(),
            'host' => $host->presenceInfo(),
            'url' => Path::route('battles.show', $battle),
            'acceptUrl' => Path::route('battles.accept', $battle),
            'declineUrl' => Path::route('battles.decline', $battle),
            'expiresAt' => $battle->created_at->addSeconds(config('qwarterz.battles.challenge_seconds'))->getTimestampMs(),
        ];
    }

    // ------------------------------------------------------------------
    // Playing
    // ------------------------------------------------------------------

    /** Starts the clock (after a short countdown) for everyone who joined. */
    protected function begin(Battle $battle, int $minutes): void
    {
        $start = now()->addSeconds(config('qwarterz.battles.countdown_seconds'));
        $battle->update([
            'status' => Battle::ACTIVE,
            'started_at' => $start,
            'ends_at' => $start->copy()->addMinutes($minutes),
        ]);
    }

    /** Live progress for the scoreboard (display only, not trusted). */
    public function progress(Battle $battle, User $user, int $points, int $rows, int $moves): void
    {
        $player = $this->activePlayer($battle, $user);
        $player->update(['points' => $points, 'rows' => $rows, 'moves' => $moves]);
        $this->broadcast($battle);
    }

    /**
     * The player's final board: solved, or not solved when they give up / time runs out.
     *
     * @param  list<array<string, mixed>>  $moves
     */
    public function submit(Battle $battle, User $user, array $moves, bool $final): BattlePlayer
    {
        [$battle, $player] = DB::transaction(function () use ($battle, $user, $moves, $final) {
            $battle = Battle::lockForUpdate()->findOrFail($battle->id);
            $player = $battle->players()->where('user_id', $user->id)->first();

            $lateDuelLoser = $battle->status === Battle::FINISHED && $battle->isDuel();
            if (! $player || $player->status !== BattlePlayer::JOINED || ($battle->status !== Battle::ACTIVE && ! $lateDuelLoser)) {
                throw new BattleError('This game is not running.');
            }
            if (now()->lt($battle->started_at)) {
                throw new BattleError('The game has not started yet.');
            }
            if (now()->gt($battle->ends_at->copy()->addSeconds(config('qwarterz.battles.submit_grace_seconds')))) {
                throw new BattleError('Time is up for this game.');
            }

            $result = ResultCheck::replay($battle->level, $battle->seed, $moves, $battle->started_at);
            if (! $result['solved'] && ! $final) {
                throw new InvalidMove('The board is not solved');
            }

            $player->update([
                'status' => BattlePlayer::DONE,
                'solved' => $result['solved'],
                'points' => $result['points'],
                'moves' => $result['moves'],
                'time_ms' => $result['time_ms'],
                'verified' => true,
                'move_log' => $moves,
                'finished_at' => now(),
            ]);

            if ($battle->status === Battle::ACTIVE) {
                $this->afterSubmit($battle, $player);
            }

            return [$battle, $player];
        });

        $this->broadcast($battle);

        return $player;
    }

    protected function afterSubmit(Battle $battle, BattlePlayer $player): void
    {
        $battle->load('players');
        $stillPlaying = $battle->players->where('status', BattlePlayer::JOINED);

        if ($battle->isDuel()) {
            $gaveUp = ! $player->solved && now()->lt($battle->ends_at->copy()->subSeconds(5));
            if ($player->solved) {
                $this->finalize($battle, winnerId: $player->user_id);
            } elseif ($gaveUp && $stillPlaying->isNotEmpty()) {
                $this->finalize($battle, winnerId: $stillPlaying->first()->user_id);
            } elseif ($stillPlaying->isEmpty()) {
                $this->finalize($battle);
            }

            return;
        }

        // Group: first solver wins; the others get a short window to finish.
        if ($player->solved && ! $battle->winner_id) {
            $window = now()->addSeconds(config('qwarterz.battles.finish_window_seconds'));
            $battle->update([
                'winner_id' => $player->user_id,
                'ends_at' => $battle->ends_at->lt($window) ? $battle->ends_at : $window,
            ]);
        }
        if ($stillPlaying->isEmpty()) {
            $this->finalize($battle);
        }
    }

    /**
     * Ends the battle and ranks everyone 1st to last.
     */
    public function finalize(Battle $battle, ?int $winnerId = null): void
    {
        $winnerId ??= $battle->winner_id; // Group: the first solver stays 1st
        $battle->load('players');
        $players = $battle->participants()->sort(function (BattlePlayer $a, BattlePlayer $b) use ($winnerId) {
            return [
                $winnerId !== null && $b->user_id === $winnerId,
                $b->solved,
                $a->solved ? $a->time_ms : 0,
                $b->verified ? $b->points : 0,
                $a->moves,
            ] <=> [
                $winnerId !== null && $a->user_id === $winnerId,
                $a->solved,
                $b->solved ? $b->time_ms : 0,
                $a->verified ? $a->points : 0,
                $b->moves,
            ];
        })->values();

        foreach ($players as $i => $player) {
            $player->update(['place' => $i + 1]);
        }

        $winnerId ??= $this->winnerByPoints($players->all());

        $battle->update([
            'status' => Battle::FINISHED,
            'finished_at' => now(),
            'winner_id' => $winnerId,
        ]);

        Rating::applyDuel($battle); // national ranking (ranked duels only)
    }

    /**
     * @param  list<BattlePlayer>  $ranked
     */
    protected function winnerByPoints(array $ranked): ?int
    {
        $first = $ranked[0] ?? null;
        $second = $ranked[1] ?? null;
        if (! $first || ! $first->verified) {
            return null;
        }
        if ($first->solved) {
            return $first->user_id;
        }
        if ($second && $second->verified && ! $second->solved && $second->points === $first->points) {
            return null; // draw
        }

        return $first->user_id;
    }

    protected function activePlayer(Battle $battle, User $user): BattlePlayer
    {
        $player = $battle->players()->where('user_id', $user->id)->first();
        if ($battle->status !== Battle::ACTIVE || $player?->status !== BattlePlayer::JOINED) {
            throw new BattleError('This game is not running.');
        }

        return $player;
    }

    // ------------------------------------------------------------------
    // Housekeeping (scheduler: battles:tidy every minute, and on page load)
    // ------------------------------------------------------------------

    /** Expires old challenges and ends games whose time ran out. Returns true if it changed. */
    public function settle(Battle $battle): bool
    {
        if ($this->challengeExpired($battle)) {
            $this->closeChallenge($battle, Battle::CANCELLED, 'expired');

            return true;
        }

        $deadline = $battle->ends_at?->copy()->addSeconds(config('qwarterz.battles.submit_grace_seconds'));
        if ($battle->status === Battle::ACTIVE && $deadline && now()->gt($deadline)) {
            DB::transaction(function () use ($battle) {
                $locked = Battle::lockForUpdate()->find($battle->id);
                if ($locked->status === Battle::ACTIVE) {
                    $this->finalize($locked);
                }
            });
            $this->broadcast($battle->refresh());

            return true;
        }

        return false;
    }

    public function tidy(): int
    {
        $changed = 0;
        Battle::whereIn('status', [Battle::PENDING, Battle::ACTIVE])->get()
            ->each(function (Battle $battle) use (&$changed) {
                $changed += (int) $this->settle($battle);
            });

        // group rooms nobody started within 2 hours
        $changed += Battle::where('status', Battle::WAITING)
            ->where('updated_at', '<', now()->subHours(2))
            ->update(['status' => Battle::CANCELLED, 'finished_at' => now()]);

        return $changed;
    }

    // ------------------------------------------------------------------
    // Snapshot for the browser
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function snapshot(Battle $battle): array
    {
        $battle->loadMissing('players.user');
        $live = in_array($battle->status, [Battle::ACTIVE, Battle::FINISHED], true);

        return [
            'id' => $battle->id,
            'mode' => $battle->mode,
            'level' => $battle->level->value,
            'levelName' => $battle->level->label(),
            'status' => $battle->status,
            'ranked' => $battle->ranked,
            'hostId' => $battle->host_id,
            'maxPlayers' => $battle->max_players,
            'minPlayers' => $battle->isDuel() ? 2 : config('qwarterz.battles.group_min_players'),
            'winnerId' => $battle->winner_id,
            'seed' => $live ? $battle->seed : null,
            'startedAt' => $battle->started_at?->getTimestampMs(),
            'endsAt' => $battle->ends_at?->getTimestampMs(),
            'serverNow' => now()->getTimestampMs(),
            'players' => $battle->players
                ->whereNotIn('status', [BattlePlayer::DECLINED])
                ->map(fn (BattlePlayer $p) => [
                    'id' => $p->user_id,
                    'name' => $p->user->name,
                    'avatar' => $p->user->avatarUrl(),
                    'country' => $p->user->country,
                    'status' => $p->status,
                    'points' => $p->points,
                    'rows' => $p->rows,
                    'moves' => $p->moves,
                    'solved' => $p->solved,
                    'timeMs' => $p->time_ms,
                    'verified' => $p->verified,
                    'place' => $p->place,
                    'ratingChange' => $p->rating_change,
                ])->values()->all(),
        ];
    }

    public function broadcast(Battle $battle, bool $toOthers = false): void
    {
        $battle->unsetRelation('players');
        Realtime::send(new BattleUpdated($battle->id, $this->snapshot($battle)), $toOthers);
    }
}
