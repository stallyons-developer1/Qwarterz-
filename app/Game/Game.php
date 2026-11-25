<?php

namespace App\Game;

use InvalidArgumentException;

/**
 * Qwarterz game engine — PHP mirror of resources/js/game/engine.js.
 *
 * The server uses it to replay a player's move log from the seed and check the result
 * (points, moves, win). Both engines are tested against tests/fixtures/engine/cases.json.
 *
 * Cells hold a color id (0..7) or EMPTY. Color id i belongs to quarter QUARTERS[i]; the center
 * quarter (4) must end empty. See engine.js for the move format.
 */
final class Game
{
    public const EMPTY = -1;

    public const CENTER = 4;

    public const QUARTERS = [0, 1, 2, 3, 5, 6, 7, 8];

    public const ROW_POINTS = 300;

    public const BONUS_POINTS = 100;

    public readonly int $n;

    public readonly int $size;

    /** @var list<int> */
    public array $cells;

    public int $moves = 0;

    public int $points = 0;

    /** @var list<bool> One flag per quarter row (color id * n + row). */
    public array $scored;

    public int $lastMatchMs = 0;

    /**
     * Tests only: replaces the random scramble (fn (int $n, int $seed): list<int>) so a test can
     * start from a board it knows how to solve. Always null in the app.
     *
     * @var (\Closure(int, int): list<int>)|null
     */
    public static ?\Closure $scrambleUsing = null;

    public int $lastMs = 0;

    public bool $won = false;

    public ?int $finishedMs = null;

    /**
     * @param  list<int>  $cells
     */
    private function __construct(public readonly Level $level, array $cells)
    {
        $this->n = $level->n();
        $this->size = 3 * $this->n;
        $this->cells = self::checkCells($this->n, $cells);
        $this->scored = [];

        foreach (self::QUARTERS as $color => $quarter) {
            for ($r = 0; $r < $this->n; $r++) {
                $this->scored[$color * $this->n + $r] = $this->rowMatches($this->cells, $quarter, $r);
            }
        }
        ksort($this->scored);
        $this->won = $this->isSolved();
    }

    public static function start(Level $level, int $seed): self
    {
        return new self($level, self::scramble($level->n(), $seed));
    }

    /**
     * @param  list<int>  $cells
     */
    public static function fromCells(Level $level, array $cells): self
    {
        return new self($level, $cells);
    }

    /**
     * Plays a full move log from the seed. Throws InvalidMove on the first bad move.
     *
     * @param  list<array<string, mixed>>  $moves
     */
    public static function replay(Level $level, int $seed, array $moves): self
    {
        $game = self::start($level, $seed);
        foreach ($moves as $move) {
            $game->apply($move);
        }

        return $game;
    }

