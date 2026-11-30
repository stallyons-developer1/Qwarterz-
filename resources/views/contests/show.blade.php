@php
    use App\Models\Contest;
    use App\Models\ContestEntry;
    use App\Support\Format;
    $games = $entry?->games->keyBy('number') ?? collect();
    $paid = $entry?->isPaid();
    $next = null;
    if ($paid && $contest->isPlayable()) {
        for ($n = 1; $n <= $contest->games(); $n++) {
            if (! $games->get($n)?->isDone()) { $next = $n; break; }
        }
    }
@endphp
<x-layout :title="$contest->title">
    <section class="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-5 px-4 py-6">
        <div>
            <a href="{{ route('contests.index') }}" class="qz-link text-sm">← All contests</a>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <span class="qz-badge is-paid">{{ $contest->statusLabel() }}</span>
                <span class="qz-badge is-soon">{{ $contest->level->label() }} · {{ $contest->games() }} boards</span>
            </div>
            <h1 class="mt-2 text-3xl font-extrabold">{{ $contest->title }}</h1>
            @if ($contest->description)
                <p class="mt-2 max-w-2xl whitespace-pre-line text-slate-300">{{ $contest->description }}</p>
            @endif
        </div>
        <x-flash />

        <div class="grid gap-3 sm:grid-cols-4">
            <div class="qz-panel px-4 py-3">
                <p class="qz-stat-label">Entry</p>
                <p class="mt-1 text-2xl font-extrabold">{{ Contest::money($contest->entry_fee) }}</p>
            </div>
            @foreach ($contest->prizes as $i => $prize)
                <div class="qz-panel px-4 py-3">
                    <p class="qz-stat-label">{{ ['1st', '2nd', '3rd'][$i] ?? ($i + 1).'th' }} prize</p>
                    <p class="mt-1 text-2xl font-extrabold text-amber-200">{{ Contest::money($prize) }}</p>
                </div>
            @endforeach
        </div>

        <div class="qz-panel flex flex-col gap-1 px-5 py-4 text-sm text-slate-200">
            <p><strong>Entries close and play starts:</strong> <x-local-time :at="$contest->starts_at" /></p>
            <p><strong>Play window closes:</strong> <x-local-time :at="$contest->ends_at" /></p>
            <p><strong>Players:</strong> {{ $players }} paid {{ $contest->status === Contest::OPEN ? "· at least {$contest->min_players} needed or everyone is refunded" : '' }}</p>
            <p class="text-slate-400">Read the <a href="{{ route('contests.rules') }}" class="qz-link">contest rules</a> before you enter.</p>
        </div>

        @if ($contest->status === Contest::CANCELLED)
            <div class="qz-panel border-rose-300/40 px-5 py-4">
                <p class="font-extrabold text-rose-200">This contest was cancelled.</p>
                <p class="text-sm text-slate-300">{{ $contest->cancel_reason }}</p>
                @if ($entry?->status === ContestEntry::REFUNDED)
                    <p class="mt-1 text-sm text-emerald-200">Your {{ Contest::money($entry->amount) }} entry fee was refunded. It can take 5–10 days to show on your card.</p>
                @elseif ($paid)
                    <p class="mt-1 text-sm text-amber-200">Your refund is being processed.</p>
                @endif
            </div>
        @endif

        {{-- Entering --}}
        @if ($contest->isOpenForEntries())
            <div class="qz-panel flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                @if ($paid)
                    <p><strong class="text-emerald-200">You are in!</strong> <span class="text-sm text-slate-300">Come back when entries close to play your {{ $contest->games() }} boards.</span></p>
                @else
                    <p class="text-sm text-slate-300">Paid securely by Stripe. Full refund if fewer than {{ $contest->min_players }} players join.</p>
                    @auth
                        <form method="POST" action="{{ route('contests.enter', $contest) }}">
                            @csrf
                            <button type="submit" class="qz-btn">Enter for {{ Contest::money($contest->entry_fee) }}</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="qz-btn">Log in to enter</a>
                    @endauth
                @endif
            </div>
        @endif

        {{-- Playing --}}
        @if ($paid && in_array($contest->status, [Contest::RUNNING, Contest::FINISHED], true))
            <div class="qz-panel divide-y divide-white/10">
                <h2 class="px-5 pb-2 pt-4 text-lg font-extrabold">Your boards</h2>
                @for ($n = 1; $n <= $contest->games(); $n++)
                    @php $game = $games->get($n); @endphp
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                        <span class="font-bold">Game {{ $n }}</span>
                        @if ($game?->isDone())
                            <span class="text-sm text-slate-300">
                                {{ $game->statusLabel() }}{{ $game->time_ms ? ' · '.Format::time($game->time_ms) : '' }} · {{ number_format($game->points) }} points
                            </span>
                        @elseif ($n === $next)
                            <a href="{{ route('contests.play', [$contest, $n]) }}" class="qz-btn px-5 py-2 text-sm">{{ $game ? 'Continue game '.$n : 'Play game '.$n }}</a>
                        @else
                            <span class="text-sm text-slate-400">{{ $contest->isPlayable() ? 'After game '.($n - 1) : 'Not played' }}</span>
                        @endif
                    </div>
                @endfor
                @if ($entry->place && $entry->prize)
                    <p class="px-5 py-3 text-amber-200">You finished #{{ $entry->place }} and won {{ Contest::money($entry->prize) }}!
                        {{ $entry->payout_status === ContestEntry::PAYOUT_PAID ? 'Your prize has been paid.' : 'We will contact you by email to pay your prize.' }}</p>
                @elseif ($entry->place)
                    <p class="px-5 py-3 text-slate-300">You finished #{{ $entry->place }}. Thanks for playing!</p>
                @endif
            </div>
        @endif

        @if ($standings->isNotEmpty())
            @include('contests._standings')
        @endif
    </section>
</x-layout>
