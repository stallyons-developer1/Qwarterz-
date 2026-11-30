<?php

namespace App\Http\Controllers;

use App\Models\BattlePlayer;
use App\Models\Message;
use App\Models\Report;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Report" on a chat line or direct message: the Qwarterz team reviews it in Admin → Reports.
 */
class ReportController extends Controller
{
    public function store(Request $request, Message $message): JsonResponse
    {
        $me = $request->user();
        $canSee = $message->recipient_id === $me->id
            || ($message->battle_id && BattlePlayer::where('battle_id', $message->battle_id)->where('user_id', $me->id)->exists());
        abort_unless($canSee && $message->sender_id !== $me->id, 404);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        Report::firstOrCreate(
            ['reporter_id' => $me->id, 'message_id' => $message->id],
            ['reported_user_id' => $message->sender_id, 'body' => $message->body, 'reason' => $data['reason'] ?? null],
        );

        return response()->json(['reported' => true, 'message' => 'Thanks for telling us. Our team will look at it.']);
    }
}
