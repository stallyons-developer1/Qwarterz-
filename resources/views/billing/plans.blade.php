<x-layout title="Plans">
    <section class="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 px-4 py-6">
        <div class="text-center">
            <p class="qz-stat-label">Qwarterz plans</p>
            <h1 class="mt-1 text-3xl font-extrabold sm:text-4xl">Pick what you need</h1>
            <p class="mx-auto mt-2 max-w-xl text-slate-300">Solo is always free. Plans are monthly and you can cancel any time.</p>
        </div>

        <x-flash />

        <div class="grid gap-4 md:grid-cols-3">
            @foreach ($plans as $key => $plan)
                @php $active = $user?->subscribed($key); @endphp
                <div class="qz-card {{ $key === 'ranked' ? 'border-sky-200/40 shadow-[0_0_40px_rgba(140,190,255,.18)]' : '' }}" data-plan="{{ $key }}">
                    @if ($key === 'ranked')
                        <span class="qz-badge is-paid">Most popular</span>
                    @endif
                    <h2 class="text-2xl font-extrabold">{{ $plan['name'] }}</h2>
                    <p><span class="text-3xl font-black">${{ number_format($plan['amount'], 2) }}</span><span class="text-slate-400"> / month</span></p>
                    <ul class="mt-2 flex flex-1 flex-col gap-1.5 text-sm text-slate-200">
                        @foreach ($plan['perks'] as $perk)
                            <li class="flex gap-2"><span class="text-emerald-300">✓</span>{{ $perk }}</li>
                        @endforeach
                    </ul>
                    <div class="mt-4">
                        @if ($active)
                            <a href="{{ route('billing') }}" class="qz-btn-ghost w-full">Active · manage</a>
                        @elseif ($user)
                            <form method="POST" action="{{ route('billing.checkout', $key) }}">
                                @csrf
                                <button type="submit" class="qz-btn w-full">Subscribe</button>
                            </form>
                        @else
                            <a href="{{ route('login') }}" class="qz-btn w-full">Log in to subscribe</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <p class="text-center text-xs text-slate-400">Payments are handled securely by Stripe. Prices in US dollars.</p>
    </section>
</x-layout>
