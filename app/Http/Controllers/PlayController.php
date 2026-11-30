<?php

namespace App\Http\Controllers;

use App\Game\Level;
use App\Models\Ad;
use App\Models\SoloGame;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PlayController extends Controller
{
    /**
     * Solo board. The server picks the seed. For logged-in players a SoloGame is stored so the
     * result can be replayed and checked when the board is finished. Guests can play, but
     * nothing is saved.
     */
    public function __invoke(Request $request, Level $level): View
    {
        $seed = app()->isLocal() && $request->filled('seed')
            ? (int) $request->integer('seed') & 0xFFFFFFFF
            : random_int(1, 0xFFFFFFFF);

        $config = [
            'level' => $level->value,
            'seed' => $seed,
            'loggedIn' => false,
            // result screens load one ad when they open (Qwarterz.com, not for No Ads subscribers)
            'adUrl' => Ad::showTo($request->user()) ? route('ads.slot') : null,
        ];

        if ($user = $request->user()) {
            $game = $user->soloGames()->create([
                'level' => $level,
                'seed' => $seed,
                'status' => SoloGame::PLAYING,
            ]);

            $config = [
                ...$config,
                'loggedIn' => true,
                'bestMs' => $user->bestTime($level),
                'finishUrl' => route('solo-games.finish', $game),
                'abandonUrl' => route('solo-games.abandon', $game),
            ];
        }

        return view('game.play', ['level' => $level, 'config' => $config]);
    }
}
