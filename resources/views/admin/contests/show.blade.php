@php
    use App\Models\Contest;
    use App\Models\ContestEntry;
    use App\Support\Format;
    $final = $contest->status === Contest::FINISHED;
@endphp
<x-admin :title="$contest->title">
    <div class="qz-panel flex flex-col gap-1 px-5 py-4 text-sm text-slate-200">
        <p><strong>Status:</strong> {{ $contest->statusLabel() }} · {{ $contest->level->label() }} · {{ $contest->games() }} boards
            · <a href="{{ route('contests.show', $contest) }}" class="qz-link">player page</a></p>
        <p><strong>Entries close:</strong> <x-local-time :at="$contest->starts_at" /> · <strong>Play window closes:</strong> <x-local-time :at="$contest->ends_at" /></p>
        <p><strong>Entry:</strong> {{ Contest::money($contest->entry_fee) }} · <strong>Prizes:</strong> {{ collect($contest->prizes)->map(fn ($p) => Contest::money($p))->implode(' / ') }}
            · <strong>Minimum players:</strong> {{ $contest->min_players }}</p>
        <p><strong>Paid players:</strong> {{ $ranked->count() }} · <strong>Held entry fees:</strong> {{ Contest::money($collected) }}</p>
        @if ($contest->cancel_reason)
            <p class="text-rose-200"><strong>Cancelled:</strong> {{ $contest->cancel_reason }}</p>
        @endif
    </div>

    <div class="qz-panel overflow-x-auto p-2 sm:p-4">
        <h2 class="px-2 pb-2 text-lg font-extrabold">{{ $final ? 'Results and prizes' : 'Paid players' }}</h2>
        @if ($ranked->isEmpty())
            <p class="p-6 text-center text-slate-300">No paid players yet.</p>
        @else
            <table class="qz-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Player</th>
                        <th class="text-right">Solved</th>
                        <th class="text-right">Time</th>
                        <th class="text-right max-sm:hidden">Points</th>
                        <th>Prize</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ranked as $i => $entry)
                        <tr>
                            <td class="font-black">#{{ $final ? $entry->place : $i + 1 }}</td>
                            <td>
                                <a href="{{ route('admin.users.show', $entry->user) }}" class="font-bold hover:underline">{{ $entry->user->name }}</a>
                                <span class="block text-xs text-slate-400">{{ $entry->user->email }}</span>
                                @if ($entry->refund_error)<span class="block text-xs text-rose-300">Refund failed (retried every minute): {{ $entry->refund_error }}</span>@endif
                            </td>
                            <td class="text-right">{{ $entry->solved }} / {{ $contest->games() }}</td>
                            <td class="text-right">{{ $entry->solved ? Format::time($entry->total_time_ms) : '—' }}</td>
                            <td class="text-right text-slate-300 max-sm:hidden">{{ number_format($entry->total_points) }}</td>
                            <td>
                                @if ($entry->payout_status === ContestEntry::PAYOUT_PENDING)
                                    <form method="POST" action="{{ route('admin.contests.payout', $entry) }}" class="flex flex-wrap items-center gap-2">
                                        @csrf
                                        <span class="font-extrabold text-amber-200">{{ Contest::money($entry->prize) }}</span>
                                        <input name="note" maxlength="255" class="qz-input w-40 py-1.5 text-sm" placeholder="How it was paid" aria-label="Payout note">
                                        <button type="submit" class="qz-btn px-3 py-1.5 text-xs">Mark paid</button>
                                    </form>
                                @elseif ($entry->payout_status === ContestEntry::PAYOUT_PAID)
                                    <span class="text-emerald-200">{{ Contest::money($entry->prize) }} paid {{ $entry->payout_at->toFormattedDateString() }}</span>
                                    @if ($entry->payout_note)<span class="block text-xs text-slate-400">{{ $entry->payout_note }}</span>@endif
                                @else
                                    <span class="text-slate-500">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($others->isNotEmpty())
        <div class="qz-panel overflow-x-auto p-2 sm:p-4">
            <h2 class="px-2 pb-2 text-lg font-extrabold">Other entries</h2>
            <table class="qz-table">
                <thead><tr><th>Player</th><th>Status</th><th class="max-sm:hidden">Updated</th></tr></thead>
                <tbody>
                    @foreach ($others as $entry)
                        <tr>
                            <td><a href="{{ route('admin.users.show', $entry->user) }}" class="font-bold hover:underline">{{ $entry->user->name }}</a></td>
                            <td>
                                {{ ['pending' => 'Started paying', 'refunded' => 'Refunded', 'expired' => 'Never paid'][$entry->status] ?? $entry->status }}
                                @if ($entry->refund_error)<span class="block text-xs text-rose-300">Refund failed: {{ $entry->refund_error }}</span>@endif
                            </td>
                            <td class="text-slate-400 max-sm:hidden">{{ $entry->updated_at->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if (in_array($contest->status, [Contest::OPEN, Contest::RUNNING], true))
        <form method="POST" action="{{ route('admin.contests.cancel', $contest) }}" class="qz-panel flex flex-col gap-3 p-5"
              onsubmit="return confirm('Cancel this contest and refund every entry fee? This cannot be undone.')">
            @csrf
            <h2 class="text-lg font-extrabold">Cancel and refund everyone</h2>
            <div>
                <label class="qz-label" for="cancel-reason">Reason shown to players</label>
                <input id="cancel-reason" name="reason" maxlength="255" class="qz-input" placeholder="Cancelled by the organizer. Every entry fee was refunded.">
            </div>
            <button type="submit" class="qz-btn is-danger self-start px-5 py-2 text-sm">Cancel contest</button>
        </form>
    @endif
</x-admin>
