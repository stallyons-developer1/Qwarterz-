<x-layout>
    <section class="mx-auto flex w-full max-w-4xl flex-1 flex-col items-center justify-center gap-6 px-4 py-10 text-center">
        <x-logo-mark class="size-24 drop-shadow-[0_0_24px_rgba(159,216,255,.35)]" />
        <h1 class="text-4xl font-extrabold tracking-tight sm:text-5xl">{{ $edition->siteName() }}</h1>
        <p class="max-w-xl text-slate-300">
            Gather spheres of the same color into the same Quarter. Breathe, take your time, and enjoy the journey.
        </p>

        <h2 class="mt-4 text-sm font-extrabold uppercase tracking-[0.2em] text-slate-400">Solo · pick a level</h2>
        <div class="grid w-full gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach (\App\Game\Level::cases() as $level)
                <a href="{{ route('play', $level) }}"
                   class="group rounded-2xl border border-white/10 bg-[rgba(16,20,48,.55)] p-5 text-left transition hover:-translate-y-0.5 hover:border-sky-200/40 hover:shadow-[0_0_30px_rgba(140,190,255,.2)]">
                    <span class="block text-lg font-extrabold text-slate-100">{{ $level->label() }}</span>
                    <span class="mt-1 block text-sm text-slate-400">
                        {{ $level->size() }}×{{ $level->size() }} board · {{ $level->n() }}×{{ $level->n() }} Quarters
                    </span>
                    <span class="mt-3 block text-xs text-slate-400">Bonus window {{ $level->bonusSeconds() }}s</span>
                </a>
            @endforeach
        </div>
    </section>
</x-layout>
