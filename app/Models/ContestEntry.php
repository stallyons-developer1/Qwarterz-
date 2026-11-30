<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One player's place in a contest: payment, their games, totals, final place and prize payout.
 */
class ContestEntry extends Model
{
    public const PENDING = 'pending';   // sent to Stripe Checkout, not paid yet

    public const PAID = 'paid';

    public const REFUNDED = 'refunded';

    public const EXPIRED = 'expired';   // never paid before registration closed

    public const PAYOUT_PENDING = 'pending';

    public const PAYOUT_PAID = 'paid';

    protected $fillable = ['contest_id', 'user_id', 'status', 'amount'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'solved' => 'integer',
            'total_time_ms' => 'integer',
            'total_points' => 'integer',
            'place' => 'integer',
            'prize' => 'integer',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
            'completed_at' => 'datetime',
            'payout_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Contest, $this>
     */
    public function contest(): BelongsTo
    {
        return $this->belongsTo(Contest::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ContestGame, $this>
     */
    public function games(): HasMany
    {
        return $this->hasMany(ContestGame::class)->orderBy('number');
    }

    public function isPaid(): bool
    {
        return $this->status === self::PAID;
    }
}
