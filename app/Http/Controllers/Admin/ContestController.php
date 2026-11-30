<?php

namespace App\Http\Controllers\Admin;

use App\Contests\ContestError;
use App\Contests\ContestService;
use App\Game\Level;
use App\Http\Controllers\Controller;
use App\Models\Contest;
use App\Models\ContestEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Dash Contest management: create, see entries and results, cancel (refund), mark prizes paid.
 */
class ContestController extends Controller
{
    public function __construct(private ContestService $contests) {}

    public function index(): View
    {
        return view('admin.contests.index', [
            'contests' => Contest::withCount('paidEntries')
                ->withCount(['entries as payouts_due' => fn ($q) => $q->where('payout_status', ContestEntry::PAYOUT_PENDING)])
                ->latest('starts_at')
                ->paginate(25),
        ]);
    }

    public function create(): View
    {
        return view('admin.contests.create', [
            'defaults' => config('qwarterz.contests'),
            'levels' => Level::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'level' => ['required', Rule::enum(Level::class)],
            'entry_fee' => ['required', 'numeric', 'min:1', 'max:10000'],
            'prizes' => ['required', 'array', 'size:3'],
            'prizes.*' => ['required', 'numeric', 'min:0', 'max:100000'],
            'min_players' => ['required', 'integer', 'min:2', 'max:10000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
            'timezone' => ['nullable', 'timezone:all'],
        ]);

        // Dates are typed in the admin's own time zone (sent by the browser); stored in UTC.
        $zone = $data['timezone'] ?? config('app.timezone');
        $startsAt = Carbon::parse($data['starts_at'], $zone)->utc();
        $endsAt = Carbon::parse($data['ends_at'], $zone)->utc();
        if ($startsAt->lte(now()->addMinutes(5))) {
            return back()->withInput()->withErrors(['starts_at' => 'Registration must stay open for at least 5 minutes.']);
        }
        if ($endsAt->lt($startsAt->copy()->addMinutes(10))) {
            return back()->withInput()->withErrors(['ends_at' => 'The play window must be at least 10 minutes long.']);
        }

        $contest = $this->contests->create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'level' => $data['level'],
            'entry_fee' => (int) round($data['entry_fee'] * 100),
            'prizes' => array_map(fn ($p) => (int) round($p * 100), array_values($data['prizes'])),
            'min_players' => (int) $data['min_players'],
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);

        return redirect()->route('admin.contests.show', $contest)->with('status', 'Contest created. Players can enter now.');
    }

    public function show(Contest $contest): View
    {
        $entries = $contest->entries()->with('user')->get();
        $paid = $entries->where('status', ContestEntry::PAID);
        $ordered = $contest->status === Contest::FINISHED
            ? $paid->sortBy('place')->values()
            : $this->contests->rank($paid);

        return view('admin.contests.show', [
            'contest' => $contest,
            'ranked' => $ordered,
            'others' => $entries->where('status', '!=', ContestEntry::PAID)->sortByDesc('updated_at')->values(),
            'collected' => $entries->whereIn('status', [ContestEntry::PAID])->sum('amount'),
        ]);
    }

    public function cancel(Request $request, Contest $contest): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        try {
            $this->contests->cancel($contest, ($data['reason'] ?? null) ?: 'Cancelled by the organizer. Every entry fee was refunded.');
        } catch (ContestError $e) {
            return back()->with('error', $e->getMessage());
        }

        $failed = $contest->paidEntries()->count();

        return back()->with($failed ? 'error' : 'status', $failed
            ? "Contest cancelled, but {$failed} refund(s) failed. They are retried every minute; see the entries below."
            : 'Contest cancelled and every entry fee refunded.');
    }

    public function payout(Request $request, ContestEntry $entry): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);

        if ($entry->payout_status !== ContestEntry::PAYOUT_PENDING) {
            return back()->with('error', 'There is no prize waiting for this player.');
        }

        $entry->forceFill(['payout_status' => ContestEntry::PAYOUT_PAID, 'payout_at' => now(), 'payout_note' => $data['note'] ?? null])->save();

        return back()->with('status', "Prize for {$entry->user->name} marked as paid.");
    }
}
