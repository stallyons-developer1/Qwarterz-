<?php

namespace App\Http\Controllers;

use App\Game\InvalidMove;
use App\Game\ResultCheck;
use App\Models\SoloGame;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SoloGameController extends Controller
{
    /**
     * The player finished the board: replay the moves on the server and save the result.
     */
    public function finish(Request $request, SoloGame $soloGame): JsonResponse
    {
        abort_unless($soloGame->user_id === $request->user()->id, 403);

        if ($soloGame->status !== SoloGame::PLAYING) {
            return response()->json(['message' => 'This board was already finished.'], 409);
        }

        $data = $request->validate([
            'moves' => ['required', 'array', 'max:'.ResultCheck::MAX_MOVES],
            'moves.*' => ['required', 'array'],
        ]);

        try {
            $result = ResultCheck::verify($soloGame->level, $soloGame->seed, $data['moves'], $soloGame->created_at);
        } catch (InvalidMove $e) {
            $soloGame->forceFill([
                'status' => SoloGame::REJECTED,
                'rejection' => $e->getMessage(),
                'finished_at' => now(),
            ])->save();

            return response()->json(['message' => 'This result could not be checked: '.$e->getMessage()], 422);
        }

        $previousBest = $request->user()->bestTime($soloGame->level);

        $soloGame->forceFill([
            'status' => SoloGame::WON,
            'moves' => $result['moves'],
            'points' => $result['points'],
            'time_ms' => $result['time_ms'],
            'move_log' => $data['moves'],
            'finished_at' => now(),
        ])->save();

        return response()->json([
            'saved' => true,
            'result' => $result,
            'bestMs' => min($previousBest ?? PHP_INT_MAX, $result['time_ms']),
            'isBest' => $previousBest === null || $result['time_ms'] < $previousBest,
        ]);
    }

    /**
     * The player gave up on this board (new board / change level).
     */
    public function abandon(Request $request, SoloGame $soloGame): JsonResponse
    {
        abort_unless($soloGame->user_id === $request->user()->id, 403);

        if ($soloGame->status === SoloGame::PLAYING) {
            $soloGame->forceFill(['status' => SoloGame::ABANDONED, 'finished_at' => now()])->save();
        }

        return response()->json(['status' => $soloGame->status]);
    }
}
