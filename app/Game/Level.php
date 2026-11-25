<?php

namespace App\Game;

enum Level: string
{
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';
    case WorldRenown = 'world-renown';

    /** Quarter size N (each Quarter is N×N; the board is 3N×3N). */
    public function n(): int
    {
        return match ($this) {
            self::Beginner => 2,
            self::Intermediate => 3,
            self::Advanced => 5,
            self::WorldRenown => 7,
        };
    }

    /** A matched row within this many seconds of the previous one earns the bonus. */
    public function bonusSeconds(): int
    {
        return match ($this) {
            self::Beginner => 7,
            self::Intermediate => 12,
            self::Advanced => 21,
            self::WorldRenown => 30,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Beginner => 'Beginner',
            self::Intermediate => 'Intermediate',
            self::Advanced => 'Advanced',
            self::WorldRenown => 'World Renown',
        };
    }

    public function size(): int
    {
        return 3 * $this->n();
    }
}
