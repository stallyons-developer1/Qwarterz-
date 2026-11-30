<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A player reported a chat line or direct message. The admin deletes the message, bans the sender
 * or dismisses the report.
 */
class Report extends Model
{
    public const OPEN = 'open';

    public const RESOLVED = 'resolved';

    protected $fillable = ['reporter_id', 'reported_user_id', 'message_id', 'body', 'reason'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /** Closes every open report about the same message (or this one if the message is gone). */
    public function resolve(string $resolution, User $admin): void
    {
        $query = self::where('status', self::OPEN);
        $this->message_id ? $query->where('message_id', $this->message_id) : $query->whereKey($this->id);

        $query->update([
            'status' => self::RESOLVED,
            'resolution' => $resolution,
            'resolved_by' => $admin->id,
            'resolved_at' => now(),
        ]);
    }
}
