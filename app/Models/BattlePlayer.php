<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BattlePlayer extends Model
{
    public const INVITED = 'invited';

    public const JOINED = 'joined';

    public const DECLINED = 'declined';

    public const LEFT = 'left';

    /** Submitted a checked final result (solved, gave up or ran out of time). */
    public const DONE = 'done';

    protected $guarded = ['id'];

    protected $hidden = ['move_log'];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'rows' => 'integer',
            'moves' => 'integer',
            'solved' => 'boolean',
            'time_ms' => 'integer',
            'verified' => 'boolean',
            'place' => 'integer',
            'move_log' => 'array',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Battle, $this>
     */
    public function battle(): BelongsTo
    {
        return $this->belongsTo(Battle::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
