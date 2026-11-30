<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One board of a contest entry. Created when the player presses Start (the server clock starts then).
 */
class ContestGame extends Model
{
    public const PLAYING = 'playing';

    public const WON = 'won';

    public const GAVE_UP = 'gave_up';

    public const REJECTED = 'rejected';   // the move log failed the server check

    public const EXPIRED = 'expired';     // still unsolved when the contest window closed

    protected $fillable = ['number', 'status', 'started_at'];

    protected $hidden = ['move_log'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'time_ms' => 'integer',
            'moves' => 'integer',
            'points' => 'integer',
            'move_log' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ContestEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(ContestEntry::class, 'contest_entry_id');
    }

    public function isDone(): bool
    {
        return $this->status !== self::PLAYING;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::PLAYING => 'Playing',
            self::WON => 'Solved',
            self::GAVE_UP => 'Gave up',
            self::REJECTED => 'Not counted',
            self::EXPIRED => 'Time ran out',
            default => ucfirst($this->status),
        };
    }
}
