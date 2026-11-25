<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A direct message (recipient_id) or an in-game chat line (battle_id).
 */
class Message extends Model
{
    protected $fillable = ['sender_id', 'recipient_id', 'battle_id', 'body'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /** Shape sent to the browser. */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'senderId' => $this->sender_id,
            'senderName' => $this->sender?->name,
            'senderAvatar' => $this->sender?->avatarUrl(),
            'recipientId' => $this->recipient_id,
            'battleId' => $this->battle_id,
            'at' => $this->created_at?->toIso8601String(),
        ];
    }
}
