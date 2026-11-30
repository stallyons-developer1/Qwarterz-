<?php

use App\Models\Battle;
use App\Models\BattlePlayer;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Challenges and direct messages for one player.
Broadcast::channel('user.{id}', fn (User $user, int $id) => $user->id === $id);

// Everyone who can play Multiplayer or Group and has the site open ("see other active players").
// (Breeze Qwarterz shares the Pusher app; its channels start with "breeze.".)
Broadcast::channel('online', fn (User $user) => $user->canUse('multiplayer') || $user->canUse('group') ? $user->presenceInfo() : false);

// Players of one battle (scoreboard + in-game chat).
Broadcast::channel('battle.{battle}', function (User $user, Battle $battle) {
    $inGame = $battle->players()
        ->where('user_id', $user->id)
        ->whereIn('status', [BattlePlayer::INVITED, BattlePlayer::JOINED, BattlePlayer::DONE])
        ->exists();

    return $inGame ? $user->presenceInfo() : false;
});
