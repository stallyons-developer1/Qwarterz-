<?php

namespace App\Contests;

use App\Game\InvalidMove;
use App\Game\ResultCheck;
use App\Models\Contest;
use App\Models\ContestEntry;
use App\Models\ContestGame;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * All Dash Contest rules: entering and paying, starting and ending contests (with refunds),
 * playing the boards, ranking and prizes.
 */
class ContestService
{
    public function __construct(private ContestPayments $payments) {}

    // ------------------------------------------------------------------
    // Creating (admin)
    // ------------------------------------------------------------------

    /**
     * @param  array{title: string, description?: ?string, level: string, entry_fee: int, prizes: list<int>, min_players: int, starts_at: mixed, ends_at: mixed}  $data
     */
    public function create(array $data): Contest
    {
        $games = (int) config('qwarterz.contests.games');
        $seeds = [];
        for ($i = 0; $i < $games; $i++) {
            $seeds[] = random_int(1, 0xFFFFFFFF);
        }

        return Contest::create([...$data, 'seeds' => $seeds]);
    }

    // ------------------------------------------------------------------
    // Entering
    // ------------------------------------------------------------------

    /**
     * Creates (or reuses) the player's entry and opens the payment page.
     *
     * @return string the payment page URL
     */
    public function checkout(Contest $contest, User $user, string $successUrl, string $cancelUrl): string
    {
        if (! $contest->isOpenForEntries()) {
            throw new ContestError('Registration for this contest is closed.');
        }

        $entry = ContestEntry::firstOrCreate(
            ['contest_id' => $contest->id, 'user_id' => $user->id],
            ['status' => ContestEntry::PENDING, 'amount' => $contest->entry_fee],
        );

        if ($entry->status !== ContestEntry::PENDING) {
            throw new ContestError($entry->isPaid() ? 'You are already entered in this contest.' : 'This entry can no longer be paid.');
        }

        $entry->forceFill(['amount' => $contest->entry_fee])->save();
        $session = $this->payments->checkout($entry->setRelation('contest', $contest)->setRelation('user', $user), $successUrl, $cancelUrl);
        $entry->forceFill(['checkout_session_id' => $session['id']])->save();

        return $session['url'];
    }

    /**
     * The player is back from the payment page: ask Stripe whether it was paid.
     */
    public function confirm(string $sessionId): ?ContestEntry
    {
        $session = $this->payments->session($sessionId);
        $entry = $session['entry_id'] ? ContestEntry::find($session['entry_id']) : null;

        if (! $entry || ! $session['paid']) {
            return $entry;
        }

        return $this->markPaid($entry, $session['payment_intent']);
    }

    /**
     * Records a paid entry (from the return page or the Stripe webhook; safe to call twice).
     * A payment that arrives after registration closed is refunded at once.
     */
    public function markPaid(ContestEntry $entry, ?string $paymentIntent): ContestEntry
    {
        $justPaid = false;
        $entry = DB::transaction(function () use ($entry, $paymentIntent, &$justPaid) {
            $entry = ContestEntry::lockForUpdate()->findOrFail($entry->id);
            if ($entry->status === ContestEntry::PENDING || $entry->status === ContestEntry::EXPIRED) {
                $entry->forceFill([
                    'status' => ContestEntry::PAID,
                    'payment_intent' => $paymentIntent,
                    'paid_at' => now(),
                ])->save();
                $justPaid = true;
            }

            return $entry;
        });

        if ($justPaid && ! $entry->contest->isOpenForEntries()) {
            $this->refund($entry);
        }

        return $entry;
    }

    /** Gives one entry fee back. False (and the error is kept) if Stripe refused; tidy retries. */
    public function refund(ContestEntry $entry): bool
    {
        if ($entry->status !== ContestEntry::PAID) {
            return true;
        }

        try {
            if ($entry->payment_intent) {
                $this->payments->refund($entry->payment_intent);
            }
        } catch (Throwable $e) {
            Log::error('Contest refund failed', ['entry' => $entry->id, 'error' => $e->getMessage()]);
            $entry->forceFill(['refund_error' => mb_substr($e->getMessage(), 0, 250)])->save();

            return false;
        }

        $entry->forceFill(['status' => ContestEntry::REFUNDED, 'refunded_at' => now(), 'refund_error' => null])->save();

        return true;
    }

