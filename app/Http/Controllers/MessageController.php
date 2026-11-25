<?php

namespace App\Http\Controllers;

use App\Events\MessagePosted;
use App\Models\Message;
use App\Models\User;
use App\Support\Profanity;
use App\Support\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 1-to-1 messages between players (needs the messaging feature; no profanity).
 */
class MessageController extends Controller
{
    public function index(Request $request): View
    {
        $me = $request->user()->id;

        $latest = Message::with(['sender', 'recipient'])
            ->whereNull('battle_id')
            ->where(fn ($q) => $q->where('sender_id', $me)->orWhere('recipient_id', $me))
            ->latest('id')
            ->limit(300)
            ->get();

        $conversations = $latest
            ->groupBy(fn (Message $m) => $m->sender_id === $me ? $m->recipient_id : $m->sender_id)
            ->map(fn ($messages) => [
                'user' => $messages->first()->sender_id === $me ? $messages->first()->recipient : $messages->first()->sender,
                'last' => $messages->first(),
                'unread' => $messages->where('recipient_id', $me)->whereNull('read_at')->count(),
            ])
            ->filter(fn ($c) => $c['user'] !== null)
            ->values();

        return view('messages.index', ['conversations' => $conversations]);
    }

    public function show(Request $request, User $user): View
    {
        $me = $request->user();
        abort_if($me->is($user), 404);

        $thread = $this->thread($me, $user)->with('sender')->latest('id')->limit(100)->get()->reverse()->values();

        Message::whereNull('battle_id')->where('sender_id', $user->id)->where('recipient_id', $me->id)
            ->whereNull('read_at')->update(['read_at' => now()]);

        return view('messages.show', [
            'other' => $user,
            'thread' => $thread->map(fn (Message $m) => $m->toPayload()),
            'canReply' => $user->canUse('messaging'),
        ]);
    }

    public function store(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_if($me->is($user), 404);
        if (! $user->canUse('messaging')) {
            return response()->json(['message' => "{$user->name} can't receive messages right now."], 422);
        }

        $data = $request->validate(['body' => ['required', 'string', 'max:500']]);

        $message = Message::create([
            'sender_id' => $me->id,
            'recipient_id' => $user->id,
            'body' => Profanity::clean(trim($data['body'])),
        ])->load('sender');

        Realtime::send(new MessagePosted($message));

        return response()->json($message->toPayload(), 201);
    }

    protected function thread(User $a, User $b)
    {
        return Message::whereNull('battle_id')->where(function ($q) use ($a, $b) {
            $q->where(fn ($q) => $q->where('sender_id', $a->id)->where('recipient_id', $b->id))
                ->orWhere(fn ($q) => $q->where('sender_id', $b->id)->where('recipient_id', $a->id));
        });
    }
}
