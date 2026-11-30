@php use App\Models\Contest; @endphp
<x-layout title="Dash Contests">
    <section class="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-5 px-4 py-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="qz-stat-label">Compete for prizes</p>
                <h1 class="mt-1 text-3xl font-extrabold">Dash Contests</h1>
                <p class="mt-1 max-w-2xl text-sm text-slate-300">
                    Everyone plays the same {{ config('qwarterz.contests.games') }} boards. Most boards solved wins; the lowest total time breaks ties.
                    If too few players join, every entry fee is refunded.
                </p>
            </div>
            <a href="{{ route('contests.rules') }}" class="qz-btn-ghost text-sm">Contest rules</a>
        </div>
        <x-flash />

        @foreach ([['Playing now', $running], ['Open for entries', $open]] as [$heading, $list])
            @if ($list->isNotEmpty())
                <h2 class="text-lg font-extrabold">{{ $heading }}</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($list as $contest)
                        <a href="{{ route('contests.show', $contest) }}" class="qz-card">
                            <div class="flex flex-wrap gap-1.5">
                                <span class="qz-badge is-paid">{{ Contest::money($contest->entry_fee) }} entry</span>
                                <span class="qz-badge is-soon">{{ $contest->level->label() }}</span>
                            </div>
                            <span class="text-xl font-extrabold text-slate-50">{{ $contest->title }}</span>
                            <span class="text-sm text-slate-300">
                                Prizes {{ collect($contest->prizes)->map(fn ($p) => Contest::money($p))->implode(' · ') }}
                            </span>
                            <span class="text-xs text-slate-400">
                                @if ($contest->status === Contest::OPEN)
                                    Entries close <x-local-time :at="$contest->starts_at" /> · {{ $contest->paid_entries_count }} of {{ $contest->min_players }} players
                                @else
                                    Ends <x-local-time :at="$contest->ends_at" /> · {{ $contest->paid_entries_count }} players
                                @endif
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif
        @endforeach

        @if ($open->isEmpty() && $running->isEmpty())
            <div class="qz-panel p-6 text-center text-slate-300">No contest is open right now. Check back soon!</div>
        @endif

        @if ($mine->isNotEmpty())
            <h2 class="text-lg font-extrabold">Your contests</h2>
            <div class="qz-panel divide-y divide-white/10">
                @foreach ($mine as $entry)
                    <a href="{{ route('contests.show', $entry->contest) }}" class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 hover:bg-white/5">
                        <span class="font-bold">{{ $entry->contest->title }}</span>
                        <span class="text-sm text-slate-300">
                            @if ($entry->status === 'refunded')
                                Refunded
                            @elseif ($entry->place)
                                Place #{{ $entry->place }}{{ $entry->prize ? ' · won '.Contest::money($entry->prize) : '' }}
                            @else
                                {{ $entry->contest->statusLabel() }}
                            @endif
                        </span>
                    </a>
                @endforeach
            </div>
        @endif

        @if ($past->isNotEmpty())
            <h2 class="text-lg font-extrabold">Past contests</h2>
            <div class="qz-panel overflow-x-auto p-2 sm:p-4">
                <table class="qz-table">
                    <thead>
                        <tr><th>Contest</th><th class="max-sm:hidden">Ended</th><th>Winners</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($past as $contest)
                            <tr>
                                <td><a href="{{ route('contests.show', $contest) }}" class="font-bold hover:underline">{{ $contest->title }}</a>
                                    <span class="block text-xs text-slate-400">{{ $contest->level->label() }} · {{ $contest->paid_entries_count }} players</span></td>
                                <td class="text-slate-400 max-sm:hidden"><x-local-time :at="$contest->ends_at" /></td>
                                <td>
                                    @if ($contest->status === Contest::CANCELLED)
                                        <span class="text-slate-400">Cancelled · refunded</span>
                                    @else
                                        @forelse ($contest->entries as $winner)
                                            <span class="block text-sm">{{ ['🥇', '🥈', '🥉'][$winner->place - 1] ?? '#'.$winner->place }} {{ $winner->user->name }}</span>
                                        @empty
                                            <span class="text-slate-400">No winners</span>
                                        @endforelse
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-layout>
