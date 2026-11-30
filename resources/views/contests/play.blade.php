@push('head')
    @vite('resources/js/game/contest.js')
@endpush

<x-layout :title="$contest->title.' · Game '.$number">
    <x-slot:header>
        <a href="{{ route('contests.show', $contest) }}" class="qz-btn-ghost text-sm">Contest</a>
    </x-slot:header>

    <div class="qz-play mx-auto flex w-full max-w-6xl flex-1 flex-col gap-3 px-4 pb-4" data-qz-play data-qz-contest>
        <script type="application/json" id="qz-contest-config">@json($config)</script>

        <div class="qz-hud">
            <div class="qz-stat">
                <span class="qz-stat-label">Game</span>
                <span class="qz-stat-value">{{ $number }} / {{ $contest->games() }}</span>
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
            <div class="qz-stat max-sm:hidden">
                <span class="qz-stat-label">Window closes in</span>
                <span class="qz-stat-value" data-qz-window-left>--:--</span>
            </div>
            <div class="flex w-full items-center justify-center gap-2 sm:ml-auto sm:w-auto">
                <button type="button" class="qz-btn" data-qz-swap aria-pressed="false" disabled>
                    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7h11l-3-3M17 17H6l3 3"/></svg>
                    Swap
                </button>
                <button type="button" class="qz-btn-ghost" data-qz-giveup disabled>Give up</button>
            </div>
        </div>

        <div class="flex flex-1 flex-col items-center gap-3">
            <div class="qz-board-wrap" data-qz-board-wrap>
                <div class="qz-board" data-qz-board role="application" aria-label="Contest board"></div>
                <div class="qz-panel absolute inset-x-6 top-1/4 flex flex-col items-center gap-3 p-6 text-center" data-qz-board-placeholder>
                    <img src="{{ asset('images/brand/qwarterz-mark.png') }}" alt="" class="size-14">
                    <p class="text-lg font-extrabold">{{ $contest->title }} · Game {{ $number }} of {{ $contest->games() }}</p>
                    <p class="text-sm text-slate-300" data-qz-placeholder-text>
                        {{ $contest->level->label() }} board. It appears when you press Start, and the clock starts right away.
                        It keeps running if you leave this page.
                    </p>
                    <button type="button" class="qz-btn" data-qz-contest-start>{{ $config['game'] ? 'Continue game '.$number : 'Start game '.$number }}</button>
                    <p class="text-sm text-rose-200" data-qz-contest-error hidden></p>
                </div>
            </div>
            <p class="qz-hint" data-qz-hint aria-live="polite"></p>
        </div>

        <dialog class="qz-dialog" data-qz-confirm-giveup>
            <p class="text-xl font-extrabold">Give up game {{ $number }}?</p>
            <p class="mt-2 text-sm text-slate-300">This board counts as not solved. You keep the points you have, and you can't play it again.</p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <button type="button" class="qz-btn" data-qz-close>Keep playing</button>
                <button type="button" class="qz-btn-ghost" data-qz-giveup-confirm>Give up</button>
            </div>
        </dialog>

        <dialog class="qz-dialog" data-qz-contest-result>
            <h2 class="text-2xl font-extrabold" data-qz-result-title>Game {{ $number }} done</h2>
            <p class="qz-save-state mt-1 text-sm" data-qz-result-state data-state="checking">
                <span data-show="checking" class="text-slate-300">Checking your result…</span>
                <span data-show="saved" class="text-emerald-300" data-qz-result-note></span>
                <span data-show="error" class="text-rose-300" data-qz-result-error></span>
            </p>
            <dl class="mt-5 grid grid-cols-3 gap-3">
                <div><dt class="qz-stat-label">Time</dt><dd class="text-xl font-extrabold" data-qz-result-time>—</dd></div>
                <div><dt class="qz-stat-label">Moves</dt><dd class="text-xl font-extrabold" data-qz-result-moves>—</dd></div>
                <div><dt class="qz-stat-label">Points</dt><dd class="text-xl font-extrabold" data-qz-result-points>—</dd></div>
            </dl>
            <p class="mt-4 text-sm text-slate-300" data-qz-result-totals></p>
            <div class="mt-5 flex flex-wrap justify-center gap-3">
                @if ($config['nextUrl'])
                    <a href="{{ $config['nextUrl'] }}" class="qz-btn" data-qz-result-next hidden>Next: game {{ $number + 1 }}</a>
                @endif
                <a href="{{ route('contests.show', $contest) }}" class="qz-btn-ghost">Back to the contest</a>
            </div>
        </dialog>
    </div>
</x-layout>
