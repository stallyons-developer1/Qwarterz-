<?php

namespace App\Models;

use App\Game\Level;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Dash Contest: registration until starts_at, then every paid entrant plays the same boards
 * (one per seed) once each until ends_at. Ranked by boards solved, total time, points.
 */
class Contest extends Model
{
    public const OPEN = 'open';

    public const RUNNING = 'running';

    public const FINISHED = 'finished';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'title', 'description', 'level', 'entry_fee', 'prizes', 'min_players', 'starts_at', 'ends_at', 'seeds',
    ];

    /** The boards stay secret until a player presses Start. */
    protected $hidden = ['seeds'];

    protected function casts(): array
    {
        return [
            'level' => Level::class,
            'entry_fee' => 'integer',
            'prizes' => 'array',
            'min_players' => 'integer',
            'seeds' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ContestEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(ContestEntry::class);
    }

    /**
     * @return HasMany<ContestEntry, $this>
     */
    public function paidEntries(): HasMany
    {
        return $this->entries()->where('status', ContestEntry::PAID);
    }

    public function games(): int
    {
        return count($this->seeds);
    }

    public function seedFor(int $number): int
    {
        return (int) $this->seeds[$number - 1];
    }

    public function isOpenForEntries(): bool
    {
        return $this->status === self::OPEN && $this->starts_at->isFuture();
    }

    /** Running and the play window has not closed yet. */
    public function isPlayable(): bool
    {
        return $this->status === self::RUNNING && $this->ends_at->isFuture();
    }

    public function prizePool(): int
    {
        return array_sum($this->prizes);
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::OPEN => $this->starts_at->isFuture() ? 'Open for entries' : 'Starting',
            self::RUNNING => $this->ends_at->isFuture() ? 'Playing now' : 'Counting results',
            self::FINISHED => 'Finished',
            self::CANCELLED => 'Cancelled',
            default => ucfirst($this->status),
        };
    }
}
