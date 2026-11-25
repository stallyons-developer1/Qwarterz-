<?php

namespace App\Game;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Checks a finished board on the server: replays the move log from the seed with the PHP engine
 * and makes sure the timing is possible. Used for Solo now, and later for Multiplayer, Group,
 * rankings and contests. Throws InvalidMove with a reason when the result can't count.
 */
final class ResultCheck
{
    /** Most moves we accept for one board (protects the server from huge logs). */
    public const MAX_MOVES = 20000;

    /** Fastest believable pace: average milliseconds per move. */
    public const MIN_MS_PER_MOVE = 100;

    /** Allowed clock difference between the player's device and the server. */
    public const CLOCK_SLACK_MS = 5000;

    /**
     * @param  list<array<string, mixed>>  $moves
     * @return array{moves: int, points: int, time_ms: int}
     */
    public static function verify(Level $level, int $seed, array $moves, ?DateTimeInterface $issuedAt = null): array
    {
        if ($moves === [] || count($moves) > self::MAX_MOVES || ! array_is_list($moves)) {
            throw new InvalidMove('Bad move log');
        }

        $game = Game::replay($level, $seed, $moves);

        if (! $game->won) {
            throw new InvalidMove('The board is not solved');
        }

        $time = (int) $game->finishedMs;

        if ($time < $game->moves * self::MIN_MS_PER_MOVE) {
            throw new InvalidMove('Moves are too fast');
        }

        if ($issuedAt !== null) {
            $serverMs = now()->getTimestampMs() - Carbon::instance($issuedAt)->getTimestampMs();
            if ($time > $serverMs + self::CLOCK_SLACK_MS) {
                throw new InvalidMove('Time does not match the server clock');
            }
        }

        return ['moves' => $game->moves, 'points' => $game->points, 'time_ms' => $time];
    }
}
