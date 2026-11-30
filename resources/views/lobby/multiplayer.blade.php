@push('head')
    @vite('resources/js/pages/lobby.js')
@endpush
@php use App\Support\Format; @endphp

<x-layout title="Multiplayer">
    <section class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-5 px-4 py-6" data-qz-lobby
             data-challenge-url="{{ route('battles.challenge') }}"
             data-messages-url="{{ auth()->user()->canUse('messaging') ? url('/messages') : '' }}">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="qz-stat-label">Multiplayer</p>
                <h1 class="mt-1 text-3xl font-extrabold">Challenge a player</h1>
                <p class="mt-1 text-sm text-slate-300">Both of you get the same board. First to solve it wins{{ $edition->hasPaidFeatures() ? ' — and it counts for your national rank' : '' }}.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($edition->hasPaidFeatures())
                    <a href="{{ route('rankings') }}" class="qz-btn-ghost">Rankings</a>
                @endif
                <button type="button" class="qz-btn-ghost" data-qz-open-invite>Invite friends</button>
            </div>
        </div>

        <div class="grid items-start gap-5 lg:grid-cols-[1fr_320px]">
            <div class="qz-panel p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-lg font-extrabold">Online now <span class="text-sm font-bold text-slate-400" data-qz-online-count></span></h2>
                    <label class="flex items-center gap-2 text-sm">
                        Level
                        <select class="qz-input w-auto py-1.5" data-qz-level>
                            @foreach ($levels as $level)
                                <option value="{{ $level->value }}">{{ $level->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <div class="mt-4 flex flex-col gap-2" data-qz-online-list>
                    <p class="text-sm text-slate-400" data-qz-online-empty>Looking for players…</p>
                </div>

                <div class="qz-status mt-4 hidden" data-qz-waiting>
                    <span data-qz-waiting-text></span>
                    <button type="button" class="qz-link ml-2" data-qz-cancel>Cancel</button>
                </div>
            </div>

            <aside class="qz-panel p-4 sm:p-5">
                <h2 class="text-lg font-extrabold">Recent duels</h2>
                <div class="mt-3 flex flex-col gap-2 text-sm">
                    @forelse ($recent as $row)
                        @php $won = $row['battle']->winner_id === auth()->id(); $draw = $row['battle']->winner_id === null; @endphp
                        <a href="{{ route('battles.show', $row['battle']) }}" class="qz-player-row">
                            <span class="w-14 font-extrabold {{ $draw ? 'text-slate-300' : ($won ? 'text-emerald-300' : 'text-rose-300') }}">{{ $draw ? 'Draw' : ($won ? 'Won' : 'Lost') }}</span>
                            <span class="min-w-0 flex-1 truncate">vs {{ $row['opponent']?->user->name ?? '—' }}</span>
                            <span class="text-xs text-slate-400">{{ $row['battle']->level->label() }}</span>
                        </a>
                    @empty
                        <p class="text-slate-400">No duels yet.</p>
                    @endforelse
                </div>
            </aside>
        </div>
    </section>

    <x-invite-dialog />
</x-layout>
