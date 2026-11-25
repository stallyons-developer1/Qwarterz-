<?php

namespace App\Game;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Checks a board on the server: replays the move log from the seed with the PHP engine and makes
 * sure the timing is possible. Throws InvalidMove with a reason when the result can't count.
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
     * A finished (solved) board — Solo, and the winner of a battle.
     *
     * @param  list<array<string, mixed>>  $moves
     * @return array{moves: int, points: int, time_ms: int}
     */
    public static function verify(Level $level, int $seed, array $moves, ?DateTimeInterface $issuedAt = null): array
    {
        if ($moves === []) {
            throw new InvalidMove('Bad move log');
        }

        $result = self::replay($level, $seed, $moves, $issuedAt);

        if (! $result['solved']) {
            throw new InvalidMove('The board is not solved');
        }

        return ['moves' => $result['moves'], 'points' => $result['points'], 'time_ms' => $result['time_ms']];
    }

    /**
     * Any board, solved or not (battle players who ran out of time or gave up). An empty log is 0 points.
     *
     * @param  list<array<string, mixed>>  $moves
     * @return array{solved: bool, moves: int, points: int, time_ms: ?int}
     */
    public static function replay(Level $level, int $seed, array $moves, ?DateTimeInterface $issuedAt = null): array
    {
        if (count($moves) > self::MAX_MOVES || ! array_is_list($moves)) {
            throw new InvalidMove('Bad move log');
        }

        $game = Game::replay($level, $seed, $moves);
        $lastMs = $moves === [] ? 0 : $game->lastMs;

        if ($lastMs < $game->moves * self::MIN_MS_PER_MOVE) {
            throw new InvalidMove('Moves are too fast');
        }

        if ($issuedAt !== null) {
            $serverMs = now()->getTimestampMs() - Carbon::instance($issuedAt)->getTimestampMs();
            if ($lastMs > $serverMs + self::CLOCK_SLACK_MS) {
                throw new InvalidMove('Time does not match the server clock');
            }
        }

        return [
            'solved' => $game->won,
            'moves' => $game->moves,
            'points' => $game->points,
            'time_ms' => $game->won ? (int) $game->finishedMs : null,
        ];
    }
}
