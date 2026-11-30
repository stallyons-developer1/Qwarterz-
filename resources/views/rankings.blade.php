@php
    use App\Rankings\Leaderboard;
    use App\Support\Format;
    $isTime = $board !== Leaderboard::RATING;
    $link = fn (array $change) => route('rankings', array_merge(['board' => $board, 'scope' => $scope, 'country' => $country], $change));
@endphp

<x-layout title="Rankings">
    <section class="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-5 px-4 py-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="qz-stat-label">National ranking</p>
                <h1 class="mt-1 text-3xl font-extrabold">{{ Leaderboard::label($board) }}</h1>
                <p class="mt-1 text-sm text-slate-300">
                    {{ $country ? ($countries[$country] ?? $country) : 'All countries' }} · {{ $total }} {{ Str::plural('player', $total) }}.
                    {{ $isTime ? 'Lowest checked Solo time.' : 'Rating from ranked Multiplayer duels (everyone starts at 1200).' }}
                </p>
            </div>
            @if ($myRank)
                <span class="qz-badge">Your rank: #{{ $myRank }}</span>
            @endif
        </div>

        @if (! $isRanked)
            <div class="qz-panel flex flex-wrap items-center justify-between gap-3 px-5 py-4 text-sm">
                <span>Only players with the <strong>Ranked plan</strong> appear here. Get ranked in your country for ${{ number_format(config('qwarterz.plans.ranked.amount'), 2) }}/month.</span>
                <a href="{{ route('plans') }}" class="qz-btn px-4 py-2 text-sm">See plans</a>
            </div>
        @endif

        {{-- Board tabs --}}
        <nav class="flex flex-wrap gap-2" aria-label="Boards">
            @foreach ($boards as $b)
                <a href="{{ route('rankings', ['board' => $b, 'scope' => $scope, 'country' => $country]) }}"
                   @class(['qz-btn px-4 py-1.5 text-sm' => $b === $board, 'qz-btn-ghost px-4 py-1.5 text-sm' => $b !== $board])
                   @if ($b === $board) aria-current="page" @endif>
                    {{ $b === Leaderboard::RATING ? 'Multiplayer' : \App\Game\Level::from($b)->label() }}
                </a>
            @endforeach
        </nav>

        {{-- National / worldwide --}}
        <form method="GET" action="{{ route('rankings') }}" class="flex flex-wrap items-center gap-2 text-sm">
            <input type="hidden" name="board" value="{{ $board }}">
            <a href="{{ $link(['scope' => 'country']) }}" @class(['qz-btn px-4 py-1.5 text-sm' => $scope === 'country', 'qz-btn-ghost px-4 py-1.5 text-sm' => $scope !== 'country'])>National</a>
            <a href="{{ $link(['scope' => 'world', 'country' => null]) }}" @class(['qz-btn px-4 py-1.5 text-sm' => $scope === 'world', 'qz-btn-ghost px-4 py-1.5 text-sm' => $scope !== 'world'])>Worldwide</a>
            @if ($scope === 'country')
                <input type="hidden" name="scope" value="country">
                <label class="sr-only" for="rank-country">Country</label>
                <select id="rank-country" name="country" class="qz-input w-auto py-1.5" onchange="this.form.submit()">
                    @foreach ($countries as $code => $name)
                        <option value="{{ $code }}" @selected($country === $code)>{{ $name }}</option>
                    @endforeach
                </select>
            @endif
        </form>

        <div class="qz-panel overflow-x-auto p-2 sm:p-4">
            @if ($rows->isEmpty())
                <p class="p-6 text-center text-slate-300">
                    Nobody is ranked here yet.
                    {{ $isTime ? 'Solve a board in Solo to get on this board.' : 'Win a ranked duel to get on this board.' }}
                </p>
            @else
                <table class="qz-table">
                    <thead>
                        <tr>
                            <th class="w-14">Rank</th>
                            <th>Player</th>
                            @if (! $country)<th>Country</th>@endif
                            <th class="text-right">{{ $isTime ? 'Best time' : 'Rating' }}</th>
                            @if (! $isTime)<th class="text-right max-sm:hidden">W · L · D</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php $isMe = auth()->id() === $row['user']->id; @endphp
                            <tr @class(['bg-sky-300/10' => $isMe])>
                                <td class="font-black">
                                    {{ $row['rank'] <= 3 ? ['🥇', '🥈', '🥉'][$row['rank'] - 1] : '#'.$row['rank'] }}
                                </td>
                                <td>
                                    <span class="flex items-center gap-2">
                                        <x-avatar :user="$row['user']" class="size-8 text-sm" />
                                        <span class="font-bold">{{ $row['user']->name }}{{ $isMe ? ' (you)' : '' }}</span>
                                    </span>
                                </td>
                                @if (! $country)<td class="text-slate-300">{{ $row['user']->country ?? '—' }}</td>@endif
                                <td class="text-right font-extrabold">{{ $isTime ? Format::time($row['value']) : $row['value'] }}</td>
                                @if (! $isTime)
                                    <td class="text-right text-slate-400 max-sm:hidden">{{ $row['user']->ranked_wins }} · {{ $row['user']->ranked_losses }} · {{ $row['user']->ranked_draws }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </section>
</x-layout>
