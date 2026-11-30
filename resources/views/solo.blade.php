@php
    // Solved-board preview colors (one per outer quarter)
    $preview = ['#5b8fd6', '#a07ad6', '#8fd3f5', '#f5a56c', null, '#f3d978', '#7cc47a', '#dcb65e', '#ef9fc6'];
@endphp

<x-layout title="Solo">
    <section class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 px-4 py-6">
        <div class="text-center">
            <p class="qz-stat-label">Solo</p>
            <h1 class="mt-1 text-3xl font-extrabold sm:text-4xl">Pick a level</h1>
            <p class="mx-auto mt-2 max-w-xl text-slate-300">Every level works the same way. Bigger Quarters mean more spheres to gather.</p>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
            @foreach (\App\Game\Level::cases() as $level)
                @php $size = $level->size(); $n = $level->n(); @endphp
                <a href="{{ route('play', $level) }}" class="qz-card flex-row items-center gap-4" data-qz-mode>
                    <span class="qz-mini-board" style="--size: {{ $size }}" aria-hidden="true">
                        @for ($r = 0; $r < $size; $r++)
                            @for ($c = 0; $c < $size; $c++)
                                @php $color = $preview[intdiv($r, $n) * 3 + intdiv($c, $n)]; @endphp
                                <i @class(['is-empty' => $color === null]) @if ($color) style="--c: {{ $color }}" @endif></i>
                            @endfor
                        @endfor
                    </span>
                    <span class="flex flex-col gap-1">
                        <span class="text-xl font-extrabold text-slate-50">{{ $level->label() }}</span>
                        <span class="text-sm text-slate-300">{{ $size }}×{{ $size }} board · Quarters of {{ $n }}×{{ $n }}</span>
                        <span class="text-xs text-slate-400">{{ 8 * $n * $n }} spheres · bonus within {{ $level->bonusSeconds() }}s</span>
                    </span>
                </a>
            @endforeach
        </div>

        <x-ad-slot />
    </section>
</x-layout>
