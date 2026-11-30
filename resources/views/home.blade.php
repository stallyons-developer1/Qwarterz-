@push('head')
    @vite('resources/js/pages/home.js')
@endpush

@php
    $paid = $edition->hasPaidFeatures();
    $modes = [
        [
            'name' => 'Solo',
            'text' => 'You against the board. The computer scrambles the spheres every game.',
            'href' => route('solo'),
            'badges' => [['Free', '']],
        ],
        [
            'name' => $paid ? 'Multiplayer' : 'Multiplayer + Messaging',
            'text' => '2 players battle on the same board. See who is online, challenge them and chat.',
            'href' => route('multiplayer'),
            'badges' => [$paid ? ['Ranked plan', 'is-paid'] : ['Free', '']],
        ],
        [
            'name' => 'Group',
            'text' => '3 to 21 players on one board. Everyone is ranked from 1st to last.',
            'href' => route('group'),
            'badges' => [$paid ? ['Ranked plan', 'is-paid'] : ['Free', '']],
        ],
    ];
    if ($paid) {
        $modes[] = [
            'name' => 'Dash Contests',
            'text' => '3-game stretches on any level. $25 entry · 1st $100 · 2nd $50 · 3rd $50.',
            'href' => route('contests.index'),
            'badges' => [['Contest', 'is-paid']],
        ];
    }
@endphp

<x-layout>
    <section class="qz-intro mx-auto flex w-full max-w-5xl flex-1 flex-col items-center gap-6 px-4 py-6 text-center" data-qz-intro>
        <div class="qz-wheel-wrap">
            <x-color-wheel class="qz-wheel" data-qz-wheel />
            <button type="button" class="qz-spin-button" data-qz-spin>Spin to<br>Begin</button>
        </div>

        <div>
            <h1 class="text-4xl font-extrabold tracking-tight sm:text-5xl"><x-wordmark /></h1>
            <p class="mx-auto mt-3 max-w-xl text-slate-300">
                Gather spheres of the same color into the same Quarter. Breathe, take your time, and enjoy the journey.
            </p>
        </div>

        <div class="qz-modes w-full" data-qz-modes>
            <div class="grid items-start gap-5 lg:grid-cols-[1fr_220px]">
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($modes as $mode)
                        @if ($mode['href'])
                            <a href="{{ $mode['href'] }}" class="qz-card" data-qz-mode>
                        @else
                            <div class="qz-card" aria-disabled="true">
                        @endif
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($mode['badges'] as [$label, $class])
                                    <span class="qz-badge {{ $class }}">{{ $label }}</span>
                                @endforeach
                            </div>
                            <span class="text-xl font-extrabold text-slate-50">{{ $mode['name'] }}</span>
                            <span class="text-sm text-slate-300">{{ $mode['text'] }}</span>
                        @if ($mode['href'])
                            </a>
                        @else
                            </div>
                        @endif
                    @endforeach
                    @if ($paid)
                        <a href="{{ route('rankings') }}" class="qz-link text-sm sm:col-span-2">See the national rankings →</a>
                    @endif
                </div>

                <aside class="flex items-center gap-3 lg:flex-col">
                    <img src="{{ asset('images/brand/mascot-jay.webp') }}" alt="Jay, the Qwarterz mascot" class="w-28 drop-shadow-[0_8px_24px_rgba(0,0,0,.45)] lg:w-44" loading="lazy">
                    <p class="qz-panel px-4 py-3 text-left text-sm text-slate-200 lg:text-center">
                        Hi, I'm Jay! Take a deep breath and pick a mode.
                    </p>
                </aside>
            </div>
            <x-ad-slot class="mt-5" />
        </div>
    </section>
</x-layout>