    // ------------------------------------------------------------------
    // Starting and ending (scheduler: contests:tidy, every minute)
    // ------------------------------------------------------------------

    /**
     * @return array{started: int, cancelled: int, finished: int, refunds_failed: int}
     */
    public function tidy(): array
    {
        $counts = ['started' => 0, 'cancelled' => 0, 'finished' => 0, 'refunds_failed' => 0];

        Contest::where('status', Contest::OPEN)->where('starts_at', '<=', now())->get()
            ->each(function (Contest $contest) use (&$counts) {
                $this->begin($contest) ? $counts['started']++ : $counts['cancelled']++;
            });

        $grace = (int) config('qwarterz.contests.submit_grace_seconds');
        Contest::where('status', Contest::RUNNING)->where('ends_at', '<=', now()->subSeconds($grace))->get()
            ->each(function (Contest $contest) use (&$counts) {
                $this->finish($contest);
                $counts['finished']++;
            });

        // Refunds Stripe refused earlier (network trouble etc.) are tried again.
        ContestEntry::where('status', ContestEntry::PAID)
            ->whereHas('contest', fn ($q) => $q->where('status', Contest::CANCELLED))
            ->get()
            ->each(function (ContestEntry $entry) use (&$counts) {
                $this->refund($entry) || $counts['refunds_failed']++;
            });

        return $counts;
    }

    /** Registration closed: start with enough players, otherwise cancel and refund everyone. */
    public function begin(Contest $contest): bool
    {
        $contest->entries()->where('status', ContestEntry::PENDING)->update(['status' => ContestEntry::EXPIRED]);

        $players = $contest->paidEntries()->count();
        if ($players < $contest->min_players) {
            $this->cancel($contest, "Only {$players} of the {$contest->min_players} players needed joined. Every entry fee was refunded.");

            return false;
        }

        $contest->forceFill(['status' => Contest::RUNNING])->save();

        return true;
    }

    /** Cancels a contest that has not finished and refunds every paid entry. */
    public function cancel(Contest $contest, string $reason): void
    {
        if ($contest->status === Contest::FINISHED || $contest->status === Contest::CANCELLED) {
            throw new ContestError('This contest is already over.');
        }

        $contest->forceFill(['status' => Contest::CANCELLED, 'cancel_reason' => $reason])->save();
        $contest->entries()->where('status', ContestEntry::PENDING)->update(['status' => ContestEntry::EXPIRED]);
        $contest->paidEntries()->get()->each(fn (ContestEntry $entry) => $this->refund($entry));
    }

    /** The play window is over: close open boards, rank everyone, record prizes. */
    public function finish(Contest $contest): void
    {
        DB::transaction(function () use ($contest) {
            $entries = $contest->paidEntries()->with('games')->get();

            foreach ($entries as $entry) {
                $entry->games->where('status', ContestGame::PLAYING)->each(fn (ContestGame $game) => $game->forceFill([
                    'status' => ContestGame::EXPIRED,
                    'finished_at' => $contest->ends_at,
                ])->save());
                $this->updateTotals($entry);
            }

            $prizes = array_values($contest->prizes);
            foreach ($this->rank($entries) as $i => $entry) {
                $prize = $prizes[$i] ?? 0;
                $wins = $prize > 0 && $entry->solved > 0; // a prize needs at least one solved board
                $entry->forceFill([
                    'place' => $i + 1,
                    'prize' => $wins ? $prize : null,
                    'payout_status' => $wins ? ContestEntry::PAYOUT_PENDING : null,
                ])->save();
            }

            $contest->forceFill(['status' => Contest::FINISHED, 'finished_at' => now()])->save();
        });
    }

