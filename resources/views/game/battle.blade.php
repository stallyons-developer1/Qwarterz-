@push('head')
    @vite('resources/js/game/battle.js')
@endpush
@php
    $isDuel = $battle->isDuel();
    $lobbyUrl = $isDuel ? route('multiplayer') : (Route::has('group') ? route('group') : route('home'));
    $config = [
        'battle' => $snapshot,
        'me' => auth()->id(),
        'level' => $battle->level->value,
        'canChat' => $canChat,
        'isMember' => $isMember,
        'chat' => $chat,
        'lobbyUrl' => $lobbyUrl,
        'urls' => [
            'state' => route('battles.state', $battle),
            'progress' => route('battles.progress', $battle),
            'result' => route('battles.result', $battle),
            'chat' => route('battles.chat', $battle),
            'join' => route('battles.join', $battle),
            'leave' => route('battles.leave', $battle),
            'start' => route('battles.start', $battle),
        ],
    ];
@endphp

<x-layout :title="($isDuel ? 'Multiplayer' : 'Group').' · '.$battle->level->label()">
    <x-slot:header>
        <a href="{{ $lobbyUrl }}" class="qz-btn-ghost text-sm">{{ $isDuel ? 'Lobby' : 'Groups' }}</a>
    </x-slot:header>

    <div class="qz-play mx-auto flex w-full max-w-6xl flex-1 flex-col gap-3 px-4 pb-4" data-qz-play data-qz-battle>
        <script type="application/json" id="qz-battle-config">@json($config)</script>

        <div class="qz-hud">
            <div class="qz-stat max-sm:hidden">
                <span class="qz-stat-label">{{ $isDuel ? 'Multiplayer' : 'Group' }}</span>
                <span class="qz-stat-value text-base">{{ $battle->level->label() }}</span>
            </div>
            <div class="qz-stat">
                <span class="qz-stat-label">Time left</span>
                <span class="qz-stat-value" data-qz-time-left>--:--</span>
            </div>
            <div class="qz-stat">
                <span class="qz-stat-label">Time</span>
                <span class="qz-stat-value" data-qz-time>00:00</span>
            </div>
            <div class="qz-stat">
                <span class="qz-stat-label">Moves</span>
                <span class="qz-stat-value" data-qz-moves>0</span>
            </div>
            <div class="qz-stat">
                <span class="qz-stat-label">Points</span>
                <span class="qz-stat-value" data-qz-points>0</span>
            </div>
            <div class="flex w-full items-center justify-center gap-2 sm:ml-auto sm:w-auto">
                <button type="button" class="qz-btn" data-qz-swap aria-pressed="false" disabled>
                    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7h11l-3-3M17 17H6l3 3"/></svg>
                    Swap
                </button>
                <button type="button" class="qz-btn-ghost" data-qz-giveup disabled>Give up</button>
            </div>
        </div>

        <div class="grid flex-1 items-start gap-4 lg:grid-cols-[1fr_300px]">
            <div class="flex flex-col items-center gap-3">
                <div class="qz-board-wrap" data-qz-board-wrap>
                    <div class="qz-board" data-qz-board role="application" aria-label="Battle board"></div>
                    <div class="qz-panel absolute inset-x-6 top-1/3 flex flex-col items-center gap-3 p-6 text-center" data-qz-board-placeholder>
                        <img src="{{ asset('images/brand/qwarterz-mark.png') }}" alt="" class="size-14">
                        <p class="text-lg font-extrabold">{{ $isDuel ? 'Duel' : 'Group' }} · {{ $battle->level->label() }}</p>
                        <p class="text-sm text-slate-300">The board appears for everyone at the same moment when the game starts.</p>
                    </div>
                    <div class="qz-countdown" data-qz-countdown hidden></div>
                </div>
                <p class="qz-hint" data-qz-hint aria-live="polite"></p>
                <p class="qz-status hidden text-center" data-qz-stage-note></p>
            </div>

            <aside class="flex flex-col gap-4">
                <section class="qz-panel p-4">
                    <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-300">Players</h2>
                    <div class="mt-3 flex flex-col gap-2" data-qz-scoreboard></div>
                    <div class="mt-3 hidden" data-qz-host-controls></div>
                </section>

                <section class="qz-panel flex flex-col p-4">
                    <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-300">Chat</h2>
                    <div class="qz-chat mt-3 h-56" data-qz-chat></div>
                    @if ($canChat)
                        <form class="mt-3 flex gap-2" data-qz-chat-form>
                            <input type="text" class="qz-input py-2 text-sm" maxlength="300" placeholder="Say something kind…" aria-label="Chat message" required>
                            <button type="submit" class="qz-btn px-4 py-2 text-sm">Send</button>
                        </form>
                    @else
                        <p class="mt-3 text-xs text-slate-400">Chat comes with the <a href="{{ Route::has('plans') ? route('plans') : '#' }}" class="qz-link">Ranked plan</a>.</p>
                    @endif
                </section>
            </aside>
        </div>

        <dialog class="qz-dialog" data-qz-results>
            <h2 class="text-2xl font-extrabold" data-qz-results-title></h2>
            <p class="mt-1 text-sm text-slate-300" data-qz-results-note></p>
            <ol class="mt-5 flex flex-col gap-2 text-left" data-qz-results-list></ol>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <a href="{{ $lobbyUrl }}" class="qz-btn">{{ $isDuel ? 'Back to lobby' : 'Back to groups' }}</a>
                <button type="button" class="qz-btn-ghost" data-qz-close>Look at the board</button>
            </div>
        </dialog>

        <dialog class="qz-dialog" data-qz-confirm-giveup>
            <p class="text-xl font-extrabold">Give up this board?</p>
            <p class="mt-2 text-sm text-slate-300">{{ $isDuel ? 'Your opponent wins the duel.' : 'You finish with the points you have now.' }}</p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <button type="button" class="qz-btn" data-qz-close>Keep playing</button>
                <button type="button" class="qz-btn-ghost" data-qz-giveup-confirm>Give up</button>
            </div>
        </dialog>
    </div>
</x-layout>
