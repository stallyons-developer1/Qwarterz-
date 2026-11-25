<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A duel challenge was sent, accepted, declined, cancelled or expired. Goes to one player's
 * private channel so the challenge pop-up can appear (or close) on any page.
 */
class ChallengeUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  array<string, mixed>  $challenge
     */
    public function __construct(public int $userId, public array $challenge) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'challenge';
    }

    public function broadcastWith(): array
    {
        return $this->challenge;
    }
}
