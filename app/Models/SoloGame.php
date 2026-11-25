<?php

namespace App\Models;

use App\Game\Level;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Solo board for a logged-in player. The server picks the seed when the board is shown;
 * the result only counts after the server replays the move log (status "won").
 */
class SoloGame extends Model
{
    public const PLAYING = 'playing';

    public const WON = 'won';

    public const ABANDONED = 'abandoned';

    public const REJECTED = 'rejected';

    protected $fillable = ['level', 'seed', 'status'];

    protected $hidden = ['move_log'];

    protected function casts(): array
    {
        return [
            'level' => Level::class,
            'seed' => 'integer',
            'moves' => 'integer',
            'points' => 'integer',
            'time_ms' => 'integer',
            'move_log' => 'array',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
