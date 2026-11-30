<?php

namespace App\Http\Controllers;

use App\Contests\ContestError;
use App\Contests\ContestService;
use App\Game\ResultCheck;
use App\Models\Contest;
use App\Models\ContestEntry;
use App\Models\ContestGame;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/**
 * Dash Contests for players (Qwarterz.com only): list, rules, enter (Stripe), play the 3 boards, results.
 */
class ContestController extends Controller
{
    public function __construct(private ContestService $contests) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('contests.index', [
            'open' => Contest::where('status', Contest::OPEN)->withCount('paidEntries')->orderBy('starts_at')->get(),
            'running' => Contest::where('status', Contest::RUNNING)->withCount('paidEntries')->orderBy('ends_at')->get(),
            'past' => Contest::whereIn('status', [Contest::FINISHED, Contest::CANCELLED])
                ->withCount('paidEntries')
                ->with(['entries' => fn ($q) => $q->whereNotNull('prize')->orderBy('place')->with('user')])
                ->latest('ends_at')->limit(20)->get(),
            'mine' => $user
                ? $user->contestEntries()->whereIn('status', [ContestEntry::PAID, ContestEntry::REFUNDED])->with('contest')->latest()->limit(20)->get()
                : collect(),
        ]);
    }

    public function rules(): View
    {
        return view('contests.rules', ['defaults' => config('qwarterz.contests')]);
    }

    public function show(Request $request, Contest $contest): View
    {
        $entry = $request->user()
            ? $contest->entries()->where('user_id', $request->user()->id)->with('games')->first()
            : null;

        return view('contests.show', [
            'contest' => $contest,
            'entry' => $entry,
            'players' => $contest->paidEntries()->count(),
            'standings' => in_array($contest->status, [Contest::RUNNING, Contest::FINISHED], true)
                ? $this->contests->standings($contest)
                : collect(),
        ]);
    }

    /** Pay the entry fee on Stripe Checkout. */
    public function enter(Request $request, Contest $contest): RedirectResponse
    {
        try {
            $url = $this->contests->checkout(
                $contest,
                $request->user(),
                route('contests.paid', $contest).'?session_id={CHECKOUT_SESSION_ID}',
                route('contests.show', $contest),
            );
        } catch (ContestError $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Contest checkout failed', ['contest' => $contest->id, 'user' => $request->user()->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'We could not open the payment page. Please try again.');
        }

        return redirect()->away($url);
    }

    /** Back from Stripe Checkout. */
    public function paid(Request $request, Contest $contest): RedirectResponse
    {
        $sessionId = (string) $request->query('session_id', '');
        $entry = null;
        if ($sessionId !== '') {
            try {
                $entry = $this->contests->confirm($sessionId);
            } catch (Throwable $e) {
                Log::warning('Contest payment check failed', ['contest' => $contest->id, 'error' => $e->getMessage()]);
            }
        }

        $back = redirect()->route('contests.show', $contest);
        if ($entry?->contest_id === $contest->id && $entry->isPaid()) {
            return $back->with('status', 'You are in! Come back when the contest starts to play your '.$contest->games().' boards.');
        }
        if ($entry?->contest_id === $contest->id && $entry->status === ContestEntry::REFUNDED) {
            return $back->with('error', 'Registration closed before your payment arrived, so it was refunded in full.');
        }

        return $back->with('status', 'We are waiting for Stripe to confirm your payment. Refresh this page in a minute.');
    }

    /** The board page for game N (the board itself is revealed only when Start is pressed). */
    public function play(Request $request, Contest $contest, int $number): View|RedirectResponse
    {
        abort_if($number < 1 || $number > $contest->games(), 404);
        $entry = $this->paidEntry($request, $contest);
        if (! $entry) {
            return redirect()->route('contests.show', $contest)->with('error', 'Only paid entries can play this contest.');
        }

        $game = $entry->games()->where('number', $number)->first();
        if ($game?->isDone()) {
            return redirect()->route('contests.show', $contest)->with('status', "You already played game {$number}.");
        }
        if (! $contest->isPlayable()) {
            return redirect()->route('contests.show', $contest)->with('error', $contest->status === Contest::OPEN ? 'The contest has not started yet.' : 'The contest is over.');
        }

        return view('contests.play', [
            'contest' => $contest,
            'number' => $number,
            'config' => [
                'level' => $contest->level->value,
                'number' => $number,
                'games' => $contest->games(),
                'startUrl' => route('contests.games.start', [$contest, $number]),
                'resultUrl' => route('contests.games.result', [$contest, $number]),
                'contestUrl' => route('contests.show', $contest),
                'nextUrl' => $number < $contest->games() ? route('contests.play', [$contest, $number + 1]) : null,
                'endsAt' => $contest->ends_at->getTimestampMs(),
                'serverNow' => now()->getTimestampMs(),
                // reloading the page while playing: same board, the clock kept running
                'game' => $game ? ['seed' => $contest->seedFor($number), 'startedAt' => $game->started_at->getTimestampMs()] : null,
            ],
        ]);
    }

    public function start(Request $request, Contest $contest, int $number): JsonResponse
    {
        $entry = $this->paidEntry($request, $contest);
        if (! $entry) {
            return response()->json(['message' => 'Only paid entries can play this contest.'], 403);
        }

        try {
            $game = $this->contests->startGame($contest, $entry, $number);
        } catch (ContestError $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'seed' => $contest->seedFor($number),
            'startedAt' => $game->started_at->getTimestampMs(),
            'serverNow' => now()->getTimestampMs(),
        ]);
    }

    public function result(Request $request, Contest $contest, int $number): JsonResponse
    {
        $data = $request->validate([
            'moves' => ['present', 'array', 'max:'.ResultCheck::MAX_MOVES],
            'moves.*' => ['required', 'array'],
            'gaveUp' => ['required', 'boolean'],
        ]);

        $entry = $this->paidEntry($request, $contest);
        $game = $entry?->games()->where('number', $number)->first();
        if (! $game) {
            return response()->json(['message' => 'Start this game first.'], 404);
        }

        try {
            $game = $this->contests->submitGame($contest, $game, $data['moves'], $data['gaveUp']);
        } catch (ContestError $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $entry->refresh();

        return response()->json([
            'status' => $game->status,
            'statusLabel' => $game->statusLabel(),
            'solved' => $game->status === ContestGame::WON,
            'timeMs' => $game->time_ms,
            'moves' => $game->moves,
            'points' => $game->points,
            'rejection' => $game->rejection,
            'totals' => ['solved' => $entry->solved, 'timeMs' => $entry->total_time_ms, 'points' => $entry->total_points],
        ]);
    }

    private function paidEntry(Request $request, Contest $contest): ?ContestEntry
    {
        return $contest->entries()
            ->where('user_id', $request->user()->id)
            ->where('status', ContestEntry::PAID)
            ->first();
    }
}
