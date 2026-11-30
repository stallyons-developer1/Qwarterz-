<?php

namespace App\Rankings;

use App\Models\Battle;
use App\Models\BattlePlayer;
use App\Models\User;

/**
 * Elo rating from ranked Multiplayer duels (Q10 default). Everyone starts at 1200.
 * A win against a stronger player earns more; a draw moves both players toward each other.
 */
final class Rating
{
    public const START = 1200;

    public const K = 32;

    public const FLOOR = 100;

    /**
     * Applies the result of a finished ranked duel once. Called inside the battle's transaction.
     */
    public static function applyDuel(Battle $battle): void
    {
        if (! $battle->isDuel() || ! $battle->ranked || $battle->status !== Battle::FINISHED) {
            return;
        }

        $players = $battle->players()->whereIn('status', [BattlePlayer::JOINED, BattlePlayer::DONE])->get();
        if ($players->count() !== 2 || $players->contains(fn (BattlePlayer $p) => $p->rating_change !== null)) {
            return; // not a real duel, or already applied
        }

        [$a, $b] = [$players[0], $players[1]];
        $scoreA = match (true) {
            $battle->winner_id === $a->user_id => 1.0,
            $battle->winner_id === $b->user_id => 0.0,
            $a->verified && $b->verified => 0.5, // a real draw
            default => null,                       // nobody sent a board: no result
        };
        if ($scoreA === null) {
            return;
        }

        $userA = User::lockForUpdate()->findOrFail($a->user_id);
        $userB = User::lockForUpdate()->findOrFail($b->user_id);
        [$changeA, $changeB] = self::changes($userA->rating, $userB->rating, $scoreA);

        self::record($userA, $a, $changeA, $scoreA);
        self::record($userB, $b, $changeB, 1 - $scoreA);
    }

    /**
     * @return array{0: int, 1: int} rating changes for A and B
     */
    public static function changes(int $ratingA, int $ratingB, float $scoreA): array
    {
        $expectedA = 1 / (1 + 10 ** (($ratingB - $ratingA) / 400));
        $changeA = (int) round(self::K * ($scoreA - $expectedA));

        return [$changeA, -$changeA];
    }

    private static function record(User $user, BattlePlayer $player, int $change, float $score): void
    {
        $old = $user->rating;
        $new = max(self::FLOOR, $old + $change);
        $user->forceFill([
            'rating' => $new,
            'ranked_wins' => $user->ranked_wins + ($score === 1.0 ? 1 : 0),
            'ranked_losses' => $user->ranked_losses + ($score === 0.0 ? 1 : 0),
            'ranked_draws' => $user->ranked_draws + ($score === 0.5 ? 1 : 0),
        ])->save();
        $player->update(['rating_change' => $new - $old]);
    }
}
