<?php

namespace App\Http\Controllers;

use App\Game\Level;
use App\Models\SoloGame;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HistoryController extends Controller
{
    /**
     * The player's Solo history and personal best (lowest time) per level.
     */
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        $bests = [];
        foreach (Level::cases() as $level) {
            $best = $user->soloGames()
                ->where('level', $level->value)
                ->where('status', SoloGame::WON)
                ->orderBy('time_ms')
                ->first(['id', 'time_ms', 'moves', 'points', 'finished_at']);
            $bests[$level->value] = $best;
        }

        $games = $user->soloGames()
            ->whereIn('status', [SoloGame::WON, SoloGame::ABANDONED, SoloGame::REJECTED])
            ->latest('finished_at')
            ->paginate(20, ['id', 'level', 'status', 'moves', 'points', 'time_ms', 'finished_at']);

        return view('history', [
            'bests' => $bests,
            'games' => $games,
            'wins' => $user->soloGames()->where('status', SoloGame::WON)->count(),
        ]);
    }
}
