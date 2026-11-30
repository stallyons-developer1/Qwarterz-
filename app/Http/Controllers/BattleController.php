<?php

namespace App\Http\Controllers;

use App\Battles\BattleError;
use App\Battles\BattleService;
use App\Events\MessagePosted;
use App\Game\InvalidMove;
use App\Game\Level;
use App\Game\ResultCheck;
use App\Models\Battle;
use App\Models\BattlePlayer;
use App\Models\Message;
use App\Models\User;
use App\Support\Edition;
use App\Support\Path;
use App\Support\Profanity;
use App\Support\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BattleController extends Controller
{
    public function __construct(private BattleService $battles) {}

    /** Send a duel challenge to an online player. */
    public function challenge(Request $request): JsonResponse
    {
        $data = $request->validate([
            'opponent_id' => ['required', 'integer', 'exists:users,id'],
            'level' => ['required', Rule::enum(Level::class)],
        ]);

        return $this->attempt(function () use ($request, $data) {
            $battle = $this->battles->challenge(
                $request->user(),
                User::findOrFail($data['opponent_id']),
                Level::from($data['level']),
            );

            return response()->json([
                'battleId' => $battle->id,
                'url' => Path::route('battles.show', $battle),
                'cancelUrl' => Path::route('battles.cancel', $battle),
                'expiresAt' => $this->battles->challengePayload($battle, $request->user())['expiresAt'],
            ], 201);
        });
    }

    public function accept(Request $request, Battle $battle): JsonResponse
    {
        abort_unless($request->user()->canUse('multiplayer'), 403, 'This needs the Ranked plan.');
        $this->battles->settle($battle);

        return $this->attempt(function () use ($request, $battle) {
            $battle = $this->battles->accept($battle, $request->user());

            return response()->json(['url' => Path::route('battles.show', $battle)]);
        });
    }

    public function decline(Request $request, Battle $battle): JsonResponse
    {
        return $this->attempt(function () use ($request, $battle) {
            $this->battles->decline($battle, $request->user());

            return response()->json(['ok' => true]);
        });
    }

    public function cancel(Request $request, Battle $battle): JsonResponse
    {
        return $this->attempt(function () use ($request, $battle) {
            $this->battles->cancel($battle, $request->user());

            return response()->json(['ok' => true]);
        });
    }

    /** The battle page: waiting room, countdown, board, scoreboard, chat and results. */
    public function show(Request $request, Battle $battle): View
    {
        $player = $this->viewerOrAbort($request, $battle);
        $this->battles->settle($battle);
        $battle->refresh();

        return view('game.battle', [
            'battle' => $battle,
            'me' => $player,
            'isMember' => in_array($player?->status, [BattlePlayer::INVITED, BattlePlayer::JOINED, BattlePlayer::DONE], true),
            'snapshot' => $this->battles->snapshot($battle),
            'chat' => $battle->messages()->with('sender')->latest('id')->limit(50)->get()->reverse()->values()
                ->map(fn (Message $m) => $m->toPayload()),
            'canChat' => $request->user()->canUse('messaging'),
        ]);
    }

    /** Current state (used when realtime is not available, and after reconnecting). */
    public function state(Request $request, Battle $battle): JsonResponse
    {
        $this->viewerOrAbort($request, $battle);
        $this->battles->settle($battle);

        return response()->json($this->battles->snapshot($battle->refresh()));
    }

    public function progress(Request $request, Battle $battle): JsonResponse
    {
        $data = $request->validate([
            'points' => ['required', 'integer', 'min:0', 'max:1000000'],
            'rows' => ['required', 'integer', 'min:0', 'max:1000'],
            'moves' => ['required', 'integer', 'min:0', 'max:'.ResultCheck::MAX_MOVES],
        ]);

        return $this->attempt(function () use ($request, $battle, $data) {
            $this->battles->progress($battle, $request->user(), $data['points'], $data['rows'], $data['moves']);

            return response()->json(['ok' => true]);
        });
    }

    /** Final board: solved, or not solved when giving up / time is up (final = true). */
    public function result(Request $request, Battle $battle): JsonResponse
    {
        $data = $request->validate([
            'moves' => ['present', 'array', 'max:'.ResultCheck::MAX_MOVES],
            'moves.*' => ['array'],
            'final' => ['required', 'boolean'],
        ]);

        return $this->attempt(function () use ($request, $battle, $data) {
            $player = $this->battles->submit($battle, $request->user(), $data['moves'], $data['final']);

            return response()->json([
                'player' => ['solved' => $player->solved, 'points' => $player->points, 'timeMs' => $player->time_ms],
                'battle' => $this->battles->snapshot($battle->refresh()),
            ]);
        });
    }

    /** In-game chat (needs messaging; no profanity). */
    public function chat(Request $request, Battle $battle): JsonResponse
    {
        $this->playerOrAbort($request, $battle);
        $data = $request->validate(['body' => ['required', 'string', 'max:300']]);

        $message = Message::create([
            'sender_id' => $request->user()->id,
            'battle_id' => $battle->id,
            'body' => Profanity::clean(trim($data['body'])),
        ])->load('sender');

        Realtime::send(new MessagePosted($message));

        return response()->json($message->toPayload(), 201);
    }

    // ------------------------------------------------------------------
    // Group rooms
    // ------------------------------------------------------------------

    public function createGroup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'level' => ['required', Rule::enum(Level::class)],
            'max_players' => ['required', 'integer', 'between:'.config('qwarterz.battles.group_min_players').','.config('qwarterz.battles.group_max_players')],
        ]);

        $battle = $this->battles->createGroup($request->user(), Level::from($data['level']), $data['max_players']);

        return response()->json(['url' => Path::route('battles.show', $battle)], 201);
    }

    public function join(Request $request, Battle $battle): JsonResponse
    {
        abort_unless($request->user()->canUse('group'), 403, 'This needs the Ranked plan.');

        return $this->attempt(function () use ($request, $battle) {
            $this->battles->join($battle, $request->user());

            return response()->json(['url' => Path::route('battles.show', $battle)]);
        });
    }

    public function leave(Request $request, Battle $battle): JsonResponse
    {
        return $this->attempt(function () use ($request, $battle) {
            $this->battles->leave($battle, $request->user());

            return response()->json(['url' => Path::route('group', [])]);
        });
    }

    public function start(Request $request, Battle $battle): JsonResponse
    {
        return $this->attempt(function () use ($request, $battle) {
            $this->battles->start($battle, $request->user());

            return response()->json(['ok' => true]);
        });
    }

    /**
     * Players of the battle; for a Group still waiting for players, anyone on the same site who can
     * play Group may look at the room (and join it).
     */
    protected function viewerOrAbort(Request $request, Battle $battle): ?BattlePlayer
    {
        $player = $battle->players()->where('user_id', $request->user()->id)->first();
        if ($player && $player->status !== BattlePlayer::DECLINED) {
            return $player;
        }

        $openRoom = $battle->mode === Battle::GROUP
            && $battle->status === Battle::WAITING
            && $battle->edition === Edition::current()->value
            && $request->user()->canUse('group');
        abort_unless($openRoom, 404);

        return $player;
    }

    protected function playerOrAbort(Request $request, Battle $battle): BattlePlayer
    {
        $player = $battle->players()->where('user_id', $request->user()->id)->first();
        abort_if(! $player || $player->status === BattlePlayer::DECLINED, 404);

        return $player;
    }

    protected function attempt(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (BattleError|InvalidMove $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
