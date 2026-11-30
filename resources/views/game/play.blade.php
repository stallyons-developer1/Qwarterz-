@push('head')
    @vite('resources/js/game/play.js')
@endpush

<x-layout :title="$level->label()">
    <x-slot:header>
        <div class="flex items-center gap-3">
            <span class="text-sm font-extrabold text-slate-300 sm:hidden">{{ $level->label() }}</span>
            <a href="{{ route('solo') }}" class="qz-btn-ghost text-sm" data-qz-leave>Levels</a>
        </div>
    </x-slot:header>

    <div class="qz-play mx-auto flex w-full max-w-6xl flex-1 flex-col gap-3 px-4 pb-4" data-qz-play>
        <script type="application/json" id="qz-config">@json($config)</script>

        <div class="qz-hud">
            <div class="qz-stat max-sm:hidden">
                <span class="qz-stat-label">Level</span>
                <span class="qz-stat-value text-base">{{ $level->label() }}</span>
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
            <div class="qz-stat">
                <span class="qz-stat-label">Best time</span>
                <span class="qz-stat-value" data-qz-best>--:--</span>
            </div>
            <div class="flex w-full items-center justify-center gap-2 sm:ml-auto sm:w-auto">
                <button type="button" class="qz-btn" data-qz-swap aria-pressed="false">
                    <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7h11l-3-3M17 17H6l3 3"/></svg>
                    Swap
                </button>
                <button type="button" class="qz-btn-ghost" data-qz-giveup>Give up</button>
            </div>
        </div>

        <div class="grid flex-1 items-start gap-4 lg:grid-cols-[1fr_280px]">
            <div class="flex flex-col items-center gap-3">
                <div class="qz-board-wrap" data-qz-board-wrap>
                    <div class="qz-board" data-qz-board role="application" aria-label="Qwarterz board, {{ $level->size() }} by {{ $level->size() }}"></div>
                </div>

                <div class="qz-pregame" data-qz-pregame>
                    <p class="text-sm text-slate-200">
                        Each Quarter is marked with its color. Gather every sphere into the Quarter of its color, and leave the center <strong>Empty</strong>.
                    </p>
                    <button type="button" class="qz-btn" data-qz-start>Start</button>
                </div>

                <p class="qz-hint" data-qz-hint aria-live="polite"></p>
                @guest
                    <p class="-mt-2 text-xs text-slate-400">Playing as a guest. <a href="{{ route('login') }}" class="qz-link">Log in</a> to save your results.</p>
                @endguest
            </div>

            <details class="rounded-2xl border border-white/10 bg-[rgba(16,20,48,.55)] p-4 text-sm text-slate-300 lg:sticky lg:top-4" open>
                <summary class="cursor-pointer font-extrabold text-slate-100">How to play</summary>
                <ul class="mt-3 list-disc space-y-2 pl-4">
                    <li><strong class="text-slate-100">Goal:</strong> every Quarter holds only its own color, and the center is totally empty.</li>
                    <li><strong class="text-slate-100">Hold</strong> the first or last sphere of a row until the options appear.</li>
                    <li><strong class="text-slate-100">Slide Row:</strong> push or pull that sphere. The entire row moves into the empty squares and bumps spheres ahead of it.</li>
                    <li><strong class="text-slate-100">Spin Row:</strong> a row inside the Empty center can spin 180° or 360° before you slide it out.</li>
                    <li><strong class="text-slate-100">Swap:</strong> tap Swap, then tap 2 Quarters. Their spheres trade places; base colors stay.</li>
                    <li>Every slide, spin and swap counts as 1 move (spin + slide = 2 moves).</li>
                    <li><strong class="text-slate-100">+300</strong> for each matched row, <strong class="text-amber-200">+100 bonus</strong> if you match it within {{ $level->bonusSeconds() }} seconds.</li>
                    <li>The clock counts up. Beat your lowest time.</li>
                </ul>
            </details>
        </div>

        <dialog class="qz-dialog" data-qz-win>
            <h2 class="text-2xl font-extrabold">Board complete!</h2>
            <p class="mt-1 text-amber-200" data-qz-win-record hidden>New best time!</p>
            <dl class="mt-5 grid grid-cols-3 gap-3">
                <div><dt class="qz-stat-label">Time</dt><dd class="text-xl font-extrabold" data-qz-win-time></dd></div>
                <div><dt class="qz-stat-label">Moves</dt><dd class="text-xl font-extrabold" data-qz-win-moves></dd></div>
                <div><dt class="qz-stat-label">Points</dt><dd class="text-xl font-extrabold" data-qz-win-points></dd></div>
            </dl>
            <p class="qz-save-state mt-4 text-sm" data-qz-win-saved data-state="">
                <span data-show="checking" class="text-slate-300">Checking your result…</span>
                <span data-show="saved" class="text-emerald-300">Result checked and saved.</span>
                <span data-show="error" class="text-rose-300" data-qz-save-error></span>
                <span data-show="guest" class="text-slate-300"><a href="{{ route('login') }}" class="qz-link">Log in</a> to save your results and best times.</span>
            </p>
            <div class="mt-5 flex flex-wrap justify-center gap-3">
                <button type="button" class="qz-btn" data-qz-new-board>Play again</button>
                <a href="{{ route('solo') }}" class="qz-btn-ghost" data-qz-leave>Change level</a>
            </div>
            <aside class="qz-ad mt-5" data-qz-ad-slot aria-label="Advertisement" hidden></aside>
        </dialog>

        <dialog class="qz-dialog" data-qz-fail>
            <p class="text-xl font-extrabold leading-snug" data-qz-fail-message></p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <button type="button" class="qz-btn" data-qz-close>Keep playing</button>
                <button type="button" class="qz-btn-ghost" data-qz-new-board>New board</button>
                <a href="{{ route('solo') }}" class="qz-btn-ghost" data-qz-leave>Change level</a>
            </div>
            <aside class="qz-ad mt-5" data-qz-ad-slot aria-label="Advertisement" hidden></aside>
        </dialog>
    </div>
</x-layout>
