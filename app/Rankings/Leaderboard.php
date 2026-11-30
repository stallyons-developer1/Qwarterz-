<?php

namespace App\Rankings;

use App\Game\Level;
use App\Models\SoloGame;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * National ranking boards (Q10 default). Only players with an active Ranked plan appear.
 *   - "rating": Elo rating from ranked Multiplayer duels (players with at least one ranked duel)
 *   - one board per level: best (lowest) checked Solo time
 * Every board can be national (one country) or worldwide (country = null).
 */
final class Leaderboard
{
    public const RATING = 'rating';

    /**
     * @return list<string>
     */
    public static function boards(): array
    {
        return [self::RATING, ...array_map(fn (Level $l) => $l->value, Level::cases())];
    }

    public static function label(string $board): string
    {
        return $board === self::RATING ? 'Multiplayer rating' : Level::from($board)->label().' best time';
    }

    /** Players who can be ranked: an active Ranked plan. */
    public static function eligible(): Builder
    {
        return User::query()
            ->whereNull('banned_at')
            ->whereHas('subscriptions', fn ($q) => $q->where('type', 'ranked')->active());
    }

    /**
     * Top players, with ranks (equal values share a rank).
     *
     * @return Collection<int, array{rank: int, user: User, value: int}>
     */
    public static function top(string $board, ?string $country, int $limit = 100): Collection
    {
        $rows = self::query($board, $country)->limit($limit)->get();

        $rank = 0;
        $previous = null;

        return $rows->values()->map(function (User $user, int $i) use (&$rank, &$previous) {
            $value = (int) $user->board_value;
            if ($value !== $previous) {
                $rank = $i + 1;
                $previous = $value;
            }

            return ['rank' => $rank, 'user' => $user, 'value' => $value];
        });
    }

    /** A player's place on a board, or null when they are not on it. */
    public static function rankOf(User $user, string $board, ?string $country): ?int
    {
        $mine = self::query($board, $country)->whereKey($user->id)->first();
        if (! $mine) {
            return null;
        }

        $better = self::query($board, $country, ordered: false)
            ->where(
                $board === self::RATING ? 'users.rating' : 'best.best_ms',
                $board === self::RATING ? '>' : '<',
                $mine->board_value,
            )
            ->count();

        return $better + 1;
    }

    /** How many players are on a board. */
    public static function count(string $board, ?string $country): int
    {
        return self::query($board, $country, ordered: false)->count();
    }

    protected static function query(string $board, ?string $country, bool $ordered = true): Builder
    {
        $query = self::eligible()
            ->when($country, fn ($q) => $q->where('users.country', $country));

        if ($board === self::RATING) {
            $query->select('users.*')
                ->selectRaw('users.rating as board_value')
                ->whereRaw('(users.ranked_wins + users.ranked_losses + users.ranked_draws) > 0');
            if ($ordered) {
                $query->orderByDesc('users.rating')->orderBy('users.id');
            }

            return $query;
        }

        $level = Level::from($board);
        $best = SoloGame::query()
            ->selectRaw('user_id, MIN(time_ms) as best_ms')
            ->where('level', $level->value)
            ->where('status', SoloGame::WON)
            ->groupBy('user_id');

        $query->joinSub($best, 'best', 'best.user_id', '=', 'users.id')
            ->select('users.*')
            ->selectRaw('best.best_ms as board_value');
        if ($ordered) {
            $query->orderBy('best.best_ms')->orderBy('users.id');
        }

        return $query;
    }
}
