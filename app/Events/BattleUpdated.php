<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Anything changed in a battle (players, progress, start, results): sends the full snapshot.
 */
class BattleUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function __construct(public int $battleId, public array $snapshot) {}

    public function broadcastOn(): array
    {
        return [new PresenceChannel('battle.'.$this->battleId)];
    }

    public function broadcastAs(): string
    {
        return 'battle';
    }

    public function broadcastWith(): array
    {
        return $this->snapshot;
    }
}
