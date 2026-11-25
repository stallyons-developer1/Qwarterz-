@php use App\Support\Format; @endphp
<x-layout title="History">
    <section class="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-5 px-4 py-6">
        <div>
            <p class="qz-stat-label">Solo</p>
            <h1 class="mt-1 text-3xl font-extrabold">History &amp; best times</h1>
            <p class="mt-1 text-sm text-slate-300">{{ $wins }} {{ Str::plural('board', $wins) }} solved. Only results checked by the server are counted.</p>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (\App\Game\Level::cases() as $level)
                @php $best = $bests[$level->value]; @endphp
                <a href="{{ route('play', $level) }}" class="qz-card" data-qz-mode>
                    <span class="qz-stat-label">{{ $level->label() }}</span>
                    <span class="text-2xl font-extrabold">{{ Format::time($best?->time_ms) }}</span>
                    <span class="text-xs text-slate-400">
                        @if ($best)
                            Best time · {{ $best->moves }} moves · {{ number_format($best->points) }} pts
                        @else
                            Not solved yet. Play now
                        @endif
                    </span>
                </a>
            @endforeach
        </div>

        <div class="qz-panel overflow-x-auto p-2 sm:p-4">
            @if ($games->isEmpty())
                <p class="p-4 text-center text-slate-300">No finished boards yet. <a href="{{ route('solo') }}" class="qz-link">Play Solo</a></p>
            @else
                <table class="qz-table">
                    <thead>
                        <tr><th>Date</th><th>Level</th><th>Result</th><th>Time</th><th>Moves</th><th>Points</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($games as $game)
                            <tr>
                                <td class="whitespace-nowrap text-slate-300">{{ $game->finished_at?->diffForHumans() }}</td>
                                <td>{{ $game->level->label() }}</td>
                                <td>
                                    @switch($game->status)
                                        @case('won') <span class="text-emerald-300">Solved</span> @break
                                        @case('abandoned') <span class="text-slate-400">Gave up</span> @break
                                        @default <span class="text-rose-300">Not counted</span>
                                    @endswitch
                                </td>
                                <td>{{ $game->status === 'won' ? Format::time($game->time_ms) : '—' }}</td>
                                <td>{{ $game->moves ?? '—' }}</td>
                                <td>{{ $game->points !== null ? number_format($game->points) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="mt-3 px-2">{{ $games->links() }}</div>
            @endif
        </div>
    </section>
</x-layout>
