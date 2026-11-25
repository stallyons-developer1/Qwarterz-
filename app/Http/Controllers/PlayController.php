<?php

namespace App\Http\Controllers;

use App\Game\Level;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PlayController extends Controller
{
    /**
     * Solo board. The server picks the seed, so later (M5) it can replay and check the result.
     */
    public function __invoke(Request $request, Level $level): View
    {
        $seed = app()->isLocal() && $request->filled('seed')
            ? (int) $request->integer('seed') & 0xFFFFFFFF
            : random_int(1, 0xFFFFFFFF);

        return view('game.play', [
            'level' => $level,
            'config' => [
                'level' => $level->value,
                'seed' => $seed,
            ],
        ]);
    }
}
