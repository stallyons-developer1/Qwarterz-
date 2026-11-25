<?php

namespace App\Models;

use App\Game\Level;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A board played by several players at once: a Multiplayer duel (2) or a Group game (3–21).
 * Every player gets the same seed, revealed when the battle starts.
 */
class Battle extends Model
{
    public const DUEL = 'duel';

    public const GROUP = 'group';

    public const PENDING = 'pending';

    public const WAITING = 'waiting';

    public const ACTIVE = 'active';

    public const FINISHED = 'finished';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'level' => Level::class,
            'seed' => 'integer',
            'max_players' => 'integer',
            'ranked' => 'boolean',
            'started_at' => 'datetime',
            'ends_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<BattlePlayer, $this>
     */
    public function players(): HasMany
    {
        return $this->hasMany(BattlePlayer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function winner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'winner_id');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function isDuel(): bool
    {
        return $this->mode === self::DUEL;
    }

    public function playerFor(User $user): ?BattlePlayer
    {
        return $this->players->firstWhere('user_id', $user->id);
    }

    /** Players who are (or were) in the game: not invited, declined or left before the start. */
    public function participants()
    {
        return $this->players->whereIn('status', [BattlePlayer::JOINED, BattlePlayer::DONE]);
    }
}
