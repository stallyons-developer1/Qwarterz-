<?php

namespace App\Game;

/**
 * Seeded random numbers (mulberry32), bit-for-bit identical to resources/js/game/rng.js.
 */
final class Rng
{
    private const MASK = 0xFFFFFFFF;

    private int $state;

    public function __construct(int $seed)
    {
        $this->state = $seed & self::MASK;
    }

    /** Next unsigned 32-bit integer. */
    public function next(): int
    {
        $a = $this->state = ($this->state + 0x6D2B79F5) & self::MASK;
        $t = self::imul($a ^ ($a >> 15), 1 | $a);
        $t = (($t + self::imul($t ^ ($t >> 7), 61 | $t)) & self::MASK) ^ $t;

        return ($t ^ ($t >> 14)) & self::MASK;
    }

    /** Integer in [0, n). */
    public function int(int $n): int
    {
        return $this->next() % $n;
    }

    /** 32-bit multiply, like JavaScript's Math.imul (result as unsigned). */
    private static function imul(int $a, int $b): int
    {
        $a &= self::MASK;
        $b &= self::MASK;
        $low = ($a & 0xFFFF) * ($b & 0xFFFF);
        $cross = ((($a >> 16) * ($b & 0xFFFF)) + (($a & 0xFFFF) * ($b >> 16))) & 0xFFFF;

        return ($low + ($cross << 16)) & self::MASK;
    }
}
