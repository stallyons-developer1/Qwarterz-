<?php

namespace App\Http\Controllers;

use App\Game\Level;
use App\Models\Battle;
use App\Models\BattlePlayer;
use App\Support\Edition;
use App\Support\Path;
use Illuminate\Http\JsonResponse;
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

    /** Group lobby: open rooms on this site, create a room, recent group games. */
    public function group(Request $request): View
    {
        $recent = BattlePlayer::with(['battle'])
            ->where('user_id', $request->user()->id)
            ->whereNotNull('place')
            ->whereHas('battle', fn ($q) => $q->where('mode', Battle::GROUP)->where('status', Battle::FINISHED))
            ->latest('id')
            ->limit(10)
            ->get();

        return view('lobby.group', [
            'levels' => Level::cases(),
            'rooms' => $this->openRooms(),
            'recent' => $recent,
            'min' => config('qwarterz.battles.group_min_players'),
            'max' => config('qwarterz.battles.group_max_players'),
        ]);
    }

    /** Open rooms as JSON (the lobby refreshes the list every few seconds). */
    public function rooms(): JsonResponse
    {
        return response()->json($this->openRooms());
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function openRooms(): array
    {
        return Battle::with(['host', 'players' => fn ($q) => $q->where('status', BattlePlayer::JOINED)])
            ->where('mode', Battle::GROUP)
            ->where('status', Battle::WAITING)
            ->where('edition', Edition::current()->value)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (Battle $b) => [
                'id' => $b->id,
                'url' => Path::route('battles.show', $b),
                'joinUrl' => Path::route('battles.join', $b),
                'level' => $b->level->label(),
                'host' => $b->host->name,
                'players' => $b->players->count(),
                'maxPlayers' => $b->max_players,
            ])->all();
    }
}
