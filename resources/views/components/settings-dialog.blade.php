@props(['backgrounds'])
<dialog class="qz-dialog qz-settings" data-qz-settings aria-labelledby="qz-settings-title">
    <div class="flex items-center justify-between">
        <h2 id="qz-settings-title" class="text-xl font-extrabold">Settings</h2>
        <button type="button" class="qz-icon-btn" data-qz-close-settings aria-label="Close settings">
            <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
        </button>
    </div>

    <section class="mt-5 text-left">
        <h3 class="qz-stat-label">Sound</h3>
        @foreach (['music' => 'Music', 'sfx' => 'Sound effects', 'voice' => 'Voice'] as $channel => $label)
            <div class="mt-3 flex items-center gap-3">
                <button type="button" class="qz-toggle" data-qz-audio-toggle="{{ $channel }}" aria-pressed="true" aria-label="{{ $label }} on or off">
                    <span></span>
                </button>
                <label class="w-28 shrink-0 text-sm font-bold" for="qz-vol-{{ $channel }}">{{ $label }}</label>
                <input id="qz-vol-{{ $channel }}" type="range" min="0" max="100" step="1" class="qz-range w-full" data-qz-audio-volume="{{ $channel }}">
            </div>
        @endforeach
        <p class="mt-2 text-xs text-slate-400">The voice reads calming affirmations now and then during a game.</p>
    </section>

    <section class="mt-6 text-left">
        <h3 class="qz-stat-label">Space background</h3>
        <p class="mt-1 text-xs text-slate-400">Random changes the view with every board.</p>
        <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4" role="radiogroup" aria-label="Space background">
            <button type="button" class="qz-bg-choice is-random" data-qz-bg="random" role="radio">
                <span>Random</span>
            </button>
            @foreach ($backgrounds as $key => $background)
                <button type="button" class="qz-bg-choice" data-qz-bg="{{ $key }}" role="radio" title="{{ $background['name'] }}"
                        style="background-image: url('{{ $background['thumb'] }}')">
                    <span class="sr-only">{{ $background['name'] }}</span>
                </button>
            @endforeach
        </div>
    </section>
</dialog>