    /**
     * Best first: boards solved, then lowest total time, then most points, then who finished first.
     *
     * @param  Collection<int, ContestEntry>  $entries
     * @return Collection<int, ContestEntry>
     */
    public function rank(Collection $entries): Collection
    {
        $key = fn (ContestEntry $e) => [
            -$e->solved,
            $e->total_time_ms,
            -$e->total_points,
            $e->completed_at?->getTimestampMs() ?? PHP_INT_MAX,
            $e->id,
        ];

        return $entries->sort(fn (ContestEntry $a, ContestEntry $b) => $key($a) <=> $key($b))->values();
    }

    /**
     * Current order (while playing) or final results.
     *
     * @return Collection<int, ContestEntry>
     */
    public function standings(Contest $contest): Collection
    {
        $entries = $contest->paidEntries()->with('user')->get();
        if ($contest->status === Contest::FINISHED) {
            return $entries->sortBy('place')->values();
        }

        return $this->rank($entries);
    }

    // ------------------------------------------------------------------
    // Playing
    // ------------------------------------------------------------------

    /** Reveals board N and starts its clock (or returns it again if it is already being played). */
    public function startGame(Contest $contest, ContestEntry $entry, int $number): ContestGame
    {
        if (! $entry->isPaid()) {
            throw new ContestError('Only paid entries can play.');
        }
        if (! $contest->isPlayable()) {
            throw new ContestError($contest->status === Contest::OPEN ? 'The contest has not started yet.' : 'The contest is over.');
        }
        if ($number < 1 || $number > $contest->games()) {
            throw new ContestError('There is no such game.');
        }

        return DB::transaction(function () use ($entry, $number) {
            $games = $entry->games()->lockForUpdate()->get()->keyBy('number');

            if ($game = $games->get($number)) {
                if ($game->isDone()) {
                    throw new ContestError("You already played game {$number}.");
                }

                return $game;
            }

            for ($n = 1; $n < $number; $n++) {
                if (! $games->get($n)?->isDone()) {
                    throw new ContestError("Finish game {$n} first.");
                }
            }

            return $entry->games()->create(['number' => $number, 'status' => ContestGame::PLAYING, 'started_at' => now()]);
        });
    }

    /**
     * The player solved the board or gave up: replay the moves and record the result.
     *
     * @param  list<array<string, mixed>>  $moves
     */
    public function submitGame(Contest $contest, ContestGame $game, array $moves, bool $gaveUp): ContestGame
    {
        if ($game->isDone()) {
            throw new ContestError('This game is already finished.');
        }
        $grace = (int) config('qwarterz.contests.submit_grace_seconds');
        if ($contest->status !== Contest::RUNNING || now()->gt($contest->ends_at->copy()->addSeconds($grace))) {
            throw new ContestError('The contest is over.');
        }

        try {
            $result = ResultCheck::replay($contest->level, $contest->seedFor($game->number), $moves, $game->started_at);
            if (! $result['solved'] && ! $gaveUp) {
                throw new InvalidMove('The board is not solved');
            }
            $game->forceFill([
                'status' => $result['solved'] ? ContestGame::WON : ContestGame::GAVE_UP,
                'time_ms' => $result['time_ms'],
                'moves' => $result['moves'],
                'points' => $result['points'],
            ]);
        } catch (InvalidMove $e) {
            $game->forceFill(['status' => ContestGame::REJECTED, 'rejection' => $e->getMessage()]);
        }

        $game->forceFill(['move_log' => $moves, 'finished_at' => now()])->save();
        $this->updateTotals($game->entry);

        return $game;
    }

    /** Totals over the entry's games (only solved boards count for time). */
    public function updateTotals(ContestEntry $entry): void
    {
        $games = $entry->games()->get();
        $won = $games->where('status', ContestGame::WON);
        $done = $games->filter->isDone();

        $entry->forceFill([
            'solved' => $won->count(),
            'total_time_ms' => (int) $won->sum('time_ms'),
            'total_points' => (int) $games->sum('points'),
            'completed_at' => $done->count() >= $entry->contest->games() ? $done->max('finished_at') : null,
        ])->save();
    }
}
