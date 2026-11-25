<?php

namespace App\Http\Controllers;

use App\Game\Level;
use App\Models\Battle;
use App\Models\BattlePlayer;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LobbyController extends Controller
{
    /** Multiplayer lobby: who is online, challenge someone, recent duels. */
    public function multiplayer(Request $request): View
    {
        $user = $request->user();

        $recent = BattlePlayer::with(['battle.players.user'])
            ->where('user_id', $user->id)
            ->whereHas('battle', fn ($q) => $q->where('mode', Battle::DUEL)->where('status', Battle::FINISHED))
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (BattlePlayer $me) => [
                'battle' => $me->battle,
                'me' => $me,
                'opponent' => $me->battle->players->firstWhere('user_id', '!=', $user->id),
            ]);

        return view('lobby.multiplayer', [
            'levels' => Level::cases(),
            'recent' => $recent,
        ]);
    }
}