    /**
     * @return list<int>
     */
    public static function targetCells(int $n): array
    {
        $size = 3 * $n;
        $cells = [];
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                $cells[] = self::baseColor(intdiv($r, $n) * 3 + intdiv($c, $n));
            }
        }

        return $cells;
    }

    public static function baseColor(int $quarter): int
    {
        return $quarter === self::CENTER ? self::EMPTY : (int) array_search($quarter, self::QUARTERS, true);
    }

    /**
     * Random start: spheres shuffled across the 8 outer Quarters, center empty.
     *
     * @return list<int>
     */
    public static function scramble(int $n, int $seed): array
    {
        if (self::$scrambleUsing !== null) {
            return (self::$scrambleUsing)($n, $seed);
        }

        $rng = new Rng($seed);
        $target = self::targetCells($n);
        $positions = [];
        $colors = [];
        foreach ($target as $index => $color) {
            if ($color !== self::EMPTY) {
                $positions[] = $index;
                $colors[] = $color;
            }
        }

        $cells = array_fill(0, count($target), self::EMPTY);
        do {
            for ($i = count($colors) - 1; $i > 0; $i--) {
                $j = $rng->int($i + 1);
                [$colors[$i], $colors[$j]] = [$colors[$j], $colors[$i]];
            }
            foreach ($positions as $k => $p) {
                $cells[$p] = $colors[$k];
            }
        } while ($cells === $target);

        return $cells;
    }

    /**
     * @return list<int>
     */
    public static function quarterIndices(int $n, int $quarter): array
    {
        $size = 3 * $n;
        $top = intdiv($quarter, 3) * $n;
        $left = ($quarter % 3) * $n;
        $out = [];
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                $out[] = ($top + $r) * $size + $left + $c;
            }
        }

        return $out;
    }

    /**
     * Applies one move. On an invalid move nothing changes and InvalidMove is thrown.
     *
     * @param  array<string, mixed>  $move
     * @return list<array{quarter: int, row: int, points: int, bonus: bool}> rows matched by this move
     */
    public function apply(array $move): array
    {
        if ($this->won) {
            throw new InvalidMove('Game is already finished');
        }
        $ms = $move['ms'] ?? null;
        if (! is_int($ms) || $ms < $this->lastMs) {
            throw new InvalidMove('Bad move time');
        }

        $cells = match ($move['t'] ?? null) {
            'slide' => $this->slide($this->cells, $move),
            'spin' => $this->spin($this->cells, $move),
            'swap' => $this->swap($this->cells, $move),
            default => throw new InvalidMove('Unknown move'),
        };

        $this->cells = $cells;
        $this->moves++;
        $this->lastMs = $ms;

        $matched = [];
        foreach (self::QUARTERS as $color => $quarter) {
            for ($r = 0; $r < $this->n; $r++) {
                $key = $color * $this->n + $r;
                if ($this->scored[$key] || ! $this->rowMatches($cells, $quarter, $r)) {
                    continue;
                }
                $bonus = $ms - $this->lastMatchMs <= $this->level->bonusSeconds() * 1000;
                $points = self::ROW_POINTS + ($bonus ? self::BONUS_POINTS : 0);
                $this->scored[$key] = true;
                $this->points += $points;
                $matched[] = ['quarter' => $quarter, 'row' => $r, 'points' => $points, 'bonus' => $bonus];
            }
        }
        if ($matched !== []) {
            $this->lastMatchMs = $ms;
        }

        if ($this->isSolved()) {
            $this->won = true;
            $this->finishedMs = $ms;
        }

        return $matched;
    }

    public function isSolved(): bool
    {
        return $this->cells === self::targetCells($this->n);
    }

    /**
     * @return array{cells: list<int>, moves: int, points: int, won: bool, finishedMs: ?int}
     */
    public function summary(): array
    {
        return [
            'cells' => $this->cells,
            'moves' => $this->moves,
            'points' => $this->points,
            'won' => $this->won,
            'finishedMs' => $this->finishedMs,
        ];
    }

    // ------------------------------------------------------------------
    // Move mechanics (work on a copy of the cells)
    // ------------------------------------------------------------------

    /**
     * @param  list<int>  $cells
     * @param  array<string, mixed>  $move
     * @return list<int>
     */
    private function slide(array $cells, array $move): array
    {
        [$indices, $line] = $this->readLine($cells, $move);
        $dir = $move['dir'] ?? null;
        $steps = $move['steps'] ?? null;
        if ($dir !== 1 && $dir !== -1) {
            throw new InvalidMove('Bad direction');
        }
        if (! is_int($steps) || $steps < 1 || $steps > $this->size) {
            throw new InvalidMove('Bad steps');
        }

        $pos = $move['at'];
        if ($line[$pos] === self::EMPTY) {
            throw new InvalidMove('No sphere there');
        }
        $inside = fn (int $i): bool => $i >= 0 && $i < $this->size;

        for ($s = 0; $s < $steps; $s++) {
            $tail = $pos;
            while ($inside($tail - $dir) && $line[$tail - $dir] !== self::EMPTY) {
                $tail -= $dir;
            }
            $free = $pos;
            while ($inside($free) && $line[$free] !== self::EMPTY) {
                $free += $dir;
            }
            if (! $inside($free)) {
                throw new InvalidMove('Row is blocked');
            }
            for ($j = $free; $j !== $tail; $j -= $dir) {
                $line[$j] = $line[$j - $dir];
            }
            $line[$tail] = self::EMPTY;
            $pos += $dir;
        }

        foreach ($indices as $k => $index) {
            $cells[$index] = $line[$k];
        }

        return $cells;
    }

    /**
     * @param  list<int>  $cells
     * @param  array<string, mixed>  $move
     * @return list<int>
     */
    private function spin(array $cells, array $move): array
    {
        [$indices, $line] = $this->readLine($cells, $move);
        $deg = $move['deg'] ?? null;
        if ($deg !== 180 && $deg !== 360) {
            throw new InvalidMove('Bad spin angle');
        }

        $at = $move['at'];
        $n = $this->n;
        if ($line[$at] === self::EMPTY || $move['line'] < $n || $move['line'] >= 2 * $n) {
            throw new InvalidMove('Only a row inside the center can spin');
        }
        [$lo, $hi] = self::runBounds($line, $at);
        if ($hi <= $lo || $lo < $n || $hi >= 2 * $n) {
            throw new InvalidMove('Only a row inside the center can spin');
        }

        if ($deg === 180) {
            for ($i = $lo, $j = $hi; $i < $j; $i++, $j--) {
                [$line[$i], $line[$j]] = [$line[$j], $line[$i]];
            }
            foreach ($indices as $k => $index) {
                $cells[$index] = $line[$k];
            }
        }

        return $cells;
    }

    /**
     * @param  list<int>  $cells
     * @param  array<string, mixed>  $move
     * @return list<int>
     */
    private function swap(array $cells, array $move): array
    {
        $ok = fn ($q): bool => is_int($q) && $q >= 0 && $q <= 8 && $q !== self::CENTER;
        $a = $move['a'] ?? null;
        $b = $move['b'] ?? null;
        if (! $ok($a) || ! $ok($b) || $a === $b) {
            throw new InvalidMove('Pick two different outer Quarters');
        }

        $qa = self::quarterIndices($this->n, $a);
        $qb = self::quarterIndices($this->n, $b);
        foreach ($qa as $k => $ia) {
            $ib = $qb[$k];
            [$cells[$ia], $cells[$ib]] = [$cells[$ib], $cells[$ia]];
        }

        return $cells;
    }

    /**
     * @param  list<int>  $cells
     * @param  array<string, mixed>  $move
     * @return array{0: list<int>, 1: list<int>} line cell indices and their values
     */
    private function readLine(array $cells, array $move): array
    {
        $axis = $move['axis'] ?? null;
        $line = $move['line'] ?? null;
        $at = $move['at'] ?? null;
        if ($axis !== 'r' && $axis !== 'c') {
            throw new InvalidMove('Bad axis');
        }
        if (! is_int($line) || $line < 0 || $line >= $this->size) {
            throw new InvalidMove('Bad line');
        }
        if (! is_int($at) || $at < 0 || $at >= $this->size) {
            throw new InvalidMove('Bad position');
        }

        $indices = [];
        for ($i = 0; $i < $this->size; $i++) {
            $indices[] = $axis === 'r' ? $line * $this->size + $i : $i * $this->size + $line;
        }

        return [$indices, array_map(fn (int $index) => $cells[$index], $indices)];
    }

    /**
     * @param  list<int>  $line
     * @return array{0: int, 1: int}
     */
    private static function runBounds(array $line, int $at): array
    {
        $lo = $hi = $at;
        while ($lo > 0 && $line[$lo - 1] !== self::EMPTY) {
            $lo--;
        }
        while ($hi < count($line) - 1 && $line[$hi + 1] !== self::EMPTY) {
            $hi++;
        }

        return [$lo, $hi];
    }

    /**
     * @param  list<int>  $cells
     */
    private function rowMatches(array $cells, int $quarter, int $row): bool
    {
        $color = self::baseColor($quarter);
        $indices = self::quarterIndices($this->n, $quarter);
        for ($c = 0; $c < $this->n; $c++) {
            if ($cells[$indices[$row * $this->n + $c]] !== $color) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<int>  $cells
     * @return list<int>
     */
    private static function checkCells(int $n, array $cells): array
    {
        $size = 3 * $n;
        if (! array_is_list($cells) || count($cells) !== $size * $size) {
            throw new InvalidArgumentException('Bad board size');
        }
        $counts = array_fill(0, 8, 0);
        $empty = 0;
        foreach ($cells as $color) {
            if ($color === self::EMPTY) {
                $empty++;
            } elseif (is_int($color) && $color >= 0 && $color < 8) {
                $counts[$color]++;
            } else {
                throw new InvalidArgumentException('Bad cell value');
            }
        }
        if ($empty !== $n * $n || count(array_filter($counts, fn ($c) => $c !== $n * $n)) > 0) {
            throw new InvalidArgumentException('Bad sphere counts');
        }

        return $cells;
    }
}
